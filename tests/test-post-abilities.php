<?php
/**
 * ファイル inc/content/post-abilities.php のテスト.
 *
 * @package vk-ai-connect
 */

/**
 * 記事の取得・下書きの作成・記事の書き換え（get-post・create-draft・update-post）のテスト.
 */
class PostAbilitiesTest extends WP_UnitTestCase {

	use VK_AI_Connect_Ability_Test_Helpers;

	/**
	 * 道具 get-post のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connect_get_post() {
		$owner_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$post_id  = self::factory()->post->create(
			array(
				'post_author'  => $owner_id,
				'post_title'   => 'Owner Post',
				'post_content' => '<!-- wp:paragraph --><p>Hello</p><!-- /wp:paragraph -->',
				'post_status'  => 'publish',
			)
		);
		$page_id  = self::factory()->post->create( array( 'post_type' => 'wp_block' ) );

		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => '自分の記事を投稿者が取得 => 取得できる',
				'role'                => '',
				'user_id'             => $owner_id,
				'id'                  => $post_id,
				'expected'            => '',
			),
			array(
				'test_condition_name' => '他人の記事を投稿者が取得 => 記事なしと同じエラー',
				'role'                => 'author',
				'user_id'             => 0,
				'id'                  => $post_id,
				'expected'            => 'vk_ai_connect_post_not_editable',
			),
			array(
				'test_condition_name' => '他人の記事を編集者が取得 => 取得できる',
				'role'                => 'editor',
				'user_id'             => 0,
				'id'                  => $post_id,
				'expected'            => '',
			),
			array(
				'test_condition_name' => '購読者が取得 => エラー',
				'role'                => 'subscriber',
				'user_id'             => 0,
				'id'                  => $post_id,
				'expected'            => 'vk_ai_connect_post_not_editable',
			),
			array(
				'test_condition_name' => '存在しない ID => 権限なしと同じエラー',
				'role'                => 'editor',
				'user_id'             => 0,
				'id'                  => 99999999,
				'expected'            => 'vk_ai_connect_post_not_editable',
			),
			array(
				'test_condition_name' => '対象外の投稿タイプの記事 => エラー',
				'role'                => 'administrator',
				'user_id'             => 0,
				'id'                  => $page_id,
				'expected'            => 'vk_ai_connect_post_not_editable',
			),
		);

		foreach ( $test_cases as $case ) {
			if ( $case['user_id'] ) {
				wp_set_current_user( $case['user_id'] );
			} else {
				$this->login_as( $case['role'] );
			}
			$result = $this->run_ability( 'vk-ai-connect/get-post', array( 'id' => $case['id'] ) );
			$this->assertSame( $case['expected'], $this->error_code( $result ), $case['test_condition_name'] );
		}

		// 取得できた場合の内容.
		wp_set_current_user( $owner_id );
		$result = $this->run_ability( 'vk-ai-connect/get-post', array( 'id' => $post_id ) );
		$this->assertSame( 'Owner Post', $result['title'], 'タイトル' );
		$this->assertSame( '<!-- wp:paragraph --><p>Hello</p><!-- /wp:paragraph -->', $result['content'], '本文 => ブロックの保存形式のまま' );
		$this->assertSame( 'publish', $result['status'], '状態' );
		$this->assertNotSame( '', $result['edit_url'], '編集画面 URL' );
		$this->assertNotSame( '', $result['preview_url'], 'プレビュー URL' );
	}

	/**
	 * 道具 create-draft のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connect_create_draft() {
		$category_id = self::factory()->category->create( array( 'name' => 'News' ) );
		$image_id    = $this->create_attachment( 'image/png' );
		$pdf_id      = $this->create_attachment( 'application/pdf' );

		// 割り当て権限が管理者だけの分類と、アイキャッチ非対応の投稿タイプを用意する.
		register_taxonomy(
			'vkac_secret',
			'post',
			array(
				'show_in_rest' => true,
				'capabilities' => array( 'assign_terms' => 'manage_options' ),
			)
		);
		$secret_id = self::factory()->term->create( array( 'taxonomy' => 'vkac_secret' ) );
		register_post_type(
			'vkac_nothumb',
			array(
				'public'       => true,
				'show_in_rest' => true,
				'supports'     => array( 'title', 'editor' ),
			)
		);

		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => '投稿者が投稿を作る => 下書きができる',
				'role'                => 'author',
				'input'               => array( 'title' => 'T1' ),
				'expected'            => '',
				'expected_status'     => 'draft',
			),
			array(
				'test_condition_name' => '寄稿者が投稿を作る => 下書きができる',
				'role'                => 'contributor',
				'input'               => array( 'title' => 'T2' ),
				'expected'            => '',
				'expected_status'     => 'draft',
			),
			array(
				'test_condition_name' => '編集者が固定ページを作る => 下書きができる',
				'role'                => 'editor',
				'input'               => array(
					'title'     => 'P1',
					'post_type' => 'page',
				),
				'expected'            => '',
				'expected_status'     => 'draft',
			),
			array(
				'test_condition_name' => '分類・抜粋・スラッグ・アイキャッチ付き => 下書きができる',
				'role'                => 'author',
				'input'               => array(
					'title'          => 'T3',
					'excerpt'        => 'ex',
					'slug'           => 'my-slug',
					'terms'          => array( 'category' => array( $category_id ) ),
					'featured_media' => $image_id,
				),
				'expected'            => '',
				'expected_status'     => 'draft',
			),
			array(
				'test_condition_name' => '購読者が作る => 権限エラー',
				'role'                => 'subscriber',
				'input'               => array( 'title' => 'T4' ),
				'expected'            => 'vk_ai_connect_forbidden',
				'expected_status'     => '',
			),
			array(
				'test_condition_name' => '投稿者が固定ページを作る => 権限エラー',
				'role'                => 'author',
				'input'               => array(
					'title'     => 'P2',
					'post_type' => 'page',
				),
				'expected'            => 'vk_ai_connect_forbidden',
				'expected_status'     => '',
			),
			array(
				'test_condition_name' => '対象外の投稿タイプ => エラー',
				'role'                => 'administrator',
				'input'               => array(
					'title'     => 'X',
					'post_type' => 'wp_block',
				),
				'expected'            => 'vk_ai_connect_invalid_post_type',
				'expected_status'     => '',
			),
			array(
				'test_condition_name' => 'status を入力に入れる => スキーマで拒否',
				'role'                => 'administrator',
				'input'               => array(
					'title'  => 'X',
					'status' => 'publish',
				),
				'expected'            => 'ability_invalid_input',
				'expected_status'     => '',
			),
			array(
				'test_condition_name' => '存在しない分類の項目 => 作らずに断る',
				'role'                => 'author',
				'input'               => array(
					'title' => 'X',
					'terms' => array( 'category' => array( 99999999 ) ),
				),
				'expected'            => 'vk_ai_connect_term_not_found',
				'expected_status'     => '',
			),
			array(
				'test_condition_name' => '割り当て権限が無い分類 => 断る',
				'role'                => 'author',
				'input'               => array(
					'title' => 'X',
					'terms' => array( 'vkac_secret' => array( $secret_id ) ),
				),
				'expected'            => 'vk_ai_connect_cannot_assign_terms',
				'expected_status'     => '',
			),
			array(
				'test_condition_name' => '投稿タイプで使えない分類 => 断る',
				'role'                => 'editor',
				'input'               => array(
					'title'     => 'X',
					'post_type' => 'page',
					'terms'     => array( 'category' => array( $category_id ) ),
				),
				'expected'            => 'vk_ai_connect_invalid_taxonomy',
				'expected_status'     => '',
			),
			array(
				'test_condition_name' => '画像でない添付ファイルをアイキャッチに => 断る',
				'role'                => 'author',
				'input'               => array(
					'title'          => 'X',
					'featured_media' => $pdf_id,
				),
				'expected'            => 'vk_ai_connect_invalid_featured_media',
				'expected_status'     => '',
			),
			array(
				'test_condition_name' => '存在しない ID をアイキャッチに => 断る',
				'role'                => 'author',
				'input'               => array(
					'title'          => 'X',
					'featured_media' => 99999999,
				),
				'expected'            => 'vk_ai_connect_invalid_featured_media',
				'expected_status'     => '',
			),
			array(
				'test_condition_name' => 'アイキャッチ非対応の投稿タイプ => 断る',
				'role'                => 'administrator',
				'input'               => array(
					'title'          => 'X',
					'post_type'      => 'vkac_nothumb',
					'featured_media' => $image_id,
				),
				'expected'            => 'vk_ai_connect_featured_image_unsupported',
				'expected_status'     => '',
			),
		);

		foreach ( $test_cases as $case ) {
			$this->login_as( $case['role'] );
			$result = $this->run_ability( 'vk-ai-connect/create-draft', $case['input'] );
			$this->assertSame( $case['expected'], $this->error_code( $result ), $case['test_condition_name'] );

			// 成功した場合は、保存された状態も確かめる.
			if ( '' === $case['expected'] ) {
				$this->assertSame( $case['expected_status'], get_post_status( $result['id'] ), $case['test_condition_name'] . ' : DB の状態' );
				$this->assertSame( $case['expected_status'], $result['status'], $case['test_condition_name'] . ' : 戻り値の状態' );
				$this->assertNotSame( '', $result['edit_url'], $case['test_condition_name'] . ' : 編集画面 URL' );
				$this->assertNotSame( '', $result['preview_url'], $case['test_condition_name'] . ' : プレビュー URL' );
			}
		}

		// 項目が正しく保存されている.
		$this->login_as( 'author' );
		$result = $this->run_ability(
			'vk-ai-connect/create-draft',
			array(
				'title'          => 'Full',
				'excerpt'        => 'ex',
				'slug'           => 'my-slug-full',
				'terms'          => array( 'category' => array( $category_id ) ),
				'featured_media' => $image_id,
			)
		);
		$saved  = get_post( $result['id'] );
		$this->assertSame( 'ex', $saved->post_excerpt, '抜粋' );
		$this->assertSame( 'my-slug-full', $saved->post_name, 'スラッグ' );
		$this->assertSame( array( $category_id ), wp_get_object_terms( $saved->ID, 'category', array( 'fields' => 'ids' ) ), '分類' );
		$this->assertSame( $image_id, (int) get_post_thumbnail_id( $saved->ID ), 'アイキャッチ' );
		$this->assertSame( get_current_user_id(), (int) $saved->post_author, '作成者 => つないだユーザー' );

		unregister_taxonomy( 'vkac_secret' );
		unregister_post_type( 'vkac_nothumb' );
	}

	/**
	 * 本文の保存（kses とバックスラッシュ）のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connect_build_postarr() {
		$backslash_content = '<!-- wp:paragraph --><p>C:\\path\\to\\file \\u003c</p><!-- /wp:paragraph -->';

		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => '投稿者が script を含む本文を送る => script が除かれる',
				'role'                => 'author',
				'content'             => '<p>Hi</p><script>alert(1)</script>',
				'expected'            => '<p>Hi</p>alert(1)',
			),
			array(
				'test_condition_name' => 'バックスラッシュを含む本文 => そのまま保存される',
				'role'                => 'author',
				'content'             => $backslash_content,
				'expected'            => $backslash_content,
			),
			array(
				'test_condition_name' => '管理者がバックスラッシュを含む本文を送る => そのまま保存される',
				'role'                => 'administrator',
				'content'             => $backslash_content,
				'expected'            => $backslash_content,
			),
		);

		foreach ( $test_cases as $case ) {
			$this->login_as( $case['role'] );
			$result = $this->run_ability(
				'vk-ai-connect/create-draft',
				array(
					'title'   => 'Body test',
					'content' => $case['content'],
				)
			);
			$this->assertSame( $case['expected'], get_post( $result['id'] )->post_content, $case['test_condition_name'] );
		}

		// 関数そのもの: 指定した項目だけが入る.
		$this->assertSame(
			array( 'post_title' => 'Only title' ),
			vk_ai_connect_build_postarr(
				array(
					'id'    => 5,
					'title' => 'Only title',
				)
			),
			'タイトルだけ指定 => タイトルだけ入る'
		);
	}

	/**
	 * 道具 update-post のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connect_update_post() {
		$category_a = self::factory()->category->create( array( 'name' => 'A' ) );
		$category_b = self::factory()->category->create( array( 'name' => 'B' ) );
		$image_id   = $this->create_attachment( 'image/png' );
		$owner_id   = self::factory()->user->create( array( 'role' => 'author' ) );

		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => '投稿者が自分の下書きを書き換える => 下書きのまま',
				'role'                => 'author',
				'owner'               => 'self',
				'status'              => 'draft',
				'expected'            => '',
			),
			array(
				'test_condition_name' => '投稿者が自分の公開済みを書き換える => 公開のまま',
				'role'                => 'author',
				'owner'               => 'self',
				'status'              => 'publish',
				'expected'            => '',
			),
			array(
				'test_condition_name' => '編集者が他人の公開済みを書き換える => 公開のまま',
				'role'                => 'editor',
				'owner'               => 'other',
				'status'              => 'publish',
				'expected'            => '',
			),
			array(
				'test_condition_name' => '編集者が予約投稿を書き換える => 予約のまま',
				'role'                => 'editor',
				'owner'               => 'other',
				'status'              => 'future',
				'expected'            => '',
			),
			array(
				'test_condition_name' => '寄稿者が自分の下書きを書き換える => 下書きのまま',
				'role'                => 'contributor',
				'owner'               => 'self',
				'status'              => 'draft',
				'expected'            => '',
			),
			array(
				'test_condition_name' => '寄稿者が自分の公開済みを書き換える => 権限エラー',
				'role'                => 'contributor',
				'owner'               => 'self',
				'status'              => 'publish',
				'expected'            => 'vk_ai_connect_post_not_editable',
			),
			array(
				'test_condition_name' => '投稿者が他人の下書きを書き換える => 権限エラー',
				'role'                => 'author',
				'owner'               => 'other',
				'status'              => 'draft',
				'expected'            => 'vk_ai_connect_post_not_editable',
			),
			array(
				'test_condition_name' => '購読者 => 権限エラー',
				'role'                => 'subscriber',
				'owner'               => 'other',
				'status'              => 'draft',
				'expected'            => 'vk_ai_connect_post_not_editable',
			),
			array(
				'test_condition_name' => 'ごみ箱の記事 => 断る',
				'role'                => 'administrator',
				'owner'               => 'other',
				'status'              => 'trash',
				'expected'            => 'vk_ai_connect_post_in_trash',
			),
		);

		foreach ( $test_cases as $case ) {
			$user_id  = $this->login_as( $case['role'] );
			$post_arr = array(
				'post_author'  => 'self' === $case['owner'] ? $user_id : $owner_id,
				'post_status'  => $case['status'],
				'post_title'   => 'Before',
				'post_content' => 'Before content',
				'post_excerpt' => 'Before excerpt',
				'post_name'    => 'before-slug-' . wp_generate_password( 6, false ),
			);
			if ( 'future' === $case['status'] ) {
				$post_arr['post_date'] = gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS );
			}
			$post_id = self::factory()->post->create( $post_arr );
			wp_set_object_terms( $post_id, array( $category_a ), 'category' );
			set_post_thumbnail( $post_id, $image_id );
			$before = get_post( $post_id );

			$result = $this->run_ability(
				'vk-ai-connect/update-post',
				array(
					'id'    => $post_id,
					'title' => 'After',
				)
			);
			$this->assertSame( $case['expected'], $this->error_code( $result ), $case['test_condition_name'] );

			if ( '' !== $case['expected'] ) {
				$this->assertSame( 'Before', get_post( $post_id )->post_title, $case['test_condition_name'] . ' : 変わっていない' );
				continue;
			}

			// 状態は変わらず、指定外の項目も変わらない.
			$after = get_post( $post_id );
			$this->assertSame( $case['status'], $after->post_status, $case['test_condition_name'] . ' : 状態' );
			$this->assertSame( $case['status'], $result['status'], $case['test_condition_name'] . ' : 戻り値の状態' );
			$this->assertSame( 'After', $after->post_title, $case['test_condition_name'] . ' : タイトル' );
			$this->assertSame( $before->post_content, $after->post_content, $case['test_condition_name'] . ' : 本文は変わらない' );
			$this->assertSame( $before->post_excerpt, $after->post_excerpt, $case['test_condition_name'] . ' : 抜粋は変わらない' );
			$this->assertSame( $before->post_name, $after->post_name, $case['test_condition_name'] . ' : スラッグは変わらない' );
			$this->assertSame( (int) $before->post_author, (int) $after->post_author, $case['test_condition_name'] . ' : 作成者は変わらない' );
			$this->assertSame( array( $category_a ), wp_get_object_terms( $post_id, 'category', array( 'fields' => 'ids' ) ), $case['test_condition_name'] . ' : 分類は変わらない' );
			$this->assertSame( $image_id, (int) get_post_thumbnail_id( $post_id ), $case['test_condition_name'] . ' : アイキャッチは変わらない' );
			$this->assertSame( array( 'title' ), $result['updated_fields'], $case['test_condition_name'] . ' : 変えた項目' );
		}

		// 分類の置き換えと、アイキャッチを外す指定.
		$this->login_as( 'editor' );
		$post_id = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		set_post_thumbnail( $post_id, $image_id );
		$result = $this->run_ability(
			'vk-ai-connect/update-post',
			array(
				'id'             => $post_id,
				'terms'          => array( 'category' => array( $category_b ) ),
				'featured_media' => 0,
			)
		);
		$this->assertSame( array( $category_b ), wp_get_object_terms( $post_id, 'category', array( 'fields' => 'ids' ) ), '分類を指定 => 置き換わる' );
		$this->assertSame( 0, (int) get_post_thumbnail_id( $post_id ), 'featured_media に 0 => アイキャッチが外れる' );
		$this->assertSame( 'publish', get_post_status( $post_id ), '状態は変わらない' );

		// status を入力に入れても通らない.
		$rejected = $this->run_ability(
			'vk-ai-connect/update-post',
			array(
				'id'     => $post_id,
				'status' => 'draft',
			)
		);
		$this->assertSame( 'ability_invalid_input', $this->error_code( $rejected ), 'status を入力 => スキーマで拒否' );

		// 存在しない分類の項目は、書き換えの前に断られ、記事は変わらない.
		$bad_terms = $this->run_ability(
			'vk-ai-connect/update-post',
			array(
				'id'    => $post_id,
				'title' => 'Should not be saved',
				'terms' => array( 'category' => array( 99999999 ) ),
			)
		);
		$this->assertSame( 'vk_ai_connect_term_not_found', $this->error_code( $bad_terms ), '存在しない項目 => 断る' );
		$this->assertNotSame( 'Should not be saved', get_post( $post_id )->post_title, '断られたとき => タイトルも変わらない' );
	}

	/**
	 * 取得・作成・書き換えで本文のバックスラッシュが壊れないことのテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connect_format_post_detail() {
		$this->login_as( 'editor' );
		$content = '<!-- wp:paragraph --><p>a\\b \\u003c</p><!-- /wp:paragraph -->';
		$post_id = self::factory()->post->create();

		$this->run_ability(
			'vk-ai-connect/update-post',
			array(
				'id'      => $post_id,
				'content' => $content,
			)
		);
		$result = $this->run_ability( 'vk-ai-connect/get-post', array( 'id' => $post_id ) );

		$this->assertSame( $content, $result['content'], '更新して取得 => バックスラッシュがそのまま' );
		$this->assertInstanceOf( stdClass::class, $result['terms'], '分類が無い場合も terms はオブジェクト' );
	}
}
