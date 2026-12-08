<?php
/**
 * 报纸风出站邮件模板（1.2.0 重写）。
 *
 * 站点邮件默认以 text/plain 发出。本文件给 wp_mail 出站邮件套一套**报纸风的
 * HTML 信纸**：表格布局、全部行内样式、系统衬线字体栈、600px 混合宽度
 * （条件注释内定宽 + width:100%/max-width 收窄），零外部资源——唯一例外是
 * 报头可选的 LOGO 方图，且必须托管在本站域名下；无追踪像素。同时为每封
 * 信附**从核心原始纯文本生成的** AltBody（1.1.2 的「HTML 剥标签」会压成
 * 一行，已弃用）。
 *
 * 两层结构（方案 3.2）：
 *  - 通用壳：先认整信（含 <!DOCTYPE / <html 原样放行，适配器生成的报纸信
 *    也走这条）；再看调用方 headers 里的 Content-Type（声明 text/plain 一律
 *    按纯文本转义，声明 text/html 按 HTML 走）；没有声明的，只有正文去掉
 *    首尾空白后以「<」开头才按 HTML 走，其余一律转义。纯文本保留换行成段、
 *    链接可点；HTML 片段只套壳不改写。
 *  - 专用适配器：每封核心邮件在自己的过滤器上直接生成报纸风正文与对应
 *    纯文本，从评论对象、用户对象取数，**不解析核心文案**——中文或英文
 *    站点都不依赖核心语言包，核心改文案不受影响。版面事实源：
 *    docs/paddy-newsprint-1.2.0-design/mail-samples/。
 *
 * 让位机制（方案 3.4）：`wp_loaded` 时点探测三个邮件扩展点是否被**非主题**
 * 的回调占用（主题自己的回调按函数名排除，1.1.2 的旧探测会把主题自己当成
 * 第三方而整体让位）；任一被占用则模板层整体不注册。SMTP 层在
 * inc/mail-smtp.php 里按同一思路独立探测 `phpmailer_init`。
 *
 * 已知边界（如实记录）：在 `wp_loaded` 之后才注册邮件钩子的组件探测不到，
 * 此时双方钩子按注册顺序共存，后注册者的返回值生效（核心过滤器语义）。
 *
 * @package Paddysun_Newsprint
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
AltBody 索引：md5(HTML 正文) => 纯文本。wp_mail 过滤器阶段写入，
	phpmailer_init 阶段取出（取出后保留：同一请求内再发同一份 HTML 仍能取到
	纯文本；登记按 md5 键覆盖，不会随请求无限累积）。 */
$GLOBALS['paddysun_ns_mail_plain'] = array();

add_action( 'wp_loaded', 'paddysun_ns_email_maybe_style' );

/**
 * 模板层是否在本次请求接管了邮件外观（让位时为 false：主题自制整信改走
 * 纯文本发送，避免与第三方邮件模板插件相互加工）。
 *
 * @return bool
 */
function paddysun_ns_mail_active() {
	return ! empty( $GLOBALS['paddysun_ns_mail_active'] );
}

/**
 * 发送一封主题信件：模板层接管时发 HTML（并登记纯文本降级），让位时发纯文本。
 * 主题内部通知与测试邮件统一走这里。
 *
 * @param string $to      收件人。
 * @param string $subject 主题。
 * @param string $html    整信 HTML。
 * @param string $plain   纯文本。
 * @return bool
 */
function paddysun_ns_mail_deliver( $to, $subject, $html, $plain, $headers = '' ) {
	if ( paddysun_ns_mail_active() ) {
		paddysun_ns_mail_register_plain( $html, $plain );
		return wp_mail( $to, $subject, $html, $headers );
	}
	return wp_mail( $to, $subject, $plain, $headers );
}

/*
------------------------------------------------------------
 * 让位判定：只看非主题的回调（按函数名排除主题自身）
 * ---------------------------------------------------------- */

/**
 * 某邮件扩展点上是否存在**主题之外**的回调。
 *
 * @param string   $tag 钩子名。
 * @param string[] $own 主题自身在该钩子上的回调函数名清单。
 * @return bool
 */
function paddysun_ns_email_hook_taken( $tag, $own ) {
	global $wp_filter;
	if ( ! isset( $wp_filter[ $tag ] ) ) {
		return false;
	}
	foreach ( $wp_filter[ $tag ]->callbacks as $callbacks ) {
		foreach ( $callbacks as $cb ) {
			$fn = $cb['function'];
			if ( is_string( $fn ) && in_array( $fn, $own, true ) ) {
				continue;
			}
			if ( is_array( $fn ) && is_object( $fn[0] ) && is_string( $fn[1] ) && in_array( $fn[1], $own, true ) ) {
				continue;
			}
			return true;
		}
	}
	return false;
}

/**
 * 模板层接管决策：三个邮件扩展点全部空闲（不含主题自身回调）才注册。
 *
 * @return void
 */
function paddysun_ns_email_maybe_style() {
	$own = array(
		'paddysun_ns_email_wrap',
		'paddysun_ns_email_content_type',
		'paddysun_ns_email_alt_body',
		'paddysun_ns_smtp_breaker',
		/*
		核心默认挂在 wp_mail 上（functions.php 载入时 remove）；哪天这行被
			「清理」或有插件把它加回来，也不算第三方，模板层不让位。 */
		'wp_staticize_emoji_for_email',
	);
	if ( paddysun_ns_email_hook_taken( 'pre_wp_mail', $own )
		|| paddysun_ns_email_hook_taken( 'wp_mail', $own )
		|| paddysun_ns_email_hook_taken( 'wp_mail_content_type', $own ) ) {
		$GLOBALS['paddysun_ns_mail_active'] = false;
		return; // 邮件外观已由其他组件管理，主题模板层整体让位。
	}
	$GLOBALS['paddysun_ns_mail_active'] = true;
	add_filter( 'wp_mail', 'paddysun_ns_email_wrap' );
	add_filter( 'wp_mail_content_type', 'paddysun_ns_email_content_type' );
	add_action( 'phpmailer_init', 'paddysun_ns_email_alt_body' );

	/* 适配器：只在模板层接管时挂——它们生成的整信需要壳层放行与 AltBody 通道。 */
	add_filter( 'retrieve_password_notification_email', 'paddysun_ns_mail_password_reset', 10, 4 );
	add_filter( 'wp_new_user_notification_email', 'paddysun_ns_mail_new_user', 10, 3 );
	add_filter( 'wp_new_user_notification_email_admin', 'paddysun_ns_mail_new_user_admin', 10, 3 );
	add_filter( 'password_change_email', 'paddysun_ns_mail_password_changed', 10, 3 );
	add_filter( 'comment_moderation_text', 'paddysun_ns_mail_moderation_text', 10, 2 );
	add_filter( 'comment_moderation_subject', 'paddysun_ns_mail_moderation_subject', 10, 2 );
	add_filter( 'comment_notification_recipients', 'paddysun_ns_mail_author_recipients', PHP_INT_MAX, 2 );
	add_filter( 'comment_notification_headers', 'paddysun_ns_mail_author_headers', 10, 2 );
	add_filter( 'comment_notification_text', 'paddysun_ns_mail_author_text', 10, 2 );
	add_filter( 'comment_notification_subject', 'paddysun_ns_mail_author_subject', 10, 2 );
}

/**
 * 出站内容类型：HTML（仅模板层接管时注册）。
 *
 * @return string
 */
function paddysun_ns_email_content_type() {
	return 'text/html';
}

/*
------------------------------------------------------------
 * 调色板：按 origin 分桶展平 + 半透明规线混成不透明（调研 A6）
 * ---------------------------------------------------------- */

/**
 * 展平全局调色板：default → blocks → theme → custom 依次覆盖，
 * 同 slug 取最后一层（custom > theme > default）。
 *
 * @return array<string,string> slug => 色值原样。
 */
function paddysun_ns_email_palette_flat() {
	static $flat = null;
	if ( null !== $flat ) {
		return $flat;
	}
	$flat     = array();
	$settings = wp_get_global_settings( array( 'color', 'palette' ) );
	if ( ! is_array( $settings ) ) {
		return $flat;
	}
	foreach ( array( 'default', 'blocks', 'theme', 'custom' ) as $bucket ) {
		if ( empty( $settings[ $bucket ] ) || ! is_array( $settings[ $bucket ] ) ) {
			continue;
		}
		foreach ( $settings[ $bucket ] as $entry ) {
			if ( ! empty( $entry['slug'] ) && isset( $entry['color'] ) && is_string( $entry['color'] ) ) {
				$flat[ $entry['slug'] ] = $entry['color'];
			}
		}
	}
	return $flat;
}

/**
 * 任意颜色叠在不透明底色上做线性混合，返回 #rrggbb（老客户端才不丢线）。
 * 支持 #rgb / #rrggbb / rgb() / rgba()，解析失败原样返回。
 *
 * @param string $color     前景色（可带 alpha）。
 * @param string $base      底色（须不透明）。
 * @return string
 */
function paddysun_ns_email_blend( $color, $base ) {
	$parse = static function ( $value ) {
		$value = trim( (string) $value );
		if ( preg_match( '/^#([0-9a-f]{6})$/i', $value, $m ) ) {
			return array( hexdec( substr( $m[1], 0, 2 ) ), hexdec( substr( $m[1], 2, 2 ) ), hexdec( substr( $m[1], 4, 2 ) ), 1.0 );
		}
		if ( preg_match( '/^#([0-9a-f]{3})$/i', $value, $m ) ) {
			$hex = $m[1];
			return array( hexdec( $hex[0] . $hex[0] ), hexdec( $hex[1] . $hex[1] ), hexdec( $hex[2] . $hex[2] ), 1.0 );
		}
		if ( preg_match( '/^rgba?\(\s*([\d.]+)[,\s]+([\d.]+)[,\s]+([\d.]+)(?:[,\s\/]+([\d.]+%?))?\s*\)$/i', $value, $m ) ) {
			$alpha = isset( $m[4] ) ? $m[4] : 1.0;
			if ( is_string( $alpha ) && false !== strpos( $alpha, '%' ) ) {
				$alpha = ( (float) str_replace( '%', '', $alpha ) ) / 100;
			}
			return array( (float) $m[1], (float) $m[2], (float) $m[3], max( 0.0, min( 1.0, (float) $alpha ) ) );
		}
		return null;
	};
	$fg    = $parse( $color );
	$base  = $parse( $base );
	if ( null === $fg || null === $base ) {
		return (string) $color;
	}
	$a   = (float) $fg[3];
	$out = '#';
	foreach ( array( 0, 1, 2 ) as $i ) {
		$c    = (int) round( $base[ $i ] * ( 1 - $a ) + $fg[ $i ] * $a );
		$out .= str_pad( dechex( max( 0, min( 255, $c ) ) ), 2, '0', STR_PAD_LEFT );
	}
	return $out;
}

/**
 * 邮件用色：纸面做信纸、纸影做页面底、纸晕做浅底、墨做正文与重线、
 * 墨·柔做卷期行、墨·淡做辅助文字、深红做眉题与链接、规线混纸面后做分隔线。
 * 子主题/插件可用 paddysun_ns_mail_palette 过滤器改映射。
 *
 * @return array<string,string> 语义键 => 不透明色值。
 */
function paddysun_ns_mail_palette() {
	static $palette = null;
	if ( null !== $palette ) {
		return $palette;
	}
	$flat  = paddysun_ns_email_palette_flat();
	$pick  = static function ( $slug, $fallback ) use ( $flat ) {
		return isset( $flat[ $slug ] ) && '' !== $flat[ $slug ] ? $flat[ $slug ] : $fallback;
	};
	$paper = $pick( 'paper', '#f4efe4' );
	/*
	页面底中性浅灰；摘录/行动区浅底取 #e7dfce（站长 11-29 二轮：浅灰改回暖纸影色）。
		与主题调色板脱钩，仅信纸/文字/深红继续跟调色板。 */
	$defaults = array(
		'paper'       => '#f4efe4',
		'paper_shade' => '#eaeae9',
		'paper_tint'  => '#e7dfce',
		'ink'         => '#1c1a17',
		'ink_muted'   => '#3a3630',
		'ink_ghost'   => '#6b645a',
		'accent'      => '#6b1f1f',
		'rule'        => 'rgba(28,26,23,0.2)',
		'rule_faint'  => 'rgba(28,26,23,0.14)',
	);
	$values   = array(
		'paper'       => $paper,
		'paper_shade' => '#eaeae9',
		'paper_tint'  => '#e7dfce',
		'ink'         => $pick( 'ink', $defaults['ink'] ),
		'ink_muted'   => $pick( 'ink-muted', $defaults['ink_muted'] ),
		'ink_ghost'   => $pick( 'ink-ghost', $defaults['ink_ghost'] ),
		'accent'      => $pick( 'accent', $defaults['accent'] ),
		'rule'        => paddysun_ns_email_blend( $pick( 'rule', $defaults['rule'] ), $paper ),
		'rule_faint'  => paddysun_ns_email_blend( $pick( 'rule-faint', $defaults['rule_faint'] ), $paper ),
	);
	$values   = apply_filters( 'paddysun_ns_mail_palette', $values );

	/*
	出口归一：全部落成 #rrggbb（老客户端与客户端净化器只认六位十六进制）。
		rgba 先按现有混色规则对（过滤后的）纸面落成不透明；解析失败的键回退
		theme.json 默认值再归一。 */
	$hex     = static function ( $value ) use ( $values, $defaults ) {
		$base = isset( $values['paper'] ) && is_string( $values['paper'] ) && '' !== $values['paper'] ? $values['paper'] : $defaults['paper'];
		$out  = paddysun_ns_email_blend( (string) $value, $base );
		return ( is_string( $out ) && 1 === preg_match( '/^#[0-9a-f]{6}$/', $out ) ) ? $out : '';
	};
	$palette = array();
	foreach ( $values as $key => $value ) {
		$fallback = isset( $defaults[ $key ] ) ? $defaults[ $key ] : (string) $value;
		$out      = $hex( $value );
		if ( '' === $out ) {
			$out = $hex( $fallback );
		}
		if ( '' === $out ) {
			/* 纸面本身不可解析时 blend 恒失败：按默认纸面再混一次，保证出口必为 #rrggbb。 */
			$out = paddysun_ns_email_blend( (string) $fallback, $defaults['paper'] );
			$out = ( is_string( $out ) && 1 === preg_match( '/^#[0-9a-f]{6}$/', $out ) ) ? $out : (string) $fallback;
		}
		$palette[ $key ] = $out;
	}
	return $palette;
}

/*
------------------------------------------------------------
 * 报头素材：LOGO 方图（自定义 → 站点图标 → 无）与卷期令牌
 * ---------------------------------------------------------- */

/**
 * 报头 LOGO 地址（48×48 方图）。来源优先级（方案 3.6）：设置页选的自定义
 * 方图（媒体库「缩略图」尺寸）→ 站点图标（96）→ 空（退回纯文字报头）。
 * 只允许协议、域名、端口都与本站一致的地址（paddysun_ns_mail_logo_issue
 * 校验），不一致不输出。
 *
 * @return string 图片地址，可为空串。
 */
function paddysun_ns_mail_logo_url() {
	$url     = '';
	$logo_id = (int) paddysun_ns_mail_settings( 'logo_id' );
	if ( $logo_id ) {
		$url = (string) wp_get_attachment_image_url( $logo_id, 'thumbnail' );
		if ( '' === $url ) {
			$url = (string) wp_get_attachment_image_url( $logo_id, 'full' );
		}
	}
	if ( '' === $url ) {
		$url = (string) get_site_icon_url( 96 );
	}
	if ( '' === $url ) {
		return '';
	}
	if ( '' !== paddysun_ns_mail_logo_issue( $url ) ) {
		return '';
	}
	return $url;
}

/**
 * 报头 LOGO 不被采用的原因（设置页展示用）。空参按当前解析流程检查
 * （设置页选图 → 站点图标）；给了地址则只对该地址做协议 / 域名 / 端口
 * 校验，不回读设置。
 *
 * @param string $url 可选。要检查的图片地址；空串按当前解析流程。
 * @return string '' = 合格（或未选 LOGO，走纯文字报头）；否则为可翻译原因串。
 */
function paddysun_ns_mail_logo_issue( string $url = '' ): string {
	$url = trim( (string) $url );
	if ( '' === $url ) {
		$logo_id = (int) paddysun_ns_mail_settings( 'logo_id' );
		if ( $logo_id ) {
			$url = (string) wp_get_attachment_image_url( $logo_id, 'thumbnail' );
			if ( '' === $url ) {
				$url = (string) wp_get_attachment_image_url( $logo_id, 'full' );
			}
			if ( '' === $url ) {
				/* translators: %d: 媒体库附件 ID。 */
				return sprintf( __( '所选的 LOGO 图片（附件 ID %d）在媒体库里不存在。', 'paddysun-newsprint' ), $logo_id );
			}
		} else {
			$url = trim( (string) get_site_icon_url( 96 ) );
			if ( '' === $url ) {
				return ''; // 未选 LOGO 也没有站点图标：纯文字报头，视为合格。
			}
		}
	}

	$site_scheme = strtolower( (string) wp_parse_url( home_url(), PHP_URL_SCHEME ) );
	$site_host   = wp_parse_url( home_url(), PHP_URL_HOST );
	$scheme      = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
	$host        = wp_parse_url( $url, PHP_URL_HOST );
	if ( ! is_string( $site_host ) || ! is_string( $host ) || '' === $host || strtolower( $host ) !== strtolower( $site_host ) ) {
		return __( 'LOGO 图片不在本站域名下，邮件里不加载外域图片。', 'paddysun-newsprint' );
	}
	if ( $scheme !== $site_scheme ) {
		return __( 'LOGO 图片的传输协议（http/https）与本站不同。', 'paddysun-newsprint' );
	}

	/* 端口归一后比对：显式端口照算；缺省端口 http→80、https→443、其余 null。 */
	$norm_port = static function ( $scheme, $raw ) {
		$raw = (int) $raw;
		if ( $raw > 0 ) {
			return $raw;
		}
		if ( 'http' === $scheme ) {
			return 80;
		}
		if ( 'https' === $scheme ) {
			return 443;
		}
		return null;
	};
	if ( $norm_port( $scheme, wp_parse_url( $url, PHP_URL_PORT ) ) !== $norm_port( $site_scheme, wp_parse_url( home_url(), PHP_URL_PORT ) ) ) {
		return __( 'LOGO 图片的端口与本站不同。', 'paddysun-newsprint' );
	}
	return '';
}

/**
 * 报头卷期令牌（复用前台 paddysun_ns_dynamic_tokens()，值已 esc_html）。
 * PHP 日期格式串来自令牌表（{date}/{weekday}），无语言包时星期为英文属正常。
 *
 * @return array<string,string>
 */
function paddysun_ns_mail_tokens() {
	return function_exists( 'paddysun_ns_dynamic_tokens' )
		? paddysun_ns_dynamic_tokens()
		: array(
			'{issue}'   => '0',
			'{volume}'  => '1',
			/* translators: PHP 日期格式串。 */
			'{date}'    => esc_html( date_i18n( __( 'Y年n月j日', 'paddysun-newsprint' ) ) ),
			'{weekday}' => esc_html( date_i18n( 'l' ) ),
			'{site}'    => esc_html( get_bloginfo( 'name' ) ),
		);
}

/*
------------------------------------------------------------
 * 版面构件：行内样式的表格拼装（与 mail-samples/ 逐字节同构）
 * ---------------------------------------------------------- */

/**
 * 信纸版面公用的字体栈与色值。
 *
 * @return array{p:array<string,string>,display:string,body:string,kai:string}
 */
function paddysun_ns_mail_look() {
	$p       = paddysun_ns_mail_palette();
	$display = "Georgia,'Times New Roman','Noto Serif SC','Songti SC',SimSun,serif";
	$body    = "'Times New Roman',Georgia,'Noto Serif SC','Songti SC',SimSun,serif";
	$kai     = "'Kaiti SC','STKaiti',KaiTi,'KaiTi_GB2312','Songti SC',SimSun,serif";
	return compact( 'p', 'display', 'body', 'kai' );
}

/**
 * 正文段落。<br> 换行内容请先 esc_html。
 *
 * @param string $html  段内 HTML（调用方负责转义/组装）。
 * @param string $which 预设样式：ink（正文）/ soft（次级）/ ghost（小字）。
 * @param string $extra 追加样式。
 * @return string
 */
function paddysun_ns_mail_para( $html, $which = 'ink', $extra = '' ) {
	$look  = paddysun_ns_mail_look();
	$p     = $look['p'];
	$base  = array(
		'ink'   => array(
			'margin' => '0 0 16px',
			'color'  => $p['ink'],
		),
		'soft'  => array(
			'margin' => '20px 0 18px',
			'color'  => $p['ink_muted'],
		),
		'ghost' => array(
			'margin' => '14px 0 0',
			'color'  => $p['ink_ghost'],
			'size'   => '12px',
			'lh'     => '1.6',
		),
		'lead'  => array(
			'margin' => '0 0 22px',
			'color'  => $p['ink'],
		),
	);
	$s     = isset( $base[ $which ] ) ? $base[ $which ] : $base['ink'];
	$style = 'margin:' . $s['margin'] . ';font-family:' . $look['body'] . ';font-size:' . ( isset( $s['size'] ) ? $s['size'] : '15px' )
		. ';line-height:' . ( isset( $s['lh'] ) ? $s['lh'] : '1.75' ) . ';color:' . $s['color'] . ';word-wrap:break-word';
	if ( '' !== $extra ) {
		$style .= ';' . $extra;
	}
	return '<p style="' . esc_attr( $style ) . '">' . $html . '</p>';
}

/**
 * 行内链接的统一样式串（原始值，**不过 esc_attr**，站长定案）。
 * paddysun_ns_mail_link 与通用壳的自动链接共用，保证全信锚点样式逐字节同源。
 *
 * @param string $size 字号。
 * @param bool   $break_all 长地址用 word-break:break-all。
 * @return string
 */
function paddysun_ns_mail_link_style( $size = '15px', $break_all = false ) {
	$look = paddysun_ns_mail_look();
	/*
	样式**不过 esc_attr**（引号保持原样）：QQ 邮箱网页版的净化器会丢弃含
	 * &#039; 实体的锚点样式（页脚原生引号的锚点则保留红色，三轮实测一致）；
	 * 样式里全是主题内部常量，无用户输入。链接地址与文字由调用方转义。 */
	return 'color:' . $look['p']['accent'] . ';text-decoration:underline;font-family:' . $look['body']
		. ';font-size:' . $size . ';line-height:1.75' . ( $break_all ? ';word-break:break-all' : '' );
}

/**
 * 行内链接（深红下划线）。$text 须已转义。
 *
 * @param string $url  链接。
 * @param string $text 文字（已转义）。
 * @param string $size 字号。
 * @param bool   $break_all 长地址用 word-break:break-all。
 * @return string
 */
function paddysun_ns_mail_link( $url, $text, $size = '15px', $break_all = false ) {
	$style = paddysun_ns_mail_link_style( $size, $break_all );
	return '<a href="' . esc_url( $url ) . '" style="' . $style . '">' . $text . '</a>';
}

/**
 * 「标签淡墨 + 值墨色」信息行表。行无边框时传 'rule' => false。
 * $rows：array( label, value_html )。
 *
 * @param array $rows  行数据。
 * @param bool  $boxed 是否外包纸晕底（密码重设的账号票据）。
 * @return string
 */
function paddysun_ns_mail_info_rows( $rows, $boxed = false ) {
	$look  = paddysun_ns_mail_look();
	$p     = $look['p'];
	$last  = count( $rows ) - 1;
	$cells = '';
	foreach ( array_values( $rows ) as $i => $row ) {
		$border = $i < $last ? 'border-bottom:1px solid ' . $p['rule_faint'] . ';' : '';
		$cells .= '<tr>'
			. '<td valign="baseline" width="76" style="width:76px;padding:9px 0;' . $border . 'font-family:' . $look['body'] . ';font-size:13px;line-height:1.75;letter-spacing:.08em;color:' . $p['ink_ghost'] . '">' . $row[0] . '</td>'
			. '<td valign="baseline" style="padding:9px 0;' . $border . 'font-family:' . $look['body'] . ';font-size:15px;line-height:1.75;color:' . $p['ink'] . ';word-wrap:break-word">' . $row[1] . '</td>'
			. '</tr>';
	}
	$inner = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border-collapse:collapse">' . $cells . '</table>';
	if ( $boxed ) {
		$inner = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="' . $p['paper_tint'] . '" style="width:100%;background:' . $p['paper_tint'] . '"><tr><td style="padding:4px 18px">' . $inner . '</td></tr></table>';
	}
	return $inner;
}

/**
 * 来信摘录块。
 *
 * @param string $html    摘录正文（调用方负责转义）。
 * @param string $variant published（实线竖条 + 纸晕底，已刊出）/ pending（虚线竖条 + 纸晕底）。
 * @param bool   $gap_top 是否加外层 +20px 上间距（样张口径：摘录跟在信息行/
 *                        动作链接后面时 true；紧跟正文段落时 false——段落自
 *                        身的 margin-bottom 已提供 16px 间距）。
 * @return string
 */
function paddysun_ns_mail_quote( $html, $variant = 'published', $gap_top = true ) {
	$look = paddysun_ns_mail_look();
	$p    = $look['p'];
	/*
	线型二选一：border-left 缩写只能有一个 line-style，「3px dashed solid」整条
	 * 声明会被客户端丢弃（Mailpit 回路实测发现），样张口径是「3px dashed #…」。 */
	$style_word = 'pending' === $variant ? 'dashed' : 'solid';
	$cell       = 'padding:14px 18px 14px 16px;border-left:3px ' . $style_word . ' ' . $p['ink']
		. ';font-family:' . $look['body'] . ';font-size:15px;line-height:1.75;color:' . $p['ink']
		. ';word-wrap:break-word';
	/* 换行服务端转 <br>（Foxmail 等客户端不认 white-space:pre-wrap）。 */
	$body = nl2br( $html );
	$box  = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="' . $p['paper_tint'] . '" style="width:100%;background:' . $p['paper_tint'] . '"><tr><td style="' . esc_attr( $cell ) . '">' . $body . '</td></tr></table>';
	if ( ! $gap_top ) {
		return $box;
	}
	/* 外层表格负责与上文的上间距（样张口径） */
	return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%"><tr><td style="padding-top:20px">' . $box . '</td></tr></table>';
}

/**
 * 行动区：通栏纸晕底 + 小标 + 行内动作链接（无按钮构件，站长定案）。
 * 样张里行动区在正文单元格之外，作为独立的一行 <tr>；此处直接返回该 <td>，
 * 由信件组装函数放进行表格。
 *
 * @param string $eyebrow 处理方式/前往 之类小标。
 * @param string $links   动作行 HTML（可为空）。
 * @param string $note    末行小字 HTML（可为空）。
 * @return string
 */
function paddysun_ns_mail_action_block( $eyebrow, $links = '', $note = '' ) {
	$look = paddysun_ns_mail_look();
	$p    = $look['p'];
	$out  = '<p style="margin:0 0 12px;font-family:' . $look['body'] . ';font-size:11px;line-height:1.6;letter-spacing:.16em;color:' . $p['ink_ghost'] . '">' . $eyebrow . '</p>';
	if ( '' !== $links ) {
		/* 动作行：统一样式的行内链接（去按钮后动作区只有这一行动作）。 */
		$out .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%"><tr>'
			. '<td style="padding:0;font-family:' . $look['body'] . ';font-size:14px;line-height:2;color:' . $p['ink_muted'] . ';word-wrap:break-word">' . $links . '</td>'
			. '</tr></table>';
	}
	if ( '' !== $note ) {
		$out .= '<p style="margin:10px 0 0;font-family:' . $look['body'] . ';font-size:12px;line-height:1.7;color:' . $p['ink_ghost'] . ';word-wrap:break-word">' . $note . '</p>';
	}
	$td = 'padding:20px 24px 22px;background:' . $p['paper_tint'];
	return '<td bgcolor="' . $p['paper_tint'] . '" style="' . esc_attr( $td ) . '">' . $out . '</td>';
}

/**
 * 次要动作之间的「 · 」分隔符。
 *
 * @return string
 */
function paddysun_ns_mail_sep() {
	$look = paddysun_ns_mail_look();
	return '<span style="color:' . $look['p']['ink_ghost'] . '"> · </span>';
}

/*
------------------------------------------------------------
 * 信件组装：报头 + 版心 + 页脚（600px 混合宽度）
 * ---------------------------------------------------------- */

/**
 * 报头三行：LOGO/站名 → 卷期行 → 双规线。
 *
 * @return string
 */
function paddysun_ns_mail_masthead() {
	$look = paddysun_ns_mail_look();
	$p    = $look['p'];
	$t    = paddysun_ns_mail_tokens();
	$site = get_bloginfo( 'name' );
	$name = esc_html( wp_specialchars_decode( $site, ENT_QUOTES ) );
	$logo = paddysun_ns_mail_logo_url();

	if ( '' !== $logo ) {
		$brand     = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%"><tr>'
			. '<td valign="bottom" width="48" style="width:48px;padding:0 14px 4px 0"><img src="' . esc_url( $logo ) . '" alt="" width="48" height="48" style="display:block;width:48px;height:48px;border:0;-ms-interpolate-mode:bicubic" /></td>'
			. '<td valign="bottom" style="padding:0;font-family:' . $look['display'] . ';font-size:34px;line-height:1.15;letter-spacing:.12em;color:' . $p['ink'] . '">' . $name . '</td>'
			. '</tr></table>';
		$head_cell = 'padding:30px 24px 12px';
	} else {
		$brand     = $name;
		$head_cell = 'padding:34px 24px 12px';
	}

	$rule_style = 'font-family:' . $look['body'] . ';font-size:11px;line-height:1.4;letter-spacing:.08em;color:' . $p['ink_muted'];
	/*
	报头处的令牌值已 esc_html，拼接时不要再转义。 */
	/* translators: 1: 卷号，2: 期号。 */
	$issue_line = sprintf( __( '第 %1$s 卷 · 第 %2$s 期', 'paddysun-newsprint' ), $t['{volume}'], $t['{issue}'] );
	$date_line  = $t['{date}'] . ' ' . $t['{weekday}'];

	return '<tr><td style="' . esc_attr( $head_cell ) . '">' . $brand . '</td></tr>'
		. '<tr><td style="padding:0"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%">'
		. '<tr>'
		. '<td style="padding:8px 8px 10px 24px;border-top:1px solid ' . $p['ink'] . ';' . $rule_style . '">' . $issue_line . '</td>'
		. '<td align="right" style="padding:8px 24px 10px 8px;border-top:1px solid ' . $p['ink'] . ';' . $rule_style . ';font-weight:600;white-space:nowrap">' . $date_line . '</td>'
		. '</tr>'
		. '<tr><td colspan="2" style="padding:0;height:1px;line-height:1px;font-size:1px;border-top:1px solid ' . $p['ink'] . ';border-bottom:1px solid ' . $p['ink'] . '">&#160;</td></tr>'
		. '</table></td></tr>';
}

/**
 * 页脚：单规线 / 左站名链接 / 右落款（站长邮箱或「本邮件由站点自动发出」），
 * 其后可附收信原因与退订行。
 *
 * @param string $reason      收信原因行 HTML（可为空）。
 * @param string $extra_lines 退订等附加行 HTML（可为空）。
 * @return string
 */
function paddysun_ns_mail_footer( $reason = '', $extra_lines = '' ) {
	$look      = paddysun_ns_mail_look();
	$p         = $look['p'];
	$name      = esc_html( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
	$home      = home_url( '/' );
	$webmaster = paddysun_ns_mail_settings( 'webmaster_email' );
	$small     = 'font-family:' . $look['body'] . ';font-size:12px;line-height:1.6;color:' . $p['ink_ghost'] . ';word-wrap:break-word';
	/*
	页脚站名链接与正文行内链接同一构造（深红 underline，样式不过 esc_attr；
		早先的 border-bottom 写法已随「地址即链接」定案废弃，站长 11-29）。 */
	$left = paddysun_ns_mail_link( $home, $name, '12px' );
	if ( '' !== $webmaster && is_email( $webmaster ) ) {
		/*
		两段拼接（F-P3-1）：先 esc_html 前缀格式串再 sprintf 链接，不再依赖
		 * str_replace 原串匹配——邮箱含 `&`、`'` 等可实体化字符时旧写法在
		 * esc_html 后找不到原串，链接会静默消失。链接文字由 paddysun_ns_mail_link
		 * 内部按要求转义（$text 传入已 esc_html 的地址）；地址部分经 esc_url。
		 * esc_html 不改写 %s，译文格式串保持原 msgid。 */
		/* translators: %s: 站长邮箱地址。 */
		$right = sprintf(
			/* translators: %s: 站长邮箱地址。 */
			esc_html( __( '站长邮箱：%s', 'paddysun-newsprint' ) ),
			paddysun_ns_mail_link( 'mailto:' . $webmaster, esc_html( $webmaster ), '12px' )
		);
	} else {
		/* translators: %s: 站点名。 */
		$right = esc_html( sprintf( __( '本邮件由 %s 自动发出。', 'paddysun-newsprint' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ) );
	}
	$out = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%"><tr>'
		. '<td align="left" valign="top" style="' . $small . '">' . $left . '</td>'
		. '<td align="right" style="' . $small . '">' . $right . '</td>'
		. '</tr></table>';
	if ( '' !== $reason ) {
		$out .= '<p style="margin:14px 0 0;padding-top:12px;border-top:1px solid ' . $p['rule_faint'] . ';font-family:' . $look['body'] . ';font-size:12px;line-height:1.7;color:' . $p['ink_ghost'] . ';word-wrap:break-word">' . $reason . '</p>';
	}
	if ( '' !== $extra_lines ) {
		$out .= $extra_lines;
	}
	$td = 'padding:16px 24px 28px;border-top:1px solid ' . $p['rule'];
	return '<tr><td style="' . esc_attr( $td ) . '">' . $out . '</td></tr>';
}

/**
 * 信件全文：隐藏预览文字 + 外层纸影底 + 600px 信纸（条件注释定宽）+ 报头 +
 * 正文行 + 可选行动区行 + 页脚。
 *
 * @param array $spec {
 *     @type string $preview  预览文字。
 *     @type string $body     版心 HTML（眉题/标题/正文…，由组装方拼）。
 *     @type string $action   行动区 <td>（paddysun_ns_mail_action_block 的返回值，可为空）。
 *     @type string $reason   页脚收信原因 HTML。
 *     @type string $extra    页脚附加行 HTML（退订）。
 *     @type string $body_pad 版心内边距覆盖（默认 30px 24px 34px）。
 * }
 * @return string 完整 HTML 信件。
 */
function paddysun_ns_mail_letter( $spec ) {
	$look    = paddysun_ns_mail_look();
	$p       = $look['p'];
	$spec    = is_array( $spec ) ? $spec : array();
	$preview = isset( $spec['preview'] ) ? (string) $spec['preview'] : '';
	$pad     = isset( $spec['body_pad'] ) ? $spec['body_pad'] : '30px 24px 34px';

	$html = '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">' . "\n"
		. '<html xmlns="http://www.w3.org/1999/xhtml" lang="' . esc_attr( get_bloginfo( 'language' ) ) . '">' . "\n"
		. '<head><meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />' . "\n"
		. '<meta name="viewport" content="width=device-width, initial-scale=1" /></head>' . "\n"
		. '<body style="margin:0 !important;padding:0 !important;background:' . $p['paper_shade'] . ' !important">' . "\n";
	if ( '' !== $preview ) {
		/* 隐藏预览文字：零宽空格补位防止正文开头被截进预览（样张口径）。 */
		$html .= '<div style="display:none;font-size:1px;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;mso-hide:all">'
			. esc_html( $preview ) . str_repeat( '&#8203;', 100 ) . '</div>' . "\n";
	}
	$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="' . $p['paper_shade'] . '" style="background:' . $p['paper_shade'] . ';mso-table-lspace:0pt;mso-table-rspace:0pt">' . "\n<tr>"
		. '<td align="center" style="padding:24px 4px">' . "\n"
		. '<!--[if mso]><table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0"><tr><td align="center" style="padding:0"><![endif]-->' . "\n"
		. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;margin:0 auto;background:' . $p['paper'] . ';mso-table-lspace:0pt;mso-table-rspace:0pt">' . "\n"
		. paddysun_ns_mail_masthead() . "\n"
		. '<tr><td style="padding:' . esc_attr( $pad ) . '">' . ( isset( $spec['body'] ) ? $spec['body'] : '' ) . '</td></tr>' . "\n";
	if ( ! empty( $spec['action'] ) ) {
		$html .= '<tr>' . $spec['action'] . '</tr>' . "\n";
	}
	$html .= paddysun_ns_mail_footer( isset( $spec['reason'] ) ? $spec['reason'] : '', isset( $spec['extra'] ) ? $spec['extra'] : '' ) . "\n"
		. '</table>' . "\n"
		. '<!--[if mso]></td></tr></table><![endif]-->' . "\n"
		. '</td></tr></table>' . "\n</body>\n</html>";
	return $html;
}

/**
 * 眉题 + 大字标题。
 *
 * @param string $eyebrow 眉题（已转义或纯文本）。
 * @param string $title   标题（纯文本，内部转义）。
 * @return string
 */
function paddysun_ns_mail_headline( $eyebrow, $title ) {
	$look = paddysun_ns_mail_look();
	$p    = $look['p'];
	return '<p style="margin:0 0 10px;font-family:' . $look['body'] . ';font-size:12px;font-weight:700;letter-spacing:.16em;line-height:1.4;color:' . $p['accent'] . '">' . $eyebrow . '</p>'
		. '<h1 style="margin:0 0 18px;font-family:' . $look['display'] . ';font-size:25px;font-weight:700;line-height:1.3;color:' . $p['ink'] . '">' . esc_html( $title ) . '</h1>';
}

/*
------------------------------------------------------------
 * 纯文本：卷期行 + 原文 + 页脚（样张 *.txt 口径）
 * ---------------------------------------------------------- */

/**
 * 纯文本的卷期头行与分隔线。
 *
 * @return array{header:string,rule:string,footer_rule:string}
 */
function paddysun_ns_mail_plain_frame() {
	$t    = paddysun_ns_mail_tokens();
	$name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	/* translators: 1: 卷号，2: 期号。 */
	$issue  = sprintf( __( '第 %1$s 卷 · 第 %2$s 期', 'paddysun-newsprint' ), wp_specialchars_decode( $t['{volume}'], ENT_QUOTES ), wp_specialchars_decode( $t['{issue}'], ENT_QUOTES ) );
	$header = $name . ' · ' . $issue . ' · '
		. wp_specialchars_decode( $t['{date}'], ENT_QUOTES ) . ' ' . wp_specialchars_decode( $t['{weekday}'], ENT_QUOTES );
	return array(
		'header'      => $header,
		'rule'        => str_repeat( '=', 56 ),
		'footer_rule' => str_repeat( '-', 56 ),
	);
}

/**
 * 纯文本页脚行（站名 + 站长邮箱 / 自动发出说明）。
 *
 * @return string[]
 */
function paddysun_ns_mail_plain_footer_lines() {
	$webmaster = paddysun_ns_mail_settings( 'webmaster_email' );
	$name      = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$lines     = array( $name . '：' . home_url( '/' ) );
	if ( '' !== $webmaster && is_email( $webmaster ) ) {
		/* translators: %s: 站长邮箱地址。 */
		$lines[] = wp_specialchars_decode( sprintf( __( '站长邮箱：%s', 'paddysun-newsprint' ), $webmaster ), ENT_QUOTES );
	} else {
		/* translators: %s: 站点名。 */
		$lines[] = wp_specialchars_decode( sprintf( __( '本邮件由 %s 自动发出。', 'paddysun-newsprint' ), $name ), ENT_QUOTES );
	}
	return $lines;
}

/**
 * 登记一封「整信 HTML」对应的纯文本降级。适配器在生成 HTML 后调用；
 * phpmailer_init 阶段按 md5(Body) 取出作 AltBody。同一 HTML 重复登记按
 * md5 键覆盖。
 *
 * @param string $html  最终 HTML 全文。
 * @param string $plain 纯文本全文。
 * @return void
 */
function paddysun_ns_mail_register_plain( $html, $plain ) {
	$GLOBALS['paddysun_ns_mail_plain'][ md5( (string) $html ) ] = (string) $plain;
}

/**
 * 取某 HTML 对应的纯文本（phpmailer_init 阶段）。读取不删登记：同一请求里
 * 再发一份相同的 HTML（核心在收件人循环内会重跑过滤器）仍能取到 AltBody；
 * 登记表按 md5 键覆盖，不会随请求无限累积。
 *
 * @param string $html HTML 全文。
 * @return string 找不到返回空串。
 */
function paddysun_ns_mail_take_plain( $html ) {
	$key = md5( (string) $html );
	return isset( $GLOBALS['paddysun_ns_mail_plain'][ $key ] ) ? (string) $GLOBALS['paddysun_ns_mail_plain'][ $key ] : '';
}

/**
 * 组装纯文本全文（头 + 正文 + 页脚）。
 *
 * @param string   $content 正文。
 * @param string[] $extra_footer 页脚里正文原因等附加行（置于页脚分隔线之后）。
 * @return string
 */
function paddysun_ns_mail_plain( $content, $extra_footer = array() ) {
	$frame = paddysun_ns_mail_plain_frame();
	$out   = $frame['header'] . "\n" . $frame['rule'] . "\n\n" . trim( (string) $content ) . "\n\n"
		. $frame['footer_rule'] . "\n";
	$lines = array_merge( $extra_footer, paddysun_ns_mail_plain_footer_lines() );
	$out  .= implode( "\n", $lines ) . "\n";
	return $out;
}

/*
------------------------------------------------------------
 * 通用壳：wp_mail 过滤器（纯文本成段 / 片段套壳 / 整信放行）
 * ---------------------------------------------------------- */

/**
 * 给 make_clickable 生成的裸锚点补统一链接样式（与 paddysun_ns_mail_link
 * 逐字节同源，样式不过 esc_attr——站长定案）。
 *
 * @param string $html 含裸锚点的 HTML。
 * @return string
 */
function paddysun_ns_mail_style_autolinks( $html ) {
	return preg_replace_callback(
		'/<a (?![^>]*style=)[^>]*>/i',
		function ( $m ) {
			return rtrim( $m[0], '>' ) . ' style="' . paddysun_ns_mail_link_style() . '">';
		},
		(string) $html
	);
}

/**
 * 从调用方头部（串或数组）读 Content-Type 的媒体类型（分号前那段，小写）。
 * 没有声明返回空串。
 *
 * @param string|string[] $headers 头部。
 * @return string 如 text/html / text/plain；未声明为 ''。
 */
function paddysun_ns_mail_header_content_type( $headers ) {
	if ( is_array( $headers ) ) {
		$headers = implode( "\n", $headers );
	}
	$type = '';
	if ( preg_match( '/^content-type:[ \t]*([^;\s]+)/mi', (string) $headers, $m ) ) {
		$type = strtolower( trim( $m[1] ) );
	}
	return $type;
}

/**
 * wp_mail 过滤器：三路分流。先看是不是整信（含 <!DOCTYPE / <html / <body，
 * 适配器生成的报纸信与第三方自带信都算——核心给评论通知声明的 text/plain 头
 * 拦不住它，整信原样放行；<body 线索补回基线口径（1.2.0 修复周期 K-4：以
 * <body 开头、无 DOCTYPE/html 的第三方整信落 text/plain 支路会以可见源码
 * 示人））；再看调用方 headers 里的 Content-Type：
 *  - 声明 text/html → 按 HTML 走（片段套壳）；
 *  - 声明 text/plain → 一律按纯文本转义；
 *  - 没有声明 → 只有正文去掉首尾空白后以「<」开头才按 HTML 走，其余转义。
 * 纯文本 → 转义 + 自动链接 + 保留换行，套报纸壳并登记纯文本降级（从核心
 * 原文生成，不从 HTML 剥）；HTML 片段 → 只套壳。
 *
 * @param array $atts wp_mail 参数。
 * @return array
 */
function paddysun_ns_email_wrap( $atts ) {
	if ( empty( $atts['message'] ) || ! is_string( $atts['message'] ) ) {
		return $atts;
	}
	$message = $atts['message'];

	/*
	方案 3.7：信件未带 Reply-To 时补站长邮箱（对全部出站邮件生效；
		作者通知与回复通知的 Reply-To 已在各自过滤器里安排，此处自动让位）。 */
	$webmaster = paddysun_ns_mail_settings( 'webmaster_email' );
	if ( '' !== $webmaster && is_email( $webmaster ) && ! paddysun_ns_mail_has_reply_to( isset( $atts['headers'] ) ? $atts['headers'] : '' ) ) {
		$atts['headers'] = paddysun_ns_mail_append_header( isset( $atts['headers'] ) ? $atts['headers'] : '', 'Reply-To: ' . $webmaster );
	}

	/*
	完整 HTML（含本主题适配器生成的整信与第三方插件自带的信）→ 原样放行
	 * （纯文本降级由适配器自行登记）。 */
	$is_full_letter = false !== stripos( $message, '<html' ) || false !== stripos( $message, '<!doctype' ) || false !== stripos( $message, '<body' );
	if ( $is_full_letter ) {
		return $atts;
	}

	$content_type = paddysun_ns_mail_header_content_type( isset( $atts['headers'] ) ? $atts['headers'] : '' );
	$trimmed      = ltrim( $message );
	$looks_html   = ( '' !== $trimmed && '<' === $trimmed[0] ) || 'text/html' === $content_type;

	if ( $looks_html && 'text/plain' !== $content_type ) {
		/* HTML 片段：套壳，不生成纯文本降级（无法从来源还原）。 */
		$atts['message'] = paddysun_ns_mail_letter( array( 'body' => $message ) );
		return $atts;
	}

	/*
	纯文本（含声明了 text/plain 的信）：保留换行成段，链接可点；
	 * make_clickable 产生的锚点补上统一样式（否则客户端按默认蓝渲染）。 */
	$body_html = nl2br( paddysun_ns_mail_style_autolinks( make_clickable( esc_html( $message ) ) ) );
	$html      = paddysun_ns_mail_letter( array( 'body' => $body_html ) );
	$plain     = paddysun_ns_mail_plain( $message );
	paddysun_ns_mail_register_plain( $html, $plain );
	$atts['message'] = $html;

	return $atts;
}

/**
 * 头部串（或数组）里是否已带 Reply-To。
 *
 * @param string|string[] $headers 头部。
 * @return bool
 */
function paddysun_ns_mail_has_reply_to( $headers ) {
	if ( is_array( $headers ) ) {
		$headers = implode( "\n", $headers );
	}
	return (bool) preg_match( '/^reply-to:/mi', (string) $headers );
}

/**
 * 向头部（串或数组）追加一行。
 *
 * @param string|string[] $headers 头部。
 * @param string          $line    追加行。
 * @return string|string[]
 */
function paddysun_ns_mail_append_header( $headers, $line ) {
	if ( is_array( $headers ) ) {
		$headers[] = $line;
		return $headers;
	}
	$headers = trim( (string) $headers );
	return '' === $headers ? $line : $headers . "\n" . $line;
}

/**
 * AltBody：按 md5(Body) 取登记的纯文本（从核心原文 / 适配器生成）。
 *
 * @param \PHPMailer\PHPMailer\PHPMailer $phpmailer PHPMailer 实例。
 * @return void
 */
function paddysun_ns_email_alt_body( $phpmailer ) {
	if ( '' === (string) $phpmailer->Body || '' !== (string) $phpmailer->AltBody ) {
		return;
	}
	$plain = paddysun_ns_mail_take_plain( $phpmailer->Body );
	if ( '' !== $plain ) {
		$phpmailer->AltBody = $plain;
	}
}

/*
------------------------------------------------------------
 * 适配器 1/6：密码重设（retrieve_password_notification_email）
 * ---------------------------------------------------------- */

/**
 * 密码重设信。眉题「账号 · 密码重设」；纸晕票据列站点名与用户名；
 * 「非本人操作请忽略」；重设地址即链接（无按钮构件，站长定案）；未登录
 * 请求附 IP 备注。
 *
 * @param array   $email      {to,subject,message,headers}。
 * @param string  $key        重设密钥。
 * @param string  $user_login 登录名。
 * @param WP_User $user_data 用户对象。
 * @return array
 */
function paddysun_ns_mail_password_reset( $email, $key, $user_login, $user_data ) {
	$site   = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$login  = (string) $user_login;
	$locale = '';
	if ( $user_data instanceof WP_User ) {
		$locale = get_user_locale( $user_data );
	}
	/* 走 wp_login_url()：尊重 login_url 过滤器（自定义登录地址插件兼容）。 */
	$link = add_query_arg(
		array(
			'login'  => rawurlencode( $login ),
			'key'    => $key,
			'action' => 'rp',
		),
		wp_login_url()
	);
	if ( '' !== $locale ) {
		$link = add_query_arg( array( 'wp_lang' => $locale ), $link );
	}
	$link_esc = esc_html( $link );

	$body  = paddysun_ns_mail_headline(
		esc_html__( '账号 · 密码重设', 'paddysun-newsprint' ),
		__( '有人请求重设您的密码', 'paddysun-newsprint' )
	);
	$body .= paddysun_ns_mail_para( esc_html__( '有人请求重设以下账号的密码：', 'paddysun-newsprint' ) );
	$body .= paddysun_ns_mail_info_rows(
		array(
			array( esc_html__( '站点名', 'paddysun-newsprint' ), esc_html( $site ) ),
			array( esc_html__( '用户名', 'paddysun-newsprint' ), esc_html( $login ) ),
		),
		true
	);
	$body .= paddysun_ns_mail_para( esc_html__( '若这不是您本人操作的，请忽略此邮件。', 'paddysun-newsprint' ), 'soft' );
	$body .= paddysun_ns_mail_para( esc_html__( '若要重置密码，请访问以下地址：', 'paddysun-newsprint' ), 'ink', 'margin:20px 0 18px' );
	$body .= paddysun_ns_mail_para( paddysun_ns_mail_link( $link, esc_html( $link_esc ), '14px', true ), 'ink', 'margin:0 0 16px;word-break:break-all' );

	/* IP 备注：与核心同条件（未登录请求才附），仅提示不构成链接。 */
	$ip_note = '';
	if ( ! is_user_logged_in() && ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
		$ip = preg_replace( '/[^0-9a-fA-F:., ]/', '', (string) $_SERVER['REMOTE_ADDR'] );
		if ( '' !== $ip ) {
			/* translators: %s: 发起重设请求的 IP 地址。 */
			$ip_note = paddysun_ns_mail_para( esc_html( sprintf( __( '此密码重设请求来自 IP 地址 %s。', 'paddysun-newsprint' ), $ip ) ), 'ghost' );
		}
	}
	$body .= $ip_note;

	$html = paddysun_ns_mail_letter(
		array(
			/* translators: %s: 站点名。 */
			'preview'  => sprintf( __( '有人请求重设您在「%s」的密码。若这不是您本人的操作，忽略此邮件即可。', 'paddysun-newsprint' ), $site ),
			'body'     => $body,
			'body_pad' => '30px 24px 34px',
		)
	);

	$plain  = '';
	$plain .= esc_html__( '有人请求重设以下账号的密码：', 'paddysun-newsprint' ) . "\n\n"
		. __( '站点名', 'paddysun-newsprint' ) . '：' . $site . "\n\n"
		. __( '用户名', 'paddysun-newsprint' ) . '：' . $login . "\n\n"
		. esc_html__( '若这不是您本人操作的，请忽略此邮件。', 'paddysun-newsprint' ) . "\n\n"
		. esc_html__( '若要重置密码，请访问以下地址：', 'paddysun-newsprint' ) . "\n\n" . $link . "\n";
	if ( '' !== $ip_note ) {
		$plain .= "\n" . wp_strip_all_tags( $ip_note ) . "\n";
	}
	paddysun_ns_mail_register_plain( $html, paddysun_ns_mail_plain( $plain ) );

	$email['message'] = $html;
	/* translators: %s: 站点名。 */
	$email['subject'] = sprintf( __( '[%s] 密码重设', 'paddysun-newsprint' ), $site );
	return $email;
}

/*
------------------------------------------------------------
 * 适配器 2/6：新用户注册 → 用户本人（wp_new_user_notification_email）
 * ---------------------------------------------------------- */

/**
 * 「此链接 N 内有效」的 N：读 password_reset_expiration 实际秒数并人性化。
 *
 * @return string 人性化时长（如「24 小时」）。
 */
function paddysun_ns_mail_reset_lifetime_text() {
	$lifetime = (int) apply_filters( 'password_reset_expiration', DAY_IN_SECONDS );
	if ( $lifetime <= 0 ) {
		return '';
	}
	/* 样张口径：不足两天优先按「小时」报（一天 = 24 小时，不是 1 天）。 */
	if ( $lifetime < 2 * DAY_IN_SECONDS && 0 === $lifetime % HOUR_IN_SECONDS ) {
		$hours = (int) ( $lifetime / HOUR_IN_SECONDS );
		/* translators: %d: 小时数。 */
		return sprintf( _n( '%d 小时', '%d 小时', $hours, 'paddysun-newsprint' ), $hours );
	}
	if ( 0 === $lifetime % DAY_IN_SECONDS ) {
		$days = (int) ( $lifetime / DAY_IN_SECONDS );
		/* translators: %d: 天数。 */
		return sprintf( _n( '%d 天', '%d 天', $days, 'paddysun-newsprint' ), $days );
	}
	if ( 0 === $lifetime % HOUR_IN_SECONDS ) {
		$hours = (int) ( $lifetime / HOUR_IN_SECONDS );
		/* translators: %d: 小时数。 */
		return sprintf( _n( '%d 小时', '%d 小时', $hours, 'paddysun-newsprint' ), $hours );
	}
	if ( 0 === $lifetime % MINUTE_IN_SECONDS ) {
		$minutes = (int) ( $lifetime / MINUTE_IN_SECONDS );
		/* translators: %d: 分钟数。 */
		return sprintf( _n( '%d 分钟', '%d 分钟', $minutes, 'paddysun-newsprint' ), $minutes );
	}
	return '';
}

/**
 * 新用户注册信（发用户本人）。核心 7.1 原信只有「设置密码」一件事，
 * 版面也只排这一件事：无信息框；「此链接 N 内有效」读实际有效期后显示。
 * 重设密钥不经本过滤器传入，链接从核心原文里提取（与核心同一正则口径）；
 * 提不出链接时不接管，信走通用壳。
 *
 * @param array   $email   {to,subject,message,headers}。
 * @param WP_User $user    新用户。
 * @param string  $blogname 站点名（未转义口径由核心传入）。
 * @return array
 */
function paddysun_ns_mail_new_user( $email, $user, $blogname ) {
	$link = paddysun_ns_mail_extract_reset_link( isset( $email['message'] ) ? (string) $email['message'] : '' );
	if ( '' === $link ) {
		return $email;
	}
	$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

	$body     = paddysun_ns_mail_headline(
		esc_html__( '账号 · 新读者注册', 'paddysun-newsprint' ),
		__( '请设置您的登录密码', 'paddysun-newsprint' )
	);
	$body    .= paddysun_ns_mail_para( esc_html__( '若要设置密码，请访问以下地址：', 'paddysun-newsprint' ), 'lead' );
	$body    .= paddysun_ns_mail_para( paddysun_ns_mail_link( $link, esc_html( $link ), '14px', true ), 'ink', 'margin:0 0 16px;word-break:break-all' );
	$lifetime = paddysun_ns_mail_reset_lifetime_text();
	if ( '' !== $lifetime ) {
		/* translators: %s: 有效时长。 */
		$body .= paddysun_ns_mail_para( esc_html( sprintf( __( '此链接 %s内有效。', 'paddysun-newsprint' ), $lifetime ) ), 'ghost', 'margin:14px 0 0' );
	}

	$html  = paddysun_ns_mail_letter(
		array(
			/* translators: %s: 站点名。 */
			'preview'  => sprintf( __( '您的「%s」账号已建好，首次登录前请先设置密码。打开邮件里的地址即可完成。', 'paddysun-newsprint' ), $site ),
			'body'     => $body,
			'body_pad' => '38px 24px 36px',
		)
	);
	$plain = esc_html__( '若要设置密码，请访问以下地址：', 'paddysun-newsprint' ) . "\n\n" . $link . "\n";
	if ( '' !== $lifetime ) {
		/* translators: %s: 有效时长。 */
		$plain .= "\n" . sprintf( __( '此链接 %s内有效。', 'paddysun-newsprint' ), $lifetime ) . "\n";
	}
	paddysun_ns_mail_register_plain( $html, paddysun_ns_mail_plain( $plain ) );

	$email['message'] = $html;
	/*
	translators: %s: 站点名，由核心灌入。主题行保留占位符（核心在过滤器后
		还会 sprintf 一次站名；自行 sprintf 的话，站名含 % 会触发 ValueError）。 */
	/* translators: %s: 站点名，由 WordPress 核心注入。 */
	$email['subject'] = __( '[%s] 登录信息', 'paddysun-newsprint' );
	return $email;
}

/**
 * 从核心密码重设/新用户纯文本原文里提取 rp 链接（wp-login.php…action=rp）。
 *
 * @param string $message 核心原始纯文本。
 * @return string 链接；提不出返回空串。
 */
function paddysun_ns_mail_extract_reset_link( $message ) {
	if ( ! preg_match( '#https?://[^\s<>"\']*action=rp[^\s<>"\']*#', (string) $message, $m ) ) {
		return '';
	}
	return $m[0];
}

/*
------------------------------------------------------------
 * 适配器 3/6：新用户注册 → 管理员（wp_new_user_notification_email_admin）
 * ---------------------------------------------------------- */

/**
 * 新用户注册信（发管理员）。墨线框「登记卡」：用户名与邮箱；无按钮。
 *
 * @param array   $email   {to,subject,message,headers}。
 * @param WP_User $user    新用户。
 * @param string  $blogname 站点名。
 * @return array
 */
function paddysun_ns_mail_new_user_admin( $email, $user, $blogname ) {
	$look = paddysun_ns_mail_look();
	$p    = $look['p'];
	$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

	$rows = paddysun_ns_mail_info_rows(
		array(
			array( esc_html__( '用户名', 'paddysun-newsprint' ), esc_html( $user->user_login ) ),
			array( esc_html__( '邮箱', 'paddysun-newsprint' ), esc_html( $user->user_email ) ),
		)
	);
	$card = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border:1px solid ' . $p['ink'] . '"><tr>'
		. '<td style="padding:12px 18px 14px;font-family:' . $look['body'] . ';font-size:15px;line-height:1.75;color:' . $p['ink'] . '">'
		. '<p style="margin:0;padding-bottom:2px;font-family:' . $look['body'] . ';font-size:11px;line-height:1.6;letter-spacing:.16em;color:' . $p['ink_ghost'] . '">' . esc_html__( '登记信息', 'paddysun-newsprint' ) . '</p>'
		. $rows
		. '</td></tr></table>';

	$body = paddysun_ns_mail_headline(
		esc_html__( '编辑部 · 新用户注册', 'paddysun-newsprint' ),
		__( '站点有新用户注册', 'paddysun-newsprint' )
	);
	/* translators: %s: 站点名。 */
	$body .= paddysun_ns_mail_para( esc_html( sprintf( __( '新用户注册于您的站点「%s」：', 'paddysun-newsprint' ), $site ) ) );
	$body .= $card;

	$html  = paddysun_ns_mail_letter(
		array(
			/* translators: 1: 用户名，2: 站点名，3: 邮箱。 */
			'preview' => sprintf( __( '新用户 %1$s 注册了您的站点「%2$s」，邮箱 %3$s。若这不是您创建的账号，请到用户列表核实。', 'paddysun-newsprint' ), $user->user_login, $site, $user->user_email ),
			'body'    => $body,
		)
	);
	$plain = sprintf(
		/* translators: %s: 站点名。 */
		__( '新用户注册于您的站点 %s：', 'paddysun-newsprint' ),
		$site
	) . "\n\n" . __( '用户名', 'paddysun-newsprint' ) . '：' . $user->user_login . "\n\n"
		. __( '邮箱', 'paddysun-newsprint' ) . '：' . $user->user_email . "\n";
	paddysun_ns_mail_register_plain( $html, paddysun_ns_mail_plain( $plain ) );

	$email['message'] = $html;
	/* translators: %s: 站点名，由核心灌入。格式串只含这一个占位符，其余 % 一律不进译文。 */
	$email['subject'] = __( '[%s] 新用户注册', 'paddysun-newsprint' );
	return $email;
}

/*
------------------------------------------------------------
 * 适配器 4/6：密码已修改 → 用户本人（password_change_email）
 * ---------------------------------------------------------- */

/**
 * 密码修改确认信。眉题「密码已修改」；提示非本人操作联系站长。
 * 主题返回的 subject 是 sprintf 格式串（核心会再灌入站名）。
 *
 * @param array $email    {to,subject,message,headers}。
 * @param array $user     旧用户数据。
 * @param array $userdata 新用户数据。
 * @return array
 */
function paddysun_ns_mail_password_changed( $email, $user, $userdata ) {
	$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$login = '';
	if ( isset( $userdata['user_login'] ) ) {
		$login = (string) $userdata['user_login'];
	} elseif ( isset( $user['user_login'] ) ) { // WP_User 走 ArrayAccess（data 字段）。
		$login = (string) $user['user_login'];
	}
	/* 联系站长：优先站长邮箱设置（与页脚、Reply-To 同源），未填或非法回退 admin_email。 */
	$contact = paddysun_ns_mail_settings( 'webmaster_email' );
	if ( ! is_email( $contact ) ) {
		$contact = get_option( 'admin_email' );
	}

	$body = paddysun_ns_mail_headline(
		esc_html__( '密码已修改', 'paddysun-newsprint' ),
		__( '您的账号密码已修改', 'paddysun-newsprint' )
	);
	/* translators: %s: 站点名。 */
	$body .= paddysun_ns_mail_para( esc_html( sprintf( __( '您在「%s」的账号密码刚刚被修改。', 'paddysun-newsprint' ), $site ) ) );
	$body .= paddysun_ns_mail_info_rows(
		array(
			array( esc_html__( '站点名', 'paddysun-newsprint' ), esc_html( $site ) ),
			array( esc_html__( '用户名', 'paddysun-newsprint' ), esc_html( $login ) ),
		),
		true
	);
	$body .= paddysun_ns_mail_para(
		esc_html__( '若这不是您本人的操作，请立即联系站长：', 'paddysun-newsprint' )
		. '<br />' . paddysun_ns_mail_link( 'mailto:' . $contact, esc_html( $contact ), '14px' ),
		'soft'
	);

	$html  = paddysun_ns_mail_letter(
		array(
			/* translators: 1: 用户名，2: 站点名。 */
			'preview' => sprintf( __( '%1$s 的密码在「%2$s」上被修改。若这不是您本人的操作，请立即联系站长。', 'paddysun-newsprint' ), $login, $site ),
			'body'    => $body,
		)
	);
	$plain = sprintf(
		/* translators: %s: 站点名。 */
		__( '您在「%s」的账号密码刚刚被修改。', 'paddysun-newsprint' ),
		$site
	) . "\n\n" . __( '站点名', 'paddysun-newsprint' ) . '：' . $site . "\n\n"
		. __( '用户名', 'paddysun-newsprint' ) . '：' . $login . "\n\n"
		. esc_html__( '若这不是您本人的操作，请立即联系站长：', 'paddysun-newsprint' ) . "\n" . $contact . "\n";
	paddysun_ns_mail_register_plain( $html, paddysun_ns_mail_plain( $plain ) );

	$email['message'] = $html;
	/* subject 是 sprintf 格式串：站名由核心灌入。 */
	$email['subject'] = '[%1$s] ' . __( '密码已修改', 'paddysun-newsprint' );
	return $email;
}

/*
------------------------------------------------------------
 * 适配器 5/6：评论待审 → 审核者（comment_moderation_text / _subject）
 * ---------------------------------------------------------- */

/**
 * 待审信正文。先读来信（虚线竖条摘录），再看来历；行动区三操作 + 审核面板。
 * 链接按核心同一算法重建（见 wp_notify_moderator），不解析核心文案。
 *
 * @param string $text       核心纯文本原文（忽略，仅作回退依据）。
 * @param int    $comment_id 评论 ID。
 * @return string 整信 HTML。
 */
function paddysun_ns_mail_moderation_text( $text, $comment_id ) {
	$comment = get_comment( (int) $comment_id );
	if ( ! $comment ) {
		return $text;
	}
	/* trackback / pingback / note 等类型不套报纸信：原样返回核心文案，交给通用壳。 */
	if ( '' !== $comment->comment_type && 'comment' !== $comment->comment_type ) {
		return $text;
	}
	$post = get_post( $comment->comment_post_ID );
	if ( ! $post ) {
		return $text;
	}
	$site        = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$title       = wp_specialchars_decode( get_the_title( $post ), ENT_QUOTES );
	$permalink   = get_permalink( $post );
	$content     = wp_specialchars_decode( $comment->comment_content, ENT_QUOTES );
	$content_esc = esc_html( $content );

	/* 来历（与核心同口径：IP 附在来信人之后；域名反查仅核心有，且 email 版面不展示域名） */
	$author_name = '' !== $comment->comment_author ? $comment->comment_author : $comment->comment_author_IP;
	$rows        = array(
		array(
			esc_html__( '来信人', 'paddysun-newsprint' ),
			/* translators: 1: 来信人，2: IP 地址。 */
			esc_html( sprintf( __( '%1$s（IP 地址 %2$s）', 'paddysun-newsprint' ), $author_name, $comment->comment_author_IP ) ),
		),
	);
	if ( '' !== $comment->comment_author_email ) {
		$rows[] = array( esc_html__( '邮箱', 'paddysun-newsprint' ), esc_html( $comment->comment_author_email ) );
	}
	/* 样张口径：网址只显示为文字、不做链接；为空则整行不渲染。 */
	if ( '' !== $comment->comment_author_url ) {
		$rows[] = array( esc_html__( '网址', 'paddysun-newsprint' ), '<span style="word-break:break-all">' . esc_html( $comment->comment_author_url ) . '</span>' );
	}
	if ( $comment->comment_parent ) {
		$parent      = get_comment( $comment->comment_parent );
		$edit_parent = admin_url( "comment.php?action=editcomment&c={$comment->comment_parent}#wpbody-content" );
		/*
		父评论存在但作者名为空（如仅留邮箱的匿名评论）时回退 #父ID，不渲染残句
		 * 「 的来信」（F-P3-2）。 */
		$parent_label = sprintf(
			/* translators: %s: 来信人（父评论作者名或 #父评论ID）。 */
			__( '%s 的来信', 'paddysun-newsprint' ),
			$parent && '' !== $parent->comment_author ? $parent->comment_author : ( $parent ? '#' . $parent->comment_ID : '#' . $comment->comment_parent )
		);
		$rows[] = array(
			esc_html__( '回复给', 'paddysun-newsprint' ),
			paddysun_ns_mail_link( $edit_parent, esc_html( $parent_label ), '15px' ),
		);
	}
	$info_html = paddysun_ns_mail_quote( $content_esc, 'pending', false )
		. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%"><tr><td style="padding-top:20px">'
		. paddysun_ns_mail_info_rows( $rows )
		. '</td></tr></table>';

	/* 行动区：链接按核心算法重建；EMPTY_TRASH_DAYS 为 0 时「移入回收站」换成「永久删除」。 */
	$id          = (int) $comment_id;
	$approve     = admin_url( "comment.php?action=approve&c={$id}#wpbody-content" );
	$trash_label = EMPTY_TRASH_DAYS ? __( '移入回收站', 'paddysun-newsprint' ) : __( '永久删除', 'paddysun-newsprint' );
	$trash       = admin_url( 'comment.php?action=' . ( EMPTY_TRASH_DAYS ? 'trash' : 'delete' ) . "&c={$id}#wpbody-content" );
	$spam        = admin_url( "comment.php?action=spam&c={$id}#wpbody-content" );
	$panel       = admin_url( 'edit-comments.php?comment_status=moderated#wpbody-content' );

	$size14 = '14px';
	$links  = paddysun_ns_mail_link( $trash, esc_html( $trash_label ), $size14 )
		. paddysun_ns_mail_sep()
		. paddysun_ns_mail_link( $spam, esc_html__( '标为垃圾', 'paddysun-newsprint' ), $size14 );

	global $wpdb;
	$waiting   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = '0'" );
	$note_text = sprintf(
		/* translators: 1: 待审条数，2: 审核面板链接。 */
		__( '目前有 %1$s 条评论待审，请前往%2$s。', 'paddysun-newsprint' ),
		esc_html( number_format_i18n( $waiting ) ),
		paddysun_ns_mail_link( $panel, esc_html__( '审核面板', 'paddysun-newsprint' ), '12px' )
	);

	$action = paddysun_ns_mail_action_block(
		esc_html__( '处理方式', 'paddysun-newsprint' ),
		paddysun_ns_mail_link( $approve, esc_html__( '批准', 'paddysun-newsprint' ), '14px' )
			. paddysun_ns_mail_sep() . $links,
		$note_text
	);

	$body = paddysun_ns_mail_headline(
		esc_html__( '读者来信 · 待审', 'paddysun-newsprint' ),
		__( '一条新评论等待审核', 'paddysun-newsprint' )
	);
	/* translators: %s: 文章标题链接。 */
	$body .= paddysun_ns_mail_para( sprintf( __( '文章《%s》有一条新评论正在等待审核：', 'paddysun-newsprint' ), paddysun_ns_mail_link( $permalink, esc_html( $title ) ) ) );
	$body .= $info_html;

	$preview = sprintf(
		/* translators: 1: 来信人，2: 文章标题。 */
		__( '%1$s 在《%2$s》下发表了一条评论，等待您审核。', 'paddysun-newsprint' ),
		$author_name,
		$title
	);
	if ( $waiting > 1 ) {
		/* translators: %s: 待审条数。 */
		$preview .= ' ' . sprintf( __( '另有 %s 条评论待审。', 'paddysun-newsprint' ), number_format_i18n( $waiting - 1 ) );
	}

	$html = paddysun_ns_mail_letter(
		array(
			'preview'  => $preview,
			'body'     => $body,
			'action'   => $action,
			'body_pad' => '30px 24px 30px',
		)
	);

	/* 纯文本（样张口径） */
	$plain = sprintf(
		/* translators: %s: 文章标题。 */
		__( '文章「%s」有一条新评论正在等待审核。', 'paddysun-newsprint' ),
		$title
	) . "\n" . $permalink . "\n\n"
		. sprintf(
			/* translators: 1: 来信人，2: IP 地址。 */
			__( '作者：%1$s（IP 地址：%2$s）', 'paddysun-newsprint' ),
			$author_name,
			$comment->comment_author_IP
		) . "\n";
	if ( '' !== $comment->comment_author_email ) {
		$plain .= __( '邮箱', 'paddysun-newsprint' ) . '：' . $comment->comment_author_email . "\n";
	}
	if ( '' !== $comment->comment_author_url ) {
		$plain .= __( '网址', 'paddysun-newsprint' ) . '：' . $comment->comment_author_url . "\n";
	}
	if ( $comment->comment_parent ) {
		$plain .= __( '回复给', 'paddysun-newsprint' ) . '：' . $edit_parent . "\n";
	}
	$plain .= "\n" . __( '评论', 'paddysun-newsprint' ) . "：\n\n" . $content . "\n\n"
		. __( '批准它', 'paddysun-newsprint' ) . '：' . $approve . "\n"
		. $trash_label . '：' . $trash . "\n"
		. __( '标为垃圾', 'paddysun-newsprint' ) . '：' . $spam . "\n"
		. sprintf(
			/* translators: %s: 待审条数。 */
			__( '目前有 %s 条评论等待审核。请前往审核面板：', 'paddysun-newsprint' ),
			number_format_i18n( $waiting )
		) . "\n"
		. $panel . "\n";
	paddysun_ns_mail_register_plain( $html, paddysun_ns_mail_plain( $plain ) );

	return $html;
}

/**
 * 待审信主题。
 *
 * @param string $subject    核心主题。
 * @param int    $comment_id 评论 ID。
 * @return string
 */
function paddysun_ns_mail_moderation_subject( $subject, $comment_id ) {
	$comment = get_comment( (int) $comment_id );
	if ( ! $comment ) {
		return $subject;
	}
	/* trackback / pingback / note 等类型保留核心主题（与正文适配器同一口径）。 */
	if ( '' !== $comment->comment_type && 'comment' !== $comment->comment_type ) {
		return $subject;
	}
	$post  = get_post( $comment->comment_post_ID );
	$site  = wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );
	$title = $post ? wp_specialchars_decode( get_the_title( $post ), ENT_QUOTES ) : '';
	/* translators: 1: 站点名，2: 文章标题。 */
	return sprintf( __( '[%1$s] 请审核：《%2$s》', 'paddysun-newsprint' ), $site, $title );
}

/*
------------------------------------------------------------
 * 适配器 6/6：新评论已批准 → 文章作者（comment_notification_*）
 * ---------------------------------------------------------- */

/**
 * 登记收件人清单（comment_notification_recipients 每信触发一次），
 * 供 headers / text 适配器按「全部收件人是否都有审核权限」决定「邮箱」行
 * 与 Reply-To（方案 3.7 权限规则；修复周期收紧为保守口径）。
 *
 * 挂最晚优先级（PHP_INT_MAX，1.2.0 修复周期 K-7 收口复测二 N7a2）：第三方
 * 插件无论以什么优先级追加收件人，登记到的都是核心实际循环发送的最终清单，
 * 保守权限守卫不再漏看晚到的收件人。逐收件人指针（登记时清零、text 过滤器
 * 每收件人推进一格）依赖登记时点的清单——登记与实际循环同源后指针恒对齐。
 *
 * @param string[] $emails     收件人邮箱列表。
 * @param string   $comment_id 评论 ID（数字字符串）。
 * @return string[]
 */
function paddysun_ns_mail_author_recipients( $emails, $comment_id ) {
	$GLOBALS['paddysun_ns_author_recipients'] = array_values( array_filter( array_map( 'strval', (array) $emails ) ) );
	$GLOBALS['paddysun_ns_author_ptr']        = 0;
	return $emails;
}

/**
 * 收件人是否拥有评论审核权限（决定信息行的邮箱行与 Reply-To，方案 3.7）。
 * 查无账号（邮箱不对应任何用户）按无权限——保守口径，各处判定统一。
 *
 * @param string $email 收件人邮箱。
 * @return bool
 */
function paddysun_ns_mail_recipient_can_moderate( $email ) {
	$user = get_user_by( 'email', (string) $email );
	if ( ! $user ) {
		return false;
	}
	return user_can( $user->ID, 'moderate_comments' );
}

/**
 * 登记的全部收件人是否都有评论审核权限（修复周期的保守口径：全部都有才
 * 显示来信人邮箱行 / 保留核心 Reply-To；任一无权限或查无账号即视为否，
 * 不把评论者邮箱泄露给无权限者）。默认流程只有文章作者一个收件人，
 * 行为与旧的单收件人判定一致。
 *
 * @return bool
 */
function paddysun_ns_mail_all_recipients_can_moderate() {
	$recipients = isset( $GLOBALS['paddysun_ns_author_recipients'] ) ? $GLOBALS['paddysun_ns_author_recipients'] : array();
	if ( empty( $recipients ) ) {
		return false;
	}
	foreach ( $recipients as $email ) {
		if ( ! paddysun_ns_mail_recipient_can_moderate( $email ) ) {
			return false;
		}
	}
	return true;
}

/**
 * 作者通知头部：全部收件人都有审核权限 → 保留核心的来信人 Reply-To；
 * 否则（任一收件人无权限或查无账号）改写为站长邮箱，不把评论者邮箱泄露出去。
 *
 * 毒字符窄域加固（仅作者名含「<」「>」时）：核心 From 行的显示名不做任何
 * 转义（`From: "作者名" <wordpress@主机>`），wp_mail 解析 From 取第一个
 * 「<」之后当地址，作者名带尖括号时解析必然失败 → Invalid address (From)，
 * 整封信发不出（`&`、`"` 等其余字符 PHPMailer 能编码，不受影响）。此时把
 * From 行整体重建：名部换成站名（站名先去 CR/LF 与 `"`，与 List-Id 同款处理
 * 外加 K-5：替换值剥引号——站名含 `"` 时不得把引号带进信头名部），
 * 地址按核心同款算法取 <wordpress@主机>；作者名内 CRLF 拆出来的走私片段行
 * 一并丢弃，只保留核心合法的 Content-Type / Reply-To 行。其余情形（含
 * `&`、`"`、正常名）逐字节保持现行为。
 *
 * @param string $headers    核心头部（From + Content-Type + Reply-To）。
 * @param string $comment_id 评论 ID。
 * @return string
 */
function paddysun_ns_mail_author_headers( $headers, $comment_id ) {
	$headers = (string) $headers;
	$comment = get_comment( (int) $comment_id );
	if ( $comment && ( false !== strpos( (string) $comment->comment_author, '<' ) || false !== strpos( (string) $comment->comment_author, '>' ) ) ) {
		$site = str_replace( array( "\r", "\n", '"' ), '', wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		$addr = 'wordpress@' . preg_replace( '#^www\.#', '', (string) wp_parse_url( network_home_url(), PHP_URL_HOST ) );
		$kept = array( 'From: "' . $site . '" <' . $addr . '>' );
		foreach ( (array) preg_split( '/\r?\n/', $headers ) as $line ) {
			if ( '' === $line ) {
				continue;
			}
			if ( preg_match( '/^(content-type|reply-to):/i', $line ) ) {
				$kept[] = $line;
			}
		}
		$headers = implode( "\n", $kept );
	}
	if ( paddysun_ns_mail_all_recipients_can_moderate() ) {
		return $headers;
	}
	/* 有收件人不具备审核权限：Reply-To 改站长邮箱（未设则删除 Reply-To 行）。 */
	$lines = preg_split( '/\r?\n/', (string) $headers );
	$kept  = array();
	foreach ( (array) $lines as $line ) {
		if ( '' !== $line && 0 === stripos( $line, 'reply-to:' ) ) {
			continue;
		}
		$kept[] = $line;
	}
	$webmaster = paddysun_ns_mail_settings( 'webmaster_email' );
	if ( '' !== $webmaster && is_email( $webmaster ) ) {
		$kept[] = 'Reply-To: ' . $webmaster;
	}
	return implode( "\n", $kept );
}

/**
 * 作者通知正文。来历在上、摘录在下（实线竖条 + 纸晕底）；「邮箱」行仅
 * 全部收件人都有审核权限时显示（修复周期收紧的保守口径）；操作链接按核心
 * 算法重建（按文章作者的 edit_comment 能力取舍，与核心一致）。
 *
 * @param string $text       核心纯文本原文。
 * @param string $comment_id 评论 ID（数字字符串）。
 * @return string 整信 HTML。
 */
function paddysun_ns_mail_author_text( $text, $comment_id ) {
	$comment = get_comment( (int) $comment_id );
	if ( ! $comment ) {
		return $text;
	}
	/* trackback / pingback / note 等类型不套报纸信：原样返回核心文案，交给通用壳。 */
	if ( '' !== $comment->comment_type && 'comment' !== $comment->comment_type ) {
		return $text;
	}
	$post = get_post( $comment->comment_post_ID );
	if ( ! $post ) {
		return $text;
	}

	/*
	逐收件人推进指针（text 过滤器在收件人循环内、每收件人恰好一次）；
		指针只用于识别「这一封发给谁」（「您的来信」措辞、设置链接可见性）。 */
	$recipients                        = isset( $GLOBALS['paddysun_ns_author_recipients'] ) ? $GLOBALS['paddysun_ns_author_recipients'] : array();
	$ptr                               = isset( $GLOBALS['paddysun_ns_author_ptr'] ) ? (int) $GLOBALS['paddysun_ns_author_ptr'] : 0;
	$recipient                         = isset( $recipients[ $ptr ] ) ? $recipients[ $ptr ] : '';
	$GLOBALS['paddysun_ns_author_ptr'] = $ptr + 1;
	/*
	邮箱行：全部登记收件人都有审核权限才显示；任一无权限或查无账号即
		隐藏——指针与实际收件人错位时也不会向无权限者泄露（修复周期口径）。 */
	$show_email = paddysun_ns_mail_all_recipients_can_moderate();

	$site        = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$title       = wp_specialchars_decode( get_the_title( $post ), ENT_QUOTES );
	$permalink   = get_permalink( $post );
	$content     = wp_specialchars_decode( $comment->comment_content, ENT_QUOTES );
	$author_name = '' !== $comment->comment_author ? $comment->comment_author : $comment->comment_author_IP;

	$rows = array(
		array( esc_html__( '来信人', 'paddysun-newsprint' ), esc_html( $author_name ) ),
	);
	if ( $show_email && '' !== $comment->comment_author_email ) {
		$rows[] = array( esc_html__( '邮箱', 'paddysun-newsprint' ), esc_html( $comment->comment_author_email ) );
	}
	if ( '' !== $comment->comment_author_url ) {
		$rows[] = array( esc_html__( '网址', 'paddysun-newsprint' ), '<span style="word-break:break-all">' . esc_html( $comment->comment_author_url ) . '</span>' );
	}
	$parent_link_txt = '';
	if ( $comment->comment_parent && user_can( $post->post_author, 'edit_comment', $comment->comment_parent ) ) {
		$parent          = get_comment( $comment->comment_parent );
		$edit_parent     = admin_url( "comment.php?action=editcomment&c={$comment->comment_parent}#wpbody-content" );
		$parent_link_txt = $edit_parent;
		/* 样张口径：收件人就是被回复者时写「您的来信」，否则写「某某 的来信」。 */
		if ( $parent && '' !== $recipient && strcasecmp( (string) $recipient, (string) $parent->comment_author_email ) === 0 ) {
			$parent_label = __( '您的来信', 'paddysun-newsprint' );
		} else {
			/* 父评论存在但作者名为空时回退 #父ID，不渲染残句「 的来信」（F-P3-2）。 */
			$parent_label = sprintf(
				/* translators: %s: 父评论作者或评论 ID。 */
				__( '%s 的来信', 'paddysun-newsprint' ),
				$parent && '' !== $parent->comment_author ? $parent->comment_author : ( $parent ? '#' . $parent->comment_ID : '#' . $comment->comment_parent )
			);
		}
		$rows[] = array(
			esc_html__( '回复给', 'paddysun-newsprint' ),
			paddysun_ns_mail_link( $edit_parent, esc_html( $parent_label ), '15px' ),
		);
	}
	$info_html = paddysun_ns_mail_info_rows( $rows );
	$quote     = paddysun_ns_mail_quote( esc_html( $content ), 'published' );
	$body_main = $info_html . $quote;

	/* 行动区：行内链接直达评论（无按钮构件，站长定案）；其余链接按文章作者的能力取舍（与核心算法一致）。 */
	$view              = get_comment_link( $comment );
	$all               = $permalink . '#comments';
	$links             = paddysun_ns_mail_link( $all, esc_html__( '查看本文全部评论', 'paddysun-newsprint' ), '14px' );
	$plain_extra_links = '';
	if ( user_can( $post->post_author, 'edit_comment', $comment->comment_ID ) ) {
		$id                = (int) $comment->comment_ID;
		$trash_label       = EMPTY_TRASH_DAYS ? __( '移入回收站', 'paddysun-newsprint' ) : __( '永久删除', 'paddysun-newsprint' );
		$trash             = admin_url( 'comment.php?action=' . ( EMPTY_TRASH_DAYS ? 'trash' : 'delete' ) . "&c={$id}#wpbody-content" );
		$spam              = admin_url( "comment.php?action=spam&c={$id}#wpbody-content" );
		$links            .= paddysun_ns_mail_sep() . paddysun_ns_mail_link( $trash, esc_html( $trash_label ), '14px' )
			. paddysun_ns_mail_sep() . paddysun_ns_mail_link( $spam, esc_html__( '标为垃圾', 'paddysun-newsprint' ), '14px' );
		$plain_extra_links = $trash_label . '：' . $trash . "\n" . __( '标为垃圾', 'paddysun-newsprint' ) . '：' . $spam . "\n";
	}
	$action = paddysun_ns_mail_action_block(
		esc_html__( '前往', 'paddysun-newsprint' ),
		paddysun_ns_mail_link( $view, esc_html__( '查看这条评论', 'paddysun-newsprint' ), '14px' )
			. paddysun_ns_mail_sep() . $links
	);

	$body = paddysun_ns_mail_headline(
		esc_html__( '读者来信 · 新评论', 'paddysun-newsprint' ),
		__( '您的文章有新来信', 'paddysun-newsprint' )
	);
	/* translators: %s: 文章标题链接。 */
	$body .= paddysun_ns_mail_para( sprintf( __( '《%s》有新评论。', 'paddysun-newsprint' ), paddysun_ns_mail_link( $permalink, esc_html( $title ) ) ) );
	$body .= $body_main;

	/* 页脚：收信原因（作者通知不设退订）；「设置 → 讨论」链接仅管理权限的用户可见。 */
	$reason = __( '您收到这封邮件，是因为您是这篇文章的作者。', 'paddysun-newsprint' );
	if ( '' !== $recipient ) {
		$user = get_user_by( 'email', $recipient );
		if ( $user && user_can( $user->ID, 'manage_options' ) ) {
			$reason = sprintf(
				/* translators: %s: 「设置 → 讨论」页的链接。 */
				__( '您收到这封邮件，是因为您是这篇文章的作者。评论通知的开关在%s。', 'paddysun-newsprint' ),
				paddysun_ns_mail_link( admin_url( 'options-discussion.php' ), __( '「设置 → 讨论」', 'paddysun-newsprint' ), '12px' )
			);
		}
	}

	if ( $comment->comment_parent ) {
		$parent = get_comment( $comment->comment_parent );
		if ( $parent && '' !== $recipient && strcasecmp( (string) $recipient, (string) $parent->comment_author_email ) === 0 ) {
			/* translators: 1: 文章标题，2: 来信人。 */
			$preview = sprintf( __( '《%1$s》有新评论。来信人是%2$s，回复的是您之前的那条评论。', 'paddysun-newsprint' ), $title, $author_name );
		} else {
			/* translators: 1: 文章标题，2: 来信人，3: 被回复的来信人。 */
			$preview = sprintf( __( '《%1$s》有新评论。来信人是%2$s，回复的是%3$s的来信。', 'paddysun-newsprint' ), $title, $author_name, $parent ? $parent->comment_author : __( '一位读者', 'paddysun-newsprint' ) );
		}
	} else {
		/* translators: 1: 文章标题，2: 来信人。 */
		$preview = sprintf( __( '《%1$s》有新评论。来信人是%2$s。', 'paddysun-newsprint' ), $title, $author_name );
	}

	$html = paddysun_ns_mail_letter(
		array(
			'preview'  => $preview,
			'body'     => $body,
			'action'   => $action,
			'reason'   => $reason,
			'body_pad' => '30px 24px 30px',
		)
	);

	/* 纯文本（样张口径） */
	$plain = sprintf(
		/* translators: %s: 文章标题。 */
		__( '文章「%s」有新评论。', 'paddysun-newsprint' ),
		$title
	) . "\n\n"
		. sprintf(
			/* translators: 1: 来信人，2: IP 地址。 */
			__( '作者：%1$s（IP 地址：%2$s）', 'paddysun-newsprint' ),
			$author_name,
			$comment->comment_author_IP
		) . "\n";
	if ( $show_email && '' !== $comment->comment_author_email ) {
		$plain .= __( '邮箱', 'paddysun-newsprint' ) . '：' . $comment->comment_author_email . "\n";
	}
	if ( '' !== $comment->comment_author_url ) {
		$plain .= __( '网址', 'paddysun-newsprint' ) . '：' . $comment->comment_author_url . "\n";
	}
	if ( '' !== $parent_link_txt ) {
		$plain .= __( '回复给', 'paddysun-newsprint' ) . '：' . $parent_link_txt . "\n";
	}
	$plain .= "\n" . __( '评论', 'paddysun-newsprint' ) . "：\n\n" . $content . "\n\n"
		. __( '您可以查看本文的所有评论：', 'paddysun-newsprint' ) . "\n" . $all . "\n\n"
		. __( '永久链接', 'paddysun-newsprint' ) . '：' . $view . "\n";
	if ( '' !== $plain_extra_links ) {
		$plain .= "\n" . $plain_extra_links;
	}
	$plain_footer = array();
	if ( false !== strpos( $reason, 'options-discussion.php' ) ) {
		$plain_footer = array( __( '您收到这封邮件，是因为您是这篇文章的作者。相关设置在「设置 → 讨论」：', 'paddysun-newsprint' ) . "\n" . admin_url( 'options-discussion.php' ) );
	} else {
		$plain_footer = array( __( '您收到这封邮件，是因为您是这篇文章的作者。', 'paddysun-newsprint' ) );
	}
	paddysun_ns_mail_register_plain( $html, paddysun_ns_mail_plain( $plain, $plain_footer ) );

	return $html;
}

/**
 * 作者通知主题。
 *
 * @param string $subject    核心主题。
 * @param string $comment_id 评论 ID。
 * @return string
 */
function paddysun_ns_mail_author_subject( $subject, $comment_id ) {
	$comment = get_comment( (int) $comment_id );
	if ( ! $comment ) {
		return $subject;
	}
	/* trackback / pingback / note 等类型保留核心主题（与正文适配器同一口径）。 */
	if ( '' !== $comment->comment_type && 'comment' !== $comment->comment_type ) {
		return $subject;
	}
	$post  = get_post( $comment->comment_post_ID );
	$site  = wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );
	$title = $post ? wp_specialchars_decode( get_the_title( $post ), ENT_QUOTES ) : '';
	/* translators: 1: 站点名，2: 文章标题。 */
	return sprintf( __( '[%1$s] 评论：《%2$s》', 'paddysun-newsprint' ), $site, $title );
}
