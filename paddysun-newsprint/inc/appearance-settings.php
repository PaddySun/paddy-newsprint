<?php
/**
 * 「外观 → 互动与展示」设置页（1.3.0）：图片放大镜 / 外链跳转确认 / 信任域名。
 *
 * 模式沿 llms-settings.php（1.2.0 口径统一）：单个 option `paddysun_ns_interact`
 * （数组）经 register_setting() + options.php 保存，nonce、重定向与错误提示交由
 * 核心处理；清洗回调自带 manage_options 能力守卫（CLI / REST 等语境无当前用户
 * 时写入被拦、不落库）。默认值即升级前行为（两开关全开、信任清单为空），
 * 升级不写迁移、不注册激活钩子。
 *
 * @package Paddysun_Newsprint
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const PADDYSUN_NS_INTERACT_OPTION    = 'paddysun_ns_interact';
const PADDYSUN_NS_INTERACT_GROUP     = 'paddysun_ns_interact_group';
const PADDYSUN_NS_INTERACT_SLUG      = 'paddysun-ns-interact';
const PADDYSUN_NS_INTERACT_HOSTS_MAX = 50; // 信任域名行数上限，防失控

/**
 * 默认设置：两个前台交互默认开启（升级不改既有行为），信任清单为空。
 *
 * @return array
 */
function paddysun_ns_interact_defaults() {
	return array(
		'img_zoom'      => true,
		'link_confirm'  => true,
		'trusted_hosts' => array(),
	);
}

/**
 * 当前生效设置。所有读取都走这里。
 *
 * @return array
 */
function paddysun_ns_interact_settings() {
	return paddysun_ns_interact_normalize( get_option( PADDYSUN_NS_INTERACT_OPTION, array() ) );
}

/**
 * 信任域名清单清洗：每行一个 host，小写化、字符白名单校验、去重、
 * 空行剔除、行数封顶。非法行直接剔除（不阻断保存、不改写其他行）。
 *
 * 表单输入是 textarea 原始字符串（换行分隔）；存量 option 是数组。
 * 两种形态都接。
 *
 * @param mixed $value 原始清单（字符串或数组）。
 * @return string[] 清洗后的 host 清单。
 */
function paddysun_ns_interact_clean_hosts( $value ) {
	if ( is_array( $value ) ) {
		$lines = $value;
	} elseif ( is_string( $value ) ) {
		$split = preg_split( '/\r\n|\r|\n/', $value );
		$lines = is_array( $split ) ? $split : array(); // 合法 pattern 不失败，守卫为静态分析
	} else {
		return array();
	}
	$out  = array();
	$seen = array();
	foreach ( $lines as $line ) {
		$host = strtolower( trim( (string) $line ) );
		if ( '' === $host ) {
			continue; // 空行剔除
		}
		if ( ! preg_match( '/^[a-z0-9.-]+$/', $host ) ) {
			continue; // 非 host 形态：剔除
		}
		if ( isset( $seen[ $host ] ) ) {
			continue; // 去重
		}
		$seen[ $host ] = true;
		$out[]         = $host;
		if ( PADDYSUN_NS_INTERACT_HOSTS_MAX <= count( $out ) ) {
			break; // 行数封顶
		}
	}
	return $out;
}

/**
 * 归一化：白名单与形态回退，非法存量值一律回退默认，不抛异常。
 *
 * 两个开关是复选框，「键缺失」在两种语境里含义不同（llms-settings 同款）：
 * 读存量 option 时缺失 = 尚未设置 = 默认（开启）；读表单输入时缺失 =
 * 未勾选 = 关闭。
 *
 * @param mixed $raw                    原始值。
 * @param bool  $checkbox_absent_is_off 键缺失时开关是否按“关”处理。
 * @return array
 */
function paddysun_ns_interact_normalize( $raw, $checkbox_absent_is_off = false ) {
	$defaults = paddysun_ns_interact_defaults();
	$raw      = is_array( $raw ) ? $raw : array();

	$settings = array();
	foreach ( array( 'img_zoom', 'link_confirm' ) as $key ) {
		if ( array_key_exists( $key, $raw ) ) {
			$settings[ $key ] = ! empty( $raw[ $key ] );
		} else {
			$settings[ $key ] = $checkbox_absent_is_off ? false : $defaults[ $key ];
		}
	}
	$settings['trusted_hosts'] = isset( $raw['trusted_hosts'] )
		? paddysun_ns_interact_clean_hosts( $raw['trusted_hosts'] )
		: $defaults['trusted_hosts'];
	return $settings;
}

/**
 * register_setting 的 sanitize_callback：能力守卫与 llms / ads 同款
 * （1.2.0 修复口径统一）——无当前用户或无 manage_options 时不落库。
 *
 * @param mixed $input 表单输入。
 * @return array
 */
function paddysun_ns_interact_sanitize( $input ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		return paddysun_ns_interact_settings();
	}
	$input    = is_array( $input ) ? $input : array();
	$settings = paddysun_ns_interact_normalize( $input, true );
	if ( paddysun_ns_interact_settings() !== $settings ) {
		// 有实质变化才推进单调内容戳记（llms-settings 同款，Last-Modified
		// 验证器组成部分）：前台页面的脚本随开关增减，推进后边缘缓存与
		// 浏览器旧页即时失效。
		paddysun_ns_touch_content_stamp();
	}
	return $settings;
}

/**
 * 注册设置与清洗过滤器。挂 init 而非 admin_init（llms-settings 同款口径）：
 * wp-cli / REST 写入同样过 sanitize_option 过滤器。
 */
function paddysun_ns_interact_register_setting() {
	register_setting(
		PADDYSUN_NS_INTERACT_GROUP,
		PADDYSUN_NS_INTERACT_OPTION,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'paddysun_ns_interact_sanitize',
			'default'           => paddysun_ns_interact_defaults(),
			'show_in_rest'      => false,
		)
	);
}
add_action( 'init', 'paddysun_ns_interact_register_setting' );

/*
------------------------------------------------------------
 * 设置页：外观 → 互动与展示
 * ---------------------------------------------------------- */

/**
 * 在「外观」下注册设置页。
 */
function paddysun_ns_interact_add_page() {
	add_theme_page(
		__( '互动与展示', 'paddysun-newsprint' ),
		__( '互动与展示', 'paddysun-newsprint' ),
		'manage_options',
		PADDYSUN_NS_INTERACT_SLUG,
		'paddysun_ns_interact_render_page'
	);
}
add_action( 'admin_menu', 'paddysun_ns_interact_add_page' );

/**
 * 渲染设置页。表单结构照抄既有设置页（options.php + settings_fields）。
 */
function paddysun_ns_interact_render_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$settings = paddysun_ns_interact_settings();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( '互动与展示', 'paddysun-newsprint' ); ?></h1>
		<?php settings_errors(); ?>

		<p class="description">
			<?php esc_html_e( '前台阅读交互的整站开关。关闭对应开关后相关脚本不加载、行为回到纯静态（无 JS 时的形态）。', 'paddysun-newsprint' ); ?>
		</p>

		<form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>">
			<?php settings_fields( PADDYSUN_NS_INTERACT_GROUP ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( '图片放大查看', 'paddysun-newsprint' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( PADDYSUN_NS_INTERACT_OPTION ); ?>[img_zoom]" value="1"<?php checked( $settings['img_zoom'] ); ?>>
							<?php esc_html_e( '开启正文图片放大镜', 'paddysun-newsprint' ); ?>
						</label>
						<p class="description"><?php esc_html_e( '块级图片右下角显示放大镜按钮，点击弹出页内对话框查看原图。行内小图（徽章、按钮图等）不启用。', 'paddysun-newsprint' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( '外链跳转确认', 'paddysun-newsprint' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( PADDYSUN_NS_INTERACT_OPTION ); ?>[link_confirm]" value="1"<?php checked( $settings['link_confirm'] ); ?>>
							<?php esc_html_e( '点击站外链接先弹确认', 'paddysun-newsprint' ); ?>
						</label>
						<p class="description"><?php esc_html_e( '确认框展示完整目标地址，「继续访问」才会离站。主题不重写任何链接，搜索引擎所见不变；无 JS 时直通。', 'paddysun-newsprint' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="paddysun-interact-hosts"><?php esc_html_e( '信任域名', 'paddysun-newsprint' ); ?></label></th>
					<td>
						<textarea id="paddysun-interact-hosts" name="<?php echo esc_attr( PADDYSUN_NS_INTERACT_OPTION ); ?>[trusted_hosts]" rows="6" class="large-text code" placeholder="example.com"><?php echo esc_textarea( implode( "\n", $settings['trusted_hosts'] ) ); ?></textarea>
						<p class="description">
							<?php esc_html_e( '外链确认的白名单，每行一个域名（仅限字母、数字、点、连字符），最多 50 行。支持后缀匹配：填 paddysun.top 即覆盖其全部子域。保存时空行剔除、重复行去重、非法行剔除。', 'paddysun-newsprint' ); ?>
						</p>
					</td>
				</tr>
			</table>
			<?php submit_button( __( '保存互动与展示设置', 'paddysun-newsprint' ) ); ?>
		</form>
	</div><!-- /.wrap -->
	<?php
}
