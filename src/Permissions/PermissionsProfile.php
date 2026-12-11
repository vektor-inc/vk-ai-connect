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
	 * 対象ごとにまとめた操作許可表と一括選択ボタンを表示する。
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
		// 離れて定義された項目も、対象ごとにまとめる.
		$groups = array();
		foreach ( AiPermissions::items() as $key => $item ) {
			$groups[ $item['group'] ][ $key ] = $item;
		}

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

					<div class="vk-ai-permissions-bulk" hidden>
						<button type="button" class="button" data-selected="true" data-message="<?php esc_attr_e( 'All operations selected.', 'vk-ai-connector-core' ); ?>"><?php esc_html_e( 'Select all', 'vk-ai-connector-core' ); ?></button>
						<button type="button" class="button" data-selected="false" data-message="<?php esc_attr_e( 'All operations deselected.', 'vk-ai-connector-core' ); ?>"><?php esc_html_e( 'Deselect all', 'vk-ai-connector-core' ); ?></button>
					</div>
					<span class="screen-reader-text vk-ai-permissions-status" role="status" aria-atomic="true"></span>
					<table class="widefat vk-ai-permissions-table">
						<caption class="screen-reader-text"><?php esc_html_e( 'Choose operations to allow', 'vk-ai-connector-core' ); ?></caption>
						<thead><tr>
							<th scope="col"><?php esc_html_e( 'Target', 'vk-ai-connector-core' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Operations to allow', 'vk-ai-connector-core' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Notes', 'vk-ai-connector-core' ); ?></th>
						</tr></thead>
						<?php foreach ( $groups as $group => $items ) : ?>
							<tbody>
							<?php
							$first    = true;
							$group_id = 'vk-ai-permissions-group-' . sanitize_key( $group );
							foreach ( $items as $key => $item ) :
								$note_id = 'vk-ai-permissions-' . $key . '-description';
								?>
								<tr class="<?php echo $item['note'] ? 'has-note' : ''; ?>">
									<?php if ( $first ) : ?>
										<th scope="rowgroup" rowspan="<?php echo esc_attr( count( $items ) ); ?>" id="<?php echo esc_attr( $group_id ); ?>"><?php echo esc_html( $group_labels[ $group ] ?? $group ); ?></th>
										<?php $first = false; ?>
									<?php endif; ?>
									<td class="vk-ai-permissions-operation"><label><input type="checkbox" name="vk_ai_permissions_allowed[]" value="<?php echo esc_attr( $key ); ?>" aria-describedby="<?php echo esc_attr( $group_id . ( $item['note'] ? ' ' . $note_id : '' ) ); ?>" <?php checked( in_array( $key, $settings['allowed'], true ) ); ?> /><span><?php echo esc_html( $item['label'] ); ?></span></label></td>
									<td class="vk-ai-permissions-note">
										<?php if ( $item['note'] ) : ?>
											<span id="<?php echo esc_attr( $note_id ); ?>"><?php echo esc_html( $item['note'] ); ?></span>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						<?php endforeach; ?>
					</table>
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
