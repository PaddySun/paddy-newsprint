<?php
use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'esc_html' ) ) {
	/**
	 * 测试桩：单测引导只桩 add_action / add_filter，不载 WordPress 转义函数。
	 *
	 * @param mixed $text Text.
	 * @return string
	 */
	function esc_html( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES );
	}
}

final class EngagementValidationTest extends TestCase {
	public function test_positive_decimal_ids_are_accepted(): void {
		$this->assertTrue( paddysun_ns_is_positive_decimal_id( '42' ) );
		$this->assertTrue( paddysun_ns_is_positive_decimal_id( 42 ) );
	}

	public function test_non_integer_id_shapes_are_rejected(): void {
		foreach ( array( '', '0', '-1', '1.5', '1e2', '42x', 1.5 ) as $value ) {
			$this->assertFalse( paddysun_ns_is_positive_decimal_id( $value ) );
		}
	}

	public function test_like_delta_accepts_json_and_form_values(): void {
		foreach ( array( 1, -1, '1', '-1' ) as $value ) {
			$this->assertTrue( paddysun_ns_is_valid_like_delta( $value ) );
		}
	}

	public function test_like_delta_rejects_other_values(): void {
		foreach ( array( 0, 2, '-2', '1.0', '1e2', null ) as $value ) {
			$this->assertFalse( paddysun_ns_is_valid_like_delta( $value ) );
		}
	}

	public function test_like_count_display_rule(): void {
		// 与 assets/js/engagement.js 的 formatCount 同规则：0 不显示；1–999 原数；
		// 千以上缩写（万以下一位小数、.0 省略；万起取整；取整进位跨档升单位）
		$cases = array(
			-5          => '',
			0           => '',
			1           => '1',
			42          => '42',
			999         => '999',
			1000        => '1k',
			1049        => '1k',
			1050        => '1.1k',
			1234        => '1.2k',
			2000        => '2k',
			9949        => '9.9k',
			9950        => '10k',
			12345       => '12k',
			999399      => '999k',
			999600      => '1m',
			1200000     => '1.2m',
			12345678    => '12m',
			999600000   => '1b',
			1200000000  => '1.2b',
		);
		foreach ( $cases as $in => $want ) {
			$this->assertSame( $want, paddysun_ns_format_like_count( $in ), 'count=' . $in );
		}
	}

	public function test_like_count_html_follows_display_rule(): void {
		// 计数元素不带任何字号 / 档位类（数字排在心形右侧，宽度不受心形约束）
		$this->assertSame( '<span class="np-engage__count"></span>', paddysun_ns_like_count_html( 0 ) );
		$this->assertSame( '<span class="np-engage__count"></span>', paddysun_ns_like_count_html( -5 ) );
		$this->assertSame( '<span class="np-engage__count">42</span>', paddysun_ns_like_count_html( 42 ) );
		$this->assertSame( '<span class="np-engage__count">999</span>', paddysun_ns_like_count_html( 999 ) );
		$this->assertSame( '<span class="np-engage__count">1.1k</span>', paddysun_ns_like_count_html( 1050 ) );
		$this->assertSame( '<span class="np-engage__count">1.2m</span>', paddysun_ns_like_count_html( 1200000 ) );
	}
}
