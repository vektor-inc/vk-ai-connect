<?php
/**
 * サイト名と WordPress のバージョンを返す読み取り専用の道具（Ability）.
 *
 * @package vk-ai-connect
 */

defined( 'ABSPATH' ) || exit;

/**
 * 道具の名前（Abilities API に登録する名前）.
 */
const VK_AI_CONNECT_SITE_INFO_ABILITY = 'vk-ai-connect/get-site-info';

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
 * サイト名と WordPress のバージョンを返す道具を登録し、MCP に公開する.
 *
 * @return void
 */
function vk_ai_connect_register_site_info_ability() {
	wp_register_ability(
		VK_AI_CONNECT_SITE_INFO_ABILITY,
		array(
			'label'               => __( 'Get site info', 'vk-ai-connect' ),
			'description'         => __( 'Returns the site name and the WordPress version. Read-only.', 'vk-ai-connect' ),
			'category'            => VK_AI_CONNECT_ABILITY_CATEGORY,
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'name'       => array(
						'type'        => 'string',
						'description' => 'Site name.',
					),
					'wp_version' => array(
						'type'        => 'string',
						'description' => 'WordPress version.',
					),
				),
			),
			'execute_callback'    => 'vk_ai_connect_get_site_info',
			'permission_callback' => 'vk_ai_connect_can_get_site_info',
			'meta'                => array(
				'show_in_rest' => true,
				'annotations'  => array(
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				),
				'mcp'          => array(
					'public' => true,
				),
			),
		)
	);
}
add_action( 'wp_abilities_api_init', 'vk_ai_connect_register_site_info_ability' );

/**
 * サイト名と WordPress のバージョンを返す.
 *
 * @return array{name: string, wp_version: string} サイト名と WordPress のバージョン.
 */
function vk_ai_connect_get_site_info() {
	return array(
		'name'       => get_bloginfo( 'name' ),
		'wp_version' => get_bloginfo( 'version' ),
	);
}

/**
 * 道具を実行してよいユーザーかを返す.
 *
 * @return bool read 権限を持つユーザーなら true.
 */
function vk_ai_connect_can_get_site_info() {
	return current_user_can( 'read' );
}
