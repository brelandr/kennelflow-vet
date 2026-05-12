<?php
/**
 * KennelPress booking → draft EMR encounter (SOAP) when clinic intake includes reason for visit.
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Booking_Listener
 */
class KennelFlow_Vet_Booking_Listener {

	/**
	 * Booking post meta: set after auto-draft so we never create duplicate encounters on reschedule.
	 */
	const META_AUTO_DRAFT_CREATED = '_kennelflow_vet_auto_draft_created';

	/**
	 * Booking post meta: KennelFlow Vet encounter row id (optional reference).
	 */
	const META_ENCOUNTER_ID = '_kennelflow_vet_encounter_id';

	/**
	 * Legacy KennelPress meta (older auto-draft); treat as already drafted.
	 */
	const META_LEGACY_KP_ENCOUNTER_ID = '_kp_kennelflow_vet_encounter_id';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'kennelpress_booking_saved', array( __CLASS__, 'maybe_create_draft_encounter' ), 25, 3 );
	}

	/**
	 * Create a draft SOAP encounter once per booking when clinic + reason for visit are set.
	 *
	 * @param int    $booking_id Booking post ID (`kennelpress_booking`).
	 * @param array  $params     Request params (unused; meta is source of truth).
	 * @param string $context    create|update.
	 * @return void
	 */
	public static function maybe_create_draft_encounter( $booking_id, $params, $context ) {
		unset( $params, $context );

		$booking_id = absint( $booking_id );
		if ( $booking_id < 1 ) {
			return;
		}

		if ( ! class_exists( 'KennelFlow_Vet_EMR_Encounters' ) ) {
			return;
		}

		if ( ! class_exists( 'KennelPress_Post_Meta' ) ) {
			return;
		}

		if ( 'kennelpress_booking' !== get_post_type( $booking_id ) ) {
			return;
		}

		if ( self::booking_has_auto_draft( $booking_id ) ) {
			return;
		}

		$kind = (string) get_post_meta( $booking_id, KennelPress_Post_Meta::BOOKING_KIND, true );
		$kind = KennelPress_Post_Meta::sanitize_booking_kind( $kind );
		if ( 'clinic' !== $kind ) {
			return;
		}

		$pet_id = (int) get_post_meta( $booking_id, KennelPress_Post_Meta::BOOKING_PET_ID, true );
		if ( $pet_id < 1 ) {
			return;
		}

		$reason = (string) get_post_meta( $booking_id, KennelPress_Post_Meta::BOOKING_REASON_FOR_VISIT, true );
		$reason = KennelPress_Post_Meta::sanitize_stay_text( $reason );
		if ( '' === $reason ) {
			return;
		}

		if ( ! KennelFlow_Vet_Pet_Types::is_emr_pet_post_id( $pet_id ) ) {
			return;
		}

		$start   = (string) get_post_meta( $booking_id, KennelPress_Post_Meta::BOOKING_START_GMT, true );
		$enc_gmt = $start;
		if ( '' === $enc_gmt ) {
			$enc_gmt = current_time( 'mysql', true );
		}

		$new_id = KennelFlow_Vet_EMR_Encounters::insert(
			array(
				'pet_post_id'   => $pet_id,
				'encounter_gmt' => $enc_gmt,
				'subjective'    => $reason,
			)
		);

		if ( is_wp_error( $new_id ) || $new_id < 1 ) {
			return;
		}

		update_post_meta( $booking_id, self::META_AUTO_DRAFT_CREATED, '1' );
		update_post_meta( $booking_id, self::META_ENCOUNTER_ID, absint( $new_id ) );
	}

	/**
	 * Whether this booking already received an auto-drafted encounter.
	 *
	 * @param int $booking_id Booking post ID.
	 * @return bool
	 */
	protected static function booking_has_auto_draft( $booking_id ) {
		$booking_id = absint( $booking_id );
		if ( $booking_id < 1 ) {
			return false;
		}
		$flag = get_post_meta( $booking_id, self::META_AUTO_DRAFT_CREATED, true );
		if ( $flag ) {
			return true;
		}
		$enc = absint( get_post_meta( $booking_id, self::META_ENCOUNTER_ID, true ) );
		if ( $enc > 0 ) {
			return true;
		}
		$legacy = absint( get_post_meta( $booking_id, self::META_LEGACY_KP_ENCOUNTER_ID, true ) );
		return $legacy > 0;
	}
}
