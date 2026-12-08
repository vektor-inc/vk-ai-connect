<?php
/**
 * プラグイン自身の情報を返す機能.
 *
 * @package vk-ai-connector-core
 */

namespace VektorInc\AiConnectorCore\Core;

/**
 * 内部用の機能クラス。
 *
 * @internal
 */
class PluginInfo {
	/**
	 * プラグインのバージョンを返す.
	 *
	 * @return string プラグインのバージョン文字列。定数が未定義の場合は空文字.
	 * @internal
	 */
	public static function vk_ai_connector_core_get_version() {
		// 定数が定義済みならその値を返す.
		return (string) \VektorInc\AiConnectorCore\Core::VERSION;
	}

	/**
	 * プラグインが読み込まれているかを返す.
	 *
	 * @return bool 読み込まれていれば true.
	 * @internal
	 */
	public static function vk_ai_connector_core_is_loaded() {
		return '' !== self::vk_ai_connector_core_get_version();
	}
}
