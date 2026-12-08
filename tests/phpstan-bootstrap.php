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
