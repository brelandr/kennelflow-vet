<?php
/**
 * Clinical vs boarding resources: provider/exam-room slots without double-counting pets.
 *
 * Boarding holds a kennel; EMR clinical appointments hold provider time (and optionally an exam room).
 * A boarded pet may have a clinical visit at the same wall-clock time — that is allowed and does not
 * consume a second kennel slot. Provider and exam-room overlaps are still enforced.
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Resource_Conflict_Manager
 */
class KennelFlow_Vet_Resource_Conflict_Manager {

	/**
	 * Validate a clinical slot before insert/update.
	 *
	 * @param array $args Keys: pet_post_id, start_gmt, end_gmt, provider_user_id, exam_room_id, exclude_id.
	 * @return true|WP_Error
	 */
	public static function validate_clinical_slot( $args ) {
		$args = wp_parse_args(
			$args,
			array(
				'pet_post_id'      => 0,
				'start_gmt'        => '',
				'end_gmt'          => '',
				'provider_user_id' => 0,
				'exam_room_id'     => 0,
				'exclude_id'       => 0,
			)
		);

		$pet_post_id = absint( $args['pet_post_id'] );
		$start_gmt   = (string) $args['start_gmt'];
		$end_gmt     = (string) $args['end_gmt'];
		$provider_id = absint( $args['provider_user_id'] );
		$room_id     = absint( $args['exam_room_id'] );
		$exclude_id  = absint( $args['exclude_id'] );

		if ( $pet_post_id < 1 ) {
			return new WP_Error( 'kennelflow_vet_bad_pet', __( 'Invalid pet.', 'kennelflow-vet' ) );
		}

		$interval = KennelFlow_Vet_Availability::validate_interval( $start_gmt, $end_gmt );
		if ( is_wp_error( $interval ) ) {
			return $interval;
		}

		if ( apply_filters( 'kennelflow_vet_resource_require_clinical_provider', false, $args ) && $provider_id < 1 ) {
			return new WP_Error( 'kennelflow_vet_clinical_provider_required', __( 'A provider must be assigned for this appointment.', 'kennelflow-vet' ) );
		}

		if ( $provider_id > 0 ) {
			$user = get_userdata( $provider_id );
			if ( ! $user ) {
				return new WP_Error( 'kennelflow_vet_bad_provider', __( 'Invalid provider user.', 'kennelflow-vet' ) );
			}
		}

		if ( $room_id > 0 ) {
			if ( 'kennelflow_vet_room' !== get_post_type( $room_id ) ) {
				return new WP_Error( 'kennelflow_vet_bad_exam_room', __( 'Invalid exam room.', 'kennelflow-vet' ) );
			}
		}

		$allow_clinical_while_boarded = apply_filters(
			'kennelflow_vet_resource_allow_clinical_while_boarded',
			true,
			$pet_post_id,
			$start_gmt,
			$end_gmt,
			$args
		);

		if ( ! $allow_clinical_while_boarded && self::pet_has_boarding_booking_overlap( $pet_post_id, $start_gmt, $end_gmt ) ) {
			return new WP_Error(
				'kennelflow_vet_clinical_boarding_conflict',
				__( 'Clinical appointments cannot overlap an active boarding stay for this pet.', 'kennelflow-vet' )
			);
		}

		if ( $provider_id > 0 && self::has_provider_clinical_overlap( $provider_id, $start_gmt, $end_gmt, $exclude_id ) ) {
			return new WP_Error(
				'kennelflow_vet_clinical_provider_unavailable',
				__( 'That provider already has a clinical appointment overlapping this time.', 'kennelflow-vet' )
			);
		}

		if ( $room_id > 0 && self::has_exam_room_clinical_overlap( $room_id, $start_gmt, $end_gmt, $exclude_id ) ) {
			return new WP_Error(
				'kennelflow_vet_clinical_exam_room_unavailable',
				__( 'That exam room already has a clinical appointment overlapping this time.', 'kennelflow-vet' )
			);
		}

		if ( apply_filters( 'kennelflow_vet_resource_clinical_slot_valid', true, $args ) ) {
			return true;
		}

		return new WP_Error( 'kennelflow_vet_clinical_slot_blocked', __( 'This clinical appointment is not allowed.', 'kennelflow-vet' ) );
	}

	/**
	 * Whether the pet has an active boarding booking overlapping the interval.
	 *
	 * @param int    $pet_post_id Pet post ID.
	 * @param string $start_gmt   Start UTC mysql.
	 * @param string $end_gmt     End UTC mysql.
	 * @return bool
	 */
	public static function pet_has_boarding_booking_overlap( $pet_post_id, $start_gmt, $end_gmt ) {
		$pet_post_id = absint( $pet_post_id );
		if ( $pet_post_id < 1 ) {
			return false;
		}

		// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Small bounded query for one pet.
		$q = new WP_Query(
			array(
				'post_type'              => kennelflow_vet_get_booking_post_type(),
				'post_status'            => 'publish',
				'posts_per_page'         => 100,
				'no_found_rows'          => true,
				'update_post_meta_cache' => true,
				'update_post_term_cache' => false,
				'meta_query'             => array(
					'relation' => 'AND',
					array(
						'key'   => KennelFlow_Vet_Post_Meta::BOOKING_PET_ID,
						'value' => (string) $pet_post_id,
					),
					array(
						'key'   => KennelFlow_Vet_Post_Meta::BOOKING_KIND,
						'value' => 'boarding',
					),
				),
			)
		);
		// phpcs:enable

		if ( ! $q->have_posts() ) {
			return false;
		}

		$blocking = array( 'pending', 'confirmed', 'checked_in' );

		foreach ( $q->posts as $post ) {
			$bid = (int) $post->ID;
			$s   = (string) get_post_meta( $bid, KennelFlow_Vet_Post_Meta::BOOKING_START_GMT, true );
			$e   = (string) get_post_meta( $bid, KennelFlow_Vet_Post_Meta::BOOKING_END_GMT, true );
			$st  = (string) get_post_meta( $bid, KennelFlow_Vet_Post_Meta::BOOKING_STATUS, true );
			if ( '' === $s || '' === $e ) {
				continue;
			}
			if ( ! in_array( $st, $blocking, true ) ) {
				continue;
			}
			// Half-open style overlap: start1 < end2 AND end1 > start2 (same as EMR clinical overlap).
			if ( $s < $end_gmt && $e > $start_gmt ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Another non-cancelled clinical row for this provider overlaps the interval.
	 *
	 * @param int    $provider_user_id Provider user ID.
	 * @param string $start_gmt        Start UTC mysql.
	 * @param string $end_gmt          End UTC mysql.
	 * @param int    $exclude_id       Clinical row to exclude.
	 * @return bool
	 */
	public static function has_provider_clinical_overlap( $provider_user_id, $start_gmt, $end_gmt, $exclude_id = 0 ) {
		$provider_user_id = absint( $provider_user_id );
		$exclude_id       = absint( $exclude_id );
		if ( $provider_user_id < 1 ) {
			return false;
		}

		global $wpdb;
		$table = KennelFlow_Vet_Install::clinical_appointments_table();
		if ( ! kennelflow_vet_is_valid_db_identifier( $table ) ) {
			return false;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- EMR `%i`.
		if ( $exclude_id > 0 ) {
			$n = (int) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COUNT(*) FROM %i WHERE provider_user_id IS NOT NULL AND provider_user_id = %d AND status NOT IN ( \'cancelled\' ) AND start_gmt < %s AND %s < end_gmt AND id != %d',
					$table,
					$provider_user_id,
					$end_gmt,
					$start_gmt,
					$exclude_id
				)
			);
		} else {
			$n = (int) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COUNT(*) FROM %i WHERE provider_user_id IS NOT NULL AND provider_user_id = %d AND status NOT IN ( \'cancelled\' ) AND start_gmt < %s AND %s < end_gmt',
					$table,
					$provider_user_id,
					$end_gmt,
					$start_gmt
				)
			);
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared

		return $n > 0;
	}

	/**
	 * Another non-cancelled clinical row for this exam room overlaps the interval.
	 *
	 * @param int    $exam_room_id kennelflow_vet_room post ID.
	 * @param string $start_gmt    Start UTC mysql.
	 * @param string $end_gmt      End UTC mysql.
	 * @param int    $exclude_id   Clinical row to exclude.
	 * @return bool
	 */
	public static function has_exam_room_clinical_overlap( $exam_room_id, $start_gmt, $end_gmt, $exclude_id = 0 ) {
		$exam_room_id = absint( $exam_room_id );
		$exclude_id   = absint( $exclude_id );
		if ( $exam_room_id < 1 ) {
			return false;
		}

		global $wpdb;
		$table = KennelFlow_Vet_Install::clinical_appointments_table();
		if ( ! kennelflow_vet_is_valid_db_identifier( $table ) ) {
			return false;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- EMR `%i`.
		if ( $exclude_id > 0 ) {
			$n = (int) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COUNT(*) FROM %i WHERE exam_room_id IS NOT NULL AND exam_room_id = %d AND status NOT IN ( \'cancelled\' ) AND start_gmt < %s AND %s < end_gmt AND id != %d',
					$table,
					$exam_room_id,
					$end_gmt,
					$start_gmt,
					$exclude_id
				)
			);
		} else {
			$n = (int) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COUNT(*) FROM %i WHERE exam_room_id IS NOT NULL AND exam_room_id = %d AND status NOT IN ( \'cancelled\' ) AND start_gmt < %s AND %s < end_gmt',
					$table,
					$exam_room_id,
					$end_gmt,
					$start_gmt
				)
			);
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared

		return $n > 0;
	}
}
