<?php
/**
 * Register post meta (REST-ready where appropriate).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Post_Meta
 */
class KennelFlow_Vet_Post_Meta {

	/**
	 * Meta keys (stored with leading underscore).
	 */
	const PET_OWNER_USER_ID = '_kfvet_owner_user_id';

	const ROOM_CAPACITY = '_kfvet_capacity';

	const BOOKING_PET_ID = '_kfvet_pet_id';

	const BOOKING_ROOM_ID = '_kfvet_room_id';

	const BOOKING_START_GMT = '_kfvet_start_gmt';

	const BOOKING_END_GMT = '_kfvet_end_gmt';

	const BOOKING_STATUS = '_kfvet_status';

	/**
	 * boarding (room occupancy) | clinic (exam / visit; does not block room availability).
	 */
	const BOOKING_KIND = '_kfvet_booking_kind';

	/**
	 * Hub: preferred clinician (WordPress user ID) from owner booking wizard.
	 */
	const BOOKING_KF_CLINICIAN_ID = '_kf_clinician_id';

	/** @var string JSON snapshot from KennelFlow_Vet_Boarding_Quote::build */
	const BOOKING_BOARDING_QUOTE_JSON = '_kfvet_boarding_quote_json';

	/** @var string quote_only|woocommerce|both — captured at booking time */
	const BOOKING_BOARDING_PRICE_APPLICATION = '_kfvet_boarding_price_application';

	/** @var string JSON — pet_size, pet_count, flags */
	const BOOKING_BOARDING_CHOICES_JSON = '_kfvet_boarding_choices_json';

	/** @var string JSON — intake fields */
	const BOOKING_BOARDING_INTAKE_JSON = '_kfvet_boarding_intake_json';

	const BOOKING_BOARDING_INTERVIEW_REQUESTED = '_kfvet_boarding_interview_requested';

	const BOOKING_WC_ORDER_ID = '_kfvet_wc_order_id';

	/**
	 * Clinic visit reason (shared Hub key `_kf_reason_for_visit`).
	 */
	const BOOKING_REASON_FOR_VISIT = '_kf_reason_for_visit';

	/**
	 * Staff / clinical notes for clinic appointments (shared Hub key).
	 */
	const BOOKING_APPOINTMENT_NOTES = '_kf_appointment_notes';

	/**
	 * Register meta keys.
	 *
	 * @return void
	 */
	public static function register() {
		self::register_pet_meta();
		self::register_room_meta();
		self::register_booking_meta();

		/**
		 * Fires after KennelFlow Vet post meta is registered.
		 *
		 * @since 0.1.0
		 */
		do_action( 'kfvet_after_register_post_meta' );
	}

	/**
	 * Pet meta.
	 *
	 * @return void
	 */
	protected static function register_pet_meta() {
		register_post_meta(
			'kf_pet',
			self::PET_OWNER_USER_ID,
			array(
				'type'              => 'integer',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => array( 'KennelFlow_Vet_Roles', 'sanitize_pet_owner_user_id' ),
				'auth_callback'     => array( __CLASS__, 'auth_edit_pet' ),
			)
		);
	}

	/**
	 * Room meta.
	 *
	 * @return void
	 */
	protected static function register_room_meta() {
		register_post_meta(
			'kfvet_room',
			self::ROOM_CAPACITY,
			array(
				'type'              => 'integer',
				'single'            => true,
				'default'           => 1,
				'show_in_rest'      => true,
				'sanitize_callback' => 'absint',
				'auth_callback'     => array( __CLASS__, 'auth_edit_room' ),
			)
		);
	}

	/**
	 * Booking meta.
	 *
	 * @return void
	 */
	protected static function register_booking_meta() {
		$auth_booking = array( __CLASS__, 'auth_edit_booking' );

		register_post_meta(
			kennelflow_vet_get_booking_post_type(),
			self::BOOKING_PET_ID,
			array(
				'type'              => 'integer',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => 'absint',
				'auth_callback'     => $auth_booking,
			)
		);

		register_post_meta(
			kennelflow_vet_get_booking_post_type(),
			self::BOOKING_ROOM_ID,
			array(
				'type'              => 'integer',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => 'absint',
				'auth_callback'     => $auth_booking,
			)
		);

		register_post_meta(
			kennelflow_vet_get_booking_post_type(),
			self::BOOKING_START_GMT,
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => array( __CLASS__, 'sanitize_datetime_string' ),
				'auth_callback'     => $auth_booking,
			)
		);

		register_post_meta(
			kennelflow_vet_get_booking_post_type(),
			self::BOOKING_END_GMT,
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => array( __CLASS__, 'sanitize_datetime_string' ),
				'auth_callback'     => $auth_booking,
			)
		);

		register_post_meta(
			kennelflow_vet_get_booking_post_type(),
			self::BOOKING_STATUS,
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => array( __CLASS__, 'sanitize_booking_status' ),
				'auth_callback'     => $auth_booking,
			)
		);

		register_post_meta(
			kennelflow_vet_get_booking_post_type(),
			self::BOOKING_KIND,
			array(
				'type'              => 'string',
				'single'            => true,
				'default'           => 'boarding',
				'show_in_rest'      => true,
				'sanitize_callback' => array( __CLASS__, 'sanitize_booking_kind' ),
				'auth_callback'     => $auth_booking,
			)
		);

		register_post_meta(
			kennelflow_vet_get_booking_post_type(),
			self::BOOKING_KF_CLINICIAN_ID,
			array(
				'type'              => 'integer',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => 'absint',
				'auth_callback'     => $auth_booking,
			)
		);

		register_post_meta(
			kennelflow_vet_get_booking_post_type(),
			self::BOOKING_BOARDING_QUOTE_JSON,
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => array( __CLASS__, 'sanitize_boarding_json_string' ),
				'auth_callback'     => $auth_booking,
			)
		);

		register_post_meta(
			kennelflow_vet_get_booking_post_type(),
			self::BOOKING_BOARDING_PRICE_APPLICATION,
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => array( __CLASS__, 'sanitize_boarding_price_application' ),
				'auth_callback'     => $auth_booking,
			)
		);

		register_post_meta(
			kennelflow_vet_get_booking_post_type(),
			self::BOOKING_BOARDING_CHOICES_JSON,
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => array( __CLASS__, 'sanitize_boarding_json_string' ),
				'auth_callback'     => $auth_booking,
			)
		);

		register_post_meta(
			kennelflow_vet_get_booking_post_type(),
			self::BOOKING_BOARDING_INTAKE_JSON,
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => array( __CLASS__, 'sanitize_boarding_json_string' ),
				'auth_callback'     => $auth_booking,
			)
		);

		register_post_meta(
			kennelflow_vet_get_booking_post_type(),
			self::BOOKING_BOARDING_INTERVIEW_REQUESTED,
			array(
				'type'              => 'string',
				'single'            => true,
				'default'           => '',
				'show_in_rest'      => true,
				'sanitize_callback' => array( __CLASS__, 'sanitize_yes_no' ),
				'auth_callback'     => $auth_booking,
			)
		);

		register_post_meta(
			kennelflow_vet_get_booking_post_type(),
			self::BOOKING_WC_ORDER_ID,
			array(
				'type'              => 'integer',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => 'absint',
				'auth_callback'     => $auth_booking,
			)
		);

		register_post_meta(
			kennelflow_vet_get_booking_post_type(),
			self::BOOKING_REASON_FOR_VISIT,
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => array( __CLASS__, 'sanitize_clinic_text' ),
				'auth_callback'     => $auth_booking,
			)
		);

		register_post_meta(
			kennelflow_vet_get_booking_post_type(),
			self::BOOKING_APPOINTMENT_NOTES,
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => array( __CLASS__, 'sanitize_clinic_text' ),
				'auth_callback'     => $auth_booking,
			)
		);
	}

	/**
	 * Auth: edit pet.
	 *
	 * @param bool   $allowed Whether allowed.
	 * @param string $meta_key Meta key.
	 * @param int    $post_id Post ID.
	 * @return bool
	 */
	public static function auth_edit_pet( $allowed, $meta_key, $post_id ) {
		unset( $meta_key );
		return current_user_can( 'edit_post', $post_id );
	}

	/**
	 * Auth: edit room.
	 *
	 * @param bool   $allowed Whether allowed.
	 * @param string $meta_key Meta key.
	 * @param int    $post_id Post ID.
	 * @return bool
	 */
	public static function auth_edit_room( $allowed, $meta_key, $post_id ) {
		unset( $meta_key );
		return current_user_can( 'edit_post', $post_id );
	}

	/**
	 * Auth: edit booking.
	 *
	 * @param bool   $allowed Whether allowed.
	 * @param string $meta_key Meta key.
	 * @param int    $post_id Post ID.
	 * @return bool
	 */
	public static function auth_edit_booking( $allowed, $meta_key, $post_id ) {
		unset( $meta_key );
		return current_user_can( 'edit_post', $post_id );
	}

	/**
	 * Sanitize datetime stored as Y-m-d H:i:s UTC.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	public static function sanitize_datetime_string( $value ) {
		$value = sanitize_text_field( (string) $value );
		$valid = KennelFlow_Vet_Availability::parse_gmt_mysql( $value );
		if ( is_wp_error( $valid ) ) {
			return '';
		}
		return $valid;
	}

	/**
	 * Sanitize booking status.
	 *
	 * @param string $value Raw status.
	 * @return string
	 */
	public static function sanitize_booking_status( $value ) {
		$value   = sanitize_key( (string) $value );
		$allowed = array( 'pending', 'confirmed', 'checked_in', 'cancelled', 'expired' );
		if ( ! in_array( $value, $allowed, true ) ) {
			return 'pending';
		}
		return $value;
	}

	/**
	 * Sanitize booking kind.
	 *
	 * @param string $value Raw.
	 * @return string
	 */
	public static function sanitize_booking_kind( $value ) {
		$value   = sanitize_key( (string) $value );
		$allowed = array( 'boarding', 'clinic', 'grooming' );
		if ( ! in_array( $value, $allowed, true ) ) {
			return 'boarding';
		}
		return $value;
	}

	/**
	 * Sanitize clinic reason / appointment notes (textarea).
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_clinic_text( $value ) {
		return sanitize_textarea_field( (string) $value );
	}

	/**
	 * Sanitize JSON object stored as string (boarding quote / choices / intake).
	 *
	 * @param mixed $value Raw.
	 * @return string
	 */
	public static function sanitize_boarding_json_string( $value ) {
		if ( is_array( $value ) ) {
			return wp_json_encode( $value );
		}
		$s = (string) $value;
		if ( '' === $s ) {
			return '';
		}
		$decoded = json_decode( wp_unslash( $s ), true );
		if ( ! is_array( $decoded ) ) {
			return '';
		}
		return wp_json_encode( $decoded );
	}

	/**
	 * @param mixed $value Raw.
	 * @return string
	 */
	public static function sanitize_boarding_price_application( $value ) {
		$v       = sanitize_key( (string) $value );
		$allowed = array( 'quote_only', 'woocommerce', 'both' );
		if ( ! in_array( $v, $allowed, true ) ) {
			return 'quote_only';
		}
		return $v;
	}

	/**
	 * @param mixed $value Raw.
	 * @return string
	 */
	public static function sanitize_yes_no( $value ) {
		return ! empty( $value ) ? '1' : '';
	}
}
