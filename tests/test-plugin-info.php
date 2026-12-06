<?php
/**
 * Tests for inc/core/plugin-info.php.
 *
 * @package vk-ai-connect
 */

/**
 * Plugin info tests.
 */
class PluginInfoTest extends WP_UnitTestCase {

	/**
	 * Test vk_ai_connect_get_version().
	 *
	 * @return void
	 */
	public function test_vk_ai_connect_get_version() {
		// プラグインヘッダーのバージョンを取得.
		$header = get_file_data( VK_AI_CONNECT_PATH . 'vk-ai-connect.php', array( 'Version' => 'Version' ) );

		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => 'バージョン定数が定義済みの場合 => 定数と同じ値',
				'expected'            => VK_AI_CONNECT_VERSION,
			),
			array(
				'test_condition_name' => 'プラグインヘッダーのバージョンと比べる場合 => ヘッダーと同じ値',
				'expected'            => $header['Version'],
			),
		);

		foreach ( $test_cases as $case ) {
			$this->assertSame( $case['expected'], vk_ai_connect_get_version(), $case['test_condition_name'] );
		}
	}

	/**
	 * Test vk_ai_connect_is_loaded().
	 *
	 * @return void
	 */
	public function test_vk_ai_connect_is_loaded() {
		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => 'プラグインが読み込まれている場合 => true',
				'expected'            => true,
			),
			array(
				'test_condition_name' => '関数が定義されている場合 => true',
				'expected'            => function_exists( 'vk_ai_connect_is_loaded' ),
			),
		);

		foreach ( $test_cases as $case ) {
			$actual = vk_ai_connect_is_loaded();
			$this->assertSame( $case['expected'], $actual, $case['test_condition_name'] );
		}
	}
}
