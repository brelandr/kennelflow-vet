<?php
/**
 * Room availability queries (half-open intervals, GMT strings).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Availability
 */
class KennelFlow_Vet_Availability {

	/**
	 * Statuses that block a room slot for overlap checks.
	 *
	 * @return string[]
	 */
	public static function get_blocking_statuses() {
		$statuses = array( 'pending', 'confirmed', 'checked_in' );

		/**
		 * Filters which booking statuses block availability for a room.
		 *
		 * @since 0.1.0
		 *
		 * @param string[] $statuses Status slugs.
		 */
		return apply_filters( 'kennelflow_vet_availability_blocking_statuses', $statuses );
	}

	/**
	 * Booking kinds that occupy a room for overlap checks. Clinic visits do not block rooms.
	 *
	 * @return string[]
	 */
	public static function get_room_blocking_booking_kinds() {
		$kinds = array( 'boarding', '' );

		/**
		 * Filters which booking_kind values block room availability.
		 *
		 * @since 0.1.0
		 *
		 * @param string[] $kinds Kind slugs (empty string = legacy rows without meta).
		 */
		return apply_filters( 'kennelflow_vet_availability_blocking_booking_kinds', $kinds );
	}

	/**
	 * Parse a value into MySQL datetime string in GMT (Y-m-d H:i:s).
	 *
	 * Accepts ISO 8601 / RFC3339 or Y-m-d H:i:s interpreted as UTC.
	 *
	 * @param string $value Raw input.
	 * @return string|WP_Error
	 */
	public static function parse_gmt_mysql( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return new WP_Error( 'kennelflow_vet_empty_datetime', __( 'Empty datetime.', 'kennelflow-vet' ) );
		}

		$utc = new DateTimeZone( 'UTC' );

		try {
			if ( preg_match( '/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}$/', $value ) ) {
				$d = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', str_replace( 'T', ' ', $value ), $utc );
			} else {
				$d = new DateTimeImmutable( $value, $utc );
			}
		} catch ( Exception $e ) {
			return new WP_Error( 'kennelflow_vet_bad_datetime', __( 'Invalid datetime.', 'kennelflow-vet' ) );
		}

		return $d->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
	}

	/**
	 * Ensure half-open interval [start, end) is valid.
	 *
	 * @param string $start_gmt Start Y-m-d H:i:s UTC.
	 * @param string $end_gmt   End Y-m-d H:i:s UTC.
	 * @return true|WP_Error
	 */
	public static function validate_interval( $start_gmt, $end_gmt ) {
		$s = strtotime( $start_gmt . ' UTC' );
		$e = strtotime( $end_gmt . ' UTC' );
		if ( false === $s || false === $e ) {
			return new WP_Error( 'kennelflow_vet_bad_interval', __( 'Invalid interval.', 'kennelflow-vet' ) );
		}
		if ( $e <= $s ) {
			return new WP_Error( 'kennelflow_vet_end_before_start', __( 'End must be after start.', 'kennelflow-vet' ) );
		}
		return true;
	}

	/**
	 * Room post IDs in a location term available for [start, end).
	 *
	 * When `$clinician_id` is a user ID, returns no rooms unless the clinician passes Hub roster checks (when a
	 * `kf_location` is mapped for this KennelFlow Vet term), has no overlapping row in `kf_bookings` as global resource,
	 * and has no overlapping EMR clinical appointment, even when physical rooms are free.
	 *
	 * @param int    $location_term_id Term ID for kennelflow_vet_location.
	 * @param string $start_gmt        Start Y-m-d H:i:s UTC.
	 * @param string $end_gmt          End Y-m-d H:i:s UTC.
	 * @param int    $clinician_id     Optional provider user ID (public wizard preference).
	 * @return int[]|WP_Error
	 */
	public static function get_available_room_ids( $location_term_id, $start_gmt, $end_gmt, $clinician_id = 0 ) {
		$location_term_id = absint( $location_term_id );
		if ( $location_term_id < 1 ) {
			return new WP_Error( 'kennelflow_vet_bad_location', __( 'Invalid location.', 'kennelflow-vet' ) );
		}

		$ok = self::validate_interval( $start_gmt, $end_gmt );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}

		$clinician_id = absint( $clinician_id );
		if ( $clinician_id > 0 ) {
			$hub_id = 0;
			if ( function_exists( 'ltkf_get_hub_location_id_for_kennelflow_vet_location_term' ) ) {
				$hub_id = absint( ltkf_get_hub_location_id_for_kennelflow_vet_location_term( $location_term_id ) );
			}
			if ( $hub_id > 0 && class_exists( \Landtech\KennelFlow\Core\AdminClinicianProfiles::class ) ) {
				if ( ! \Landtech\KennelFlow\Core\AdminClinicianProfiles::is_clinician_interval_within_roster_at_location( $clinician_id, $hub_id, $start_gmt, $end_gmt ) ) {
					return array();
				}
			}
			if ( function_exists( 'ltkf_clinician_has_global_booking_overlap' ) && ltkf_clinician_has_global_booking_overlap( $clinician_id, $start_gmt, $end_gmt ) ) {
				return array();
			}
			if ( class_exists( 'KennelFlow_Vet_Resource_Conflict_Manager' ) && KennelFlow_Vet_Resource_Conflict_Manager::has_provider_clinical_overlap( $clinician_id, $start_gmt, $end_gmt, 0 ) ) {
				return array();
			}
		}

		$statuses = self::get_blocking_statuses();
		if ( empty( $statuses ) ) {
			return self::get_room_ids_in_location( $location_term_id );
		}

		$kinds = self::get_room_blocking_booking_kinds();
		if ( empty( $kinds ) ) {
			return self::get_room_ids_in_location( $location_term_id );
		}

		$bust   = KennelFlow_Vet_Cache::get_query_bust();
		$sig    = md5( (string) $location_term_id . '|' . $start_gmt . '|' . $end_gmt . '|' . wp_json_encode( $statuses ) . '|' . wp_json_encode( $kinds ) . '|c:' . $clinician_id );
		$key    = 'kennelflow_vet_availability_ids_' . $bust . '_' . $sig;
		$cached = wp_cache_get( $key, KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_AVAILABILITY );
		if ( false !== $cached && is_array( $cached ) ) {
			return array_map( 'absint', $cached );
		}

		global $wpdb;

		$placeholders      = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
		$kind_placeholders = implode( ',', array_fill( 0, count( $kinds ), '%s' ) );
		$bookings          = KennelFlow_Vet_Install::bookings_table();
		if ( ! kennelflow_vet_is_valid_db_identifier( $bookings ) ) {
			return new WP_Error( 'kennelflow_vet_db_error', __( 'Could not load availability.', 'kennelflow-vet' ) );
		}

		$prepare_args = array_merge(
			array( $wpdb->posts, $wpdb->term_relationships, $wpdb->term_taxonomy, $location_term_id, $bookings ),
			$kinds,
			$statuses,
			array( $end_gmt, $start_gmt )
		);

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Core + Vet ledger tables via `%i`; cached.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				'
			SELECT p.ID
			FROM %i AS p
			INNER JOIN %i AS tr ON tr.object_id = p.ID
			INNER JOIN %i AS tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
			WHERE p.post_type = \'kennelflow_vet_room\'
			AND p.post_status = \'publish\'
			AND tt.taxonomy = \'kennelflow_vet_location\'
			AND tt.term_id = %d
			AND NOT EXISTS (
				SELECT 1
				FROM %i AS vb
				WHERE vb.room_id = p.ID
				AND vb.kind IN ( ' . $kind_placeholders . ' )
				AND vb.status IN ( ' . $placeholders . ' )
				AND vb.start_time < %s
				AND %s < vb.end_time
			)
		',
				...$prepare_args
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared

		if ( ! is_array( $ids ) ) {
			return new WP_Error( 'kennelflow_vet_db_error', __( 'Could not load availability.', 'kennelflow-vet' ) );
		}

		$ids = array_map( 'absint', $ids );
		wp_cache_set( $key, $ids, KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_AVAILABILITY, KennelFlow_Vet_Cache::TRANSIENT_TTL );

		return $ids;
	}

	/**
	 * All published room IDs in a location (ignores bookings).
	 *
	 * @param int $location_term_id Term ID.
	 * @return int[]
	 */
	public static function get_room_ids_in_location( $location_term_id ) {
		$location_term_id = absint( $location_term_id );
		if ( $location_term_id < 1 ) {
			return array();
		}

		$bust   = KennelFlow_Vet_Cache::get_query_bust();
		$key    = 'kennelflow_vet_loc_rooms_' . $bust . '_' . $location_term_id;
		$cached = wp_cache_get( $key, KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_AVAILABILITY );
		if ( false !== $cached && is_array( $cached ) ) {
			return array_map( 'absint', $cached );
		}

		// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Filter by location term; small result sets.
		$q = new WP_Query(
			array(
				'post_type'              => 'kennelflow_vet_room',
				'post_status'            => 'publish',
				'fields'                 => 'ids',
				'posts_per_page'         => -1,
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'tax_query'              => array(
					array(
						'taxonomy' => 'kennelflow_vet_location',
						'field'    => 'term_id',
						'terms'    => $location_term_id,
					),
				),
			)
		);
		// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_tax_query

		if ( ! is_array( $q->posts ) ) {
			return array();
		}

		$ids = array_map( 'absint', $q->posts );
		wp_cache_set( $key, $ids, KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_AVAILABILITY, KennelFlow_Vet_Cache::TRANSIENT_TTL );

		return $ids;
	}

	/**
	 * Whether the pet has any boarding booking overlapping [start, end) with blocking statuses.
	 *
	 * Use before scheduling a clinic visit while the pet is boarded (room vs pet conflict checks).
	 *
	 * @param int           $pet_id        Pet post ID.
	 * @param string        $start_gmt     Start Y-m-d H:i:s UTC.
	 * @param string        $end_gmt       End Y-m-d H:i:s UTC.
	 * @param string[]|null $booking_kinds If null, only kinds that block occupancy (boarding + legacy empty).
	 * @return bool|WP_Error True if overlap exists.
	 */
	public static function pet_has_overlapping_boarding_booking( $pet_id, $start_gmt, $end_gmt, $booking_kinds = null ) {
		$pet_id = absint( $pet_id );
		if ( $pet_id < 1 ) {
			return new WP_Error( 'kennelflow_vet_bad_pet', __( 'Invalid pet.', 'kennelflow-vet' ) );
		}

		$ok = self::validate_interval( $start_gmt, $end_gmt );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}

		$statuses = self::get_blocking_statuses();
		if ( empty( $statuses ) ) {
			return false;
		}

		$kinds = null !== $booking_kinds ? array_map( 'sanitize_key', (array) $booking_kinds ) : self::get_room_blocking_booking_kinds();
		if ( empty( $kinds ) ) {
			return false;
		}

		global $wpdb;

		$placeholders      = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
		$kind_placeholders = implode( ',', array_fill( 0, count( $kinds ), '%s' ) );
		$bookings          = KennelFlow_Vet_Install::bookings_table();
		if ( ! kennelflow_vet_is_valid_db_identifier( $bookings ) ) {
			return new WP_Error( 'kennelflow_vet_db_error', __( 'Could not verify boarding overlap.', 'kennelflow-vet' ) );
		}

		$prepare_args = array_merge(
			array( $bookings, $pet_id ),
			$kinds,
			$statuses,
			array( $end_gmt, $start_gmt )
		);

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Vet ledger `%i`.
		$found = $wpdb->get_var(
			$wpdb->prepare(
				'
			SELECT 1
			FROM %i AS vb
			WHERE vb.pet_post_id = %d
			AND vb.kind IN ( ' . $kind_placeholders . ' )
			AND vb.status IN ( ' . $placeholders . ' )
			AND vb.start_time < %s
			AND %s < vb.end_time
			LIMIT 1
		',
				...$prepare_args
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared

		return (bool) $found;
	}
}
