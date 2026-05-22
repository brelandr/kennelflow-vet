<?php
/**
 * Admin AJAX (hub ping for scripts / integrations).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Ajax
 */
class KennelFlow_Vet_Ajax {

	/**
	 * Nonce action for hub ping (must match wp_localize_script / admin-ajax.js).
	 */
	const HUB_PING_NONCE_ACTION = 'kfvet_hub_ping';

	/**
	 * Register wp_ajax_* hooks.
	 *
	 * @return void
	 */
	public static function register_hooks() {
		add_action( 'wp_ajax_kfvet_hub_ping', array( __CLASS__, 'handle_hub_ping' ) );

		/**
		 * Fires after KennelFlow Vet registers AJAX hooks.
		 *
		 * @since 0.1.0
		 */
		do_action( 'kfvet_register_ajax' );
	}

	/**
	 * JSON hub status for admin scripts (plugin version, hub readiness).
	 *
	 * POST: action=kfvet_hub_ping, nonce=(from kfvetAjax).
	 *
	 * @return void
	 */
	public static function handle_hub_ping() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified immediately below (matches localized `kfvetAjax.nonce`).
		if ( ! isset( $_POST['nonce'] ) || ! is_string( $_POST['nonce'] ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Invalid security token.', 'kennelflow-vet' ),
				),
				403
			);
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST['nonce'] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( ! wp_verify_nonce( $nonce, self::HUB_PING_NONCE_ACTION ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Invalid security token.', 'kennelflow-vet' ),
				),
				403
			);
		}

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Sorry, you are not allowed to do this.', 'kennelflow-vet' ),
				),
				403
			);
		}

		$data = array(
			'slug'       => 'kennelflow-vet',
			'version'    => KENNELFLOW_VET_VERSION,
			'hub_ready'  => did_action( 'kfvet_hub_ready' ) > 0,
			'pro_active' => apply_filters( 'kfvet_pro_active', function_exists( 'kfvet_pro' ) ),
		);

		$data = apply_filters( 'kfvet_ajax_hub_ping_data', $data );

		wp_send_json_success( $data );
	}
}
