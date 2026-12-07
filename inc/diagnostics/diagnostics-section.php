<?php
/**
 * 接続の診断: 「ユーザー > AI との接続」画面の節の表示と、画面用の CSS・JavaScript の読み込み.
 *
 * @package vk-ai-connect
 */

defined( 'ABSPATH' ) || exit;

/**
 * 診断の節の見出しの id（画面内リンクの行き先）.
 */
const VK_AI_CONNECT_DIAGNOSE_ANCHOR = 'diagnose';

/**
 * 診断の節へ飛ぶ、1 文のリンクの HTML を返す.
 *
 * @return string リンクを含む 1 文（<a> だけを含む HTML）.
 */
function vk_ai_connect_get_diagnose_link_sentence() {
	return sprintf(
		/* translators: %s: link to the connection diagnosis section. */
		esc_html__( 'If the AI cannot connect, see %s.', 'vk-ai-connect' ),
		'<a href="#' . esc_attr( VK_AI_CONNECT_DIAGNOSE_ANCHOR ) . '">' . esc_html__( 'the connection diagnosis', 'vk-ai-connect' ) . '</a>'
	);
}

/**
 * 診断の画面用の CSS と JavaScript を、管理者にだけ読み込む.
 *
 * 画面用の connections.js（コピーのボタン）の後に読み込む.
 *
 * @param string $hook_suffix 表示中の管理画面のフック名.
 * @return void
 */
function vk_ai_connect_enqueue_diagnostics_assets( $hook_suffix ) {
	$slug = vk_ai_connect_get_connections_page_slug();
	if ( ! in_array( $hook_suffix, array( 'users_page_' . $slug, 'profile_page_' . $slug ), true ) || ! vk_ai_connect_can_run_diagnostics() ) {
		return;
	}

	wp_enqueue_style( 'vk-ai-connect-diagnostics', VK_AI_CONNECT_URL . 'assets/css/diagnostics.css', array( 'vk-ai-connect-connections', 'dashicons' ), VK_AI_CONNECT_VERSION );
	wp_enqueue_script( 'vk-ai-connect-diagnostics', VK_AI_CONNECT_URL . 'assets/js/diagnostics.js', array( 'vk-ai-connect-connections' ), VK_AI_CONNECT_VERSION, true );

	// 確かめる先・判定用の REST API・項目の見出し・画面に出す文言を渡す.
	$titles = array();
	foreach ( vk_ai_connect_get_diagnostic_titles() as $id => $title ) {
		$titles[] = array(
			'id'    => $id,
			'title' => $title,
		);
	}
	wp_localize_script(
		'vk-ai-connect-diagnostics',
		'vkAiConnectDiagnostics',
		array(
			'evaluateUrl' => rest_url( 'vk-ai-connect/v1/diagnostics/evaluate' ),
			'nonce'       => wp_create_nonce( 'wp_rest' ),
			'timeoutMs'   => 10000,
			'probes'      => vk_ai_connect_get_diagnostic_probes( vk_ai_connect_get_oauth_issuer() ),
			'items'       => $titles,
			'last'        => vk_ai_connect_get_last_diagnostics(),
			'i18n'        => array(
				'run'        => __( 'Run diagnosis', 'vk-ai-connect' ),
				'runAgain'   => __( 'Run diagnosis again', 'vk-ai-connect' ),
				'running'    => __( 'Checking…', 'vk-ai-connect' ),
				'ok'         => __( 'OK', 'vk-ai-connect' ),
				'warning'    => __( 'Needs checking', 'vk-ai-connect' ),
				'unknown'    => __( 'Could not be checked', 'vk-ai-connect' ),
				'checking'   => __( 'Checking', 'vk-ai-connect' ),
				/* translators: %s: date and time of the last diagnosis. */
				'lastRun'    => __( 'Last diagnosis: %s', 'vk-ai-connect' ),
				'failed'     => __( 'Could not get the result of the diagnosis. Please try again.', 'vk-ai-connect' ),
				'itemsLabel' => __( 'Items to check:', 'vk-ai-connect' ),
			),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'vk_ai_connect_enqueue_diagnostics_assets' );

/**
 * 診断の節の「それでもつながらないとき」の案内を表示する.
 *
 * @return void
 */
function vk_ai_connect_render_diagnostics_tips() {
	?>
	<section class="vk-ai-connect-section">
		<h3><?php esc_html_e( 'If it still does not connect', 'vk-ai-connect' ); ?></h3>
		<p class="vk-ai-connect-description"><?php esc_html_e( 'Even when every item is OK, there are causes that cannot be checked from inside the site.', 'vk-ai-connect' ); ?></p>
		<ul class="ul-disc vk-ai-connect-notes">
			<?php if ( vk_ai_connect_is_behind_cloudflare( $_SERVER ) ) : ?>
				<li><?php esc_html_e( 'Cloudflare is in front of this site. Please check that its security settings do not block access from the servers of AI companies.', 'vk-ai-connect' ); ?></li>
			<?php endif; ?>
			<li><?php esc_html_e( 'If the rental server\'s restriction on access from overseas is on, only the Claude app may fail to connect (Claude Code and Codex can connect).', 'vk-ai-connect' ); ?></li>
			<li>
				<?php
				printf(
					/* translators: %s: link to the plugins screen. */
					esc_html__( 'The settings of a security plugin may be stopping the connection. Please check the plugins on the %s screen.', 'vk-ai-connect' ),
					'<a href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'Plugins', 'vk-ai-connect' ) . '</a>'
				);
				?>
			</li>
			<li><?php esc_html_e( 'If a connector failed in the Claude app, delete it and add it again.', 'vk-ai-connect' ); ?></li>
			<li>
				<?php
				printf(
					/* translators: %s: the host name of this site (example.com). */
					esc_html__( 'To have Claude register a large image, add this site\'s domain (%s) to "Settings > Capabilities > Allowed websites" in Claude.', 'vk-ai-connect' ),
					esc_html( vk_ai_connect_get_site_host() )
				);
				?>
			</li>
		</ul>
	</section>
	<?php
}

/**
 * 「つながらないとき（接続の診断）」の節を表示する.
 *
 * 診断の実行と結果は、サイトの設定を変えられる人（manage_options）だけに出す。ほかの人には、管理者に見てもらう案内の 1 文だけを出す.
 *
 * @return void
 */
function vk_ai_connect_render_diagnostics_section() {
	?>
	<h2 id="<?php echo esc_attr( VK_AI_CONNECT_DIAGNOSE_ANCHOR ); ?>" class="vk-ai-connect-diagnose-heading"><?php esc_html_e( 'If it does not connect (connection diagnosis)', 'vk-ai-connect' ); ?></h2>
	<?php if ( ! vk_ai_connect_can_run_diagnostics() ) : ?>
		<p><?php esc_html_e( 'Please ask the site administrator to look at the connection diagnosis on this screen.', 'vk-ai-connect' ); ?></p>
		<?php return; ?>
	<?php endif; ?>

	<section class="vk-ai-connect-section vk-ai-connect-diagnose">
		<p class="vk-ai-connect-description"><?php esc_html_e( 'If the AI cannot connect, press "Run diagnosis". It sends requests to the entrance of this site from this browser, the way an AI does, and looks for the cause.', 'vk-ai-connect' ); ?></p>
		<p class="vk-ai-connect-diagnose-actions">
			<button type="button" class="button button-primary" id="vk-ai-connect-diagnose-run"><?php esc_html_e( 'Run diagnosis', 'vk-ai-connect' ); ?></button>
			<span class="vk-ai-connect-muted" id="vk-ai-connect-diagnose-last"></span>
		</p>
		<div id="vk-ai-connect-diagnose-summary" class="vk-ai-connect-diagnose-summary" role="status" aria-live="polite"></div>
		<ul class="vk-ai-connect-diagnose-list" id="vk-ai-connect-diagnose-list" hidden></ul>
		<div class="vk-ai-connect-copy-row vk-ai-connect-diagnose-copy" id="vk-ai-connect-diagnose-copy-row" hidden>
			<label for="vk-ai-connect-diagnose-copy" class="screen-reader-text"><?php esc_html_e( 'Result of the diagnosis', 'vk-ai-connect' ); ?></label>
			<textarea id="vk-ai-connect-diagnose-copy" class="large-text code" rows="4" readonly></textarea>
			<button type="button" class="button vk-ai-connect-copy" data-target="vk-ai-connect-diagnose-copy" aria-describedby="vk-ai-connect-diagnose-copy" data-copied="<?php esc_attr_e( 'Copied.', 'vk-ai-connect' ); ?>" data-failed="<?php esc_attr_e( 'Could not copy. Please select the text and copy it.', 'vk-ai-connect' ); ?>"><?php esc_html_e( 'Copy the result', 'vk-ai-connect' ); ?></button>
			<span class="vk-ai-connect-copy-status" role="status" aria-live="polite"></span>
		</div>
	</section>

	<?php vk_ai_connect_render_diagnostics_tips(); ?>
	<?php
}
