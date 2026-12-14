<?php
/**
 * 脚注管线加固回归（inc/content-filters.php）。
 *
 * - 存量修复：块首「角标 + 冒号」的坏形态定义行，sup 的 class / data-fn、a 的
 *   href / id 两种属性顺序都认；带斜杠转义的正文（编辑器与 REST 的保存管道）
 *   同样生效；未被正文引用过的定义行保持原样。
 * - 保存后同步：没有定义的引用不捏造空条目；按正文引用顺序去重合并既有条目。
 * - 保存时重编号：带斜杠转义的正文同样重编号，回链 id 不重复；回链状态
 *   不跨保存残留（同一进程连续保存多篇）。
 *
 * 本文件自带 WordPress 桩（不依赖 tests/bootstrap.php 之外的加载）。
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__, 2 ) . '/' );
}
if ( ! function_exists( 'esc_attr' ) ) {
	/**
	 * @param mixed $text Text.
	 * @return string
	 */
	function esc_attr( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES );
	}
}
if ( ! function_exists( 'get_the_ID' ) ) {
	/**
	 * 保存管道里全局 post 未设（REST / 导入 / WP-CLI 批量）：恒为 0。
	 *
	 * @return int
	 */
	function get_the_ID() {
		return 0;
	}
}
if ( ! function_exists( 'wp_unslash' ) ) {
	/**
	 * @param mixed $value Value.
	 * @return mixed
	 */
	function wp_unslash( $value ) {
		return is_string( $value ) ? stripslashes( $value ) : $value;
	}
}
if ( ! function_exists( 'wp_slash' ) ) {
	/**
	 * @param mixed $value Value.
	 * @return mixed
	 */
	function wp_slash( $value ) {
		return is_string( $value ) ? addslashes( $value ) : $value;
	}
}
if ( ! function_exists( 'wp_json_encode' ) ) {
	/**
	 * @param mixed $value Value.
	 * @return string|false
	 */
	function wp_json_encode( $value ) {
		return wp_json_encode_string( $value );
	}
}
if ( ! function_exists( 'wp_json_encode_string' ) ) {
	/**
	 * @param mixed $value Value.
	 * @return string|false
	 */
	function wp_json_encode_string( $value ) {
		return json_encode( $value );
	}
}
if ( ! function_exists( 'wp_is_post_revision' ) ) {
	/**
	 * @param mixed $post Post.
	 * @return bool
	 */
	function wp_is_post_revision( $post ) {
		return false;
	}
}
if ( ! function_exists( 'wp_is_post_autosave' ) ) {
	/**
	 * @param mixed $post Post.
	 * @return bool
	 */
	function wp_is_post_autosave( $post ) {
		return false;
	}
}
if ( ! function_exists( 'get_post_meta' ) ) {
	/**
	 * @param int    $post_id Post ID.
	 * @param string $key     Meta key.
	 * @param bool   $single  Single.
	 * @return mixed
	 */
	function get_post_meta( $post_id, $key = '', $single = false ) {
		$all = isset( $GLOBALS['np_fn_test_meta'][ $post_id ] ) ? $GLOBALS['np_fn_test_meta'][ $post_id ] : array();
		if ( '' === $key ) {
			return $single ? array() : $all;
		}
		return isset( $all[ $key ] ) ? ( $single ? $all[ $key ] : array( $all[ $key ] ) ) : ( $single ? '' : array() );
	}
}
if ( ! function_exists( 'update_post_meta' ) ) {
	/**
	 * @param int    $post_id Post ID.
	 * @param string $key     Meta key.
	 * @param mixed  $value   Meta value (slashed).
	 * @return bool
	 */
	function update_post_meta( $post_id, $key, $value ) {
		$GLOBALS['np_fn_test_meta'][ $post_id ][ $key ] = wp_unslash( $value );
		$GLOBALS['np_fn_test_writes'][]                  = array( 'update', $post_id, $key );
		return true;
	}
}
if ( ! function_exists( 'delete_post_meta' ) ) {
	/**
	 * @param int    $post_id Post ID.
	 * @param string $key     Meta key.
	 * @return bool
	 */
	function delete_post_meta( $post_id, $key ) {
		unset( $GLOBALS['np_fn_test_meta'][ $post_id ][ $key ] );
		$GLOBALS['np_fn_test_writes'][] = array( 'delete', $post_id, $key );
		return true;
	}
}
if ( ! class_exists( 'WP_Post' ) ) {
	/**
	 * 测试桩：只有脚注同步用到的三个字段。
	 */
	class WP_Post {
		/**
		 * @var int
		 */
		public $ID = 0;
		/**
		 * @var string
		 */
		public $post_type = 'post';
		/**
		 * @var string
		 */
		public $post_content = '';
		/**
		 * @param string $content Content.
		 * @param int    $id     ID.
		 */
		public function __construct( $content = '', $id = 0 ) {
			$this->post_content = $content;
			$this->ID           = $id;
		}
	}
}
require_once dirname( __DIR__, 2 ) . '/paddysun-newsprint/inc/content-filters.php';

use PHPUnit\Framework\TestCase;

final class FootnotesPipelineTest extends TestCase {

	const CANONICAL_DEF = '<li><sup class="fn" data-fn="a"><a href="#a" id="a-link">3</a></sup>: 定义 A，见 <a href="https://example.org/a">链接</a>。</li>';
	const REVERSED_DEF  = '<li><sup data-fn="b" class="fn"><a id="b-link" href="#b">8</a></sup>: 定义 B。</li>';
	const UNCITED_DEF   = '<li><sup data-fn="z" class="fn"><a id="z-link" href="#z">9</a></sup>: 未被引用的书目 Z。</li>';
	const REFS          = '<p>正文一<sup class="fn" data-fn="a"><a href="#a" id="a-link">3</a></sup>，正文二<sup class="fn" data-fn="b"><a href="#b" id="b-link">8</a></sup>。</p>';

	protected function setUp(): void {
		paddysun_ns_footnote_stash( array() );
		paddysun_ns_footnote_order_stash( array() );
		$GLOBALS['np_fn_test_meta']  = array();
		$GLOBALS['np_fn_test_writes'] = array();
	}

	/**
	 * 组一篇「正文引用 + 文末定义列表」的文章。
	 *
	 * @param string $lines 定义行（已拼好的 <li>）。
	 * @return string
	 */
	private static function article( $lines ): string {
		$items = '';
		foreach ( (array) $lines as $line ) {
			$items .= "<!-- wp:list-item -->\n" . $line . "\n<!-- /wp:list-item -->\n\n";
		}
		return "<!-- wp:paragraph -->\n" . self::REFS . "\n<!-- /wp:paragraph -->\n\n"
			. "<!-- wp:list -->\n<ul class=\"wp-block-list\">" . rtrim( $items, "\n" ) . "</ul>\n<!-- /wp:list -->\n";
	}

	/**
	 * @return array<string,string>
	 */
	private static function current_defs(): array {
		$stash = paddysun_ns_footnote_stash();
		return isset( $stash['defs'] ) && is_array( $stash['defs'] ) ? $stash['defs'] : array();
	}

	public static function slash_states(): array {
		return array(
			'unslashed (import / migration path)' => array( false ),
			'slashed (editor / REST save path)'    => array( true ),
		);
	}

	/**
	 * @dataProvider slash_states
	 * @param bool $slashed Whether to slash the content.
	 */
	public function test_restore_accepts_canonical_definition_lines( bool $slashed ): void {
		$out = paddysun_ns_normalize_footnotes( $slashed ? addslashes( self::article( self::CANONICAL_DEF ) ) : self::article( self::CANONICAL_DEF ) );
		$out = wp_unslash( $out );
		$this->assertStringNotContainsString( '定义 A', $out );
		$this->assertStringNotContainsString( 'wp:list', $out );
		$this->assertStringContainsString( '<!-- wp:footnotes /-->', $out );
		$this->assertSame( array( 'a' => '定义 A，见 <a href="https://example.org/a">链接</a>。' ), self::current_defs() );
	}

	/**
	 * @dataProvider slash_states
	 * @param bool $slashed Whether to slash the content.
	 */
	public function test_restore_accepts_reversed_attribute_order( bool $slashed ): void {
		$out = paddysun_ns_normalize_footnotes( $slashed ? addslashes( self::article( array( self::CANONICAL_DEF, self::REVERSED_DEF ) ) ) : self::article( array( self::CANONICAL_DEF, self::REVERSED_DEF ) ) );
		$out = wp_unslash( $out );
		$this->assertStringNotContainsString( '定义 A', $out );
		$this->assertStringNotContainsString( '定义 B', $out );
		$this->assertStringNotContainsString( 'wp:list', $out );
		$this->assertSame(
			array( 'a' => '定义 A，见 <a href="https://example.org/a">链接</a>。', 'b' => '定义 B。' ),
			self::current_defs()
		);
	}

	/**
	 * @dataProvider slash_states
	 * @param bool $slashed Whether to slash the content.
	 */
	public function test_restore_leaves_uncited_definition_lines_untouched( bool $slashed ): void {
		$source = self::article( array( self::CANONICAL_DEF, self::UNCITED_DEF ) );
		$out    = paddysun_ns_normalize_footnotes( $slashed ? addslashes( $source ) : $source );
		$out    = wp_unslash( $out );
		$this->assertStringNotContainsString( '定义 A', $out );
		$this->assertStringContainsString( self::UNCITED_DEF, $out, '未被引用的定义行必须原样保留' );
		$this->assertStringContainsString( 'wp-block-list', $out );
		$this->assertSame( array( 'a' => '定义 A，见 <a href="https://example.org/a">链接</a>。' ), self::current_defs() );
	}

	/**
	 * @dataProvider slash_states
	 * @param bool $slashed Whether to slash the content.
	 */
	public function test_renumber_runs_and_keeps_a_single_backlink_id( bool $slashed ): void {
		$source = '<p>a<sup class="fn" data-fn="x"><a href="#x" id="x-link">4</a></sup>b<sup class="fn" data-fn="y"><a href="#y">7</a></sup>c'
			. '<sup class="fn" data-fn="x"><a href="#x" id="x-link">4</a></sup>d<sup>2</sup>e<sup><a href="#note-1">1</a></sup></p>';
		$out    = wp_unslash( paddysun_ns_normalize_footnotes( $slashed ? addslashes( $source ) : $source ) );
		$this->assertSame(
			'<p>a<sup class="fn" data-fn="x"><a href="#x" id="x-link">1</a></sup>b<sup class="fn" data-fn="y"><a href="#y" id="y-link">2</a></sup>c'
			. '<sup class="fn" data-fn="x"><a href="#x">1</a></sup>d<sup>2</sup>e<sup><a href="#note-1">1</a></sup></p>',
			$out
		);
		$this->assertSame( array( 1, 2 ), paddysun_ns_footnote_order_stash(), '顺序暂存按出现序记录序号' );
	}

	/**
	 * @dataProvider slash_states
	 * @param bool $slashed Whether to slash the content.
	 */
	public function test_sync_does_not_fabricate_empty_definitions( bool $slashed ): void {
		$source = '<p>只有引用<sup class="fn" data-fn="a"><a href="#a" id="a-link">1</a></sup>，没有定义。</p>';
		$normalize_result = paddysun_ns_normalize_footnotes( $slashed ? addslashes( $source ) : $source );
		$this->assertNotEmpty( paddysun_ns_footnote_order_stash(), '重编号应记录引用顺序（同步钩子由此触发）' );
		$post = new WP_Post( wp_unslash( $normalize_result ), 101 );
		paddysun_ns_sync_footnotes_meta( 101, $post );
		$this->assertSame( array(), $GLOBALS['np_fn_test_writes'], '没有定义就不该写 footnotes meta' );
		$this->assertSame( '', get_post_meta( 101, 'footnotes', true ) );
	}

	public function test_renumber_state_does_not_leak_across_saves_in_one_process(): void {
		// 同一进程连续保存多篇（导入器 / WP-CLI 批量）：get_the_ID() 同为 0，
		// 前一篇的回链状态不得让后一篇的首次引用丢掉 id。
		$post_one = '<p>a<sup class="fn" data-fn="1"><a href="#1" id="1-link">1</a></sup>b<sup class="fn" data-fn="2"><a href="#2" id="2-link">2</a></sup></p>';
		$post_two = '<p>c<sup class="fn" data-fn="2"><a href="#2" id="2-link">1</a></sup></p>';
		paddysun_ns_normalize_footnotes( $post_one );
		$this->assertSame( $post_two, paddysun_ns_normalize_footnotes( $post_two ), '第二篇的首次引用必须保留回链 id' );
		$this->assertSame( array( 1 ), paddysun_ns_footnote_order_stash() );
	}

	public function test_sync_orders_by_reference_and_dedupes_existing(): void {
		$GLOBALS['np_fn_test_meta'][7] = array(
			'footnotes' => wp_json_encode(
				array(
					array( 'id' => 'b', 'content' => '定义 B' ),
					array( 'id' => 'b', 'content' => '定义 B' ),
					array( 'id' => 'c', 'content' => '定义 C' ),
					array( 'id' => 'd', 'content' => '' ),
				)
			),
		);
		paddysun_ns_footnote_stash( array( 'defs' => array( 'a' => '定义 A' ), 'ids' => array( 'a' ) ) );
		paddysun_ns_footnote_order_stash( array( 'b' => 1, 'a' => 2, 'd' => 3 ) );
		$post = new WP_Post( '<p><sup class="fn" data-fn="b"><a href="#b">1</a></sup><sup class="fn" data-fn="a"><a href="#a">2</a></sup><sup class="fn" data-fn="d"><a href="#d">3</a></sup></p>', 7 );
		paddysun_ns_sync_footnotes_meta( 7, $post );
		$this->assertSame(
			array( array( 'id' => 'b', 'content' => '定义 B' ), array( 'id' => 'a', 'content' => '定义 A' ) ),
			json_decode( get_post_meta( 7, 'footnotes', true ), true ),
			'按引用顺序去重；无定义的引用不写成空条目；未被引用的旧条目按既有口径移除'
		);
		$this->assertSame( array(), paddysun_ns_footnote_stash() );
		$this->assertSame( array(), paddysun_ns_footnote_order_stash() );
	}

	public function test_sync_leaves_meta_untouched_when_nothing_can_be_written(): void {
		$before = wp_json_encode( array( array( 'id' => 'a', 'content' => '' ) ) );
		$GLOBALS['np_fn_test_meta'][9]['footnotes'] = $before;
		paddysun_ns_footnote_order_stash( array( 'a' => 1 ) );
		paddysun_ns_sync_footnotes_meta( 9, new WP_Post( '<p><sup class="fn" data-fn="a"><a href="#a">1</a></sup></p>', 9 ) );
		$this->assertSame( array(), $GLOBALS['np_fn_test_writes'] );
		$this->assertSame( $before, get_post_meta( 9, 'footnotes', true ) );
	}
}
