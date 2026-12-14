/**
 * KaTeX 自动渲染：识别 $...$ / $$...$$ / \(...\) / \[...\]。
 * 仅在正文含公式时由主题载入（正文容器 .np-content）。
 *
 * 1.3.0 增加预合并 pass：多行 $$ 块粘贴转块后在单段落内以 <br> 分隔成
 * 多个文本节点，auto-render 的分隔符配对只在单一文本节点内进行——跨
 * <br> 永不配对、原文直出。渲染前沿兄弟节点把「$$ … <br> … $$」区间
 * 合并回单一文本节点（<br> 记为 \n，KaTeX 数学模式把换行当空白）；同段
 * 找不到闭合定界符则原样保留（$$ 字面文本安全兜底，不得误伤）。
 */
(function () {
	'use strict';

	/* 预合并不进入的容器（与 auto-render 默认 ignoredTags 及主题 Mermaid 容器对齐） */
	var SKIP_TAGS = { pre: 1, code: 1, script: 1, style: 1, textarea: 1, option: 1 };
	/* 合并消费的块级边界：跨过即止，找不到闭合就原样保留 */
	var BLOCK_TAGS = {
		p: 1, div: 1, h1: 1, h2: 1, h3: 1, h4: 1, h5: 1, h6: 1,
		ul: 1, ol: 1, li: 1, table: 1, thead: 1, tbody: 1, tr: 1, td: 1, th: 1,
		figure: 1, figcaption: 1, blockquote: 1, pre: 1, hr: 1,
		section: 1, article: 1, aside: 1, header: 1, footer: 1, body: 1, dialog: 1
	};

	/**
	 * 在文本节点内找「未闭合」的块级公式定界符。
	 * 返回 { opener, index } 或 null（ opener：'$$' 或 '\\[' 字面量）。
	 */
	function findUnclosedOpener(data) {
		var candidates = [
			{ opener: '$$', close: '$$', at: data.indexOf('$$') },
			{ opener: '\\[', close: '\\]', at: data.indexOf('\\[') }
		];
		candidates.sort(function (a, b) { return a.at - b.at; });
		for (var i = 0; i < candidates.length; i++) {
			var c = candidates[i];
			if (c.at < 0) continue;
			if (data.indexOf(c.close, c.at + c.opener.length) === -1) {
				return c; // 本节点内无闭合定界符 → 尝试跨节点合并
			}
		}
		return null;
	}

	/**
	 * 检查节点是否应跳过（SKIP_TAGS 或 .np-mermaid 容器内）。
	 */
	function isSkipped(el) {
		for (var p = el; p && p.nodeType === 1; p = p.parentNode) {
			if (SKIP_TAGS[p.nodeName.toLowerCase()]) return true;
			if (p.classList && p.classList.contains('np-mermaid')) return true;
		}
		return false;
	}

	/**
	 * 从 start 节点向后收集一个块内区间的文本与 <br>（记 \n）。
	 * 返回 { text, last, closed }；closed=false 时调用方不得改动 DOM。
	 */
	function consumeRange(start, close) {
		var parent = start.parentNode;
		if (!parent) return null;
		var text = '';
		var last = start;
		var cur = start.nextSibling;
		while (cur) {
			if (cur.nodeType === 3) { // 文本节点
				text += cur.data;
				last = cur;
				if (text.indexOf(close) !== -1) {
					return { text: text, last: last, closed: true };
				}
			} else if (cur.nodeType === 1) {
				var tag = cur.nodeName.toLowerCase();
				if (tag === 'br') {
					text += '\n';
					last = cur;
				} else if (BLOCK_TAGS[tag] || SKIP_TAGS[tag] || isSkipped(cur)) {
					break; // 块级边界 / 不应进入的容器：止步
				} else {
					// 行内元素：取其内部文本与 br（合并期间不动它的结构）；含媒体 / 控件则止步不合并
					if ( cur.matches( 'img, picture, svg, video, audio, iframe, object, embed, canvas, button, input, select, textarea' ) || cur.querySelector( 'img, picture, svg, video, audio, iframe, object, embed, canvas, button, input, select, textarea' ) ) {
						break;
					}
					text += cur.textContent;
					last = cur;
					if (text.indexOf(close) !== -1) {
						return { text: text, last: last, closed: true };
					}
				}
			}
			cur = cur.nextSibling;
		}
		return { text: text, last: last, closed: false };
	}

	/**
	 * 预合并 pass：找到「$$ … <br> … $$」区间则把消费区间整体替换为单一
	 * 文本节点（保留开定界符前的原文本与闭合后的尾部文本）；找不到闭合
	 * 原样保留。
	 */
	function mergeBrokenMath(root) {
		if (!root || !document.createTreeWalker) return;
		var texts = [];
		var walker = document.createTreeWalker(root, 4 /* SHOW_TEXT */, null, false);
		var node;
		while ((node = walker.nextNode())) {
			// 宿主容器在 SKIP_TAGS / np-mermaid 内的不处理
			if (!node.parentNode || isSkipped(node.parentNode)) continue;
			if (node.data.indexOf('$$') === -1 && node.data.indexOf('\\[') === -1) continue;
			texts.push(node);
		}
		for (var i = 0; i < texts.length; i++) {
			var textNode = texts[i];
			if (!textNode.parentNode) continue; // 已被同轮合并消费掉
			var found = findUnclosedOpener(textNode.data);
			if (!found) continue;
			var start = textNode.data.indexOf(found.opener);
			if (start < 0) continue;
			var range = consumeRange(textNode, found.close);
			if (!range || !range.closed) continue; // 同段无闭合：原样保留
			// 可选守卫：公式体（开定界符之后到闭合定界符之前）含中日韩文字或全角 ＄ 时，按字面美元符
			// 处理、不合并（如「价格 $$5<br>折扣 $$6」）；闭合定界符之后的正文不参与判断。
			var np_body = textNode.data.slice(start + found.opener.length)
				+ range.text.slice(0, range.text.indexOf(found.close));
			if (/[\u3400-\u9fff\uf900-\ufaff\uff04-\uffe6]/.test(np_body)) continue;
			var merged = document.createTextNode(
				textNode.data + range.text // 修复：开定界符之后、首个 <br> 之前的公式文本并入合并结果（原实现丢了这一段）
			);
			textNode.parentNode.insertBefore(merged, textNode);
			var kill = textNode;
			while (kill) {
				var next = kill === range.last ? null : kill.nextSibling;
				kill.parentNode.removeChild(kill);
				kill = next;
			}
		}
	}

	function init() {
		if (!window.renderMathInElement) return;
		var target = document.querySelector('.np-content') || document.body;
		mergeBrokenMath(target);
		window.renderMathInElement(target, {
			delimiters: [
				{ left: '$$', right: '$$', display: true },
				{ left: '\\[', right: '\\]', display: true },
				{ left: '$', right: '$', display: false },
				{ left: '\\(', right: '\\)', display: false }
			],
			throwOnError: false
		});
	}
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
