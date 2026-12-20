/**
 * 评论分页丝滑换页（v1.3.0，站长 2026-12-07）：拦截评论区分页链接
 * （「Older Comments」/页码），fetch 目标页后**原地替换评论区**，消除整页
 * 刷新的「先见首屏再跳评论区」闪动；替换后平滑滚至评论区顶。
 * 配套：comments-fold.js / comments-form.js / engagement.js 均暴露重初始化
 * 函数，换页后对新区重跑（折叠 / 表单增强 / 评论点赞）；核心 Reply 由
 * WP 自带 MutationObserver 自动重绑，无须处理。
 * 地址用 pushState 保留（可分享、可前进后退）；popstate 同样走换页——但仅当地址
 * 去掉 hash 后真的变了（见下方 samePage）：页内锚点跳转也会抛 popstate。
 * 换页请求 15 秒没有结果即中止（弱网悬挂时 busy 恒真，其后的点击只会排队、永远
 * 不被执行）。任何一步失败回退整页导航；无 JS 时分页链接就是普通导航（渐进增强）。
 */
(function () {
	'use strict';

	var REGION = '.np-comments';
	if (!document.querySelector(REGION)) return;
	if (!window.history || !window.history.pushState) return;
	if (!window.DOMParser || !window.fetch) return;

	var busy = false;
	var pendingUrl = null;
	var FETCH_TIMEOUT = 15000;

	/* 当前地址（含 hash）。popstate 不等于「在评论分页之间翻页」：页内锚点跳转
	 * （脚注回链、目录、#respond……）同样会抛 popstate（Chrome 158 实测：真实点击、
	 * location.hash 赋值、脚本 .click() 都会，先于 hashchange）。若一律换页，点一个
	 * 脚注回链就会抓取整页、把评论区原地替换掉（写了一半的评论随之清空）并滚到评论
	 * 区。所以只有地址去掉 hash 后有变化才是翻页；仅 hash 变化的交给浏览器自己滚。 */
	var currentUrl = window.location.href;

	function samePage(url) {
		return url.split('#')[0] === currentUrl.split('#')[0];
	}

	function swapFrom(url, push) {
		if (busy) {
			pendingUrl = { url: url, push: push };
			return;
		}
		var region = document.querySelector(REGION);
		if (!region) {
			window.location.assign(url);
			return;
		}
		busy = true;
		region.classList.add('np-comments--loading');

		// 超时中止：悬挂的请求不落定，busy 就一直占着
		var ctrl = window.AbortController ? new AbortController() : null;
		var timer = window.setTimeout(function () {
			if (ctrl) ctrl.abort();
		}, FETCH_TIMEOUT);
		var opts = { credentials: 'same-origin', headers: { 'Accept': 'text/html' } };
		if (ctrl) opts.signal = ctrl.signal;

		window.fetch(url, opts)
			.then(function (res) {
				if (!res.ok) throw new Error('HTTP ' + res.status);
				return res.text();
			})
			.then(function (html) {
				var doc = new DOMParser().parseFromString(html, 'text/html');
				var fresh = doc.querySelector(REGION);
				if (!fresh) throw new Error('region missing');
				fresh.classList.add('np-comments--swap-in');
				region.parentNode.replaceChild(fresh, region);

				if (push !== false) {
					try { window.history.pushState({ npCommentsPage: true }, '', url); } catch (e) { /* 极端环境降级为普通地址栏不变 */ }
					currentUrl = window.location.href; // 取浏览器解析后的绝对地址（分页链接可能是相对的）
				}

				/* 评论区内部重初始化（各自幂等；核心 Reply 由 MutationObserver 自愈） */
				try {
					if (window.paddysunNSCommentsFold) window.paddysunNSCommentsFold(fresh);
					if (window.paddysunNSCommentsForm) window.paddysunNSCommentsForm();
					if (window.paddysunNSEngagementLikes) window.paddysunNSEngagementLikes(fresh);
				} catch (e) { /* 增强失败不影响已完成的局部换页 */ }

				var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
				try {
					if (fresh.scrollIntoView) fresh.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'start' });
				} catch (e) { /* 滚动增强失败不影响已完成的局部换页 */ }
			})
			.catch(function () {
				/* 整页回退后不要再调度请求期间积累的局部导航。 */
				pendingUrl = null;
				region.classList.remove('np-comments--loading');
				if (push === false) {
					/* 前进 / 后退驱动的换页：浏览器已经停在目标地址上，整页重载即到位。
					 * 这里不能 assign(url)——url 就是当前地址，浏览器按页内导航处理
					 * （不重载），评论区会一直停在 loading 态。 */
					window.location.reload();
					return;
				}
				window.location.assign(url); // 兜底：任何失败退回整页导航
			})
			.then(function () {
				window.clearTimeout(timer);
				busy = false;
				if (pendingUrl) {
					var next = pendingUrl;
					pendingUrl = null;
					swapFrom(next.url, next.push);
				}
			});
	}

	document.addEventListener('click', function (e) {
		if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
		var a = e.target && e.target.closest
			? e.target.closest('.np-comments .np-comments-pager a[href], .np-comments .wp-block-comments-pagination a[href]')
			: null;
		if (!a) return;
		var href = a.getAttribute('href');
		if (!href || href.charAt(0) === '#') return;
		e.preventDefault();
		swapFrom(href, true);
	});

	window.addEventListener('popstate', function () {
		var url = window.location.href;
		var same = samePage(url);
		currentUrl = url; // 无论换不换页，当前地址都以浏览器为准
		if (same) return;
		swapFrom(url, false);
	});
})();
