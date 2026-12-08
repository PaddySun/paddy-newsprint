<?php
/**
 * 「外观 → 邮件」设置页（1.2.0 新增）。
 *
 * 邮件外观（报头 LOGO / 站长邮箱 / 发件人）、回复通知开关、SMTP、发送记录、
 * 测试邮件。沿用广告位、llms 设置页的既有范式：外观下独立设置页、标准
 * Settings API（options.php 通道，nonce 与重定向交核心）、单数组选项、
 * manage_options 能力（菜单声明 + 渲染首行 + 清洗回调里三重判断）。清洗
 * 时核心已在 options.php 去过斜杠，回调不再二次 wp_unslash；三个复选框
 * 沿用 llms-settings 的口径——表单路径（必交的 logo_id 隐藏域在）缺键 = 关，
 * 命令行等代码路径（无表单标记）键缺失 = 保留原值。
 *
 * SMTP 密码（方案 5.3）：wp-config 常量 PADDYSUN_NS_SMTP_PASSWORD 优先——
 * 定义后密码完全不进数据库，设置页只读并提示；否则 sodium 加密入库
 * （密钥由 AUTH_KEY 与 SECURE_AUTH_SALT 派生，随机 nonce 与密文一起存），
 * 解密失败按「未配置」处理。任何情况下不存明文；输入框只写不读，留空
 * 表示保持不变；选项不注册到 REST。
 *
 * 设置注册挂 `init`（1.2.0 修复周期 P2① 从 admin_init 改来）：wp-cli 等
 * 命令行进程不触发 admin_init，原先清洗过滤器在 CLI 整个缺席，
 * `wp option update paddysun_ns_mail` 会把原始值（含明文 smtp_pass）裸写
 * 落库。挂 init 后 CLI 也注册清洗过滤器，能力守卫（manage_options）成为
 * 命令行面的关卡：无当前用户时清洗原样返回库内现值，update_option 判等
 * 不落库——明文裸写从此不可能；运维改配置需
 * `wp eval 'wp_set_current_user(1); update_option(...)'`。
 *
 * @package Paddysun_Newsprint
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const PADDYSUN_NS_MAIL_OPTION     = 'paddysun_ns_mail';
const PADDYSUN_NS_MAIL_GROUP      = 'paddysun_ns_mail_group';
const PADDYSUN_NS_MAIL_SLUG       = 'paddysun-ns-mail';
const PADDYSUN_NS_MAIL_LOG_OPTION = 'paddysun_ns_mail_log';
const PADDYSUN_NS_MAIL_LOG_MAX    = 20;

/**
 * 默认设置。SMTP 默认关闭（方案 5.2：开启影响整站出站邮件，须显式启用）。
 *
 * @return array
 */
function paddysun_ns_mail_defaults() {
	return array(
		'logo_id'         => 0,
		'webmaster_email' => '',
		'from_name'       => '',
		'from_email'      => '',
		'notify_enabled'  => true,
		'smtp_enabled'    => false,
		'smtp_host'       => '',
		'smtp_port'       => 465,
		'smtp_enc'        => 'ssl',
		'smtp_auth'       => true,
		'smtp_user'       => '',
		'smtp_pass'       => '', // hex( nonce + 密文 )；常量接管时保持空。
	);
}

/**
 * 归一化：白名单 + 区间夹取，非法值回退默认，不抛异常。
 *
 * @param mixed $raw 原始值。
 * @return array
 */
function paddysun_ns_mail_normalize( $raw ) {
	$defaults = paddysun_ns_mail_defaults();
	$raw      = is_array( $raw ) ? $raw : array();
	$out      = array();

	$out['logo_id']         = isset( $raw['logo_id'] ) ? absint( $raw['logo_id'] ) : $defaults['logo_id'];
	$out['webmaster_email'] = isset( $raw['webmaster_email'] ) && is_string( $raw['webmaster_email'] ) ? $raw['webmaster_email'] : '';
	$out['from_name']       = isset( $raw['from_name'] ) && is_string( $raw['from_name'] ) ? $raw['from_name'] : '';
	$out['from_email']      = isset( $raw['from_email'] ) && is_string( $raw['from_email'] ) ? $raw['from_email'] : '';
	$out['notify_enabled']  = isset( $raw['notify_enabled'] ) ? (bool) $raw['notify_enabled'] : $defaults['notify_enabled'];
	$out['smtp_enabled']    = isset( $raw['smtp_enabled'] ) ? (bool) $raw['smtp_enabled'] : $defaults['smtp_enabled'];
	$out['smtp_host']       = isset( $raw['smtp_host'] ) && is_string( $raw['smtp_host'] ) ? $raw['smtp_host'] : '';
	$port                   = isset( $raw['smtp_port'] ) ? (int) $raw['smtp_port'] : $defaults['smtp_port'];
	$out['smtp_port']       = min( 65535, max( 1, $port ) );
	$encs                   = array( '', 'tls', 'ssl' );
	$out['smtp_enc']        = isset( $raw['smtp_enc'] ) && in_array( $raw['smtp_enc'], $encs, true ) ? $raw['smtp_enc'] : $defaults['smtp_enc'];
	$out['smtp_auth']       = isset( $raw['smtp_auth'] ) ? (bool) $raw['smtp_auth'] : $defaults['smtp_auth'];
	$out['smtp_user']       = isset( $raw['smtp_user'] ) && is_string( $raw['smtp_user'] ) ? $raw['smtp_user'] : '';
	$out['smtp_pass']       = isset( $raw['smtp_pass'] ) && is_string( $raw['smtp_pass'] ) ? $raw['smtp_pass'] : '';
	return $out;
}

/**
 * 当前生效设置。所有读取都走这里（$key 为空返回整组）。
 *
 * @param string $key 单键（可选）。
 * @return mixed
 */
function paddysun_ns_mail_settings( $key = '' ) {
	static $settings = null;
	if ( null === $settings ) {
		$settings = paddysun_ns_mail_normalize( get_option( PADDYSUN_NS_MAIL_OPTION, array() ) );
	}
	if ( '' === $key ) {
		return $settings;
	}
	return isset( $settings[ $key ] ) ? $settings[ $key ] : '';
}

/*
------------------------------------------------------------
 * SMTP 密码：wp-config 常量优先，否则 sodium 加密入库
 * ---------------------------------------------------------- */

/**
 * 是否已由 wp-config 常量接管密码。
 *
 * @return bool
 */
function paddysun_ns_mail_smtp_password_constant() {
	return defined( 'PADDYSUN_NS_SMTP_PASSWORD' ) && '' !== (string) constant( 'PADDYSUN_NS_SMTP_PASSWORD' );
}

/**
 * 由 AUTH_KEY 与 SECURE_AUTH_SALT 派生 32 字节密钥（常量未定义的站点会退化
 * 到库内盐值，见 research A4.5 的口径说明）。
 *
 * @return string
 */
function paddysun_ns_mail_smtp_key() {
	return hash( 'sha256', wp_salt( 'auth' ) . wp_salt( 'secure_auth' ), true );
}

/**
 * 加密 SMTP 密码（sodium_crypto_secretbox；随机 nonce 与密文一起以 hex 返回）。
 * 服务器缺 sodium 扩展时返回空串（调用方拒绝保存）。能力判断用
 * extension_loaded：核心在没有扩展时也通过 sodium_compat 定义了同名函数，
 * function_exists 判不出「真扩展」，而 compat 无法安全抹内存（memzero 直接抛异常）。
 *
 * @param string $password 明文密码。
 * @return string 空串 = 无法加密。
 */
function paddysun_ns_mail_smtp_encrypt( $password ) {
	if ( ! extension_loaded( 'sodium' ) ) {
		return '';
	}
	$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
	$boxed = sodium_crypto_secretbox( (string) $password, $nonce, paddysun_ns_mail_smtp_key() );
	return bin2hex( $nonce . $boxed ); // hex 存储不经 base64（Theme Check 禁用面）。
}

/**
 * 解密 SMTP 密码。失败（密文被改、密钥变化、格式不符）返回空串——按
 * 「未配置」处理，绝不回退成明文。读取路径不做扩展判断：服务器缺 sodium
 * 扩展时核心的 sodium_compat 提供纯 PHP 实现，历史密文仍可解。
 *
 * @param string $stored hex( nonce + 密文 )。
 * @return string
 */
function paddysun_ns_mail_smtp_decrypt( $stored ) {
	/* 存储值必须是合法 hex 且长度为偶数，否则 hex2bin 抛 PHP Warning——按解密失败处理。 */
	$raw = is_string( $stored ) && '' !== $stored && ctype_xdigit( $stored ) && 0 === strlen( $stored ) % 2
		? hex2bin( $stored )
		: false;
	if ( false === $raw || ! function_exists( 'sodium_crypto_secretbox_open' ) ) {
		return '';
	}
	$nonce_len = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
	if ( strlen( $raw ) <= $nonce_len ) {
		return '';
	}
	$nonce = substr( $raw, 0, $nonce_len );
	$boxed = substr( $raw, $nonce_len );
	$plain = sodium_crypto_secretbox_open( $boxed, $nonce, paddysun_ns_mail_smtp_key() );
	if ( false === $plain || null === $plain ) {
		return '';
	}
	return (string) $plain;
}

/**
 * 当前应使用的 SMTP 密码明文（常量优先）。仅 SMTP 层在发送时取用，
 * 不出现在任何输出、日志或 REST 响应里。
 *
 * @return string 未配置返回空串。
 */
function paddysun_ns_mail_smtp_password() {
	if ( paddysun_ns_mail_smtp_password_constant() ) {
		return (string) constant( 'PADDYSUN_NS_SMTP_PASSWORD' );
	}
	return paddysun_ns_mail_smtp_decrypt( paddysun_ns_mail_settings( 'smtp_pass' ) );
}

/*
------------------------------------------------------------
 * 发送记录（最近 20 条）
 * ---------------------------------------------------------- */

/**
 * 读发送记录（新条目在前）。
 *
 * @return array[]
 */
function paddysun_ns_mail_log_entries() {
	$log = get_option( PADDYSUN_NS_MAIL_LOG_OPTION, array() );
	return is_array( $log ) ? $log : array();
}

/**
 * 追加一条发送记录（autoload 关闭；选项写不进时静默放弃，不影响发信）。
 *
 * @param string $to    收件人。
 * @param string $subject 主题。
 * @param bool   $ok     是否成功。
 * @param string $error  失败原因（不含密码）。
 * @return void
 */
function paddysun_ns_mail_log_add( $to, $subject, $ok, $error = '' ) {
	$log   = paddysun_ns_mail_log_entries();
	$entry = array(
		'time'    => gmdate( 'Y-m-d H:i:s' ),
		'to'      => (string) $to,
		'subject' => (string) $subject,
		'ok'      => (bool) $ok,
		'error'   => (string) $error,
	);
	array_unshift( $log, $entry );
	if ( count( $log ) > PADDYSUN_NS_MAIL_LOG_MAX ) {
		$log = array_slice( $log, 0, PADDYSUN_NS_MAIL_LOG_MAX );
	}
	if ( false !== get_option( PADDYSUN_NS_MAIL_LOG_OPTION ) ) {
		/*
		以「选项存在与否」而非真值判断：选项存在但值为空数组（如被
		 * 运维直接写库清空）时走 add_option 会失败，该条日志被静默丢弃。 */
		update_option( PADDYSUN_NS_MAIL_LOG_OPTION, $log, false );
	} else {
		add_option( PADDYSUN_NS_MAIL_LOG_OPTION, $log, '', false ); // SQLite dropin 兜底（update_option 建不了新选项）。
	}
}

/**
 * 清空发送记录。
 *
 * @return void
 */
function paddysun_ns_mail_log_clear() {
	delete_option( PADDYSUN_NS_MAIL_LOG_OPTION );
}

/*
------------------------------------------------------------
 * 让位状态：SMTP 层是否把 phpmailer_init 让给了其他组件
 * ---------------------------------------------------------- */

/**
 * 其他组件是否已接管 phpmailer_init（主题回调除外）。SMTP 层让位时设置页提示。
 * fix_phpmailer_messageid 是核心在多站点上默认挂的回调，只改 Message-ID
 * 主机名、不接管发信，不算第三方。
 *
 * @return bool
 */
function paddysun_ns_mail_smtp_let_go() {
	if ( ! function_exists( 'paddysun_ns_email_hook_taken' ) ) {
		return false;
	}
	return paddysun_ns_email_hook_taken(
		'phpmailer_init',
		array( 'paddysun_ns_email_alt_body', 'paddysun_ns_smtp_apply', 'fix_phpmailer_messageid' )
	);
}

/*
------------------------------------------------------------
 * Settings API
 * ---------------------------------------------------------- */

/**
 * 清洗回调：仅 manage_options。核心保存路径（options.php → update_option →
 * sanitize_option）交进来之前已经去过斜杠，这里不再 wp_unslash，否则真实的
 * 反斜杠会被二次剥离。
 * 三个复选框沿用 llms-settings 的口径：设置页表单必交 logo_id 隐藏域——它在
 * 而复选框键不在 = 本次没勾选 = 关；它不在（命令行 / 代码路径）键缺失 =
 * 本次没提交该键 = 保留原值。
 * 密码只写不读：留空保持不变；显式勾选「清除」才删；与库内现值（或同一请求
 * 上一次清洗结果）相同原样保留——update_option 每次都会重跑本回调，命令行
 * 「整组读出再写回」若不判同，密文会被再加密一层；缺 sodium 扩展拒绝保存。
 *
 * @param mixed $input 表单输入（核心已去斜杠）。
 * @return array
 */
function paddysun_ns_mail_sanitize( $input ) {
	static $last_result = null;
	$stored             = paddysun_ns_mail_settings();
	if ( ! current_user_can( 'manage_options' ) ) {
		return $stored; // 菜单声明的能力只影响菜单显示，这里再判一次。
	}
	if ( ! is_array( $input ) ) {
		return $stored;
	}

	$out = $stored;

	/* 报头 LOGO：附件 ID（0 = 回退站点图标）。这个隐藏域也是「本次是表单路径」的标记键。 */
	if ( array_key_exists( 'logo_id', $input ) ) {
		$out['logo_id'] = absint( $input['logo_id'] );
	}
	$form_submitted = array_key_exists( 'logo_id', $input );

	/* 站长邮箱 / 发件人：留空合法（回退站点默认）。 */
	foreach ( array( 'webmaster_email', 'from_email' ) as $key ) {
		if ( array_key_exists( $key, $input ) ) {
			$value = sanitize_text_field( str_replace( "\0", '', (string) $input[ $key ] ) );
			if ( '' !== $value && ! is_email( $value ) ) {
				add_settings_error(
					PADDYSUN_NS_MAIL_OPTION,
					'paddysun_ns_mail_bad_' . $key,
					/* translators: %s: 邮箱地址。 */
					sprintf( __( '「%s」不是合法的邮箱地址，已保留原值。', 'paddysun-newsprint' ), esc_html( $value ) ),
					'error'
				);
			} else {
				$out[ $key ] = $value;
			}
		}
	}
	if ( array_key_exists( 'from_name', $input ) ) {
		$out['from_name'] = sanitize_text_field( str_replace( "\0", '', (string) $input['from_name'] ) );
	}
	/* 回复通知开关：复选框。表单路径缺键 = 未勾选 = 关；代码路径缺键 = 保留原值。 */
	if ( array_key_exists( 'notify_enabled', $input ) ) {
		$out['notify_enabled'] = ! empty( $input['notify_enabled'] );
	} elseif ( $form_submitted ) {
		$out['notify_enabled'] = false;
	}
	/* SMTP。 */
	if ( array_key_exists( 'smtp_enabled', $input ) ) {
		$out['smtp_enabled'] = ! empty( $input['smtp_enabled'] );
	} elseif ( $form_submitted ) {
		$out['smtp_enabled'] = false;
	}
	if ( array_key_exists( 'smtp_host', $input ) ) {
		$out['smtp_host'] = sanitize_text_field( str_replace( "\0", '', (string) $input['smtp_host'] ) );
	}
	if ( array_key_exists( 'smtp_port', $input ) ) {
		$out['smtp_port'] = min( 65535, max( 1, absint( $input['smtp_port'] ) ) );
	}
	if ( array_key_exists( 'smtp_enc', $input ) ) {
		$enc             = (string) $input['smtp_enc'];
		$out['smtp_enc'] = in_array( $enc, array( '', 'tls', 'ssl' ), true ) ? $enc : $stored['smtp_enc'];
	}
	if ( array_key_exists( 'smtp_auth', $input ) ) {
		$out['smtp_auth'] = ! empty( $input['smtp_auth'] );
	} elseif ( $form_submitted ) {
		$out['smtp_auth'] = false;
	}
	if ( array_key_exists( 'smtp_user', $input ) ) {
		$out['smtp_user'] = sanitize_text_field( str_replace( "\0", '', (string) $input['smtp_user'] ) );
	}
	/* 密码：只写不读。留空 = 保持不变；勾「清除」= 删除；填了 = 加密入库。 */
	if ( array_key_exists( 'smtp_pass_clear', $input ) && ! empty( $input['smtp_pass_clear'] ) ) {
		$out['smtp_pass'] = '';
		add_settings_error( PADDYSUN_NS_MAIL_OPTION, 'paddysun_ns_mail_pass_cleared', __( '已清除库内保存的 SMTP 密码。', 'paddysun-newsprint' ), 'updated' );
	} elseif ( array_key_exists( 'smtp_pass', $input ) && is_string( $input['smtp_pass'] ) && '' !== $input['smtp_pass'] ) {
		if ( paddysun_ns_mail_smtp_password_constant() ) {
			add_settings_error( PADDYSUN_NS_MAIL_OPTION, 'paddysun_ns_mail_pass_const', __( 'SMTP 密码已由 wp-config 常量接管，本次输入未保存。', 'paddysun-newsprint' ), 'warning' );
		} elseif ( ! extension_loaded( 'sodium' ) ) {
			add_settings_error( PADDYSUN_NS_MAIL_OPTION, 'paddysun_ns_mail_pass_no_sodium', __( '服务器缺少 sodium 扩展，无法加密保存密码；请在 wp-config.php 定义 PADDYSUN_NS_SMTP_PASSWORD 常量。', 'paddysun-newsprint' ), 'error' );
		} elseif ( $input['smtp_pass'] === $stored['smtp_pass']
			|| ( is_array( $last_result ) && $input['smtp_pass'] === (string) $last_result['smtp_pass'] ) ) {
			/*
			与库内现值相同：不是新密码，原样保留。「读出整组、改一键、写回」的路径
			 * 若不判同，update_option 重跑回调会把密文再加密一层，之后无法认证。
			 * 清洗过滤器挂 init 后，命令行运维（wp eval 里 wp_set_current_user(1)
			 * 后的 wp option update / update_option 整组写回）也真正走到这里：
			 * 密文写回密文不变、防二次加密在 CLI 可达。同一请求里刚清洗过一次
			 * （链式清洗）时，以上一次的清洗结果为基准保留，保证清洗是幂等的。 */
			if ( is_array( $last_result ) && $input['smtp_pass'] === (string) $last_result['smtp_pass'] ) {
				$out['smtp_pass'] = (string) $last_result['smtp_pass'];
			}
		} else {
			$plain = (string) $input['smtp_pass'];
			$plain = str_replace( "\0", '', $plain );
			if ( strlen( $plain ) > 1024 ) {
				$plain = paddysun_ns_safe_cut_bytes( $plain, 1024 ); // UTF-8 边界安全截断，不切半个字符。
			}
			$boxed = paddysun_ns_mail_smtp_encrypt( $plain );
			if ( '' === $boxed ) {
				add_settings_error( PADDYSUN_NS_MAIL_OPTION, 'paddysun_ns_mail_pass_no_sodium', __( '加密失败，密码未保存；请在 wp-config.php 定义 PADDYSUN_NS_SMTP_PASSWORD 常量。', 'paddysun-newsprint' ), 'error' );
			} else {
				$out['smtp_pass'] = $boxed;
				add_settings_error( PADDYSUN_NS_MAIL_OPTION, 'paddysun_ns_mail_pass_saved', __( 'SMTP 密码已加密保存（页面不回显；留空即保持不变）。', 'paddysun-newsprint' ), 'updated' );
			}
			/*
			原串即刻冲掉，不进任何日志。sodium_memzero 只有真扩展才有实现
			 * （sodium_compat 里它会直接抛异常），仅在扩展存在时调用。 */
			if ( extension_loaded( 'sodium' ) ) {
				sodium_memzero( $plain );
			}
		}
	}

	/*
	一致性：端口必须 1–65535（normalize 已夹取）；开启 SMTP 必须有主机——
	 * 主机为空时拒绝保存「启用」（PHPMailer 会退回 localhost，连接必然失败
	 * 并点亮熔断），其余字段照常保存。 */
	if ( $out['smtp_enabled'] && '' === trim( $out['smtp_host'] ) ) {
		$out['smtp_enabled'] = false;
		add_settings_error( PADDYSUN_NS_MAIL_OPTION, 'paddysun_ns_mail_host_empty', __( '已勾选「启用 SMTP」但主机为空：为避免整站出站邮件失败，本次保存不启用 SMTP（其余设置已保存）；请填写主机后重新保存。', 'paddysun-newsprint' ), 'error' );
	}
	/* 开启 + 需要认证 + 密码不可得：开关可以保存，但页面必须如实说明当前行为。 */
	if ( $out['smtp_enabled'] && $out['smtp_auth'] && ! paddysun_ns_mail_smtp_password_constant() && '' === paddysun_ns_mail_smtp_decrypt( $out['smtp_pass'] ) ) {
		add_settings_error( PADDYSUN_NS_MAIL_OPTION, 'paddysun_ns_mail_pass_missing', __( 'SMTP 已开启且要求认证，但密码不可得（未保存或解密失败）：出站邮件实际仍走 PHP mail()，密码保存成功后才会真正改走 SMTP。', 'paddysun-newsprint' ), 'warning' );
	}
	$out         = paddysun_ns_mail_normalize( $out );
	$last_result = $out;
	return $out;
}

/**
 * 注册设置（含清洗过滤器）。挂 `init` 而非 admin_init（P2①）：admin_init 在
 * wp-cli 等命令行进程不触发，清洗过滤器会整个缺席，`wp option update` 裸写
 * 落库（含明文 smtp_pass）。挂 init 后命令行也注册，无当前用户时清洗回调的
 * manage_options 守卫返回库内现值 → update_option 判等不落库。register_setting
 * 本身无输出、无渲染副作用，前台请求行为不变（get_option 的调用方都自带
 * 显式默认值，default_option 过滤器不改变读取结果）。
 *
 * @return void
 */
function paddysun_ns_mail_register_setting() {
	register_setting(
		PADDYSUN_NS_MAIL_GROUP,
		PADDYSUN_NS_MAIL_OPTION,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'paddysun_ns_mail_sanitize',
			'default'           => paddysun_ns_mail_defaults(),
			'show_in_rest'      => false,
		)
	);
}
add_action( 'init', 'paddysun_ns_mail_register_setting' );

/*
------------------------------------------------------------
 * 设置页：外观 → 邮件
 * ---------------------------------------------------------- */

function paddysun_ns_mail_add_page() {
	add_theme_page(
		__( '邮件', 'paddysun-newsprint' ),
		__( '邮件', 'paddysun-newsprint' ),
		'manage_options',
		PADDYSUN_NS_MAIL_SLUG,
		'paddysun_ns_mail_render_page'
	);
}
add_action( 'admin_menu', 'paddysun_ns_mail_add_page' );

/**
 * 设置页（含报头 LOGO 选图、站长邮箱、SMTP、发送记录、测试邮件）。
 *
 * @return void
 */
function paddysun_ns_mail_render_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$s        = paddysun_ns_mail_settings();
	$constant = paddysun_ns_mail_smtp_password_constant();
	$sodium   = extension_loaded( 'sodium' );
	$palette  = paddysun_ns_mail_palette();
	$logo_url = paddysun_ns_mail_logo_url();
	$log      = paddysun_ns_mail_log_entries();
	$let_go   = paddysun_ns_mail_smtp_let_go();
	$has_pass = $constant || ( '' !== $s['smtp_pass'] );

	/*
	模板层让位提示：渲染时实时探测三个邮件扩展点（与 email-style.php 的
	 * paddysun_ns_email_maybe_style() 同一判定、同一排除清单），第三方在
	 * wp_loaded 之后才挂的过滤器也能在这里被发现。 */
	$template_taken = false;
	if ( function_exists( 'paddysun_ns_email_hook_taken' ) ) {
		$own_mail_hooks = array(
			'paddysun_ns_email_wrap',
			'paddysun_ns_email_content_type',
			'paddysun_ns_email_alt_body',
			'paddysun_ns_smtp_breaker',
			/*
			核心默认挂在 wp_mail 上（functions.php 载入时 remove）；哪天这行被
				「清理」或有插件把它加回来，也不算第三方，设置页不误报让位。 */
			'wp_staticize_emoji_for_email',
		);
		$template_taken = paddysun_ns_email_hook_taken( 'pre_wp_mail', $own_mail_hooks )
			|| paddysun_ns_email_hook_taken( 'wp_mail', $own_mail_hooks )
			|| paddysun_ns_email_hook_taken( 'wp_mail_content_type', $own_mail_hooks );
	}

	$enc_labels = array(
		''    => __( '无', 'paddysun-newsprint' ),
		'tls' => __( 'STARTTLS', 'paddysun-newsprint' ),
		'ssl' => __( 'SSL', 'paddysun-newsprint' ),
	);
	?>
	<div class="wrap">
		<h1><?php esc_html_e( '邮件', 'paddysun-newsprint' ); ?></h1>
		<?php settings_errors(); ?>
		<?php if ( $template_taken ) : ?>
			<div class="notice notice-warning inline"><p><?php esc_html_e( '检测到其他组件已接管出站邮件内容（pre_wp_mail / wp_mail / wp_mail_content_type 过滤器），主题的邮件外观模板暂不生效。', 'paddysun-newsprint' ); ?></p></div>
		<?php endif; ?>

		<form action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>" method="post">
			<?php settings_fields( PADDYSUN_NS_MAIL_GROUP ); ?>

			<h2 class="title"><?php esc_html_e( '邮件外观', 'paddysun-newsprint' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( '调色板', 'paddysun-newsprint' ); ?></th>
					<td>
						<p class="description"><?php esc_html_e( '出站邮件是报纸风信纸，颜色跟随主题调色板（含风格变体与站点编辑器的自定义）。当前解析：', 'paddysun-newsprint' ); ?></p>
						<p>
							<?php
							/* 色名沿用 theme.json 的「Color name」上下文，与样式面板同一批译文。 */
							$chips = array(
								_x( '纸面', 'Color name', 'paddysun-newsprint' ) => $palette['paper'],
								_x( '纸影', 'Color name', 'paddysun-newsprint' ) => $palette['paper_shade'],
								_x( '纸晕', 'Color name', 'paddysun-newsprint' ) => $palette['paper_tint'],
								_x( '墨', 'Color name', 'paddysun-newsprint' )   => $palette['ink'],
								_x( '墨·淡', 'Color name', 'paddysun-newsprint' ) => $palette['ink_ghost'],
								_x( '深红', 'Color name', 'paddysun-newsprint' ) => $palette['accent'],
								_x( '规线', 'Color name', 'paddysun-newsprint' ) => $palette['rule'],
							);
							foreach ( $chips as $label => $hex ) {
								printf(
									'<span style="display:inline-block;margin:2px 10px 2px 0;"><span style="display:inline-block;width:14px;height:14px;border:1px solid #8c8f94;vertical-align:-2px;background:%1$s;"></span> %2$s <code>%3$s</code></span>',
									esc_attr( $hex ),
									esc_html( $label ),
									esc_html( strtoupper( $hex ) )
								);
							}
							?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="paddysun-ns-mail-logo"><?php esc_html_e( '报头 LOGO 方图', 'paddysun-newsprint' ); ?></label></th>
					<td>
						<input type="hidden" name="<?php echo esc_attr( PADDYSUN_NS_MAIL_OPTION ); ?>[logo_id]" id="paddysun-ns-mail-logo" value="<?php echo esc_attr( (string) $s['logo_id'] ); ?>" data-np-mail-logo-input="1" />
						<span data-np-mail-logo-preview="1">
						<?php
						if ( $logo_url ) :
							?>
							<img src="<?php echo esc_url( $logo_url ); ?>" alt="" style="max-width:96px;max-height:96px;display:block;margin-bottom:6px;" /><?php endif; ?></span>
						<?php $logo_issue = function_exists( 'paddysun_ns_mail_logo_issue' ) ? paddysun_ns_mail_logo_issue() : ''; ?>
			<?php if ( '' !== $logo_issue ) : ?>
							<p class="description" style="color:#b32d2e"><?php echo esc_html( $logo_issue ); ?></p>
						<?php endif; ?>
						<button type="button" class="button" data-np-mail-logo-pick="1"><?php esc_html_e( '从媒体库选择', 'paddysun-newsprint' ); ?></button>
						<button type="button" class="button-link" data-np-mail-logo-clear="1"><?php esc_html_e( '清除（回站点图标）', 'paddysun-newsprint' ); ?></button>
						<p class="description"><?php esc_html_e( '显示为 48×48 的方图（取媒体库「缩略图」尺寸，天然正方形裁切）；只接受本站域名下的图片；未选时用站点图标，都没有则退回纯文字报头。收件客户端默认拦截图片，报头不依赖它。', 'paddysun-newsprint' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="paddysun-ns-mail-webmaster"><?php esc_html_e( '站长邮箱', 'paddysun-newsprint' ); ?></label></th>
					<td>
						<input type="text" class="regular-text" id="paddysun-ns-mail-webmaster" name="<?php echo esc_attr( PADDYSUN_NS_MAIL_OPTION ); ?>[webmaster_email]" value="<?php echo esc_attr( $s['webmaster_email'] ); ?>" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>" />
						<p class="description"><?php esc_html_e( '选填。填了以后，所有邮件页脚统一显示「站长邮箱：…」；出站邮件本身没有 Reply-To 时也设为站长邮箱。留空则页脚显示「本邮件由站点自动发出」。', 'paddysun-newsprint' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( '发件人', 'paddysun-newsprint' ); ?></th>
					<td>
						<label style="margin-right:12px;"><?php esc_html_e( '名称', 'paddysun-newsprint' ); ?>
							<input type="text" class="regular-text" name="<?php echo esc_attr( PADDYSUN_NS_MAIL_OPTION ); ?>[from_name]" value="<?php echo esc_attr( $s['from_name'] ); ?>" placeholder="<?php echo esc_attr( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ); ?>" />
						</label>
						<label><?php esc_html_e( '地址', 'paddysun-newsprint' ); ?>
							<input type="text" class="regular-text" name="<?php echo esc_attr( PADDYSUN_NS_MAIL_OPTION ); ?>[from_email]" value="<?php echo esc_attr( $s['from_email'] ); ?>" placeholder="wordpress@<?php echo esc_attr( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ); ?>" />
						</label>
						<p class="description"><?php esc_html_e( '留空用站点默认；填了以后整站出站邮件都用它（不限于 SMTP）。多数邮件服务商要求发件地址与 SMTP 认证账号一致：SMTP 实际接管发信且地址留空时，主题默认取 SMTP 用户名（须是邮箱）。', 'paddysun-newsprint' ); ?></p>
					</td>
				</tr>
			</table>

			<h2 class="title"><?php esc_html_e( '回复通知', 'paddysun-newsprint' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( '回信通知', 'paddysun-newsprint' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( PADDYSUN_NS_MAIL_OPTION ); ?>[notify_enabled]" value="1"<?php checked( $s['notify_enabled'] ); ?>>
							<?php esc_html_e( '开启评论回信通知', 'paddysun-newsprint' ); ?>
						</label>
						<p class="description"><?php esc_html_e( '评论者在评论区勾选「有人回信时邮件通知我」后，其评论收到已批准的回复时收到一封通知（默认开；只通知直接被回复的那条评论，可一键退订）。', 'paddysun-newsprint' ); ?></p>
					</td>
				</tr>
			</table>

			<h2 class="title"><?php esc_html_e( 'SMTP', 'paddysun-newsprint' ); ?></h2>
			<?php if ( $let_go ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( '检测到其他组件已接管出站邮件（phpmailer_init），主题的 SMTP 设置暂不生效。', 'paddysun-newsprint' ); ?></p></div>
			<?php endif; ?>
			<?php if ( ! $let_go && $s['smtp_enabled'] && $s['smtp_auth'] && ! $constant && '' === paddysun_ns_mail_smtp_password() ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( '当前状态：SMTP 已开启且要求认证，但密码不可得（未保存或解密失败）——出站邮件实际仍走 PHP mail()，保存密码后才会真正改走 SMTP。', 'paddysun-newsprint' ); ?></p></div>
			<?php endif; ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( '启用 SMTP', 'paddysun-newsprint' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( PADDYSUN_NS_MAIL_OPTION ); ?>[smtp_enabled]" value="1"<?php checked( $s['smtp_enabled'] ); ?>>
							<?php esc_html_e( '开启后整站出站邮件改走 SMTP', 'paddysun-newsprint' ); ?>
						</label>
						<p class="description"><?php esc_html_e( '默认关闭。配置错误会连密码重设邮件也发不出，请先用「发送测试邮件」验证。连接超时 10 秒；同一请求内首次连接失败后不再重试。', 'paddysun-newsprint' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="paddysun-ns-mail-host"><?php esc_html_e( '主机', 'paddysun-newsprint' ); ?></label></th>
					<td><input type="text" class="regular-text code" id="paddysun-ns-mail-host" name="<?php echo esc_attr( PADDYSUN_NS_MAIL_OPTION ); ?>[smtp_host]" value="<?php echo esc_attr( $s['smtp_host'] ); ?>" placeholder="smtp.example.com" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="paddysun-ns-mail-port"><?php esc_html_e( '端口', 'paddysun-newsprint' ); ?></label></th>
					<td>
						<input type="number" class="small-text" id="paddysun-ns-mail-port" name="<?php echo esc_attr( PADDYSUN_NS_MAIL_OPTION ); ?>[smtp_port]" min="1" max="65535" value="<?php echo esc_attr( (string) $s['smtp_port'] ); ?>" />
						<p class="description"><?php esc_html_e( '默认 465（SSL）。', 'paddysun-newsprint' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( '加密方式', 'paddysun-newsprint' ); ?></th>
					<td>
						<?php foreach ( $enc_labels as $value => $label ) : ?>
							<p style="margin:6px 0">
								<label>
									<input type="radio" name="<?php echo esc_attr( PADDYSUN_NS_MAIL_OPTION ); ?>[smtp_enc]" value="<?php echo esc_attr( $value ); ?>"<?php checked( $s['smtp_enc'], $value ); ?>>
									<?php echo esc_html( $label ); ?>
								</label>
							</p>
						<?php endforeach; ?>
						<p class="description"><?php esc_html_e( '无明文发信；证书校验不可关闭。端口 465 配 SSL，587 通常配 STARTTLS。', 'paddysun-newsprint' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( '认证', 'paddysun-newsprint' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( PADDYSUN_NS_MAIL_OPTION ); ?>[smtp_auth]" value="1"<?php checked( $s['smtp_auth'] ); ?>>
							<?php esc_html_e( '需要账号密码认证', 'paddysun-newsprint' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="paddysun-ns-mail-user"><?php esc_html_e( '用户名', 'paddysun-newsprint' ); ?></label></th>
					<td>
						<input type="text" class="regular-text code" id="paddysun-ns-mail-user" name="<?php echo esc_attr( PADDYSUN_NS_MAIL_OPTION ); ?>[smtp_user]" value="<?php echo esc_attr( $s['smtp_user'] ); ?>" />
						<p class="description"><?php esc_html_e( '多数服务商是完整邮箱地址。', 'paddysun-newsprint' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="paddysun-ns-mail-pass"><?php esc_html_e( '密码', 'paddysun-newsprint' ); ?></label></th>
					<td>
						<?php if ( $constant ) : ?>
							<p class="description" style="margin:0"><strong><?php esc_html_e( '已由 wp-config 常量 PADDYSUN_NS_SMTP_PASSWORD 接管：密码不进数据库，此页不显示、也无法修改。', 'paddysun-newsprint' ); ?></strong></p>
						<?php else : ?>
							<input type="password" class="regular-text code" id="paddysun-ns-mail-pass" name="<?php echo esc_attr( PADDYSUN_NS_MAIL_OPTION ); ?>[smtp_pass]" value="" autocomplete="new-password" />
							<?php if ( ! $sodium ) : ?>
								<p class="description" style="color:#b32d2e"><?php esc_html_e( '本服务器缺少 sodium 扩展，无法加密保存密码；请在 wp-config.php 定义 PADDYSUN_NS_SMTP_PASSWORD 常量。', 'paddysun-newsprint' ); ?></p>
							<?php endif; ?>
							<p>
								<label><input type="checkbox" name="<?php echo esc_attr( PADDYSUN_NS_MAIL_OPTION ); ?>[smtp_pass_clear]" value="1"> <?php esc_html_e( '清除已保存的密码', 'paddysun-newsprint' ); ?></label>
							</p>
							<p class="description">
								<?php
								if ( $has_pass ) {
									esc_html_e( '已加密保存（sodium，密钥由站点密钥派生）。为安全起见页面不回显：留空即保持不变。', 'paddysun-newsprint' );
								} else {
									esc_html_e( '尚未保存。加密入库，绝不存明文；也可在 wp-config.php 定义 PADDYSUN_NS_SMTP_PASSWORD 常量（密码完全不进数据库）。', 'paddysun-newsprint' );
								}
								?>
							</p>
						<?php endif; ?>
					</td>
				</tr>
			</table>

			<?php submit_button( __( '保存邮件设置', 'paddysun-newsprint' ) ); ?>
		</form>

		<h2 class="title"><?php esc_html_e( '发送测试邮件', 'paddysun-newsprint' ); ?></h2>
		<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
			<input type="hidden" name="action" value="paddysun_ns_mail_test" />
			<?php wp_nonce_field( 'paddysun_ns_mail_test' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="paddysun-ns-mail-test-to"><?php esc_html_e( '收件地址', 'paddysun-newsprint' ); ?></label></th>
					<td>
						<input type="text" class="regular-text" id="paddysun-ns-mail-test-to" name="paddysun_ns_mail_test_to" value="<?php echo esc_attr( '' !== $s['webmaster_email'] ? $s['webmaster_email'] : get_option( 'admin_email' ) ); ?>" />
						<p class="description"><?php esc_html_e( '显式发送一封展示全部构件与当前色样的测试信（不随保存自动发送）。', 'paddysun-newsprint' ); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button( __( '发送测试邮件', 'paddysun-newsprint' ), 'secondary', 'paddysun-ns-mail-test-submit' ); ?>
		</form>

		<h2 class="title"><?php esc_html_e( '发送记录', 'paddysun-newsprint' ); ?></h2>
		<?php if ( empty( $log ) ) : ?>
			<p class="description"><?php esc_html_e( '暂无记录（最近 20 条出站邮件的结果会记在这里）。', 'paddysun-newsprint' ); ?></p>
		<?php else : ?>
			<table class="widefat striped" style="max-width:860px">
				<thead>
					<tr><th style="width:140px"><?php esc_html_e( '时间（UTC）', 'paddysun-newsprint' ); ?></th><th style="width:220px"><?php esc_html_e( '收件人', 'paddysun-newsprint' ); ?></th><th><?php esc_html_e( '主题', 'paddysun-newsprint' ); ?></th><th style="width:90px"><?php esc_html_e( '结果', 'paddysun-newsprint' ); ?></th></tr>
				</thead>
				<tbody>
					<?php foreach ( $log as $entry ) : ?>
						<tr>
							<td><?php echo esc_html( $entry['time'] ); ?></td>
							<td><?php echo esc_html( $entry['to'] ); ?></td>
							<td><?php echo esc_html( $entry['subject'] ); ?></td>
							<td>
								<?php if ( ! empty( $entry['ok'] ) ) : ?>
									<span style="color:#00700d"><?php esc_html_e( '成功', 'paddysun-newsprint' ); ?></span>
								<?php else : ?>
									<span style="color:#b32d2e"><?php esc_html_e( '失败', 'paddysun-newsprint' ); ?></span><?php echo '' !== $entry['error'] ? ' — ' . esc_html( $entry['error'] ) : ''; ?>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p>
				<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" style="display:inline">
					<input type="hidden" name="action" value="paddysun_ns_mail_log_clear" />
					<?php wp_nonce_field( 'paddysun_ns_mail_log_clear' ); ?>
					<button type="submit" class="button-link" style="cursor:pointer"><?php esc_html_e( '清空记录', 'paddysun-newsprint' ); ?></button>
				</form>
			</p>
		<?php endif; ?>
	</div>
	<?php
}

/*
------------------------------------------------------------
 * 设置页专属脚本：媒体库选 LOGO（沿用广告位页的做法）
 * ---------------------------------------------------------- */

function paddysun_ns_mail_admin_assets( $hook ) {
	if ( 'appearance_page_' . PADDYSUN_NS_MAIL_SLUG !== $hook ) {
		return;
	}
	wp_enqueue_media();
	wp_enqueue_script( 'jquery' );
	$media_title_js = esc_js( __( '选择报头 LOGO', 'paddysun-newsprint' ) );
	wp_add_inline_script(
		'jquery',
		<<<JS
jQuery(function ($) {
	var frame;
	$(document).on('click', '[data-np-mail-logo-pick]', function (e) {
		e.preventDefault();
		frame = wp.media({ title: '{$media_title_js}', library: { type: 'image' }, multiple: false });
		frame.on('select', function () {
			var att = frame.state().get('selection').first().toJSON();
			$('[data-np-mail-logo-input]').val(att.id);
			var url = (att.sizes && att.sizes.thumbnail) ? att.sizes.thumbnail.url : att.url;
			$('[data-np-mail-logo-preview]').html(
				$('<img>', { src: url, css: { maxWidth: 96, maxHeight: 96, display: 'block', marginBottom: 6 } })
			);
		});
		frame.open();
	});
	$(document).on('click', '[data-np-mail-logo-clear]', function (e) {
		e.preventDefault();
		$('[data-np-mail-logo-input]').val('0');
		$('[data-np-mail-logo-preview]').empty();
	});
});
JS
	);
}
add_action( 'admin_enqueue_scripts', 'paddysun_ns_mail_admin_assets' );

/*
------------------------------------------------------------
 * 测试邮件（页内显式触发，不随保存自动发送；独立 nonce + 能力再判）
 * ---------------------------------------------------------- */

/**
 * 发送测试邮件：展示模板全部构件 + 当前调色板色样。
 *
 * @return void
 */
function paddysun_ns_mail_send_test() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( '无权操作。', 'paddysun-newsprint' ), 403 );
	}
	check_admin_referer( 'paddysun_ns_mail_test' );

	$to = isset( $_POST['paddysun_ns_mail_test_to'] ) ? sanitize_text_field( wp_unslash( $_POST['paddysun_ns_mail_test_to'] ) ) : '';
	if ( '' === $to || ! is_email( $to ) ) {
		add_settings_error(
			PADDYSUN_NS_MAIL_OPTION,
			'paddysun_ns_mail_test_bad_to',
			sprintf(
				/* translators: %s: 收件地址。 */
				__( '「%s」不是合法的收件邮箱地址，测试邮件未发送。', 'paddysun-newsprint' ),
				esc_html( $to )
			),
			'error'
		);
		/*
		settings_errors 是瞬态化的：手动保存一条，并带上 settings-updated
		 * 参数（核心只在有它时才把瞬态导入显示、随后删除）。 */
		set_transient( 'settings_errors', get_settings_errors(), 30 );
		wp_safe_redirect(
			add_query_arg(
				array(
					'paddysun_ns_mail_test' => 'bad-to',
					'settings-updated'      => 'true',
				),
				admin_url( 'admin.php?page=' . PADDYSUN_NS_MAIL_SLUG )
			)
		);
		exit;
	}

	$site      = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$look      = paddysun_ns_mail_look();
	$p         = paddysun_ns_mail_palette();
	$webmaster = paddysun_ns_mail_settings( 'webmaster_email' );

	/* 色样：一行小方块。色名沿用 theme.json 的「Color name」上下文，与设置页色样同一批译文。 */
	$swatches    = array(
		_x( '纸面', 'Color name', 'paddysun-newsprint' )  => $p['paper'],
		_x( '纸影', 'Color name', 'paddysun-newsprint' )  => $p['paper_shade'],
		_x( '纸晕', 'Color name', 'paddysun-newsprint' )  => $p['paper_tint'],
		_x( '墨', 'Color name', 'paddysun-newsprint' )   => $p['ink'],
		_x( '墨·淡', 'Color name', 'paddysun-newsprint' ) => $p['ink_ghost'],
		_x( '深红', 'Color name', 'paddysun-newsprint' )  => $p['accent'],
		_x( '规线', 'Color name', 'paddysun-newsprint' )  => $p['rule'],
	);
	$swatch_html = '';
	foreach ( $swatches as $label => $hex ) {
		$swatch_html .= '<td align="center" style="padding:0 8px 0 0"><table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>'
			. '<td bgcolor="' . $hex . '" width="48" height="24" align="center" style="width:48px;height:24px;background:' . $hex . ';border:1px solid ' . $p['ink_ghost'] . ';font-family:' . $look['body'] . ';font-size:10px;color:' . ( in_array( $hex, array( $p['paper'], $p['paper_shade'], $p['paper_tint'] ), true ) ? $p['ink'] : $p['paper'] ) . '">' . esc_html( $hex ) . '</td></tr>'
			. '<tr><td align="center" style="font-family:' . $look['body'] . ';font-size:11px;color:' . $p['ink_ghost'] . ';padding-top:3px">' . esc_html( $label ) . '</td></tr>'
			. '</table></td>';
	}
	$swatches_table = '<table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>' . $swatch_html . '</tr></table>';

	/* 报头图片分支：LOGO 现值预览。 */
	$logo_state = paddysun_ns_mail_logo_url();
	$logo_line  = '' !== $logo_state
		? sprintf( /* translators: %s: 图片地址。 */ __( '当前报头 LOGO：%s', 'paddysun-newsprint' ), esc_html( $logo_state ) )
		: __( '当前无 LOGO 方图（未选自定义图且未设站点图标）：报头退回纯文字站名。', 'paddysun-newsprint' );

	$body  = paddysun_ns_mail_headline( esc_html__( '编辑部 · 测试', 'paddysun-newsprint' ), __( '这是一封测试邮件', 'paddysun-newsprint' ) );
	$body .= paddysun_ns_mail_para(
		esc_html(
			sprintf(
				/* translators: %s: 站点名。 */
				__( '「%s」的出站邮件模板工作正常。这封信展示模板的全部构件与当前调色板色样。', 'paddysun-newsprint' ),
				$site
			)
		)
	);
	$body .= paddysun_ns_mail_para( esc_html( $logo_line ) );
	$body .= paddysun_ns_mail_quote( esc_html__( '这是一段来信摘录：实线竖条加纸晕底，表示已经刊出的评论。', 'paddysun-newsprint' ), 'published' );
	$body .= paddysun_ns_mail_info_rows(
		array(
			array( esc_html__( '站点名', 'paddysun-newsprint' ), esc_html( $site ) ),
			array(
				esc_html__( '站长邮箱', 'paddysun-newsprint' ),
				'' !== $webmaster && is_email( $webmaster ) ? esc_html( $webmaster ) : esc_html__( '未填写', 'paddysun-newsprint' ),
			),
		)
	);
	$body .= paddysun_ns_mail_para( esc_html__( '链接样式与页脚一致：', 'paddysun-newsprint' ) . paddysun_ns_mail_link( home_url( '/' ), esc_html__( '回到站点', 'paddysun-newsprint' ), '15px' ) . '。', 'ink', 'margin:20px 0 18px' );
	$body .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%"><tr><td style="padding-top:20px">' . $swatches_table . '</td></tr></table>';

	$html  = paddysun_ns_mail_letter(
		array(
			/* translators: %s: 站点名。 */
			'preview' => sprintf( __( '「%s」的一封测试邮件：模板全部构件与当前色样。', 'paddysun-newsprint' ), $site ),
			'body'    => $body,
		)
	);
	$plain = sprintf(
		/* translators: %s: 站点名。 */
		__( '「%s」的出站邮件模板工作正常。', 'paddysun-newsprint' ),
		$site
	) . "\n" . $logo_state . "\n";

	$subject = sprintf( /* translators: %s: 站点名。 */ __( '[%s] 测试邮件', 'paddysun-newsprint' ), $site );
	$sent    = paddysun_ns_mail_deliver( $to, $subject, $html, paddysun_ns_mail_plain( $plain ) );
	if ( $sent ) {
		add_settings_error( PADDYSUN_NS_MAIL_OPTION, 'paddysun_ns_mail_test_ok', sprintf( /* translators: %s: 收件地址。 */ __( '测试邮件已发往 %s。', 'paddysun-newsprint' ), esc_html( $to ) ), 'updated' );
	} else {
		add_settings_error( PADDYSUN_NS_MAIL_OPTION, 'paddysun_ns_mail_test_fail', sprintf( /* translators: %s: 收件地址。 */ __( '测试邮件发送失败（收件人 %s），失败原因见「发送记录」。', 'paddysun-newsprint' ), esc_html( $to ) ), 'error' );
	}

	/* settings_errors 是瞬态化的：手动保存一条，重定向后页面能显示。 */
	set_transient( 'settings_errors', get_settings_errors(), 30 );
	wp_safe_redirect( add_query_arg( 'settings-updated', 'true', admin_url( 'admin.php?page=' . PADDYSUN_NS_MAIL_SLUG ) ) );
	exit;
}
add_action( 'admin_post_paddysun_ns_mail_test', 'paddysun_ns_mail_send_test' );

/**
 * 清空发送记录（POST 表单触发；独立 nonce + 能力再判，与「发送测试邮件」同
 * 范式）。非 POST 一律拒绝执行写操作（F-P3-4：旧版是 GET+nonce 链接，带
 * cookie 的浏览器预取即可误触发清空；改 POST 后 GET 哪怕带合法 nonce 也不再
 * 落到 delete_option，直接回设置页）。
 *
 * @return void
 */
function paddysun_ns_mail_log_clear_post() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( '无权操作。', 'paddysun-newsprint' ), 403 );
	}
	if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) ) {
		wp_safe_redirect( admin_url( 'admin.php?page=' . PADDYSUN_NS_MAIL_SLUG ) );
		exit;
	}
	check_admin_referer( 'paddysun_ns_mail_log_clear' );
	paddysun_ns_mail_log_clear();
	wp_safe_redirect( admin_url( 'admin.php?page=' . PADDYSUN_NS_MAIL_SLUG ) );
	exit;
}
add_action( 'admin_post_paddysun_ns_mail_log_clear', 'paddysun_ns_mail_log_clear_post' );
