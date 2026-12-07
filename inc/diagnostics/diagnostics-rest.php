<?php
/**
 * 接続の診断: ブラウザが確かめた結果を受け取って判定する REST API と、前回の結果の保存.
 *
 * 診断専用の公開の入口は作らない。ブラウザが（管理者のログインのまま）判定用の REST API へ結果を送り、
 * サーバーは WordPress の状態と合わせて判定して返す.
 *
 * @package vk-ai-connect
 */

defined( 'ABSPATH' ) || exit;

/**
 * 前回の診断の結果を保存するオプション名（管理者だけが読む）.
 */
const VK_AI_CONNECT_DIAGNOSTICS_OPTION = 'vk_ai_connect_diagnostics_last';

/**
 * 試しに付ける Bearer トークン。窓口が「無効なトークン」と返すかで、Authorization ヘッダーが届いたかを見分ける.
 */
const VK_AI_CONNECT_DIAGNOSTICS_PROBE_TOKEN = 'vk-ai-connect-diagnostic-token';

/**
 * ブラウザから送って確かめる先の一覧を返す.
 *
 * @param string $issuer サイトの発行元（OAuth の issuer）.
 * @return array[] 確認の ID・url・method・headers・body を持つ配列の一覧.
 */
function vk_ai_connect_get_diagnostic_probes( $issuer ) {
	$endpoint = vk_ai_connect_get_connect_address();
	$body     = wp_json_encode(
		array(
			'jsonrpc' => '2.0',
			'id'      => 1,
			'method'  => 'ping',
		)
	);

	$probes = array(
		array(
			'id'      => 'endpoint_anonymous',
			'url'     => $endpoint,
			'method'  => 'POST',
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => $body,
		),
		array(
			'id'      => 'endpoint_token',
			'url'     => $endpoint,
			'method'  => 'POST',
			'headers' => array(
				'Content-Type'  => 'application/json',
				'Authorization' => 'Bearer ' . VK_AI_CONNECT_DIAGNOSTICS_PROBE_TOKEN,
			),
			'body'    => $body,
		),
		array(
			'id'      => 'protected_resource',
			'url'     => home_url( '/.well-known/oauth-protected-resource' ),
			'method'  => 'GET',
			'headers' => array(),
			'body'    => '',
		),
	);

	// サブディレクトリのサイトは openid-configuration、それ以外は oauth-authorization-server を確かめる.
	$has_path = vk_ai_connect_issuer_has_path( $issuer );
	$probes[] = array(
		'id'      => $has_path ? 'openid_configuration' : 'authorization_server',
		'url'     => home_url( $has_path ? '/.well-known/openid-configuration' : '/.well-known/oauth-authorization-server' ),
		'method'  => 'GET',
		'headers' => array(),
		'body'    => '',
	);

	return $probes;
}

/**
 * 判定に使う、サイトの状態を集める.
 *
 * @return array home_url・is_ssl・behind_cloudflare・permalink_structure・app_passwords_blocked_scope・issuer を持つ配列.
 */
function vk_ai_connect_collect_diagnostics_state() {
	return array(
		'home_url'                    => home_url(),
		'is_ssl'                      => is_ssl(),
		'behind_cloudflare'           => vk_ai_connect_is_behind_cloudflare( $_SERVER ),
		'permalink_structure'         => (string) get_option( 'permalink_structure' ),
		'app_passwords_blocked_scope' => vk_ai_connect_get_application_passwords_blocked_scope( get_current_user_id() ),
		'issuer'                      => vk_ai_connect_get_oauth_issuer(),
		'endpoint'                    => vk_ai_connect_get_connect_address(),
	);
}

/**
 * 送られてきた観測結果を、判定に使う項目だけに整える.
 *
 * @param mixed $observations 送られてきた値.
 * @return array 確認の ID をキーにした、観測結果の配列.
 */
function vk_ai_connect_sanitize_diagnostic_observations( $observations ) {
	$allowed = array( 'endpoint_anonymous', 'endpoint_token', 'protected_resource', 'authorization_server', 'openid_configuration' );
	$clean   = array();
	if ( ! is_array( $observations ) ) {
		return $clean;
	}

	foreach ( $allowed as $id ) {
		if ( ! isset( $observations[ $id ] ) || ! is_array( $observations[ $id ] ) ) {
			continue;
		}
		$observation  = $observations[ $id ];
		$clean[ $id ] = array(
			'cross_origin'     => ! empty( $observation['cross_origin'] ),
			// ブラウザが開いている管理画面のアドレス。表示に使うので、アドレスの形のものだけ通す.
			'origin'           => isset( $observation['origin'] ) ? vk_ai_connect_get_origin( esc_url_raw( (string) $observation['origin'] ) ) : '',
			'failed'           => ! empty( $observation['failed'] ),
			'redirected'       => ! empty( $observation['redirected'] ),
			'status'           => isset( $observation['status'] ) ? absint( $observation['status'] ) : 0,
			'www_authenticate' => isset( $observation['www_authenticate'] ) ? substr( sanitize_text_field( (string) $observation['www_authenticate'] ), 0, 1000 ) : '',
			// 本文は JSON として読むだけで、表示しない。大きさだけ制限する.
			'body'             => isset( $observation['body'] ) ? substr( (string) $observation['body'], 0, 20000 ) : '',
		);
	}
	return $clean;
}

/**
 * 診断を実行できる権限があるかを返す（REST API の権限チェック）.
 *
 * @return bool サイトの設定を変えられる人（manage_options）なら true.
 */
function vk_ai_connect_can_run_diagnostics() {
	return current_user_can( 'manage_options' );
}

/**
 * 判定用の REST API を登録する.
 *
 * @return void
 */
function vk_ai_connect_register_diagnostics_route() {
	register_rest_route(
		'vk-ai-connect/v1',
		'/diagnostics/evaluate',
		array(
			'methods'             => 'POST',
			'callback'            => 'vk_ai_connect_handle_diagnostics_evaluate',
			'permission_callback' => 'vk_ai_connect_can_run_diagnostics',
			'args'                => array(
				'observations' => array(
					'required' => true,
					'type'     => 'object',
				),
			),
		)
	);
}
add_action( 'rest_api_init', 'vk_ai_connect_register_diagnostics_route' );

/**
 * ブラウザが確かめた結果を判定して返し、前回の結果として保存する.
 *
 * @param WP_REST_Request $request リクエスト.
 * @return WP_REST_Response 判定の結果.
 */
function vk_ai_connect_handle_diagnostics_evaluate( $request ) {
	// 送られた結果を整えて、サイトの状態と合わせて判定する.
	$observations = vk_ai_connect_sanitize_diagnostic_observations( $request->get_param( 'observations' ) );
	$result       = vk_ai_connect_evaluate_diagnostics( $observations, vk_ai_connect_collect_diagnostics_state() );

	// 前回の結果として保存する.
	$result['time'] = time();
	update_option( VK_AI_CONNECT_DIAGNOSTICS_OPTION, $result, false );

	return new WP_REST_Response( vk_ai_connect_prepare_diagnostics_for_output( $result ) );
}

/**
 * 保存してある前回の結果を返す.
 *
 * @return array|null 結果。保存が無い・壊れているときは null.
 */
function vk_ai_connect_get_last_diagnostics() {
	$last = get_option( VK_AI_CONNECT_DIAGNOSTICS_OPTION );
	if ( ! is_array( $last ) || empty( $last['items'] ) || empty( $last['time'] ) ) {
		return null;
	}
	return vk_ai_connect_prepare_diagnostics_for_output( $last );
}

/**
 * 結果に、画面に出す日時の文字列を足す.
 *
 * @param array $result 結果（time を持つ）.
 * @return array time_label を足した結果.
 */
function vk_ai_connect_prepare_diagnostics_for_output( $result ) {
	$result['time_label'] = vk_ai_connect_format_datetime( (int) $result['time'] );
	return $result;
}
