<?php
/**
 * 评论回信通知（1.2.0 新增，方案四）。
 *
 * 核心从不给「被回复的评论人」发信（调研 A1）；本文件补上这封信：
 * 评论者在评论区勾选「有人回信时邮件通知我」（游客与登录用户都显示，
 * 永不预勾选），其评论收到**已批准的回复**时收到一封报纸风通知，
 * 只发一次、可退订（退订链接先出确认页、POST 确认才生效，防邮件扫描器
 * 预取误退订）、可在「外观 → 邮件」整体关闭。
 *
 * 触发器（调研 A3.8，勿改）：
 *  - comment_post：前台表单 / 后台内联回复，入库即已批准；
 *  - transition_comment_status：后来才批准（行内/批量/编辑页/回收站与垃圾站
 *    恢复/REST 更新），两种数据库上都只在真变化时触发；
 *  - rest_insert_comment：REST 直接创建已批准评论的路径（不触发 comment_post）。
 * 去重：在**回复**评论上先写唯一评论元标记，写不进去说明已通知过。
 * 不用 wp_set_comment_status / edit_comment / comment_approved_comment。
 *
 * 勾选标记：preprocess_comment 里读 $_POST（REST 不经过该过滤器），经
 * $commentdata['comment_meta'] 随入库落成唯一评论元——只是布尔，不含额外
 * 个人信息；收件邮箱即评论自身邮箱（带 user_id 的评论优先取账号当前邮箱）。
 *
 * Reply-To（方案 3.7）：固定站长邮箱（未填则不设，落回发件地址），绝不填
 * 回复者邮箱。
 *
 * @package Paddysun_Newsprint
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* 订阅标记（父评论上的回执）；退订即删除此元。 */
const PADDYSUN_NS_RECEIPT_META = 'paddysun_ns_receipt';
/* 「已通知」去重标记（回复评论上）。 */
const PADDYSUN_NS_NOTIFIED_META = '_paddysun_ns_reply_notified';

/*
------------------------------------------------------------
 * 评论区「回执」选项：comment_form_default_fields 自定义键
 * （comment_form_before_fields / after_fields 对登录用户不触发，不能用）
 * ---------------------------------------------------------- */

/**
 * 注入「回执」字段。新键不在核心 $original_fields 里：游客态渲染在
 * 「记住」之后、登录态在正文区之后，都在提交钮之前。永不预勾选，不含 nonce。
 *
 * @param array $fields 字段表。
 * @return array
 */
function paddysun_ns_notify_form_field( $fields ) {
	if ( ! paddysun_ns_mail_settings( 'notify_enabled' ) ) {
		return $fields;
	}
	$fields['paddysun_ns_notify'] = sprintf(
		'<p class="comment-form-notify"><input id="paddysun-ns-notify" name="paddysun_ns_notify" type="checkbox" value="1" aria-describedby="paddysun-ns-notify-hint" /> <label for="paddysun-ns-notify"><span class="np-opt__face np-opt__face--stamp" aria-hidden="true">%1$s</span><span class="np-opt__text">%2$s<span class="np-opt__note">%3$s</span></span></label> <span id="paddysun-ns-notify-hint" class="np-opt__hint" role="status"></span></p>',
		esc_html__( '回执', 'paddysun-newsprint' ),
		esc_html__( '有人回信时邮件通知我', 'paddysun-newsprint' ),
		esc_html__( '可随时退订', 'paddysun-newsprint' )
	);
	return $fields;
}
add_filter( 'comment_form_default_fields', 'paddysun_ns_notify_form_field', 20 );

/**
 * 勾选状态 → 评论元（随 wp_new_comment 入库自动落成唯一标记）。
 * 没有邮箱就不写（通知无处可发，别留死标记）。REST 创建不经过本过滤器。
 *
 * @param array $commentdata 评论数据。
 * @return array
 */
function paddysun_ns_notify_capture_optin( $commentdata ) {
	if ( ! paddysun_ns_mail_settings( 'notify_enabled' ) ) {
		return $commentdata;
	}
	$optin = isset( $_POST['paddysun_ns_notify'] ) ? wp_unslash( $_POST['paddysun_ns_notify'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- 前台公开表单，语义即勾选本身。
	if ( empty( $optin ) ) {
		return $commentdata;
	}
	$email = isset( $commentdata['comment_author_email'] ) ? (string) $commentdata['comment_author_email'] : '';
	if ( '' === $email && ! empty( $commentdata['user_id'] ) ) {
		$user  = get_userdata( (int) $commentdata['user_id'] );
		$email = $user ? $user->user_email : '';
	}
	if ( '' === $email || ! is_email( $email ) ) {
		return $commentdata;
	}
	$commentdata['comment_meta'][ PADDYSUN_NS_RECEIPT_META ] = 1;
	return $commentdata;
}
add_filter( 'preprocess_comment', 'paddysun_ns_notify_capture_optin', 20 );

/*
------------------------------------------------------------
 * 触发器：三处，去重后发信
 * ---------------------------------------------------------- */

add_action( 'comment_post', 'paddysun_ns_notify_on_comment_post', 20, 2 );
add_action( 'transition_comment_status', 'paddysun_ns_notify_on_transition', 20, 3 );
add_action( 'rest_insert_comment', 'paddysun_ns_notify_on_rest', 20, 3 );

/**
 * comment_post：入库即已批准才发（待审的等 transition）。
 *
 * @param int        $comment_id 评论 ID。
 * @param int|string $approved 批准状态。
 * @return void
 */
function paddysun_ns_notify_on_comment_post( $comment_id, $approved ) {
	if ( '1' === (string) $approved ) {
		paddysun_ns_notify_maybe_send( (int) $comment_id );
	}
}

/**
 * transition_comment_status：变为 approved 的那一刻发。
 *
 * @param string     $new_status 新状态。
 * @param string     $old_status 旧状态。
 * @param WP_Comment $comment    评论对象。
 * @return void
 */
function paddysun_ns_notify_on_transition( $new_status, $old_status, $comment ) {
	if ( 'approved' === $new_status && $comment instanceof WP_Comment ) {
		paddysun_ns_notify_maybe_send( (int) $comment->comment_ID );
	}
}

/**
 * rest_insert_comment：REST 创建已批准评论（不触发 comment_post）。
 *
 * @param WP_Comment      $comment  评论对象。
 * @param WP_REST_Request $request  请求。
 * @param bool            $creating 是否创建。
 * @return void
 */
function paddysun_ns_notify_on_rest( $comment, $request, $creating ) {
	if ( $creating && $comment instanceof WP_Comment && '1' === (string) $comment->comment_approved ) {
		paddysun_ns_notify_maybe_send( (int) $comment->comment_ID );
	}
}

/**
 * 评论的通知收件邮箱：带 user_id 的评论优先用该账号的当前邮箱（用户改邮箱后
 * 旧评论也送达），否则用评论自身邮箱。发信与退订校验两侧共用同一规则，
 * 保证退订令牌的邮箱口径一致。
 *
 * @param WP_Comment $comment 评论对象。
 * @return string 邮箱；取不到为空串。
 */
function paddysun_ns_notify_recipient_email( $comment ) {
	$email = (string) $comment->comment_author_email;
	if ( (int) $comment->user_id > 0 ) {
		$user = get_userdata( (int) $comment->user_id );
		if ( $user && '' !== $user->user_email ) {
			$email = $user->user_email;
		}
	}
	return $email;
}

/**
 * 判定并发送回信通知（同步，在当前请求里；超时与熔断见 mail-smtp）。
 *
 * 不发的情形（方案 4.2）：功能关闭；不是普通评论（pingback / trackback 豁免）；
 * 回复与被回复的评论不在同一篇文章下；不是回复；父评论没勾选；父评论未批准；
 * 回复者就是被回复者本人（邮箱或账号相同）；收件邮箱为空；已通知过。
 *
 * @param int $reply_id 回复评论 ID。
 * @return void
 */
function paddysun_ns_notify_maybe_send( $reply_id ) {
	if ( ! paddysun_ns_mail_settings( 'notify_enabled' ) ) {
		return;
	}
	$reply = get_comment( $reply_id );
	if ( ! $reply ) {
		return;
	}
	/*
	pingback / trackback 不是「回信」。核心自身路径带不上父评论，这里显式
	 * 挡住插件改动后漏出的情形。 */
	if ( 'comment' !== $reply->comment_type ) {
		return;
	}
	$parent_id = (int) $reply->comment_parent;
	if ( $parent_id <= 0 ) {
		return;
	}
	$parent = get_comment( $parent_id );
	if ( ! $parent || '1' !== (string) $parent->comment_approved ) {
		return;
	}
	/*
	回复与被回复的评论不在同一篇文章下不发（正文与「您的来信」引用的
	 * 不是同一篇文章下的对话）。 */
	if ( (int) $parent->comment_post_ID !== (int) $reply->comment_post_ID ) {
		return;
	}
	if ( ! get_comment_meta( $parent_id, PADDYSUN_NS_RECEIPT_META, true ) ) {
		return;
	}

	/* 收件人：带 user_id 的优先用该账号的当前邮箱（用户改邮箱后旧评论也送达）。 */
	$recipient = paddysun_ns_notify_recipient_email( $parent );
	if ( '' === $recipient || ! is_email( $recipient ) ) {
		return;
	}

	/* 回复者身份与「本人回复自己」判定。 */
	$reply_email = (string) $reply->comment_author_email;
	if ( (int) $reply->user_id > 0 ) {
		$reply_user = get_userdata( (int) $reply->user_id );
		if ( $reply_user ) {
			$reply_email = $reply_user->user_email;
		}
		if ( (int) $reply->user_id === (int) $parent->user_id ) {
			return;
		}
	}
	if ( '' !== $reply_email && strcasecmp( $reply_email, $recipient ) === 0 ) {
		return;
	}

	/*
	去重：先写唯一标记，写不进去说明发过（取消批准再批准、回收站恢复等都只发一封）。
	 * 发送失败时回滚标记：一次性 SMTP 故障（请求内熔断、连接失败）不应把通知
	 * 永久标记为已发，否则后续请求即使恢复也不再补发。 */
	if ( ! add_comment_meta( $reply_id, PADDYSUN_NS_NOTIFIED_META, 1, true ) ) {
		return;
	}

	if ( ! paddysun_ns_notify_send( $reply, $parent, $recipient ) ) {
		delete_comment_meta( $reply_id, PADDYSUN_NS_NOTIFIED_META );
	}
}

/*
------------------------------------------------------------
 * 信件组装（经 email-style 的报纸壳渲染）
 * ---------------------------------------------------------- */

/**
 * 信内摘录：去标签（kses 允许的标签也不出现原始标记）、还原实体，按字数截断
 * 到 500 字（多字节安全，超出补省略号）。HTML 与纯文本两份共用同一形态：
 * 截断与去标签在本文件完成，HTML 侧再过 esc_html，纯文本侧原样；版面
 * （楷体、竖条、纸晕底、服务端 nl2br）不受影响。
 *
 * @param string $content 评论原文（入库形态）。
 * @return string 纯文字摘录。
 */
function paddysun_ns_notify_excerpt( $content ) {
	$text = wp_specialchars_decode( wp_strip_all_tags( (string) $content ), ENT_QUOTES );
	if ( mb_strlen( $text, 'UTF-8' ) > 500 ) {
		$text = mb_substr( $text, 0, 500, 'UTF-8' ) . '…';
	}
	return $text;
}

/**
 * 生成并发送通知邮件。整信 HTML 经 wp_mail 放行（模板层接管时）；
 * Reply-To 由通用规则补站长邮箱，绝不填回复者邮箱。
 *
 * 发送失败时保证有一条失败记录可查：异常路径失败由 mail-smtp 的无条件钩子
 * （wp_mail_failed）记录，发送记录最新一条与本信的收件人、主题匹配即视为已记、
 * 不双写；mail() 静默返回 false、pre_wp_mail 短路（熔断器）等没有钩子记录的
 * 路径由本函数兜底补一条（文案「发送失败」）。去重标记**随发送结果回滚**：
 * 失败即删除（调用处 delete_comment_meta），一次性 SMTP 故障不应把通知永久
 * 标记为已发；代价是「SMTP 已接受但响应超时」场景回滚后重发可能重复，
 * 权衡后选可恢复的重复而非不可恢复的漏发。
 *
 * @param WP_Comment $reply     回复评论。
 * @param WP_Comment $parent    被回复的评论。
 * @param string     $recipient 收件邮箱。
 * @return bool 是否发送成功。
 */
function paddysun_ns_notify_send( $reply, $parent, $recipient ) {
	$post = get_post( $reply->comment_post_ID );
	if ( ! $post ) {
		return false;
	}
	$site      = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$title     = wp_specialchars_decode( get_the_title( $post ), ENT_QUOTES );
	$permalink = get_permalink( $post );
	$reply_url = get_comment_link( $reply );
	$respond   = $permalink . '#respond';

	$replyer     = '' !== $reply->comment_author ? $reply->comment_author : __( '一位读者', 'paddysun-newsprint' );
	$date_fmt    = __( /* translators: 日期格式。 */ 'n月j日', 'paddysun-newsprint' );
	$parent_date = date_i18n( $date_fmt, get_comment_date( 'U', $parent ) );
	$reply_date  = date_i18n( $date_fmt, get_comment_date( 'U', $reply ) );
	$parent_text = paddysun_ns_notify_excerpt( $parent->comment_content );
	$reply_text  = paddysun_ns_notify_excerpt( $reply->comment_content );

	$look = paddysun_ns_mail_look();
	$p    = paddysun_ns_mail_palette();

	/* 您的来信：楷体、淡色细竖条、无底色（旧的、静的）。 */
	$old_cell  = 'padding:10px 16px;border-left:3px solid ' . $p['rule'] . ';font-family:' . $look['kai']
		. ';font-size:15px;line-height:1.75;color:' . $p['ink_muted'] . ';word-wrap:break-word';
	$old_quote = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%"><tr>'
		. '<td style="' . esc_attr( $old_cell ) . '">'
		. '<p style="margin:0 0 4px;font-family:' . $look['body'] . ';font-size:12px;line-height:1.6;letter-spacing:.08em;color:' . $p['ink_ghost'] . '">' . esc_html__( '您的来信', 'paddysun-newsprint' ) . ' · ' . esc_html( $parent_date ) . '</p>'
		. nl2br( esc_html( $parent_text ) )
		. '</td></tr></table>';

	/* 对方的回信：宋体、墨色实线竖条、纸晕底（新的、重）。 */
	$new_cell  = 'padding:10px 18px 12px 16px;border-left:3px solid ' . $p['ink']
		. ';font-family:' . $look['body'] . ';font-size:15px;line-height:1.75;color:' . $p['ink'] . ';word-wrap:break-word';
	$new_quote = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%"><tr><td style="padding-top:14px">'
		. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="' . $p['paper_tint'] . '" style="width:100%;background:' . $p['paper_tint'] . '"><tr>'
		. '<td style="' . esc_attr( $new_cell ) . '">'
		. '<p style="margin:0 0 4px;font-family:' . $look['body'] . ';font-size:12px;font-weight:700;line-height:1.6;letter-spacing:.08em;color:' . $p['ink'] . '">' . esc_html( sprintf( /* translators: %s: 回信人。 */ __( '%s 的回信', 'paddysun-newsprint' ), $replyer ) ) . ' · ' . esc_html( $reply_date ) . '</p>'
		. nl2br( esc_html( $reply_text ) )
		. '</td></tr></table></td></tr></table>';

	$body = paddysun_ns_mail_headline( esc_html__( '读者来信 · 回信', 'paddysun-newsprint' ), __( '有人回复了您的来信', 'paddysun-newsprint' ) );
	/* translators: 1: 回信人，2: 文章标题链接。 */
	$body .= paddysun_ns_mail_para( sprintf( __( '%1$s 回复了您在《%2$s》下的来信：', 'paddysun-newsprint' ), esc_html( $replyer ), paddysun_ns_mail_link( $permalink, esc_html( $title ) ) ) );
	$body .= $old_quote;
	$body .= $new_quote;
	/* translators: 指向评论区完整对话的链接文字。 */
	$view_text = __( '查看完整对话', 'paddysun-newsprint' );
	$body     .= paddysun_ns_mail_para( esc_html__( '完整对话在原文的评论区：', 'paddysun-newsprint' ) . paddysun_ns_mail_link( $reply_url, esc_html( $view_text ), '15px' ), 'ink', 'margin:22px 0 16px' );
	$body     .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%"><tr>'
		. '<td style="padding:16px 0 0;font-family:' . $look['body'] . ';font-size:14px;line-height:1.75;color:' . $p['ink_muted'] . ';word-wrap:break-word">'
		. sprintf( /* translators: %1$s: 评论区链接。 */ __( '如需回信，请回到%1$s。', 'paddysun-newsprint' ), paddysun_ns_mail_link( $respond, esc_html__( '原文的评论区', 'paddysun-newsprint' ), '14px' ) )
		. '</td></tr></table>';

	/*
	页脚：收信原因（原话引用勾选项）+ 一键退订（逐评论生效）。
	 * 收信原因分两份：HTML 信里的标题转义；纯文本降级里保持标题原样。 */
	$reason = sprintf(
		/* translators: 1: 文章标题。 */
		__( '您收到这封邮件，是因为您在《%1$s》下发表评论时勾选了「有人回信时邮件通知我」。', 'paddysun-newsprint' ),
		esc_html( $title )
	);
	$reason_plain = sprintf(
		/* translators: 1: 文章标题。 */
		__( '您收到这封邮件，是因为您在《%1$s》下发表评论时勾选了「有人回信时邮件通知我」。', 'paddysun-newsprint' ),
		$title
	);
	$unsub_url = paddysun_ns_notify_unsubscribe_url( (int) $parent->comment_ID, $recipient );
	$extra     = '';
	if ( '' !== $unsub_url ) {
		$extra = '<p style="margin:6px 0 0;font-family:' . $look['body'] . ';font-size:12px;line-height:1.7;word-wrap:break-word">'
			. paddysun_ns_mail_link( $unsub_url, esc_html__( '不再接收回信通知', 'paddysun-newsprint' ), '12px' )
			. '</p>';
	}

	$html = paddysun_ns_mail_letter(
		array(
			'preview' => sprintf(
				/* translators: 1: 回信人，2: 文章标题。 */
				__( '%1$s 回复了您在《%2$s》下的来信。打开邮件可以读到回信全文，并前往原文继续对话。', 'paddysun-newsprint' ),
				$replyer,
				$title
			),
			'body'    => $body,
			'reason'  => $reason,
			'extra'   => $extra,
		)
	);

	$plain = sprintf(
		/* translators: 1: 回信人，2: 文章标题。 */
		__( '%1$s 回复了您在文章《%2$s》下的来信：', 'paddysun-newsprint' ),
		$replyer,
		$title
	) . "\n" . $permalink . "\n\n"
		. __( '您的来信', 'paddysun-newsprint' ) . "：\n\n" . $parent_text . "\n\n"
		. sprintf( /* translators: %s: 回信人。 */ __( '%s 的回信', 'paddysun-newsprint' ), $replyer ) . "：\n\n" . $reply_text . "\n\n"
		. $view_text . "：\n" . $reply_url . "\n\n"
		. __( '如需回信，请回到原文的评论区', 'paddysun-newsprint' ) . "：\n" . $respond . "\n\n"
		. $reason_plain . "\n";
	if ( '' !== $unsub_url ) {
		$plain .= __( '不再接收回信通知', 'paddysun-newsprint' ) . "：\n" . $unsub_url . "\n";
	}

	$subject = sprintf(
		/* translators: 1: 站点名，2: 回信人。 */
		__( '[%1$s] %2$s 回复了您的来信', 'paddysun-newsprint' ),
		$site,
		$replyer
	);
	/*
	List-* 头：通知属事务性邮件，显式声明退订渠道可降低 Gmail 等的垃圾分
	 * （Gmail 实测丢弃过这封信；腾讯 SMTP 已 250 接受）。头内站名去 CR/LF
	 * （换行后的内容会被 wp_mail 当成另一条头）；主机段只删 <、> 与空白
	 * （保留数字/点/连字符，IP 与带连字符的域名不失真），删完为空回退 invalid。 */
	$headers = '';
	if ( '' !== $unsub_url ) {
		$header_site = str_replace( array( "\r", "\n" ), '', $site );
		$header_host = (string) preg_replace( '/[<>\s]/', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		/*
		退订 URL 同样剥 CR/LF：当前来源（home_url + 固定参数）不可控换行，
		 * 但这是该函数最后一个未做头注入防护的拼接出口，与上面口径保持一致。 */
		$header_unsub = str_replace( array( "\r", "\n" ), '', $unsub_url );
		$headers      = 'List-Unsubscribe: <' . $header_unsub . ">\r\nList-Id: " . $header_site . ' Comment Reply Notifications <paddysun-ns-reply-notify.' . ( '' !== $header_host ? $header_host : 'invalid' ) . '>';
	}

	$ok = paddysun_ns_mail_deliver( $recipient, $subject, $html, paddysun_ns_mail_plain( $plain ), $headers );

	if ( ! $ok ) {
		/*
		失败兜底记录：异常路径的失败（SMTP 连不上、收件人非法等，wp_mail_failed
		 * 触发）已由 mail-smtp 的无条件钩子记过——发送记录最新一条 ok=false 且收件人、
		 * 主题都与本次相同即视为已记，不双写；mail() 静默返回 false（PHPMailer 不抛
		 * 异常、wp_mail_failed 不触发）与 pre_wp_mail 短路（熔断器）这类没有钩子记录
		 * 的路径由这里兜底补一条。去重标记已随发送结果回滚（见调用处）。 */
		$last           = paddysun_ns_mail_log_entries();
		$last           = isset( $last[0] ) && is_array( $last[0] ) ? $last[0] : array();
		$already_logged = ! empty( $last )
			&& isset( $last['ok'], $last['to'], $last['subject'] )
			&& false === (bool) $last['ok']
			&& (string) $last['to'] === $recipient
			&& (string) $last['subject'] === $subject;
		if ( ! $already_logged ) {
			paddysun_ns_mail_log_add( $recipient, $subject, false, __( '发送失败', 'paddysun-newsprint' ) );
		}
	}
	return $ok;
}

/**
 * 退订链接：?paddysun_ns_unsubscribe=1&c=评论ID&t=令牌。令牌由站点盐对
 * 评论 ID 与邮箱做单向哈希（不可伪造）。带查询串的请求不经 CDN 整页缓存。
 *
 * @param int    $comment_id 评论 ID。
 * @param string $email      该评论的邮箱。
 * @return string
 */
function paddysun_ns_notify_unsubscribe_url( $comment_id, $email ) {
	$t = paddysun_ns_notify_token( $comment_id, $email );
	if ( '' === $t ) {
		return '';
	}
	return add_query_arg(
		array(
			'paddysun_ns_unsubscribe' => '1',
			'c'                       => $comment_id,
			't'                       => $t,
		),
		home_url( '/' )
	);
}

/**
 * 退订令牌：wp_hash( 评论ID | 小写邮箱 )，单向不可伪造。
 *
 * @param int    $comment_id 评论 ID。
 * @param string $email      邮箱。
 * @return string
 */
function paddysun_ns_notify_token( $comment_id, $email ) {
	if ( $comment_id <= 0 || '' === (string) $email ) {
		return '';
	}
	return wp_hash( $comment_id . '|' . strtolower( (string) $email ), 'auth' );
}

/*
------------------------------------------------------------
 * 退订：模板路由前拦截，两段式（GET 出确认页，POST 才退订）——
 * 邮件客户端安全扫描器会预取 GET 链接，直接退订会让预取替用户退订；
 * 令牌单向哈希仍是唯一凭证，确认页不写库。
 * ---------------------------------------------------------- */

add_action( 'template_redirect', 'paddysun_ns_notify_handle_unsubscribe', 1 );

/**
 * 退订处理（两段式）：
 *  GET + 有效令牌 → 只渲染确认页（站名报头 + 邮箱回显 + 回填 c/t 的确认
 *   表单），不动任何数据——扫描器预取只打开确认页，不改订阅状态；
 *  POST + 有效令牌 → 执行退订（删除该评论的回执标记，只作用于这一条
 *   评论），显示「已退订」；重复提交时标记已删，同样显示「已退订」（幂等）；
 *  令牌无效 / 缺失 / 数组形态 / c=0 / 缺参 → 403「退订失败」，GET 与 POST
 *   两路一致，零数据变更。
 *
 * POST 语义只在 $_SERVER['REQUEST_METHOD'] 为 POST 时成立；HEAD 被 WP 当
 * GET 跑模板时走的也是只读的确认页渲染路径。令牌构造、校验规则、wp_hash
 * 口径不变。校验邮箱与发信侧（paddysun_ns_notify_maybe_send）同一规则：
 * 带 user_id 的评论用账号当前邮箱，确认页与成功页回显的也是这个邮箱。
 *
 * @return void
 */
function paddysun_ns_notify_handle_unsubscribe() {
	if ( empty( $_GET['paddysun_ns_unsubscribe'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- 公开退订链接以单向令牌代替 nonce（不可伪造、逐评论生效），无登录态可验。
		return;
	}
	$is_post = isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === strtoupper( (string) $_SERVER['REQUEST_METHOD'] );
	if ( $is_post ) {
		/* 确认表单以同一链接为 action 提交，c/t 在 POST 体里原值回填。 */
		$comment_id = isset( $_POST['c'] ) ? absint( $_POST['c'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- 理由同上。
		/* 数组形态（t[]=x）按无效处理，不做数组转字符串（会触发 PHP 警告）。 */
		$token = ( isset( $_POST['t'] ) && is_string( $_POST['t'] ) ) ? wp_unslash( $_POST['t'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- 理由同上。
	} else {
		$comment_id = isset( $_GET['c'] ) ? absint( $_GET['c'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- 理由同上。
		$token      = ( isset( $_GET['t'] ) && is_string( $_GET['t'] ) ) ? wp_unslash( $_GET['t'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- 理由同上。
	}
	$comment = $comment_id ? get_comment( $comment_id ) : null;
	$email   = $comment ? paddysun_ns_notify_recipient_email( $comment ) : '';

	$valid = $comment && '' !== $email && '' !== $token && hash_equals( paddysun_ns_notify_token( $comment_id, $email ), $token );
	if ( ! $valid ) {
		wp_die(
			esc_html__( '退订链接无效或已过期。', 'paddysun-newsprint' ),
			esc_html__( '退订失败', 'paddysun-newsprint' ),
			array( 'response' => 403 )
		);
	}

	$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$home = '<p><a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( $site ) . '</a></p>';

	if ( ! $is_post ) {
		/*
		确认页：只渲染，不写库。表单回原链接——令牌校验已过，重算的令牌
		 * 与链接里的逐字节一致（wp_hash 对 c|邮箱确定性），c/t 原值回填。 */
		$form = '<form method="post" action="' . esc_url( paddysun_ns_notify_unsubscribe_url( $comment_id, $email ) ) . '">'
			. '<input type="hidden" name="c" value="' . esc_attr( $comment_id ) . '" />'
			. '<input type="hidden" name="t" value="' . esc_attr( paddysun_ns_notify_token( $comment_id, $email ) ) . '" />'
			. '<p><button type="submit">' . esc_html__( '确认退订', 'paddysun-newsprint' ) . '</button></p>'
			. '</form>';
		wp_die(
			/* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- URL and form HTML are escaped at construction. */
			$home . '<p>' . sprintf( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- assembled HTML is escaped at construction.
				/* translators: 1: 邮箱地址，2: 站点名。 */
				esc_html__( '您正在退订 %1$s 在「%2$s」的回信通知。退订只作用于这条评论，点击下面的按钮才会生效。', 'paddysun-newsprint' ),
				esc_html( $email ),
				esc_html( $site )
			) . '</p>' . $form, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- assembled HTML is escaped at construction.
			esc_html__( '确认退订', 'paddysun-newsprint' ),
			array( 'response' => 200 )
		);
	}

	/* 已确认（POST）：删除这条评论的订阅标记（已退订过也无妨，幂等）。 */
	delete_comment_meta( $comment_id, PADDYSUN_NS_RECEIPT_META );

	wp_die(
		/* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- URL is escaped at construction. */
		'<p>' . sprintf( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- assembled HTML is escaped at construction.
			/* translators: 1: 邮箱地址，2: 站点名。 */
			esc_html__( '%1$s 在「%2$s」的回信通知已退订。此前的评论与本次操作不受影响。', 'paddysun-newsprint' ),
			esc_html( $email ),
			esc_html( $site )
		) . '</p>' . $home, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- URL is escaped at construction.
		esc_html__( '已退订', 'paddysun-newsprint' ),
		array( 'response' => 200 )
	);
}
