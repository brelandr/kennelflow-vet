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
	const HUB_PING_NONCE_ACTION = 'kennelflow_vet_hub_ping';

	/**
	 * Register wp_ajax_* hooks.
	 *
	 * @return void
	 */
	public static function register_hooks() {
		add_action( 'wp_ajax_kennelflow_vet_hub_ping', array( __CLASS__, 'handle_hub_ping' ) );

		/**
		 * Fires after Vet Press registers AJAX hooks.
		 *
		 * @since 0.1.0
		 */
		do_action( 'kennelflow_vet_register_ajax' );
	}

	/**
	 * JSON hub status for admin scripts (plugin version, hub readiness).
	 *
	 * POST: action=kennelflow_vet_hub_ping, nonce=(from kennelflowVetAjax).
	 *
	 * @return void
	 */
	public static function handle_hub_ping() {
		// Golden nonce (AJAX): verify before capability / payload reads (matches localized `nonce` query arg).
		$nonce_value = isset( $_REQUEST['nonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['nonce'] ) ) : '';
		if ( '' === $nonce_value || ! wp_verify_nonce( $nonce_value, self::HUB_PING_NONCE_ACTION ) ) {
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
			'hub_ready'  => did_action( 'kennelflow_vet_hub_ready' ) > 0,
			'pro_active' => function_exists( 'kennelflow_vet_pro' ),
		);

		$data = apply_filters( 'kennelflow_vet_ajax_hub_ping_data', $data );

		wp_send_json_success( $data );
	}
}
