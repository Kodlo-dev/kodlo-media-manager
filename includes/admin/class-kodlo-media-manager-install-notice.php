<?php
/**
 * Kodlo Media Manager installation notice and dismissal endpoint.
 *
 * This class shows the first-run settings reminder to administrators and
 * stores its authenticated permanent dismissal.
 *
 * @package Kodlo_Media_Manager
 */

defined( 'ABSPATH' ) || exit;

final class Kodlo_Media_Manager_Install_Notice {

	/** Registers notice rendering and dismissal hooks. */
	public function __construct() {
		add_action( 'admin_notices', array( $this, 'render' ) );
		add_action( 'wp_ajax_kodlo_media_manager_dismiss_install_notice', array( $this, 'ajax_dismiss' ) );
	}

	/** Renders the first-run settings reminder. */
	public function render(): void {
		if ( (bool) get_option( 'kodlo_media_manager_notice_dismissed', 0 )
			|| ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings_url = admin_url( 'options-media.php#kodlo_media_manager_section' );
		?>
		<div class="notice notice-info is-dismissible kodlo-media-manager-install-notice" id="kodlo-media-manager-install-notice">
			<p>
				<strong><?php esc_html_e( 'Thank you for installing Kodlo Media Manager!', 'kodlo-media-manager' ); ?></strong>
				<?php
				echo wp_kses_post(
					sprintf(
						/* translators: %s: settings page URL */
						__( 'Starter upload rules are active. Please <a href="%s">review the settings page</a> and adjust the formats, limits, and filename policy for this site.', 'kodlo-media-manager' ),
						esc_url( $settings_url )
					)
				);
				?>
			</p>
		</div>
		<?php
	}

	/** Permanently dismisses the first-run reminder for the current site. */
	public function ajax_dismiss(): void {
		$nonce = isset( $_POST['_wpnonce'] ) && is_scalar( $_POST['_wpnonce'] )
			? sanitize_text_field( wp_unslash( (string) $_POST['_wpnonce'] ) )
			: '';

		if ( ! wp_verify_nonce( $nonce, 'kodlo_media_manager_dismiss_nonce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid nonce.', 'kodlo-media-manager' ) ), 403 );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'No permission.', 'kodlo-media-manager' ) ), 403 );
		}

		update_option( 'kodlo_media_manager_notice_dismissed', 1 );
		wp_send_json_success();
	}
}
