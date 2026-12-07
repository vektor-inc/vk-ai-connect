<?php
/**
 * 接続の診断: 項目ごとの判定.
 *
 * 判定の関数は、サイトの状態とブラウザが確かめた結果（観測結果）を引数で受け取り、WordPress の状態を直接は読まない.
 * 項目は、AI がサイトに届くまでの順に並べる.
 *
 * @package vk-ai-connect
 */

defined( 'ABSPATH' ) || exit;

/**
 * 診断の項目の ID と見出しを、並べる順に返す.
 *
 * @return string[] 項目の ID をキー、見出しを値にした配列.
 */
function vk_ai_connect_get_diagnostic_titles() {
	return array(
		'visibility'    => __( 'Reachable from the internet', 'vk-ai-connect' ),
		'https'         => __( 'Encrypted connection (HTTPS)', 'vk-ai-connect' ),
		'permalink'     => __( 'Permalink setting', 'vk-ai-connect' ),
		'app_passwords' => __( 'Application passwords', 'vk-ai-connect' ),
		'rest_api'      => __( 'REST API (the entrance AI uses)', 'vk-ai-connect' ),
		'well_known'    => __( 'Connection guide for AI (/.well-known/)', 'vk-ai-connect' ),
		'authorization' => __( 'Login information (Authorization)', 'vk-ai-connect' ),
	);
}

/**
 * 項目 1 件分の結果を組み立てる.
 *
 * @param string     $id      項目の ID.
 * @param string     $status  状態。ok（OK）・warning（要確認）・unknown（確認できませんでした）.
 * @param string     $problem 何が起きているか（要確認のとき）.
 * @param string     $action  次にやること（要確認のとき）。リンクを入れる位置に {link} と書く.
 * @param array|null $link    リンク。label と url を持つ.
 * @return array id・title・status・problem・action・link を持つ配列.
 */
function vk_ai_connect_build_diagnostic_result( $id, $status, $problem = '', $action = '', $link = null ) {
	$titles = vk_ai_connect_get_diagnostic_titles();
	return array(
		'id'      => $id,
		'title'   => isset( $titles[ $id ] ) ? $titles[ $id ] : $id,
		'status'  => $status,
		'problem' => $problem,
		'action'  => $action,
		'link'    => $link,
	);
}

/**
 * 「確認できませんでした」の結果を、その理由つきで組み立てる.
 *
 * 理由によって、まとめに出す文が変わる。通信が失敗したときだけ、通信を止めている可能性を伝える.
 *
 * @param string     $id      項目の ID.
 * @param string     $reason  理由。failed（通信が失敗した）・unreachable（窓口に届いておらず判定できない）・unjudged（応答は届いたが判定できない）・cross_origin（管理画面とサイトのアドレスが違い、送らなかった）.
 * @param array|null $origins 比べた 2 つのアドレス（admin・site）。cross_origin のとき.
 * @return array 結果（reason を足した vk_ai_connect_build_diagnostic_result() の形。origins があれば足す）.
 */
function vk_ai_connect_build_unknown_result( $id, $reason, $origins = null ) {
	$result           = vk_ai_connect_build_diagnostic_result( $id, 'unknown' );
	$result['reason'] = $reason;
	if ( is_array( $origins ) ) {
		$result['origins'] = $origins;
	}
	return $result;
}

/**
 * URL から、アドレスの頭の部分（スキーム・ホスト・ポート）を返す.
 *
 * ブラウザの origin（https://example.com）と同じ形にそろえる。標準のポート（http の 80・https の 443）は省く.
 *
 * @param string $url URL.
 * @return string origin。http・https 以外や読めないときは空文字.
 */
function vk_ai_connect_get_origin( $url ) {
	$parts = wp_parse_url( (string) $url );
	if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
		return '';
	}
	$scheme = strtolower( $parts['scheme'] );
	if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
		return '';
	}
	$origin = $scheme . '://' . strtolower( $parts['host'] );
	if ( ! empty( $parts['port'] ) && ! ( 'http' === $scheme && 80 === (int) $parts['port'] ) && ! ( 'https' === $scheme && 443 === (int) $parts['port'] ) ) {
		$origin .= ':' . (int) $parts['port'];
	}
	return $origin;
}

/**
 * 管理画面とサイトのアドレスが違い、送らなかった確認の結果を組み立てる.
 *
 * @param string $id          項目の ID.
 * @param mixed  $observation 観測結果（origin に、ブラウザが開いている管理画面のアドレスを持つ）.
 * @param string $site_url    確かめるはずだった先の URL.
 * @return array 結果（reason は cross_origin）.
 */
function vk_ai_connect_build_cross_origin_result( $id, $observation, $site_url ) {
	$admin = is_array( $observation ) && ! empty( $observation['origin'] ) ? (string) $observation['origin'] : vk_ai_connect_get_origin( admin_url() );
	return vk_ai_connect_build_unknown_result(
		$id,
		'cross_origin',
		array(
			'admin' => $admin,
			'site'  => vk_ai_connect_get_origin( $site_url ),
		)
	);
}

/**
 * 管理画面の画面へのリンク（ラベルと URL）を返す.
 *
 * @param string $screen 画面。permalink（パーマリンク設定）・plugins（プラグイン）・general（一般設定）.
 * @return array label と url を持つ配列.
 */
function vk_ai_connect_get_diagnostic_link( $screen ) {
	if ( 'plugins' === $screen ) {
		return array(
			'label' => __( 'Plugins', 'vk-ai-connect' ),
			'url'   => admin_url( 'plugins.php' ),
		);
	}
	if ( 'general' === $screen ) {
		return array(
			'label' => __( 'General Settings', 'vk-ai-connect' ),
			'url'   => admin_url( 'options-general.php' ),
		);
	}
	return array(
		'label' => __( 'Permalink Settings', 'vk-ai-connect' ),
		'url'   => admin_url( 'options-permalink.php' ),
	);
}

/**
 * サイトの中から直せないとき、サイトを管理している人へ渡すための案内の文を返す.
 *
 * @return string 事実と、頼み方の 2 文.
 */
function vk_ai_connect_get_diagnostic_hand_over_text() {
	return vk_ai_connect_join_sentences(
		array(
			__( 'The server settings may be stopping it.', 'vk-ai-connect' ),
			__( 'Please ask the person who built the site or manages it for you to look at this screen.', 'vk-ai-connect' ),
		)
	);
}

/**
 * ブラウザが送ってきた 1 件の観測結果を、判定しやすい種類に分ける.
 *
 * @param mixed $observation 観測結果。cross_origin（管理画面とサイトのアドレスが違うので送らなかった）・failed（送信そのものの失敗）・redirected（転送された）・status・www_authenticate・body を持つ配列.
 * @return string 種類。cross_origin・failed・redirect・basic_auth・bearer_invalid_token・bearer・rest_no_route・rest_error・json・not_json・forbidden・not_found・other.
 */
function vk_ai_connect_classify_diagnostic_observation( $observation ) {
	// 送らなかった・送信できなかった・転送された場合は、中身を見ずに決まる.
	if ( is_array( $observation ) && ! empty( $observation['cross_origin'] ) ) {
		return 'cross_origin';
	}
	if ( ! is_array( $observation ) || ! empty( $observation['failed'] ) ) {
		return 'failed';
	}
	if ( ! empty( $observation['redirected'] ) ) {
		return 'redirect';
	}

	$status = isset( $observation['status'] ) ? (int) $observation['status'] : 0;
	$www    = isset( $observation['www_authenticate'] ) ? strtolower( trim( (string) $observation['www_authenticate'] ) ) : '';
	$body   = isset( $observation['body'] ) ? (string) $observation['body'] : '';

	// 401 は、返ってきた認証の方式で見分ける.
	if ( 401 === $status && 0 === strpos( $www, 'basic' ) ) {
		return 'basic_auth';
	}
	if ( 401 === $status && 0 === strpos( $www, 'bearer' ) ) {
		return false !== strpos( $www, 'invalid_token' ) ? 'bearer_invalid_token' : 'bearer';
	}

	// WordPress の REST API のエラー（code が rest_ で始まる JSON）.
	$json = json_decode( $body, true );
	if ( is_array( $json ) && isset( $json['code'] ) && is_string( $json['code'] ) && 0 === strpos( $json['code'], 'rest_' ) ) {
		return 'rest_no_route' === $json['code'] ? 'rest_no_route' : 'rest_error';
	}

	if ( $status >= 200 && $status < 300 ) {
		return is_array( $json ) ? 'json' : 'not_json';
	}
	if ( 403 === $status ) {
		return 'forbidden';
	}
	if ( 404 === $status ) {
		return 'not_found';
	}
	return 'other';
}

/**
 * ホスト名が、インターネットから見えない場所（自分のパソコン・社内）を指すかを返す.
 *
 * @param string $host ホスト名または IP アドレス.
 * @return bool 見えない場所なら true.
 */
function vk_ai_connect_is_private_host( $host ) {
	$host = strtolower( trim( (string) $host, '[]' ) );
	if ( '' === $host ) {
		return false;
	}

	// IP アドレスは、自分のパソコン・社内向けの範囲かで判定する.
	if ( false !== filter_var( $host, FILTER_VALIDATE_IP ) ) {
		return false === filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
	}

	// 名前は、社内・開発用の名前で判定する.
	if ( 'localhost' === $host ) {
		return true;
	}
	foreach ( array( '.localhost', '.local', '.test', '.internal', '.lan' ) as $suffix ) {
		if ( substr( $host, -strlen( $suffix ) ) === $suffix ) {
			return true;
		}
	}
	return false;
}

/**
 * Cloudflare を経由したリクエストかを返す.
 *
 * @param array $server $_SERVER の内容.
 * @return bool Cloudflare のヘッダーがあれば true.
 */
function vk_ai_connect_is_behind_cloudflare( $server ) {
	return ! empty( $server['HTTP_CF_RAY'] ) || ! empty( $server['HTTP_CF_CONNECTING_IP'] );
}

/**
 * 項目「インターネットから見える場所」を判定する.
 *
 * @param string $home_url     サイトのアドレス.
 * @param array  $observations ブラウザが確かめた結果（キーは確認の ID）.
 * @return array 結果（vk_ai_connect_build_diagnostic_result() の形）.
 */
function vk_ai_connect_check_visibility( $home_url, $observations ) {
	// アドレスが、自分のパソコン・社内を指していないかを確かめる.
	if ( vk_ai_connect_is_private_host( wp_parse_url( $home_url, PHP_URL_HOST ) ) ) {
		return vk_ai_connect_build_diagnostic_result(
			'visibility',
			'warning',
			__( 'The address of this site points to your own computer or an internal network, so an AI on the internet cannot reach it.', 'vk-ai-connect' ),
			__( 'Unless you are only trying it with an AI on your own computer, please use a site that is published on the internet.', 'vk-ai-connect' )
		);
	}

	// ブラウザから送った確認のどれかが、ID とパスワードの入力（Basic 認証）を求められていないかを確かめる.
	foreach ( (array) $observations as $observation ) {
		if ( 'basic_auth' === vk_ai_connect_classify_diagnostic_observation( $observation ) ) {
			return vk_ai_connect_build_diagnostic_result(
				'visibility',
				'warning',
				__( 'The site asks for an ID and password (Basic authentication) before showing any page, so an AI cannot reach it.', 'vk-ai-connect' ),
				vk_ai_connect_get_diagnostic_hand_over_text()
			);
		}
	}

	return vk_ai_connect_build_diagnostic_result( 'visibility', 'ok' );
}

/**
 * 項目「通信の暗号化（HTTPS）」を判定する.
 *
 * 上の警告と同じ判定（vk_ai_connect_is_insecure_address()）に加えて、アドレスは https なのに WordPress が https と認識していない状態を見る.
 *
 * @param string $home_url サイトのアドレス.
 * @param bool   $is_ssl   WordPress が、今のリクエストを https と認識しているか.
 * @param bool   $behind_cloudflare Cloudflare を経由しているか.
 * @return array 結果.
 */
function vk_ai_connect_check_https( $home_url, $is_ssl, $behind_cloudflare ) {
	// アドレスが http のままでないかを確かめる.
	if ( vk_ai_connect_is_insecure_address( $home_url ) ) {
		return vk_ai_connect_build_diagnostic_result(
			'https',
			'warning',
			__( 'This site is not served over HTTPS, so the connection is not encrypted.', 'vk-ai-connect' ),
			vk_ai_connect_join_sentences(
				array(
					__( 'Please use a site served over HTTPS. Without HTTPS, application passwords, which AI needs to connect, may not be available.', 'vk-ai-connect' ),
					__( 'Using HTTPS requires settings on the server side.', 'vk-ai-connect' ),
					__( 'If you cannot change it yourself, please ask the person who built the site or manages it for you to look at this screen.', 'vk-ai-connect' ),
				)
			)
		);
	}

	// アドレスは https なのに、WordPress が https と認識していないときを確かめる.
	$scheme = wp_parse_url( $home_url, PHP_URL_SCHEME );
	if ( 'https' === $scheme && ! $is_ssl ) {
		$action = $behind_cloudflare
			? __( 'Cloudflare is in front of this site. If its SSL/TLS encryption mode is "Flexible", change it to "Full" or "Full (strict)".', 'vk-ai-connect' )
			: __( 'A server, a proxy or a CDN in front of this site may not be passing on that the connection is HTTPS.', 'vk-ai-connect' );
		return vk_ai_connect_build_diagnostic_result(
			'https',
			'warning',
			__( 'The address of this site is HTTPS, but WordPress does not recognize the connection as HTTPS, so application passwords, which AI needs to connect, may not be available.', 'vk-ai-connect' ),
			vk_ai_connect_join_sentences(
				array(
					$action,
					__( 'If you cannot change it yourself, please ask the person who built the site or manages it for you to look at this screen.', 'vk-ai-connect' ),
				)
			)
		);
	}

	return vk_ai_connect_build_diagnostic_result( 'https', 'ok' );
}

/**
 * 項目「パーマリンクの設定」を判定する.
 *
 * @param string $permalink_structure パーマリンク構造.
 * @return array 結果.
 */
function vk_ai_connect_check_permalink( $permalink_structure ) {
	if ( vk_ai_connect_is_plain_permalink( $permalink_structure ) ) {
		return vk_ai_connect_build_diagnostic_result(
			'permalink',
			'warning',
			__( 'AI cannot connect while the permalink setting is "Plain".', 'vk-ai-connect' ),
			__( 'Please choose another setting on the {link} screen.', 'vk-ai-connect' ),
			vk_ai_connect_get_diagnostic_link( 'permalink' )
		);
	}
	return vk_ai_connect_build_diagnostic_result( 'permalink', 'ok' );
}

/**
 * 項目「アプリケーションパスワード」を判定する.
 *
 * @param string $blocked_scope 使えない範囲（vk_ai_connect_get_application_passwords_blocked_scope() の値）.
 * @return array 結果.
 */
function vk_ai_connect_check_application_passwords( $blocked_scope ) {
	if ( 'site' === $blocked_scope ) {
		return vk_ai_connect_build_diagnostic_result(
			'app_passwords',
			'warning',
			__( 'This site cannot use application passwords, which AI needs to connect.', 'vk-ai-connect' ),
			vk_ai_connect_join_sentences(
				array(
					__( 'First check the item "Encrypted connection (HTTPS)" above.', 'vk-ai-connect' ),
					__( 'Then check on the {link} screen whether a security plugin has turned the feature off.', 'vk-ai-connect' ),
				)
			),
			vk_ai_connect_get_diagnostic_link( 'plugins' )
		);
	}
	if ( 'user' === $blocked_scope ) {
		return vk_ai_connect_build_diagnostic_result(
			'app_passwords',
			'warning',
			__( 'Application passwords, which AI needs to connect, are turned off for your user.', 'vk-ai-connect' ),
			__( 'Please check on the {link} screen whether a security plugin has turned the feature off.', 'vk-ai-connect' ),
			vk_ai_connect_get_diagnostic_link( 'plugins' )
		);
	}
	return vk_ai_connect_build_diagnostic_result( 'app_passwords', 'ok' );
}

/**
 * 項目「REST API」を判定する.
 *
 * ログイン情報なしで窓口に送った結果を見る。窓口に届いていれば、ログインを求める 401（Bearer）が返る.
 *
 * @param mixed  $observation ログイン情報なしで窓口に送った結果.
 * @param string $endpoint    窓口のアドレス.
 * @return array 結果.
 */
function vk_ai_connect_check_rest_api( $observation, $endpoint = '' ) {
	$kind = vk_ai_connect_classify_diagnostic_observation( $observation );

	if ( 'cross_origin' === $kind ) {
		return vk_ai_connect_build_cross_origin_result( 'rest_api', $observation, $endpoint );
	}
	if ( 'failed' === $kind ) {
		return vk_ai_connect_build_unknown_result( 'rest_api', 'failed' );
	}
	if ( in_array( $kind, array( 'bearer', 'bearer_invalid_token' ), true ) ) {
		return vk_ai_connect_build_diagnostic_result( 'rest_api', 'ok' );
	}

	if ( 'rest_no_route' === $kind ) {
		return vk_ai_connect_build_diagnostic_result(
			'rest_api',
			'warning',
			__( 'The entrance for AI is not loaded on this site.', 'vk-ai-connect' ),
			__( 'Please check on the {link} screen that VK AI Connect is active, and turn it off and on again.', 'vk-ai-connect' ),
			vk_ai_connect_get_diagnostic_link( 'plugins' )
		);
	}
	if ( 'basic_auth' === $kind ) {
		return vk_ai_connect_build_diagnostic_result(
			'rest_api',
			'warning',
			__( 'The request was stopped by an ID and password prompt (Basic authentication).', 'vk-ai-connect' ),
			__( 'Please see the item "Reachable from the internet".', 'vk-ai-connect' )
		);
	}

	// REST API を止める仕組みの可能性があるとき。名前の分かるプラグインは挙げず、設定を見るよう伝える.
	$problem = __( 'The REST API, which AI uses to reach this site, is not answering as expected.', 'vk-ai-connect' );
	$action  = vk_ai_connect_join_sentences(
		array(
			__( 'A security plugin may be stopping the REST API, so please check its settings on the {link} screen.', 'vk-ai-connect' ),
			vk_ai_connect_get_diagnostic_hand_over_text(),
		)
	);
	return vk_ai_connect_build_diagnostic_result( 'rest_api', 'warning', $problem, $action, vk_ai_connect_get_diagnostic_link( 'plugins' ) );
}

/**
 * 発見用の文書の JSON から、期待する値と合っているかを調べる.
 *
 * @param string $key      確認の ID（protected_resource・authorization_server・openid_configuration）.
 * @param array  $json     文書の JSON.
 * @param string $issuer   サイトの発行元（OAuth の issuer）.
 * @param string $endpoint 窓口のアドレス.
 * @return string 問題が無ければ空文字。あれば issuer（別のアドレスを指している）・invalid（必要な項目が無い・型が違う）.
 */
function vk_ai_connect_get_well_known_content_problem( $key, $json, $issuer, $endpoint ) {
	// 保護されたリソースの文書は、窓口のアドレスと、認可サーバー（issuer）を持つ.
	if ( 'protected_resource' === $key ) {
		if ( ! isset( $json['resource'] ) || ! is_string( $json['resource'] ) || ! isset( $json['authorization_servers'] ) || ! is_array( $json['authorization_servers'] ) ) {
			return 'invalid';
		}
		$servers = array_map( 'untrailingslashit', array_filter( $json['authorization_servers'], 'is_string' ) );
		if ( untrailingslashit( $json['resource'] ) !== untrailingslashit( $endpoint ) || ! in_array( untrailingslashit( $issuer ), $servers, true ) ) {
			return 'issuer';
		}
		return '';
	}

	// 認可サーバーの文書は、issuer と、認可・トークンの窓口を持つ.
	foreach ( array( 'issuer', 'authorization_endpoint', 'token_endpoint' ) as $field ) {
		if ( ! isset( $json[ $field ] ) || ! is_string( $json[ $field ] ) || '' === $json[ $field ] ) {
			return 'invalid';
		}
	}
	return untrailingslashit( $json['issuer'] ) !== untrailingslashit( $issuer ) ? 'issuer' : '';
}

/**
 * 発見用の文書 1 件の結果から、要確認の理由を返す.
 *
 * @param string $key         確認の ID.
 * @param string $kind        観測結果の種類.
 * @param mixed  $observation 観測結果.
 * @param string $issuer      サイトの発行元.
 * @param string $endpoint    窓口のアドレス.
 * @return string 問題が無ければ空文字。あれば redirect・not_found・not_json・issuer・invalid・other.
 */
function vk_ai_connect_get_well_known_problem( $key, $kind, $observation, $issuer, $endpoint ) {
	if ( 'json' !== $kind ) {
		return in_array( $kind, array( 'redirect', 'not_found', 'not_json' ), true ) ? $kind : 'other';
	}

	// 200 の JSON でも、中身が違えば（メンテナンス中の表示など）AI は接続できない.
	$json = json_decode( isset( $observation['body'] ) ? (string) $observation['body'] : '', true );
	if ( ! is_array( $json ) ) {
		return 'invalid';
	}
	return vk_ai_connect_get_well_known_content_problem( $key, $json, $issuer, $endpoint );
}

/**
 * 項目「AI が最初に読む案内（/.well-known/）」を判定する.
 *
 * @param array  $observations ブラウザが確かめた結果（protected_resource・authorization_server・openid_configuration）.
 * @param string $issuer       サイトの発行元（OAuth の issuer）.
 * @param string $endpoint     窓口のアドレス.
 * @param string $home_url     サイトのアドレス（案内を読みに行く先）.
 * @return array 結果.
 */
function vk_ai_connect_check_well_known( $observations, $issuer, $endpoint, $home_url = '' ) {
	// サブディレクトリのサイトは openid-configuration、それ以外は oauth-authorization-server を見る.
	$keys = array( 'protected_resource', vk_ai_connect_issuer_has_path( $issuer ) ? 'openid_configuration' : 'authorization_server' );

	$has_failed   = false;
	$cross_origin = null;
	foreach ( $keys as $key ) {
		$observation = isset( $observations[ $key ] ) ? $observations[ $key ] : null;
		$kind        = vk_ai_connect_classify_diagnostic_observation( $observation );
		if ( 'cross_origin' === $kind ) {
			$cross_origin = $observation;
			continue;
		}
		if ( 'failed' === $kind ) {
			$has_failed = true;
			continue;
		}
		$problem = vk_ai_connect_get_well_known_problem( $key, $kind, $observation, $issuer, $endpoint );
		if ( '' === $problem ) {
			continue;
		}
		return vk_ai_connect_build_well_known_warning( $problem );
	}

	// 要確認が無く、送らなかったものがあれば、確認できませんでしたにする.
	if ( null !== $cross_origin ) {
		return vk_ai_connect_build_cross_origin_result( 'well_known', $cross_origin, $home_url );
	}
	return $has_failed ? vk_ai_connect_build_unknown_result( 'well_known', 'failed' ) : vk_ai_connect_build_diagnostic_result( 'well_known', 'ok' );
}

/**
 * 項目「AI が最初に読む案内」の要確認の結果を、理由ごとに組み立てる.
 *
 * @param string $problem 理由（vk_ai_connect_get_well_known_problem() の値）.
 * @return array 結果.
 */
function vk_ai_connect_build_well_known_warning( $problem ) {
	if ( 'redirect' === $problem ) {
		return vk_ai_connect_build_diagnostic_result(
			'well_known',
			'warning',
			__( 'The guide AI reads first is redirected to another address, and some AI cannot follow it.', 'vk-ai-connect' ),
			vk_ai_connect_join_sentences(
				array(
					__( 'Please check on the {link} screen whether a plugin redirects the addresses starting with /.well-known/.', 'vk-ai-connect' ),
					vk_ai_connect_get_diagnostic_hand_over_text(),
				)
			),
			vk_ai_connect_get_diagnostic_link( 'plugins' )
		);
	}
	if ( 'issuer' === $problem ) {
		return vk_ai_connect_build_diagnostic_result(
			'well_known',
			'warning',
			__( 'The guide AI reads first names an address that is different from this site\'s address.', 'vk-ai-connect' ),
			vk_ai_connect_join_sentences(
				array(
					__( 'The site address in "Settings > General" may differ from the address you are using, such as with or without "www".', 'vk-ai-connect' ),
					__( 'Please ask the person who built the site or manages it for you to look at this screen.', 'vk-ai-connect' ),
				)
			)
		);
	}

	if ( 'invalid' === $problem ) {
		return vk_ai_connect_build_diagnostic_result(
			'well_known',
			'warning',
			__( 'The guide AI reads first does not have the content AI needs to connect.', 'vk-ai-connect' ),
			vk_ai_connect_join_sentences(
				array(
					__( 'A plugin or the server settings may be replacing it with another page, such as a maintenance page.', 'vk-ai-connect' ),
					vk_ai_connect_get_diagnostic_hand_over_text(),
				)
			)
		);
	}

	// 見つからない・読めない場合。パーマリンクの保存し直しで直ることがある.
	return vk_ai_connect_build_diagnostic_result(
		'well_known',
		'warning',
		__( 'The guide AI reads first (/.well-known/) was not found on this site.', 'vk-ai-connect' ),
		vk_ai_connect_join_sentences(
			array(
				__( 'Please open the {link} screen and press "Save Changes" without changing anything.', 'vk-ai-connect' ),
				__( 'If it is still not found, a plugin or the server settings may be stopping it.', 'vk-ai-connect' ),
				__( 'Please ask the person who built the site or manages it for you to look at this screen.', 'vk-ai-connect' ),
			)
		),
		vk_ai_connect_get_diagnostic_link( 'permalink' )
	);
}

/**
 * 項目「ログイン情報（Authorization）」を判定する.
 *
 * 試しのトークンを付けて窓口に送った結果を見る。ヘッダーが届いていれば、窓口は「トークンが無効」を示して 401 を返す.
 * ヘッダーが削られていると、トークンが無いときと同じ 401 になる.
 *
 * @param mixed  $observation 試しのトークンを付けて窓口に送った結果.
 * @param mixed  $anonymous   ログイン情報なしで窓口に送った結果。窓口に届いていないときは判定できない.
 * @param string $endpoint    窓口のアドレス.
 * @return array 結果.
 */
function vk_ai_connect_check_authorization( $observation, $anonymous, $endpoint = '' ) {
	$kind = vk_ai_connect_classify_diagnostic_observation( $observation );

	if ( 'cross_origin' === $kind ) {
		return vk_ai_connect_build_cross_origin_result( 'authorization', $observation, $endpoint );
	}
	if ( 'failed' === $kind ) {
		return vk_ai_connect_build_unknown_result( 'authorization', 'failed' );
	}
	if ( 'bearer_invalid_token' === $kind ) {
		return vk_ai_connect_build_diagnostic_result( 'authorization', 'ok' );
	}

	// 窓口に届いていない（REST API の項目が要確認）ときは、ヘッダーの判定に進めない.
	$anonymous_kind = vk_ai_connect_classify_diagnostic_observation( $anonymous );
	if ( ! in_array( $anonymous_kind, array( 'bearer', 'bearer_invalid_token' ), true ) ) {
		return vk_ai_connect_build_unknown_result( 'authorization', 'unreachable' );
	}
	// 窓口には届いているが、応答からヘッダーが届いたかを読み取れないとき.
	if ( 'bearer' !== $kind ) {
		return vk_ai_connect_build_unknown_result( 'authorization', 'unjudged' );
	}

	return vk_ai_connect_build_diagnostic_result(
		'authorization',
		'warning',
		__( 'The login information AI sends (the Authorization header) is not reaching WordPress.', 'vk-ai-connect' ),
		vk_ai_connect_join_sentences(
			array(
				__( 'Please open the {link} screen and press "Save Changes" without changing anything, which rewrites the settings that pass the login information on.', 'vk-ai-connect' ),
				__( 'If it is still not reaching, a plugin or the server settings may be removing it.', 'vk-ai-connect' ),
				__( 'Please ask the person who built the site or manages it for you to look at this screen.', 'vk-ai-connect' ),
			)
		),
		vk_ai_connect_get_diagnostic_link( 'permalink' )
	);
}

/**
 * 診断の結果から、まとめの文と状態を作る.
 *
 * @param array[] $items 項目ごとの結果.
 * @return array status（ok か warning）・message・warning_ids（要確認の項目の ID）・link（message の {link} の行き先。無ければ null）を持つ配列.
 */
function vk_ai_connect_build_diagnostic_summary( $items ) {
	$total       = count( $items );
	$warning_ids = array();
	$unknown     = array(
		'failed'       => 0,
		'unreachable'  => 0,
		'unjudged'     => 0,
		'cross_origin' => 0,
	);
	$origins     = null;
	foreach ( $items as $item ) {
		if ( 'warning' === $item['status'] ) {
			$warning_ids[] = $item['id'];
		} elseif ( 'unknown' === $item['status'] ) {
			// 理由が分からないときは、通信の失敗として数える.
			$reason = isset( $item['reason'] ) && isset( $unknown[ $item['reason'] ] ) ? $item['reason'] : 'failed';
			++$unknown[ $reason ];
			if ( 'cross_origin' === $reason && null === $origins && ! empty( $item['origins'] ) ) {
				$origins = $item['origins'];
			}
		}
	}

	$sentences = array();
	if ( ! empty( $warning_ids ) ) {
		/* translators: 1: number of items that need checking, 2: total number of items. */
		$sentences[] = sprintf( __( '%1$d of %2$d items need checking.', 'vk-ai-connect' ), count( $warning_ids ), $total );
	} elseif ( 0 === array_sum( $unknown ) ) {
		/* translators: %d: total number of items. */
		$sentences[] = sprintf( __( 'No problem was found in the %d items.', 'vk-ai-connect' ), $total );
	}

	// 理由ごとに、本当の原因に合う文を出す。通信を止めている可能性は、通信が失敗したときだけ伝える.
	if ( $unknown['failed'] > 0 ) {
		/* translators: %d: number of items that could not be checked. */
		$sentences[] = sprintf( _n( '%d item could not be checked because the communication itself failed.', '%d items could not be checked because the communication itself failed.', $unknown['failed'], 'vk-ai-connect' ), $unknown['failed'] );
		$sentences[] = __( 'The site or the server may be blocking communication from this browser, so please check again after checking the other items.', 'vk-ai-connect' );
	}
	if ( $unknown['cross_origin'] > 0 ) {
		/* translators: %d: number of items that could not be checked. */
		$sentences[] = sprintf( _n( '%d item could not be checked because the address of this admin screen differs from the address of the site.', '%d items could not be checked because the address of this admin screen differs from the address of the site.', $unknown['cross_origin'], 'vk-ai-connect' ), $unknown['cross_origin'] );
		if ( ! empty( $origins['admin'] ) && ! empty( $origins['site'] ) ) {
			/* translators: 1: address of this admin screen, 2: address of the site. */
			$sentences[] = sprintf( __( 'This admin screen is open at %1$s, but the site is at %2$s, so this screen cannot send checks to the site.', 'vk-ai-connect' ), $origins['admin'], $origins['site'] );
		}
		$sentences[] = __( 'Please open this admin screen at the same address as the site and run the diagnosis again. Also check on the {link} screen that "WordPress Address (URL)" and "Site Address (URL)" are not different.', 'vk-ai-connect' );
		$sentences[] = __( 'If you cannot change it yourself, please ask the person who built the site or manages it for you to look at this screen.', 'vk-ai-connect' );
	}
	if ( $unknown['unreachable'] > 0 ) {
		$sentences[] = __( 'The "Login information (Authorization)" item can be checked after the "REST API (the entrance AI uses)" item is fixed.', 'vk-ai-connect' );
	}
	if ( $unknown['unjudged'] > 0 ) {
		/* translators: %d: number of items that could not be checked. */
		$sentences[] = sprintf( _n( '%d item could not be checked because the response was not what was expected.', '%d items could not be checked because the response was not what was expected.', $unknown['unjudged'], 'vk-ai-connect' ), $unknown['unjudged'] );
		$sentences[] = vk_ai_connect_get_diagnostic_hand_over_text();
	}

	return array(
		'status'      => ( empty( $warning_ids ) && 0 === array_sum( $unknown ) ) ? 'ok' : 'warning',
		'message'     => vk_ai_connect_join_sentences( $sentences ),
		'warning_ids' => $warning_ids,
		'link'        => $unknown['cross_origin'] > 0 ? vk_ai_connect_get_diagnostic_link( 'general' ) : null,
	);
}

/**
 * 文の中の {link} を、画面名と URL に置き換える（コピー用の文字列に使う）.
 *
 * @param string     $text 文。{link} を含むことがある.
 * @param array|null $link label と url を持つリンク.
 * @return string 置き換えた文.
 */
function vk_ai_connect_replace_link_placeholder( $text, $link ) {
	if ( empty( $link ) ) {
		return $text;
	}
	return str_replace( '{link}', $link['label'] . ' (' . $link['url'] . ')', $text );
}

/**
 * 「確認できませんでした」の項目の理由を、1 行の短い文にして返す.
 *
 * @param array $item 項目の結果（reason・origins を持つことがある）.
 * @return string 理由の文。reason が無いときは通信の失敗として扱う.
 */
function vk_ai_connect_get_unknown_reason_text( $item ) {
	$reason = isset( $item['reason'] ) ? $item['reason'] : 'failed';
	if ( 'cross_origin' === $reason ) {
		$admin = ! empty( $item['origins']['admin'] ) ? $item['origins']['admin'] : '';
		$site  = ! empty( $item['origins']['site'] ) ? $item['origins']['site'] : '';
		/* translators: 1: address of the admin screen, 2: address of the site. */
		return sprintf( __( 'The address of the admin screen (%1$s) differs from the address of the site (%2$s), so it could not be checked from this screen.', 'vk-ai-connect' ), $admin, $site );
	}
	if ( 'unreachable' === $reason ) {
		return __( 'It could not be checked because the REST API did not answer as expected.', 'vk-ai-connect' );
	}
	if ( 'unjudged' === $reason ) {
		return __( 'It could not be checked because the response was not what was expected.', 'vk-ai-connect' );
	}
	return __( 'It could not be checked because the communication itself failed.', 'vk-ai-connect' );
}

/**
 * 結果を、管理を任せている人へ渡すための文字列にする.
 *
 * @param array[] $items   項目ごとの結果.
 * @param string  $summary まとめの文.
 * @param string  $site    サイトのアドレス.
 * @return string 行ごとに改行で区切った文字列.
 */
function vk_ai_connect_build_diagnostic_copy_text( $items, $summary, $site ) {
	$labels = array(
		'ok'      => __( 'OK', 'vk-ai-connect' ),
		'warning' => __( 'Needs checking', 'vk-ai-connect' ),
		'unknown' => __( 'Could not be checked', 'vk-ai-connect' ),
	);

	$lines = array(
		/* translators: %s: site address. */
		sprintf( __( 'Connection diagnosis of %s', 'vk-ai-connect' ), $site ),
		$summary,
	);
	foreach ( $items as $item ) {
		$lines[] = sprintf( '- [%1$s] %2$s', $labels[ $item['status'] ], $item['title'] );
		if ( 'warning' === $item['status'] ) {
			$action  = vk_ai_connect_replace_link_placeholder( $item['action'], $item['link'] );
			$lines[] = '  ' . $item['problem'];
			$lines[] = '  ' . $action;
		} elseif ( 'unknown' === $item['status'] ) {
			$lines[] = '  ' . vk_ai_connect_get_unknown_reason_text( $item );
		}
	}
	return implode( "\n", $lines );
}

/**
 * 診断の全項目を判定して、結果とまとめを返す.
 *
 * @param array $observations ブラウザが確かめた結果（キーは確認の ID）.
 * @param array $state        サイトの状態。home_url・is_ssl・behind_cloudflare・permalink_structure・app_passwords_blocked_scope・issuer・endpoint（窓口のアドレス）を持つ.
 * @return array items（項目ごとの結果）・summary（まとめ）・copy_text を持つ配列.
 */
function vk_ai_connect_evaluate_diagnostics( $observations, $state ) {
	$anonymous = isset( $observations['endpoint_anonymous'] ) ? $observations['endpoint_anonymous'] : null;
	$token     = isset( $observations['endpoint_token'] ) ? $observations['endpoint_token'] : null;

	// AI がサイトに届くまでの順に判定する.
	$items = array(
		vk_ai_connect_check_visibility( $state['home_url'], $observations ),
		vk_ai_connect_check_https( $state['home_url'], $state['is_ssl'], $state['behind_cloudflare'] ),
		vk_ai_connect_check_permalink( $state['permalink_structure'] ),
		vk_ai_connect_check_application_passwords( $state['app_passwords_blocked_scope'] ),
		vk_ai_connect_check_rest_api( $anonymous, $state['endpoint'] ),
		vk_ai_connect_check_well_known( $observations, $state['issuer'], $state['endpoint'], $state['home_url'] ),
		vk_ai_connect_check_authorization( $token, $anonymous, $state['endpoint'] ),
	);

	$summary = vk_ai_connect_build_diagnostic_summary( $items );
	return array(
		'items'     => $items,
		'summary'   => $summary,
		'copy_text' => vk_ai_connect_build_diagnostic_copy_text( $items, vk_ai_connect_replace_link_placeholder( $summary['message'], $summary['link'] ), $state['home_url'] ),
	);
}
