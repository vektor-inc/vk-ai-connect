<?php
/**
 * Plugin Name: VK AI Connector Core Check A
 * Description: Checks repeated Core initialization.
 * Version: 0.0.1
 *
 * @package vk-ai-connector-core
 */

// 同梱 Core の Autoloader を読み込み、同じ入口をもう一度呼ぶ.
foreach ( glob( WP_PLUGIN_DIR . '/*/vendor/autoload_packages.php' ) as $vk_ai_connector_core_autoload ) {
	if ( ! class_exists( '\VektorInc\AiConnectorCore\Core', false ) ) {
		require_once $vk_ai_connector_core_autoload;
	}
}
if ( class_exists( '\VektorInc\AiConnectorCore\Core' ) ) {
	\VektorInc\AiConnectorCore\Core::init();
}
