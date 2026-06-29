<?php
/**
 * REST: booking list/create/update for staff and integrations.
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_REST_Bookings_Controller
 */
class KennelFlow_Vet_REST_Bookings_Controller extends WP_REST_Controller {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->namespace = 'kennelflow-vet/v1';
		$this->rest_base = 'bookings';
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
					'permission_callback' => array( $this, 'permissions_staff' ),
					'args'                => $this->get_collection_params(),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this, 'permissions_create_booking' ),
					'args'                => $this->get_create_params(),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this, 'permissions_staff' ),
					'args'                => array(
						'id' => array(
							'description'       => __( 'Booking post ID.', 'kennelflow-vet' ),
							'type'              => 'integer',
							'required'          => true,
							'sanitize_callback' => 'absint',
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => array( $this, 'permissions_edit_booking' ),
					'args'                => $this->get_update_params(),
				),
			)
		);
	}

	/**
	 * Staff may list/create (edit_posts).
	 *
	 * @return bool
	 */
	public function permissions_staff() {
		return current_user_can( KennelFlow_Vet_Capabilities::CAP_MANAGE_BOOKINGS )
			|| current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_EMR )
			|| current_user_can( KennelFlow_Vet_Capabilities::CAP_VIEW_BOOKINGS )
			|| current_user_can( KennelFlow_Vet_Capabilities::CAP_READ_FACILITY )
			|| current_user_can( 'manage_options' );
	}

	/**
	 * Staff may create any booking; logged-in pet owners may create for their pets only.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool|WP_Error
	 */
	public function permissions_create_booking( $request ) {
		if ( current_user_can( KennelFlow_Vet_Capabilities::CAP_MANAGE_BOOKINGS )
			|| current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_EMR )
			|| current_user_can( 'manage_options' ) ) {
			return true;
		}

		if ( ! is_user_logged_in() ) {
			return new WP_Error(
				'kfvet_rest_not_logged_in',
				__( 'You must be logged in to request a booking.', 'kennelflow-vet' ),
				array( 'status' => 401 )
			);
		}

		$pet_id = absint( $request->get_param( 'pet_id' ) );
		if ( $pet_id < 1 ) {
			return new WP_Error(
				'kfvet_rest_need_pet',
				__( 'Choose a pet for this booking.', 'kennelflow-vet' ),
				array( 'status' => 400 )
			);
		}

		if ( ! KennelFlow_Vet_Roles::user_owns_pet( get_current_user_id(), $pet_id ) ) {
			return new WP_Error(
				'kfvet_rest_not_your_pet',
				__( 'That pet is not linked to your account.', 'kennelflow-vet' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * May edit this booking.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	public function permissions_edit_booking( $request ) {
		$id = absint( $request['id'] );
		if ( $id < 1 ) {
			return false;
		}
		return current_user_can( 'edit_post', $id );
	}

	/**
	 * GET /bookings
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_items( $request ) {
		$start = $request->get_param( 'start' );
		$end   = $request->get_param( 'end' );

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

		$location = $request->get_param( 'location' );
		$term_id  = null;
		if ( null !== $location && '' !== $location ) {
			$term = KennelFlow_Vet_REST_Availability_Controller::resolve_location_term( $location );
			if ( is_wp_error( $term ) ) {
				return $term;
			}
			$term_id = (int) $term->term_id;
		}

		$ids = KennelFlow_Vet_Booking_Query::get_booking_ids_overlapping_range( $start_gmt, $end_gmt, $term_id );

		$data = array();
		foreach ( $ids as $bid ) {
			$item = $this->prepare_booking( $bid );
			if ( null !== $item ) {
				$data[] = $item;
			}
		}

		$response = array(
			'start_gmt' => $start_gmt,
			'end_gmt'   => $end_gmt,
			'bookings'  => $data,
		);

		return rest_ensure_response( $response );
	}

	/**
	 * GET /bookings/{id}
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_item( $request ) {
		$id = absint( $request['id'] );
		if ( $id < 1 || ! kennelflow_vet_is_booking_post( $id ) ) {
			return new WP_Error( 'kennelflow_vet_not_found', __( 'Booking not found.', 'kennelflow-vet' ), array( 'status' => 404 ) );
		}
		$item = $this->prepare_booking( $id );
		if ( null === $item ) {
			return new WP_Error( 'kfvet_not_found', __( 'Booking not found.', 'kennelflow-vet' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response( $item );
	}

	/**
	 * POST /bookings
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_item( $request ) {
		$pet_id = absint( $request->get_param( 'pet_id' ) );
		$start  = $request->get_param( 'start' );
		$end    = $request->get_param( 'end' );
		$status = $request->get_param( 'status' );

		$kind_param = $request->get_param( 'booking_kind' );
		$kind       = ( null !== $kind_param && '' !== $kind_param )
			? KennelFlow_Vet_Post_Meta::sanitize_booking_kind( (string) $kind_param )
			: 'boarding';
		if ( ! $this->permissions_staff() ) {
			$kind = 'boarding';
		}

		if ( $pet_id < 1 || ! KennelFlow_Vet_Pet_Types::is_emr_pet_post_id( $pet_id ) ) {
			return new WP_Error( 'kfvet_bad_pet', __( 'Invalid pet.', 'kennelflow-vet' ), array( 'status' => 400 ) );
		}

		if ( ! $this->permissions_staff() && 'boarding' === $kind && function_exists( 'ltkf_rest_guard_owner_online_boarding' ) ) {
			$guard = ltkf_rest_guard_owner_online_boarding( $pet_id );
			if ( is_wp_error( $guard ) ) {
				return $guard;
			}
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

		$room_id          = absint( $request->get_param( 'room_id' ) );
		$location_term_id = 0;

		if ( 'clinic' === $kind ) {
			if ( $room_id > 0 && 'kfvet_room' !== get_post_type( $room_id ) ) {
				return new WP_Error( 'kfvet_bad_room', __( 'Invalid room.', 'kennelflow-vet' ), array( 'status' => 400 ) );
			}
		} else {
			if ( $room_id < 1 || 'kfvet_room' !== get_post_type( $room_id ) ) {
				return new WP_Error( 'kfvet_bad_room', __( 'Invalid room.', 'kennelflow-vet' ), array( 'status' => 400 ) );
			}

			$terms = wp_get_post_terms( $room_id, 'kfvet_location', array( 'fields' => 'ids' ) );
			if ( is_wp_error( $terms ) || empty( $terms ) ) {
				return new WP_Error( 'kfvet_room_no_location', __( 'Room has no location assigned.', 'kennelflow-vet' ), array( 'status' => 400 ) );
			}
			$location_term_id = (int) $terms[0];

			$available = KennelFlow_Vet_Availability::get_available_room_ids( $location_term_id, $start_gmt, $end_gmt );
			if ( is_wp_error( $available ) ) {
				return $available;
			}
			if ( ! in_array( $room_id, $available, true ) ) {
				return new WP_Error(
					'kfvet_room_unavailable',
					__( 'That room is not available for the selected interval.', 'kennelflow-vet' ),
					array( 'status' => 409 )
				);
			}

			$facility = KennelFlow_Vet_Facility_Settings::validate_booking_interval(
				$location_term_id,
				$start_gmt,
				$end_gmt,
				array(
					'emergency_drop'  => (bool) $request->get_param( 'boarding_emergency_drop' ),
					'extended_pickup' => (bool) $request->get_param( 'boarding_extended_pickup' ),
				)
			);
			if ( is_wp_error( $facility ) ) {
				return $facility;
			}
		}

		if ( ! $this->permissions_staff() ) {
			$status = 'pending';
		} else {
			$status = $status ? KennelFlow_Vet_Post_Meta::sanitize_booking_status( $status ) : 'pending';
		}

		$title = $request->get_param( 'title' );
		if ( $title ) {
			$title = sanitize_text_field( (string) $title );
		} else {
			$title = sprintf(
				/* translators: 1: pet title, 2: start datetime (UTC). */
				__( 'Booking: %1$s — %2$s', 'kennelflow-vet' ),
				get_the_title( $pet_id ),
				$start_gmt
			);
		}
		$notes = $request->get_param( 'notes' );
		if ( null === $notes ) {
			$notes = $request->get_param( 'appointment_notes' );
		}
		$appointment_notes = '';
		if ( null !== $notes && '' !== $notes ) {
			$appointment_notes = KennelFlow_Vet_Post_Meta::sanitize_clinic_text( (string) $notes );
			if ( '' !== $appointment_notes ) {
				$title .= ' — ' . $appointment_notes;
			}
		}

		$post_id = wp_insert_post(
			array(
				'post_type'   => kennelflow_vet_get_booking_post_type(),
				'post_status' => 'publish',
				'post_title'  => $title,
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		update_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_PET_ID, $pet_id );
		update_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_ROOM_ID, $room_id );
		update_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_KIND, $kind );
		update_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_START_GMT, $start_gmt );
		update_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_END_GMT, $end_gmt );
		update_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_STATUS, $status );

		$kf_clin = $request->get_param( '_kf_clinician_id' );
		if ( null === $kf_clin ) {
			$kf_clin = $request->get_param( 'kf_clinician_id' );
		}
		$kf_clin = absint( $kf_clin );
		if ( $kf_clin > 0 && get_userdata( $kf_clin ) ) {
			update_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_KF_CLINICIAN_ID, $kf_clin );
		}

		self::save_clinic_meta_from_request( (int) $post_id, $request, $appointment_notes );

		$commerce_extra = array();
		if ( 'boarding' === $kind && $location_term_id > 0 ) {
			$commerce_extra = $this->save_boarding_booking_meta( (int) $post_id, $location_term_id, $start_gmt, $end_gmt, $request );
		}

		KennelFlow_Vet_Cache::bump_query_bust();

		$item = $this->prepare_booking( (int) $post_id );
		if ( ! empty( $commerce_extra['checkout_url'] ) ) {
			$item['boarding_checkout_url'] = $commerce_extra['checkout_url'];
		}
		if ( ! empty( $commerce_extra['cart_error'] ) ) {
			$item['boarding_cart_error'] = $commerce_extra['cart_error'];
		}
		$res = rest_ensure_response( $item );
		$res->set_status( 201 );
		return $res;
	}

	/**
	 * PATCH /bookings/{id}
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_item( $request ) {
		$id = absint( $request['id'] );
		if ( $id < 1 || ! kennelflow_vet_is_booking_post( $id ) ) {
			return new WP_Error( 'kennelflow_vet_not_found', __( 'Booking not found.', 'kennelflow-vet' ), array( 'status' => 404 ) );
		}

		$status = $request->get_param( 'status' );
		if ( null !== $status && '' !== $status ) {
			update_post_meta( $id, KennelFlow_Vet_Post_Meta::BOOKING_STATUS, KennelFlow_Vet_Post_Meta::sanitize_booking_status( $status ) );
			KennelFlow_Vet_Cache::bump_query_bust();
		}

		$kind = $request->get_param( 'booking_kind' );
		if ( null !== $kind && '' !== $kind ) {
			update_post_meta( $id, KennelFlow_Vet_Post_Meta::BOOKING_KIND, KennelFlow_Vet_Post_Meta::sanitize_booking_kind( (string) $kind ) );
			KennelFlow_Vet_Cache::bump_query_bust();
		}

		self::save_clinic_meta_from_request( $id, $request, '' );

		$item = $this->prepare_booking( $id );
		return rest_ensure_response( $item );
	}

	/**
	 * Persist reason for visit and appointment notes from REST.
	 *
	 * @param int             $post_id           Booking post ID.
	 * @param WP_REST_Request $request           Request.
	 * @param string          $fallback_notes    Notes already applied on create (legacy title suffix).
	 * @return void
	 */
	protected static function save_clinic_meta_from_request( $post_id, $request, $fallback_notes = '' ) {
		$post_id = absint( $post_id );
		if ( $post_id < 1 || ! $request instanceof WP_REST_Request ) {
			return;
		}

		if ( $request->has_param( 'reason_for_visit' ) ) {
			$reason = KennelFlow_Vet_Post_Meta::sanitize_clinic_text( (string) $request->get_param( 'reason_for_visit' ) );
			if ( '' !== $reason ) {
				update_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_REASON_FOR_VISIT, $reason );
			} else {
				delete_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_REASON_FOR_VISIT );
			}
		}

		$notes_param = null;
		if ( $request->has_param( 'appointment_notes' ) ) {
			$notes_param = $request->get_param( 'appointment_notes' );
		} elseif ( $request->has_param( 'notes' ) ) {
			$notes_param = $request->get_param( 'notes' );
		}

		if ( null !== $notes_param ) {
			$notes = KennelFlow_Vet_Post_Meta::sanitize_clinic_text( (string) $notes_param );
			if ( '' !== $notes ) {
				update_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_APPOINTMENT_NOTES, $notes );
			} else {
				delete_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_APPOINTMENT_NOTES );
			}
		} elseif ( '' !== (string) $fallback_notes ) {
			update_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_APPOINTMENT_NOTES, (string) $fallback_notes );
		}
	}

	/**
	 * Booking payload for REST.
	 *
	 * @param int $post_id Booking ID.
	 * @return array|null
	 */
	protected function prepare_booking( $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id < 1 ) {
			return null;
		}
		$post = get_post( $post_id );
		if ( ! $post || ! kennelflow_vet_is_booking_post( $post->ID ) ) {
			return null;
		}

		$pet_id  = (int) get_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_PET_ID, true );
		$room_id = (int) get_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_ROOM_ID, true );
		$kind    = (string) get_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_KIND, true );
		if ( '' === $kind ) {
			$kind = 'boarding';
		}

		$data = array(
			'id'           => $post_id,
			'title'        => get_the_title( $post_id ),
			'pet_id'       => $pet_id,
			'pet_title'    => $pet_id ? get_the_title( $pet_id ) : '',
			'room_id'      => $room_id,
			'room_title'   => $room_id ? get_the_title( $room_id ) : '',
			'booking_kind' => $kind,
			'start_gmt'    => (string) get_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_START_GMT, true ),
			'end_gmt'      => (string) get_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_END_GMT, true ),
			'status'       => (string) get_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_STATUS, true ),
		);

		$kf_clin = (int) get_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_KF_CLINICIAN_ID, true );
		if ( $kf_clin > 0 ) {
			$data['_kf_clinician_id'] = $kf_clin;
		}

		$quote_json = (string) get_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_BOARDING_QUOTE_JSON, true );
		if ( '' !== $quote_json ) {
			$decoded = json_decode( $quote_json, true );
			if ( is_array( $decoded ) ) {
				$data['boarding_quote'] = $decoded;
			}
		}
		$price_app = (string) get_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_BOARDING_PRICE_APPLICATION, true );
		if ( '' !== $price_app ) {
			$data['boarding_price_application'] = $price_app;
		}
		$choices_json = (string) get_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_BOARDING_CHOICES_JSON, true );
		if ( '' !== $choices_json ) {
			$c = json_decode( $choices_json, true );
			if ( is_array( $c ) ) {
				$data['boarding_choices'] = $c;
			}
		}
		$intake_json = (string) get_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_BOARDING_INTAKE_JSON, true );
		if ( '' !== $intake_json ) {
			$i = json_decode( $intake_json, true );
			if ( is_array( $i ) ) {
				$data['boarding_intake'] = $i;
			}
		}
		if ( '1' === (string) get_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_BOARDING_INTERVIEW_REQUESTED, true ) ) {
			$data['boarding_interview_requested'] = true;
		}
		$wc_oid = (int) get_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_WC_ORDER_ID, true );
		if ( $wc_oid > 0 ) {
			$data['wc_order_id'] = $wc_oid;
		}

		$owner_user_id = 0;
		if ( $pet_id > 0 && function_exists( 'ltkf_get_pet_owner_user_id' ) ) {
			$owner_user_id = absint( ltkf_get_pet_owner_user_id( $pet_id ) );
		}
		if ( $owner_user_id > 0 ) {
			$data['owner_user_id'] = $owner_user_id;
		}
		if ( $pet_id > 0 && function_exists( 'ltkf_get_pet_owner_display_name' ) ) {
			$data['owner_name'] = (string) ltkf_get_pet_owner_display_name( $pet_id );
		}

		$data['reason_for_visit']  = (string) get_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_REASON_FOR_VISIT, true );
		$data['appointment_notes'] = (string) get_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_APPOINTMENT_NOTES, true );

		$data['booking_post_id'] = $post_id;
		if ( function_exists( 'ltkf_get_calendar_booking_record_links' ) ) {
			$data['record_links'] = ltkf_get_calendar_booking_record_links(
				array(
					'pet_id'          => $pet_id,
					'booking_post_id' => $post_id,
					'booking_kind'    => $kind,
					'owner_user_id'   => $owner_user_id,
				)
			);
		}

		/**
		 * Filter booking payload for REST (a KennelFlow Vet Pro add-on may add payment URLs, WooCommerce order IDs, etc.).
		 *
		 * @since 0.1.0
		 *
		 * @param array $data    Booking data.
		 * @param int   $post_id Booking post ID.
		 */
		return apply_filters( 'kfvet_rest_booking_data', $data, $post_id );
	}

	/**
	 * List params.
	 *
	 * @return array
	 */
	public function get_collection_params() {
		return array(
			'start'    => array(
				'description'       => __( 'Range start UTC.', 'kennelflow-vet' ),
				'type'              => 'string',
				'required'          => true,
				'sanitize_callback' => 'sanitize_text_field',
			),
			'end'      => array(
				'description'       => __( 'Range end UTC.', 'kennelflow-vet' ),
				'type'              => 'string',
				'required'          => true,
				'sanitize_callback' => 'sanitize_text_field',
			),
			'location' => array(
				'description'       => __( 'Optional location term ID or slug (filter by rooms in location).', 'kennelflow-vet' ),
				'type'              => array( 'string', 'integer' ),
				'required'          => false,
				'sanitize_callback' => array( KennelFlow_Vet_REST_Availability_Controller::class, 'sanitize_location_rest_arg' ),
			),
		);
	}

	/**
	 * Create body params.
	 *
	 * @return array
	 */
	protected function get_create_params() {
		return array(
			'pet_id'                            => array(
				'type'              => 'integer',
				'required'          => true,
				'sanitize_callback' => 'absint',
			),
			'booking_kind'                      => array(
				'type'              => 'string',
				'required'          => false,
				'sanitize_callback' => array( $this, 'sanitize_optional_booking_kind' ),
			),
			'room_id'                           => array(
				'type'              => 'integer',
				'required'          => false,
				'sanitize_callback' => 'absint',
			),
			'start'                             => array(
				'type'              => 'string',
				'required'          => true,
				'sanitize_callback' => 'sanitize_text_field',
			),
			'end'                               => array(
				'type'              => 'string',
				'required'          => true,
				'sanitize_callback' => 'sanitize_text_field',
			),
			'status'                            => array(
				'type'              => 'string',
				'required'          => false,
				'sanitize_callback' => array( $this, 'sanitize_optional_booking_status' ),
			),
			'title'                             => array(
				'type'              => 'string',
				'required'          => false,
				'sanitize_callback' => 'sanitize_text_field',
			),
			'notes'                             => array(
				'type'              => 'string',
				'required'          => false,
				'sanitize_callback' => 'sanitize_textarea_field',
			),
			'reason_for_visit'                  => array(
				'type'              => 'string',
				'required'          => false,
				'sanitize_callback' => 'sanitize_textarea_field',
			),
			'appointment_notes'                 => array(
				'type'              => 'string',
				'required'          => false,
				'sanitize_callback' => 'sanitize_textarea_field',
			),
			'_kf_clinician_id'                  => array(
				'type'              => 'integer',
				'required'          => false,
				'sanitize_callback' => 'absint',
			),
			'boarding_pet_size'                 => array(
				'type'              => 'string',
				'required'          => false,
				'sanitize_callback' => 'sanitize_key',
			),
			'boarding_pet_sizes'                => array(
				'type'     => 'object',
				'required' => false,
			),
			'boarding_pet_count'                => array(
				'type'              => 'integer',
				'required'          => false,
				'sanitize_callback' => 'absint',
			),
			'boarding_emergency_drop'           => array(
				'type'              => 'boolean',
				'required'          => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
			),
			'boarding_extended_pickup'          => array(
				'type'              => 'boolean',
				'required'          => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
			),
			'boarding_kennel_food'              => array(
				'type'              => 'boolean',
				'required'          => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
			),
			'boarding_extra_day_after_extended' => array(
				'type'              => 'boolean',
				'required'          => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
			),
			'boarding_intake'                   => array(
				'type'              => 'object',
				'required'          => false,
				'sanitize_callback' => array( $this, 'sanitize_rest_boarding_intake_param' ),
			),
			'boarding_interview_requested'      => array(
				'type'              => 'boolean',
				'required'          => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
			),
		);
	}

	/**
	 * Persist boarding commercial meta and optional Woo cart line.
	 *
	 * @param int             $post_id          Booking ID.
	 * @param int             $location_term_id Location term.
	 * @param string          $start_gmt        Start UTC mysql.
	 * @param string          $end_gmt          End UTC mysql.
	 * @param WP_REST_Request $request          Request.
	 * @return array<string, string>
	 */
	protected function save_boarding_booking_meta( $post_id, $location_term_id, $start_gmt, $end_gmt, $request ) {
		$settings      = KennelFlow_Vet_Facility_Settings::get_for_location( $location_term_id );
		$sizes_by_id   = KennelFlow_Vet_Boarding_Quote::sanitize_pet_sizes_by_id( $request->get_param( 'boarding_pet_sizes' ) );
		$pet_sizes     = KennelFlow_Vet_Boarding_Quote::sanitize_pet_sizes( $request->get_param( 'boarding_pet_sizes' ) );
		if ( empty( $pet_sizes ) && ! empty( $sizes_by_id ) ) {
			$pet_sizes = array_values( $sizes_by_id );
		}
		$args     = array(
			'pet_size'                 => sanitize_key( (string) $request->get_param( 'boarding_pet_size' ) ),
			'pet_sizes'                => $pet_sizes,
			'pet_count'                => absint( $request->get_param( 'boarding_pet_count' ) ),
			'emergency_drop'           => (bool) $request->get_param( 'boarding_emergency_drop' ),
			'extended_pickup'          => (bool) $request->get_param( 'boarding_extended_pickup' ),
			'kennel_food'              => (bool) $request->get_param( 'boarding_kennel_food' ),
			'extra_day_after_extended' => (bool) $request->get_param( 'boarding_extra_day_after_extended' ),
		);
		if ( $args['pet_count'] < 1 ) {
			$args['pet_count'] = 1;
		}

		$quote = KennelFlow_Vet_Boarding_Quote::build( $location_term_id, $start_gmt, $end_gmt, $args );
		if ( is_wp_error( $quote ) ) {
			return array();
		}

		update_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_BOARDING_QUOTE_JSON, wp_json_encode( $quote ) );
		$app = isset( $settings['boarding_price_application'] ) ? KennelFlow_Vet_Post_Meta::sanitize_boarding_price_application( $settings['boarding_price_application'] ) : 'quote_only';
		update_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_BOARDING_PRICE_APPLICATION, $app );

		$choices = array(
			'pet_size'                 => $args['pet_size'],
			'pet_count'                => $args['pet_count'],
			'pet_sizes'                => $pet_sizes,
			'pet_sizes_by_id'          => $sizes_by_id,
			'emergency_drop'           => $args['emergency_drop'],
			'extended_pickup'          => $args['extended_pickup'],
			'kennel_food'              => $args['kennel_food'],
			'extra_day_after_extended' => $args['extra_day_after_extended'],
		);
		update_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_BOARDING_CHOICES_JSON, wp_json_encode( $choices ) );

		$intake_raw = $request->get_param( 'boarding_intake' );
		$intake     = $this->sanitize_boarding_intake_request( $intake_raw );
		if ( ! empty( $settings['boarding_intake_form_enabled'] ) && ! empty( array_filter( $intake ) ) ) {
			update_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_BOARDING_INTAKE_JSON, wp_json_encode( $intake ) );
		} else {
			delete_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_BOARDING_INTAKE_JSON );
		}

		$interview = (bool) $request->get_param( 'boarding_interview_requested' );
		if ( ! empty( $settings['boarding_interview_enabled'] ) && $interview ) {
			update_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_BOARDING_INTERVIEW_REQUESTED, '1' );
		} else {
			delete_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_BOARDING_INTERVIEW_REQUESTED );
		}

		return KennelFlow_Vet_Boarding_Commerce::maybe_add_booking_to_cart( $post_id, $location_term_id, $quote, $settings );
	}

	/**
	 * Coerce boarding intake REST body into a plain array before DB persistence helpers run.
	 *
	 * @param mixed $value Raw request value (object/array from JSON-decoded REST body).
	 * @return array<string, mixed>
	 */
	public function sanitize_rest_boarding_intake_param( $value ) {
		if ( is_object( $value ) ) {
			$value = (array) $value;
		}
		return is_array( $value ) ? $value : array();
	}

	/**
	 * @param mixed $raw Raw request param.
	 * @return array<string, string>
	 */
	protected function sanitize_boarding_intake_request( $raw ) {
		if ( ! is_array( $raw ) ) {
			return array();
		}
		return array(
			'emergency_contact_name'  => isset( $raw['emergency_contact_name'] ) ? sanitize_text_field( wp_unslash( $raw['emergency_contact_name'] ) ) : '',
			'emergency_contact_phone' => isset( $raw['emergency_contact_phone'] ) ? sanitize_text_field( wp_unslash( $raw['emergency_contact_phone'] ) ) : '',
			'special_instructions'    => isset( $raw['special_instructions'] ) ? sanitize_textarea_field( wp_unslash( $raw['special_instructions'] ) ) : '',
		);
	}

	/**
	 * Update body params.
	 *
	 * @return array
	 */
	protected function get_update_params() {
		return array(
			'status'       => array(
				'type'              => 'string',
				'required'          => false,
				'sanitize_callback' => array( $this, 'sanitize_optional_booking_status' ),
			),
			'booking_kind' => array(
				'type'              => 'string',
				'required'          => false,
				'sanitize_callback' => array( $this, 'sanitize_optional_booking_kind' ),
			),
			'id'           => array(
				'description'       => __( 'Booking post ID.', 'kennelflow-vet' ),
				'type'              => 'integer',
				'required'          => true,
				'sanitize_callback' => 'absint',
			),
		);
	}

	/**
	 * Only sanitize booking status when the caller provided a nonempty value (PATCH-safe).
	 *
	 * @param mixed $value REST body value or null when omitted.
	 * @return string|null
	 */
	public function sanitize_optional_booking_status( $value ) {
		if ( null === $value || '' === $value ) {
			return null;
		}
		return KennelFlow_Vet_Post_Meta::sanitize_booking_status( (string) $value );
	}

	/**
	 * Only sanitize booking kind when nonempty (PATCH-safe).
	 *
	 * @param mixed $value REST body value or null when omitted.
	 * @return string|null
	 */
	public function sanitize_optional_booking_kind( $value ) {
		if ( null === $value || '' === $value ) {
			return null;
		}
		return KennelFlow_Vet_Post_Meta::sanitize_booking_kind( (string) $value );
	}
}
