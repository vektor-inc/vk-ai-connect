<?php
/**
 * 道具（Ability）のテストで共通に使う補助の trait.
 *
 * @package vk-ai-connector-core
 */

/**
 * ユーザーの切り替え・道具の実行・テスト用画像の用意をまとめた補助.
 */
trait VK_AI_Connector_Core_Ability_Test_Helpers {

	/**
	 * 1x1 の PNG を base64 にした文字列を返す.
	 *
	 * @return string base64 の文字列.
	 */
	protected function png_base64() {
		return 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';
	}

	/**
	 * 1x1 の GIF を base64 にした文字列を返す.
	 *
	 * @return string base64 の文字列.
	 */
	protected function gif_base64() {
		return 'R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==';
	}

	/**
	 * 各テストの前に、アイキャッチを使える状態にする.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		add_post_type_support( 'post', 'thumbnail' );
	}

	/**
	 * 各テストのあとに、テストで登録した投稿タイプ・分類を消す.
	 *
	 * @return void
	 */
	public function tear_down() {
		foreach ( array( 'vkac_nothumb', 'vkac_noeditor', 'vkac_norest' ) as $post_type ) {
			if ( post_type_exists( $post_type ) ) {
				unregister_post_type( $post_type );
			}
		}
		if ( taxonomy_exists( 'vkac_secret' ) ) {
			unregister_taxonomy( 'vkac_secret' );
		}
		parent::tear_down();
	}

	/**
	 * 指定した役割のユーザーを作ってログイン状態にする.
	 *
	 * @param string $role 役割。空ならログアウト.
	 * @return int ユーザー ID（ログアウトなら 0）.
	 */
	protected function login_as( $role ) {
		if ( '' === $role ) {
			wp_set_current_user( 0 );
			return 0;
		}
		$user_id = self::factory()->user->create( array( 'role' => $role ) );
		wp_set_current_user( $user_id );
		return $user_id;
	}

	/**
	 * 道具を名前で実行する。MCP Adapter と同じ順（権限チェック → 実行）で呼ぶ.
	 *
	 * @param string               $name  道具の名前.
	 * @param array<string, mixed> $input 入力.
	 * @return mixed 道具の戻り値（エラーなら WP_Error）.
	 */
	protected function run_ability( $name, $input ) {
		$ability = wp_get_ability( $name );
		$this->assertNotNull( $ability, $name . ' が登録されている' );

		// 権限チェックのエラーは、MCP Adapter ではこの段階でメッセージごと AI に届く.
		$permission = $ability->check_permissions( $input );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		return $ability->execute( $input );
	}

	/**
	 * 結果がエラーなら、そのコードを返す。エラーでなければ空文字を返す.
	 *
	 * @param mixed $result 道具の戻り値.
	 * @return string エラーコード.
	 */
	protected function error_code( $result ) {
		return is_wp_error( $result ) ? $result->get_error_code() : '';
	}

	/**
	 * テスト用の画像（添付ファイル）を作って ID を返す.
	 *
	 * @param string $mime_type MIME タイプ.
	 * @return int 添付ファイルの ID.
	 */
	protected function create_attachment( $mime_type ) {
		return self::factory()->attachment->create(
			array(
				'post_mime_type' => $mime_type,
				'file'           => 'vkac-test-file.' . ( 'image/png' === $mime_type ? 'png' : 'pdf' ),
				'post_title'     => 'test attachment',
			)
		);
	}
}
