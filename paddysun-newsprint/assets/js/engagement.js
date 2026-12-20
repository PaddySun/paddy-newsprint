/**
 * 文章互动层（v1.3.0）：文章点赞 / 分享 / 评论点赞 / 左侧悬浮快捷栏。
 * 仅文章页（非密码）由 functions.php 按需加载。零依赖；REST fetch 照
 * copy-md.js 模式，busy 态管理照 comments-form.js。
 * 渐进增强：容器挂 np-engage-boot（服务端输出，CSS 默认 display:none），
 * 本脚本就绪后补 np-engage--on 现身——无 JS 时按钮与悬浮栏零残留。
 * 点赞口径（站长 2026-12-07）：单击可收回，同一浏览器每对象一次
 * （localStorage 记忆）；服务端只存计数不记身份。
 */
(function () {
	'use strict';

	var CFG = window.PADDYSUN_ENGAGE;
	if (!CFG) return;

	/* ---------- 工具 ---------- */

	function store(key) {
		try {
			return JSON.parse(window.localStorage.getItem(key) || '{}');
		} catch (e) {
			return {};
		}
	}
	function storeSet(key, obj) {
		try {
			window.localStorage.setItem(key, JSON.stringify(obj));
		} catch (e) { /* 隐私模式等：点赞仅本次会话有效 */ }
	}

	var toastTimer = null;
	function toast(msg) {
		var el = document.querySelector('.np-toast');
		if (!el) {
			el = document.createElement('div');
			el.className = 'np-toast';
			el.setAttribute('role', 'status');
			document.body.appendChild(el);
		}
		el.textContent = msg;
		el.classList.add('is-visible');
		if (toastTimer) window.clearTimeout(toastTimer);
		toastTimer = window.setTimeout(function () {
			el.classList.remove('is-visible');
		}, 2000);
	}

	function postLike(kind, id, delta) {
		return window
			.fetch(CFG.restLike, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json; charset=UTF-8' },
				body: JSON.stringify({ kind: kind, id: id, delta: delta }),
			})
			.then(function (res) {
				if (!res.ok) throw new Error('HTTP ' + res.status);
				return res.json();
			});
	}

	function fallbackCopy(text) {
		var ta = document.createElement('textarea');
		ta.value = text;
		ta.setAttribute('readonly', '');
		ta.style.position = 'fixed';
		ta.style.left = '-9999px';
		document.body.appendChild(ta);
		ta.select();
		var ok = false;
		try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
		document.body.removeChild(ta);
		return ok;
	}

	/* 计数显示规则与 PHP paddysun_ns_format_like_count() 一致：0 不显示；1–999 原数；
	   千以上缩写——万以下一位小数（1.1k）、万起取整（12k、999k），百万 / 十亿同理
	   （1.2m、12m）。计数排在心形右侧（样式见 style.css），缩写免得按钮过宽。 */
	function formatCount(n) {
		n = Math.floor(Number(n) || 0);
		if (n < 1) return '';
		if (n < 1000) return String(n);
		var value, unit;
		if (n >= 1000000000) { value = n / 1000000000; unit = 'b'; }
		else if (n >= 1000000) { value = n / 1000000; unit = 'm'; }
		else { value = n / 1000; unit = 'k'; }
		if (value < 9.95) {
			// 万以下：保留一位小数（.0 省略）；9.95 起走下面的取整档
			var tenths = Math.round(value * 10 + 0.000001);
			if (tenths >= 100 || tenths % 10 === 0) return String(Math.floor(tenths / 10)) + unit;
			return Math.floor(tenths / 10) + '.' + (tenths % 10) + unit;
		}
		var out = String(Math.round(value));
		if (out === '1000' && unit !== 'b') return '1' + (unit === 'k' ? 'm' : 'b'); // 取整进位跨档：999.6k → 1m
		return out + unit;
	}

	function renderCount(btn, count) {
		btn.setAttribute('data-np-count', count);
		var span = btn.querySelector('.np-engage__count');
		if (!span) return;
		span.textContent = formatCount(count);
	}

	var bootEls = document.querySelectorAll('.np-engage-boot');
	for (var b = 0; b < bootEls.length; b++) {
		bootEls[b].classList.add('np-engage--on');
	}

	/* ---------- 文章点赞（署名行 / 互动条两处同源同步） ---------- */

	var likeBtns = document.querySelectorAll('.np-engage__like');
	if (likeBtns.length) {
		var postId = likeBtns[0].closest('[data-np-post]');
		postId = postId ? postId.getAttribute('data-np-post') : String(CFG.postId || '');
		var likedMap = store('paddysun-likes');
		var liked = !!(postId && likedMap[postId]);

		function renderLike() {
			for (var i = 0; i < likeBtns.length; i++) {
				var btn = likeBtns[i];
				btn.classList.toggle('is-liked', liked);
				btn.setAttribute('aria-pressed', liked ? 'true' : 'false');
				btn.setAttribute('aria-label', liked ? CFG.unlike : CFG.like);
			}
		}

		for (var i = 0; i < likeBtns.length; i++) {
			(function (btn) {
				btn.addEventListener('click', function () {
					if (btn.classList.contains('is-busy')) return;
					var delta = liked ? -1 : 1;
					for (var j = 0; j < likeBtns.length; j++) likeBtns[j].classList.add('is-busy');
					postLike('post', postId, delta)
						.then(function (data) {
							liked = delta > 0;
							if (postId) {
								if (liked) { likedMap[postId] = 1; } else { delete likedMap[postId]; }
								storeSet('paddysun-likes', likedMap);
							}
							var count = typeof data.count === 'number' ? data.count : null;
							if (count !== null) {
								for (var k = 0; k < likeBtns.length; k++) renderCount(likeBtns[k], count);
							}
							renderLike();
						})
						.catch(function () {
							toast(CFG.failed);
						})
						.then(function () {
							for (var m = 0; m < likeBtns.length; m++) likeBtns[m].classList.remove('is-busy');
						});
				});
			})(likeBtns[i]);
		}
		// 服务端初始计数已含本人历史点赞；这里只同步状态外观
		renderLike();
	}

	/* ---------- 分享：Web Share 优先，复制链接兜底 ---------- */

	var shareBtns = document.querySelectorAll('.np-engage__share');
	for (var s = 0; s < shareBtns.length; s++) {
		(function (btn) {
			btn.addEventListener('click', function () {
				if (btn.classList.contains('is-busy')) return;
				var payload = { title: CFG.title || '', url: CFG.permalink || window.location.href };
				if (navigator.share) {
					btn.classList.add('is-busy');
					navigator.share(payload)
						.then(function () { btn.classList.remove('is-busy'); })
						.catch(function (err) {
							btn.classList.remove('is-busy');
							if (err && err.name === 'AbortError') return; // 用户取消分享面板
							toast(CFG.failed);
						});
					return;
				}
				var text = payload.url;
				if (navigator.clipboard && navigator.clipboard.writeText) {
					btn.classList.add('is-busy');
					navigator.clipboard
						.writeText(text)
						.then(function () { toast(CFG.copied); })
						.catch(function () {
							if (!fallbackCopy(text)) toast(CFG.copyFail); else toast(CFG.copied);
						})
						.then(function () { btn.classList.remove('is-busy'); });
					return;
				}
				if (fallbackCopy(text)) toast(CFG.copied); else toast(CFG.copyFail);
			});
		})(shareBtns[s]);
	}

	/* ---------- 评论点赞：往 .np-comment__actions 插无文字图标按钮 ---------- */
	/* v1.3.0 起暴露 paddysunNSEngagementLikes(root)：评论分页丝滑换页
	 * （comments-page.js）替换评论区后对新区重挂（幂等：已有按钮跳过）。 */

	function mountCommentLikes(root) {
		/* document 没有 .matches（Element 才有）：root 为 document 时降级为
		 * 全页查询（对 document 调 matches 会 TypeError 中断整个脚本——悬浮栏
		 * 与评论点赞全灭的 9461 实测坑）。 */
		var scope = root && typeof root.matches === 'function' ? root : document;
		var commentList = scope === document
			? document.querySelector('.np-comments')
			: (scope.matches('.np-comments') ? scope : scope.querySelector('.np-comments'));
		if (!commentList || !CFG.heartSvg) return;
		var clikeMap = store('paddysun-clikes');

		function commentIdOf(row) {
			var reply = row.querySelector('[data-commentid]');
			if (reply) return reply.getAttribute('data-commentid');
			var li = row.closest('li[id^="comment-"]');
			return li ? li.id.replace(/^comment-/, '') : '';
		}

		var rows = commentList.querySelectorAll('.np-comment');
		for (var r = 0; r < rows.length; r++) {
			(function (row) {
				var actions = row.querySelector('.np-comment__actions');
				var id = commentIdOf(row);
				if (!actions || !id || actions.querySelector('.np-clike')) return;
				var btn = document.createElement('button');
				btn.type = 'button';
				btn.className = 'np-clike';
				btn.setAttribute('aria-pressed', 'false');
				btn.setAttribute('aria-label', CFG.commentLike);
				btn.insertAdjacentHTML('beforeend', CFG.heartSvg);
				var liked = !!clikeMap[id];
				btn.classList.toggle('is-liked', liked);
				btn.setAttribute('aria-pressed', liked ? 'true' : 'false');
				btn.addEventListener('click', function () {
					if (btn.classList.contains('is-busy')) return;
					var delta = btn.classList.contains('is-liked') ? -1 : 1;
					btn.classList.add('is-busy');
					postLike('comment', id, delta)
						.then(function () {
							var liked2 = delta > 0;
							btn.classList.toggle('is-liked', liked2);
							btn.setAttribute('aria-pressed', liked2 ? 'true' : 'false');
							if (liked2) { clikeMap[id] = 1; } else { delete clikeMap[id]; }
							storeSet('paddysun-clikes', clikeMap);
						})
						.catch(function () {
							toast(CFG.failed);
						})
						.then(function () {
							btn.classList.remove('is-busy');
						});
				});
				actions.appendChild(btn);
			})(rows[r]);
		}
	}

	window.paddysunNSEngagementLikes = mountCommentLikes;
	mountCommentLikes(document);

	/* ---------- 左侧悬浮快捷栏 ---------- */

	var rail = document.querySelector('.np-rail');
	if (rail) {
		// 碰撞推开安全网：栏贴视口右缘（bottom 锚），与右侧悬浮目录/广告位
		// （--np-rail-right 内收 ≥78px）天然错位；若目录展开/广告定位后仍
		// 侵入栏区，向左推至障碍左缘外（封顶 25vw 防跨进正文）。
		function positionRail() {
			var rect = rail.getBoundingClientRect();
			if (!rect.width) return;
			rail.style.right = '';
			rect = rail.getBoundingClientRect();
			var vw = window.innerWidth;
			var cap = Math.max(18, vw * 0.25);
			var push = 18;
			var obstacles = document.querySelectorAll('.np-toc--float, .np-ad--rail');
			for (var i = 0; i < obstacles.length; i++) {
				var o = obstacles[i].getBoundingClientRect();
				if (!o.width || !o.height) continue;
				// 两个方向都真的相交才算侵入。栏贴视口右缘，它的右缘几乎永远在障碍左缘之右——
				// 只比这一边等于「纵向重叠就推开」：目录一展开长高、底边压到栏的纵向范围，栏就被
				// 整段推向正文（2026-12-20 生产站报障）。二者横向本就错开，不算侵入。
				var vOverlap = rect.top < o.bottom && o.top < rect.bottom;
				var hOverlap = rect.left < o.right && o.left < rect.right;
				if (vOverlap && hOverlap) {
					push = Math.max(push, Math.min(vw - o.left + 12, cap));
				}
			}
			rail.style.right = push + 'px';
		}

		// 回到顶部：滚深才现（armed 同悬浮目录：下滚约一屏半）
		var deep = false;
		function railUpdate() {
			var nowDeep = window.scrollY >= window.innerHeight * 1.5;
			if (nowDeep !== deep) {
				deep = nowDeep;
				rail.classList.toggle('np-rail--armed', deep);
			}
		}
		// 滚动帧只更新显隐，不读布局。碰撞推开不在滚动里重算：悬浮栏与障碍都是
		// fixed 定位，相对位置不随滚动变，每帧重排只是白读两次布局（强制同步布局）。
		// 重排留给几何可能变化的时机：首帧、resize、目录类名 / 行内样式变化（展开
		// 收起、广告位脚本给它写 top / max-height）、栏自身与障碍的尺寸变化（点赞
		// 计数把栏钮撑宽、字体到位后目录变高、广告渲染出内容）。
		var ticking = false;
		window.addEventListener(
			'scroll',
			function () {
				if (ticking) return;
				ticking = true;
				window.requestAnimationFrame(function () {
					railUpdate();
					ticking = false;
				});
			},
			{ passive: true }
		);
		var relayout = function () {
			railUpdate();
			positionRail();
		};
		window.addEventListener('resize', relayout, { passive: true });
		var toc = document.querySelector('.np-toc--float');
		if (toc && window.MutationObserver) {
			// 目录展开/收起（类切换）即时重排
			new MutationObserver(function () {
				positionRail();
			}).observe(toc, { attributes: true, attributeFilter: ['class', 'style'] });
		}
		if (window.ResizeObserver) {
			var sizeWatch = new ResizeObserver(function () {
				positionRail();
			});
			sizeWatch.observe(rail);
			document.querySelectorAll('.np-toc--float, .np-ad--rail').forEach(function (el) {
				sizeWatch.observe(el);
			});
		}
		relayout();

		// 随机换一篇：7.2+ 且核心随机重定向开启时走核心 /?random 查询形态
		// （Random base 可改名故不用路径形态；np_exclude 携带当前篇，语义由
		// 服务端 paddysun_ns_random_semantics 移植）；randomUrl 为空（7.1 /
		// 站长关闭核心随动）走主题 REST 取 permalink 整页跳转（无预取缓存，
		// no-store 已在端点）。
		var randomBtn = rail.querySelector('.np-rail__random');
		if (randomBtn) {
			randomBtn.addEventListener('click', function () {
				if (randomBtn.classList.contains('is-busy')) return;
				randomBtn.classList.add('is-busy');
				if (CFG.randomUrl) {
					window.location.assign(CFG.randomUrl + '&np_exclude=' + encodeURIComponent(CFG.postId || 0));
					return;
				}
				var url = CFG.restRandom + (CFG.restRandom.indexOf('?') > -1 ? '&' : '?') + 'exclude=' + encodeURIComponent(CFG.postId || 0);
				window.fetch(url, { credentials: 'same-origin' })
					.then(function (res) {
						if (!res.ok) throw new Error('HTTP ' + res.status);
						return res.json();
					})
					.then(function (data) {
						if (data && data.link) {
							window.location.assign(data.link);
							return;
						}
						throw new Error('no link');
					})
					.catch(function () {
						randomBtn.classList.remove('is-busy');
						toast(CFG.failed);
					});
			});
		}

		// 回到顶部：平滑滚回页顶（reduced-motion 走自动）
		var topBtn = rail.querySelector('.np-rail__top');
		if (topBtn) {
			topBtn.addEventListener('click', function () {
				var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
				window.scrollTo({ top: 0, behavior: reduce ? 'auto' : 'smooth' });
			});
		}

		// 去读者来信：评论区滚动定位（reduced-motion 走自动）
		var commentsBtn = rail.querySelector('.np-rail__tocomments');
		if (commentsBtn) {
			commentsBtn.addEventListener('click', function () {
				var target = document.querySelector('.np-comments');
				if (!target) return;
				var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
				target.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'start' });
			});
		}
	}
})();
