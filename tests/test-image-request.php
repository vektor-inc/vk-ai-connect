<?php
/**
 * ファイル src/Media/ImageRequest.php と src/Media/ImageRequestPage.php のテスト.
 *
 * @package vk-ai-connector-core
 */

use VektorInc\AiConnectorCore\Media\ImageRequest;
use VektorInc\AiConnectorCore\Media\ImageRequestPage;
use VektorInc\AiConnectorCore\Permissions\AiPermissions;

/**
 * 画像を入れるページのリンクの発行・画像の受け取りのテスト.
 */
class ImageRequestTest extends WP_UnitTestCase {

	use VK_AI_Connector_Core_Ability_Test_Helpers;

	/**
	 * リンクを発行して、トークンを返す.
	 *
	 * @param int $count 枠の数.
	 * @return string トークン.
	 */
	private function issue( $count = 2 ) {
		$images = array();
		for ( $i = 1; $i <= $count; $i++ ) {
			$images[] = array(
				'label'    => '写真' . $i,
				'alt_text' => '代替テキスト' . $i,
			);
		}
		$result = $this->run_ability( ImageRequest::REQUEST_ABILITY, array( 'images' => $images ) );
		$this->assertNotWPError( $result );
		parse_str( (string) wp_parse_url( $result['page_url'], PHP_URL_QUERY ), $query );
		return $query[ ImageRequestPage::QUERY_VAR ];
	}

	/**
	 * 枠へ画像を送る.
	 *
	 * @param string      $token  トークン.
	 * @param string      $slot   枠の番号.
	 * @param string|null $binary 画像のバイト列。null ならテスト用の PNG.
	 * @return string エラーコード。登録できたら空文字.
	 */
	private function send( $token, $slot, $binary = null ) {
		$request = new WP_REST_Request( 'POST', '/vk-ai-connector-core/v1/image-request/' . $token . '/' . $slot );
		$request->set_header( 'Content-Type', 'application/octet-stream' );
		$request->set_body( null === $binary ? base64_decode( $this->png_base64() ) : $binary ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- テスト用の画像.
		$response = rest_do_request( $request );
		return $response->is_error() ? $response->as_error()->get_error_code() : '';
	}

	/**
	 * 道具 request-images のテスト.
	 *
	 * @return void
	 */
	public function test_request_images() {
		$test_cases = array(
			array(
				'test_condition_name' => '投稿者 => 発行できる',
				'role'                => 'author',
				'allowed'             => true,
				'images'              => array( array( 'label' => '写真' ) ),
				'expected'            => '',
			),
			array(
				'test_condition_name' => '寄稿者 => 権限エラー',
				'role'                => 'contributor',
				'allowed'             => true,
				'images'              => array( array( 'label' => '写真' ) ),
				'expected'            => 'vk_ai_connector_core_cannot_upload',
			),
			array(
				'test_condition_name' => '画像の登録を AI に任せていない => 拒否',
				'role'                => 'author',
				'allowed'             => false,
				'images'              => array( array( 'label' => '写真' ) ),
				'expected'            => 'vk_ai_connector_core_ai_operation_denied',
			),
			array(
				'test_condition_name' => '枠が無い => 入力エラー',
				'role'                => 'author',
				'allowed'             => true,
				'images'              => array(),
				'expected'            => 'ability_invalid_input',
			),
		);

		foreach ( $test_cases as $case ) {
			$user_id = $this->login_as( $case['role'] );
			if ( ! $case['allowed'] ) {
				AiPermissions::save( $user_id, 'select', array() );
			}
			$result = $this->run_ability( ImageRequest::REQUEST_ABILITY, array( 'images' => $case['images'] ) );
			$this->assertSame( $case['expected'], $this->error_code( $result ), $case['test_condition_name'] );
		}
	}

	/**
	 * ログアウトした人が入れた画像を、AI が枠ごとに受け取れることのテスト.
	 *
	 * @return void
	 */
	public function test_get_requested_images() {
		$user_id = $this->login_as( 'author' );
		$token   = $this->issue( 11 );
		$input   = array( 'request_id' => ImageRequest::get_request_id( $token ) );

		// 1 枠目に 2 回（入れ替え）、11 枠目に 1 回入れる.
		wp_set_current_user( 0 );
		$this->assertSame( '', $this->send( $token, '01' ) );
		$first = get_posts( array( 'post_type' => 'attachment', 'numberposts' => 1, 'orderby' => 'ID' ) )[0]->ID; // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertSame( '', $this->send( $token, '01' ) );
		$this->assertSame( '', $this->send( $token, '11' ) );
		$this->assertSame( 0, get_current_user_id(), 'ログアウト状態に戻る' );

		// 依頼したユーザーが受け取る.
		wp_set_current_user( $user_id );
		$result = $this->run_ability( ImageRequest::GET_ABILITY, $input );
		$this->assertNotWPError( $result );
		$this->assertTrue( $result['link_active'] );
		$this->assertCount( 11, $result['images'] );
		$this->assertSame( array( '01', '10', '11' ), array( $result['images'][0]['slot'], $result['images'][9]['slot'], $result['images'][10]['slot'] ) );
		$this->assertTrue( $result['images'][0]['filled'] );
		$this->assertGreaterThan( $first, $result['images'][0]['image']['id'], '最後に入れた画像が返る' );
		$this->assertSame( '代替テキスト1', $result['images'][0]['image']['alt_text'] );
		$this->assertSame( $user_id, (int) get_post( $result['images'][0]['image']['id'] )->post_author );
		$this->assertFalse( $result['images'][1]['filled'] );
		$this->assertNull( $result['images'][1]['image'] );
		$this->assertTrue( $result['images'][10]['filled'] );

		// リンクの期限が切れても、入った画像は受け取れる.
		delete_transient( ImageRequest::get_key( $input['request_id'] ) );
		$result = $this->run_ability( ImageRequest::GET_ABILITY, $input );
		$this->assertFalse( $result['link_active'] );
		$this->assertSame( array( '01', '11' ), wp_list_pluck( $result['images'], 'slot' ) );
		$this->assertSame( '写真1', $result['images'][0]['label'] );

		// 別のユーザーは受け取れない.
		$this->login_as( 'administrator' );
		$this->assertSame( 'vk_ai_connector_core_image_request_not_found', $this->error_code( $this->run_ability( ImageRequest::GET_ABILITY, $input ) ) );
	}

	/**
	 * 受け取ってよいリンク・枠だけ受け取ることのテスト.
	 *
	 * @return void
	 */
	public function test_check_upload() {
		$test_cases = array(
			array(
				'test_condition_name' => '何も変えない => 登録できる',
				'mutate'              => 'none',
				'expected'            => '',
			),
			array(
				'test_condition_name' => '期限切れ => 拒否',
				'mutate'              => 'expire',
				'expected'            => 'vk_ai_connector_core_invalid_image_request',
			),
			array(
				'test_condition_name' => '先頭だけ合うトークン => 拒否',
				'mutate'              => 'wrong_token',
				'expected'            => 'vk_ai_connector_core_invalid_image_request',
			),
			array(
				'test_condition_name' => '無い枠 => 拒否',
				'mutate'              => 'wrong_slot',
				'expected'            => 'vk_ai_connector_core_invalid_image_slot',
			),
			array(
				'test_condition_name' => '依頼したユーザーが権限を失った => 拒否',
				'mutate'              => 'demote',
				'expected'            => 'vk_ai_connector_core_cannot_upload',
			),
			array(
				'test_condition_name' => '発行後に画像の許可を外した => 拒否',
				'mutate'              => 'deny',
				'expected'            => 'vk_ai_connector_core_ai_operation_denied',
			),
			array(
				'test_condition_name' => '画像でない中身 => 拒否',
				'mutate'              => 'fake_body',
				'expected'            => 'vk_ai_connector_core_unsupported_image',
			),
			array(
				'test_condition_name' => '本文が空 => 拒否',
				'mutate'              => 'empty_body',
				'expected'            => 'vk_ai_connector_core_empty_image',
			),
			array(
				'test_condition_name' => '登録回数の上限を超えた => 拒否',
				'mutate'              => 'too_many',
				'expected'            => 'vk_ai_connector_core_too_many_images',
			),
		);

		foreach ( $test_cases as $case ) {
			$user_id = $this->login_as( 'author' );
			$token   = $this->issue( 1 );
			$slot    = '01';
			$body    = null;
			wp_set_current_user( 0 );

			switch ( $case['mutate'] ) {
				case 'expire':
					$key                  = ImageRequest::get_key( ImageRequest::get_request_id( $token ) );
					$record               = get_transient( $key );
					$record['expires_at'] = time() - 1;
					set_transient( $key, $record, 600 );
					break;
				case 'wrong_token':
					$token = substr( $token, 0, 47 ) . ( 'a' === substr( $token, -1 ) ? 'b' : 'a' );
					break;
				case 'wrong_slot':
					$slot = '02';
					break;
				case 'demote':
					( new WP_User( $user_id ) )->set_role( 'subscriber' );
					break;
				case 'deny':
					AiPermissions::save( $user_id, 'select', array() );
					break;
				case 'fake_body':
					$body = '<?php echo 1;';
					break;
				case 'empty_body':
					$body = '';
					break;
				case 'too_many':
					for ( $i = 0; $i < ImageRequest::MAX_UPLOADS_PER_SLOT; $i++ ) {
						$this->assertSame( '', $this->send( $token, $slot ) );
					}
					break;
			}
			$this->assertSame( $case['expected'], $this->send( $token, $slot, $body ), $case['test_condition_name'] );
		}
	}

	/**
	 * ページの HTML のテスト.
	 *
	 * @return void
	 */
	public function test_get_html() {
		$this->login_as( 'author' );
		$result = $this->run_ability( ImageRequest::REQUEST_ABILITY, array( 'images' => array( array( 'label' => '店内 "A" & B' ) ) ) );
		$token  = substr( $result['page_url'], -48 );

		$test_cases = array(
			array(
				'test_condition_name' => '使えるリンク => 枠が出て、label は安全化される',
				'token'               => $token,
				'expected'            => '店内 &quot;A&quot; &amp; B',
				'has_slot'            => true,
			),
			array(
				'test_condition_name' => '使えないリンク => 枠は出ない',
				'token'               => str_repeat( '0', 48 ),
				'expected'            => 'This link cannot be used',
				'has_slot'            => false,
			),
		);
		foreach ( $test_cases as $case ) {
			$html = ImageRequestPage::get_html( $case['token'], ImageRequest::find( $case['token'] ) );
			$this->assertStringContainsString( $case['expected'], $html, $case['test_condition_name'] );
			$this->assertSame( $case['has_slot'] ? 1 : 0, substr_count( $html, 'data-slot="01"' ), $case['test_condition_name'] );
		}
	}
}
