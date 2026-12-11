<?php
/**
 * ユーザーごとの AI 操作許可。
 *
 * @package vk-ai-connector-core
 */

namespace VektorInc\AiConnectorCore\Permissions;

/**
 * 操作項目、保存値、道具の認可を管理する。
 *
 * @internal
 */
class AiPermissions {
	/**
	 * 操作項目を返す。
	 *
	 * @return array<string, array<string, string>> 項目の定義。
	 */
	public static function items() {
		return array(
			'draft'       => array(
				'group' => 'Posts',
				'label' => __( 'Create or rewrite drafts', 'vk-ai-connector-core' ),
				'note'  => '',
			),
			'live'        => array(
				'group' => 'Posts',
				'label' => __( 'Rewrite published posts', 'vk-ai-connector-core' ),
				'note'  => __( 'Changes appear on the site immediately. Scheduled and private posts are included.', 'vk-ai-connector-core' ),
			),
			'publish'     => array(
				'group' => 'Posts',
				'label' => __( 'Publish drafts', 'vk-ai-connector-core' ),
				'note'  => __( 'Published posts appear on the site immediately.', 'vk-ai-connector-core' ),
			),
			'trash'       => array(
				'group' => 'Posts',
				'label' => __( 'Move posts to the trash', 'vk-ai-connector-core' ),
				'note'  => __( 'Published posts disappear from the site. Posts in the trash can be restored by a person.', 'vk-ai-connector-core' ),
			),
			'term_write'  => array(
				'group' => 'Terms',
				'label' => __( 'Create or edit terms', 'vk-ai-connector-core' ),
				'note'  => '',
			),
			'term_delete' => array(
				'group' => 'Terms',
				'label' => __( 'Delete terms', 'vk-ai-connector-core' ),
				'note'  => __( 'This cannot be undone.', 'vk-ai-connector-core' ),
			),
			'image'       => array(
				'group' => 'Images',
				'label' => __( 'Upload images', 'vk-ai-connector-core' ),
				'note'  => '',
			),
		);
	}

	/**
	 * サイトごとのユーザーメタキーを返す。
	 *
	 * @return string メタキー。
	 */
	public static function meta_key() {
		return 'vk_ai_connector_core_ai_permissions_' . get_current_blog_id();
	}

	/**
	 * 保存値を読み、壊れた値は拒否設定にする。
	 *
	 * @param int $user_id ユーザー ID.
	 * @return array<string, mixed> 設定。
	 */
	public static function get( $user_id ) {
		$key = self::meta_key();
		if ( ! metadata_exists( 'user', $user_id, $key ) ) {
			return array(
				'version' => 1,
				'mode'    => 'all',
				'allowed' => array(),
			);
		}
		$value = get_user_meta( $user_id, $key, true );
		if ( ! is_array( $value ) || ! isset( $value['version'], $value['mode'], $value['allowed'] ) || 1 !== $value['version'] || ! in_array( $value['mode'], array( 'all', 'select' ), true ) || ! is_array( $value['allowed'] ) ) {
			return array(
				'version' => 1,
				'mode'    => 'select',
				'allowed' => array(),
			);
		}
		if ( count( array_filter( $value['allowed'], 'is_string' ) ) !== count( $value['allowed'] ) ) {
			return array(
				'version' => 1,
				'mode'    => 'select',
				'allowed' => array(),
			);
		}
		$value['allowed'] = array_values( array_intersect( array_keys( self::items() ), array_filter( $value['allowed'], 'is_string' ) ) );
		return $value;
	}

	/**
	 * 入力を既知の項目だけに整えて保存する。
	 *
	 * @param int                  $user_id ユーザー ID.
	 * @param string               $mode    モード.
	 * @param array<string, mixed> $allowed 許可する項目.
	 * @return void
	 */
	public static function save( $user_id, $mode, $allowed ) {
		$keys = array_keys( self::items() );
		update_user_meta(
			$user_id,
			self::meta_key(),
			array(
				'version' => 1,
				'mode'    => 'all' === $mode ? 'all' : 'select',
				'allowed' => array_values( array_intersect( $keys, array_filter( $allowed, 'is_string' ) ) ),
			)
		);
	}

	/**
	 * 指定した項目をユーザーが AI に任せているかを返す。
	 *
	 * @param int    $user_id ユーザー ID.
	 * @param string $item    項目キー.
	 * @return bool 許可されている場合は true。
	 */
	public static function allows( $user_id, $item ) {
		if ( ! isset( self::items()[ $item ] ) ) {
			return false;
		}
		$settings = self::get( $user_id );
		return 'all' === $settings['mode'] || in_array( $item, $settings['allowed'], true );
	}

	/**
	 * 道具の操作と記事状態から項目を選ぶ。
	 *
	 * @param string               $name  道具名.
	 * @param array<string, mixed> $input 入力.
	 * @return string|null 項目キー。読み取りは null、未知の道具は空文字。
	 */
	public static function item_for_ability( $name, $input ) {
		$operation = substr( $name, strlen( 'vk-ai-connector-core/' ) );
		$map       = array(
			'create-term'          => 'term_write',
			'update-term'          => 'term_write',
			'delete-term'          => 'term_delete',
			'create-draft'         => 'draft',
			'publish-post'         => 'publish',
			'trash-post'           => 'trash',
			'upload-media'         => 'image',
			'request-media-upload' => 'image',
			'request-images'       => 'image',
		);
		if ( in_array( $operation, array( 'get-post', 'list-post-types', 'get-site-info', 'get-requested-images' ), true ) ) {
			return null;
		}
		if ( 'update-post' === $operation ) {
			$post = get_post( isset( $input['id'] ) ? (int) $input['id'] : 0 );
			return $post && in_array( $post->post_status, array( 'draft', 'pending', 'auto-draft' ), true ) ? 'draft' : 'live';
		}
		return isset( $map[ $operation ] ) ? $map[ $operation ] : '';
	}

	/**
	 * 不許可の説明を WP_Error で返す。
	 *
	 * @param int    $user_id ユーザー ID.
	 * @param string $item    項目キー.
	 * @return \WP_Error 不許可エラー。
	 */
	public static function denied( $user_id, $item ) {
		$user        = get_userdata( $user_id );
		$items       = self::items();
		$label       = isset( $items[ $item ] ) ? $items[ $item ]['label'] : __( 'This operation', 'vk-ai-connector-core' );
		$profile_url = admin_url( 'profile.php#vk-ai-connector-core-connections' );
		$edit_url    = admin_url( 'user-edit.php?user_id=' . (int) $user_id . '#vk-ai-connector-core-connections' );
		/* translators: 1: connected user's name, 2: operation label. */
		$message  = sprintf( __( 'AI connected as %1$s is not allowed to %2$s on this site.', 'vk-ai-connector-core' ), $user ? $user->display_name : '', $label );
		$message .= ' ' . __( 'Nothing was changed.', 'vk-ai-connector-core' );
		/* translators: %s: operation label. */
		$message .= ' ' . sprintf( __( 'The user can enable "%s" under AI Connections on their profile, or an administrator can enable it on the user edit screen.', 'vk-ai-connector-core' ), $label );
		/* translators: 1: profile URL, 2: user edit URL. */
		$message .= ' ' . sprintf( __( 'User: %1$s Administrator: %2$s', 'vk-ai-connector-core' ), $profile_url, $edit_url );
		$message .= ' ' . __( 'AI cannot change this setting.', 'vk-ai-connector-core' );
		$message .= ' ' . __( 'Ask a person to perform the operation in the editor if urgent.', 'vk-ai-connector-core' );
		return new \WP_Error( 'vk_ai_connector_core_ai_operation_denied', $message, array( 'status' => 403 ) );
	}
}
