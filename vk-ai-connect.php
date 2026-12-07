<?php
/**
 * Plugin Name:       VK AI Connect
 * Plugin URI:        https://github.com/vektor-inc/vk-ai-connect
 * Description:       Connect AI tools such as Claude and Codex to your WordPress site so they can edit posts directly.
 * Version:           0.0.1
 * Requires at least: 6.9
 * Requires PHP:      7.4
 * Author:            Vektor,Inc.
 * Author URI:        https://vektor-inc.co.jp
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       vk-ai-connect
 *
 * @package vk-ai-connect
 */

defined( 'ABSPATH' ) || exit;

// 定数定義.
define( 'VK_AI_CONNECT_VERSION', '0.0.1' );
define( 'VK_AI_CONNECT_PATH', plugin_dir_path( __FILE__ ) );
define( 'VK_AI_CONNECT_URL', plugin_dir_url( __FILE__ ) );

// 機能ごとのファイルを読み込む.
require_once VK_AI_CONNECT_PATH . 'inc/core/plugin-info.php';
require_once VK_AI_CONNECT_PATH . 'inc/mcp/mcp-adapter.php';
require_once VK_AI_CONNECT_PATH . 'inc/mcp/ability-category.php';
require_once VK_AI_CONNECT_PATH . 'inc/mcp/site-info-ability.php';
require_once VK_AI_CONNECT_PATH . 'inc/content/post-types.php';
require_once VK_AI_CONNECT_PATH . 'inc/content/post-fields.php';
require_once VK_AI_CONNECT_PATH . 'inc/content/post-abilities.php';
require_once VK_AI_CONNECT_PATH . 'inc/media/image-upload.php';
require_once VK_AI_CONNECT_PATH . 'inc/media/upload-token.php';
require_once VK_AI_CONNECT_PATH . 'inc/media/upload-endpoint.php';
require_once VK_AI_CONNECT_PATH . 'inc/oauth/oauth-bootstrap.php';
require_once VK_AI_CONNECT_PATH . 'inc/oauth/oauth-discovery.php';
require_once VK_AI_CONNECT_PATH . 'inc/oauth/oauth-consent-text.php';
require_once VK_AI_CONNECT_PATH . 'inc/oauth/oauth-connections.php';
require_once VK_AI_CONNECT_PATH . 'inc/oauth/oauth-connections-page.php';
require_once VK_AI_CONNECT_PATH . 'inc/diagnostics/diagnostics-checks.php';
require_once VK_AI_CONNECT_PATH . 'inc/diagnostics/diagnostics-rest.php';
require_once VK_AI_CONNECT_PATH . 'inc/diagnostics/diagnostics-section.php';
