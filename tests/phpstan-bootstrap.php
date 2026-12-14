<?php
/**
 * Static-analysis-only definitions for the theme bootstrap.
 */
if ( ! defined( 'PADDYSUN_NS_DIR' ) ) {
	define( 'PADDYSUN_NS_DIR', __DIR__ . '/../paddysun-newsprint' );
}
if ( ! defined( 'PADDYSUN_NS_URI' ) ) {
	define( 'PADDYSUN_NS_URI', 'https://example.org/wp-content/themes/paddysun-newsprint' );
}

if ( ! class_exists( 'Paddysun_NS_SMTP_Watcher' ) ) {
	/** Static-analysis stand-in for the conditionally declared runtime subclass. */
	class Paddysun_NS_SMTP_Watcher extends \PHPMailer\PHPMailer\SMTP {}
}

/*
 * WordPress 7.2 core functions used behind function_exists() guards in the
 * theme (random-endpoint adaptation). The phpstan-wordpress stubs track an
 * older core, so provide analysis-only signatures until the stub package
 * catches up.
 */
if ( ! function_exists( 'wp_is_random_content_query' ) ) {
	/**
	 * Static-analysis stand-in for WordPress 7.2 core.
	 *
	 * @param WP_Query $query Current query.
	 * @return bool
	 */
	function wp_is_random_content_query( $query ) {
		return false;
	}
}
if ( ! function_exists( 'wp_is_random_content_redirect_enabled' ) ) {
	/**
	 * Static-analysis stand-in for WordPress 7.2 core.
	 *
	 * @return bool
	 */
	function wp_is_random_content_redirect_enabled() {
		return true;
	}
}
