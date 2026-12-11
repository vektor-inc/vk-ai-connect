<?php
/**
 * 記事の取得・作成・書き換えで共通に使う、入力の検査と戻り値の整形.
 *
 * @package vk-ai-connector-core
 */

namespace VektorInc\AiConnectorCore\Content;

/**
 * 内部用の機能クラス。
 *
 * @internal
 */
class PostFields {
	/**
	 * 記事の項目（タイトル・本文など）の入力スキーマの部品を返す.
	 *
	 * @return array<string, array<string, mixed>> JSON Schema の properties に使う配列.
	 * @internal
	 */
	public static function vk_ai_connector_core_get_post_field_properties() {
		return array(
			'title'          => array(
				'type'        => 'string',
				'minLength'   => 1,
				'description' => 'Post title (plain text).',
			),
			'content'        => array(
				'type'        => 'string',
				'description' => 'Post content in the block editor saved format (HTML with block comments such as <!-- wp:paragraph -->). Pass it as-is.',
			),
			'excerpt'        => array(
				'type'        => 'string',
				'description' => 'Post excerpt (plain text).',
			),
			'slug'           => array(
				'type'        => 'string',
				'description' => 'Post slug (the URL part). WordPress sanitizes it.',
			),
			'terms'          => array(
				'type'                 => 'object',
				'description'          => 'Terms to assign, as taxonomy name to an array of existing term IDs, for example {"category": [12, 15]}. Get the IDs from list-post-types. Use create-term first to create missing terms. For a taxonomy you list, the assigned terms are replaced by exactly these IDs.',
				'additionalProperties' => array(
					'type'  => 'array',
					'items' => array( 'type' => 'integer' ),
				),
			),
			'featured_media' => array(
				'type'        => 'integer',
				'minimum'     => 0,
				'description' => 'Attachment ID of the featured image. It must be an image in the media library and the post type must support featured images. 0 removes the featured image (update-post only).',
			),
		);
	}

	/**
	 * 入力から、wp_insert_post / wp_update_post に渡す項目だけを取り出す.
	 *
	 * 指定されなかった項目は配列に入れない（書き換えのとき、指定外の項目を変えないため）。
	 * スラッシュの処理（wp_slash）は呼び出し側で行う.
	 *
	 * @param array<string, mixed> $input 道具の入力.
	 * @return array<string, string> 投稿データ（post_title・post_content・post_excerpt・post_name のうち指定されたもの）.
	 * @internal
	 */
	public static function vk_ai_connector_core_build_postarr( $input ) {
		$map     = array(
			'title'   => 'post_title',
			'content' => 'post_content',
			'excerpt' => 'post_excerpt',
			'slug'    => 'post_name',
		);
		$postarr = array();
		foreach ( $map as $input_key => $post_key ) {
			if ( isset( $input[ $input_key ] ) ) {
				$postarr[ $post_key ] = (string) $input[ $input_key ];
			}
		}
		return $postarr;
	}

	/**
	 * 「記事が無い」と「編集権限が無い」で共通のエラーを返す.
	 *
	 * 他人の記事が存在するかを漏らさないよう、2つの場合で同じ文言にする.
	 *
	 * @param int $post_id 指定された記事 ID.
	 * @return \WP_Error エラー.
	 * @internal
	 */
	public static function vk_ai_connector_core_post_not_editable_error( $post_id ) {
		return \VektorInc\AiConnectorCore\Mcp\AbilityCategory::vk_ai_connector_core_error(
			'post_not_editable',
			sprintf(
			/* translators: %d: post ID. */
				__( 'No post with ID %d exists, or the connected user is not allowed to edit it. Check the ID, or connect with a user whose role can edit this post (for example Editor).', 'vk-ai-connector-core' ),
				(int) $post_id
			),
			404
		);
	}

	/**
	 * 現在のユーザーが編集できる、AI の扱える対象の記事を取得する.
	 *
	 * @param int $post_id 記事 ID.
	 * @return WP_Post|\WP_Error 記事。無い・対象外の投稿タイプ・編集権限が無いときは同じ文言のエラー.
	 * @internal
	 */
	public static function vk_ai_connector_core_get_editable_post( $post_id ) {
		$post = get_post( (int) $post_id );
		if ( ! $post || ! \VektorInc\AiConnectorCore\Content\PostTypes::vk_ai_connector_core_is_allowed_post_type( $post->post_type ) || ! current_user_can( 'edit_post', $post->ID ) ) {
			return self::vk_ai_connector_core_post_not_editable_error( $post_id );
		}
		return $post;
	}

	/**
	 * 入力の投稿タイプを検査して、使う投稿タイプの名前を返す.
	 *
	 * @param string $post_type 投稿タイプの名前.
	 * @return string|\WP_Error 投稿タイプの名前。対象外ならエラー.
	 * @internal
	 */
	public static function vk_ai_connector_core_validate_post_type( $post_type ) {
		if ( \VektorInc\AiConnectorCore\Content\PostTypes::vk_ai_connector_core_is_allowed_post_type( $post_type ) ) {
			return $post_type;
		}
		return \VektorInc\AiConnectorCore\Mcp\AbilityCategory::vk_ai_connector_core_error(
			'invalid_post_type',
			sprintf(
			/* translators: 1: requested post type, 2: comma-separated list of allowed post types. */
				__( 'The post type "%1$s" cannot be used. Use one of: %2$s. Call list-post-types to see what the connected user can create.', 'vk-ai-connector-core' ),
				is_string( $post_type ) ? $post_type : '',
				implode( ', ', \VektorInc\AiConnectorCore\Content\PostTypes::vk_ai_connector_core_get_allowed_post_types() )
			)
		);
	}

	/**
	 * 分類の指定を検査する.
	 *
	 * 分類が投稿タイプで使えること、割り当て権限があること、項目が実在することを確かめる。項目は新しく作らない.
	 *
	 * @param string                           $post_type 投稿タイプの名前.
	 * @param array<string, array<int, mixed>> $terms     分類名から項目 ID の配列への対応.
	 * @return array<string, int[]>|\WP_Error 検査済みの対応。問題があればエラー.
	 * @internal
	 */
	public static function vk_ai_connector_core_validate_terms( $post_type, $terms ) {
		$validated = array();
		foreach ( (array) $terms as $taxonomy_name => $term_ids ) {
			$taxonomy_name = (string) $taxonomy_name;
			$taxonomy      = get_taxonomy( $taxonomy_name );

			// 分類が無い、または投稿タイプで使えない.
			if ( ! $taxonomy || ! in_array( $taxonomy_name, get_object_taxonomies( $post_type ), true ) ) {
				return \VektorInc\AiConnectorCore\Mcp\AbilityCategory::vk_ai_connector_core_error(
					'invalid_taxonomy',
					sprintf(
					/* translators: 1: taxonomy name, 2: post type, 3: comma-separated list of usable taxonomies. */
						__( 'The taxonomy "%1$s" cannot be used on the post type "%2$s". Usable taxonomies: %3$s. Call list-post-types to see them.', 'vk-ai-connector-core' ),
						$taxonomy_name,
						$post_type,
						implode( ', ', get_object_taxonomies( $post_type ) )
					)
				);
			}

			// 割り当て権限が無い.
			if ( ! current_user_can( $taxonomy->cap->assign_terms ) ) {
				return \VektorInc\AiConnectorCore\Mcp\AbilityCategory::vk_ai_connector_core_error(
					'cannot_assign_terms',
					sprintf(
					/* translators: 1: taxonomy name, 2: comma-separated role names of the connected user. */
						__( 'The connected user (roles: %2$s) is not allowed to assign terms of the taxonomy "%1$s". Remove it from "terms", or connect with a user whose role can assign these terms.', 'vk-ai-connector-core' ),
						$taxonomy_name,
						\VektorInc\AiConnectorCore\Content\PostTypes::vk_ai_connector_core_get_current_roles_label()
					),
					403
				);
			}

			// 項目が実在するかを1つずつ確かめる。無ければ作らずに断る.
			$ids = array();
			foreach ( (array) $term_ids as $term_id ) {
				if ( ! is_int( $term_id ) || ! term_exists( $term_id, $taxonomy_name ) ) {
					return \VektorInc\AiConnectorCore\Mcp\AbilityCategory::vk_ai_connector_core_error(
						'term_not_found',
						sprintf(
						/* translators: 1: term ID, 2: taxonomy name. */
							__( 'The term ID %1$s does not exist in the taxonomy "%2$s".', 'vk-ai-connector-core' ),
							is_scalar( $term_id ) ? (string) $term_id : gettype( $term_id ),
							$taxonomy_name
						) . ' ' . __( 'Call list-post-types to get valid IDs, or create-term to create the missing term first.', 'vk-ai-connector-core' )
					);
				}
				$ids[] = $term_id;
			}
			$validated[ $taxonomy_name ] = $ids;
		}
		return $validated;
	}

	/**
	 * アイキャッチ画像の指定を検査する.
	 *
	 * 0 は「外す」の意味で通す。それ以外は、画像の添付ファイルであることと、投稿タイプがアイキャッチに対応することを確かめる.
	 *
	 * @param string $post_type 投稿タイプの名前.
	 * @param int    $media_id  添付ファイルの ID.
	 * @return int|\WP_Error 検査済みの ID。問題があればエラー.
	 * @internal
	 */
	public static function vk_ai_connector_core_validate_featured_media( $post_type, $media_id ) {
		$media_id = (int) $media_id;
		if ( 0 === $media_id ) {
			return 0;
		}

		if ( ! post_type_supports( $post_type, 'thumbnail' ) ) {
			return \VektorInc\AiConnectorCore\Mcp\AbilityCategory::vk_ai_connector_core_error(
				'featured_image_unsupported',
				sprintf(
				/* translators: %s: post type. */
					__( 'The post type "%s" does not support a featured image. Remove "featured_media" from the input.', 'vk-ai-connector-core' ),
					$post_type
				)
			);
		}

		if ( 'attachment' !== get_post_type( $media_id ) || ! wp_attachment_is_image( $media_id ) ) {
			return \VektorInc\AiConnectorCore\Mcp\AbilityCategory::vk_ai_connector_core_error(
				'invalid_featured_media',
				sprintf(
				/* translators: %d: attachment ID. */
					__( 'The ID %d is not an image in the media library, so it cannot be a featured image. Register an image with upload-media or request-media-upload and use the returned ID.', 'vk-ai-connector-core' ),
					$media_id
				)
			);
		}
		return $media_id;
	}

	/**
	 * 記事に分類の項目を割り当てる（指定した分類は、指定した ID に置き換わる）.
	 *
	 * @param int                  $post_id 記事 ID.
	 * @param array<string, int[]> $terms   検査済みの分類名から項目 ID への対応.
	 * @return true|\WP_Error 成功なら true.
	 * @internal
	 */
	public static function vk_ai_connector_core_assign_terms( $post_id, $terms ) {
		foreach ( $terms as $taxonomy_name => $term_ids ) {
			// 整数の ID として渡す（タグのような非階層の分類でも名前として扱われないようにする）.
			$result = wp_set_object_terms( $post_id, $term_ids, $taxonomy_name );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}
		return true;
	}

	/**
	 * 記事に、アイキャッチ画像を設定する（0 なら外す）.
	 *
	 * @param int $post_id  記事 ID.
	 * @param int $media_id 検査済みの添付ファイル ID.
	 * @return void
	 * @internal
	 */
	public static function vk_ai_connector_core_apply_featured_media( $post_id, $media_id ) {
		if ( 0 === $media_id ) {
			delete_post_thumbnail( $post_id );
			return;
		}
		set_post_thumbnail( $post_id, $media_id );
	}

	/**
	 * 編集画面とプレビューの URL を返す.
	 *
	 * @param WP_Post $post 記事.
	 * @return array{edit_url: string, preview_url: string} 編集画面 URL とプレビュー URL.
	 * @internal
	 */
	public static function vk_ai_connector_core_get_post_urls( $post ) {
		$edit_url    = get_edit_post_link( $post->ID, 'raw' );
		$preview_url = get_preview_post_link( $post );
		return array(
			'edit_url'    => $edit_url ? $edit_url : '',
			'preview_url' => $preview_url ? $preview_url : '',
		);
	}

	/**
	 * 作成・書き換えの戻り値（ID・状態・URL）を作る.
	 *
	 * @param int $post_id 記事 ID.
	 * @return array<string, mixed> id・post_type・status・edit_url・preview_url.
	 * @internal
	 */
	public static function vk_ai_connector_core_format_post_summary( $post_id ) {
		$post = get_post( $post_id );
		return array_merge(
			array(
				'id'        => (int) $post->ID,
				'post_type' => $post->post_type,
				'status'    => $post->post_status,
			),
			self::vk_ai_connector_core_get_post_urls( $post )
		);
	}

	/**
	 * 取得用の戻り値（本文などを含む）を作る.
	 *
	 * @param WP_Post $post 記事.
	 * @return array<string, mixed> 記事の内容.
	 * @internal
	 */
	public static function vk_ai_connector_core_format_post_detail( $post ) {
		// 分類ごとの項目 ID を集める。空でも JSON ではオブジェクトになるよう stdClass にする.
		$terms = array();
		foreach ( get_object_taxonomies( $post->post_type, 'objects' ) as $taxonomy ) {
			if ( ! $taxonomy->show_in_rest ) {
				continue;
			}
			$ids = wp_get_object_terms( $post->ID, $taxonomy->name, array( 'fields' => 'ids' ) );
			if ( is_array( $ids ) && ! empty( $ids ) ) {
				$terms[ $taxonomy->name ] = array_map( 'intval', $ids );
			}
		}

		return array_merge(
			self::vk_ai_connector_core_format_post_summary( $post->ID ),
			array(
				'title'          => $post->post_title,
				'content'        => $post->post_content,
				'excerpt'        => $post->post_excerpt,
				'slug'           => $post->post_name,
				'featured_media' => (int) get_post_thumbnail_id( $post->ID ),
				'terms'          => (object) $terms,
			)
		);
	}
}
