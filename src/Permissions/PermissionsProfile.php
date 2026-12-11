<?php
/**
 * プロフィール画面の AI 操作許可欄。
 *
 * @package vk-ai-connector-core
 */

namespace VektorInc\AiConnectorCore\Permissions;

/**
 * プロフィールの表示と保存。
 *
 * @internal
 */
class PermissionsProfile {
	/**
	 * 操作許可欄を表示する。
	 *
	 * @param \WP_User $user 表示中のユーザー.
	 * @return void
	 */
	public static function render( $user ) {
		if ( is_network_admin() || ! current_user_can( 'edit_user', $user->ID ) ) {
			return;
		}
		$settings     = AiPermissions::get( $user->ID );
		$group_labels = array(
			'Posts'  => __( 'Posts', 'vk-ai-connector-core' ),
			'Images' => __( 'Images', 'vk-ai-connector-core' ),
			'Terms'  => __( 'Categories and tags', 'vk-ai-connector-core' ),
		);
		?>
		<table class="form-table" role="presentation"><tr>
		<th scope="row"><?php esc_html_e( 'Operations entrusted to AI', 'vk-ai-connector-core' ); ?></th>
		<td>
			<fieldset>
				<legend class="screen-reader-text"><span><?php esc_html_e( 'Operations entrusted to AI', 'vk-ai-connector-core' ); ?></span></legend>
				<?php
				$roles = array_map(
					static function ( $role ) {
						return translate_user_role( wp_roles()->roles[ $role ]['name'] ?? $role );
					},
					$user->roles
				);
				?>
				<p class="description vk-ai-permissions-overview"><?php printf( /* translators: 1: user's role names, 2: save button name. */ esc_html__( 'AI can only perform operations allowed by this user’s role (%1$s) and enabled here. Press “%2$s” to apply the change to all connected AI immediately.', 'vk-ai-connector-core' ), esc_html( implode( ', ', $roles ) ), esc_html( get_current_user_id() === $user->ID ? __( 'Update Profile', 'vk-ai-connector-core' ) : __( 'Update User', 'vk-ai-connector-core' ) ) ); ?></p>
				<?php wp_nonce_field( 'vk_ai_permissions_' . $user->ID, 'vk_ai_permissions_nonce' ); ?>
				<div class="vk-ai-permissions-option">
					<label><input type="radio" name="vk_ai_permissions_mode" value="all" aria-describedby="vk-ai-permissions-all-description" <?php checked( $settings['mode'], 'all' ); ?> /><?php esc_html_e( 'Allow everything this user can do', 'vk-ai-connector-core' ); ?></label>
					<p class="description" id="vk-ai-permissions-all-description"><?php esc_html_e( 'Future AI operations will also be allowed.', 'vk-ai-connector-core' ); ?></p>
				</div>
				<div class="vk-ai-permissions-option">
					<label><input type="radio" name="vk_ai_permissions_mode" value="select" aria-describedby="vk-ai-permissions-select-description" <?php checked( $settings['mode'], 'select' ); ?> /><?php esc_html_e( 'Choose operations to allow', 'vk-ai-connector-core' ); ?></label>
					<p class="description" id="vk-ai-permissions-select-description"><?php esc_html_e( 'Future AI operations will remain unavailable until enabled here.', 'vk-ai-connector-core' ); ?></p>
				</div>
				<div id="vk-ai-permissions-choices">
					<p><?php esc_html_e( 'Connected AI can always read posts, including drafts, and see the site name and WordPress version.', 'vk-ai-connector-core' ); ?></p>
					<?php $group = ''; foreach ( AiPermissions::items() as $key => $item ) : ?>
						<?php
						if ( $group !== $item['group'] ) :
							$group = $item['group'];
							?>
							<h4 class="vk-ai-permissions-group-heading"><?php echo esc_html( $group_labels[ $group ] ); ?></h4><?php endif; ?>
						<div class="vk-ai-permissions-option">
							<label><input type="checkbox" name="vk_ai_permissions_allowed[]" value="<?php echo esc_attr( $key ); ?>" <?php echo $item['note'] ? 'aria-describedby="vk-ai-permissions-' . esc_attr( $key ) . '-description"' : ''; ?> <?php checked( in_array( $key, $settings['allowed'], true ) ); ?> /><?php echo esc_html( $item['label'] ); ?></label>
							<?php if ( $item['note'] ) : ?>
								<p class="description" id="vk-ai-permissions-<?php echo esc_attr( $key ); ?>-description"><?php echo esc_html( $item['note'] ); ?></p>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				</div>
			</fieldset>
		</td></tr></table>
		<?php
	}

	/**
	 * 権限と nonce を確かめて保存する。
	 *
	 * @param int $user_id 保存対象のユーザー ID.
	 * @return void
	 */
	public static function save( $user_id ) {
		if ( is_network_admin() || ! current_user_can( 'edit_user', $user_id ) || ! isset( $_POST['vk_ai_permissions_nonce'], $_POST['vk_ai_permissions_mode'] ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST['vk_ai_permissions_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'vk_ai_permissions_' . $user_id ) ) {
			return;
		}
		$mode    = sanitize_key( wp_unslash( $_POST['vk_ai_permissions_mode'] ) );
		$allowed = isset( $_POST['vk_ai_permissions_allowed'] ) && is_array( $_POST['vk_ai_permissions_allowed'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['vk_ai_permissions_allowed'] ) ) : array();
		AiPermissions::save( $user_id, $mode, $allowed );
	}
}
