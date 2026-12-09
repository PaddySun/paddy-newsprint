<?php
/**
 * Minimal WordPress integration smoke test.
 */
require_once __DIR__ . '/bootstrap-wp.php';

class ThemeIntegrationSmokeTest extends WP_UnitTestCase {
	public function test_theme_is_active_and_main_hooks_are_registered(): void {
		$this->assertSame( get_template(), 'paddysun-newsprint' );
		$this->assertTrue( has_action( 'wp_enqueue_scripts', 'paddysun_ns_assets' ) !== false );
		$this->assertTrue( has_action( 'rest_api_init', 'paddysun_ns_register_engagement_rest' ) !== false );
	}
}
