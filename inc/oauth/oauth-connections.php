<?php
/**
 * つないである AI（接続）の一覧の取得と、接続を切る処理.
 *
 * 接続は、WordPress 標準のアプリケーションパスワードとして保存されている。
 * 同梱ライブラリ wp-media/mcp-oauth が作ったものは、app_id（AI の発行元を示す URL）が https:// で始まる。
 *
 * @package vk-ai-connect
 */

defined( 'ABSPATH' ) || exit;

/**
 * アプリケーションパスワードが、OAuth でつないだ AI の接続かを返す.
 *
 * @param array $item アプリケーションパスワード 1 件分（WP_Application_Passwords の形式）.
 * @return bool 接続なら true.
 */
function vk_ai_connect_is_oauth_connection( $item ) {
	// 配列でなければ接続ではない.
	if ( ! is_array( $item ) ) {
		return false;
	}

	$app_id = isset( $item['app_id'] ) ? (string) $item['app_id'] : '';
	return 0 === strpos( $app_id, 'https://' );
}

/**
 * ログイン中のユーザーが、指定したユーザーの接続を見たり切ったりできるかを返す.
 *
 * 自分の接続は誰でも扱える。ほかのユーザーの接続は、そのユーザーを編集する権限（edit_user）が必要.
 *
 * @param int $user_id 接続の持ち主のユーザー ID.
 * @return bool できるなら true.
 */
function vk_ai_connect_can_manage_connections_of( $user_id ) {
	$user_id = (int) $user_id;
	if ( $user_id <= 0 || ! is_user_logged_in() ) {
		return false;
	}
	if ( get_current_user_id() === $user_id ) {
		return true;
	}
	return current_user_can( 'edit_user', $user_id );
}

/**
 * ログイン中のユーザーが見られる、つないである AI の一覧を返す.
 *
 * 管理者などほかのユーザーを編集できる人は、その人たちの分も含む。そうでなければ自分の分だけ.
 * 許可した日時の新しい順に並べる.
 *
 * @return array[] 接続の配列。各要素は user_id・user_name・uuid・name・created・last_used を持つ.
 */
function vk_ai_connect_get_connections() {
	if ( ! is_user_logged_in() ) {
		return array();
	}

	// 見られるユーザーの ID を集める。ほかのユーザーを編集できる人は、接続を持つユーザーを探す.
	$user_ids = array( get_current_user_id() );
	if ( current_user_can( 'edit_users' ) ) {
		$holders  = get_users(
			array(
				'meta_key'     => WP_Application_Passwords::USERMETA_KEY_APPLICATION_PASSWORDS, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- 接続を持つユーザーだけに絞るため.
				'meta_compare' => 'EXISTS',
				'fields'       => 'ID',
			)
		);
		$user_ids = array_unique( array_merge( $user_ids, array_map( 'intval', $holders ) ) );
	}

	// ユーザーごとに、OAuth の接続だけを取り出す.
	$connections = array();
	foreach ( $user_ids as $user_id ) {
		if ( ! vk_ai_connect_can_manage_connections_of( $user_id ) ) {
			continue;
		}
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			continue;
		}
		foreach ( WP_Application_Passwords::get_user_application_passwords( $user_id ) as $item ) {
			if ( ! vk_ai_connect_is_oauth_connection( $item ) ) {
				continue;
			}
			$connections[] = array(
				'user_id'   => (int) $user_id,
				'user_name' => $user->display_name,
				'uuid'      => (string) $item['uuid'],
				'name'      => (string) $item['name'],
				'created'   => (int) $item['created'],
				'last_used' => empty( $item['last_used'] ) ? 0 : (int) $item['last_used'],
			);
		}
	}

	// 許可した日時の新しい順に並べる.
	usort(
		$connections,
		static function ( $a, $b ) {
			return $b['created'] <=> $a['created'];
		}
	);
	return $connections;
}

/**
 * 接続を 1 件切る.
 *
 * 持ち主を扱える権限があり、かつ OAuth の接続であるものだけを削除する.
 * 削除するとライブラリが、その接続のトークンも使えなくする.
 *
 * @param int    $user_id 接続の持ち主のユーザー ID.
 * @param string $uuid    切る接続（アプリケーションパスワード）の UUID.
 * @return string|WP_Error 切った接続の名前。切れなかった場合は WP_Error.
 */
function vk_ai_connect_revoke_connection( $user_id, $uuid ) {
	// 権限を確かめる.
	if ( ! vk_ai_connect_can_manage_connections_of( $user_id ) ) {
		return new WP_Error( 'vk_ai_connect_forbidden', __( 'You are not allowed to disconnect this AI.', 'vk-ai-connect' ) );
	}

	// 存在して、OAuth の接続であることを確かめる.
	$item = WP_Application_Passwords::get_user_application_password( (int) $user_id, (string) $uuid );
	if ( ! vk_ai_connect_is_oauth_connection( $item ) ) {
		return new WP_Error( 'vk_ai_connect_not_found', __( 'This connection was not found. It may have already been disconnected.', 'vk-ai-connect' ) );
	}

	$result = WP_Application_Passwords::delete_application_password( (int) $user_id, (string) $uuid );
	if ( is_wp_error( $result ) ) {
		return $result;
	}
	return (string) $item['name'];
}

/**
 * ログイン中のユーザー自身の接続を、すべて切る.
 *
 * @return int|WP_Error 切った件数。ログインしていない場合は WP_Error.
 */
function vk_ai_connect_revoke_own_connections() {
	if ( ! is_user_logged_in() ) {
		return new WP_Error( 'vk_ai_connect_forbidden', __( 'You are not allowed to disconnect this AI.', 'vk-ai-connect' ) );
	}

	// 自分の接続を 1 件ずつ切る.
	$user_id = get_current_user_id();
	$count   = 0;
	foreach ( WP_Application_Passwords::get_user_application_passwords( $user_id ) as $item ) {
		if ( ! vk_ai_connect_is_oauth_connection( $item ) ) {
			continue;
		}
		$result = vk_ai_connect_revoke_connection( $user_id, (string) $item['uuid'] );
		if ( ! is_wp_error( $result ) ) {
			++$count;
		}
	}
	return $count;
}
