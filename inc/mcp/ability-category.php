<?php
/**
 * 道具（Ability）のカテゴリと、道具の登録・エラー生成の共通処理.
 *
 * @package vk-ai-connect
 */

defined( 'ABSPATH' ) || exit;

/**
 * 道具のカテゴリ名.
 */
const VK_AI_CONNECT_ABILITY_CATEGORY = 'vk-ai-connect';

/**
 * 道具のカテゴリを登録する.
 *
 * @return void
 */
function vk_ai_connect_register_ability_category() {
	wp_register_ability_category(
		VK_AI_CONNECT_ABILITY_CATEGORY,
		array(
			'label'       => __( 'VK AI Connect', 'vk-ai-connect' ),
			'description' => __( 'Abilities provided by VK AI Connect.', 'vk-ai-connect' ),
		)
	);
}
add_action( 'wp_abilities_api_categories_init', 'vk_ai_connect_register_ability_category' );

/**
 * このプラグインの道具を、カテゴリと MCP 公開の設定を付けて登録する.
 *
 * @param string               $name 道具の名前.
 * @param array<string, mixed> $args wp_register_ability() に渡す設定。category と meta.mcp.public・meta.show_in_rest は自動で付く。meta.annotations は呼び出し側で指定する.
 * @return void
 */
function vk_ai_connect_register_ability( $name, $args ) {
	$args['category'] = VK_AI_CONNECT_ABILITY_CATEGORY;

	// 呼び出し側の annotations を残しつつ、公開設定を足す.
	$meta                 = isset( $args['meta'] ) ? $args['meta'] : array();
	$meta['show_in_rest'] = true;
	$meta['mcp']          = array( 'public' => true );
	$args['meta']         = $meta;

	wp_register_ability( $name, $args );
}

/**
 * このプラグインのエラー（WP_Error）を作る.
 *
 * エラーコードは vk_ai_connect_ で始まる。メッセージは AI にそのまま届くため「何が起きたか＋実際の値＋次にすること」で書く.
 *
 * @param string $code    vk_ai_connect_ を除いたエラーコード.
 * @param string $message AI に届くメッセージ.
 * @param int    $status  REST で使う HTTP ステータス.
 * @return WP_Error エラー.
 */
function vk_ai_connect_error( $code, $message, $status = 400 ) {
	return new WP_Error( 'vk_ai_connect_' . $code, $message, array( 'status' => $status ) );
}
