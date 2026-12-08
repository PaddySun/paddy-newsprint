/**
 * 评论分页丝滑换页（v1.3.0，站长 2026-12-07）：拦截评论区分页链接
 * （「Older Comments」/页码），fetch 目标页后**原地替换评论区**，消除整页
 * 刷新的「先见首屏再跳评论区」闪动；替换后平滑滚至评论区顶。
 * 配套：comments-fold.js / comments-form.js / engagement.js 均暴露重初始化
 * 函数，换页后对新区重跑（折叠 / 表单增强 / 评论点赞）；核心 Reply 由
 * WP 自带 MutationObserver 自动重绑，无须处理。
 * 地址用 pushState 保留（可分享、可前进后退）；popstate 同样走换页。
 * 任何一步失败回退整页导航；无 JS 时分页链接就是普通导航（渐进增强）。
 */
(function () {
	'use strict';

	var REGION = '.np-comments';
	if (!document.querySelector(REGION)) return;
	if (!window.history || !window.history.pushState) return;
	if (!window.DOMParser || !window.fetch) return;

	var busy = false;
	var pendingUrl = null;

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

		window.fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'text/html' } })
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
				window.location.assign(url); // 兜底：任何失败退回整页导航
			})
			.then(function () {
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
		swapFrom(window.location.href, false);
	});
})();
