<?php
/**
 * PHPUnit bootstrap for tests that do not require a WordPress installation.
 */
declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/tmp/' );
}

if ( ! function_exists( 'add_action' ) ) {
	function add_action( $tag, $callback, $priority = 10, $accepted_args = 1 ): void {}
}
if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( $tag, $callback, $priority = 10, $accepted_args = 1 ): void {}
}

require_once dirname( __DIR__ ) . '/paddysun-newsprint/inc/engagement.php';
require_once dirname( __DIR__ ) . '/paddysun-newsprint/inc/html-to-markdown.php';
require_once dirname( __DIR__ ) . '/paddysun-newsprint/inc/markdown-support.php';
