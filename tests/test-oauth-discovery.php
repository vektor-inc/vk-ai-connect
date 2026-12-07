<?php
/**
 * ファイル inc/oauth/oauth-discovery.php のテスト（/.well-known/openid-configuration の書き換えルール）.
 *
 * @package vk-ai-connect
 */

/**
 * OpenID Connect 用の発見用の文書の URL のテスト.
 */
class OauthDiscoveryTest extends WP_UnitTestCase {

	/**
	 * 各テストのあとに、足した設定を元に戻す.
	 *
	 * @return void
	 */
	public function tear_down() {
		delete_option( VK_AI_CONNECT_OIDC_REWRITE_OPTION );
		remove_all_filters( 'wpmedia_mcp_oauth_server_enabled' );
		parent::tear_down();
	}

	/**
	 * 関数 vk_ai_connect_is_oauth_discovery_available() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connect_is_oauth_discovery_available() {
		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => 'サーバーが有効（既定） => 使える',
				'enabled'             => true,
				'expected'            => true,
			),
			array(
				'test_condition_name' => 'サーバーがフィルターで無効 => 使えない',
				'enabled'             => false,
				'expected'            => false,
			),
		);

		foreach ( $test_cases as $case ) {
			remove_all_filters( 'wpmedia_mcp_oauth_server_enabled' );
			$enabled = $case['enabled'];
			add_filter(
				'wpmedia_mcp_oauth_server_enabled',
				static function () use ( $enabled ) {
					return $enabled;
				}
			);
			$this->assertSame( $case['expected'], vk_ai_connect_is_oauth_discovery_available(), $case['test_condition_name'] );
		}
	}

	/**
	 * 関数 vk_ai_connect_add_openid_configuration_rewrite_rule() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connect_add_openid_configuration_rewrite_rule() {
		global $wp_rewrite;

		// 有効なとき: ルールがライブラリの authorization-server の文書に向く.
		$wp_rewrite->extra_rules_top = array();
		$this->assertTrue( vk_ai_connect_add_openid_configuration_rewrite_rule(), 'サーバーが有効 => ルールを足す' );
		$this->assertSame(
			'index.php?mcp_oauth_discovery=authorization-server',
			$wp_rewrite->extra_rules_top[ VK_AI_CONNECT_OIDC_REWRITE_RULE ],
			'ライブラリの authorization-server と同じクエリ変数に向ける'
		);
		$this->assertSame( 1, preg_match( '#' . VK_AI_CONNECT_OIDC_REWRITE_RULE . '#', '.well-known/openid-configuration' ), 'ルールが URL と合う' );
		$this->assertSame( 0, preg_match( '#' . VK_AI_CONNECT_OIDC_REWRITE_RULE . '#', '.well-known/openid-configuration/blog' ), '後ろにパスが付く形とは合わない' );
		$this->assertSame( 10, has_action( 'init', 'vk_ai_connect_add_openid_configuration_rewrite_rule' ), 'init に結びついている' );

		// 無効なとき: 何も足さない.
		$wp_rewrite->extra_rules_top = array();
		add_filter( 'wpmedia_mcp_oauth_server_enabled', '__return_false' );
		$this->assertFalse( vk_ai_connect_add_openid_configuration_rewrite_rule(), 'サーバーが無効 => ルールを足さない' );
		$this->assertSame( array(), $wp_rewrite->extra_rules_top, '無効なら一覧が空のまま' );
	}

	/**
	 * 関数 vk_ai_connect_needs_openid_rewrite_flush() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connect_needs_openid_rewrite_flush() {
		$rule_key = VK_AI_CONNECT_OIDC_REWRITE_RULE;
		$version  = VK_AI_CONNECT_OIDC_REWRITE_VERSION;

		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => '版の番号が未保存（既存サイトの初回） => 保存し直す',
				'conditions'          => array( '', array( $rule_key => 'x' ), '/%postname%/' ),
				'expected'            => true,
			),
			array(
				'test_condition_name' => '版の番号が古い => 保存し直す',
				'conditions'          => array( '0', array( $rule_key => 'x' ), '/%postname%/' ),
				'expected'            => true,
			),
			array(
				'test_condition_name' => '版の番号が同じで、ルールも保存済み => 保存し直さない',
				'conditions'          => array( $version, array( $rule_key => 'x' ), '/%postname%/' ),
				'expected'            => false,
			),
			array(
				'test_condition_name' => '版の番号が同じでも、ルールが保存済みの一覧に無い => 保存し直す',
				'conditions'          => array( $version, array( 'other' => 'x' ), '/%postname%/' ),
				'expected'            => true,
			),
			array(
				'test_condition_name' => '版の番号が同じで、ルールの一覧が空（false） => 保存し直す',
				'conditions'          => array( $version, false, '/%postname%/' ),
				'expected'            => true,
			),
			array(
				'test_condition_name' => '「基本」のパーマリンクで、版の番号が同じ => 保存し直さない',
				'conditions'          => array( $version, false, '' ),
				'expected'            => false,
			),
			array(
				'test_condition_name' => '「基本」のパーマリンクでも、版の番号が未保存 => 保存し直す',
				'conditions'          => array( '', false, '' ),
				'expected'            => true,
			),
		);

		foreach ( $test_cases as $case ) {
			$actual = vk_ai_connect_needs_openid_rewrite_flush( $case['conditions'][0], $case['conditions'][1], $case['conditions'][2] );
			$this->assertSame( $case['expected'], $actual, $case['test_condition_name'] );
		}
	}

	/**
	 * 関数 vk_ai_connect_maybe_flush_openid_rewrite_rules() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connect_maybe_flush_openid_rewrite_rules() {
		$this->set_permalink_structure( '/%postname%/' );
		vk_ai_connect_add_openid_configuration_rewrite_rule();

		// 版の番号が無いとき: 保存し直し、版の番号を残す.
		delete_option( VK_AI_CONNECT_OIDC_REWRITE_OPTION );
		$this->assertTrue( vk_ai_connect_maybe_flush_openid_rewrite_rules(), '版の番号が無い => 保存し直す' );
		$this->assertSame( VK_AI_CONNECT_OIDC_REWRITE_VERSION, get_option( VK_AI_CONNECT_OIDC_REWRITE_OPTION ), '版の番号を残す' );
		$this->assertArrayHasKey( VK_AI_CONNECT_OIDC_REWRITE_RULE, get_option( 'rewrite_rules' ), '保存されたルールの一覧にある' );

		// 続けて呼んだとき: 保存し直さない.
		$this->assertFalse( vk_ai_connect_maybe_flush_openid_rewrite_rules(), '保存済み => 保存し直さない' );

		// サーバーが無効なとき: 何もしない.
		delete_option( VK_AI_CONNECT_OIDC_REWRITE_OPTION );
		add_filter( 'wpmedia_mcp_oauth_server_enabled', '__return_false' );
		$this->assertFalse( vk_ai_connect_maybe_flush_openid_rewrite_rules(), 'サーバーが無効 => 何もしない' );
		$this->assertFalse( get_option( VK_AI_CONNECT_OIDC_REWRITE_OPTION ), '無効なら版の番号を残さない' );
		$this->assertSame( 20, has_action( 'init', 'vk_ai_connect_maybe_flush_openid_rewrite_rules' ), 'init の優先度 20 に結びついている' );
	}
}
