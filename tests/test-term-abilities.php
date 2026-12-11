<?php
/**
 * 分類項目の道具と削除の歯止めのテスト.
 *
 * @package vk-ai-connector-core
 */

use VektorInc\AiConnectorCore\Content\TermAbilities;
use VektorInc\AiConnectorCore\Permissions\AiPermissions;

/**
 * 公開された道具を通じて項目を操作する.
 */
class TermAbilitiesTest extends WP_UnitTestCase {
	use VK_AI_Connector_Core_Ability_Test_Helpers;

	/**
	 * 分類ごとの作成・編集・削除と登録情報を検査する.
	 *
	 * @return void
	 */
	public function test_register_and_operations() {
		$this->login_as( 'administrator' );
		register_taxonomy(
			'vkac_tree',
			'post',
			array(
				'show_in_rest' => true,
				'hierarchical' => true,
			)
		);
		register_taxonomy( 'vkac_flat', 'post', array( 'show_in_rest' => true ) );
		try {
			foreach ( array( 'category', 'post_tag', 'vkac_tree', 'vkac_flat' ) as $taxonomy ) {
				$this->assertContains( $taxonomy, TermAbilities::allowed_taxonomies() );
				$created = $this->run_ability(
					'vk-ai-connector-core/create-term',
					array(
						'taxonomy'    => $taxonomy,
						'name'        => 'New term',
						'description' => 'Original',
						'slug'        => 'original',
					)
				);
				$this->assertTrue( $created['created'], $taxonomy );
				$updated = $this->run_ability(
					'vk-ai-connector-core/update-term',
					array(
						'taxonomy' => $taxonomy,
						'id'       => $created['id'],
						'name'     => 'Changed',
					)
				);
				$this->assertSame( 'Changed', $updated['name'] );
				$this->assertSame( 'Original', $updated['description'] );
				$this->assertSame( 'original', $updated['slug'] );
				$deleted = $this->run_ability(
					'vk-ai-connector-core/delete-term',
					array(
						'taxonomy' => $taxonomy,
						'id'       => $created['id'],
					)
				);
				$this->assertTrue( $deleted['deleted'] );
				$this->assertNull( term_exists( $created['id'], $taxonomy ) );
			}
			foreach ( array(
				'create' => false,
				'update' => true,
				'delete' => true,
			) as $operation => $destructive ) {
				$ability = wp_get_ability( 'vk-ai-connector-core/' . $operation . '-term' );
				$this->assertTrue( $ability->get_meta()['mcp']['public'] );
				$this->assertFalse( $ability->get_meta()['annotations']['readonly'] );
				$this->assertSame( $destructive, $ability->get_meta()['annotations']['destructive'] );
				$this->assertFalse( $ability->get_input_schema()['additionalProperties'] );
			}
		} finally {
			unregister_taxonomy( 'vkac_tree' );
			unregister_taxonomy( 'vkac_flat' );
		}
	}

	/**
	 * ロール別の WordPress 権限と AI 許可を検査する.
	 *
	 * @return void
	 */
	public function test_can_operate() {
		$category = self::factory()->category->create();
		$tag      = self::factory()->term->create( array( 'taxonomy' => 'post_tag' ) );
		$cases    = array(
			array(
				'role'     => 'administrator',
				'category' => true,
				'tag'      => true,
				'edit'     => true,
			),
			array(
				'role'     => 'editor',
				'category' => true,
				'tag'      => true,
				'edit'     => true,
			),
			array(
				'role'     => 'author',
				'category' => false,
				'tag'      => true,
				'edit'     => false,
			),
			array(
				'role'     => 'contributor',
				'category' => false,
				'tag'      => true,
				'edit'     => false,
			),
			array(
				'role'     => 'subscriber',
				'category' => false,
				'tag'      => false,
				'edit'     => false,
			),
			array(
				'role'     => '',
				'category' => false,
				'tag'      => false,
				'edit'     => false,
			),
		);
		foreach ( $cases as $case ) {
			$this->login_as( $case['role'] );
			foreach ( array(
				'category' => $category,
				'post_tag' => $tag,
			) as $taxonomy => $id ) {
				$input = array(
					'taxonomy' => $taxonomy,
					'id'       => $id,
				);
				$this->assertSame( 'category' === $taxonomy ? $case['category'] : $case['tag'], TermAbilities::can_operate( $input, 'create' ) === true, $case['role'] . $taxonomy );
				foreach ( array( 'update', 'delete' ) as $operation ) {
					$this->assertSame( $case['edit'], TermAbilities::can_operate( $input, $operation ) === true, $case['role'] . $operation );
				}
			}
		}
		$user_id = $this->login_as( 'administrator' );
		AiPermissions::save( $user_id, 'select', array() );
		foreach ( array( 'create', 'update', 'delete' ) as $operation ) {
			$input = array(
				'taxonomy' => 'category',
				'id'       => $category,
				'name'     => 'Blocked',
			);
			$this->assertSame( 'vk_ai_connector_core_ai_operation_denied', $this->error_code( $this->run_ability( 'vk-ai-connector-core/' . $operation . '-term', $input ) ) );
		}
		$this->assertNotSame( 'Blocked', get_term( $category )->name );
		$this->assertSame( 'term_write', AiPermissions::item_for_ability( 'vk-ai-connector-core/create-term', array() ) );
		$this->assertSame( 'term_write', AiPermissions::item_for_ability( 'vk-ai-connector-core/update-term', array() ) );
		$this->assertSame( 'term_delete', AiPermissions::item_for_ability( 'vk-ai-connector-core/delete-term', array() ) );
		$this->assertFalse( AiPermissions::allows( $user_id, 'term_delete' ) );
		AiPermissions::save( $user_id, 'all', array() );
		$this->assertTrue( AiPermissions::allows( $user_id, 'term_delete' ) );
	}

	/**
	 * カスタム権限が標準 REST API と同じ判定になることを検査する.
	 *
	 * @return void
	 */
	public function test_can_operate_custom_capabilities() {
		$this->login_as( 'subscriber' );
		$user = wp_get_current_user();
		foreach ( array(
			'vkac_caps_tree' => true,
			'vkac_caps_flat' => false,
		) as $taxonomy => $hierarchical ) {
			register_taxonomy(
				$taxonomy,
				'post',
				array(
					'show_in_rest' => true,
					'hierarchical' => $hierarchical,
					'capabilities' => array(
						'assign_terms' => 'vkac_assign',
						'edit_terms'   => 'vkac_edit',
						'delete_terms' => 'vkac_delete',
					),
				)
			);
			$id            = self::factory()->term->create( array( 'taxonomy' => $taxonomy ) );
			$input         = array(
				'taxonomy' => $taxonomy,
				'id'       => $id,
				'name'     => 'Custom permissions',
			);
			$controller    = new WP_REST_Terms_Controller( $taxonomy );
			$request       = new WP_REST_Request();
			$request['id'] = $id;
			try {
				foreach ( array( array(), array( 'vkac_assign' ), array( 'vkac_edit' ), array( 'vkac_delete' ) ) as $caps ) {
					foreach ( array( 'vkac_assign', 'vkac_edit', 'vkac_delete' ) as $cap ) {
						$user->remove_cap( $cap );
					}
					foreach ( $caps as $cap ) {
						$user->add_cap( $cap );
					}
					foreach ( array( 'create', 'update', 'delete' ) as $operation ) {
						$method   = $operation . '_item_permissions_check';
						$expected = $controller->$method( $request ) === true;
						$this->assertSame( $expected, TermAbilities::can_operate( $input, $operation ) === true, $taxonomy . $operation . implode( ',', $caps ) );
					}
				}
			} finally {
				unregister_taxonomy( $taxonomy );
				foreach ( array( 'vkac_assign', 'vkac_edit', 'vkac_delete' ) as $cap ) {
					$user->remove_cap( $cap );
				}
			}
		}
	}

	/**
	 * 非公開分類と対象外の投稿タイプに属する分類を拒否する.
	 *
	 * @return void
	 */
	public function test_allowed_taxonomies() {
		$this->login_as( 'administrator' );
		register_taxonomy( 'vkac_hidden', 'post', array( 'show_in_rest' => false ) );
		register_taxonomy( 'vkac_internal', 'attachment', array( 'show_in_rest' => true ) );
		try {
			foreach ( array( 'vkac_hidden', 'vkac_internal', 'missing' ) as $taxonomy ) {
				$result = $this->run_ability(
					'vk-ai-connector-core/create-term',
					array(
						'taxonomy' => $taxonomy,
						'name'     => 'No',
					)
				);
				$this->assertSame( 'vk_ai_connector_core_invalid_taxonomy', $this->error_code( $result ) );
				$this->assertStringContainsString( 'category', $result->get_error_message() );
				$this->assertNotContains( $taxonomy, TermAbilities::allowed_taxonomies() );
			}
		} finally {
			unregister_taxonomy( 'vkac_hidden' );
			unregister_taxonomy( 'vkac_internal' );
		}
	}

	/**
	 * 保存時の名前と同じ条件で重複を返し、引用符なども保つ.
	 *
	 * @return void
	 */
	public function test_create_term() {
		$this->login_as( 'administrator' );
		$parent = self::factory()->category->create();
		foreach ( array( 'Cafe', 'Café', 'A & B', 'A "quote" and \\ path', "A person's term" ) as $name ) {
			$input   = array(
				'taxonomy'    => 'category',
				'name'        => $name,
				'description' => "A person's \\ description",
				'parent'      => $parent,
			);
			$created = $this->run_ability( 'vk-ai-connector-core/create-term', $input );
			$this->assertTrue( $created['created'] );
			$this->assertSame( $name, html_entity_decode( $created['name'], ENT_QUOTES, 'UTF-8' ) );
			$this->assertSame( $input['description'], $created['description'] );
			$input['slug'] = 'different-slug';
			$existing      = $this->run_ability( 'vk-ai-connector-core/create-term', $input );
			$this->assertFalse( $existing['created'] );
			$this->assertSame( $created['id'], $existing['id'] );
			$input['parent'] = 0;
			$input['slug']   = 'root-' . $created['id'];
			$root            = $this->run_ability( 'vk-ai-connector-core/create-term', $input );
			$this->assertTrue( $root['created'] );
			$this->assertNotSame( $created['id'], $root['id'] );
		}
	}

	/**
	 * 親の分類と循環、空の更新、割り当ての維持を検査する.
	 *
	 * @return void
	 */
	public function test_update_term() {
		$this->login_as( 'administrator' );
		$parent = self::factory()->category->create();
		$child  = self::factory()->category->create( array( 'parent' => $parent ) );
		$leaf   = self::factory()->category->create( array( 'parent' => $child ) );
		$tag    = self::factory()->term->create( array( 'taxonomy' => 'post_tag' ) );
		$post   = self::factory()->post->create();
		wp_set_object_terms( $post, array( $parent ), 'category' );
		foreach ( array( $parent, $child, $leaf, $tag, 999999 ) as $invalid_parent ) {
			$input = array(
				'taxonomy' => 'category',
				'id'       => $parent,
				'parent'   => $invalid_parent,
				'name'     => 'Should not change',
			);
			$this->assertSame( 'vk_ai_connector_core_invalid_parent', $this->error_code( $this->run_ability( 'vk-ai-connector-core/update-term', $input ) ) );
			$this->assertSame( 0, get_term( $parent )->parent );
			$this->assertNotSame( 'Should not change', get_term( $parent )->name );
		}
		foreach ( array(
			array(
				'taxonomy' => 'category',
				'name'     => 'Bad parent',
				'parent'   => $tag,
			),
			array(
				'taxonomy' => 'post_tag',
				'name'     => 'Bad hierarchy',
				'parent'   => 0,
			),
		) as $input ) {
			$this->assertSame( 'vk_ai_connector_core_invalid_parent', $this->error_code( $this->run_ability( 'vk-ai-connector-core/create-term', $input ) ) );
		}
		$this->assertSame(
			'vk_ai_connector_core_no_term_changes',
			$this->error_code(
				$this->run_ability(
					'vk-ai-connector-core/update-term',
					array(
						'taxonomy' => 'category',
						'id'       => $parent,
					)
				)
			)
		);
		$changed = $this->run_ability(
			'vk-ai-connector-core/update-term',
			array(
				'taxonomy'    => 'category',
				'id'          => $parent,
				'name'        => "New \\ person's name",
				'description' => "New \\ person's description",
			)
		);
		$this->assertSame( "New \\ person's name", $changed['name'] );
		$this->assertSame( "New \\ person's description", $changed['description'] );
		$this->assertSame( array( $parent ), wp_get_object_terms( $post, 'category', array( 'fields' => 'ids' ) ) );
		$moved = $this->run_ability(
			'vk-ai-connector-core/update-term',
			array(
				'taxonomy' => 'category',
				'id'       => $leaf,
				'parent'   => $parent,
			)
		);
		$this->assertSame( $parent, $moved['parent'] );
		$root = $this->run_ability(
			'vk-ai-connector-core/update-term',
			array(
				'taxonomy' => 'category',
				'id'       => $leaf,
				'parent'   => 0,
			)
		);
		$this->assertSame( 0, $root['parent'] );
		$list = $this->run_ability( 'vk-ai-connector-core/list-post-types', array() );
		foreach ( $list['post_types'] as $type ) {
			foreach ( $type['taxonomies'] as $taxonomy ) {
				foreach ( $taxonomy['terms'] as $term ) {
					$this->assertArrayHasKey( 'parent', $term );
					if ( $term['id'] === $child ) {
						$this->assertSame( $parent, $term['parent'] );
					}
				}
			}
		}
	}

	/**
	 * 非公開状態を含む直接の割り当てを数えて確認を要求する.
	 *
	 * @return void
	 */
	public function test_delete_term() {
		$this->login_as( 'administrator' );
		foreach ( array( 'draft', 'pending', 'future', 'private', 'publish', 'trash', 'vkac_custom' ) as $status ) {
			$id   = self::factory()->category->create();
			$post = self::factory()->post->create(
				array(
					'post_status' => $status,
					'post_date'   => 'future' === $status ? gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) : '2020-01-01 00:00:00',
				)
			);
			wp_set_object_terms( $post, array( $id ), 'category' );
			$input  = array(
				'taxonomy' => 'category',
				'id'       => $id,
			);
			$result = $this->run_ability( 'vk-ai-connector-core/delete-term', $input );
			$this->assertSame( 'vk_ai_connector_core_term_confirmation_required', $this->error_code( $result ), $status );
			$this->assertSame( 1, $result->get_error_data()['post_count'] );
			// 文字列の false でも削除せず、人の確認を要求する.
			$input['confirmed'] = 'false';
			$result             = $this->run_ability( 'vk-ai-connector-core/delete-term', $input );
			$this->assertSame( 'vk_ai_connector_core_term_confirmation_required', $this->error_code( $result ), $status );
			$this->assertInstanceOf( WP_Term::class, get_term( $id, 'category' ) );
			$input['confirmed'] = true;
			$this->assertTrue( $this->run_ability( 'vk-ai-connector-core/delete-term', $input )['deleted'] );
			$this->assertNotNull( get_post( $post ) );
			$this->assertSame( $status, get_post_status( $post ) );
		}
	}

	/**
	 * 子だけ、使用中かつ子あり、フィルターで隠れた記事を検査する.
	 *
	 * @return void
	 */
	public function test_delete_term_children_and_filters() {
		$this->login_as( 'administrator' );
		$grandparent = self::factory()->category->create();
		$id          = self::factory()->category->create( array( 'parent' => $grandparent ) );
		$child       = self::factory()->category->create( array( 'parent' => $id ) );
		$post        = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		wp_set_object_terms( $post, array( $child ), 'category' );
		$input  = array(
			'taxonomy' => 'category',
			'id'       => $id,
		);
		$result = $this->run_ability( 'vk-ai-connector-core/delete-term', $input );
		$this->assertSame( 0, $result->get_error_data()['post_count'] );
		$this->assertSame( 1, $result->get_error_data()['child_count'] );
		wp_set_object_terms( $post, array( $id, $child ), 'category' );
		add_filter( 'posts_pre_query', '__return_empty_array' );
		try {
			$result = $this->run_ability( 'vk-ai-connector-core/delete-term', $input );
			$this->assertSame( 1, $result->get_error_data()['post_count'] );
			$this->assertSame( 1, $result->get_error_data()['child_count'] );
			$this->assertSame( $grandparent, $result->get_error_data()['new_parent'] );
			$this->assertStringContainsString( 'move up one level', $result->get_error_message() );
		} finally {
			remove_filter( 'posts_pre_query', '__return_empty_array' );
		}
		$input['confirmed'] = true;
		$result             = $this->run_ability( 'vk-ai-connector-core/delete-term', $input );
		$this->assertTrue( $result['deleted'] );
		$this->assertSame( $grandparent, get_term( $child )->parent );
		$this->assertNotNull( get_post( $post ) );
		$this->assertContains( $child, wp_get_object_terms( $post, 'category', array( 'fields' => 'ids' ) ) );
	}

	/**
	 * 自動下書きとリビジョンを数えず、既定項目は確認後も保護する.
	 *
	 * @return void
	 */
	public function test_delete_term_defaults_and_exclusions() {
		$this->login_as( 'administrator' );
		$id = self::factory()->category->create();
		foreach ( array(
			array( 'post_status' => 'auto-draft' ),
			array(
				'post_type'   => 'revision',
				'post_status' => 'inherit',
			),
		) as $args ) {
			$post = self::factory()->post->create( $args );
			wp_set_object_terms( $post, array( $id ), 'category' );
		}
		$this->assertTrue(
			$this->run_ability(
				'vk-ai-connector-core/delete-term',
				array(
					'taxonomy' => 'category',
					'id'       => $id,
				)
			)['deleted']
		);
		$default = (int) get_option( 'default_category' );
		$this->assertWPError(
			$this->run_ability(
				'vk-ai-connector-core/delete-term',
				array(
					'taxonomy'  => 'category',
					'id'        => $default,
					'confirmed' => true,
				)
			)
		);
		$this->assertNotNull( get_term( $default ) );
		$this->assertSame(
			'vk_ai_connector_core_default_term',
			$this->error_code(
				TermAbilities::delete_term(
					array(
						'taxonomy'  => 'category',
						'id'        => $default,
						'confirmed' => true,
					)
				)
			)
		);
		$this->assertSame(
			'vk_ai_connector_core_default_term',
			$this->error_code(
				$this->run_ability(
					'vk-ai-connector-core/delete-term',
					array(
						'taxonomy' => 'category',
						'id'       => $default,
					)
				)
			)
		);
		register_taxonomy( 'vkac_default', 'post', array( 'show_in_rest' => true ) );
		$id = self::factory()->term->create( array( 'taxonomy' => 'vkac_default' ) );
		update_option( 'default_term_vkac_default', $id );
		try {
			$this->assertWPError(
				$this->run_ability(
					'vk-ai-connector-core/delete-term',
					array(
						'taxonomy'  => 'vkac_default',
						'id'        => $id,
						'confirmed' => true,
					)
				)
			);
			$this->assertNotNull( get_term( $id ) );
		} finally {
			delete_option( 'default_term_vkac_default' );
			unregister_taxonomy( 'vkac_default' );
		}
	}
}
