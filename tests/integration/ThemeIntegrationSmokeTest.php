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

	/**
	 * 随机端点（REST 兜底）契约：排除当前篇的随机采样，两个候选都能被抽到。
	 * 测试库安装时可能带默认夹具文章，先清空再建夹具。
	 */
	public function test_random_post_endpoint_returns_non_excluded_posts(): void {
		$this->clear_published_posts();
		$excluded = self::factory()->post->create( array( 'post_status' => 'publish', 'post_type' => 'post' ) );
		$other_a  = self::factory()->post->create( array( 'post_status' => 'publish', 'post_type' => 'post' ) );
		$other_b  = self::factory()->post->create( array( 'post_status' => 'publish', 'post_type' => 'post' ) );

		$expected = array( get_permalink( $other_a ), get_permalink( $other_b ) );
		$seen     = array();
		for ( $i = 0; $i < 24; $i++ ) {
			$request = new WP_REST_Request( 'GET', '/paddysun/v1/random-post' );
			$request->set_param( 'exclude', (string) $excluded );
			$response = rest_do_request( $request );
			$this->assertSame( 200, $response->get_status() );
			$data = $response->get_data();
			$this->assertNotEmpty( $data['link'] ?? '' );
			$this->assertNotSame( get_permalink( $excluded ), $data['link'] );
			$this->assertContains( $data['link'], $expected );
			$seen[ $data['link'] ] = true;
		}
		// 24 次采样两候选都应出现（单候选漏抽概率 (1/2)^24 ≈ 6e-8）
		$this->assertCount( 2, $seen );
	}

	/**
	 * 全站仅剩当前一篇：排除后回退自身（跳转无环：同为当前页）。
	 */
	public function test_random_post_endpoint_falls_back_to_self_when_only_post(): void {
		$this->clear_published_posts();
		$solo = self::factory()->post->create( array( 'post_status' => 'publish', 'post_type' => 'post' ) );

		$request = new WP_REST_Request( 'GET', '/paddysun/v1/random-post' );
		$request->set_param( 'exclude', (string) $solo );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( get_permalink( $solo ), $response->get_data()['link'] );
	}

	/**
	 * 空站（无已发布文章）：404（客户端保持原状）。
	 */
	public function test_random_post_endpoint_404_on_empty_site(): void {
		$this->clear_published_posts();
		$response = rest_do_request( new WP_REST_Request( 'GET', '/paddysun/v1/random-post' ) );
		$this->assertSame( 404, $response->get_status() );
	}

	/**
	 * 7.2 语义移植钩子按核心能力分环境注册；theme.json 新键按解析器版本断言。
	 */
	public function test_random_semantics_hook_matches_core_version(): void {
		if ( function_exists( 'wp_is_random_content_query' ) ) {
			// 7.2+：function_exists 守卫放行 → 钩子已注册；theme.json 显式
			// 关闭核心新增的文字阴影控制，样式面板不出现该控制。
			$this->assertNotFalse( has_action( 'pre_get_posts', 'paddysun_ns_random_semantics' ) );
			$settings = wp_get_global_settings();
			$this->assertFalse( $settings['typography']['textShadow'] ?? null );
		} else {
			// 7.1：守卫自然短路 → 钩子不注册（新键被旧解析器忽略，不报错）。
			$this->assertFalse( has_action( 'pre_get_posts', 'paddysun_ns_random_semantics' ) );
		}
	}

	/**
	 * 主题 theme.json 在两版本解析器下均不抛异常（7.1 忽略新键、7.2 认识新键）。
	 */
	public function test_theme_json_resolves_without_exception(): void {
		$this->assertSame( get_template(), 'paddysun-newsprint' );
		$data = WP_Theme_JSON_Resolver::get_theme_data();
		$this->assertInstanceOf( 'WP_Theme_JSON', $data );
	}

	/**
	 * 清空全部已发布文章（测试事务内，跑完回滚），保证契约断言的候选集干净。
	 */
	private function clear_published_posts(): void {
		foreach ( get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids' ) ) as $pid ) {
			wp_delete_post( $pid, true );
		}
	}
}
