<?php
/**
 * ファイル inc/media/upload-token.php と inc/media/upload-endpoint.php のテスト.
 *
 * @package vk-ai-connector-core
 */

/**
 * 案 D（送り先 URL の発行と、受け口での登録）のテスト.
 */
class UploadEndpointTest extends WP_UnitTestCase {

	use VK_AI_Connector_Core_Ability_Test_Helpers;

	/**
	 * 各テストの前に、REST サーバーを初期化する.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		global $wp_rest_server; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WordPress のテスト用の変数.
		$wp_rest_server = new Spy_REST_Server(); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
		do_action( 'rest_api_init', $wp_rest_server ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress 本体のフック.
	}

	/**
	 * 各テストのあとに、REST サーバーを元に戻す.
	 *
	 * @return void
	 */
	public function tear_down() {
		global $wp_rest_server; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
		$wp_rest_server = null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
		parent::tear_down();
	}

	/**
	 * 受け口へ画像を送る.
	 *
	 * @param string $token  トークン.
	 * @param string $binary 本文（画像のバイト列）.
	 * @return WP_REST_Response 応答.
	 */
	private function send_to_endpoint( $token, $binary ) {
		$request = new WP_REST_Request( 'POST', '/' . \VektorInc\AiConnectorCore\Media\UploadToken::VK_AI_CONNECTOR_CORE_REST_NAMESPACE . '/media-upload/' . $token );
		$request->set_header( 'Content-Type', 'application/octet-stream' );
		$request->set_body( $binary );
		return rest_do_request( $request );
	}

	/**
	 * 送り先 URL を発行して、トークンを返す.
	 *
	 * @param array<string, mixed> $input request-media-upload の入力.
	 * @return string トークン.
	 */
	private function issue_token( $input ) {
		$result = $this->run_ability( 'vk-ai-connector-core/request-media-upload', $input );
		$this->assertFalse( is_wp_error( $result ), '発行できる' );
		return basename( $result['upload_url'] );
	}

	/**
	 * 道具 request-media-upload のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_request_media_upload() {
		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => '投稿者が JPEG の名前で発行 => 発行できる',
				'role'                => 'author',
				'input'               => array( 'filename' => 'photo.jpg' ),
				'expected'            => '',
			),
			array(
				'test_condition_name' => '寄稿者 => 権限エラー',
				'role'                => 'contributor',
				'input'               => array( 'filename' => 'photo.jpg' ),
				'expected'            => 'vk_ai_connector_core_cannot_upload',
			),
			array(
				'test_condition_name' => '購読者 => 権限エラー',
				'role'                => 'subscriber',
				'input'               => array( 'filename' => 'photo.jpg' ),
				'expected'            => 'vk_ai_connector_core_cannot_upload',
			),
			array(
				'test_condition_name' => 'SVG の名前 => 断る',
				'role'                => 'author',
				'input'               => array( 'filename' => 'x.svg' ),
				'expected'            => 'vk_ai_connector_core_unsupported_image',
			),
			array(
				'test_condition_name' => '拡張子が無い名前 => 断る',
				'role'                => 'author',
				'input'               => array( 'filename' => 'photo' ),
				'expected'            => 'vk_ai_connector_core_unsupported_image',
			),
			array(
				'test_condition_name' => '編集できない記事に紐づける => 断る',
				'role'                => 'author',
				'input'               => array(
					'filename' => 'photo.jpg',
					'post_id'  => 99999999,
				),
				'expected'            => 'vk_ai_connector_core_post_not_editable',
			),
		);

		foreach ( $test_cases as $case ) {
			$this->login_as( $case['role'] );
			$result = $this->run_ability( 'vk-ai-connector-core/request-media-upload', $case['input'] );
			$this->assertSame( $case['expected'], $this->error_code( $result ), $case['test_condition_name'] );

			if ( '' === $case['expected'] ) {
				$token = basename( $result['upload_url'] );
				$this->assertMatchesRegularExpression( '/^[0-9a-f]{48}$/', $token, $case['test_condition_name'] . ' : トークンの形' );
				$this->assertSame( 600, $result['expires_in'], $case['test_condition_name'] . ' : 有効期間' );
				$this->assertStringContainsString( $result['upload_url'], $result['curl_command'], $case['test_condition_name'] . ' : curl に URL が入る' );
				$this->assertStringContainsString( 'photo.jpg', $result['curl_command'], $case['test_condition_name'] . ' : curl にファイル名が入る' );
			}
		}
	}

	/**
	 * URL 発行後に画像の許可を外すと受け取りを断る。
	 *
	 * @return void
	 */
	public function test_upload_permission_revoked_after_token_issue() {
		$user_id = $this->login_as( 'author' );
		$token   = $this->issue_token( array( 'filename' => 'photo.png' ) );
		\VektorInc\AiConnectorCore\Permissions\AiPermissions::save( $user_id, 'select', array() );
		$response = $this->send_to_endpoint( $token, base64_decode( $this->png_base64() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- テスト画像。
		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'vk_ai_connector_core_ai_operation_denied', $response->get_data()['code'] );
	}

	/**
	 * 受け口での登録のテスト（正常系と拒否）.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_handle_upload_request() {
		$png = base64_decode( $this->png_base64() ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- テスト用の画像を用意する.

		// 発行して、ログアウトした状態（curl と同じ）で送る.
		$author_id = $this->login_as( 'author' );
		$token     = $this->issue_token(
			array(
				'filename' => 'photo.png',
				'alt_text' => 'Direct photo',
				'title'    => 'Direct Title',
			)
		);
		wp_set_current_user( 0 );
		$response = $this->send_to_endpoint( $token, $png );
		$data     = $response->get_data();

		$this->assertSame( 201, $response->get_status(), '発行したトークンで送る => 登録できる' );
		$this->assertSame( 'image/png', get_post_mime_type( $data['id'] ), 'MIME タイプ' );
		$this->assertSame( 'Direct photo', get_post_meta( $data['id'], '_wp_attachment_image_alt', true ), '代替テキスト' );
		$this->assertSame( 'Direct Title', get_post( $data['id'] )->post_title, 'タイトル' );
		$this->assertSame( $author_id, (int) get_post( $data['id'] )->post_author, '登録者 => 発行したユーザー' );
		$this->assertSame( 0, get_current_user_id(), '処理のあと => ログアウト状態に戻る' );

		// 使用済みのトークンは使えない.
		$reused = $this->send_to_endpoint( $token, $png );
		$this->assertSame( 'vk_ai_connector_core_invalid_upload_token', $reused->as_error()->get_error_code(), '使用済み => 拒否' );
		$this->assertSame( 403, $reused->get_status(), '使用済み => 403' );
	}

	/**
	 * 受け口の認可（期限・別ユーザー・トークン不一致・権限）のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_check_upload_request() {
		$png = base64_decode( $this->png_base64() ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- テスト用の画像を用意する.

		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => '期限切れ => 拒否',
				'mutate'              => 'expire',
				'expected'            => 'vk_ai_connector_core_invalid_upload_token',
			),
			array(
				'test_condition_name' => 'トークンの後半が違う（先頭 16 文字は同じ）=> 拒否',
				'mutate'              => 'wrong_token',
				'expected'            => 'vk_ai_connector_core_invalid_upload_token',
			),
			array(
				'test_condition_name' => '存在しないトークン => 拒否',
				'mutate'              => 'unknown_token',
				'expected'            => 'vk_ai_connector_core_invalid_upload_token',
			),
			array(
				'test_condition_name' => '別のユーザーでログインして送る => 拒否',
				'mutate'              => 'other_user',
				'expected'            => 'vk_ai_connector_core_upload_token_user_mismatch',
			),
			array(
				'test_condition_name' => '発行後に発行ユーザーが権限を失った => 拒否',
				'mutate'              => 'demote',
				'expected'            => 'vk_ai_connector_core_cannot_upload',
			),
			array(
				'test_condition_name' => '画像でない中身を送る => 拒否',
				'mutate'              => 'fake_body',
				'expected'            => 'vk_ai_connector_core_unsupported_image',
			),
			array(
				'test_condition_name' => '上限を超える大きさを送る => 拒否',
				'mutate'              => 'too_large',
				'expected'            => 'vk_ai_connector_core_image_too_large',
			),
			array(
				'test_condition_name' => '本文が空 => 拒否',
				'mutate'              => 'empty_body',
				'expected'            => 'vk_ai_connector_core_empty_image',
			),
			array(
				'test_condition_name' => '何も変えない => 登録できる',
				'mutate'              => 'none',
				'expected'            => '',
			),
		);

		foreach ( $test_cases as $case ) {
			$user_id = $this->login_as( 'author' );
			$token   = $this->issue_token( array( 'filename' => 'photo.png' ) );
			$body    = $png;
			$filter  = null;

			switch ( $case['mutate'] ) {
				case 'expire':
					$key                  = \VektorInc\AiConnectorCore\Media\UploadToken::vk_ai_connector_core_get_upload_token_key( $token );
					$record               = get_transient( $key );
					$record['expires_at'] = time() - 1;
					set_transient( $key, $record, 600 );
					break;
				case 'wrong_token':
					$token = substr( $token, 0, 47 ) . ( 'a' === substr( $token, -1 ) ? 'b' : 'a' );
					break;
				case 'unknown_token':
					$token = str_repeat( '0', 48 );
					break;
				case 'other_user':
					$this->login_as( 'author' );
					break;
				case 'demote':
					( new WP_User( $user_id ) )->set_role( 'subscriber' );
					break;
				case 'fake_body':
					$body = '<?php echo 1;';
					break;
				case 'too_large':
					$filter = static function () {
						return 10;
					};
					add_filter( 'vk_ai_connector_core_max_image_bytes', $filter );
					break;
				case 'empty_body':
					$body = '';
					break;
			}
			if ( 'other_user' !== $case['mutate'] ) {
				wp_set_current_user( 0 );
			}

			$response = $this->send_to_endpoint( $token, $body );
			$actual   = $response->is_error() ? $response->as_error()->get_error_code() : '';
			$this->assertSame( $case['expected'], $actual, $case['test_condition_name'] );

			if ( $filter ) {
				remove_filter( 'vk_ai_connector_core_max_image_bytes', $filter );
			}
		}
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\Media\UploadToken::vk_ai_connector_core_find_upload_token() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_find_upload_token() {
		$token = \VektorInc\AiConnectorCore\Media\UploadToken::vk_ai_connector_core_create_upload_token( 1, array( 'filename' => 'a.png' ) );

		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => '発行したトークン => 情報が返る',
				'token'               => $token,
				'expected'            => '',
			),
			array(
				'test_condition_name' => '形式が違う文字列 => エラー',
				'token'               => 'abc',
				'expected'            => 'vk_ai_connector_core_invalid_upload_token',
			),
			array(
				'test_condition_name' => '使用済みにしたあと => エラー',
				'token'               => 'consumed',
				'expected'            => 'vk_ai_connector_core_invalid_upload_token',
			),
		);

		foreach ( $test_cases as $case ) {
			$target = $case['token'];
			if ( 'consumed' === $target ) {
				$target = $token;
				$this->assertTrue( \VektorInc\AiConnectorCore\Media\UploadToken::vk_ai_connector_core_consume_upload_token( $token ), '1 回目の使用済み化 => 成功' );
				$this->assertFalse( \VektorInc\AiConnectorCore\Media\UploadToken::vk_ai_connector_core_consume_upload_token( $token ), '2 回目の使用済み化 => 失敗' );
			}
			$result = \VektorInc\AiConnectorCore\Media\UploadToken::vk_ai_connector_core_find_upload_token( $target );
			$this->assertSame( $case['expected'], $this->error_code( $result ), $case['test_condition_name'] );
		}

		// 保存されているのはハッシュで、トークンそのものではない.
		$another = \VektorInc\AiConnectorCore\Media\UploadToken::vk_ai_connector_core_create_upload_token( 1, array( 'filename' => 'a.png' ) );
		$record  = get_transient( \VektorInc\AiConnectorCore\Media\UploadToken::vk_ai_connector_core_get_upload_token_key( $another ) );
		$this->assertNotSame( $another, $record['hash'], 'トークンそのものは保存しない' );
		$this->assertSame( hash( 'sha256', $another ), $record['hash'], 'ハッシュを保存する' );
	}
}
