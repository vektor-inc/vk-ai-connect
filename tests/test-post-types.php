<?php
/**
 * ファイル inc/content/post-types.php のテスト.
 *
 * @package vk-ai-connector-core
 */

/**
 * 扱える投稿タイプの判定と、list-post-types のテスト.
 */
class PostTypesTest extends WP_UnitTestCase {

	use VK_AI_Connector_Core_Ability_Test_Helpers;

	/**
	 * 関数 \VektorInc\AiConnectorCore\Content\PostTypes::vk_ai_connector_core_get_allowed_post_types() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_get_allowed_post_types() {
		// 本文エディターを使わない公開の投稿タイプを用意する.
		register_post_type(
			'vkac_noeditor',
			array(
				'public'       => true,
				'show_in_rest' => true,
				'supports'     => array( 'title' ),
			)
		);
		register_post_type(
			'vkac_norest',
			array(
				'public'       => true,
				'show_in_rest' => false,
				'supports'     => array( 'title', 'editor' ),
			)
		);

		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => '投稿 => 対象',
				'post_type'           => 'post',
				'expected'            => true,
			),
			array(
				'test_condition_name' => '固定ページ => 対象',
				'post_type'           => 'page',
				'expected'            => true,
			),
			array(
				'test_condition_name' => '添付ファイル => 対象外',
				'post_type'           => 'attachment',
				'expected'            => false,
			),
			array(
				'test_condition_name' => '再利用ブロック（公開ではない）=> 対象外',
				'post_type'           => 'wp_block',
				'expected'            => false,
			),
			array(
				'test_condition_name' => '本文エディターを使わない公開タイプ => 対象外',
				'post_type'           => 'vkac_noeditor',
				'expected'            => false,
			),
			array(
				'test_condition_name' => 'REST に出ていない公開タイプ => 対象外',
				'post_type'           => 'vkac_norest',
				'expected'            => false,
			),
			array(
				'test_condition_name' => '存在しない投稿タイプ => 対象外',
				'post_type'           => 'not_exists',
				'expected'            => false,
			),
		);

		foreach ( $test_cases as $case ) {
			$this->assertSame( $case['expected'], \VektorInc\AiConnectorCore\Content\PostTypes::vk_ai_connector_core_is_allowed_post_type( $case['post_type'] ), $case['test_condition_name'] );
		}

		// フィルターで対象を絞れる.
		add_filter(
			'vk_ai_connector_core_allowed_post_types',
			static function () {
				return array( 'page', 'not_exists' );
			}
		);
		$this->assertSame( array( 'page' ), \VektorInc\AiConnectorCore\Content\PostTypes::vk_ai_connector_core_get_allowed_post_types(), 'フィルターで page だけに絞る => page のみ（実在しないものは除く）' );

		unregister_post_type( 'vkac_noeditor' );
		unregister_post_type( 'vkac_norest' );
	}

	/**
	 * 道具 list-post-types のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_list_post_types() {
		$term_ids = self::factory()->category->create_many( 3 );

		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => '投稿者 => 投稿は返るが、固定ページは作れないので返らない',
				'role'                => 'author',
				'input'               => array(),
				'expected_types'      => array( 'post' ),
			),
			array(
				'test_condition_name' => '編集者 => 投稿と固定ページ',
				'role'                => 'editor',
				'input'               => array(),
				'expected_types'      => array( 'post', 'page' ),
			),
			array(
				'test_condition_name' => '購読者 => 何も作れないのでエラー',
				'role'                => 'subscriber',
				'input'               => array(),
				'expected_types'      => 'vk_ai_connector_core_forbidden',
			),
		);

		foreach ( $test_cases as $case ) {
			$this->login_as( $case['role'] );
			$result = $this->run_ability( 'vk-ai-connector-core/list-post-types', $case['input'] );

			if ( is_string( $case['expected_types'] ) ) {
				$this->assertSame( $case['expected_types'], $this->error_code( $result ), $case['test_condition_name'] );
				continue;
			}
			$this->assertSame( $case['expected_types'], wp_list_pluck( $result['post_types'], 'name' ), $case['test_condition_name'] );
		}

		// 分類の項目が上限を超える場合は打ち切って知らせる.
		$this->login_as( 'author' );
		$limited       = $this->run_ability( 'vk-ai-connector-core/list-post-types', array( 'max_terms_per_taxonomy' => 2 ) );
		$category_info = null;
		foreach ( $limited['post_types'][0]['taxonomies'] as $taxonomy ) {
			if ( 'category' === $taxonomy['name'] ) {
				$category_info = $taxonomy;
			}
		}
		$this->assertCount( 2, $category_info['terms'], '上限 2 => 2 件だけ返る' );
		$this->assertTrue( $category_info['truncated'], '上限を超える => truncated が true' );
		$this->assertGreaterThanOrEqual( 3, $category_info['total_terms'], '全体の件数 => 3 件以上' );
		$this->assertContains( $category_info['terms'][0]['id'], array_merge( $term_ids, array( 1 ) ), '項目の ID => 実在する ID' );
	}
}
