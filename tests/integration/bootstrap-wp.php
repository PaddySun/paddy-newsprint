<?php
/**
 * WordPress integration bootstrap.
 * Requires WP_TESTS_DIR and a configured WordPress test database.
 */
$tests_dir = getenv( 'WP_TESTS_DIR' );
if ( ! $tests_dir || ! is_dir( $tests_dir ) ) {
	fwrite( STDERR, "WP_TESTS_DIR is not set or does not exist.\n" );
	exit( 2 );
}

require_once $tests_dir . '/includes/functions.php';

if ( ! function_exists( 'tests_add_filter' ) ) {
	fwrite( STDERR, "WordPress test suite is incomplete: tests_add_filter() missing.\n" );
	exit( 2 );
}

tests_add_filter(
	'muplugins_loaded',
	static function (): void {
		$theme_dir = dirname( __DIR__ ) . '/paddysun-newsprint';
		switch_theme( basename( $theme_dir ) );
	}
);

require $tests_dir . '/includes/bootstrap.php';
