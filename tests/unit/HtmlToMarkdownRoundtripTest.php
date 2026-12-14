<?php
use PHPUnit\Framework\TestCase;

/**
 * HTML → Markdown 导出往返与导出头部回归（镜像 tests/html-to-markdown-roundtrip.php）。
 * WP 依赖（翻译 / 摘要 / 固定链接）按单元测试桩口径最小补齐。
 */
final class HtmlToMarkdownRoundtripTest extends TestCase {
	public static function setUpBeforeClass(): void {
		if ( ! function_exists( 'wp_strip_all_tags' ) ) {
			function wp_strip_all_tags( $string, $remove_breaks = false ) {
				$string = preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $string );
				return strip_tags( $string );
			}
		}
		if ( ! function_exists( 'wp_trim_words' ) ) {
			function wp_trim_words( $text, $num_words = 55, $more = '…' ) {
				$words = preg_split( "/[\n\r\t ]+/", trim( (string) $text ) );
				if ( count( $words ) <= $num_words ) {
					return implode( ' ', $words );
				}
				return implode( ' ', array_slice( $words, 0, $num_words ) ) . $more;
			}
		}
		if ( ! function_exists( '__' ) ) {
			function __( $text, $domain = 'default' ) {
				return $text;
			}
		}
		if ( ! function_exists( 'has_excerpt' ) ) {
			function has_excerpt( $post ) {
				$id = is_object( $post ) ? $post->ID : (int) $post;
				return '' !== ( $GLOBALS['np_stub_posts'][ $id ]['post_excerpt'] ?? '' );
			}
		}
		if ( ! function_exists( 'get_the_excerpt' ) ) {
			function get_the_excerpt( $post ) {
				$id = is_object( $post ) ? $post->ID : (int) $post;
				return (string) ( $GLOBALS['np_stub_posts'][ $id ]['post_excerpt'] ?? '' );
			}
		}
		if ( ! function_exists( 'get_permalink' ) ) {
			function get_permalink( $post ) {
				$id = is_object( $post ) ? $post->ID : (int) $post;
				return 'https://example.org/archives/' . $id;
			}
		}
		$GLOBALS['np_stub_posts'] = array();
	}

	/**
	 * 无 dom 扩展的环境（罕见 CI 变体）跳过 DOM 断言，保持绿。
	 */
	private static function requireDom(): void {
		if ( ! class_exists( 'DOMDocument' ) ) {
			self::markTestSkipped( 'dom extension unavailable' );
		}
	}

	public function test_figure_linked_image_wraps_into_image_in_link(): void {
		self::requireDom();
		$img = '<img src="https://example.org/wp-content/uploads/shadow.gif" alt="Shadow" width="640" height="360" />';
		$md  = paddysun_ns_html_to_markdown( '<figure class="wp-block-image size-full"><a href="https://example.org/album">' . $img . '</a></figure>' );
		$this->assertSame( "[![Shadow](https://example.org/wp-content/uploads/shadow.gif)](https://example.org/album)\n", $md );
	}

	public function test_figure_unsafe_href_keeps_bare_image(): void {
		self::requireDom();
		$img = '<img src="https://example.org/wp-content/uploads/shadow.gif" alt="Shadow" />';
		$md  = paddysun_ns_html_to_markdown( '<figure class="wp-block-image"><a href="javascript:alert(1)">' . $img . '</a></figure>' );
		$this->assertSame( "![Shadow](https://example.org/wp-content/uploads/shadow.gif)\n", $md );
	}

	public function test_figure_bare_image_and_figcaption_unchanged(): void {
		self::requireDom();
		$img = '<img src="https://example.org/wp-content/uploads/shadow.gif" alt="Shadow" />';
		$this->assertSame(
			"![Shadow](https://example.org/wp-content/uploads/shadow.gif)\n",
			paddysun_ns_html_to_markdown( '<figure class="wp-block-image">' . $img . '</figure>' )
		);
		$this->assertSame(
			"![Shadow](https://example.org/wp-content/uploads/shadow.gif)\n",
			paddysun_ns_html_to_markdown( '<figure class="wp-block-image">' . $img . '<figcaption>作品说明</figcaption></figure>' )
		);
	}

	public function test_inline_linked_image_composes_image_in_link(): void {
		self::requireDom();
		$img = '<img src="https://example.org/wp-content/uploads/shadow.gif" alt="Shadow" />';
		$md  = paddysun_ns_html_to_markdown( '<p><a href="https://example.org/album">' . $img . '</a></p>' );
		$this->assertSame( "[![Shadow](https://example.org/wp-content/uploads/shadow.gif)](https://example.org/album)\n", $md );
	}

	public function test_formula_keeps_block_shape_across_br(): void {
		self::requireDom();
		$md = paddysun_ns_html_to_markdown( '<p>$$<br>θ = n(x, y) × 2π × k<br>$$</p>' );
		$this->assertSame( "\$\$\nθ = n(x, y) × 2π × k\n\$\$\n", $md );
	}

	public function test_export_header_uses_excerpt_field_when_present(): void {
		$GLOBALS['np_stub_posts'][8] = array(
			'post_excerpt' => 'Custom excerpt',
			'post_content' => '<p>hello</p>',
		);
		$this->assertSame(
			"> 原文：https://example.org/archives/8\n> 简介：Custom excerpt\n\n",
			paddysun_ns_export_header_markdown( array( 'ID' => 8, 'post_excerpt' => 'Custom excerpt', 'post_content' => '<p>hello</p>' ) )
		);
	}

	public function test_export_header_omits_intro_line_when_no_excerpt(): void {
		$GLOBALS['np_stub_posts'][7] = array(
			'post_excerpt' => '',
			'post_content' => '<p>hello world line two</p>',
		);
		$this->assertSame(
			"> 原文：https://example.org/archives/7\n\n",
			paddysun_ns_export_header_markdown( array( 'ID' => 7, 'post_content' => '<p>hello world line two</p>' ) )
		);

		$GLOBALS['np_stub_posts'][10] = array(
			'post_excerpt' => " \n\t",
			'post_content' => '<p>hello</p>',
		);
		$this->assertSame(
			"> 原文：https://example.org/archives/10\n\n",
			paddysun_ns_export_header_markdown( array( 'ID' => 10, 'post_excerpt' => " \n\t", 'post_content' => '<p>hello</p>' ) )
		);
	}

	public function test_export_header_flattens_newlines_in_excerpt(): void {
		$GLOBALS['np_stub_posts'][9] = array(
			'post_excerpt' => "line one\nline two",
			'post_content' => '<p>hello</p>',
		);
		$this->assertSame(
			"> 原文：https://example.org/archives/9\n> 简介：line one line two\n\n",
			paddysun_ns_export_header_markdown( array( 'ID' => 9, 'post_excerpt' => "line one\nline two", 'post_content' => '<p>hello</p>' ) )
		);
	}

	public function test_export_header_returns_empty_for_invalid_input(): void {
		$this->assertSame( '', paddysun_ns_export_header_markdown( 'not-a-post' ) );
		$this->assertSame( '', paddysun_ns_export_header_markdown( array( 'post_content' => '<p>no id</p>' ) ) );
	}
}
