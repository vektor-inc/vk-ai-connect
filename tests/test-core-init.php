<?php
/**
 * Core の多重起動を検査する。
 *
 * @package vk-ai-connector-core
 */

/**
 * 起動入口のテスト。
 */
class CoreInitTest extends WP_UnitTestCase {
	/**
	 * 二度起動してもフック・REST ルート・管理画面登録を増やさない。
	 *
	 * @return void
	 */
	public function test_init() {
		$hooks = array(
			'plugins_loaded'           => array( \VektorInc\AiConnectorCore\Mcp\McpAdapter::class, 'vk_ai_connector_core_load_mcp_adapter' ),
			'rest_api_init'            => array( \VektorInc\AiConnectorCore\Media\UploadEndpoint::class, 'vk_ai_connector_core_register_upload_route' ),
			'admin_menu'               => array( \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::class, 'vk_ai_connector_core_register_connections_page' ),
			'wp_admin_page_not_found'  => array( \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::class, 'vk_ai_connector_core_redirect_legacy_page' ),
			'admin_page_access_denied' => array( \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::class, 'vk_ai_connector_core_redirect_legacy_page' ),
			'show_user_profile'        => array( \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::class, 'vk_ai_connector_core_render_profile_connections' ),
			'edit_user_profile'        => array( \VektorInc\AiConnectorCore\OAuth\OauthConnectionsPage::class, 'vk_ai_connector_core_render_profile_connections' ),
			'personal_options_update'  => array( \VektorInc\AiConnectorCore\Permissions\PermissionsProfile::class, 'save' ),
		);

		// 起動前後のフック数を比較する.
		$before = array();
		foreach ( $hooks as $hook => $callback ) {
			$before[ $hook ] = has_action( $hook, $callback );
			$this->assertNotFalse( $before[ $hook ], $hook . ' が登録されている' );
			if ( in_array( $hook, array( 'show_user_profile', 'edit_user_profile' ), true ) ) {
				$this->assertSame( 1, $before[ $hook ] );
			}
		}
		\VektorInc\AiConnectorCore\Core::init();
		\VektorInc\AiConnectorCore\Core::init();
		foreach ( $hooks as $hook => $callback ) {
			$this->assertSame( $before[ $hook ], has_action( $hook, $callback ), $hook . ' の優先度が変わらない' );
			$this->assertSame(
				1,
				count(
					array_filter(
						$GLOBALS['wp_filter'][ $hook ]->callbacks[ $before[ $hook ] ],
						static function ( $entry ) use ( $callback ) {
							return $entry['function'] === $callback;
						}
					)
				),
				$hook . ' の登録は一回'
			);
		}

		// REST サーバー上にも各ルートが一つずつ存在する.
		$routes = rest_get_server()->get_routes();
		$this->assertArrayHasKey( '/vk-ai-connector-core/v1/diagnostics/evaluate', $routes );
		$this->assertArrayHasKey( '/vk-ai-connector-core/v1/media-upload/(?P<token>[0-9a-f]{48})', $routes );
		$this->assertCount( 1, $routes['/vk-ai-connector-core/v1/diagnostics/evaluate'] );
		$this->assertCount( 1, $routes['/vk-ai-connector-core/v1/media-upload/(?P<token>[0-9a-f]{48})'] );
	}

	/**
	 * 存在する関数だけを渡すと true になる。
	 *
	 * @return void
	 */
	public function test_functions_exist_true() {
		$this->assertTrue( \VektorInc\AiConnectorCore\Core::functions_exist( array( 'wp_register_ability', 'wp_get_abilities' ) ) );
		$this->assertTrue( \VektorInc\AiConnectorCore\Core::functions_exist( array() ) );
	}

	/**
	 * 存在しない関数名が一つでも混じると false になる。
	 *
	 * @return void
	 */
	public function test_functions_exist_false() {
		$this->assertFalse( \VektorInc\AiConnectorCore\Core::functions_exist( array( 'vk_ai_connector_core_no_such_function' ) ) );
		$this->assertFalse( \VektorInc\AiConnectorCore\Core::functions_exist( array( 'wp_get_abilities', 'vk_ai_connector_core_no_such_function' ) ) );
	}

	/**
	 * テスト環境（WordPress 6.9 以上）では Abilities API が使えると判定され、フックが登録済みである。
	 *
	 * @return void
	 */
	public function test_abilities_api_available_and_hooks_registered() {
		$this->assertTrue( \VektorInc\AiConnectorCore\Core::is_abilities_api_available() );
		$this->assertNotFalse( has_action( 'plugins_loaded', array( \VektorInc\AiConnectorCore\Mcp\McpAdapter::class, 'vk_ai_connector_core_load_mcp_adapter' ) ) );
	}
}
