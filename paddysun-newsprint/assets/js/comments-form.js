/* Paddysun Newsprint · 评论表单渐进增强（1.2.0 投递凭单）。
 *
 * 无 JS 时表单照常可用：四角合拢靠 CSS 的 :focus-within，按钮式勾选靠 :checked，
 * 都不依赖本脚本。脚本只做三件事：
 *   1. 正文区随内容自增高（封顶 60vh，超出后内部滚动）；
 *   2. 提交反馈：按钮文案变「投递中…」并禁用，防重复提交；读屏播报；
 *      同一 submit 事件里有第三方脚本 preventDefault() 时不进入提交态
 *      （禁用推迟到事件处理结束后复核）；60 秒兜底自动复位；
 *      浏览器「后退」从缓存恢复页面时复位（否则 Firefox 里按钮会一直停在禁用态）；
 *   3. 勾了「回信通知」但邮箱为空：给一行提示，不拦截提交（服务端仍需兜底）。
 * 文案经 wp_localize_script（PADDYSUN_COMMENT_FORM）注入，可译。
 * 加载条件与 comments-fold.js 相同（文章页且评论开放或有评论）；
 * 不依赖核心 comment-reply.js。末尾把初始化函数挂在 window 上：
 * 页面上后来才出现的表单（如懒加载的评论区）再调一次即可。
 */
(function () {
	'use strict';

	var L = window.PADDYSUN_COMMENT_FORM || {};
	var busyText  = L.busy || '';
	var sending   = L.sending || '';
	var needEmail = L.needEmail || '';

	/* window 级监听（resize / pageshow）整个页面只挂一次。评论分页换页
	 * （comments-page.js）每换一页就再调一次 paddysunNSCommentsForm()，若逐表单往
	 * window 上挂，每换一页就多一对监听，换下来的旧表单连同闭包一起滞留。这里登记
	 * 活着的表单，事件到了统一遍历；已被换页换下的（不在文档里了）在下次初始化时清出。 */
	var live = [];
	var listening = false;

	function forget(st) {
		window.clearTimeout(st.busyTimer);
		window.clearTimeout(st.fallbackTimer);
	}

	function prune() {
		for (var i = live.length - 1; i >= 0; i--) {
			if (!live[i].form.isConnected) {
				forget(live[i]);
				live.splice(i, 1);
			}
		}
	}

	/* 事件到了遍历当前在文档里的表单。这里只跳过、不清出——被第三方脚本挪动（移出再
	   插回）的表单插回后还要能用；清出只在 paddysunNSCommentsForm() 开头做。 */
	function eachLive(fn) {
		for (var i = 0; i < live.length; i++) {
			if (live[i].form.isConnected) fn(live[i]);
		}
	}

	function listenOnce() {
		if (listening) return;
		listening = true;
		window.addEventListener('resize', function () {
			eachLive(function (st) {
				if (st.grow) st.grow();
			});
		});
		window.addEventListener('pageshow', function (event) {
			// 复位对登记过的表单都做（含暂时被挪出文档的），与原先逐表单挂监听时一致
			for (var i = 0; i < live.length; i++) {
				window.clearTimeout(live[i].busyTimer);
				if (event.persisted) live[i].reset();
			}
		});
	}

	/* 一张表单只初始化一次（data-np-ready 标记）；换入新表单后可再次整体调用 */
	function paddysunNSCommentsForm() {
		prune();
		document.querySelectorAll('.np-comments .comment-form').forEach(function (form) {
			if (form.dataset.npReady) { return; }
			form.dataset.npReady = '1';
			var st = { form: form, grow: null, reset: null, busyTimer: 0, fallbackTimer: 0 };
			live.push(st);

			var elements = form.elements;
			var area   = elements && elements.comment ? elements.comment : null;
			var submit = elements && elements.submit ? elements.submit : null;
			var idleText = submit ? submit.value : '';

			/* 1. 自增高 */
			if (area) {
				var grow = function () {
					var cap = Math.round(window.innerHeight * 0.6);
					/* 先回到样式表给的基准高度（height: 142px），再按内容量实际需要的高度 */
					area.style.height = '';
					area.style.overflowY = 'hidden';
					var need = area.scrollHeight + 1;          /* scrollHeight 取整，补 1px 防止末行被裁 */
					var capped = need > cap;
					area.style.height = (capped ? cap : need) + 'px';
					area.style.overflowY = capped ? 'auto' : 'hidden';
				};
				area.addEventListener('input', grow);
				st.grow = grow;                       /* resize 由上面的统一监听驱动 */
				form.classList.add('np-autogrow');   /* 无 JS 时仍是 resize: vertical */
				grow();
			}

			/* 读屏播报用的状态行 */
			var status = form.querySelector('.np-slip__status');
			if (!status) {
				status = document.createElement('p');
				status.className = 'np-slip__status screen-reader-text';
				status.setAttribute('role', 'status');
				form.appendChild(status);
			}
			var say = function (text) { status.textContent = text; };

			/* 2. 提交反馈 */
			var reset = function () {
				window.clearTimeout(st.fallbackTimer);
				form.classList.remove('is-submitting');
				form.removeAttribute('aria-busy');
				if (submit) {
					submit.disabled = false;
					submit.value = idleText;
				}
			};
			var arm = function () {
				form.classList.add('is-submitting');
				form.setAttribute('aria-busy', 'true');
				if (submit) {
					submit.disabled = true;
					submit.value = busyText || idleText;
				}
				say(sending);
				/* 兜底（R2-18）：第三方脚本拦下提交（AJAX 评论、前端校验、蜜罐）
				   之后如果不复位也不跳转，按钮会永远停在「投递中…」。60 秒自动
				   复位一次；正常提交时页面先跳转，本计时器没有机会触发。 */
				window.clearTimeout(st.fallbackTimer);
				st.fallbackTimer = window.setTimeout(reset, 60000);
			};
			st.reset = reset;
			form.addEventListener('submit', function (event) {
				/* 浏览器原生校验通过后才会触发 submit，所以这里不需要再校验。
				   第三方脚本可能在同一事件里 preventDefault() 取消提交：先别
				   禁用，推迟到本轮事件处理全部结束（setTimeout 0）后复核
				   defaultPrevented——被拦截就不进入提交态，按钮不复位卡死。 */
				window.clearTimeout(st.busyTimer);
				st.busyTimer = window.setTimeout(function () {
					if (event.defaultPrevented) { return; }
					arm();
				}, 0);
			});

			/* 3. 勾了回信通知却没填邮箱（登录态没有邮箱框，这段自然不生效） */
			var notify = form.querySelector('.comment-form-notify input[type="checkbox"]');
			var email  = form.querySelector('.comment-form-email input[type="email"]');
			var hint   = form.querySelector('.np-opt__hint');
			if (notify && email && hint) {
				var sync = function () {
					hint.textContent = (notify.checked && !email.value.trim()) ? needEmail : '';
				};
				notify.addEventListener('change', sync);
				email.addEventListener('input', sync);
				hint.addEventListener('click', function () { email.focus(); });
				sync();
			}
		});
		listenOnce();
	}

	paddysunNSCommentsForm();
	window.paddysunNSCommentsForm = paddysunNSCommentsForm;
})();
