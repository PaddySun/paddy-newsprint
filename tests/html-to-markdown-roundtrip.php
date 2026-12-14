<?php
/**
 * HTML → Markdown 导出往返与导出头部回归检查（2026-12-09 线上缺陷修复守护）。
 * Run: php tests/html-to-markdown-roundtrip.php
 *
 * 覆盖：
 *  1. figure > a > img 四形态（合法 href / 非白名单 href / 无锚点 / 带 figcaption）
 *     与行内 <a><img></a> 组合（B2 图片链接导出保真）；
 *  2. $$<br> 多行公式段导出仍为 $$\n…\n$$ 形态（B1 回归守护——导出方向
 *     公式过 br 转换不破损）；
 *  3. paddysun_ns_export_header_markdown 输出形态（C3 导出 MD 头部）。
 *
 * 无 dom 扩展时打印 SKIP 并 exit 0（CI 不因此挂红）。
 */
declare( strict_types=1 );

const ABSPATH = '/tmp/';

function add_action( $tag, $callback, $priority = 10, $accepted_args = 1 ): void {}
function add_filter( $tag, $callback, $priority = 10, $accepted_args = 1 ): void {}

/* ---- 最小 WP 桩（仅覆盖被测函数依赖；键注册表供 ID 寻址） ---- */
$GLOBALS['np_stub_posts'] = array();

function __( $text, $domain = 'default' ) {
	return $text;
}

function wp_strip_all_tags( $string, $remove_breaks = false ) {
	$string = preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $string );
	return strip_tags( $string );
}

function wp_trim_words( $text, $num_words = 55, $more = '…' ) {
	$words = preg_split( "/[\n\r\t ]+/", trim( (string) $text ) );
	if ( count( $words ) <= $num_words ) {
		return implode( ' ', $words );
	}
	return implode( ' ', array_slice( $words, 0, $num_words ) ) . $more;
}

function has_excerpt( $post ) {
	$id = is_object( $post ) ? $post->ID : (int) $post;
	return '' !== ( $GLOBALS['np_stub_posts'][ $id ]['post_excerpt'] ?? '' );
}

function get_the_excerpt( $post ) {
	$id = is_object( $post ) ? $post->ID : (int) $post;
	return (string) ( $GLOBALS['np_stub_posts'][ $id ]['post_excerpt'] ?? '' );
}

function get_permalink( $post ) {
	$id = is_object( $post ) ? $post->ID : (int) $post;
	return 'https://example.org/archives/' . $id;
}

require dirname( __DIR__ ) . '/paddysun-newsprint/inc/html-to-markdown.php';
require dirname( __DIR__ ) . '/paddysun-newsprint/inc/markdown-support.php';

if ( ! class_exists( 'DOMDocument' ) ) {
	fwrite( STDOUT, "SKIP (dom extension unavailable)\n" );
	exit( 0 );
}

function np_assert_same( $label, $expected, $actual ) {
	if ( $expected !== $actual ) {
		fwrite( STDERR, "FAIL: {$label}\n  expected: " . var_export( $expected, true ) . "\n  actual:   " . var_export( $actual, true ) . "\n" );
		exit( 1 );
	}
}

function np_assert_contains( $label, $needle, $haystack ) {
	if ( false === strpos( (string) $haystack, (string) $needle ) ) {
		fwrite( STDERR, "FAIL: {$label}\n  needle:   " . var_export( $needle, true ) . "\n  haystack: " . var_export( $haystack, true ) . "\n" );
		exit( 1 );
	}
}

/* ---- 1. figure > a > img 四形态（B2） ---- */

$img_tag = '<img src="https://example.org/wp-content/uploads/shadow.gif" alt="Shadow" width="640" height="360" />';

// 1a 合法 href：导出 [![alt](src)](href)
$md = paddysun_ns_html_to_markdown( '<figure class="wp-block-image size-full"><a href="https://example.org/album">' . $img_tag . '</a></figure>' );
np_assert_same( 'figure linked image wraps into [![..](..)](..)', "[![Shadow](https://example.org/wp-content/uploads/shadow.gif)](https://example.org/album)\n", $md );

// 1b 非白名单 href（javascript:）：留图弃链，不做整体转义破坏图片结构
$md = paddysun_ns_html_to_markdown( '<figure class="wp-block-image"><a href="javascript:alert(1)">' . $img_tag . '</a></figure>' );
np_assert_same( 'figure unsafe-href keeps bare image', "![Shadow](https://example.org/wp-content/uploads/shadow.gif)\n", $md );

// 1c 无锚点裸图：与旧行为一致
$md = paddysun_ns_html_to_markdown( '<figure class="wp-block-image">' . $img_tag . '</figure>' );
np_assert_same( 'figure bare image unchanged', "![Shadow](https://example.org/wp-content/uploads/shadow.gif)\n", $md );

// 1d 带 figcaption：figcaption 口径不变（img 路径沿用既有输出）
$md = paddysun_ns_html_to_markdown( '<figure class="wp-block-image"><a href="https://example.org/album">' . $img_tag . '</a><figcaption>作品说明</figcaption></figure>' );
np_assert_same( 'figure with figcaption keeps img-path output', "[![Shadow](https://example.org/wp-content/uploads/shadow.gif)](https://example.org/album)\n", $md );

// 1e 行内 <a><img></a> 段落：组合结构不被 escape_text 破坏
$md = paddysun_ns_html_to_markdown( '<p><a href="https://example.org/album">' . $img_tag . '</a></p>' );
np_assert_same( 'inline linked image composes [![..](..)](..)', "[![Shadow](https://example.org/wp-content/uploads/shadow.gif)](https://example.org/album)\n", $md );

// 1f data: URI 图（src 不在白名单）：img 部分为空，无从包链
$md = paddysun_ns_html_to_markdown( '<figure class="wp-block-image"><a href="https://example.org/album"><img src="data:image/gif;base64,R0lGOD" alt="Shadow" /></a></figure>' );
np_assert_same( 'figure unsafe-src yields no image markdown', "\n", $md );

/* ---- 2. $$<br> 多行公式段导出形态（B1 回归守护） ---- */

$md = paddysun_ns_html_to_markdown( '<p>$$<br>θ = n(x, y) × 2π × k<br>$$</p>' );
np_assert_same( 'formula keeps $$\\n…\\n$$ export shape', "\$\$\nθ = n(x, y) × 2π × k\n\$\$\n", $md );

$md = paddysun_ns_html_to_markdown( '<p>先导语：<br>$$<br>x^2 + y^2 = r^2<br>$$</p>' );
np_assert_same( 'formula with lead text keeps shape', "先导语：\n\$\$\nx^2 + y^2 = r^2\n\$\$\n", $md );

/* ---- 3. 导出 MD 头部（C3） ---- */

// 3a 无摘要：不输出简介行（简介即摘要字段，站长口径 2026-12-10）
$GLOBALS['np_stub_posts'][7] = array(
	'post_excerpt' => '',
	'post_content' => '<p>hello world line two</p>',
);
np_assert_same(
	'header omits intro line when no excerpt',
	"> 原文：https://example.org/archives/7\n\n",
	paddysun_ns_export_header_markdown( array( 'ID' => 7, 'post_content' => '<p>hello world line two</p>' ) )
);

// 3b 有摘要：取摘要字段
$GLOBALS['np_stub_posts'][8] = array(
	'post_excerpt' => 'Custom excerpt',
	'post_content' => '<p>hello</p>',
);
np_assert_same(
	'header uses the excerpt field when present',
	"> 原文：https://example.org/archives/8\n> 简介：Custom excerpt\n\n",
	paddysun_ns_export_header_markdown( array( 'ID' => 8, 'post_excerpt' => 'Custom excerpt', 'post_content' => '<p>hello</p>' ) )
);

// 3c 摘要内换行压平为空格（引用块单行形态）
$GLOBALS['np_stub_posts'][9] = array(
	'post_excerpt' => "line one\nline two",
	'post_content' => '<p>hello</p>',
);
np_assert_same(
	'header flattens newlines in excerpt',
	"> 原文：https://example.org/archives/9\n> 简介：line one line two\n\n",
	paddysun_ns_export_header_markdown( array( 'ID' => 9, 'post_excerpt' => "line one\nline two", 'post_content' => '<p>hello</p>' ) )
);

// 3d 摘要仅空白：等同没有摘要，不输出简介行
$GLOBALS['np_stub_posts'][10] = array(
	'post_excerpt' => " \n\t",
	'post_content' => '<p>hello</p>',
);
np_assert_same(
	'header omits intro line when excerpt is whitespace only',
	"> 原文：https://example.org/archives/10\n\n",
	paddysun_ns_export_header_markdown( array( 'ID' => 10, 'post_excerpt' => " \n\t", 'post_content' => '<p>hello</p>' ) )
);

// 3e 非文章输入：空串
np_assert_same( 'header returns empty for invalid input', '', paddysun_ns_export_header_markdown( 'not-a-post' ) );

fwrite( STDOUT, "OK (html-to-markdown roundtrip & export header)\n" );
