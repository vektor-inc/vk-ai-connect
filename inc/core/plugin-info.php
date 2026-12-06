<?php
/**
 * プラグイン自身の情報を返す機能.
 *
 * @package vk-ai-connect
 */

defined( 'ABSPATH' ) || exit;

/**
 * プラグインのバージョンを返す.
 *
 * @return string プラグインのバージョン文字列。定数が未定義の場合は空文字.
 */
function vk_ai_connect_get_version() {
	// 定数が定義済みならその値を返す.
	if ( defined( 'VK_AI_CONNECT_VERSION' ) ) {
		return (string) VK_AI_CONNECT_VERSION;
	}
	return '';
}

/**
 * プラグインが読み込まれているかを返す.
 *
 * @return bool 読み込まれていれば true.
 */
function vk_ai_connect_is_loaded() {
	return '' !== vk_ai_connect_get_version();
}
