/**
 * 图片放大镜（1.3.0，站长 2026-12-09）：正文块级图片右下角放大镜按钮，
 * 点击弹原生 <dialog class="np-zoom"> 查看原图（大尺寸、溢出滚动）。
 *
 * 协议：
 *  - 作用域 .np-content img / .wp-block-post-content img；排除行内图
 *    （p / li 内、figure 外——沿主题 1.0.2 行内小图排版协议）、渲染
 *    ≤64px、[data-np-keep]、88×31 按钮图、data: URI（沿 img-fallback.js
 *    isExcluded 既有口径）。
 *  - 按钮由脚本注入：无 JS 零残留；宿主复用 content-fold 已建的
 *    .np-fold-host（两钮分居两角：折叠钮底部居中、放大镜右下角），
 *    figure 挂 figure 内，否则包一层 span.np-zoom-host；按钮不嵌进
 *    <a> 内部（宿主落到锚点外层）。
 *  - 桌面 hover 宿主现身、触屏常显（hover:none 媒询），触控区 ≥44px；
 *    打印样式隐藏。
 *  - dialog（notice.js 先例）：showModal + try/catch 异常保护 + 背板
 *    命中关闭 + Esc 原生退出（cancel 事件默认行为）+ 关闭钮；dialog
 *    首次点击时惰性创建，未交互零 DOM。
 */
(function () {
	'use strict';

	/* 放大镜（Phosphor Regular magnifying-glass 风格，手写内联，currentColor） */
	var ICON = '<svg aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 256"><circle cx="112" cy="112" r="72" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="16"/><line x1="164" y1="164" x2="216" y2="216" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="16"/><circle cx="112" cy="112" r="36" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="16"/></svg>';

	var L = window.PADDYSUN_ZOOM || {};
	var ZOOM_LABEL = L.zoom || '放大查看图片';
	var CLOSE_LABEL = L.close || '关闭';
	var DIALOG_ARIA = L.dialogAria || '图片查看';

	function isExcluded(img) {
		// 行内图：p / li 内且不在 figure 里（figure 协议仍是块级插图）
		if (!img.closest('figure') && img.closest('p, li')) return true;
		if (img.closest && img.closest('[data-np-keep]')) return true;
		var src = img.getAttribute('src') || '';
		if (src.indexOf('data:') === 0) return true; // 本地头像等
		// 88×31 按钮（原尺寸属性或当前渲染尺寸）
		var w = img.getAttribute('width');
		var h = img.getAttribute('height');
		if (w === '88' && h === '31') return true;
		var box = img.getBoundingClientRect();
		if (box.width > 0 && Math.round(box.width) === 88 && Math.round(box.height) === 31) return true;
		// 小图（头像 / 徽章尺度）不启用，与失效替换同预算
		if (box.width > 0 && box.width <= 64 && box.height <= 64) return true;
		return false;
	}

	function ensureHost(img) {
		var fold = img.closest('.np-fold-host');
		if (fold) return fold; // 复用折叠宿主，两钮分居两角
		var fig = img.closest('figure');
		if (fig) {
			fig.classList.add('np-zoom-host'); // 定位上下文（CSS 选择器配对）
			return fig;
		}
		// 兜底宿主；img 直挂在 <a> 内时包锚点本身，按钮不进链接内部
		var target = img;
		var anchor = img.closest('a');
		if (anchor && anchor.contains(img)) target = anchor;
		if (target.parentNode && target.parentNode.classList && target.parentNode.classList.contains('np-zoom-host')) {
			return target.parentNode;
		}
		var wrap = document.createElement('span');
		wrap.className = 'np-zoom-host np-zoom-host--wrap';
		if (target.parentNode) {
			target.parentNode.insertBefore(wrap, target);
			wrap.appendChild(target);
		}
		return wrap;
	}

	var dialog = null;
	var DIALOG_ID = 'np-zoom'; // 每页一个实例：按钮 aria-controls 预先可指，dialog 惰性创建

	function ensureDialog() {
		if (dialog) return dialog;
		dialog = document.createElement('dialog');
		dialog.className = 'np-zoom';
		dialog.id = DIALOG_ID;
		dialog.setAttribute('aria-label', DIALOG_ARIA);
		var frame = document.createElement('div');
		frame.className = 'np-zoom__frame';
		var view = document.createElement('img');
		view.className = 'np-zoom__img';
		view.alt = '';
		frame.appendChild(view);
		var caption = document.createElement('p');
		caption.className = 'np-zoom__caption';
		var closeBtn = document.createElement('button');
		closeBtn.type = 'button';
		closeBtn.className = 'np-zoom__close';
		closeBtn.setAttribute('aria-label', CLOSE_LABEL);
		closeBtn.textContent = '×';
		closeBtn.addEventListener('click', function () {
			dialog.close();
		});
		dialog.appendChild(frame);
		dialog.appendChild(caption);
		dialog.appendChild(closeBtn);
		// 背板命中关闭（notice.js 同款几何判定）；Esc 走原生 cancel 默认行为
		dialog.addEventListener('click', function (ev) {
			if (ev.target === dialog) {
				dialog.close();
			}
		});
		document.body.appendChild(dialog);
		return dialog;
	}

	function openZoom(img) {
		var d = ensureDialog();
		var view = d.querySelector('.np-zoom__img');
		var caption = d.querySelector('.np-zoom__caption');
		view.alt = img.alt || '';
		view.src = img.currentSrc || img.src || '';
		caption.textContent = img.alt || '';
		caption.hidden = !img.alt;
		if (!d.open) {
			try {
				d.showModal();
			} catch (e) {
				return; // showModal 竞态等异常：放弃本次打开
			}
		}
	}

	function mountZoom(img) {
		if (img.getAttribute('data-np-zoom')) return;
		if (isExcluded(img)) return;
		img.setAttribute('data-np-zoom', '1');
		var btn = document.createElement('button');
		btn.type = 'button';
		btn.className = 'np-zoom-btn';
		btn.setAttribute('aria-label', ZOOM_LABEL);
		btn.setAttribute('aria-haspopup', 'dialog');
		btn.insertAdjacentHTML('beforeend', ICON);
		btn.addEventListener('click', function (ev) {
			ev.preventDefault();
			ev.stopPropagation(); // 宿主若在链接内（已避免）也不触发跳转
			openZoom(img);
		});
		var host = ensureHost(img);
		host.appendChild(btn);
		btn.setAttribute('aria-controls', DIALOG_ID);
	}

	function install() {
		var scope = document.querySelectorAll('.np-content img, .wp-block-post-content img');
		Array.prototype.forEach.call(scope, mountZoom);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', install);
	} else {
		install();
	}
})();
