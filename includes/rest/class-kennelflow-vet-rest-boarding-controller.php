<?php
/**
 * REST: boarding config and quote preview for logged-in owners (wizard).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_REST_Boarding_Controller
 */
class KennelFlow_Vet_REST_Boarding_Controller extends WP_REST_Controller {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->namespace = 'kennelflow-vet/v1';
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/boarding/config',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_config' ),
				'permission_callback' => array( $this, 'permissions_logged_in' ),
				'args'                => array(
					'location_id' => array(
						'description'       => __( 'Location term ID.', 'kennelflow-vet' ),
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/boarding/quote',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'post_quote' ),
				'permission_callback' => array( $this, 'permissions_logged_in' ),
				'args'                => array(
					'location_id'              => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'start'                    => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'end'                      => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'pet_size'                 => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_key',
					),
					'pet_sizes'                => array(
						'type'     => 'array',
						'required' => false,
						'items'    => array(
							'type' => 'string',
						),
					),
					'pet_count'                => array(
						'type'              => 'integer',
						'required'          => false,
						'sanitize_callback' => 'absint',
					),
					'emergency_drop'           => array(
						'type'              => 'boolean',
						'required'          => false,
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
					'extended_pickup'          => array(
						'type'              => 'boolean',
						'required'          => false,
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
					'kennel_food'              => array(
						'type'              => 'boolean',
						'required'          => false,
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
					'extra_day_after_extended' => array(
						'type'              => 'boolean',
						'required'          => false,
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/boarding/validate-interval',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'post_validate_interval' ),
				'permission_callback' => array( $this, 'permissions_logged_in' ),
				'args'                => array(
					'location_id'    => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'start'          => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'end'            => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'emergency_drop' => array(
						'type'              => 'boolean',
						'required'          => false,
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
					'extended_pickup' => array(
						'type'              => 'boolean',
						'required'          => false,
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
				),
			)
		);
	}

	/**
	 * Authenticated boarding wizard routes (quotes + config) require logged-in subscribers with `read` capability.
	 *
	 * Anonymous requests receive a deterministic `WP_Error`; same-origin SPA calls must send `Cookie` + `_wp_nonce`/`X-WP-Nonce` consistent with REST guidance.
	 *
	 * @param WP_REST_Request $request Incoming request (unused — permission is global for this controller).
	 * @return true|WP_Error
	 */
	public function permissions_logged_in( $request = null ) {
		unset( $request );
		if ( ! is_user_logged_in() ) {
			return new WP_Error(
				'kfvet_rest_not_logged_in',
				__( 'You must be logged in.', 'kennelflow-vet' ),
				array( 'status' => 401 )
			);
		}
		return true;
	}

	/**
	 * GET boarding/config.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_config( $request ) {
		$id = absint( $request->get_param( 'location_id' ) );
		if ( $id < 1 ) {
			return new WP_Error( 'kfvet_bad_location', __( 'Invalid location.', 'kennelflow-vet' ), array( 'status' => 400 ) );
		}
		$term = get_term( $id, 'kfvet_location' );
		if ( ! $term instanceof WP_Term || is_wp_error( $term ) ) {
			return new WP_Error( 'kfvet_unknown_location', __( 'Unknown location.', 'kennelflow-vet' ), array( 'status' => 404 ) );
		}

		$s = KennelFlow_Vet_Facility_Settings::get_for_location( $id );

		$out = array(
			'location_id' => $id,
			'name'        => $term->name,
			'timezone'    => $s['timezone'],
			'enabled'     => ! empty( $s['enabled'] ),
			'weekly'      => $s['weekly'],
		);

		$boarding_keys = array(
			'boarding_rules_enabled',
			'boarding_daily',
			'boarding_extended_hours_enabled',
			'boarding_extended_fee',
			'boarding_charge_extra_day_after_extended',
			'boarding_emergency_drop_enabled',
			'boarding_emergency_drop_fee',
			'boarding_daily_fee',
			'boarding_fee_small',
			'boarding_fee_medium',
			'boarding_fee_large',
			'boarding_additional_pet_fee',
			'boarding_food_enabled',
			'boarding_food_fee',
			'boarding_discount_tiers',
			'boarding_price_application',
			'boarding_wc_product_id',
			'boarding_wc_variation_small',
			'boarding_wc_variation_medium',
			'boarding_wc_variation_large',
			'boarding_intake_form_enabled',
			'boarding_interview_enabled',
			'boarding_interview_instructions',
		);
		foreach ( $boarding_keys as $k ) {
			if ( array_key_exists( $k, $s ) ) {
				$out[ $k ] = $s[ $k ];
			}
		}

		return rest_ensure_response( $out );
	}

	/**
	 * POST boarding/quote.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function post_quote( $request ) {
		$id = absint( $request->get_param( 'location_id' ) );
		if ( $id < 1 ) {
			return new WP_Error( 'kfvet_bad_location', __( 'Invalid location.', 'kennelflow-vet' ), array( 'status' => 400 ) );
		}
		$term = get_term( $id, 'kfvet_location' );
		if ( ! $term instanceof WP_Term || is_wp_error( $term ) ) {
			return new WP_Error( 'kfvet_unknown_location', __( 'Unknown location.', 'kennelflow-vet' ), array( 'status' => 404 ) );
		}

		$start = $request->get_param( 'start' );
		$end   = $request->get_param( 'end' );

		$interval_check = $this->validate_location_interval( $id, (string) $start, (string) $end, $request );
		if ( is_wp_error( $interval_check ) ) {
			return $interval_check;
		}

		$args  = array(
			'pet_size'                 => sanitize_key( (string) $request->get_param( 'pet_size' ) ),
			'pet_sizes'                => KennelFlow_Vet_Boarding_Quote::sanitize_pet_sizes( $request->get_param( 'pet_sizes' ) ),
			'pet_count'                => absint( $request->get_param( 'pet_count' ) ),
			'emergency_drop'           => (bool) $request->get_param( 'emergency_drop' ),
			'extended_pickup'          => (bool) $request->get_param( 'extended_pickup' ),
			'kennel_food'              => (bool) $request->get_param( 'kennel_food' ),
			'extra_day_after_extended' => (bool) $request->get_param( 'extra_day_after_extended' ),
		);
		if ( $args['pet_count'] < 1 ) {
			$args['pet_count'] = 1;
		}

		$quote = KennelFlow_Vet_Boarding_Quote::build( $id, (string) $start, (string) $end, $args );
		if ( is_wp_error( $quote ) ) {
			return $quote;
		}

		return rest_ensure_response( $quote );
	}

	/**
	 * POST boarding/validate-interval — facility hours / boarding windows for owner wizard.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function post_validate_interval( $request ) {
		$id = absint( $request->get_param( 'location_id' ) );
		if ( $id < 1 ) {
			return new WP_Error( 'kfvet_bad_location', __( 'Invalid location.', 'kennelflow-vet' ), array( 'status' => 400 ) );
		}

		$check = $this->validate_location_interval(
			$id,
			(string) $request->get_param( 'start' ),
			(string) $request->get_param( 'end' ),
			$request
		);
		if ( is_wp_error( $check ) ) {
			return $check;
		}

		return rest_ensure_response(
			array(
				'valid' => true,
			)
		);
	}

	/**
	 * Validate drop-off / pick-up against facility rules.
	 *
	 * @param int             $location_term_id Location term ID.
	 * @param string          $start           Start UTC mysql/ISO.
	 * @param string          $end             End UTC mysql/ISO.
	 * @param WP_REST_Request $request         Request (emergency/extended flags).
	 * @return true|WP_Error
	 */
	protected function validate_location_interval( $location_term_id, $start, $end, $request ) {
		$term = get_term( $location_term_id, 'kfvet_location' );
		if ( ! $term instanceof WP_Term || is_wp_error( $term ) ) {
			return new WP_Error( 'kfvet_unknown_location', __( 'Unknown location.', 'kennelflow-vet' ), array( 'status' => 404 ) );
		}

		$start_gmt = KennelFlow_Vet_Availability::parse_gmt_mysql( $start );
		if ( is_wp_error( $start_gmt ) ) {
			return $start_gmt;
		}
		$end_gmt = KennelFlow_Vet_Availability::parse_gmt_mysql( $end );
		if ( is_wp_error( $end_gmt ) ) {
			return $end_gmt;
		}

		$context = array(
			'emergency_drop'  => (bool) $request->get_param( 'emergency_drop' ),
			'extended_pickup' => (bool) $request->get_param( 'extended_pickup' ),
		);

		return KennelFlow_Vet_Facility_Settings::validate_booking_interval( $location_term_id, $start_gmt, $end_gmt, $context );
	}
}
