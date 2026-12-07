<?php
/**
 * サブディレクトリに設置したサイトで AI が探しに来る、OpenID Connect 用の発見用の文書の URL.
 *
 * MCP の仕様では、発行元（issuer）にパスがあるとき、AI は次の3つの URL を順に探す。
 * 1・2 はドメイン直下で WordPress の外なのでプラグインからは応答できず、3 だけがサイトの中にある。
 *   1. /.well-known/oauth-authorization-server/<サイトのパス>
 *   2. /.well-known/openid-configuration/<サイトのパス>
 *   3. <サイトのパス>/.well-known/openid-configuration
 * そこで 3 の URL に、ライブラリ wp-media/mcp-oauth が /.well-known/oauth-authorization-server で返す文書と
 * 同じ文書を返す。文書の中身はライブラリの応答をそのまま使い、ここでは組み立てない.
 *
 * @package vk-ai-connect
 */

defined( 'ABSPATH' ) || exit;

/**
 * 書き換えルールを保存し直した版の番号を覚えておくオプション名.
 */
const VK_AI_CONNECT_OIDC_REWRITE_OPTION = 'vk_ai_connect_oauth_openid_rewrite_version';

/**
 * 書き換えルールの版の番号。ルールの正規表現を変えたら上げる.
 */
const VK_AI_CONNECT_OIDC_REWRITE_VERSION = '1';

/**
 * 書き換えルールの正規表現（保存されるルールの一覧のキー）.
 */
const VK_AI_CONNECT_OIDC_REWRITE_RULE = '^\.well-known/openid-configuration$';

/**
 * ライブラリが使える状態か（クラスがあり、OAuth のサーバーが有効か）を返す.
 *
 * @return bool 使えるなら true.
 */
function vk_ai_connect_is_oauth_discovery_available() {
	if ( ! class_exists( '\WPMedia\MCP\OAuth\Auth\Discovery\Endpoints' ) || ! class_exists( '\WPMedia\MCP\OAuth\Context' ) ) {
		return false;
	}
	$context = new \WPMedia\MCP\OAuth\Context();
	return $context->is_enabled();
}

/**
 * /.well-known/openid-configuration を、ライブラリの authorization-server の文書へつなぐ書き換えルールを足す.
 *
 * ライブラリは、クエリ変数 mcp_oauth_discovery が authorization-server のとき、
 * template_redirect で OAuth Authorization Server Metadata を返す。同じクエリ変数に向けることで、
 * 文書の中身を二重に持たない。OpenID Connect の文書ではないため、jwks_uri などは足さない.
 *
 * @return bool ルールを足したら true。ライブラリが使えなければ false.
 */
function vk_ai_connect_add_openid_configuration_rewrite_rule() {
	if ( ! vk_ai_connect_is_oauth_discovery_available() ) {
		return false;
	}

	add_rewrite_rule(
		VK_AI_CONNECT_OIDC_REWRITE_RULE,
		'index.php?' . \WPMedia\MCP\OAuth\Auth\Discovery\Endpoints::QUERY_VAR . '=authorization-server',
		'top'
	);
	return true;
}
add_action( 'init', 'vk_ai_connect_add_openid_configuration_rewrite_rule' );

/**
 * 書き換えルールを保存し直す必要があるかを返す.
 *
 * 有効化済みのサイトでは、ライブラリは自分のルールが無いときしか保存し直さない。
 * そのため、このプラグインのルールが保存済みの一覧に無いかどうかは、こちらで判定する.
 *
 * @param string      $saved_version 保存してある版の番号（無ければ空文字）.
 * @param array|false $saved_rules   保存してある書き換えルールの一覧.
 * @param string      $permalink     パーマリンク構造（「基本」なら空文字）.
 * @return bool 保存し直すなら true.
 */
function vk_ai_connect_needs_openid_rewrite_flush( $saved_version, $saved_rules, $permalink ) {
	// 版の番号が違うなら保存し直す.
	if ( VK_AI_CONNECT_OIDC_REWRITE_VERSION !== $saved_version ) {
		return true;
	}

	// 「基本」のパーマリンクではルールを保存できないため、版の番号だけで判断する.
	if ( '' === $permalink ) {
		return false;
	}

	return ! is_array( $saved_rules ) || ! array_key_exists( VK_AI_CONNECT_OIDC_REWRITE_RULE, $saved_rules );
}

/**
 * 必要なときだけ、書き換えルールを保存し直す.
 *
 * ルールを足す処理（init の優先度 10）より後の優先度 20 で動かす.
 *
 * @return bool 保存し直したら true.
 */
function vk_ai_connect_maybe_flush_openid_rewrite_rules() {
	if ( ! vk_ai_connect_is_oauth_discovery_available() ) {
		return false;
	}

	// 保存し直す必要があるかを確かめる.
	$needs_flush = vk_ai_connect_needs_openid_rewrite_flush(
		(string) get_option( VK_AI_CONNECT_OIDC_REWRITE_OPTION, '' ),
		get_option( 'rewrite_rules' ),
		(string) get_option( 'permalink_structure' )
	);
	if ( ! $needs_flush ) {
		return false;
	}

	flush_rewrite_rules( false );
	update_option( VK_AI_CONNECT_OIDC_REWRITE_OPTION, VK_AI_CONNECT_OIDC_REWRITE_VERSION, false );
	return true;
}
add_action( 'init', 'vk_ai_connect_maybe_flush_openid_rewrite_rules', 20 );
