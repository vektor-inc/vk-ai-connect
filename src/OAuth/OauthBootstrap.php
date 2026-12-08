<?php
/**
 * ログインして「許可」でつなぐ手続き（OAuth）の起動と、つなぐ前のチェック.
 *
 * 手続きの本体は同梱ライブラリ wp-media/mcp-oauth が持つ。ここでは起動・信頼する AI の追加・
 * アプリケーションパスワード（WordPress 標準の、外部アプリ用のパスワード）が使えないときの停止だけを行う.
 *
 * @package vk-ai-connector-core
 */

namespace VektorInc\AiConnectorCore\OAuth;

/**
 * 内部用の機能クラス。
 *
 * @internal
 */
class OauthBootstrap {
	/**
	 * OAuth のライブラリを起動する.
	 *
	 * MCP Adapter の読み込み（plugins_loaded の優先度 10）より後の優先度 11 で呼ぶ。
	 * ライブラリが読み込めていない・MCP Adapter が無い場合は何もしない.
	 *
	 * @return bool 起動を依頼できたら true。ライブラリが使えなければ false.
	 * @internal
	 */
	public static function vk_ai_connector_core_boot_oauth() {
		// どちらかのライブラリが無ければ何もしない.
		if ( ! class_exists( '\WPMedia\MCP\OAuth\Bootstrap' ) || ! class_exists( '\WP\MCP\Core\McpAdapter' ) ) {
			return false;
		}

		\WPMedia\MCP\OAuth\Bootstrap::instance();
		return true;
	}

	/**
	 * Codex の発行元（chatgpt.com）を、信頼済みの発行元に加える.
	 *
	 * 加えないと、許可画面に「未検証」の扱いが出て、つなげない.
	 *
	 * @param array $publishers ライブラリが信頼している発行元の一覧.
	 * @return array Codex を加えた一覧.
	 * @internal
	 */
	public static function vk_ai_connector_core_add_trusted_publishers( $publishers ) {
		// 配列以外が渡されても壊れないようにする.
		if ( ! is_array( $publishers ) ) {
			$publishers = array();
		}

		$publishers['openai-codex'] = array(
			'client_ids' => array( 'https://chatgpt.com/oauth/codex/client.json' ),
			'host'       => 'chatgpt.com',
		);
		return $publishers;
	}

	/**
	 * アプリケーションパスワードが使えない範囲（サイト全体か、ユーザー単位か）を返す.
	 *
	 * 「AI との接続」画面の上の警告と、接続の診断が、同じ判定を使うための関数.
	 *
	 * @param int $user_id 確かめるユーザーの ID。0 ならサイト全体だけを確かめる.
	 * @return string 使えない範囲。site（サイト全体）・user（そのユーザー）・使えるなら空文字.
	 * @internal
	 */
	public static function vk_ai_connector_core_get_application_passwords_blocked_scope( $user_id = 0 ) {
		// サイト全体で使えるかを確かめる.
		if ( ! wp_is_application_passwords_available() ) {
			return 'site';
		}

		// ユーザーが使えるかを確かめる.
		$user = $user_id > 0 ? get_userdata( $user_id ) : false;
		if ( $user && ! wp_is_application_passwords_available_for_user( $user ) ) {
			return 'user';
		}

		return '';
	}

	/**
	 * アプリケーションパスワードが使えないために、AI をつなげない理由を返す.
	 *
	 * サイト全体で使えない場合と、ユーザー単位で使えない場合を見分ける。
	 * ライブラリは、使えない設定でも許可の手続きを進めてしまう（wp-media/mcp-oauth の issue #73）ため、
	 * つなぐ前にこちらで止める.
	 *
	 * @param int $user_id 確かめるユーザーの ID。0 ならサイト全体だけを確かめる.
	 * @return string つなげない理由（画面に出す文）。つなげるなら空文字.
	 * @internal
	 */
	public static function vk_ai_connector_core_get_oauth_blocked_reason( $user_id = 0 ) {
		$scope = self::vk_ai_connector_core_get_application_passwords_blocked_scope( $user_id );

		if ( 'site' === $scope ) {
			return \VektorInc\AiConnectorCore\OAuth\OauthConsentText::vk_ai_connector_core_join_sentences(
				array(
					__( 'This site cannot use application passwords, which AI needs to connect.', 'vk-ai-connector-core' ),
					__( 'The site may not be served over HTTPS, or a plugin or setting may have turned the feature off.', 'vk-ai-connector-core' ),
					__( 'Please ask the site administrator to check.', 'vk-ai-connector-core' ),
				)
			);
		}

		if ( 'user' === $scope ) {
			return \VektorInc\AiConnectorCore\OAuth\OauthConsentText::vk_ai_connector_core_join_sentences(
				array(
					__( 'Application passwords, which AI needs to connect, are turned off for your user.', 'vk-ai-connector-core' ),
					__( 'Please ask the site administrator to check.', 'vk-ai-connector-core' ),
				)
			);
		}

		return '';
	}

	/**
	 * 許可の手続きの途中で、つなげない理由があれば止めて画面に出す.
	 *
	 * ライブラリの手続き（template_redirect の優先度 10）より前に動く必要があるため、優先度 5 に登録している.
	 *
	 * @return void
	 * @internal
	 */
	public static function vk_ai_connector_core_block_oauth_when_unavailable() {
		// 許可の手続きの画面以外では何もしない.
		$endpoint = (string) get_query_var( 'mcp_oauth_endpoint', '' );
		if ( ! in_array( $endpoint, array( 'authorize', 'authorize-callback', 'consent' ), true ) ) {
			return;
		}

		// つなげる状態なら、ライブラリに任せる.
		$reason = self::vk_ai_connector_core_get_oauth_blocked_reason( is_user_logged_in() ? get_current_user_id() : 0 );
		if ( '' === $reason ) {
			return;
		}

		wp_die(
			esc_html( $reason ),
			esc_html__( 'Cannot connect AI', 'vk-ai-connector-core' ),
			array( 'response' => 403 )
		);
	}

	/**
	 * 許可の手続きと発見用の文書の URL に、末尾のスラッシュを足す転送をしない.
	 *
	 * パーマリンクが「/投稿名/」の形だと、WordPress は /.well-known/oauth-protected-resource を
	 * 末尾に / を付けた URL へ 301 で転送する。AI は、サーバーが知らせた URL のまま取りに来るため、
	 * 転送を追わない AI では見つからず、つなげなくなる。ライブラリが登録するパスと完全に一致するときだけ止める
	 * （サブディレクトリに設置したサイトでは、サイトのパスを除いたパスで照合する）.
	 *
	 * @param string|false $redirect_url  転送先の URL.
	 * @param string       $requested_url 要求された URL.
	 * @return string|false 手続きの URL なら false（転送しない）。それ以外はそのまま返す.
	 * @internal
	 */
	public static function vk_ai_connector_core_skip_oauth_canonical_redirect( $redirect_url, $requested_url ) {
		// サイトのパスを除いた、サイト内のパスを取り出す.
		$path      = (string) wp_parse_url( (string) $requested_url, PHP_URL_PATH );
		$home_path = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
		if ( '' !== $home_path ) {
			if ( 0 !== strpos( $path, $home_path . '/' ) ) {
				return $redirect_url;
			}
			$path = substr( $path, strlen( $home_path ) );
		}

		// ライブラリが登録するパスと完全に一致するときだけ止める.
		$oauth_paths = array(
			'/.well-known/oauth-protected-resource',
			'/.well-known/oauth-authorization-server',
			'/.well-known/openid-configuration',
			'/oauth/authorize',
			'/oauth/authorize-callback',
			'/oauth/token',
			'/oauth/consent',
			'/oauth/revoke',
		);
		if ( in_array( $path, $oauth_paths, true ) ) {
			return false;
		}
		return $redirect_url;
	}
}
