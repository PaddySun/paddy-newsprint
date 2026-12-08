<?php
use PHPUnit\Framework\TestCase;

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
}
