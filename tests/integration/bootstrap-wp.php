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
		/* CI 的 WP 安装（/tmp/wordpress）不含本主题：把仓库根注册为附加主题目录
		 * （本文件在 tests/integration/ 下，仓库根=dirname(__DIR__, 2)），否则
		 * switch_theme 后主题目录不存在——get_template() 虽回落样式表名（首断言
		 * 假绿），functions.php 却从未加载、钩子全部未注册。 */
		register_theme_directory( dirname( __DIR__, 2 ) );
		switch_theme( basename( $theme_dir ) );
	}
);

require $tests_dir . '/includes/bootstrap.php';
