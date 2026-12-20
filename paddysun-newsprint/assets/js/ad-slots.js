/**
 * 广告位运行时：失效清理 + 文章页侧栏定位。
 *
 * 加载条件由服务端决定（inc/ads.php）：首页仅首页槽位填码时；文章页槽位
 * 启用即加载（侧栏固定位需要定位逻辑）。
 *
 * 失效判定（超时检查点 = window.load + deadline，默认 2500ms，可过滤）：
 *  - 容器内任一脚本 error 事件（网络失败）；
 *  - 检查点时存在联盟写入的 data-ad-status="unfilled" 状态元素；
 *  - 检查点时脚本重探失败，且换脚本通道复核也取不到、代码区也没渲染出任何
 *    广告单元（重探失败不单独定罪，见 probeScripts）。
 * 成功（data-ad-status="filled" 或已渲染出 iframe）则不动作；
 * 自定义代码不含上述状态时主题无从判定，保持原样。
 * 动作按后台配置：换回占位（template 内的同一份占位标记，尺寸零跳动）
 * 或整块不输出（容器移除，为站长显式选择的语义）。
 *
 * 侧栏定位（≥1240px）：有悬浮目录时贴其下方并按需收窄目录上限，
 * 目录收起/展开、窗口缩放时重排；无目录时停留在目录的默认固定位。
 * 显隐节奏与悬浮目录一致：下滚一屏才浮现（有目录时跟随其类，无目录自判）。
 */
(function () {
	'use strict';

	var cfg = window.PADDYSUN_AD_SLOTS || {};
	var deadline = parseInt(cfg.deadline, 10) || 2500;
	var containers = Array.prototype.slice.call(document.querySelectorAll('.np-ad[data-np-ad]'));
	if (!containers.length) {
		return;
	}

	var mqWide = window.matchMedia('(min-width: 1240px)');

	/* ---- 失效清理 ---- */

	function swapToPlaceholder(cont) {
		var tpl = cont.querySelector('template.np-ad__ph-tpl');
		var code = cont.querySelector('.np-ad__code');
		if (!tpl || !code) {
			return;
		}
		cont.insertBefore(tpl.content.cloneNode(true), code);
		code.remove();
	}

	function fail(cont) {
		if ('remove' === cfg.cleanup) {
			cont.remove();
		} else {
			swapToPlaceholder(cont);
		}
	}

	function inspect(cont) {
		if (cont.querySelector('[data-ad-status="unfilled"]')) {
			return true;
		}
		if ('1' === cont.getAttribute('data-np-script-error')) {
			return true;
		}
		return false;
	}

	/* 检查点二次探测：容器内脚本可能在监听器挂上之前就已加载失败
	   （正文脚本先于页脚脚本解析，快失败场景 error 事件错过）。
	   对每个 script[src] 重新发起 no-cors fetch。但 fetch 失败不单独定罪——fetch
	   走的是 CSP connect-src 与 window.fetch 这条路，与脚本标签不是一回事：
	    · 站点 CSP 放行了 script-src 却没放行 connect-src：广告渲染得好好的，
	      fetch 被拒；
	    · 隐私类扩展只钩 fetch、不拦脚本标签：同上。
	   照旧判失败，就会把已经渲染出来的广告换回占位或整块删掉。所以 fetch 被拒时
	   再找旁证，任一条成立就放过：
	    1. 脚本标签自己取到过响应：资源计时里有它的成功记录（responseStatus 2xx，
	       缓存命中也算）。状态码只对同源脚本（或对方发了 Timing-Allow-Origin）可见；
	       跨源脚本没发的话，条目的状态码、请求 / 响应起点一律被清零，成功与失败
	       在计时里长得一样——这种只能靠下一条。计时本身不受 connect-src 与 fetch
	       钩子影响；被拦 / 失败 / 中止的请求也留条目但状态码是 0，CSP 拦掉的 fetch
	       不留条目；
	    2. 换脚本通道再问一次：<link rel="preload" as="script"> 与脚本标签走同一条
	       加载路径（受同一份 script-src 约束、不经过 window.fetch），它取得到，脚本
	       标签就取得到。广告联盟脚本几乎都是跨源的，全靠这一条。代价：Chrome 可能会对
	       没被用上的预加载打一条「preloaded but not used」控制台警告，只有走到这一步
	       才有（实测预加载本身失败时必出，成功时多数不出）；
	    3. 代码区里已经有渲染出来的广告单元（iframe / 图片等，且占了地方）。
	   都没有、fetch 又被拒，才是真的没加载上。能取回（含不透明响应）视为可达，交由
	   状态标记决定。探测结果按脚本地址缓存（判失败的除外，不固化成同页其他槽位的
	   结论）；缓存策略照常（不强制重下广告脚本）；请求 5 秒没有结果视为无法判定，
	   不据此判失效。 */
	var PROBE_TIMEOUT = 5000;
	var probeCache = Object.create(null);

	function absoluteUrl(src) {
		try {
			return new URL(src, window.location.href).href;
		} catch (e) {
			return src;
		}
	}

	/* 旁证 1：资源计时里有脚本标签自己取到成功响应的记录。只认脚本标签的条目，不认探测
	   请求留下的；状态码读不到（不支持的浏览器、跨源）就不当作旁证，交给后面两条。 */
	function fetchedOk(src) {
		if (!window.performance || typeof performance.getEntriesByName !== 'function') return false;
		var entries = performance.getEntriesByName(absoluteUrl(src));
		for (var i = 0; i < entries.length; i++) {
			var init = entries[i].initiatorType;
			if (typeof init === 'string' && 'script' !== init) continue;
			var status = entries[i].responseStatus;
			if (typeof status === 'number' && status >= 200 && status < 300) return true;
		}
		return false;
	}

	/* 旁证 2：换脚本通道复核 → 'ok'（取到）/ 'bad'（取不到）/ 'unknown'（不支持，或 5 秒没有事件） */
	function probeByLink(src) {
		return new Promise(function (resolve) {
			var probe = document.createElement('link');
			if (!(probe.relList && probe.relList.supports && probe.relList.supports('preload'))) {
				resolve('unknown');
				return;
			}
			var link = document.createElement('link');
			var settled = false;
			var done = function (verdict) {
				if (settled) return;
				settled = true;
				window.clearTimeout(timer);
				link.remove();
				resolve(verdict);
			};
			var timer = window.setTimeout(function () {
				done('unknown');
			}, PROBE_TIMEOUT);
			link.rel = 'preload';
			link.as = 'script';
			link.href = src;
			link.addEventListener('load', function () {
				done('ok');
			});
			link.addEventListener('error', function () {
				done('bad');
			});
			document.head.appendChild(link);
		});
	}

	/* 旁证 3：代码区里已经有渲染出来的广告单元。只有 script 的片段没渲染时这里是空的。 */
	function hasRenderedUnit(cont) {
		var units = cont.querySelectorAll('.np-ad__code iframe, .np-ad__code img, .np-ad__code video, .np-ad__code embed, .np-ad__code object, .np-ad__code canvas, .np-ad__code svg');
		for (var i = 0; i < units.length; i++) {
			var box = units[i].getBoundingClientRect();
			if (box.width > 1 && box.height > 1) return true;
		}
		return false;
	}

	/* 单个脚本地址的探测 → 'ok'（取回）/ 'bad'（fetch 被拒且旁证 1、2 都不成立）/ 'unknown'（悬挂超时） */
	function probeOne(src) {
		if (!probeCache[src]) {
			probeCache[src] = new Promise(function (resolve) {
				var ctrl = window.AbortController ? new AbortController() : null;
				var timedOut = false;
				var timer = window.setTimeout(function () {
					timedOut = true;
					if (ctrl) ctrl.abort();
				}, PROBE_TIMEOUT);
				var done = function (verdict) {
					window.clearTimeout(timer);
					resolve(verdict);
				};
				var opts = { method: 'GET', mode: 'no-cors' };
				if (ctrl) opts.signal = ctrl.signal;
				var request;
				try {
					request = fetch(src, opts);
				} catch (e) {
					done('bad');
					return;
				}
				request.then(
					function () { done('ok'); },
					function () {
						if (timedOut) {
							done('unknown');
						} else if (fetchedOk(src)) {
							done('ok');
						} else {
							probeByLink(src).then(done);
						}
					}
				);
			}).then(function (verdict) {
				if ('bad' === verdict) {
					delete probeCache[src]; // 判失败的不缓存：同页其他槽位各自重探，一次瞬态失败不传染
				}
				return verdict;
			});
		}
		return probeCache[src];
	}

	function probeScripts(cont) {
		var srcs = Array.prototype.slice.call(cont.querySelectorAll('script[src]'))
			.map(function (s) { return s.getAttribute('src'); })
			.filter(function (src) { return !!src && 0 !== src.indexOf('data:'); });
		if (!srcs.length || !window.fetch) {
			return Promise.resolve(false);
		}
		return Promise.all(srcs.map(probeOne)).then(function (verdicts) {
			if (-1 === verdicts.indexOf('bad')) return false;
			return !hasRenderedUnit(cont); // 代码区已经渲染出广告：旁证 2，放过
		});
	}

	/* ---- 文章页侧栏：定位 + 显隐节奏 + 小视口整块摘除 ---- */

	function setupRail(cont) {
		var toc = document.querySelector('.np-toc--float');
		var GAP = 12;
		var TOP = 110;
		var TOC_MAX = 540;
		var anchorParent = cont.parentNode;
		var anchorNext = cont.nextSibling;

		/* 桌面端专属槽位：小视口整块摘除（仅 CSS 隐藏的话，隐藏态里的
		   广告代码仍会执行/请求）；回到桌面视口按原位回插。 */
		function syncViewport() {
			if (mqWide.matches) {
				if (!cont.parentNode && anchorParent) {
					anchorParent.insertBefore(cont, anchorNext);
				}
			} else if (cont.parentNode) {
				cont.parentNode.removeChild(cont);
			}
		}

		function layout() {
			if (!cont.parentNode) {
				return; /* 已摘除：无几何可排 */
			}
			if (!mqWide.matches) {
				cont.style.top = '';
				if (toc) {
					toc.style.maxHeight = '';
				}
				return;
			}
			if (!toc) {
				return; /* 替代目录位：CSS 默认 top 即目录位。 */
			}
			var avail = window.innerHeight - TOP - GAP - 16;
			var maxToc = Math.max(120, Math.min(TOC_MAX, avail - cont.offsetHeight));
			toc.style.maxHeight = maxToc + 'px';
			cont.style.top = (TOP + Math.min(toc.offsetHeight, maxToc) + GAP) + 'px';
		}

		cont.classList.add('np-ad--armed');
		if (toc) {
			/* 跟随悬浮目录的浮现节奏（toc-float.js 控制目录的 is-on）。 */
			var sync = function () {
				cont.classList.toggle('np-ad--on', toc.classList.contains('is-on'));
			};
			if (window.MutationObserver) {
				new MutationObserver(sync).observe(toc, { attributes: true, attributeFilter: ['class'] });
			}
			sync();
			var details = toc.querySelector('details');
			if (details) {
				details.addEventListener('toggle', layout);
			}
		} else {
			var onScroll = function () {
				cont.classList.toggle('np-ad--on', window.scrollY >= window.innerHeight);
			};
			window.addEventListener('scroll', onScroll, { passive: true });
			onScroll();
		}
		syncViewport();
		layout();
		var onResize = function () {
			syncViewport();
			layout();
		};
		window.addEventListener('resize', onResize);
		if (mqWide.addEventListener) {
			mqWide.addEventListener('change', onResize);
		} else if (mqWide.addListener) {
			mqWide.addListener(onResize);
		}
	}

	/* ---- 装配 ---- */

	containers.forEach(function (cont) {
		if (cont.classList.contains('np-ad--rail')) {
			setupRail(cont);
		}
		var code = cont.querySelector('.np-ad__code');
		if (!code) {
			return; /* 占位态：无失效事务。 */
		}
		cont.addEventListener(
			'error',
			function (e) {
				var t = e.target;
				if (t && ('SCRIPT' === t.tagName || 'IMG' === t.tagName)) {
					cont.setAttribute('data-np-script-error', '1');
				}
			},
			true
		);
		var check = function () {
			window.setTimeout(function () {
				if (inspect(cont)) {
					fail(cont);
					return;
				}
				probeScripts(cont).then(function (bad) {
					if (bad) {
						fail(cont);
					}
				});
			}, deadline);
		};
		if ('complete' === document.readyState) {
			check();
		} else {
			window.addEventListener('load', check);
		}
	});
})();
