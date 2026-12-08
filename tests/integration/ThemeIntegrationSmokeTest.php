<?php
/**
 * Minimal WordPress integration smoke test.
 */
require_once __DIR__ . '/bootstrap-wp.php';

class ThemeIntegrationSmokeTest extends WP_UnitTestCase {
	public function test_theme_is_active_and_main_hooks_are_registered(): void {
		$this->assertSame( get_template(), 'paddysun-newsprint' );
		$diag = sprintf(
			'template=%s stylesheet=%s TEMPLATEPATH=%s tpl_path=%s dirs=[%s] installing=%s func_exists=%s obj_dir=%s',
			get_template(),
			get_stylesheet(),
			TEMPLATEPATH,
			isset( $GLOBALS['wp_template_path'] ) ? $GLOBALS['wp_template_path'] : '(unset)',
			implode( ',', isset( $GLOBALS['wp_theme_directories'] ) ? $GLOBALS['wp_theme_directories'] : array() ),
			wp_installing() ? '1' : '0',
			file_exists( TEMPLATEPATH . '/functions.php' ) ? '1' : '0',
			wp_get_theme()->get_stylesheet_directory()
		);
		$this->assertTrue( has_action( 'wp_enqueue_scripts', 'paddysun_ns_assets' ) !== false, 'diag: ' . $diag );
		$this->assertTrue( has_action( 'rest_api_init', 'paddysun_ns_register_engagement_rest' ) !== false );
	}
}
