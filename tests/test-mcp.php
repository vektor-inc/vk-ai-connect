<?php
/**
 * ファイル inc/mcp/ のテスト.
 *
 * @package vk-ai-connector-core
 */

/**
 * MCP Adapter の読み込みと、サイト情報を返す道具のテスト.
 */
class McpTest extends WP_UnitTestCase {

	/**
	 * 関数 \VektorInc\AiConnectorCore\Mcp\McpAdapter::vk_ai_connector_core_get_autoload_path() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_get_autoload_path() {
		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => '既定の場合 => プラグイン直下の vendor/autoload_packages.php',
				'expected'            => \VektorInc\AiConnectorCore\Core::root_path() . 'vendor/autoload_packages.php',
			),
		);

		foreach ( $test_cases as $case ) {
			$this->assertSame( $case['expected'], \VektorInc\AiConnectorCore\Mcp\McpAdapter::vk_ai_connector_core_get_autoload_path(), $case['test_condition_name'] );
		}
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\Mcp\McpAdapter::vk_ai_connector_core_load_mcp_adapter() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_load_mcp_adapter() {
		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => 'クラスが読み込める場合 => 存在しないパスでも true',
				'autoload_path'       => \VektorInc\AiConnectorCore\Core::root_path() . 'vendor/not-exists/autoload_packages.php',
				'expected'            => true,
			),
			array(
				'test_condition_name' => 'vendor/autoload_packages.php がある場合 => true',
				'autoload_path'       => '',
				'expected'            => true,
			),
		);

		foreach ( $test_cases as $case ) {
			$this->assertSame( $case['expected'], \VektorInc\AiConnectorCore\Mcp\McpAdapter::vk_ai_connector_core_load_mcp_adapter( $case['autoload_path'] ), $case['test_condition_name'] );
		}
	}

	/**
	 * MCP の窓口（MCP サーバー）を開く仕組みがプラグインから読み込まれていることのテスト.
	 *
	 * @return void
	 */
	public function test_mcp_adapter_is_loaded() {
		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => 'MCP Adapter のクラス => 読み込まれている',
				'actual'              => class_exists( '\WP\MCP\Core\McpAdapter' ),
				'expected'            => true,
			),
			array(
				'test_condition_name' => 'plugins_loaded への登録 => 登録されている',
				'actual'              => false !== has_action( 'plugins_loaded', array( \VektorInc\AiConnectorCore\Mcp\McpAdapter::class, 'vk_ai_connector_core_load_mcp_adapter' ) ),
				'expected'            => true,
			),
		);

		foreach ( $test_cases as $case ) {
			$this->assertSame( $case['expected'], $case['actual'], $case['test_condition_name'] );
		}
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\Mcp\SiteInfoAbility::vk_ai_connector_core_get_site_info() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_get_site_info() {
		// サイト名を固定する.
		update_option( 'blogname', 'Test Site Name' );

		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => 'サイト名と WordPress のバージョン => 現在の値',
				'expected'            => array(
					'name'       => 'Test Site Name',
					'wp_version' => get_bloginfo( 'version' ),
				),
			),
		);

		foreach ( $test_cases as $case ) {
			$this->assertSame( $case['expected'], \VektorInc\AiConnectorCore\Mcp\SiteInfoAbility::vk_ai_connector_core_get_site_info(), $case['test_condition_name'] );
		}
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\Mcp\SiteInfoAbility::vk_ai_connector_core_can_get_site_info() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_can_get_site_info() {
		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => 'ログインしていない場合 => false',
				'role'                => '',
				'expected'            => false,
			),
			array(
				'test_condition_name' => '購読者の場合 => true',
				'role'                => 'subscriber',
				'expected'            => true,
			),
			array(
				'test_condition_name' => '管理者の場合 => true',
				'role'                => 'administrator',
				'expected'            => true,
			),
		);

		foreach ( $test_cases as $case ) {
			// ロールに合わせてユーザーを切り替える.
			if ( '' === $case['role'] ) {
				wp_set_current_user( 0 );
			} else {
				wp_set_current_user( self::factory()->user->create( array( 'role' => $case['role'] ) ) );
			}
			$this->assertSame( $case['expected'], \VektorInc\AiConnectorCore\Mcp\SiteInfoAbility::vk_ai_connector_core_can_get_site_info(), $case['test_condition_name'] );
		}
	}

	/**
	 * 道具とカテゴリが Abilities API に登録され、MCP に公開されていることのテスト.
	 *
	 * @return void
	 */
	public function test_site_info_ability_is_registered() {
		$ability = wp_get_ability( \VektorInc\AiConnectorCore\Mcp\SiteInfoAbility::VK_AI_CONNECTOR_CORE_SITE_INFO_ABILITY );
		$meta    = $ability ? $ability->get_meta() : array();

		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => '道具の登録 => 登録されている',
				'actual'              => null !== $ability,
				'expected'            => true,
			),
			array(
				'test_condition_name' => 'カテゴリの登録 => 登録されている',
				'actual'              => wp_has_ability_category( \VektorInc\AiConnectorCore\Mcp\AbilityCategory::VK_AI_CONNECTOR_CORE_ABILITY_CATEGORY ),
				'expected'            => true,
			),
			array(
				'test_condition_name' => 'meta.mcp.public => true',
				'actual'              => isset( $meta['mcp']['public'] ) ? $meta['mcp']['public'] : null,
				'expected'            => true,
			),
			array(
				'test_condition_name' => '読み取り専用の宣言 => true',
				'actual'              => isset( $meta['annotations']['readonly'] ) ? $meta['annotations']['readonly'] : null,
				'expected'            => true,
			),
		);

		foreach ( $test_cases as $case ) {
			$this->assertSame( $case['expected'], $case['actual'], $case['test_condition_name'] );
		}
	}

	/**
	 * 登録された道具の実行結果と権限チェックのテスト.
	 *
	 * @return void
	 */
	public function test_site_info_ability_execute() {
		update_option( 'blogname', 'Test Site Name' );
		$ability = wp_get_ability( \VektorInc\AiConnectorCore\Mcp\SiteInfoAbility::VK_AI_CONNECTOR_CORE_SITE_INFO_ABILITY );

		// ログインしていない場合は実行できない.
		wp_set_current_user( 0 );
		$not_logged_in = $ability->execute();

		// 購読者は実行できる.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$subscriber = $ability->execute();

		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => 'ログインしていない場合 => エラー',
				'actual'              => is_wp_error( $not_logged_in ),
				'expected'            => true,
			),
			array(
				'test_condition_name' => '購読者の場合 => サイト名と WordPress のバージョン',
				'actual'              => $subscriber,
				'expected'            => array(
					'name'       => 'Test Site Name',
					'wp_version' => get_bloginfo( 'version' ),
				),
			),
		);

		foreach ( $test_cases as $case ) {
			$this->assertSame( $case['expected'], $case['actual'], $case['test_condition_name'] );
		}
	}
}
