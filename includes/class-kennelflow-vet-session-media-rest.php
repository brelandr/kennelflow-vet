<?php
/**
 * REST: clinic appointment session photos (intake / discharge).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Session_Media_REST
 */
class KennelFlow_Vet_Session_Media_REST {

	const NS = 'kennelflow-vet/v1';

	/**
	 * @return void
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * @return void
	 */
	public static function register_routes() {
		register_rest_route(
			self::NS,
			'/bookings/(?P<id>\d+)/media',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_booking_media' ),
					'permission_callback' => array( __CLASS__, 'can_view_booking' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'create_booking_media' ),
					'permission_callback' => array( __CLASS__, 'can_modify_booking_media' ),
					'args'                => array(
						'media_kind'    => array(
							'type'    => 'string',
							'default' => 'intake',
						),
						'attachment_id' => array(
							'type'     => 'integer',
							'required' => true,
						),
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/bookings/(?P<id>\d+)/media/(?P<media_id>\d+)',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( __CLASS__, 'delete_booking_media' ),
				'permission_callback' => array( __CLASS__, 'can_modify_booking_media' ),
			)
		);
	}

	/**
	 * @param int $booking_id Booking post ID.
	 * @return bool|\WP_Error
	 */
	protected static function validate_clinic_booking( $booking_id ) {
		$booking_id = absint( $booking_id );
		if ( $booking_id < 1 ) {
			return new WP_Error( 'kennelflow_vet_invalid_booking', __( 'Invalid booking.', 'kennelflow-vet' ), array( 'status' => 404 ) );
		}

		$post_type = get_post_type( $booking_id );
		if ( ! $post_type ) {
			return new WP_Error( 'kennelflow_vet_invalid_booking', __( 'Invalid booking.', 'kennelflow-vet' ), array( 'status' => 404 ) );
		}

		$vet_pt = function_exists( 'kennelflow_vet_get_booking_post_type' ) ? kennelflow_vet_get_booking_post_type() : 'kf_vet_booking';

		if ( $vet_pt === $post_type ) {
			if ( class_exists( 'KennelFlow_Vet_Post_Meta' ) ) {
				$kind = sanitize_key( (string) get_post_meta( $booking_id, KennelFlow_Vet_Post_Meta::BOOKING_KIND, true ) );
				if ( 'clinic' !== $kind && '' !== $kind ) {
					return new WP_Error( 'kennelflow_vet_invalid_booking', __( 'This booking is not a clinic appointment.', 'kennelflow-vet' ), array( 'status' => 400 ) );
				}
			}
			return true;
		}

		// Hub calendar indexes clinic rows on kennelpress_booking posts.
		if ( 'kennelpress_booking' === $post_type && class_exists( 'KennelFlow_Boarding_Post_Meta' ) ) {
			$kind = sanitize_key( (string) get_post_meta( $booking_id, KennelFlow_Boarding_Post_Meta::BOOKING_KIND, true ) );
			if ( 'clinic' !== $kind ) {
				return new WP_Error( 'kennelflow_vet_invalid_booking', __( 'This booking is not a clinic appointment.', 'kennelflow-vet' ), array( 'status' => 400 ) );
			}
			return true;
		}

		return new WP_Error( 'kennelflow_vet_invalid_booking', __( 'Invalid booking.', 'kennelflow-vet' ), array( 'status' => 404 ) );
	}

	/**
	 * Staff with booking/clinic caps, or the pet owner, may list visit photos.
	 *
	 * Published bookings map `read_post` to the primitive `read` cap, which
	 * every Subscriber has, so this gate must not use `read_post`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool|\WP_Error
	 */
	public static function can_view_booking( $request ) {
		$id = (int) $request['id'];

		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'kennelflow_vet_forbidden', __( 'Forbidden.', 'kennelflow-vet' ), array( 'status' => 403 ) );
		}

		if ( self::current_user_can_view_booking_media() ) {
			$ok = self::validate_clinic_booking( $id );
			if ( is_wp_error( $ok ) ) {
				return $ok;
			}
			return true;
		}

		// Non-staff: same 403 for missing, invalid, and unowned bookings (no ID oracle).
		$ok = self::validate_clinic_booking( $id );
		if ( is_wp_error( $ok ) || ! self::current_user_owns_booking( $id ) ) {
			return new WP_Error( 'kennelflow_vet_forbidden', __( 'Forbidden.', 'kennelflow-vet' ), array( 'status' => 403 ) );
		}

		return true;
	}

	/**
	 * Staff who may view clinic bookings / EMR may list visit photos.
	 *
	 * @return bool
	 */
	protected static function current_user_can_view_booking_media() {
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}
		if ( ! class_exists( 'KennelFlow_Vet_Capabilities' ) ) {
			return false;
		}

		return current_user_can( KennelFlow_Vet_Capabilities::CAP_MANAGE_BOOKINGS )
			|| current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_EMR )
			|| current_user_can( KennelFlow_Vet_Capabilities::CAP_VIEW_BOOKINGS )
			|| current_user_can( KennelFlow_Vet_Capabilities::CAP_READ_FACILITY )
			|| current_user_can( KennelFlow_Vet_Capabilities::CAP_READ_EMR );
	}

	/**
	 * Whether the current user owns the pet linked to this booking.
	 *
	 * @param int $booking_id Booking post ID.
	 * @return bool
	 */
	protected static function current_user_owns_booking( $booking_id ) {
		$user_id = get_current_user_id();
		if ( $user_id < 1 || ! function_exists( 'ltkf_get_pet_owner_user_id' ) ) {
			return false;
		}

		$pet_id = 0;
		if ( class_exists( 'KennelFlow_Vet_Post_Meta' ) ) {
			$pet_id = absint( get_post_meta( $booking_id, KennelFlow_Vet_Post_Meta::BOOKING_PET_ID, true ) );
		}
		if ( $pet_id < 1 && class_exists( 'KennelFlow_Boarding_Post_Meta' ) ) {
			$pet_id = absint( get_post_meta( $booking_id, KennelFlow_Boarding_Post_Meta::BOOKING_PET_ID, true ) );
		}
		if ( $pet_id < 1 ) {
			$pet_id = absint( get_post_meta( $booking_id, '_kennelpress_pet_id', true ) );
		}
		if ( $pet_id < 1 ) {
			return false;
		}

		return $user_id === (int) ltkf_get_pet_owner_user_id( $pet_id );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return bool|\WP_Error
	 */
	public static function can_modify_booking_media( $request ) {
		$id = (int) $request['id'];
		$ok = self::validate_clinic_booking( $id );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		if ( ! current_user_can( 'edit_post', $id ) ) {
			return new WP_Error( 'kennelflow_vet_forbidden', __( 'Forbidden.', 'kennelflow-vet' ), array( 'status' => 403 ) );
		}
		if ( ! current_user_can( 'upload_files' ) ) {
			return new WP_Error( 'kennelflow_vet_forbidden', __( 'Forbidden.', 'kennelflow-vet' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function get_booking_media( $request ) {
		$id   = (int) $request['id'];
		$rows = KennelFlow_Vet_Session_Media_Db::get_media_rows( $id );
		$out  = array();
		foreach ( $rows as $r ) {
			$aid   = (int) $r->attachment_id;
			$out[] = array(
				'id'            => (int) $r->id,
				'media_kind'    => (string) $r->media_kind,
				'attachment_id' => $aid,
				'staff_user_id' => (int) $r->staff_user_id,
				'created_gmt'   => (string) $r->created_gmt,
				'url'           => wp_get_attachment_url( $aid ),
				'thumbnail_url' => $aid > 0 ? wp_get_attachment_image_url( $aid, array( 80, 80 ) ) : '',
			);
		}
		return rest_ensure_response(
			array(
				'booking_id' => $id,
				'media'      => $out,
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function create_booking_media( $request ) {
		$id     = (int) $request['id'];
		$new_id = KennelFlow_Vet_Session_Media_Db::insert_media_row(
			$id,
			array(
				'media_kind'    => (string) $request->get_param( 'media_kind' ),
				'attachment_id' => (int) $request->get_param( 'attachment_id' ),
			),
			get_current_user_id()
		);
		if ( $new_id < 1 ) {
			return new WP_Error( 'kennelflow_vet_media_failed', __( 'Could not save media.', 'kennelflow-vet' ), array( 'status' => 400 ) );
		}
		return rest_ensure_response( array( 'id' => $new_id ) );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function delete_booking_media( $request ) {
		$media_id = (int) $request['media_id'];
		KennelFlow_Vet_Session_Media_Db::delete_media_row( $media_id );
		return rest_ensure_response( array( 'deleted' => true ) );
	}
}
