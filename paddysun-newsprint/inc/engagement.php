<?php
/**
 * Paddysun Newsprint — 文章互动层（v1.3.0）：点赞 / 分享 / 悬浮快捷栏 / 同版文章。
 *
 * 五件事：
 * 1. Phosphor Regular 内联图标表（paddysun_ns_icon）：无文字标签图标，
 *    语义由宿主 aria-label 承担；零请求（与 header/footer 复制按钮同模式）。
 * 2. 文章互动按钮（paddysun_ns_engage_buttons）：标题署名行与评论区上方两处
 *    同源渲染，服务端带初始计数（data-np-count）；容器挂 np-engage-boot，
 *    engagement.js 就绪后现身（np-copymd-boot 同款渐进增强，无 JS 零残留）。
 * 3. 右下悬浮快捷栏（paddysun_ns_engage_rail）：回主页 / 随机换一篇 / 去读者
 *    来信 / 点赞 / 分享 / 回到顶部（滚深才现，常驻占位不推移他钮；视口贴边
 *    与右侧悬浮目录/广告位天然错位，侵入即 JS 推开）。
 * 4. REST 端点（命名空间沿 paddysun/v1）：
 *      POST /like         匿名点赞切换（delta=+1/-1），计数落 _paddysun_ns_likes
 *      GET  /random-post  随机已发布文章 permalink（排除当前篇）
 *    匿名写无 nonce 为主题既有口径（缓存页），校验靠 kind 白名单 + 十进制
 *    正整数 ID + delta 白名单 + 对象公开性；计数 clamp >= 0。点赞是互动数据，**不推
 *    content stamp**——初始计数在边缘缓存里滞后（s-maxage 600）为接受口径，
 *    点击反馈是即时的（本地）。点赞没有防刷 / 限流（计数可被脚本刷动）同为
 *    已接受口径：参数校验只保证不越权、不写坏数据，不保证计数真实。
 * 5. 同版文章（评论区后）由 patterns/article-related.php 自跑 WP_Query 直出
 *    （/blog 年历清单样式，首个分类最近 3 篇排除自身），无过滤器参与。
 *
 * @package Paddysun_Newsprint
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const PADDYSUN_NS_LIKE_META = '_paddysun_ns_likes';

/**
 * REST 参数必须是明确的十进制正整数，避免 is_numeric() 的隐式截断。
 */
function paddysun_ns_is_positive_decimal_id( $value ) {
	return ( is_int( $value ) && $value > 0 )
		|| ( is_string( $value ) && preg_match( '/^[1-9][0-9]*$/', $value ) );
}

/**
 * 点赞只接受两个明确的增量值；REST query/form 参数通常是字符串。
 */
function paddysun_ns_is_valid_like_delta( $value ) {
	return 1 === $value || -1 === $value || '1' === $value || '-1' === $value;
}

/**
 * 点赞计数的显示文本（站长 2026-12-14 定的口径）：
 * 0 不显示；1–999 原数；千以上缩写——万以下保留一位小数（1.1k）、万起取整（12k、
 * 999k），百万 / 十亿同理（1.2m、12m）；取整进位跨档（999.6k）显示 1m。
 * 前端 engagement.js 的 formatCount 是同一规则，改这里须同步改那边。
 *
 * @param int $count 计数。
 * @return string 显示文本（空串 / 数字 / 带单位缩写）。
 */
function paddysun_ns_format_like_count( $count ) {
	$count = (int) $count;
	if ( $count < 1 ) {
		return '';
	}
	if ( $count < 1000 ) {
		return (string) $count;
	}
	if ( $count >= 1000000000 ) {
		$value = $count / 1000000000;
		$unit  = 'b';
	} elseif ( $count >= 1000000 ) {
		$value = $count / 1000000;
		$unit  = 'm';
	} else {
		$value = $count / 1000;
		$unit  = 'k';
	}
	if ( $value < 9.95 ) {
		// 万以下：保留一位小数（.0 省略）；9.95 起走下面的取整档
		$tenths = (int) round( $value * 10 + 0.000001 );
		if ( $tenths >= 100 || 0 === $tenths % 10 ) {
			return (string) intdiv( $tenths, 10 ) . $unit;
		}
		return (string) intdiv( $tenths, 10 ) . '.' . ( $tenths % 10 ) . $unit;
	}
	$out = (string) (int) round( $value );
	if ( '1000' === $out && 'b' !== $unit ) {
		return '1' . ( 'k' === $unit ? 'm' : 'b' ); // 取整进位跨档：999.6k → 1m
	}
	return $out . $unit;
}

/**
 * 点赞钮里的计数元素：显示文本按 paddysun_ns_format_like_count()。计数排在
 * 心形右侧（样式见 style.css），宽度不受心形约束，所以不挂任何字号档位类。
 *
 * @param int $count 计数。
 * @return string span 元素。
 */
function paddysun_ns_like_count_html( $count ) {
	return '<span class="np-engage__count">' . esc_html( paddysun_ns_format_like_count( $count ) ) . '</span>';
}

/*
------------------------------------------------------------
 * 1. 图标表（Phosphor Regular，MIT，见 resource-licenses.json）
 * ---------------------------------------------------------- */

/**
 * 内联装饰图标。纯装饰（aria-hidden），语义由调用方的 aria-label 承担。
 *
 * @param string $name heart|share-network|house-line|shuffle|chat-circle-text|arrow-up|check。
 * @return string SVG 片段，未知名称返回空串。
 */
function paddysun_ns_icon( $name ) {
	static $icons = null;
	if ( null === $icons ) {
		$icons = array(
			'heart'            => '<svg class="np-icon" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 256"><path d="M128,224S24,168,24,102A54,54,0,0,1,78,48c22.59,0,41.94,12.31,50,32,8.06-19.69,27.41-32,50-32a54,54,0,0,1,54,54C232,168,128,224,128,224Z" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="16"/></svg>',
			'share-network'    => '<svg class="np-icon" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 256"><circle cx="64" cy="128" r="32" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="16"/><circle cx="176" cy="200" r="32" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="16"/><circle cx="176" cy="56" r="32" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="16"/><line x1="149.09" y1="73.3" x2="90.91" y2="110.7" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="16"/><line x1="90.91" y1="145.3" x2="149.09" y2="182.7" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="16"/></svg>',
			'house-line'       => '<svg class="np-icon" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 256"><line x1="16" y1="216" x2="240" y2="216" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="16"/><polyline points="152 216 152 152 104 152 104 216" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="16"/><line x1="40" y1="116.69" x2="40" y2="216" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="16"/><line x1="216" y1="216" x2="216" y2="116.69" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="16"/><path d="M24,132.69l98.34-98.35a8,8,0,0,1,11.32,0L232,132.69" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="16"/></svg>',
			'shuffle'          => '<svg class="np-icon" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 256"><path d="M32,72H55.06a64,64,0,0,1,52.08,26.8l41.72,58.4A64,64,0,0,0,200.94,184H232" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="16"/><polyline points="208 48 232 72 208 96" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="16"/><polyline points="208 160 232 184 208 208" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="16"/><path d="M147.66,100.47l1.2-1.67A64,64,0,0,1,200.94,72H232" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="16"/><path d="M32,184H55.06a64,64,0,0,0,52.08-26.8l1.2-1.67" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="16"/></svg>',
			'chat-circle-text' => '<svg class="np-icon" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 256"><line x1="96" y1="112" x2="160" y2="112" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="16"/><line x1="96" y1="144" x2="160" y2="144" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="16"/><path d="M79.93,211.11a96,96,0,1,0-35-35h0L32.42,213.46a8,8,0,0,0,10.12,10.12l37.39-12.47Z" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="16"/></svg>',
			'arrow-up'         => '<svg class="np-icon" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 256"><line x1="128" y1="216" x2="128" y2="40" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="16"/><polyline points="56 112 128 40 200 112" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="16"/></svg>',
			'check'            => '<svg class="np-icon" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 256"><polyline points="40 144 96 200 224 72" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="16"/></svg>',
		);
	}
	return isset( $icons[ $name ] ) ? $icons[ $name ] : '';
}

/*
------------------------------------------------------------
 * 2. 文章互动按钮（标题旁 byline / 评论区上方 bar 两处同源）
 * ---------------------------------------------------------- */

/**
 * 点赞 + 分享按钮组。初始计数服务端渲染（边缘缓存下最多滞后一个缓存窗口，
 * 点击反馈为本地即时）；无 JS 时容器整体不输出（boot 机制，见文件头）。
 *
 * @param string $context byline|bar。
 * @return string HTML，非公开文章返回空串。
 */
function paddysun_ns_engage_buttons( $context = 'bar' ) {
	$post_id = get_the_ID();
	$post    = $post_id ? get_post( $post_id ) : null;
	if ( ! $post || 'post' !== $post->post_type || '' !== $post->post_password || 'publish' !== $post->post_status ) {
		return '';
	}
	$count = (int) get_post_meta( $post_id, PADDYSUN_NS_LIKE_META, true );
	$html  = '<div class="np-engage np-engage--' . esc_attr( $context ) . ' np-engage-boot" data-np-post="' . (int) $post_id . '">';
	$html .= '<button type="button" class="np-engage__btn np-engage__like" data-np-count="' . (int) $count . '" aria-pressed="false" aria-label="' . esc_attr__( '点赞本文', 'paddysun-newsprint' ) . '">'
		. paddysun_ns_icon( 'heart' )
		. paddysun_ns_like_count_html( $count )
		. '</button>';
	$html .= '<button type="button" class="np-engage__btn np-engage__share" aria-label="' . esc_attr__( '分享本文', 'paddysun-newsprint' ) . '">'
		. paddysun_ns_icon( 'share-network' )
		. '</button>';
	$html .= '</div>';
	return $html;
}

/*
------------------------------------------------------------
 * 3. 左侧悬浮快捷栏（回主页 / 随机换一篇 / 去读者来信 / 回到顶部）
 * ---------------------------------------------------------- */

/**
 * 悬浮快捷栏。house-line 是纯链接（无 JS 也可用，但整栏受 boot 门控，
 * 无 JS 时不出现）；回到顶部按钮由 CSS 默认隐藏、JS 在滚深后给栏加
 * np-rail--armed 现身（悬浮目录 armed 同款）。
 *
 * @return string HTML，非公开文章返回空串。
 */
function paddysun_ns_engage_rail() {
	$post_id = get_the_ID();
	$post    = $post_id ? get_post( $post_id ) : null;
	if ( ! $post || 'post' !== $post->post_type || '' !== $post->post_password || 'publish' !== $post->post_status ) {
		return '';
	}
	$count = (int) get_post_meta( $post_id, PADDYSUN_NS_LIKE_META, true );
	$html  = '<nav class="np-rail np-engage-boot" aria-label="' . esc_attr__( '文章快捷操作', 'paddysun-newsprint' ) . '">';
	$html .= '<a class="np-rail__btn np-rail__home" href="' . esc_url( home_url( '/' ) ) . '" aria-label="' . esc_attr__( '回到主页', 'paddysun-newsprint' ) . '">' . paddysun_ns_icon( 'house-line' ) . '</a>';
	$html .= '<button type="button" class="np-rail__btn np-rail__random" aria-label="' . esc_attr__( '随机换一篇', 'paddysun-newsprint' ) . '">' . paddysun_ns_icon( 'shuffle' ) . '</button>';
	$html .= '<button type="button" class="np-rail__btn np-rail__tocomments" aria-label="' . esc_attr__( '去读者来信', 'paddysun-newsprint' ) . '">' . paddysun_ns_icon( 'chat-circle-text' ) . '</button>';
	// 点赞/分享与署名行按钮同类（np-engage__like/__share），engagement.js 自动同源同步
	$html .= '<button type="button" class="np-rail__btn np-rail__like np-engage__like" data-np-count="' . (int) $count . '" aria-pressed="false" aria-label="' . esc_attr__( '点赞本文', 'paddysun-newsprint' ) . '">'
		. paddysun_ns_icon( 'heart' )
		. paddysun_ns_like_count_html( $count )
		. '</button>';
	$html .= '<button type="button" class="np-rail__btn np-rail__share np-engage__share" aria-label="' . esc_attr__( '分享本文', 'paddysun-newsprint' ) . '">' . paddysun_ns_icon( 'share-network' ) . '</button>';
	// 回到顶部：常驻占位（visibility 而非 display），现身不推移其他按钮
	$html .= '<button type="button" class="np-rail__btn np-rail__top" aria-label="' . esc_attr__( '回到顶部', 'paddysun-newsprint' ) . '">' . paddysun_ns_icon( 'arrow-up' ) . '</button>';
	$html .= '</nav>';
	return $html;
}

/*
------------------------------------------------------------
 * 3b. 评论分页导航（站长 2026-12-07）：核心 comments-pagination 块在本
 *     版 WP 的块上下文里拿不到分页总数，prev/next 恒为空壳（9461 实测）。
 *     这里按 core 同口径自算（顶层评论数 / 每页条数），用
 *     paginate_comments_links（显式 total/current）直出页码导航，
 *     URL 与核心一致（/permalink/comment-page-N/），丝滑换页照常拦截。
 * ---------------------------------------------------------- */

/**
 * 评论分页导航。分页功能关闭或不足两页时返回空串（不输出空壳）。
 *
 * @return string HTML。
 */
function paddysun_ns_comments_pager() {
	$post_id = get_the_ID();

	if ( ! $post_id || ! get_option( 'page_comments' ) ) {
		return '';
	}
	$per = max( 1, (int) get_option( 'comments_per_page', 50 ) );
	global $wpdb;
	$top   = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_post_ID = %d AND comment_approved = '1' AND comment_parent = 0",
			$post_id
		)
	);
	$pages = (int) ceil( $top / $per );
	if ( $pages < 2 ) {
		return '';
	}
	$cpage = (int) get_query_var( 'cpage' );
	if ( $cpage < 1 ) {
		// 默认视图（URL 无分页段）= newest 时落在最后一页（最新），oldest 时第 1 页
		$cpage = ( get_option( 'default_comments_page', 'newest' ) === 'newest' ) ? $pages : 1;
	}
	$links = paginate_comments_links(
		array(
			'total'     => $pages,
			'current'   => $cpage,
			'prev_text' => '&laquo; ' . __( '上一页', 'paddysun-newsprint' ),
			'next_text' => __( '下一页', 'paddysun-newsprint' ) . ' &raquo;',
			'mid_size'  => 1,
			'echo'      => false,
		)
	);

	if ( ! is_string( $links ) || '' === $links ) {
		return '';
	}
	return '<nav class="np-comments-pager" aria-label="' . esc_attr__( '评论分页', 'paddysun-newsprint' ) . '">' . $links . '</nav>';
}

/*
------------------------------------------------------------
 * 3a. WP 7.2 核心 /random/ 随机端点语义移植（站长裁决 2026-12-09：
 *     对接核心端点并移植主题语义；主题 REST 端点保留作 7.1 与站长
 *     关闭核心随动时的兜底）。核心默认口径已是「仅无密码已发布文、忽略
 *     置顶」（wp_random_content_pre_get_posts()），本回调只补 ?np_exclude
 *     排除当前篇；不改写 post_type，以免连带改写核心 /random/{文章类型}/
 *     归档随机端点。注册处用
 *     function_exists 守卫：7.1 无 wp_is_random_content_query() 自然
 *     短路，无 WP 桩的单测/静态分析环境同样短路。
 * ---------------------------------------------------------- */

/**
 * WP 7.2 核心 /random/ 随机选择语义移植：不改写文章类型（/?random 默认即
 * 文章）、跳过密码文、忽略置顶、支持 ?np_exclude=<id> 排除当前篇（与主题
 * REST 端点同口径）。
 *
 * @param WP_Query $query 当前查询。
 */
function paddysun_ns_random_semantics( WP_Query $query ) {
	if ( ! wp_is_random_content_query( $query ) ) {
		return; // 首行守卫：该函数内部已限定主查询 + GET/HEAD，此处防误伤次级查询
	}
	if ( ! apply_filters( 'paddysun_ns_random_semantics', true ) ) {
		return; // 站长可整体退回核心默认口径
	}
	$query->set( 'has_password', false );
	$query->set( 'ignore_sticky_posts', true );
	$exclude = isset( $_GET['np_exclude'] ) ? sanitize_text_field( wp_unslash( $_GET['np_exclude'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- 只读排除参数（公开退订链接同口径）：合法值消毒后使用，非法值直接忽略、核心随机口径照常。
	if ( paddysun_ns_is_positive_decimal_id( $exclude ) ) {
		/*
		 * 全站可选文章仅当前一篇时不排除：核心随机查询落空会 404，而主题 REST
		 * 兜底对同一情形是回退自身（跳转无环）——两条路径保持同一契约。
		 */
		$counts = wp_count_posts( 'post' );
		if ( ! $counts || (int) $counts->publish > 1 ) {
			$query->set( 'post__not_in', array( (int) $exclude ) );
		}
	}
}
if ( function_exists( 'wp_is_random_content_query' ) ) {
	add_action( 'pre_get_posts', 'paddysun_ns_random_semantics' );
}

/*
------------------------------------------------------------
 * 4. REST 端点
 * ---------------------------------------------------------- */

/**
 * 注册 REST 路由（命名空间沿 paddysun/v1，先例 markdown-support.php）。
 */
function paddysun_ns_register_engagement_rest() {
	register_rest_route(
		'paddysun/v1',
		'/like',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'permission_callback' => '__return_true', // 匿名点赞：校验在回调内（公开写，无登录态可验）
			'callback'            => 'paddysun_ns_rest_like',
			'args'                => array(
				'kind'  => array(
					'required'          => true,
					'validate_callback' => function ( $p ) {
						return is_string( $p ) && in_array( $p, array( 'post', 'comment' ), true );
					},
				),
				'id'    => array(
					'required'          => true,
					'validate_callback' => function ( $p ) {
						return paddysun_ns_is_positive_decimal_id( $p );
					},
				),
				'delta' => array(
					'required'          => true,
					'validate_callback' => function ( $p ) {
						return paddysun_ns_is_valid_like_delta( $p );
					},
				),
			),
		)
	);
	register_rest_route(
		'paddysun/v1',
		'/random-post',
		array(
			'methods'             => WP_REST_Server::READABLE,
			'permission_callback' => '__return_true',
			'callback'            => 'paddysun_ns_rest_random_post',
			'args'                => array(
				'exclude' => array(
					'required'          => false,
					'validate_callback' => function ( $p ) {
						return '' === $p || paddysun_ns_is_positive_decimal_id( $p );
					},
				),
			),
		)
	);
}
add_action( 'rest_api_init', 'paddysun_ns_register_engagement_rest' );

/**
 * 点赞切换：kind + id + delta(+1/-1)。计数只增减、clamp >= 0；
 * 并发下读改写极端情况可能丢一次计数（匿名点赞容忍，见文件头口径）。
 */
function paddysun_ns_rest_like( WP_REST_Request $request ) {
	$kind  = $request->get_param( 'kind' );
	$id    = (int) $request->get_param( 'id' );
	$delta = (int) $request->get_param( 'delta' );
	$delta = ( $delta < 0 ) ? -1 : 1;

	if ( 'post' === $kind ) {
		$post = get_post( $id );
		if ( ! $post || 'post' !== $post->post_type || 'publish' !== $post->post_status || '' !== $post->post_password ) {
			// 非公开一律 404，不泄露存在性差异（同 markdown 端点口径）
			return new WP_Error( 'paddysun_not_found', __( '内容不存在或未公开', 'paddysun-newsprint' ), array( 'status' => 404 ) );
		}
		$count = (int) get_post_meta( $id, PADDYSUN_NS_LIKE_META, true );
		$count = max( 0, $count + $delta );
		update_post_meta( $id, PADDYSUN_NS_LIKE_META, $count );
	} else {
		$comment = get_comment( $id );
		if ( ! $comment || '1' !== (string) $comment->comment_approved ) {
			return new WP_Error( 'paddysun_not_found', __( '内容不存在或未公开', 'paddysun-newsprint' ), array( 'status' => 404 ) );
		}
		$parent = get_post( $comment->comment_post_ID );
		if ( ! $parent || 'publish' !== $parent->post_status || '' !== $parent->post_password || 'post' !== $parent->post_type ) {
			return new WP_Error( 'paddysun_not_found', __( '内容不存在或未公开', 'paddysun-newsprint' ), array( 'status' => 404 ) );
		}
		$count = (int) get_comment_meta( $id, PADDYSUN_NS_LIKE_META, true );
		$count = max( 0, $count + $delta );
		update_comment_meta( $id, PADDYSUN_NS_LIKE_META, $count );
	}

	nocache_headers();
	return rest_ensure_response(
		array(
			'kind'  => $kind,
			'id'    => $id,
			'count' => $count,
		)
	);
}

/**
 * 随机已发布文章（排除当前篇）。每次请求结果不同，no-store；
 * 全站无可选文章时 404（客户端保持原状即可）。
 *
 * 两段式 offset 采样（issue #5 部分吸收）：弃 orderby=rand（全表扫描 +
 * filesort，与核心 /random/ 同一审计结论），第一段取 found_posts 计数、
 * 第二段按 wp_rand 偏移取一篇。全走 WP_Query（Polylang / WPML 等语言
 * 过滤与 pre_get_posts 语义不破），不写裸 SQL、不新增表。
 */
function paddysun_ns_rest_random_post( WP_REST_Request $request ) {
	$exclude = absint( $request->get_param( 'exclude' ) );

	$base   = array(
		'post_type'           => 'post',
		'post_status'         => 'publish',
		'has_password'        => false,
		'ignore_sticky_posts' => true,
		'posts_per_page'      => 1,
		'fields'              => 'ids',
	);
	$not_in = $exclude ? array( $exclude ) : array();

	// 第一段：候选总数（no_found_rows=false 才有 found_posts）
	$count_query = new WP_Query(
		array_merge(
			$base,
			array(
				'no_found_rows' => false,
				'post__not_in'  => $not_in,
			)
		)
	);
	$total       = (int) $count_query->found_posts;

	$target = 0;
	if ( $total > 0 ) {
		// 第二段：随机偏移取一篇
		$offset    = wp_rand( 0, $total - 1 );
		$pick_args = array_merge(
			$base,
			array(
				'no_found_rows' => true,
				'post__not_in'  => $not_in,
				'offset'        => $offset,
			)
		);
		$pick      = new WP_Query( $pick_args );
		if ( empty( $pick->posts ) && $offset > 0 ) {
			// 删除竞态：偏移落在已被删除的尾部区间 → 钳位重试一次
			$pick_args['offset'] = $offset - 1;
			$pick                = new WP_Query( $pick_args );
		}
		if ( ! empty( $pick->posts ) ) {
			$target = (int) $pick->posts[0];
		}
	}

	if ( ! $target ) {
		/*
		 * 兜底最新一篇（同条件、不排除、date 降序）：候选计数为空 = 空站
		 * 或全站仅剩当前一篇被排除（此时兜底即当前篇自身，跳转无环）；
		 * 偏移双重竞态仍空时亦归此路，优雅降级优于 404。 */
		$fallback = new WP_Query(
			array_merge(
				$base,
				array(
					'no_found_rows' => true,
					'orderby'       => 'date',
					'order'         => 'DESC',
				)
			)
		);
		if ( ! empty( $fallback->posts ) ) {
			$target = (int) $fallback->posts[0];
		}
	}

	if ( ! $target ) {
		return new WP_Error( 'paddysun_not_found', __( '没有可选文章', 'paddysun-newsprint' ), array( 'status' => 404 ) );
	}

	nocache_headers();
	return rest_ensure_response( array( 'link' => get_permalink( $target ) ) );
}
