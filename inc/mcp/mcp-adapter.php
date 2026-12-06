<?php
/**
 * MCP Adapter（AI 向けの窓口を開く WordPress 公式ライブラリ）の読み込みと初期化.
 *
 * @package vk-ai-connect
 */

defined( 'ABSPATH' ) || exit;

/**
 * Composer の読み込み用ファイルのパスを返す.
 *
 * @return string vendor/autoload.php の絶対パス.
 */
function vk_ai_connect_get_autoload_path() {
	return VK_AI_CONNECT_PATH . 'vendor/autoload.php';
}

/**
 * MCP Adapter を読み込んで窓口を開く.
 *
 * 読み込み用ファイル（vendor/autoload.php）が無い場合は致命的エラーにせず、窓口を開かずに false を返す.
 *
 * @param string $autoload_path 読み込む vendor/autoload.php のパス。空なら既定のパスを使う.
 * @return bool 窓口を開く準備ができたら true。読み込めなかった場合は false.
 */
function vk_ai_connect_load_mcp_adapter( $autoload_path = '' ) {
	// パスが未指定なら既定のパスを使う.
	if ( '' === $autoload_path ) {
		$autoload_path = vk_ai_connect_get_autoload_path();
	}

	// 読み込み用ファイルが無ければ何もしない.
	if ( ! is_readable( $autoload_path ) ) {
		return false;
	}
	require_once $autoload_path;

	// ライブラリ本体が使えない場合も何もしない.
	if ( ! class_exists( '\WP\MCP\Plugin' ) ) {
		return false;
	}

	// 窓口（MCP サーバー）を初期化する。McpAdapter を直接呼ぶと非推奨の通知が出るため、定数も定義する Plugin 経由で呼ぶ.
	\WP\MCP\Plugin::instance();
	return true;
}
add_action( 'plugins_loaded', 'vk_ai_connect_load_mcp_adapter' );
