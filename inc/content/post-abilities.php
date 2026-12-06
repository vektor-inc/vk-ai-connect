<?php
/**
 * 記事を取得する・下書きを作る・記事を書き換える道具（Ability）.
 *
 * @package vk-ai-connect
 */

defined( 'ABSPATH' ) || exit;

/**
 * 道具の名前（記事の取得）.
 */
const VK_AI_CONNECT_GET_POST_ABILITY = 'vk-ai-connect/get-post';

/**
 * 道具の名前（下書きの作成）.
 */
const VK_AI_CONNECT_CREATE_DRAFT_ABILITY = 'vk-ai-connect/create-draft';

/**
 * 道具の名前（記事の書き換え）.
 */
const VK_AI_CONNECT_UPDATE_POST_ABILITY = 'vk-ai-connect/update-post';

/**
 * 記事の取得・下書きの作成・記事の書き換えの3つの道具を登録する.
 *
 * @return void
 */
function vk_ai_connect_register_post_abilities() {
	$fields = vk_ai_connect_get_post_field_properties();

	// 取得用の戻り値の形（作成・書き換えの戻り値は、この一部）.
	$summary_properties = array(
		'id'          => array( 'type' => 'integer' ),
		'post_type'   => array( 'type' => 'string' ),
		'status'      => array( 'type' => 'string' ),
		'edit_url'    => array( 'type' => 'string' ),
		'preview_url' => array( 'type' => 'string' ),
	);

	vk_ai_connect_register_ability(
		VK_AI_CONNECT_GET_POST_ABILITY,
		array(
			'label'               => __( 'Get post', 'vk-ai-connect' ),
			'description'         => implode(
				' ',
				array(
					__( 'Returns one post by ID: title, content (block editor saved format), status, excerpt, slug, featured image ID, assigned term IDs, and the edit and preview URLs.', 'vk-ai-connect' ),
					__( 'Read-only: it changes nothing.', 'vk-ai-connect' ),
					__( 'Use it before update-post to read the current content; the connected user must be allowed to edit the post.', 'vk-ai-connect' ),
				)
			),
			'input_schema'        => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'required'             => array( 'id' ),
				'properties'           => array(
					'id' => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'description' => 'Post ID.',
					),
				),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array_merge(
					$summary_properties,
					array(
						'title'          => array( 'type' => 'string' ),
						'content'        => array( 'type' => 'string' ),
						'excerpt'        => array( 'type' => 'string' ),
						'slug'           => array( 'type' => 'string' ),
						'featured_media' => array( 'type' => 'integer' ),
						'terms'          => array( 'type' => 'object' ),
					)
				),
			),
			'execute_callback'    => 'vk_ai_connect_get_post',
			'permission_callback' => 'vk_ai_connect_can_edit_post_input',
			'meta'                => array(
				'annotations' => array(
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				),
			),
		)
	);

	vk_ai_connect_register_ability(
		VK_AI_CONNECT_CREATE_DRAFT_ABILITY,
		array(
			'label'               => __( 'Create draft', 'vk-ai-connect' ),
			'description'         => implode(
				' ',
				array(
					__( 'Creates a new post as a draft and returns its ID, edit URL and preview URL.', 'vk-ai-connect' ),
					__( 'It always creates a draft and never publishes: there is no status input, and a person must publish it in the editor.', 'vk-ai-connect' ),
					__( 'It does not create terms or upload images.', 'vk-ai-connect' ),
					__( 'Call list-post-types first for valid post types and term IDs, and upload-media or request-media-upload first if you need a featured image.', 'vk-ai-connect' ),
					__( 'The connected user must be allowed to create posts of that type.', 'vk-ai-connect' ),
				)
			),
			'input_schema'        => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'required'             => array( 'title' ),
				'properties'           => array_merge(
					array(
						'post_type' => array(
							'type'        => 'string',
							'default'     => 'post',
							'description' => 'Post type name, for example post or page. Defaults to post.',
						),
					),
					$fields
				),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => $summary_properties,
			),
			'execute_callback'    => 'vk_ai_connect_create_draft',
			'permission_callback' => 'vk_ai_connect_can_create_draft',
			'meta'                => array(
				'annotations' => array(
					'readonly'    => false,
					'destructive' => false,
					'idempotent'  => false,
				),
			),
		)
	);

	vk_ai_connect_register_ability(
		VK_AI_CONNECT_UPDATE_POST_ABILITY,
		array(
			'label'               => __( 'Update post', 'vk-ai-connect' ),
			'description'         => implode(
				' ',
				array(
					__( 'Rewrites an existing post, including a published one, and returns its ID, status, edit URL and preview URL.', 'vk-ai-connect' ),
					__( 'Fields you omit are left unchanged.', 'vk-ai-connect' ),
					__( 'The post status does not change: a draft stays a draft and a published post stays published, and its new content is live immediately.', 'vk-ai-connect' ),
					__( 'There is no status input and this tool never publishes or unpublishes.', 'vk-ai-connect' ),
					__( 'On post types with revisions enabled, a person can restore the earlier title, content and excerpt from the revision history; the slug, terms and featured image are not restored.', 'vk-ai-connect' ),
					__( 'It does not create terms or upload images. Call get-post first to read the current content.', 'vk-ai-connect' ),
				)
			),
			'input_schema'        => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'required'             => array( 'id' ),
				'properties'           => array_merge(
					array(
						'id' => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'ID of the post to rewrite.',
						),
					),
					$fields
				),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array_merge(
					$summary_properties,
					array(
						'updated_fields' => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
					)
				),
			),
			'execute_callback'    => 'vk_ai_connect_update_post',
			'permission_callback' => 'vk_ai_connect_can_edit_post_input',
			'meta'                => array(
				'annotations' => array(
					'readonly'    => false,
					'destructive' => true,
					'idempotent'  => true,
				),
			),
		)
	);
}
add_action( 'wp_abilities_api_init', 'vk_ai_connect_register_post_abilities' );

/**
 * 入力の id の記事を編集してよいユーザーかを返す（記事の取得・書き換えの権限チェック）.
 *
 * @param array<string, mixed>|null $input 道具の入力.
 * @return true|WP_Error 編集できるなら true。記事が無い・権限が無いときは同じ文言のエラー.
 */
function vk_ai_connect_can_edit_post_input( $input = null ) {
	$post_id = isset( $input['id'] ) ? (int) $input['id'] : 0;
	$post    = vk_ai_connect_get_editable_post( $post_id );
	return is_wp_error( $post ) ? $post : true;
}

/**
 * 入力の投稿タイプで、下書きを作ってよいユーザーかを返す.
 *
 * @param array<string, mixed>|null $input 道具の入力.
 * @return true|WP_Error 作成できるなら true.
 */
function vk_ai_connect_can_create_draft( $input = null ) {
	$post_type = vk_ai_connect_validate_post_type( isset( $input['post_type'] ) ? $input['post_type'] : 'post' );
	if ( is_wp_error( $post_type ) ) {
		return $post_type;
	}

	$post_type_object = get_post_type_object( $post_type );
	if ( ! current_user_can( $post_type_object->cap->create_posts ) ) {
		return vk_ai_connect_error(
			'forbidden',
			sprintf(
				/* translators: 1: roles of the connected user, 2: post type. */
				__( 'The connected user (roles: %1$s) is not allowed to create posts of the type "%2$s". Connect with a user whose role can create it, such as Author or Editor.', 'vk-ai-connect' ),
				vk_ai_connect_get_current_roles_label(),
				$post_type
			),
			403
		);
	}
	return true;
}

/**
 * 記事を1件返す.
 *
 * @param array<string, mixed> $input id（記事 ID）を含む入力.
 * @return array<string, mixed>|WP_Error 記事の内容。取得できなければエラー.
 */
function vk_ai_connect_get_post( $input ) {
	$post = vk_ai_connect_get_editable_post( isset( $input['id'] ) ? (int) $input['id'] : 0 );
	if ( is_wp_error( $post ) ) {
		return $post;
	}
	return vk_ai_connect_format_post_detail( $post );
}

/**
 * 下書きを作る。公開状態は入力で受け取らず、常に draft にする.
 *
 * @param array<string, mixed> $input title などを含む入力.
 * @return array<string, mixed>|WP_Error 作った記事の ID・状態・URL。失敗したらエラー.
 */
function vk_ai_connect_create_draft( $input ) {
	// 投稿タイプ・分類・アイキャッチを、記事を作る前に検査する.
	$post_type = vk_ai_connect_validate_post_type( isset( $input['post_type'] ) ? $input['post_type'] : 'post' );
	if ( is_wp_error( $post_type ) ) {
		return $post_type;
	}
	$terms = vk_ai_connect_validate_terms( $post_type, isset( $input['terms'] ) ? $input['terms'] : array() );
	if ( is_wp_error( $terms ) ) {
		return $terms;
	}
	$media_id = null;
	if ( isset( $input['featured_media'] ) ) {
		$media_id = vk_ai_connect_validate_featured_media( $post_type, $input['featured_media'] );
		if ( is_wp_error( $media_id ) ) {
			return $media_id;
		}
	}

	// 下書きとして保存する。本文の \ を壊さないよう wp_slash してから渡す.
	$postarr                = vk_ai_connect_build_postarr( $input );
	$postarr['post_type']   = $post_type;
	$postarr['post_status'] = 'draft';
	$post_id                = wp_insert_post( wp_slash( $postarr ), true );
	if ( is_wp_error( $post_id ) ) {
		return $post_id;
	}

	// 分類とアイキャッチを設定する.
	$assigned = vk_ai_connect_assign_terms( $post_id, $terms );
	if ( is_wp_error( $assigned ) ) {
		return $assigned;
	}
	if ( null !== $media_id ) {
		vk_ai_connect_apply_featured_media( $post_id, $media_id );
	}

	return vk_ai_connect_format_post_summary( $post_id );
}

/**
 * 記事を書き換える。指定された項目だけを変え、記事の状態は変えない.
 *
 * @param array<string, mixed> $input id と、変えたい項目を含む入力.
 * @return array<string, mixed>|WP_Error 記事の ID・状態・URL と変えた項目名。失敗したらエラー.
 */
function vk_ai_connect_update_post( $input ) {
	$post = vk_ai_connect_get_editable_post( isset( $input['id'] ) ? (int) $input['id'] : 0 );
	if ( is_wp_error( $post ) ) {
		return $post;
	}

	// ごみ箱の記事は書き換えない.
	if ( 'trash' === $post->post_status ) {
		return vk_ai_connect_error(
			'post_in_trash',
			sprintf(
				/* translators: %d: post ID. */
				__( 'The post %d is in the trash, so it cannot be rewritten. Ask a person to restore it from the trash first.', 'vk-ai-connect' ),
				$post->ID
			)
		);
	}

	// 指定された分類・アイキャッチを、書き換える前に検査する.
	$terms = vk_ai_connect_validate_terms( $post->post_type, isset( $input['terms'] ) ? $input['terms'] : array() );
	if ( is_wp_error( $terms ) ) {
		return $terms;
	}
	$media_id = null;
	if ( isset( $input['featured_media'] ) ) {
		$media_id = vk_ai_connect_validate_featured_media( $post->post_type, $input['featured_media'] );
		if ( is_wp_error( $media_id ) ) {
			return $media_id;
		}
	}

	// 指定された項目だけを渡し、保存の前後で記事の状態が変わらないようにする.
	$postarr = vk_ai_connect_build_postarr( $input );
	if ( ! empty( $postarr ) ) {
		$postarr['ID'] = $post->ID;
		$result        = vk_ai_connect_update_post_keeping_status( $postarr, $post );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
	}
	$assigned = vk_ai_connect_assign_terms( $post->ID, $terms );
	if ( is_wp_error( $assigned ) ) {
		return $assigned;
	}
	if ( null !== $media_id ) {
		vk_ai_connect_apply_featured_media( $post->ID, $media_id );
	}

	// 変えた項目の名前を、入力の指定順で返す.
	$updated_fields = array_values( array_intersect( array( 'title', 'content', 'excerpt', 'slug', 'terms', 'featured_media' ), array_keys( $input ) ) );
	return array_merge(
		vk_ai_connect_format_post_summary( $post->ID ),
		array( 'updated_fields' => $updated_fields )
	);
}

/**
 * 記事の状態を変えずに、記事を更新する.
 *
 * 注意: post_status を渡さなくても、WordPress は予約時刻が近い（60 秒未満）予約投稿を公開に変える。
 * それを防ぐため、この記事を保存している間だけ、保存前の状態に戻すフィルターを付ける.
 *
 * @param array<string, mixed> $postarr スラッシュ処理前の投稿データ（ID を含む）.
 * @param WP_Post              $post    更新前の記事.
 * @return int|WP_Error 記事 ID。失敗したらエラー.
 */
function vk_ai_connect_update_post_keeping_status( $postarr, $post ) {
	$keep_status = static function ( $data, $parsed_postarr ) use ( $post ) {
		if ( isset( $parsed_postarr['ID'] ) && (int) $parsed_postarr['ID'] === (int) $post->ID ) {
			$data['post_status'] = $post->post_status;
		}
		return $data;
	};
	add_filter( 'wp_insert_post_data', $keep_status, 100, 2 );

	// 保存が失敗しても必ずフィルターを外す.
	try {
		return wp_update_post( wp_slash( $postarr ), true );
	} finally {
		remove_filter( 'wp_insert_post_data', $keep_status, 100 );
	}
}
