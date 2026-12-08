<?php
/**
 * 主题内置 SMTP（1.2.0 新增，方案 5.2/5.3）。
 *
 * 切换点只能是 phpmailer_init（核心 wp_mail() 在它之前先 isMail()，调研 A4.1）。
 * 默认关闭；开启后整站出站邮件改走 SMTP：主机/端口/加密/认证按设置，超时
 * 显式 10 秒（PHPMailer 默认 300 秒）。请求内熔断：第一次连接失败后，同一
 * 请求里的后续邮件立即失败并记录，不再重试（pre_wp_mail 返回 false 短路，
 * 不产生 PHPMailer 异常路径）。熔断只对「真的发起过 SMTP 连接 / 发送」的失败
 * 点亮：判定靠一个带观察的 SMTP 实例（见 paddysun_ns_smtp_apply()），收件人为
 * 空（PHPMailer 在 preSend 里就抛错，进不到 SMTP 层）、发件人非法（核心在
 * phpmailer_init 之前就拒绝）这类失败不点亮，同一请求的后续邮件仍正常尝试。
 *
 * 发件人：wp_mail_from / wp_mail_from_name 无条件注册——「发件人」只要填了就
 * 生效，不限于启用 SMTP。地址留空时仅当 SMTP 实际接管发信才回退取 SMTP 用户名
 * （多数服务商要求发件人与认证账号一致）；名称留空回退核心值（SMTP 接管发信
 * 时 phpmailer_init 里的 setFrom 会以站名覆盖显示名）。
 * 发送记录：wp_mail_succeeded / wp_mail_failed 无条件注册——不随 SMTP 开关，
 * 任何来源的出站邮件结果都记（最近 20 条，写入见 mail-settings.php）。
 * 让位：检测到其他组件已接管 phpmailer_init（主题回调与核心的
 * fix_phpmailer_messageid 除外）时切 SMTP 的回调不注册，设置页给出提示。
 * 不提供关闭证书校验的选项。
 *
 * @package Paddysun_Newsprint
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_loaded', 'paddysun_ns_smtp_maybe_enable' );

/**
 * 启用决策。发件人过滤器与发送记录钩子无条件注册（发件人填了就生效、记录恒
 * 开）；切 SMTP 的 phpmailer_init 回调与请求内熔断只在设置开启、密码可得
 * （常量或库内密文）、且 phpmailer_init 未被其他组件接管时注册。
 *
 * @return void
 */
function paddysun_ns_smtp_maybe_enable() {
	$s = paddysun_ns_mail_settings();

	/* 发件人：填了就生效，不限于启用 SMTP；全空时过滤器原样返回核心默认。 */
	add_filter( 'wp_mail_from', 'paddysun_ns_smtp_from_email' );
	add_filter( 'wp_mail_from_name', 'paddysun_ns_smtp_from_name' );

	/* 发送记录：任何出站邮件的结果都记，不随 SMTP 开关（测试信失败提示指向它）。 */
	add_action( 'wp_mail_succeeded', 'paddysun_ns_smtp_on_success' );
	add_action( 'wp_mail_failed', 'paddysun_ns_smtp_on_failure' );

	if ( empty( $s['smtp_enabled'] ) ) {
		return;
	}
	if ( function_exists( 'paddysun_ns_mail_smtp_let_go' ) && paddysun_ns_mail_smtp_let_go() ) {
		return; // 其他 SMTP 插件已接管，主题让位（设置页会提示）。
	}
	if ( $s['smtp_auth'] && '' === paddysun_ns_mail_smtp_password() ) {
		return; // 需要认证但密码不可得（未配置/解密失败）：不启用，避免整站邮件失败；设置页会给出警告。
	}

	$GLOBALS['paddysun_ns_smtp_active'] = true; // 发件人的「SMTP 用户名回退」只在此时生效。
	add_action( 'phpmailer_init', 'paddysun_ns_smtp_apply', 20 );
	add_filter( 'pre_wp_mail', 'paddysun_ns_smtp_breaker', PHP_INT_MAX, 2 );
}

/**
 * phpmailer_init：切 SMTP 并按设置赋值。
 *
 * @param \PHPMailer\PHPMailer\PHPMailer $phpmailer PHPMailer 实例（引用）。
 * @return void
 */
function paddysun_ns_smtp_apply( $phpmailer ) {
	$s = paddysun_ns_mail_settings();

	$phpmailer->isSMTP();
	/*
	主机兜底：设置页已拒绝保存「启用 + 空主机」的组合（清洗回调强制关闭并提示），
	 * 这里只会命中命令行 / 代码直写选项留下的非常规状态。 */
	$phpmailer->Host       = '' !== $s['smtp_host'] ? $s['smtp_host'] : 'localhost';
	$phpmailer->Port       = (int) $s['smtp_port'];
	$phpmailer->SMTPSecure = (string) $s['smtp_enc']; // '' / 'tls' / 'ssl'（核心常量语义）。
	$phpmailer->Timeout    = 10;

	/*
	把 SMTP 实例换成带观察的子类：connect() 一旦被调用（真的发起 SMTP 连接）
	 * 就点亮 inflight 标记，on_failure 只在标记在时点亮熔断。这样熔断只对
	 * SMTP 类失败生效——收件人为空（PHPMailer 在 preSend 里抛错，connect 尚未
	 * 调用）、发件人非法（核心更早拒绝）都点不亮，见 on_failure 的说明。 */
	if ( ! class_exists( 'Paddysun_NS_SMTP_Watcher' ) && class_exists( 'PHPMailer\PHPMailer\SMTP' ) ) {
		/**
		 * 带观察的 SMTP：仅记录「connect() 已发起」，其余行为与核心实例一致。
		 */
		class Paddysun_NS_SMTP_Watcher extends PHPMailer\PHPMailer\SMTP {
			/**
			 * 发起连接前点亮 inflight 标记，再走核心连接逻辑。
			 *
			 * @param string   $host    主机。
			 * @param null|int $port    端口。
			 * @param null|int $timeout 超时秒数。
			 * @param array    $options 流选项。
			 * @return bool
			 */
			public function connect( $host, $port = null, $timeout = null, $options = array() ) {
				$GLOBALS['paddysun_ns_smtp_inflight'] = true;
				return parent::connect( $host, $port, $timeout, $options );
			}
		}
	}

	/*
	PHPMailer 7.1 的 SMTP::setTimeout() 只作用于 TCP 连接；服务器应答的读超时
	 * 走 SMTP 子类自己的 Timelimit（默认 300 秒）。回环实测：不设它，配错的
	 * SMTP 会把评论提交拖住 300 秒。两处都要钉到 10 秒。 */
	$smtp = $phpmailer->getSMTPInstance();
	if ( ! ( $smtp instanceof \Paddysun_NS_SMTP_Watcher ) && class_exists( 'Paddysun_NS_SMTP_Watcher' ) ) {
		$smtp = $phpmailer->setSMTPInstance( new Paddysun_NS_SMTP_Watcher() );
	}
	$smtp->Timeout   = 10;
	$smtp->Timelimit = 10;

	if ( $s['smtp_auth'] ) {
		$phpmailer->SMTPAuth = true;
		$phpmailer->Username = $s['smtp_user'];
		$phpmailer->Password = paddysun_ns_mail_smtp_password();
	} else {
		$phpmailer->SMTPAuth = false;
	}

	/* 发件地址与认证账号一致性：显式设置优先，其次 SMTP 用户名（须是邮箱）。 */
	$from = '' !== $s['from_email'] ? $s['from_email'] : ( is_email( $s['smtp_user'] ) ? $s['smtp_user'] : '' );
	if ( '' !== $from ) {
		try {
			$phpmailer->setFrom( $from, paddysun_ns_smtp_from_display_name(), false );
		} catch ( Exception $e ) { // phpcs:ignore -- PHPMailer 抛出泛型异常；失败交给核心 wp_mail_failed。
			unset( $e ); // setFrom 失败不阻断：保持核心已设的 From，由服务器侧裁决。
		}
	}
}

/**
 * 发件显示名（SMTP 管路内 setFrom 用）：设置优先，回退站名。只在 SMTP 层实际
 * 接管发信时经 phpmailer_init 的 setFrom 生效，并覆盖核心此前设的显示名。
 *
 * @return string
 */
function paddysun_ns_smtp_from_display_name() {
	$s    = paddysun_ns_mail_settings();
	$name = '' !== $s['from_name'] ? $s['from_name'] : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	return (string) $name;
}

/**
 * wp_mail_from：显式设置优先——填了就生效，不限于 SMTP 开启。地址留空时，
 * 仅当 SMTP 层实际接管发信才回退取 SMTP 用户名（须是邮箱）；SMTP 关闭时保持
 * 核心默认，不用认证账号顶替。注意本过滤器会覆盖调用方 headers 里的 From
 * 地址（显示名保留），这正是「发件人与认证账号一致」需要的语义。
 *
 * @param string $from_email 核心算出的默认发件地址。
 * @return string
 */
function paddysun_ns_smtp_from_email( $from_email ) {
	$s = paddysun_ns_mail_settings();
	if ( '' !== $s['from_email'] && is_email( $s['from_email'] ) ) {
		return $s['from_email'];
	}
	if ( ! empty( $GLOBALS['paddysun_ns_smtp_active'] ) && is_email( $s['smtp_user'] ) ) {
		return $s['smtp_user'];
	}
	return $from_email;
}

/**
 * wp_mail_from_name：设置优先，回退核心值（核心默认 'WordPress' 或调用方
 * headers 里的显示名——留空即不动）。无条件注册；SMTP 层接管发信时显示名会被
 * phpmailer_init 里的 setFrom（站名回退，见 paddysun_ns_smtp_from_display_name()）
 * 覆盖，核心值回退只在 SMTP 未接管发信时可见。
 *
 * @param string $from_name 核心算出的显示名。
 * @return string
 */
function paddysun_ns_smtp_from_name( $from_name ) {
	$s = paddysun_ns_mail_settings();
	if ( '' !== $s['from_name'] ) {
		return $s['from_name'];
	}
	return $from_name;
}

/**
 * 请求内熔断：主题 SMTP 发送失败过一次后，后续 wp_mail 直接短路（返回 false =
 * 发送失败），并记入发送记录。避免 SMTP 配错时一次评论提交被拖住几十秒。
 * 点亮口径见 paddysun_ns_smtp_on_failure()：只对真的发起过 SMTP 连接 / 发送的失败。
 *
 * @param null|bool $pre  前序过滤器返回值（null = 无人短路）。
 * @param array     $atts wp_mail 参数。
 * @return null|bool null = 放行；false = 本信失败。
 */
function paddysun_ns_smtp_breaker( $pre, $atts ) {
	if ( null !== $pre || empty( $GLOBALS['paddysun_ns_smtp_dead'] ) ) {
		return $pre;
	}
	paddysun_ns_mail_log_add(
		is_array( $atts['to'] ?? null ) ? implode( ', ', array_map( 'strval', $atts['to'] ) ) : (string) ( $atts['to'] ?? '' ),
		(string) ( $atts['subject'] ?? '' ),
		false,
		__( '同一请求内此前已有 SMTP 发送失败，本次不再重试。', 'paddysun-newsprint' )
	);
	return false;
}

/**
 * 发送成功：记入发送记录，并解除请求内熔断。
 *
 * @param array $mail_data wp_mail 参数。
 * @return void
 */
function paddysun_ns_smtp_on_success( $mail_data ) {
	$GLOBALS['paddysun_ns_smtp_dead']     = false;
	$GLOBALS['paddysun_ns_smtp_inflight'] = false;
	paddysun_ns_mail_log_add( paddysun_ns_smtp_to_string( $mail_data ), (string) ( $mail_data['subject'] ?? '' ), true );
}

/**
 * 发送失败：把失败原因（wp_mail_failed 的错误信息，不含密码）记入发送记录。
 * 熔断只对「真的发起过 SMTP 连接 / 发送」的失败点亮（inflight 标记由带观察的
 * SMTP 实例在 connect() 时点亮，见 paddysun_ns_smtp_apply()）：收件人为空、
 * 发件人非法这类没碰过 SMTP 层的失败不点亮，同一请求的后续邮件仍正常尝试。
 *
 * @param WP_Error $error 错误对象。
 * @return void
 */
function paddysun_ns_smtp_on_failure( $error ) {
	if ( ! empty( $GLOBALS['paddysun_ns_smtp_inflight'] ) ) {
		$GLOBALS['paddysun_ns_smtp_dead'] = true;
	}
	$GLOBALS['paddysun_ns_smtp_inflight'] = false;
	$data                                 = $error->get_error_data();
	$atts                                 = is_array( $data ) ? $data : array();
	paddysun_ns_mail_log_add(
		paddysun_ns_smtp_to_string( $atts ),
		(string) ( $atts['subject'] ?? '' ),
		false,
		$error->get_error_message()
	);
}

/**
 * 把 wp_mail 参数里的收件人压成可读字符串。
 *
 * @param array $atts 参数。
 * @return string
 */
function paddysun_ns_smtp_to_string( $atts ) {
	$to = isset( $atts['to'] ) ? $atts['to'] : '';
	if ( is_array( $to ) ) {
		return implode( ', ', array_map( 'strval', $to ) );
	}
	return (string) $to;
}
