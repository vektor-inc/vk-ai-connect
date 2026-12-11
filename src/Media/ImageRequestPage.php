<?php
/**
 * 人が画像を入れるページの表示.
 *
 * @package vk-ai-connector-core
 */

namespace VektorInc\AiConnectorCore\Media;

use VektorInc\AiConnectorCore\Core;

/**
 * ログインしていない人もリンクで開けるページを、テーマを使わずに出す。
 *
 * @internal
 */
class ImageRequestPage {
	/**
	 * リンクのトークンを渡す URL のパラメーター名.
	 */
	public const QUERY_VAR = 'vk-ai-images';

	/**
	 * アセットのハンドル名.
	 */
	private const HANDLE = 'vk-ai-connector-core-image-request';

	/**
	 * ページの URL を返す.
	 *
	 * @param string $token トークン.
	 * @return string URL.
	 */
	public static function get_url( $token ) {
		return add_query_arg( self::QUERY_VAR, $token, home_url( '/' ) );
	}

	/**
	 * ページの URL で開かれていたら、ページを出して終える.
	 *
	 * @return void
	 */
	public static function maybe_render() {
		if ( ! isset( $_GET[ self::QUERY_VAR ] ) || ! is_string( $_GET[ self::QUERY_VAR ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- 表示だけで、リンクのトークンで認可する.
			return;
		}
		$token  = sanitize_key( wp_unslash( $_GET[ self::QUERY_VAR ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- 同上.
		$record = ImageRequest::find( $token );

		// URL を知る人だけのページなので、キャッシュ・検索・外部への URL の漏れ・埋め込みを防ぐ.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- キャッシュ系プラグインが読む定数.
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Frame-Options: DENY' );
		header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
		status_header( is_wp_error( $record ) ? 403 : 200 );

		echo self::get_html( $token, $record ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_html() の中で安全化している.
		exit;
	}

	/**
	 * ページの HTML を返す.
	 *
	 * @param string                         $token  トークン.
	 * @param array<string, mixed>|\WP_Error $record 依頼の内容。使えないリンクならエラー.
	 * @return string HTML（出力用に安全化済み）.
	 */
	public static function get_html( $token, $record ) {
		wp_register_style( self::HANDLE, Core::asset_url( 'assets/css/image-request.css' ), array(), Core::VERSION );
		wp_register_script( self::HANDLE, Core::asset_url( 'assets/js/image-request.js' ), array(), Core::VERSION, true );
		$is_error = is_wp_error( $record );

		ob_start();
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<title><?php echo esc_html( __( 'Add images', 'vk-ai-connector-core' ) . ' - ' . get_bloginfo( 'name', 'display' ) ); ?></title>
		<?php wp_print_styles( self::HANDLE ); ?>
</head>
<body>
<main class="image-request">
	<p class="image-request__site"><?php bloginfo( 'name' ); ?></p>
		<?php if ( $is_error ) : ?>
	<h1><?php esc_html_e( 'This link cannot be used', 'vk-ai-connector-core' ); ?></h1>
	<p><?php echo esc_html( self::get_error_text( $record ) ); ?></p>
		<?php else : ?>
	<h1><?php esc_html_e( 'Add images', 'vk-ai-connector-core' ); ?></h1>
	<p><?php esc_html_e( 'Drop, paste or choose an image in each box.', 'vk-ai-connector-core' ); ?></p>
			<?php self::render_slots( $token, $record ); ?>
	<p class="image-request__done"><?php esc_html_e( 'When you have added the images, go back to the chat and tell the AI you are done.', 'vk-ai-connector-core' ); ?></p>
			<?php wp_print_scripts( self::HANDLE ); ?>
		<?php endif; ?>
</main>
</body>
</html>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * リンクが使えない理由を、ページを開いた人向けの文で返す.
	 *
	 * @param \WP_Error $error エラー.
	 * @return string 文.
	 */
	private static function get_error_text( $error ) {
		if ( 'vk_ai_connector_core_invalid_image_request' === $error->get_error_code() ) {
			return __( 'This link is invalid or has expired. Ask the AI for a new link.', 'vk-ai-connector-core' );
		}
		return __( 'Uploading images from AI is not allowed on this site. Ask the site administrator.', 'vk-ai-connector-core' );
	}

	/**
	 * 画像を入れる枠を出力する.
	 *
	 * @param string               $token  トークン.
	 * @param array<string, mixed> $record 依頼の内容.
	 * @return void
	 */
	private static function render_slots( $token, $record ) {
		$filled = ImageRequest::get_filled_slots( ImageRequest::get_request_id( $token ), (int) $record['user_id'] );
		$config = array(
			'endpoint' => rest_url( UploadToken::VK_AI_CONNECTOR_CORE_REST_NAMESPACE . '/image-request/' . $token . '/' ),
			'maxBytes' => ImageUpload::vk_ai_connector_core_get_max_image_bytes( 'direct' ),
			'types'    => ImageUpload::vk_ai_connector_core_get_allowed_image_mime_types(),
			'text'     => array(
				'uploading'   => __( 'Adding the image...', 'vk-ai-connector-core' ),
				'added'       => __( 'Added. You can replace it with another image.', 'vk-ai-connector-core' ),
				'failed'      => __( 'The image could not be added. Try again.', 'vk-ai-connector-core' ),
				'unsupported' => __( 'This file cannot be used. Choose a JPEG, PNG, GIF or WebP image.', 'vk-ai-connector-core' ),
				'tooLarge'    => __( 'The image is too large. Choose a smaller image.', 'vk-ai-connector-core' ),
				'expired'     => __( 'This link can no longer be used. Ask the AI for a new link.', 'vk-ai-connector-core' ),
			),
		);
		?>
	<div class="image-request__slots" data-image-request="<?php echo esc_attr( (string) wp_json_encode( $config ) ); ?>">
		<?php foreach ( $record['slots'] as $slot => $slot_data ) : ?>
			<?php
			$slot    = (string) $slot;
			$preview = isset( $filled[ $slot ] ) ? (string) wp_get_attachment_image_url( $filled[ $slot ], 'medium' ) : '';
			?>
		<section class="image-request__slot" data-slot="<?php echo esc_attr( $slot ); ?>">
			<h2 id="image-request-label-<?php echo esc_attr( $slot ); ?>">
				<?php
				/* translators: 1: slot number such as 01, 2: description of the image. */
				echo esc_html( sprintf( __( 'Image %1$s: %2$s', 'vk-ai-connector-core' ), $slot, $slot_data['label'] ) );
				?>
			</h2>
			<label class="image-request__drop">
				<input class="image-request__input" type="file" accept="<?php echo esc_attr( implode( ',', $config['types'] ) ); ?>" aria-labelledby="image-request-label-<?php echo esc_attr( $slot ); ?>">
				<img class="image-request__preview" alt=""<?php echo $preview ? ' src="' . esc_url( $preview ) . '"' : ' hidden'; ?>>
				<span class="image-request__button"><?php esc_html_e( 'Choose an image', 'vk-ai-connector-core' ); ?></span>
				<span class="image-request__hint"><?php esc_html_e( 'or drop or paste it here', 'vk-ai-connector-core' ); ?></span>
			</label>
			<p class="image-request__status" role="status"><?php echo $preview ? esc_html( $config['text']['added'] ) : ''; ?></p>
		</section>
		<?php endforeach; ?>
	</div>
		<?php
	}
}
