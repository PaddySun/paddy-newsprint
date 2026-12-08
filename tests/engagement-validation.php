<?php
/**
 * Regression checks for public engagement request validation.
 * Run: php tests/engagement-validation.php
 */
declare( strict_types=1 );

const ABSPATH = '/tmp/';

function add_action( $tag, $callback, $priority = 10, $accepted_args = 1 ): void {}
function add_filter( $tag, $callback, $priority = 10, $accepted_args = 1 ): void {}

require dirname( __DIR__ ) . '/paddysun-newsprint/inc/engagement.php';

$valid_ids = array( '1', '42', 42 );
foreach ( $valid_ids as $value ) {
	if ( ! paddysun_ns_is_positive_decimal_id( $value ) ) {
		fwrite( STDERR, "FAIL: valid id rejected: " . var_export( $value, true ) . "\n" );
		exit( 1 );
	}
}

$invalid_ids = array( '', '0', '-1', '1.5', '1e2', ' 42 ', '42x', 1.5 );
foreach ( $invalid_ids as $value ) {
	if ( paddysun_ns_is_positive_decimal_id( $value ) ) {
		fwrite( STDERR, "FAIL: invalid id accepted: " . var_export( $value, true ) . "\n" );
		exit( 1 );
	}
}

foreach ( array( 1, -1, '1', '-1' ) as $value ) {
	if ( ! paddysun_ns_is_valid_like_delta( $value ) ) {
		fwrite( STDERR, "FAIL: valid delta rejected: " . var_export( $value, true ) . "\n" );
		exit( 1 );
	}
}

foreach ( array( 0, 2, '-2', '1.0', '1e2', null ) as $value ) {
	if ( paddysun_ns_is_valid_like_delta( $value ) ) {
		fwrite( STDERR, "FAIL: invalid delta accepted: " . var_export( $value, true ) . "\n" );
		exit( 1 );
	}
}

fwrite( STDOUT, "OK (engagement id/delta validation)\n" );
