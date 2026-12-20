/**
 * 外链跳转确认（1.3.0，站长 2026-12-09）：前台全域点击委托，拦截指向
 * 其他站点的 http(s) 左键普通点击，弹原生 <dialog class="np-link-confirm">
 * 确认后再按原语义导航。
 *
 * 协议：
 *  - 站内判定：host 与当前完全相等，或互为子域（host 以 .当前 结尾 /
 *    当前以 .host 结尾，覆盖 www / 裸域 / 子域双向）；信任清单条目支持
 *    后缀匹配（填 paddysun.top 即覆盖全部子域）。
 *  - 放行：站内链接、# 纯锚点、mailto:/tel: 等非 http(s)、非左键、
 *    Ctrl/Cmd/Shift/Alt 组合点击、带 download 属性、已被其他脚本
 *    preventDefault 的点击。
 *  - 不重写任何 href：爬虫与 SEO 所见不变；无 JS 直通（脚本未加载）。
 *  - dialog：showModal + try/catch 异常保护 + 背板命中关闭 + Esc 原生
 *    退出（cancel 默认行为）+ 取消钮；「继续访问」按原语义导航
 *    （target=_blank → window.open 带 noopener，否则 location.assign）。
 */
(function () {
	'use strict';

	var CFG = window.PADDYSUN_LINKS;
	if (!CFG || !CFG.linkConfirm) return; // 开关关闭：服务端已不加载，双保险直通

	var TRUSTED = (CFG.trustedHosts || []).map(function (h) {
		return String(h).toLowerCase();
	}).filter(function (h) {
		return !!h;
	});

	function isTrusted(host) {
		for (var i = 0; i < TRUSTED.length; i++) {
			var t = TRUSTED[i];
			if (host === t) return true;
			// 后缀匹配：host 是信任域的子域（含信任域自身的 www 形态）
			if (host.slice(-(t.length + 1)) === '.' + t) return true; // host 以 .信任域 结尾
		}
		return false;
	}

	function isInternal(host) {
		if (!host) return true; // 无 host（相对 URL 等已在调用前排除，兜底放行）
		var here = window.location.hostname.toLowerCase();
		if (!here) return true;
		if (host === here) return true;
		// 双向子域：host 是当前的子域，或当前是 host 的子域
		if (host.slice(-(here.length + 1)) === '.' + here) return true; // host 是当前站的子域
		if (here.slice(-(host.length + 1)) === '.' + host) return true; // 当前站是 host 的子域
		return false;
	}

	var dialog = null;
	var pendingUrl = '';
	var pendingTarget = '';

	function ensureDialog() {
		if (dialog) return dialog;
		dialog = document.createElement('dialog');
		dialog.className = 'np-link-confirm';
		dialog.setAttribute('aria-labelledby', 'np-link-confirm-title');
		var title = document.createElement('h2');
		title.id = 'np-link-confirm-title';
		title.className = 'np-link-confirm__title';
		title.textContent = CFG.title || '即将离开本站';
		var desc = document.createElement('p');
		desc.className = 'np-link-confirm__desc';
		desc.textContent = CFG.desc || '';
		var urlEl = document.createElement('p');
		urlEl.className = 'np-link-confirm__url';
		var actions = document.createElement('div');
		actions.className = 'np-link-confirm__actions';
		var cancelBtn = document.createElement('button');
		cancelBtn.type = 'button';
		cancelBtn.className = 'np-link-confirm__cancel';
		cancelBtn.textContent = CFG.cancel || '取消';
		cancelBtn.addEventListener('click', function () {
			dialog.close();
		});
		var goBtn = document.createElement('button');
		goBtn.type = 'button';
		goBtn.className = 'np-link-confirm__go';
		goBtn.textContent = CFG.go || '继续访问';
		goBtn.addEventListener('click', go);
		actions.appendChild(cancelBtn);
		actions.appendChild(goBtn);
		dialog.appendChild(title);
		dialog.appendChild(desc);
		dialog.appendChild(urlEl);
		dialog.appendChild(actions);
		// 背板命中关闭（notice.js 同款几何判定）；Esc 走原生 cancel 默认行为
		dialog.addEventListener('click', function (ev) {
			if (ev.target === dialog) {
				dialog.close();
			}
		});
		document.body.appendChild(dialog);
		return dialog;
	}

	function go() {
		var url = pendingUrl;
		var target = pendingTarget;
		if (dialog) dialog.close();
		if (target && target !== '_self') {
			// 原链接 target=_blank（等）语义；noopener 切断 opener，新窗口不能把本页改指到别处
			// （reverse tabnabbing）——与主题输出的外链 rel="noopener" 同一口径。noopener 只管
			// 新建窗口带不带 opener：_top / _parent / 命名 target 照旧在既有窗口里导航
			window.open(url, target, 'noopener');
		} else {
			window.location.assign(url);
		}
	}

	function openConfirm(url, target) {
		pendingUrl = url;
		pendingTarget = target || '';
		var d = ensureDialog();
		d.querySelector('.np-link-confirm__url').textContent = url;
		if (!d.open) {
			try {
				d.showModal();
			} catch (e) {
				return; // showModal 竞态等异常：放弃拦截，不导航（宁可保守）
			}
		}
	}

	document.addEventListener('click', function (ev) {
		if (ev.defaultPrevented) return; // 其他脚本已处理
		if (ev.button !== 0) return; // 仅左键普通点击
		if (ev.ctrlKey || ev.metaKey || ev.shiftKey || ev.altKey) return;
		var a = ev.target && ev.target.closest ? ev.target.closest('a[href]') : null;
		if (!a) return;
		if (a.hasAttribute('download')) return;
		var href = a.getAttribute('href') || '';
		if (!href || href.charAt(0) === '#') return; // 纯锚点放行
		var url;
		try {
			url = new URL(href, window.location.href);
		} catch (e) {
			return; // 畸形 URL 放行
		}
		if (url.protocol !== 'http:' && url.protocol !== 'https:') return; // mailto:/tel: 放行
		var host = url.hostname.toLowerCase();
		if (isInternal(host) || isTrusted(host)) return;
		ev.preventDefault();
		openConfirm(url.href, a.getAttribute('target'));
	});
})();
