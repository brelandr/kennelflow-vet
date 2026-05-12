<?php
/**
 * REST: facility rules per location (hours, holidays, blackouts).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_REST_Facility_Settings_Controller
 */
class KennelFlow_Vet_REST_Facility_Settings_Controller extends WP_REST_Controller {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->namespace = 'kennelflow-vet/v1';
		$this->rest_base = 'facility-settings';
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => array( $this, 'permissions_read' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_items' ),
					'permission_callback' => array( $this, 'permissions_edit' ),
					'args'                => array(
						'locations' => array(
							'description' => __( 'Map of location term ID to settings object.', 'kennelflow-vet' ),
							'type'        => 'object',
							'required'    => true,
						),
					),
				),
			)
		);
	}

	/**
	 * Read facility rules (boarding / scheduling staff).
	 *
	 * @return bool
	 */
	public function permissions_read() {
		return current_user_can( KennelFlow_Vet_Capabilities::CAP_READ_FACILITY )
			|| current_user_can( KennelFlow_Vet_Capabilities::CAP_MANAGE_BOOKINGS )
			|| current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_EMR )
			|| current_user_can( 'manage_options' );
	}

	/**
	 * Edit facility rules (not granted to facility-only roles).
	 *
	 * @return bool
	 */
	public function permissions_edit() {
		return current_user_can( KennelFlow_Vet_Capabilities::CAP_MANAGE_BOOKINGS )
			|| current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_EMR )
			|| current_user_can( 'manage_options' );
	}

	/**
	 * GET /facility-settings
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_items( $request ) {
		unset( $request );
		$terms = get_terms(
			array(
				'taxonomy'   => 'kennelflow_vet_location',
				'hide_empty' => false,
			)
		);

		if ( is_wp_error( $terms ) ) {
			return $terms;
		}

		$locations = array();
		foreach ( $terms as $term ) {
			if ( ! $term instanceof WP_Term ) {
				continue;
			}
			$locations[] = array(
				'id'          => (int) $term->term_id,
				'name'        => $term->name,
				'slug'        => $term->slug,
				'description' => $term->description,
				'settings'    => KennelFlow_Vet_Facility_Settings::get_for_location( (int) $term->term_id ),
			);
		}

		$tz_list = timezone_identifiers_list( DateTimeZone::ALL_WITH_BC );

		$data = array(
			'locations'        => $locations,
			'timezone_choices' => is_array( $tz_list ) ? $tz_list : array(),
		);

		return rest_ensure_response( $data );
	}

	/**
	 * PUT /facility-settings
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_items( $request ) {
		$params = $request->get_json_params();
		if ( ! is_array( $params ) || empty( $params['locations'] ) || ! is_array( $params['locations'] ) ) {
			return new WP_Error(
				'kennelflow_vet_facility_bad_payload',
				__( 'Expected JSON object with a "locations" map.', 'kennelflow-vet' ),
				array( 'status' => 400 )
			);
		}

		$updated = array();
		foreach ( $params['locations'] as $id => $payload ) {
			$tid = absint( $id );
			if ( $tid < 1 ) {
				continue;
			}
			if ( ! is_array( $payload ) ) {
				continue;
			}
			$res = KennelFlow_Vet_Facility_Settings::update_location( $tid, $payload );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			$updated[ (string) $tid ] = $res;
		}

		/**
		 * Fires after facility rules are saved via REST.
		 *
		 * @since 0.1.0
		 *
		 * @param array<string,array> $updated Sanitized settings per location ID string.
		 */
		do_action( 'kennelflow_vet_facility_settings_saved', $updated );

		$terms_after = get_terms(
			array(
				'taxonomy'   => 'kennelflow_vet_location',
				'hide_empty' => false,
			)
		);
		if ( is_wp_error( $terms_after ) ) {
			return $terms_after;
		}

		$locations_out = array();
		foreach ( $terms_after as $term ) {
			if ( ! $term instanceof WP_Term ) {
				continue;
			}
			$locations_out[] = array(
				'id'       => (int) $term->term_id,
				'name'     => $term->name,
				'slug'     => $term->slug,
				'settings' => KennelFlow_Vet_Facility_Settings::get_for_location( (int) $term->term_id ),
			);
		}

		return rest_ensure_response(
			array(
				'success'   => true,
				'updated'   => $updated,
				'locations' => $locations_out,
			)
		);
	}
}
