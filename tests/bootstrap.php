<?php
/**
 * PHPUnit の bootstrap.
 *
 * @package vk-ai-connector-core
 */

// Composer の依存を読み込む.
require_once dirname( __DIR__ ) . '/vendor/autoload.php';

// WordPress テストスイートの場所を決める.
$vk_ai_connector_core_tests_dir = getenv( 'WP_TESTS_DIR' );
if ( ! $vk_ai_connector_core_tests_dir ) {
	$vk_ai_connector_core_tests_dir = '/wordpress-phpunit';
}

// polyfills の場所が未指定なら vendor を使う.
if ( ! getenv( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH' ) && ! defined( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH' ) ) {
	// WordPress テストスイートが読む定数名のためプレフィックスを付けない.
	define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__ ) . '/vendor/yoast/phpunit-polyfills' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound
}

require_once $vk_ai_connector_core_tests_dir . '/includes/functions.php';

/**
 * テスト対象のプラグインを読み込む.
 *
 * @return void
 */
function vk_ai_connector_core_manually_load_plugin() {
	require dirname( __DIR__ ) . '/vk-ai-connect.php';
}
tests_add_filter( 'muplugins_loaded', 'vk_ai_connector_core_manually_load_plugin' );

require $vk_ai_connector_core_tests_dir . '/includes/bootstrap.php';

// 道具のテストで共通に使う補助を読み込む.
require_once __DIR__ . '/trait-ability-test-helpers.php';
