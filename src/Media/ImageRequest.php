<?php
/**
 * 人が画像を入れるページのリンクを発行し、入れられた画像を AI に渡す道具（Ability）.
 *
 * @package vk-ai-connector-core
 */

namespace VektorInc\AiConnectorCore\Media;

use VektorInc\AiConnectorCore\Mcp\AbilityCategory;
use VektorInc\AiConnectorCore\Permissions\AiPermissions;

/**
 * 画像の依頼（どの枠に、どんな画像が欲しいか）を管理する。
 *
 * @internal
 */
class ImageRequest {
	/**
	 * リンクを発行する道具の名前.
	 */
	public const REQUEST_ABILITY = 'vk-ai-connector-core/request-images';

	/**
	 * 入れられた画像を受け取る道具の名前.
	 */
	public const GET_ABILITY = 'vk-ai-connector-core/get-requested-images';

	/**
	 * リンクの有効期間の既定（秒）.
	 */
	public const TTL = 3600;

	/**
	 * 1 つの依頼で頼める画像の上限.
	 */
	public const MAX_SLOTS = 20;

	/**
	 * 1 枠あたりの、入れ直しを含む登録回数の目安。依頼全体の上限は、これに枠の数を掛けた数.
	 */
	public const MAX_UPLOADS_PER_SLOT = 5;

	/**
	 * 画像に依頼の ID を残すメタキー.
	 */
	public const META_REQUEST = '_vk_ai_connector_core_image_request';

	/**
	 * 画像に枠の番号を残すメタキー.
	 */
	public const META_SLOT = '_vk_ai_connector_core_image_request_slot';

	/**
	 * 2 つの道具を登録する.
	 *
	 * @return void
	 */
	public static function register() {
		AbilityCategory::vk_ai_connector_core_register_ability(
			self::REQUEST_ABILITY,
			array(
				'label'               => __( 'Request images from the user', 'vk-ai-connector-core' ),
				'description'         => implode(
					' ',
					array(
						__( 'Issues a short-lived link to a page where the user drops, pastes or chooses images, one slot per image you need. Use this whenever images are on the user\'s computer or phone, or pasted in the chat, and you cannot send them yourself.', 'vk-ai-connector-core' ),
						__( 'Show page_url to the user as a clickable link and ask them to tell you when they are done; do not poll. Then call get-requested-images with request_id.', 'vk-ai-connector-core' ),
						__( 'Anyone with the link can add images until it expires, so give it only to the user. Images are registered in the media library as the connected user, who must be allowed to upload files.', 'vk-ai-connector-core' ),
					)
				),
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'images' ),
					'properties'           => array(
						'images' => array(
							'type'        => 'array',
							'minItems'    => 1,
							'maxItems'    => self::MAX_SLOTS,
							'description' => 'The images you need, in the order they appear in the post. Slots are numbered 01, 02, ... in this order.',
							'items'       => array(
								'type'                 => 'object',
								'additionalProperties' => false,
								'required'             => array( 'label' ),
								'properties'           => array(
									'label'    => array(
										'type'        => 'string',
										'minLength'   => 1,
										'maxLength'   => 200,
										'description' => 'What image the user should put here, in the user\'s language, for example "Photo of the shop interior".',
									),
									'alt_text' => array(
										'type'        => 'string',
										'maxLength'   => 1000,
										'description' => 'Alternative text describing the image, for accessibility. Strongly recommended.',
									),
								),
							),
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'request_id' => array( 'type' => 'string' ),
						'page_url'   => array( 'type' => 'string' ),
						'expires_in' => array( 'type' => 'integer' ),
					),
				),
				'execute_callback'    => array( self::class, 'request_images' ),
				'permission_callback' => array( self::class, 'can_use' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => false,
					),
				),
			)
		);

		AbilityCategory::vk_ai_connector_core_register_ability(
			self::GET_ABILITY,
			array(
				'label'               => __( 'Get requested images', 'vk-ai-connector-core' ),
				'description'         => implode(
					' ',
					array(
						__( 'Returns the images the user put in through the link from request-images: for each slot, whether it is filled and the attachment ID and URL. Read-only.', 'vk-ai-connector-core' ),
						__( 'Use the IDs and URLs in the content of create-draft or update-post, or an ID as featured_media. Images already added can still be read after the link expires.', 'vk-ai-connector-core' ),
					)
				),
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'request_id' ),
					'properties'           => array(
						'request_id' => array(
							'type'        => 'string',
							'pattern'     => '^[0-9a-f]{16}$',
							'description' => 'The request_id returned by request-images.',
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'link_active' => array(
							'type'        => 'boolean',
							'description' => 'Whether the user can still add images with the link.',
						),
						'images'      => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'slot'   => array( 'type' => 'string' ),
									'label'  => array( 'type' => 'string' ),
									'filled' => array( 'type' => 'boolean' ),
									'image'  => array_merge( ImageUpload::vk_ai_connector_core_get_attachment_output_schema(), array( 'type' => array( 'object', 'null' ) ) ),
								),
							),
						),
					),
				),
				'execute_callback'    => array( self::class, 'get_requested_images' ),
				'permission_callback' => array( self::class, 'can_use' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);
	}

	/**
	 * 道具を使ってよいユーザーかを返す.
	 *
	 * @return true|\WP_Error 使ってよければ true.
	 */
	public static function can_use() {
		return ImageUpload::vk_ai_connector_core_check_image_permission();
	}

	/**
	 * リンクの有効期間（秒）を返す.
	 *
	 * @return int 有効期間（秒）.
	 */
	public static function get_ttl() {
		/**
		 * 画像を入れるページのリンクの有効期間（秒）を変更する.
		 *
		 * @param int $ttl 有効期間（秒）。既定は 3600.
		 */
		return max( 1, (int) apply_filters( 'vk_ai_connector_core_image_request_ttl', self::TTL ) );
	}

	/**
	 * 依頼の保存先（transient）のキーを返す.
	 *
	 * @param string $request_id 依頼の ID.
	 * @return string transient のキー.
	 */
	public static function get_key( $request_id ) {
		return 'vk_ai_connector_core_imgreq_' . $request_id;
	}

	/**
	 * トークンから依頼の ID を取り出す.
	 *
	 * @param string $token トークン.
	 * @return string 依頼の ID（トークンの先頭 16 文字）.
	 */
	public static function get_request_id( $token ) {
		return substr( $token, 0, 16 );
	}

	/**
	 * 画像を入れるページのリンクを発行する.
	 *
	 * トークン自体は保存せず、ハッシュだけを保存する.
	 *
	 * @param array<string, mixed> $input images を含む入力.
	 * @return array<string, mixed> request_id・page_url・expires_in.
	 */
	public static function request_images( $input ) {
		// 頼まれた順に、枠へ番号を振る.
		$slots = array();
		foreach ( array_values( $input['images'] ) as $index => $image ) {
			$slots[ sprintf( '%02d', $index + 1 ) ] = array(
				'label'    => sanitize_text_field( $image['label'] ),
				'alt_text' => isset( $image['alt_text'] ) ? sanitize_text_field( $image['alt_text'] ) : '',
			);
		}

		// 推測できないトークンを作り、依頼の内容を期限つきで保存する.
		$token = bin2hex( random_bytes( 24 ) );
		$ttl   = self::get_ttl();
		set_transient(
			self::get_key( self::get_request_id( $token ) ),
			array(
				'user_id'    => get_current_user_id(),
				'hash'       => hash( 'sha256', $token ),
				'expires_at' => time() + $ttl,
				'slots'      => $slots,
			),
			$ttl
		);

		return array(
			'request_id' => self::get_request_id( $token ),
			'page_url'   => ImageRequestPage::get_url( $token ),
			'expires_in' => $ttl,
		);
	}

	/**
	 * 期限内の依頼を ID で探す.
	 *
	 * @param string $request_id 依頼の ID.
	 * @return array<string, mixed>|null 依頼の内容。無い・期限切れなら null.
	 */
	private static function get_active_record( $request_id ) {
		$record = get_transient( self::get_key( $request_id ) );
		if ( ! is_array( $record ) || ! isset( $record['hash'], $record['user_id'], $record['expires_at'], $record['slots'] ) || (int) $record['expires_at'] < time() ) {
			return null;
		}
		return $record;
	}

	/**
	 * リンクのトークンを照合して、依頼の内容を返す.
	 *
	 * 発行したユーザーが今も画像を登録でき、AI に任せているかも確かめる.
	 *
	 * @param string $token トークン.
	 * @return array<string, mixed>|\WP_Error 依頼の内容。使えないリンクならエラー.
	 */
	public static function find( $token ) {
		$record = null;
		if ( is_string( $token ) && preg_match( '/^[0-9a-f]{48}$/', $token ) ) {
			$record = self::get_active_record( self::get_request_id( $token ) );
		}

		// 存在しない・期限切れ・不一致は、区別せず同じエラーにする.
		if ( null === $record || ! hash_equals( (string) $record['hash'], hash( 'sha256', $token ) ) ) {
			return AbilityCategory::vk_ai_connector_core_error( 'invalid_image_request', __( 'This link is invalid or has expired. Ask the AI for a new link.', 'vk-ai-connector-core' ), 403 );
		}

		$user_id = (int) $record['user_id'];
		if ( ! user_can( $user_id, 'upload_files' ) ) {
			return AbilityCategory::vk_ai_connector_core_error( 'cannot_upload', __( 'The user who requested this upload URL is no longer allowed to upload files. Ask an administrator to check the role of the connected user.', 'vk-ai-connector-core' ), 403 );
		}
		if ( ! AiPermissions::allows( $user_id, 'image' ) ) {
			return AiPermissions::denied( $user_id, 'image' );
		}
		return $record;
	}

	/**
	 * 依頼に対して入れられた画像の ID を、新しい順で返す.
	 *
	 * @param string $request_id 依頼の ID.
	 * @param int    $user_id    依頼したユーザーの ID.
	 * @return int[] 添付ファイルの ID.
	 */
	private static function get_attachment_ids( $request_id, $user_id ) {
		return get_posts(
			array(
				'post_type'   => 'attachment',
				'post_status' => 'inherit',
				'author'      => $user_id,
				'numberposts' => -1,
				'orderby'     => 'ID',
				'order'       => 'DESC',
				'fields'      => 'ids',
				'meta_key'    => self::META_REQUEST, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- 依頼に紐づく画像を探すため.
				'meta_value'  => $request_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- 同上.
			)
		);
	}

	/**
	 * 枠ごとの、最後に入れられた画像の ID を返す.
	 *
	 * @param string $request_id 依頼の ID.
	 * @param int    $user_id    依頼したユーザーの ID.
	 * @return array<string, int> 枠の番号をキー、添付ファイルの ID を値とする配列.
	 */
	public static function get_filled_slots( $request_id, $user_id ) {
		$filled = array();
		foreach ( self::get_attachment_ids( $request_id, $user_id ) as $attachment_id ) {
			// 番号は文字列のまま扱う（10 以降は PHP が配列のキーを整数に変えるため、使う側で文字列に戻す）.
			$slot = (string) get_post_meta( $attachment_id, self::META_SLOT, true );
			if ( ! isset( $filled[ $slot ] ) ) {
				$filled[ $slot ] = (int) $attachment_id;
			}
		}
		ksort( $filled );
		return $filled;
	}

	/**
	 * 入れられた画像を枠ごとに返す.
	 *
	 * @param array<string, mixed> $input request_id を含む入力.
	 * @return array<string, mixed>|\WP_Error link_active・images。依頼が見つからなければエラー.
	 */
	public static function get_requested_images( $input ) {
		$request_id = (string) $input['request_id'];
		$user_id    = get_current_user_id();
		$record     = self::get_active_record( $request_id );
		$filled     = self::get_filled_slots( $request_id, $user_id );

		// 他のユーザーの依頼と、期限切れで画像も無い依頼は、区別せず同じエラーにする.
		if ( ( $record && (int) $record['user_id'] !== $user_id ) || ( ! $record && ! $filled ) ) {
			return AbilityCategory::vk_ai_connector_core_error( 'image_request_not_found', __( 'No image request was found for this request_id, or its link expired before any image was added. Call request-images again and give the user the new link.', 'vk-ai-connector-core' ), 404 );
		}

		// 期限内なら全部の枠を、期限切れなら画像が入った枠だけを返す.
		$images = array();
		foreach ( array_keys( $record ? $record['slots'] : $filled ) as $slot ) {
			$attachment_id = isset( $filled[ $slot ] ) ? $filled[ $slot ] : 0;
			$images[]      = array(
				'slot'   => (string) $slot,
				'label'  => $record ? $record['slots'][ $slot ]['label'] : get_the_title( $attachment_id ),
				'filled' => $attachment_id > 0,
				'image'  => $attachment_id ? ImageUpload::vk_ai_connector_core_format_attachment( $attachment_id ) : null,
			);
		}
		return array(
			'link_active' => (bool) $record,
			'images'      => $images,
		);
	}

	/**
	 * 画像を受け取る REST のルートを登録する.
	 *
	 * @return void
	 */
	public static function register_route() {
		register_rest_route(
			UploadToken::VK_AI_CONNECTOR_CORE_REST_NAMESPACE,
			'/image-request/(?P<token>[0-9a-f]{48})/(?P<slot>[0-9]{2})',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'handle_upload' ),
				'permission_callback' => array( self::class, 'check_upload' ),
			)
		);
	}

	/**
	 * 受け取ってよいリンク・枠かを確かめる.
	 *
	 * @param \WP_REST_Request $request リクエスト.
	 * @return true|\WP_Error 受け取ってよければ true.
	 */
	public static function check_upload( $request ) {
		$record = self::find( $request['token'] );
		if ( is_wp_error( $record ) ) {
			return $record;
		}
		if ( ! isset( $record['slots'][ $request['slot'] ] ) ) {
			return AbilityCategory::vk_ai_connector_core_error( 'invalid_image_slot', __( 'This link has no such image slot.', 'vk-ai-connector-core' ), 404 );
		}

		// リンクを知った人に大量の画像を登録されないよう、回数を制限する.
		$count = count( self::get_attachment_ids( self::get_request_id( $request['token'] ), (int) $record['user_id'] ) );
		if ( $count >= count( $record['slots'] ) * self::MAX_UPLOADS_PER_SLOT ) {
			return AbilityCategory::vk_ai_connector_core_error( 'too_many_images', __( 'Too many images were added with this link. Ask the AI for a new link.', 'vk-ai-connector-core' ), 429 );
		}
		return true;
	}

	/**
	 * 受け取った画像を、依頼したユーザーとして登録する.
	 *
	 * @param \WP_REST_Request $request リクエスト（本文が画像のバイト列）.
	 * @return \WP_REST_Response|\WP_Error 登録した枠の番号。問題があればエラー.
	 */
	public static function handle_upload( $request ) {
		$record = self::find( $request['token'] );
		if ( is_wp_error( $record ) ) {
			return $record;
		}
		$slot = (string) $request['slot'];

		// 登録の間だけ、依頼したユーザーとして動かす（画像の登録者を正しくするため）.
		$previous_user_id = get_current_user_id();
		wp_set_current_user( (int) $record['user_id'] );
		$image = self::register_slot_image( $request->get_body(), $slot, $record['slots'][ $slot ], self::get_request_id( $request['token'] ) );
		wp_set_current_user( $previous_user_id );

		if ( is_wp_error( $image ) ) {
			return $image;
		}
		return new \WP_REST_Response( array( 'slot' => $slot ), 201 );
	}

	/**
	 * 画像をメディアライブラリに登録し、依頼と枠に紐づける.
	 *
	 * @param string                $binary     画像のバイト列.
	 * @param string                $slot       枠の番号.
	 * @param array<string, string> $slot_data  枠の label・alt_text.
	 * @param string                $request_id 依頼の ID.
	 * @return array<string, mixed>|\WP_Error 登録した画像の情報。問題があればエラー.
	 */
	private static function register_slot_image( $binary, $slot, $slot_data, $request_id ) {
		// 貼り付けた画像にはファイル名が無いため、中身の形式から名前を決める. 画像でないものは register_image() が断る.
		$info       = '' === $binary ? false : @getimagesizefromstring( $binary ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- 壊れた画像で警告を出さないため.
		$extensions = array(
			'image/jpeg' => 'jpg',
			'image/png'  => 'png',
			'image/gif'  => 'gif',
			'image/webp' => 'webp',
		);
		$extension  = $info && isset( $extensions[ $info['mime'] ] ) ? $extensions[ $info['mime'] ] : 'jpg';

		$image = ImageUpload::vk_ai_connector_core_register_image(
			$binary,
			'image-' . wp_date( 'Ymd' ) . '-' . $slot . '.' . $extension,
			array(
				'max_bytes' => ImageUpload::vk_ai_connector_core_get_max_image_bytes( 'direct' ),
				'alt_text'  => $slot_data['alt_text'],
				'title'     => $slot_data['label'],
			)
		);
		if ( is_wp_error( $image ) ) {
			return $image;
		}
		update_post_meta( $image['id'], self::META_REQUEST, $request_id );
		update_post_meta( $image['id'], self::META_SLOT, $slot );
		return $image;
	}
}
