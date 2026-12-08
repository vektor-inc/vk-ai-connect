<?php
/**
 * ファイル inc/media/image-upload.php のテスト.
 *
 * @package vk-ai-connector-core
 */

/**
 * 画像の検査と、upload-media（base64 で直接送る道具）のテスト.
 */
class ImageUploadTest extends WP_UnitTestCase {

	use VK_AI_Connector_Core_Ability_Test_Helpers;

	/**
	 * 関数 \VektorInc\AiConnectorCore\Media\ImageUpload::vk_ai_connector_core_get_allowed_image_mime_types() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_get_allowed_image_mime_types() {
		$types = \VektorInc\AiConnectorCore\Media\ImageUpload::vk_ai_connector_core_get_allowed_image_mime_types();

		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => 'JPEG => 含む',
				'mime_type'           => 'image/jpeg',
				'expected'            => true,
			),
			array(
				'test_condition_name' => 'PNG => 含む',
				'mime_type'           => 'image/png',
				'expected'            => true,
			),
			array(
				'test_condition_name' => 'WebP => 含む',
				'mime_type'           => 'image/webp',
				'expected'            => true,
			),
			array(
				'test_condition_name' => 'SVG => 含まない',
				'mime_type'           => 'image/svg+xml',
				'expected'            => false,
			),
		);

		foreach ( $test_cases as $case ) {
			$this->assertSame( $case['expected'], in_array( $case['mime_type'], $types, true ), $case['test_condition_name'] );
		}
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\Media\ImageUpload::vk_ai_connector_core_get_max_image_bytes() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_get_max_image_bytes() {
		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => 'base64 で直接送る場合 => 既定値とサーバー上限の小さいほう',
				'method'              => 'inline',
				'filter'              => null,
				'expected'            => min( wp_max_upload_size(), \VektorInc\AiConnectorCore\Media\ImageUpload::VK_AI_CONNECTOR_CORE_INLINE_IMAGE_MAX_BYTES ),
			),
			array(
				'test_condition_name' => '手元から直接送る場合 => 既定値とサーバー上限の小さいほう',
				'method'              => 'direct',
				'filter'              => null,
				'expected'            => min( wp_max_upload_size(), \VektorInc\AiConnectorCore\Media\ImageUpload::VK_AI_CONNECTOR_CORE_DIRECT_IMAGE_MAX_BYTES ),
			),
			array(
				'test_condition_name' => 'フィルターで変更 => フィルターの値',
				'method'              => 'inline',
				'filter'              => 123,
				'expected'            => 123,
			),
		);

		foreach ( $test_cases as $case ) {
			$callback = null;
			if ( null !== $case['filter'] ) {
				$value    = $case['filter'];
				$callback = static function () use ( $value ) {
					return $value;
				};
				add_filter( 'vk_ai_connector_core_max_image_bytes', $callback );
			}
			$this->assertSame( $case['expected'], \VektorInc\AiConnectorCore\Media\ImageUpload::vk_ai_connector_core_get_max_image_bytes( $case['method'] ), $case['test_condition_name'] );
			if ( $callback ) {
				remove_filter( 'vk_ai_connector_core_max_image_bytes', $callback );
			}
		}
	}

	/**
	 * 関数 \VektorInc\AiConnectorCore\Media\ImageUpload::vk_ai_connector_core_decode_base64_image() のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_decode_base64_image() {
		$png = base64_decode( $this->png_base64() ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- テスト用の画像を用意する.

		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => '正しい base64 => 元のバイト列',
				'data'                => $this->png_base64(),
				'max_bytes'           => 1000,
				'expected'            => $png,
			),
			array(
				'test_condition_name' => '改行を含む正しい base64 => 元のバイト列',
				'data'                => chunk_split( $this->png_base64(), 20, "\n" ),
				'max_bytes'           => 1000,
				'expected'            => $png,
			),
			array(
				'test_condition_name' => 'アルファベット外の文字 => invalid_base64',
				'data'                => 'not*base64!!',
				'max_bytes'           => 1000,
				'expected'            => 'vk_ai_connector_core_invalid_base64',
			),
			array(
				'test_condition_name' => 'パディングが欠けている => invalid_base64',
				'data'                => rtrim( $this->png_base64(), '=' ),
				'max_bytes'           => 1000,
				'expected'            => 'vk_ai_connector_core_invalid_base64',
			),
			array(
				'test_condition_name' => 'data: 接頭辞つき => invalid_base64',
				'data'                => 'data:image/png;base64,' . $this->png_base64(),
				'max_bytes'           => 1000,
				'expected'            => 'vk_ai_connector_core_invalid_base64',
			),
			array(
				'test_condition_name' => '空 => invalid_base64',
				'data'                => '',
				'max_bytes'           => 1000,
				'expected'            => 'vk_ai_connector_core_invalid_base64',
			),
			array(
				'test_condition_name' => '文字数が上限を超える => image_too_large',
				'data'                => $this->png_base64(),
				'max_bytes'           => 10,
				'expected'            => 'vk_ai_connector_core_image_too_large',
			),
		);

		foreach ( $test_cases as $case ) {
			$result = \VektorInc\AiConnectorCore\Media\ImageUpload::vk_ai_connector_core_decode_base64_image( $case['data'], $case['max_bytes'] );
			$actual = is_wp_error( $result ) ? $result->get_error_code() : $result;
			$this->assertSame( $case['expected'], $actual, $case['test_condition_name'] );
		}
	}

	/**
	 * 道具 upload-media のテスト.
	 *
	 * @return void
	 */
	public function test_vk_ai_connector_core_upload_media() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"><script>alert(1)</script></svg>';

		// テストの配列.
		$test_cases = array(
			array(
				'test_condition_name' => '投稿者が PNG を代替テキスト付きで登録 => 登録できる',
				'role'                => 'author',
				'input'               => array(
					'data'     => $this->png_base64(),
					'filename' => 'logo.png',
					'alt_text' => 'A small logo',
				),
				'expected'            => '',
				'expected_mime'       => 'image/png',
				'expected_alt'        => 'A small logo',
			),
			array(
				'test_condition_name' => '編集者が GIF を登録 => 登録できる',
				'role'                => 'editor',
				'input'               => array(
					'data'     => $this->gif_base64(),
					'filename' => 'anim.gif',
				),
				'expected'            => '',
				'expected_mime'       => 'image/gif',
				'expected_alt'        => '',
			),
			array(
				'test_condition_name' => '不正な base64 => 断る',
				'role'                => 'author',
				'input'               => array(
					'data'     => 'not*base64!!',
					'filename' => 'a.png',
				),
				'expected'            => 'vk_ai_connector_core_invalid_base64',
			),
			array(
				'test_condition_name' => 'SVG（拡張子も svg）=> 断る',
				'role'                => 'administrator',
				'input'               => array(
					'data'     => base64_encode( $svg ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- テスト用の入力を作る.
					'filename' => 'evil.svg',
				),
				'expected'            => 'vk_ai_connector_core_unsupported_image',
			),
			array(
				'test_condition_name' => '拡張子だけ PNG の偽ファイル => 断る',
				'role'                => 'author',
				'input'               => array(
					'data'     => base64_encode( '<?php echo 1;' ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- テスト用の入力を作る.
					'filename' => 'fake.png',
				),
				'expected'            => 'vk_ai_connector_core_unsupported_image',
			),
			array(
				'test_condition_name' => 'PNG の中身を .jpg と名乗る => 断る',
				'role'                => 'author',
				'input'               => array(
					'data'     => $this->png_base64(),
					'filename' => 'wrong.jpg',
				),
				'expected'            => 'vk_ai_connector_core_image_type_mismatch',
			),
			array(
				'test_condition_name' => '寄稿者（アップロード権限なし）=> 断る',
				'role'                => 'contributor',
				'input'               => array(
					'data'     => $this->png_base64(),
					'filename' => 'a.png',
				),
				'expected'            => 'vk_ai_connector_core_cannot_upload',
			),
			array(
				'test_condition_name' => '購読者 => 断る',
				'role'                => 'subscriber',
				'input'               => array(
					'data'     => $this->png_base64(),
					'filename' => 'a.png',
				),
				'expected'            => 'vk_ai_connector_core_cannot_upload',
			),
			array(
				'test_condition_name' => '編集できない記事に紐づける => 断る',
				'role'                => 'author',
				'input'               => array(
					'data'     => $this->png_base64(),
					'filename' => 'a.png',
					'post_id'  => 99999999,
				),
				'expected'            => 'vk_ai_connector_core_post_not_editable',
			),
		);

		foreach ( $test_cases as $case ) {
			$this->login_as( $case['role'] );
			$result = $this->run_ability( 'vk-ai-connector-core/upload-media', $case['input'] );
			$this->assertSame( $case['expected'], $this->error_code( $result ), $case['test_condition_name'] );

			if ( '' === $case['expected'] ) {
				$this->assertSame( $case['expected_mime'], get_post_mime_type( $result['id'] ), $case['test_condition_name'] . ' : MIME タイプ' );
				$this->assertSame( $case['expected_alt'], (string) get_post_meta( $result['id'], '_wp_attachment_image_alt', true ), $case['test_condition_name'] . ' : 代替テキスト' );
				$this->assertSame( $result['url'], wp_get_attachment_url( $result['id'] ), $case['test_condition_name'] . ' : URL' );
				$this->assertSame( get_current_user_id(), (int) get_post( $result['id'] )->post_author, $case['test_condition_name'] . ' : 登録者' );
			}
		}

		// 上限を超えた場合は、元に戻したあとの大きさで断る.
		$this->login_as( 'author' );
		add_filter(
			'vk_ai_connector_core_max_image_bytes',
			static function () {
				return 60;
			}
		);
		$too_large = $this->run_ability(
			'vk-ai-connector-core/upload-media',
			array(
				'data'     => $this->png_base64(),
				'filename' => 'big.png',
			)
		);
		$this->assertSame( 'vk_ai_connector_core_image_too_large', $this->error_code( $too_large ), '上限を超える => 断る' );
	}
}
