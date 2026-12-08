<?php
/**
 * サイト名と WordPress のバージョンを返す読み取り専用の道具（Ability）.
 *
 * @package vk-ai-connector-core
 */

namespace VektorInc\AiConnectorCore\Mcp;

/**
 * 内部用の機能クラス。
 *
 * @internal
 */
class SiteInfoAbility {
	/**
	 * 道具の名前（Abilities API に登録する名前）.
	 */
	public const VK_AI_CONNECTOR_CORE_SITE_INFO_ABILITY = 'vk-ai-connector-core/get-site-info';

	/**
	 * サイト名と WordPress のバージョンを返す道具を登録し、MCP に公開する.
	 *
	 * @return void
	 * @internal
	 */
	public static function vk_ai_connector_core_register_site_info_ability() {
		wp_register_ability(
			self::VK_AI_CONNECTOR_CORE_SITE_INFO_ABILITY,
			array(
				'label'               => __( 'Get site info', 'vk-ai-connector-core' ),
				'description'         => __( 'Returns the site name and the WordPress version. Read-only.', 'vk-ai-connector-core' ),
				'category'            => \VektorInc\AiConnectorCore\Mcp\AbilityCategory::VK_AI_CONNECTOR_CORE_ABILITY_CATEGORY,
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
				'execute_callback'    => array( self::class, 'vk_ai_connector_core_get_site_info' ),
				'permission_callback' => array( self::class, 'vk_ai_connector_core_can_get_site_info' ),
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

	/**
	 * サイト名と WordPress のバージョンを返す.
	 *
	 * @return array{name: string, wp_version: string} サイト名と WordPress のバージョン.
	 * @internal
	 */
	public static function vk_ai_connector_core_get_site_info() {
		return array(
			'name'       => get_bloginfo( 'name' ),
			'wp_version' => get_bloginfo( 'version' ),
		);
	}

	/**
	 * 道具を実行してよいユーザーかを返す.
	 *
	 * @return bool read 権限を持つユーザーなら true.
	 * @internal
	 */
	public static function vk_ai_connector_core_can_get_site_info() {
		return current_user_can( 'read' );
	}
}
