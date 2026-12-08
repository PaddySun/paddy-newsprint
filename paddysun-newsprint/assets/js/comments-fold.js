/**
 * 评论折叠（F-04）：任一评论的直接子回复超过 2 条时，第 3 条起折叠，
 * 点击「展开 N 条来信」显示全部。评论开放**或**存在评论的文章页加载
 * （审查 C-F03）；无 JS 时全部展开。
 * 结构依据：核心评论列表为嵌套 <ol class="wp-block-comment-template">，
 * 每个 li 是一条评论，其内层 ol 是该评论的回复串。
 * 选择器用「ol 的后代 ol」——只折叠回复串；一级评论列表自身永不折叠
 * （0.7.0 修复：此前 .np-comments ol 会把第 3 条起的一级评论也折进按钮）。
 * 评论正文里访客写的嵌套列表（.wp-block-comment-content 内）同样命中该
 * 选择器但不许折叠（1.2.0 修复周期 K-1，与 style.css 的 :not() 口径同款）：
 * JS 侧不用 :not()——querySelectorAll 对不支持的选择器会抛 SyntaxError
 * 打断整个脚本（CSS 整条丢弃则无害），改为循环里 closest() 过滤。
 * v1.3.0 起暴露 paddysunNSCommentsFold(root)：评论分页丝滑换页
 * （comments-page.js）替换评论区后对新区重跑；root 缺省 document。
 * region 级 npFolded 防重复初始化（换页区是新 DOM，天然只跑一次）。
 */
(function () {
	'use strict';

	var L = window.PADDYSUN_COMMENTS || {};
	var expandLabel = L.expand || '展开{n}条来信';
	var foldLabel = L.fold || '收起来信';

	function init(root) {
		/* document 没有 .matches（Element 才有）：root 为 document 时直接降级
		 * 到全页查询，不可对 document 调 matches（否则 TypeError 中断脚本，
		 * 折叠与后续绑定全灭——9461 实测坑）。 */
		var scope = root && typeof root.matches === 'function' ? root : document;
		var region = scope === document
			? document.querySelector('.np-comments')
			: (scope.matches('.np-comments') ? scope : scope.querySelector('.np-comments'));
		if (!region || region.dataset.npFolded) return;
		region.dataset.npFolded = '1';

		region.querySelectorAll('ol ol').forEach(function (ol) {
			/* 评论正文（.wp-block-comment-content）内的嵌套列表跳过；结构性
			 * 回信串的 ol 不在该容器内，照旧折叠。 */
			if (ol.closest('.wp-block-comment-content')) return;
			var lis = Array.prototype.filter.call(
				ol.children,
				function (li) { return li.tagName === 'LI'; }
			);
			if (lis.length <= 2) return;

			var extras = lis.slice(2);
			var n = extras.length;
			extras.forEach(function (li) { li.classList.add('np-reply--folded'); });

			var btn = document.createElement('button');
			btn.type = 'button';
			btn.className = 'np-replies-toggle';
			btn.setAttribute('aria-expanded', 'false');
			btn.textContent = expandLabel.replace('{n}', String(n));
			lis[1].after(btn);

			btn.addEventListener('click', function () {
				var folded = extras[0].classList.contains('np-reply--folded');
				extras.forEach(function (li) { li.classList.toggle('np-reply--folded', !folded); });
				btn.setAttribute('aria-expanded', folded ? 'true' : 'false');
				btn.textContent = folded ? foldLabel : expandLabel.replace('{n}', String(n));
			});
		});
	}

	window.paddysunNSCommentsFold = init;
	init(document);
})();
