<?php
/**
 * 分類項目を作成・編集・削除する道具。
 *
 * @package vk-ai-connector-core
 */

namespace VektorInc\AiConnectorCore\Content;

use VektorInc\AiConnectorCore\Mcp\AbilityCategory;

/**
 * 分類項目の対象判定と操作を管理する。
 *
 * @internal
 */
class TermAbilities {
	/**
	 * AI が扱える投稿タイプに属する REST 公開分類を返す。
	 *
	 * @return string[] 分類名。
	 */
	public static function allowed_taxonomies() {
		$names = array();
		foreach ( PostTypes::vk_ai_connector_core_get_allowed_post_types() as $post_type ) {
			foreach ( get_object_taxonomies( $post_type, 'objects' ) as $taxonomy ) {
				if ( $taxonomy->show_in_rest ) {
					$names[] = $taxonomy->name;
				}
			}
		}
		return array_values( array_unique( $names ) );
	}

	/**
	 * 三つの項目操作を既存の公開経路に登録する。
	 *
	 * @return void
	 */
	public static function register() {
		$fields      = array(
			'taxonomy'    => array(
				'type'        => 'string',
				'description' => 'Taxonomy name from list-post-types, such as category or post_tag.',
			),
			'id'          => array(
				'type'        => 'integer',
				'minimum'     => 1,
				'description' => 'Term ID in this taxonomy.',
			),
			'name'        => array(
				'type'        => 'string',
				'minLength'   => 1,
				'description' => 'Term name.',
			),
			'slug'        => array(
				'type'        => 'string',
				'description' => 'URL slug.',
			),
			'description' => array(
				'type'        => 'string',
				'description' => 'Term description.',
			),
			'parent'      => array(
				'type'        => 'integer',
				'minimum'     => 0,
				'description' => 'Parent ID in the same hierarchical taxonomy; 0 means no parent.',
			),
			'confirmed'   => array(
				'type'        => 'boolean',
				'default'     => false,
				'description' => 'Set true only after asking a person to confirm permanent deletion of a used term or a term with children. 人に確認してから true を指定してください。',
			),
		);
		$definitions = array(
			'create' => array(
				'label'       => __( 'Create term', 'vk-ai-connector-core' ),
				'description' => __( 'Creates a term, or returns the existing ID for the same name and parent even if a different slug was requested.', 'vk-ai-connector-core' ),
				'fields'      => array( 'taxonomy', 'name', 'slug', 'description', 'parent' ),
				'required'    => array( 'taxonomy', 'name' ),
			),
			'update' => array(
				'label'       => __( 'Update term', 'vk-ai-connector-core' ),
				'description' => __( 'Updates only the supplied fields of a term and preserves its post assignments; at least one field is required.', 'vk-ai-connector-core' ),
				'fields'      => array( 'taxonomy', 'id', 'name', 'slug', 'description', 'parent' ),
				'required'    => array( 'taxonomy', 'id' ),
			),
			'delete' => array(
				'label'       => __( 'Delete term', 'vk-ai-connector-core' ),
				'description' => __( 'Permanently deletes a term, never its posts; default terms cannot be deleted, and used terms or terms with children require confirmation from a person.', 'vk-ai-connector-core' ),
				'fields'      => array( 'taxonomy', 'id', 'confirmed' ),
				'required'    => array( 'taxonomy', 'id' ),
			),
		);
		foreach ( $definitions as $operation => $definition ) {
			AbilityCategory::vk_ai_connector_core_register_ability(
				'vk-ai-connector-core/' . $operation . '-term',
				array(
					'label'               => $definition['label'],
					'description'         => $definition['description'],
					'input_schema'        => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'required'             => $definition['required'],
						'properties'           => array_intersect_key( $fields, array_flip( $definition['fields'] ) ),
					),
					'output_schema'       => array(
						'type'       => 'object',
						'properties' => array(
							'id'          => array( 'type' => 'integer' ),
							'taxonomy'    => array( 'type' => 'string' ),
							'name'        => array( 'type' => 'string' ),
							'slug'        => array( 'type' => 'string' ),
							'description' => array( 'type' => 'string' ),
							'parent'      => array( 'type' => 'integer' ),
							'created'     => array( 'type' => 'boolean' ),
							'deleted'     => array( 'type' => 'boolean' ),
							'post_count'  => array( 'type' => 'integer' ),
							'child_count' => array( 'type' => 'integer' ),
							'message'     => array( 'type' => 'string' ),
						),
					),
					'permission_callback' => static function ( $input ) use ( $operation ) {
						return self::can_operate( $input, $operation );
					},
					'execute_callback'    => array( self::class, $operation . '_term' ),
					'meta'                => array(
						'annotations' => array(
							'readonly'    => false,
							'destructive' => 'create' !== $operation,
							'idempotent'  => 'delete' !== $operation,
						),
					),
				)
			);
		}
	}

	/**
	 * 対象と WordPress 標準 REST API 相当の権限を検査する。
	 *
	 * @param array<string, mixed> $input 入力.
	 * @param string               $operation 操作.
	 * @return true|\WP_Error 許可またはエラー。
	 */
	public static function can_operate( $input, $operation ) {
		$name    = isset( $input['taxonomy'] ) ? $input['taxonomy'] : '';
		$allowed = self::allowed_taxonomies();
		if ( ! in_array( $name, $allowed, true ) ) {
			return AbilityCategory::vk_ai_connector_core_error(
				'invalid_taxonomy',
				/* translators: %s: requested taxonomy. */
				sprintf( __( 'The taxonomy "%s" is unavailable.', 'vk-ai-connector-core' ), $name ) . ' ' .
				/* translators: %s: usable taxonomy names. */
				sprintf( __( 'Usable taxonomies: %s.', 'vk-ai-connector-core' ), implode( ', ', $allowed ) ) . ' ' . __( 'Call list-post-types to see them.', 'vk-ai-connector-core' )
			);
		}
		$taxonomy = get_taxonomy( $name );
		if ( 'create' === $operation ) {
			$permitted = current_user_can( $taxonomy->hierarchical ? $taxonomy->cap->edit_terms : $taxonomy->cap->assign_terms );
		} else {
			$term = get_term( isset( $input['id'] ) ? (int) $input['id'] : 0, $name );
			if ( ! $term || is_wp_error( $term ) ) {
				return AbilityCategory::vk_ai_connector_core_error( 'invalid_term', __( 'The term ID does not exist in this taxonomy.', 'vk-ai-connector-core' ) . ' ' . __( 'Call list-post-types for valid IDs.', 'vk-ai-connector-core' ), 404 );
			}
			if ( 'delete' === $operation ) {
				$default_check = self::check_default_term( $term->term_id, $name );
				if ( is_wp_error( $default_check ) ) {
					return $default_check;
				}
			}
			$permitted = current_user_can( 'delete' === $operation ? 'delete_term' : 'edit_term', $term->term_id );
		}
		if ( ! $permitted ) {
			return AbilityCategory::vk_ai_connector_core_error(
				'forbidden',
				/* translators: 1: role names, 2: operation, 3: taxonomy name. */
				sprintf( __( 'The connected user (roles: %1$s) cannot %2$s terms in "%3$s".', 'vk-ai-connector-core' ), PostTypes::vk_ai_connector_core_get_current_roles_label(), $operation, $name ) . ' ' . __( 'Connect with a user permitted to perform this operation.', 'vk-ai-connector-core' ),
				403
			);
		}
		return true;
	}

	/**
	 * 親の存在と分類、循環を検査する。
	 *
	 * @param array<string, mixed> $input 入力.
	 * @return true|\WP_Error 妥当なら true。
	 */
	private static function validate_parent( $input ) {
		if ( ! isset( $input['parent'] ) ) {
			return true;
		}
		$parent = (int) $input['parent'];
		if ( ! is_taxonomy_hierarchical( $input['taxonomy'] ) || ( $parent && ! term_exists( $parent, $input['taxonomy'] ) ) ) {
			return AbilityCategory::vk_ai_connector_core_error( 'invalid_parent', __( 'Parent must be an existing term in the same hierarchical taxonomy, or 0 for no parent.', 'vk-ai-connector-core' ) . ' ' . __( 'Nothing was changed.', 'vk-ai-connector-core' ) );
		}
		// 祖先をたどり、自分自身や子孫への移動を変更前に断る.
		$seen = array();
		while ( $parent ) {
			if ( ( isset( $input['id'] ) && $parent === (int) $input['id'] ) || isset( $seen[ $parent ] ) ) {
				return AbilityCategory::vk_ai_connector_core_error( 'invalid_parent', __( 'A term cannot have itself or a descendant as its parent.', 'vk-ai-connector-core' ) . ' ' . __( 'Nothing was changed.', 'vk-ai-connector-core' ) );
			}
			$seen[ $parent ] = true;
			$term            = get_term( $parent, $input['taxonomy'] );
			$parent          = $term && ! is_wp_error( $term ) ? (int) $term->parent : 0;
		}
		return true;
	}

	/**
	 * 項目を作成し、同じ階層の同名項目は既存 ID を返す。
	 *
	 * @param array<string, mixed> $input 入力.
	 * @return array<string, mixed>|\WP_Error 項目と新規作成の有無。
	 */
	public static function create_term( $input ) {
		$valid = self::validate_parent( $input );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
		// 保存時と同じ名前に整え、明示的なスラッグがあっても重複を避ける.
		$name = wp_unslash( sanitize_term_field( 'name', wp_slash( $input['name'] ), 0, $input['taxonomy'], 'db' ) );
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 保存時の名前で同じ階層を照合し、取得フィルターによる欠落を避ける.
		$matches = $wpdb->get_results( $wpdb->prepare( "SELECT t.term_id, t.name FROM $wpdb->terms t INNER JOIN $wpdb->term_taxonomy tt ON t.term_id = tt.term_id WHERE tt.taxonomy = %s AND tt.parent = %d AND t.name = %s ORDER BY t.term_id", $input['taxonomy'], isset( $input['parent'] ) ? (int) $input['parent'] : 0, $name ) );
		// データベースの照合順序が同一視するアクセント違いは、コア同様に区別する.
		foreach ( $matches as $existing ) {
			if ( strtolower( $name ) === strtolower( $existing->name ) ) {
				return array_merge( self::summary( (int) $existing->term_id, $input['taxonomy'] ), array( 'created' => false ) );
			}
		}
		$args   = array_intersect_key( $input, array_flip( array( 'slug', 'description', 'parent' ) ) );
		$result = wp_insert_term( wp_slash( $input['name'] ), $input['taxonomy'], wp_slash( $args ) );
		if ( is_wp_error( $result ) ) {
			// 並行作成で WordPress が既存項目を見つけた場合も既存 ID とする.
			if ( 'term_exists' === $result->get_error_code() ) {
				return array_merge( self::summary( (int) $result->get_error_data(), $input['taxonomy'] ), array( 'created' => false ) );
			}
			return AbilityCategory::vk_ai_connector_core_error( 'term_create_failed', $result->get_error_message() );
		}
		return array_merge( self::summary( $result['term_id'], $input['taxonomy'] ), array( 'created' => true ) );
	}

	/**
	 * 指定された属性だけを編集する。
	 *
	 * @param array<string, mixed> $input 入力.
	 * @return array<string, mixed>|\WP_Error 更新した項目。
	 */
	public static function update_term( $input ) {
		$args = array_intersect_key( $input, array_flip( array( 'name', 'slug', 'description', 'parent' ) ) );
		if ( ! $args ) {
			return AbilityCategory::vk_ai_connector_core_error( 'no_term_changes', __( 'Supply at least one of name, slug, description or parent.', 'vk-ai-connector-core' ) . ' ' . __( 'Nothing was changed.', 'vk-ai-connector-core' ) );
		}
		$valid = self::validate_parent( $input );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
		$result = wp_update_term( $input['id'], $input['taxonomy'], wp_slash( $args ) );
		if ( is_wp_error( $result ) ) {
			return AbilityCategory::vk_ai_connector_core_error( 'term_update_failed', $result->get_error_message() );
		}
		return self::summary( $result['term_id'], $input['taxonomy'] );
	}

	/**
	 * 項目の属性を返す。
	 *
	 * @param int    $id 項目 ID.
	 * @param string $taxonomy 分類名.
	 * @return array<string, mixed> 項目。
	 */
	private static function summary( $id, $taxonomy ) {
		$term = get_term( $id, $taxonomy );
		return array(
			'id'          => (int) $term->term_id,
			'taxonomy'    => $term->taxonomy,
			'name'        => $term->name,
			'slug'        => $term->slug,
			'description' => $term->description,
			'parent'      => (int) $term->parent,
		);
	}

	/**
	 * 既定の項目の削除を、権限による拒否より具体的な理由で断る.
	 *
	 * @param int    $id 項目 ID.
	 * @param string $taxonomy 分類名.
	 * @return true|\WP_Error 既定以外なら true.
	 */
	private static function check_default_term( $id, $taxonomy ) {
		$default = (int) get_option( 'category' === $taxonomy ? 'default_category' : 'default_term_' . $taxonomy );
		if ( $id === $default ) {
			return AbilityCategory::vk_ai_connector_core_error( 'default_term', __( 'Default terms cannot be deleted, even with confirmation.', 'vk-ai-connector-core' ) . ' ' . __( 'Nothing was changed.', 'vk-ai-connector-core' ) );
		}
		return true;
	}

	/**
	 * 既定項目を保護し、使用記事と子項目の確認後に削除する。
	 *
	 * @param array<string, mixed> $input 入力.
	 * @return array<string, mixed>|\WP_Error 削除結果と影響件数。
	 */
	public static function delete_term( $input ) {
		$id            = (int) $input['id'];
		$taxonomy      = $input['taxonomy'];
		$default_check = self::check_default_term( $id, $taxonomy );
		if ( is_wp_error( $default_check ) ) {
			return $default_check;
		}
		$term = get_term( $id, $taxonomy );
		global $wpdb;
		// 件数の安全確認には取得フィルターを通さず、直接割り当てだけを数える.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 公開状態や取得フィルターに左右されず、削除直前の関連件数を調べる.
		$post_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT p.ID) FROM $wpdb->posts p INNER JOIN $wpdb->term_relationships tr ON p.ID = tr.object_id WHERE tr.term_taxonomy_id = %d AND p.post_status <> 'auto-draft' AND p.post_type <> 'revision'", $term->term_taxonomy_id ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 非公開の子項目も確認対象にする.
		$child_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $wpdb->term_taxonomy WHERE taxonomy = %s AND parent = %d", $taxonomy, $id ) );
		$message     = __( 'Deleting this term does not delete its posts.', 'vk-ai-connector-core' );
		if ( $child_count ) {
			/* translators: %d: new parent term ID, or 0 for the root. */
			$message .= ' ' . sprintf( __( 'Its direct children move up one level to parent ID %d.', 'vk-ai-connector-core' ), $term->parent );
		}
		// MCP 経由の文字列 false を確認済みと誤判定しないよう真偽値に変換する.
		$confirmed = rest_sanitize_boolean( $input['confirmed'] ?? false );
		if ( ( $post_count || $child_count ) && ! $confirmed ) {
			/* translators: 1: number of posts, 2: number of direct children. */
			$message = sprintf( __( 'This term is used by %1$d posts and has %2$d direct children.', 'vk-ai-connector-core' ), $post_count, $child_count ) . ' ' . __( 'Ask a person to confirm, then call delete-term with confirmed: true.', 'vk-ai-connector-core' ) . ' ' . $message;
			$error   = AbilityCategory::vk_ai_connector_core_error( 'term_confirmation_required', $message );
			$error->add_data(
				array(
					'status'      => 400,
					'post_count'  => $post_count,
					'child_count' => $child_count,
					'new_parent'  => (int) $term->parent,
				)
			);
			return $error;
		}
		$result = wp_delete_term( $id, $taxonomy );
		if ( is_wp_error( $result ) || ! $result ) {
			return AbilityCategory::vk_ai_connector_core_error( 'term_delete_failed', __( 'The term could not be deleted.', 'vk-ai-connector-core' ) . ' ' . __( 'Check the term in WordPress before retrying.', 'vk-ai-connector-core' ) );
		}
		return array(
			'id'          => $id,
			'taxonomy'    => $taxonomy,
			'deleted'     => true,
			'post_count'  => $post_count,
			'child_count' => $child_count,
			'parent'      => (int) $term->parent,
			'message'     => $message,
		);
	}
}
