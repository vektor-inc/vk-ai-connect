<?php
/**
 * MCP Adapter（AI 向けの窓口を開く WordPress 公式ライブラリ）の読み込みと初期化.
 *
 * @package vk-ai-connector-core
 */

namespace VektorInc\AiConnectorCore\Mcp;

/**
 * 内部用の機能クラス。
 *
 * @internal
 */
class McpAdapter {
	/**
	 * Composer の読み込み用ファイルのパスを返す.
	 *
	 * @return string vendor/autoload_packages.php の絶対パス.
	 * @internal
	 */
	public static function vk_ai_connector_core_get_autoload_path() {
		return \VektorInc\AiConnectorCore\Core::root_path() . 'vendor/autoload_packages.php';
	}

	/**
	 * MCP Adapter を読み込んで窓口を開く.
	 *
	 * ライブラリが未読込で、読み込み用ファイル（vendor/autoload_packages.php）も無い場合は false を返す.
	 *
	 * @param string $autoload_path 読み込む vendor/autoload_packages.php のパス。空なら既定のパスを使う.
	 * @return bool 窓口を開く準備ができたら true。読み込めなかった場合は false.
	 * @internal
	 */
	public static function vk_ai_connector_core_load_mcp_adapter( $autoload_path = '' ) {
		// 他のプラグインが読み込んでいれば、そのライブラリを使う.
		if ( ! class_exists( '\WP\MCP\Plugin' ) ) {
			// 未読込の場合だけ、Core 自身の読み込み用ファイルを探す.
			if ( '' === $autoload_path ) {
				$autoload_path = self::vk_ai_connector_core_get_autoload_path();
			}
			if ( ! is_readable( $autoload_path ) ) {
				return false;
			}
			require_once $autoload_path;
		}

		// ライブラリ本体が使えない場合も何もしない.
		if ( ! class_exists( '\WP\MCP\Plugin' ) ) {
			return false;
		}

		// 窓口（MCP サーバー）を初期化する。McpAdapter を直接呼ぶと非推奨の通知が出るため、定数も定義する Plugin 経由で呼ぶ.
		\WP\MCP\Plugin::instance();
		return true;
	}
}
