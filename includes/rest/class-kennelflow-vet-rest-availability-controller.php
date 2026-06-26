<?php
/**
 * REST API: `/kennelflow-vet/v1/availability` — public room availability for an interval.
 *
 * Outbound HTTP: none (local CPT/custom tables only).
 * Authentication: anonymous read by design for the booking wizard; no confidential EMR payloads.
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers and serves availability REST routes.
 *
 * @since 0.1.0
 */
class KennelFlow_Vet_REST_Availability_Controller extends WP_REST_Controller {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->namespace = 'kennelflow-vet/v1';
		$this->rest_base = 'availability';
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
					'permission_callback' => array( $this, 'permissions_public_booking_catalog' ),
					'args'                => $this->get_collection_params(),
				),
			)
		);
	}

	/**
	 * Intentionally public read: returns published room summaries for wizard availability checks.
	 *
	 * No confidential EMR payloads are emitted; callers still authenticate when booking creation requires logged-in pets.
	 *
	 * @param WP_REST_Request $request Request (unused — kept for parity with REST API signature).
	 * @return true
	 */
	public function permissions_public_booking_catalog( $request ) {
		unset( $request );
		return true;
	}

	/**
	 * GET /kennelflow-vet/v1/availability
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_items( $request ) {
		$location = $request->get_param( 'location' );
		$start    = $request->get_param( 'start' );
		$end      = $request->get_param( 'end' );

		$term = self::resolve_location_term( $location );
		if ( is_wp_error( $term ) ) {
			return $term;
		}

		$start_gmt = KennelFlow_Vet_Availability::parse_gmt_mysql( $start );
		if ( is_wp_error( $start_gmt ) ) {
			return $start_gmt;
		}

		$end_gmt = KennelFlow_Vet_Availability::parse_gmt_mysql( $end );
		if ( is_wp_error( $end_gmt ) ) {
			return $end_gmt;
		}

		$interval = KennelFlow_Vet_Availability::validate_interval( $start_gmt, $end_gmt );
		if ( is_wp_error( $interval ) ) {
			return $interval;
		}

		$clinician_id = absint( $request->get_param( 'clinician_id' ) );

		$ids = KennelFlow_Vet_Availability::get_available_room_ids( (int) $term->term_id, $start_gmt, $end_gmt, $clinician_id );
		if ( is_wp_error( $ids ) ) {
			return $ids;
		}

		$rooms = array();
		foreach ( $ids as $room_id ) {
			$title   = get_the_title( $room_id );
			$rooms[] = array(
				'id'    => (int) $room_id,
				'title' => $title ? $title : '',
			);
		}

		$data = array(
			'location_id'   => (int) $term->term_id,
			'location_slug' => $term->slug,
			'start_gmt'     => $start_gmt,
			'end_gmt'       => $end_gmt,
			'room_ids'      => $ids,
			'rooms'         => $rooms,
		);

		/**
		 * Filters the REST response for room availability.
		 *
		 * @since 0.1.0
		 *
		 * @param array            $data    Payload.
		 * @param WP_Term          $term    Location term.
		 * @param WP_REST_Request  $request Request.
		 */
		$data = apply_filters( 'kfvet_rest_availability_response', $data, $term, $request );

		return rest_ensure_response( $data );
	}

	/**
	 * Collection params for availability.
	 *
	 * @return array
	 */
	public function get_collection_params() {
		return array(
			'location'     => array(
				'description'       => __( 'Location term ID or slug.', 'kennelflow-vet' ),
				'type'              => array( 'string', 'integer' ),
				'required'          => true,
				'sanitize_callback' => array( __CLASS__, 'sanitize_location_rest_arg' ),
			),
			'start'        => array(
				'description'       => __( 'Interval start (UTC ISO 8601 or Y-m-d H:i:s).', 'kennelflow-vet' ),
				'type'              => 'string',
				'required'          => true,
				'sanitize_callback' => 'sanitize_text_field',
			),
			'end'          => array(
				'description'       => __( 'Interval end (UTC ISO 8601 or Y-m-d H:i:s), half-open interval.', 'kennelflow-vet' ),
				'type'              => 'string',
				'required'          => true,
				'sanitize_callback' => 'sanitize_text_field',
			),
			'clinician_id' => array(
				'description'       => __( 'Optional provider user ID. When set, returns no rooms if that clinician has an overlapping clinical appointment.', 'kennelflow-vet' ),
				'type'              => 'integer',
				'required'          => false,
				'sanitize_callback' => 'absint',
			),
		);
	}

	/**
	 * Normalize `location` REST args (numeric term ID vs slug string) for `kfvet_location` resolution.
	 *
	 * Shared by availability, bookings list (optional filter), and rooms directory routes.
	 *
	 * @param mixed $value Raw query/body value from {@see WP_REST_Request}.
	 * @return string Digit string for IDs, otherwise `sanitize_text_field()` of the slug input.
	 */
	public static function sanitize_location_rest_arg( $value ) {
		if ( is_numeric( $value ) ) {
			return (string) absint( $value );
		}
		return sanitize_text_field( (string) $value );
	}

	/**
	 * Instance wrapper for schema registration (delegates to {@see self::sanitize_location_rest_arg()}).
	 *
	 * @param mixed $value Raw.
	 * @return string
	 */
	public function sanitize_location_param( $value ) {
		return self::sanitize_location_rest_arg( $value );
	}

	/**
	 * Resolve location term from slug or numeric string ID.
	 *
	 * @param mixed $location Location param.
	 * @return WP_Term|WP_Error
	 */
	public static function resolve_location_term( $location ) {
		$bust = KennelFlow_Vet_Cache::get_locations_bust();
		if ( is_numeric( $location ) ) {
			$tkey_frag = 'i' . (string) absint( $location );
		} else {
			$slug_raw  = sanitize_text_field( (string) $location );
			$tkey_frag = 's' . md5( strtolower( $slug_raw ) );
		}
		$tkey = 'kfvet_lr_' . $bust . '_' . $tkey_frag;

		$cached_id = get_transient( $tkey );
		if ( false !== $cached_id ) {
			$tid = absint( $cached_id );
			if ( $tid > 0 ) {
				$t = get_term( $tid, 'kfvet_location' );
				if ( $t instanceof WP_Term && ! is_wp_error( $t ) ) {
					return $t;
				}
			}
		}

		if ( is_numeric( $location ) ) {
			$term_id = absint( $location );
			if ( $term_id < 1 ) {
				$term = null;
			} else {
				$term = get_term( $term_id, 'kfvet_location' );
			}
		} else {
			$slug = sanitize_text_field( (string) $location );
			$term = get_term_by( 'slug', $slug, 'kfvet_location' );
		}

		if ( ! $term || is_wp_error( $term ) ) {
			return new WP_Error(
				'kfvet_unknown_location',
				__( 'Unknown location.', 'kennelflow-vet' ),
				array( 'status' => 404 )
			);
		}

		set_transient( $tkey, (int) $term->term_id, KennelFlow_Vet_Cache::TRANSIENT_TTL );

		return $term;
	}
}
