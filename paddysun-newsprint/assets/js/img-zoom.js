/**
 * 图片放大镜（1.3.0，站长 2026-12-09）：正文块级图片右下角放大镜按钮，
 * 点击弹原生 <dialog class="np-zoom"> 查看原图。
 *
 * 入队协议：
 *  - 作用域 .np-content img / .wp-block-post-content img；排除行内图
 *    （p / li 内、figure 外——沿主题 1.0.2 行内小图排版协议）、渲染
 *    ≤64px、[data-np-keep]、88×31 按钮图、data: URI（沿 img-fallback.js
 *    isExcluded 既有口径）。没加载完又量不到渲染尺寸的图（没有 width /
 *    height 属性）推迟到 load 之后判定——那时盒子是 0×0，小图判定失效。
 *  - 按钮由脚本注入：无 JS 零残留；宿主复用 content-fold 已建的
 *    .np-fold-host（两钮分居两角：折叠钮底部居中、放大镜右下角），
 *    figure 挂 figure 内，否则包一层 span.np-zoom-host；按钮不嵌进
 *    <a> 内部（宿主落到锚点外层）。
 *  - 桌面 hover 宿主现身、触屏常显（hover:none 媒询），触控区 ≥44px；
 *    打印样式隐藏。
 *
 * 查看器（站长 2026-12-14 手测反馈改版）：
 *  - 打开即「适窗」：弹窗随图收缩（上限 92vw × 90vh），小图不放大——弹窗
 *    贴着图、居中；大图缩到整幅可见。
 *  - 双击图：适窗 ↔ 放大（2 倍，以双击处为中心）；放大后视图随鼠标上下
 *    左右平移；滚轮以指针处为中心缩放（鼠标一格约 1.25 倍、触控板按位移
 *    连续缩放，1–8 倍）。缩放与位移同步缓动——指针下的图像点在动画里
 *    原地不动，不会先蹿出去再滑回来。触屏拖拽平移，双击与鼠标同义。
 *  - 键盘：+ / − 以取景框中心缩放（一步与鼠标滚轮一格相当），0 回到适窗；
 *    放大态下方向键平移视野。Esc / Tab 不拦（原生关闭与焦点流转照常）。
 *  - 缩放只走舞台的 transform（translate + scale），不动图片与文档布局。
 *  - dialog（notice.js 先例）：showModal + try/catch 异常保护 + 背板
 *    命中关闭 + Esc 原生退出（cancel 事件默认行为）+ 关闭钮（图下一行
 *    居右，不压图）；dialog 首次点击时惰性创建，未交互零 DOM。
 */
(function () {
	'use strict';

	/* 放大镜（Phosphor Regular magnifying-glass 风格，手写内联，currentColor） */
	var ICON = '<svg aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 256"><circle cx="112" cy="112" r="72" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="16"/><line x1="164" y1="164" x2="216" y2="216" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="16"/><circle cx="112" cy="112" r="36" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="16"/></svg>';

	var L = window.PADDYSUN_ZOOM || {};
	var ZOOM_LABEL = L.zoom || '放大查看图片';
	var CLOSE_LABEL = L.close || '关闭';
	var DIALOG_ARIA = L.dialogAria || '图片查看';

	var MIN_SCALE = 1; // 适窗
	var MAX_SCALE = 8;
	var TAP_SCALE = 2; // 双击放大到的倍数
	var KEY_ZOOM = 1.25; // 键盘 + / − 一步的倍率（鼠标滚轮一格约 1.25 倍）
	var KEY_ARROWS = ['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'];
	var WHEEL_ZOOM = 0.0022; // 滚轮灵敏度：倍率 = exp(−deltaY × 此值)。鼠标一格（100px）≈ 1.25 倍，触控板按位移连续缩放
	var FOLLOW_HOLD = 4; // px：滚轮之后指针没挪出这个范围就不随鼠标平移（滚轮时手的微抖不该带着视图走）
	var CLOSE_SPACE = 56; // 图下一行里关闭钮 44 + 间距 12（与 style.css 同步）：图注封顶到它左侧
	var FOOT_FALLBACK = 54; // 弹窗打开前量不到图下一行的高度，按「关闭钮 44 + 间距 10」估
	var reduceMotion = !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);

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

	/* ---------------- 查看器 ---------------- */

	var dialog = null;
	var frame = null; // 取景框（视口），尺寸 = 图的适窗尺寸
	var stage = null; // 舞台，transform 作用于此
	var view = null; // 对话框里的图
	var caption = null;
	var foot = null; // 图下一行：图注 + 关闭钮
	var DIALOG_ID = 'np-zoom'; // 每页一个实例：按钮 aria-controls 预先可指，dialog 惰性创建

	var geo = { natW: 0, natH: 0, baseW: 0, baseH: 0, frameW: 0, frameH: 0 };
	var z = { scale: 1, x: 0, y: 0, ts: 1, tx: 0, ty: 0 }; // scale / x / y 当前画面，ts / tx / ty 目标（缓动跟随）
	var raf = 0;
	var wheelPoint = null; // 最近一次滚轮的位置（取景框内坐标），见 FOLLOW_HOLD
	var dragging = false;
	var drag = null;
	var lastTap = 0;
	var lastTapPoint = null;
	var touchToggledAt = 0;

	function pointOf(ev) {
		var r = frame.getBoundingClientRect();
		return { x: ev.clientX - r.left, y: ev.clientY - r.top };
	}

	/* 某一轴上位移的合法值（按 scale 算；不给则按当前倍率）：图比取景框小时居中，否则钳在两侧边缘内 */
	function clampAxis(pos, base, size, scale) {
		scale = scale || z.scale;
		var over = base * scale - size;
		if (over <= 0) return (size - base * scale) / 2;
		return Math.min(0, Math.max(-over, pos));
	}
	function clampX(pos, scale) {
		return clampAxis(pos, geo.baseW, geo.frameW, scale || z.scale);
	}
	function clampY(pos, scale) {
		return clampAxis(pos, geo.baseH, geo.frameH, scale || z.scale);
	}

	function apply() {
		z.x = clampX(z.x);
		z.y = clampY(z.y);
		stage.style.transform = 'translate3d(' + z.x.toFixed(2) + 'px,' + z.y.toFixed(2) + 'px,0) scale(' + z.scale.toFixed(4) + ')';
		frame.classList.toggle('is-zoomed', z.scale > MIN_SCALE + 0.001);
	}

	/* 平滑跟随：缩放与位移用同一个系数向目标缓动——两者同步插值时，指针下的图像点
	   在整段动画里原地不动（缩放先一步到位、位移再慢慢追 = 画面猛蹿一下又滑回来）。
	   reduced-motion 直接到位。 */
	function tick() {
		raf = 0;
		var dx = z.tx - z.x;
		var dy = z.ty - z.y;
		var ds = z.ts - z.scale;
		if (reduceMotion || (Math.abs(dx) < 0.3 && Math.abs(dy) < 0.3 && Math.abs(ds) < 0.002)) {
			z.x = z.tx;
			z.y = z.ty;
			z.scale = z.ts;
			apply();
			return;
		}
		z.x += dx * 0.35;
		z.y += dy * 0.35;
		z.scale += ds * 0.35;
		apply();
		raf = window.requestAnimationFrame(tick);
	}
	function setTarget(x, y, scale) {
		z.tx = x;
		z.ty = y;
		z.ts = scale;
		if (!raf) raf = window.requestAnimationFrame(tick);
	}
	function setNow(x, y, scale) {
		z.x = x;
		z.y = y;
		z.scale = scale;
		z.tx = x;
		z.ty = y;
		z.ts = scale;
		if (raf) {
			window.cancelAnimationFrame(raf);
			raf = 0;
		}
		apply();
	}

	/* 缩放到 next 倍，取景框内 (px, py) 处的图像点保持在原位。锚点取当前画面里指针下的
	   图像点；倍率由调用方给（滚轮从还没走完的目标倍率上乘，连滚几格不丢档） */
	function zoomTo(next, px, py) {
		next = Math.min(MAX_SCALE, Math.max(MIN_SCALE, next));
		var u = (px - z.x) / z.scale;
		var v = (py - z.y) / z.scale;
		setTarget(clampX(px - u * next, next), clampY(py - v * next, next), next);
	}

	/* 放大态下视图随指针位置成比例平移：指针在左缘看左边、右缘看右边。按目标倍率算
	   （滚轮缩放还在途中时也不打断缩放） */
	function follow(px, py) {
		var ox = geo.baseW * z.ts - geo.frameW;
		var oy = geo.baseH * z.ts - geo.frameH;
		setTarget(clampX(-ox * (px / geo.frameW), z.ts), clampY(-oy * (py / geo.frameH), z.ts), z.ts);
	}

	/* 依原图尺寸与可用空间定「适窗」尺寸：不超过原图像素（小图不放大） */
	function layout() {
		var vw = window.innerWidth;
		var vh = window.innerHeight;
		var pad = 36; // 对话框内边距 16×2 + 对话框边框 1×2 + 取景框边框 1×2（与 style.css 同步）
		var footH = dialog && dialog.open ? foot.offsetHeight + 10 : FOOT_FALLBACK;
		var availW = Math.max(40, Math.min(vw * 0.92, 1200) - pad);
		var availH = Math.max(40, Math.min(vh * 0.9, 900) - pad - footH);
		var fit = Math.min(availW / geo.natW, availH / geo.natH, 1);
		geo.baseW = Math.max(1, Math.floor(geo.natW * fit + 0.000001)); // 向下取整：不超出可用空间（容差防浮点少 1px）
		geo.baseH = Math.max(1, Math.floor(geo.natH * fit + 0.000001));
		frame.style.width = geo.baseW + 'px';
		frame.style.height = geo.baseH + 'px';
		stage.style.width = geo.baseW + 'px';
		stage.style.height = geo.baseH + 'px';
		geo.frameW = geo.baseW;
		geo.frameH = geo.baseH;
		// 图注单行省略：封顶到关闭钮左侧。长图注的内容宽度若不封顶，会把
		// 自适应宽度的弹窗撑得比图宽。
		caption.style.maxWidth = Math.max(0, geo.baseW + 2 - CLOSE_SPACE) + 'px';
	}

	function setSize(natW, natH) {
		geo.natW = Math.max(1, natW);
		geo.natH = Math.max(1, natH);
		layout();
	}

	function reset() {
		wheelPoint = null;
		setNow(clampX(0, MIN_SCALE), clampY(0, MIN_SCALE), MIN_SCALE);
	}

	function onResize() {
		if (!dialog || !dialog.open) return;
		layout();
		setNow(clampX(z.x, z.ts), clampY(z.y, z.ts), z.ts);
	}

	function ensureDialog() {
		if (dialog) return dialog;
		dialog = document.createElement('dialog');
		dialog.className = 'np-zoom';
		dialog.id = DIALOG_ID;
		dialog.setAttribute('aria-label', DIALOG_ARIA);
		frame = document.createElement('div');
		frame.className = 'np-zoom__frame';
		stage = document.createElement('div');
		stage.className = 'np-zoom__stage';
		view = document.createElement('img');
		view.className = 'np-zoom__img';
		view.alt = '';
		view.draggable = false;
		stage.appendChild(view);
		frame.appendChild(stage);
		foot = document.createElement('div');
		foot.className = 'np-zoom__foot';
		caption = document.createElement('p');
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
		foot.appendChild(caption);
		foot.appendChild(closeBtn);
		dialog.appendChild(foot);
		// 背板命中关闭（notice.js 同款几何判定）；Esc 走原生 cancel 默认行为
		dialog.addEventListener('click', function (ev) {
			if (ev.target === dialog) {
				dialog.close();
			}
		});
		dialog.addEventListener('close', function () {
			if (raf) {
				window.cancelAnimationFrame(raf);
				raf = 0;
			}
			reset();
		});

		// 键盘缩放 / 平移。对话框是模态的，打开期间焦点在框内，按键都冒泡到这里。
		dialog.addEventListener('keydown', function (ev) {
			// 输入法合成中、浏览器快捷键（Ctrl / Cmd + 加减是页面缩放）不碰
			if (ev.isComposing || ev.ctrlKey || ev.metaKey || ev.altKey) return;
			var key = ev.key;
			if (key === '+' || key === '=') {
				zoomTo(z.ts * KEY_ZOOM, geo.frameW / 2, geo.frameH / 2);
			} else if (key === '-' || key === '_') {
				zoomTo(z.ts / KEY_ZOOM, geo.frameW / 2, geo.frameH / 2);
			} else if (key === '0') {
				zoomTo(MIN_SCALE, geo.frameW / 2, geo.frameH / 2);
			} else if (z.ts > MIN_SCALE + 0.01 && KEY_ARROWS.indexOf(key) !== -1) {
				// 视野朝按键方向走 = 舞台反向位移；一步约取景框短边的十分之一
				var step = Math.max(24, Math.round(Math.min(geo.frameW, geo.frameH) / 10));
				setTarget(
					clampX(z.tx + (key === 'ArrowLeft' ? step : 0) - (key === 'ArrowRight' ? step : 0), z.ts),
					clampY(z.ty + (key === 'ArrowUp' ? step : 0) - (key === 'ArrowDown' ? step : 0), z.ts),
					z.ts
				);
			} else {
				return; // 其余按键（Esc、Tab、空格……）走原生行为
			}
			ev.preventDefault();
		});

		// 双击：适窗 ↔ 放大（以双击处为中心）。触屏双触已由 pointerup 处理时
		// 跳过——浏览器会把双触合成 dblclick，不拦会切两次。
		frame.addEventListener('dblclick', function (ev) {
			if (Date.now() - touchToggledAt < 400) return;
			var p = pointOf(ev);
			zoomTo(z.ts > MIN_SCALE + 0.01 ? MIN_SCALE : TAP_SCALE, p.x, p.y);
		});

		// 滚轮：以指针处为中心缩放。倍率随位移连续变化——鼠标一格约 1.25 倍，
		// 触控板 / 按住 Ctrl 捏合的小位移则细密缩放（按「每事件固定一格」会把
		// 触控板的一下轻扫放大到上限）。deltaMode 1 / 2 是行 / 页模式（Firefox 滚轮）。
		frame.addEventListener(
			'wheel',
			function (ev) {
				ev.preventDefault();
				var p = pointOf(ev);
				wheelPoint = { x: p.x, y: p.y };
				var dy = ev.deltaY;
				if (ev.deltaMode === 1) dy *= 32;
				else if (ev.deltaMode === 2) dy *= 800;
				dy = Math.max(-300, Math.min(300, dy));
				zoomTo(z.ts * Math.exp(-dy * WHEEL_ZOOM), p.x, p.y);
			},
			{ passive: false }
		);

		// 鼠标：放大态下视图随指针平移。滚轮之后指针还停在原处几像素内时先不平移
		// （滚轮时手的微抖不该带着视图走），挪出去再跟。
		frame.addEventListener('mousemove', function (ev) {
			if (dragging || z.scale <= MIN_SCALE + 0.001) return;
			var p = pointOf(ev);
			if (wheelPoint) {
				if (Math.abs(p.x - wheelPoint.x) < FOLLOW_HOLD && Math.abs(p.y - wheelPoint.y) < FOLLOW_HOLD) return;
				wheelPoint = null;
			}
			follow(p.x, p.y);
		});

		// 触屏 / 触控笔：拖拽平移；双触切换缩放
		frame.addEventListener('pointerdown', function (ev) {
			if (ev.pointerType === 'mouse') return;
			if (z.scale > MIN_SCALE + 0.001) {
				dragging = true;
				drag = { x: ev.clientX, y: ev.clientY, bx: z.x, by: z.y };
				try {
					frame.setPointerCapture(ev.pointerId);
				} catch (e) {
					dragging = false;
				}
			}
		});
		frame.addEventListener('pointermove', function (ev) {
			if (!dragging) return;
			setNow(clampX(drag.bx + ev.clientX - drag.x, z.ts), clampY(drag.by + ev.clientY - drag.y, z.ts), z.ts);
		});
		function endPointer(ev) {
			if (ev.pointerType === 'mouse') return;
			dragging = false;
			var p = pointOf(ev);
			var now = Date.now();
			var isDouble = !!lastTapPoint && now - lastTap < 320 && Math.abs(p.x - lastTapPoint.x) < 24 && Math.abs(p.y - lastTapPoint.y) < 24;
			lastTap = isDouble ? 0 : now;
			lastTapPoint = isDouble ? null : p;
			if (isDouble && ev.type !== 'pointercancel') {
				touchToggledAt = now;
				zoomTo(z.ts > MIN_SCALE + 0.01 ? MIN_SCALE : TAP_SCALE, p.x, p.y);
			}
		}
		frame.addEventListener('pointerup', endPointer);
		frame.addEventListener('pointercancel', endPointer);

		window.addEventListener('resize', onResize, { passive: true });
		document.body.appendChild(dialog);
		return dialog;
	}

	function openZoom(img) {
		var d = ensureDialog();
		view.alt = img.alt || '';
		caption.textContent = img.alt || '';
		caption.hidden = !img.alt;
		// 对话框里的图与页面上那张是同一文件：原始像素尺寸已知，先按它排好版
		var src = img.currentSrc || img.src || '';
		if (img.naturalWidth && img.naturalHeight) {
			setSize(img.naturalWidth, img.naturalHeight);
		} else {
			// 页面那张还没加载出尺寸：先按对话框这张的已知尺寸（仍未知则占位）排，
			// view.onload 到位后按实际尺寸重排
			setSize(view.naturalWidth || 800, view.naturalHeight || 600);
		}
		view.onload = function () {
			if (view.naturalWidth !== geo.natW || view.naturalHeight !== geo.natH) {
				setSize(view.naturalWidth, view.naturalHeight);
				if (d.open) reset();
			}
		};
		view.src = src;
		reset();
		if (!d.open) {
			try {
				d.showModal();
			} catch (e) {
				return; // showModal 竞态等异常：放弃本次打开
			}
		}
		// 打开后图下一行才可量：同一任务内重排，首帧即最终形态
		layout();
		reset();
	}

	function mountZoom(img) {
		if (img.getAttribute('data-np-zoom')) return;
		if (isExcluded(img)) return;
		// 没加载完又量不到渲染尺寸（没有 width / height 属性）：此刻盒子 0×0，
		// isExcluded 的 88×31 与小图判定失效。install() 只在页面就绪时跑一次，不等的
		// 话这张图加载出来后哪怕只有头像大小，放大镜钮也会常驻——推迟到 load 再判。
		// 加载前图本来就看不见，钮晚出现没有可见差异。
		if (!img.complete && !(img.getBoundingClientRect().width > 0)) {
			img.addEventListener('load', function onLoad() {
				img.removeEventListener('load', onLoad);
				mountZoom(img);
			});
			return;
		}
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
