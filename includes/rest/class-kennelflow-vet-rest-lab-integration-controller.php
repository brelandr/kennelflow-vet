<?php
/**
 * REST: Lab / diagnostic vendor integration (webhooks, provider registry).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_REST_Lab_Integration_Controller
 */
class KennelFlow_Vet_REST_Lab_Integration_Controller extends WP_REST_Controller {

	/**
	 * Namespace.
	 *
	 * @var string
	 */
	protected $namespace = 'kennelflow-vet/v1';

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/lab-integration/providers',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_providers' ),
					'permission_callback' => array( $this, 'permissions_read_emr' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/lab-integration/webhook/(?P<provider>[a-z0-9_-]+)',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'receive_webhook' ),
					'permission_callback' => array( $this, 'permission_inbound_lab_webhook' ),
					'args'                => array(
						'provider' => array(
							'sanitize_callback' => 'sanitize_key',
						),
					),
				),
			)
		);
	}

	/**
	 * Read EMR permission (same as EMR controller).
	 *
	 * @return bool
	 */
	public function permissions_read_emr() {
		return current_user_can( KennelFlow_Vet_Capabilities::CAP_READ_EMR )
			|| current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_EMR )
			|| current_user_can( 'manage_options' );
	}

	/**
	 * Inbound lab vendor webhooks must be reachable without a WordPress login.
	 *
	 * Authorization is enforced in {@see receive_webhook()} via {@see KennelFlow_Vet_Lab_Integration::verify_webhook_request()}.
	 *
	 * @return bool
	 */
	public function permission_inbound_lab_webhook() {
		// Intentionally public: authorization is enforced inside receive_webhook() via
		// KennelFlow_Vet_Lab_Integration::verify_webhook_request() (shared-secret hash_equals check).
		// Requests without a valid secret are rejected with 401 before any data is processed.
		return true; // phpcs:ignore WordPress.WP.Capabilities.RoleFound -- public webhook; secret validated in callback.
	}

	/**
	 * List integration providers and webhook URL pattern.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_providers( $request ) {
		unset( $request );

		$out = array();
		foreach ( KennelFlow_Vet_EMR_Lab_Integrations::get_providers() as $slug => $meta ) {
			if ( ! is_array( $meta ) ) {
				continue;
			}
			$slug = sanitize_key( (string) $slug );
			if ( '' === $slug ) {
				continue;
			}
			$out[] = array_merge(
				array( 'slug' => $slug ),
				$meta,
				array(
					'webhook_url' => rest_url( $this->namespace . '/lab-integration/webhook/' . $slug ),
				)
			);
		}

		return rest_ensure_response(
			array(
				'providers' => $out,
			)
		);
	}

	/**
	 * Inbound lab webhook: verify secret, map payload, insert lab rows.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function receive_webhook( $request ) {
		$provider = sanitize_key( (string) $request['provider'] );
		if ( '' === $provider || ! KennelFlow_Vet_EMR_Lab_Integrations::is_registered_slug( $provider ) ) {
			return new WP_Error( 'kennelflow_vet_lab_unknown_provider', __( 'Unknown lab provider.', 'kennelflow-vet' ), array( 'status' => 404 ) );
		}

		if ( ! KennelFlow_Vet_Lab_Integration::verify_webhook_request( $provider, $request ) ) {
			return new WP_Error( 'kennelflow_vet_lab_webhook_auth', __( 'Invalid or missing lab webhook credentials.', 'kennelflow-vet' ), array( 'status' => 401 ) );
		}

		$raw = $request->get_body();
		if ( strlen( $raw ) > 500000 ) {
			return new WP_Error( 'kennelflow_vet_lab_too_large', __( 'Payload is too large.', 'kennelflow-vet' ), array( 'status' => 413 ) );
		}

		$data = json_decode( $raw, true );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $data ) ) {
			return new WP_Error( 'kennelflow_vet_lab_webhook_json', __( 'Body must be JSON.', 'kennelflow-vet' ), array( 'status' => 400 ) );
		}

		/**
		 * Transform vendor JSON into { pet_post_id, rows } or return WP_Error.
		 * Return null to use the default parser.
		 *
		 * @since 0.1.0
		 *
		 * @param null|array|WP_Error $parsed   Parsed payload or null for default.
		 * @param array               $data     Raw JSON.
		 * @param string              $provider Provider slug.
		 * @param WP_REST_Request     $request  Request.
		 */
		$parsed = apply_filters( 'kennelflow_vet_lab_webhook_payload', null, $data, $provider, $request );

		if ( null === $parsed ) {
			$parsed = KennelFlow_Vet_EMR_Lab_Integrations::parse_default_webhook_payload( $data );
		}

		if ( is_wp_error( $parsed ) ) {
			return $parsed;
		}

		if ( ! is_array( $parsed ) || empty( $parsed['pet_post_id'] ) || empty( $parsed['rows'] ) || ! is_array( $parsed['rows'] ) ) {
			return new WP_Error( 'kennelflow_vet_lab_webhook_payload', __( 'Could not parse lab webhook payload.', 'kennelflow-vet' ), array( 'status' => 400 ) );
		}

		$pet_post_id = absint( $parsed['pet_post_id'] );
		if ( $pet_post_id < 1 || 'kf_pet' !== get_post_type( $pet_post_id ) ) {
			return new WP_Error( 'kennelflow_vet_bad_pet', __( 'Invalid pet.', 'kennelflow-vet' ), array( 'status' => 400 ) );
		}

		$rows = $parsed['rows'];
		$max  = 500;
		if ( count( $rows ) > $max ) {
			return new WP_Error( 'kennelflow_vet_lab_webhook_too_many', __( 'Too many rows in one request.', 'kennelflow-vet' ), array( 'status' => 400 ) );
		}

		$format_slug = $provider;

		KennelFlow_Vet_Lab_Integration::enter_trusted_context();
		$actor    = KennelFlow_Vet_Lab_Integration::get_actor_user_id();
		$inserted = 0;
		$errors   = 0;

		try {
			foreach ( $rows as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}

				$mapped = KennelFlow_Vet_EMR_Lab_Importer::map_row_to_insert( $row, $format_slug, $pet_post_id );
				if ( is_wp_error( $mapped ) ) {
					continue;
				}

				$mapped['created_by'] = $actor;

				$r = KennelFlow_Vet_EMR_Lab_Results::insert( $mapped );
				if ( is_wp_error( $r ) ) {
					++$errors;
					continue;
				}
				++$inserted;
			}
		} finally {
			KennelFlow_Vet_Lab_Integration::exit_trusted_context();
		}

		if ( $inserted < 1 ) {
			return new WP_Error(
				'kennelflow_vet_lab_webhook_nothing_saved',
				__( 'No lab rows could be saved.', 'kennelflow-vet' ),
				array( 'status' => 400 )
			);
		}

		/**
		 * Fires after lab webhook rows are stored.
		 *
		 * @since 0.1.0
		 *
		 * @param string $provider    Provider slug.
		 * @param int    $pet_post_id Pet post ID.
		 * @param int    $inserted    Rows inserted.
		 * @param int    $errors      Skipped or failed rows.
		 */
		do_action( 'kennelflow_vet_lab_webhook_imported', $provider, $pet_post_id, $inserted, $errors );

		return rest_ensure_response(
			array(
				'ok'       => true,
				'provider' => $provider,
				'pet_id'   => $pet_post_id,
				'inserted' => $inserted,
				'skipped'  => $errors,
			)
		);
	}
}
