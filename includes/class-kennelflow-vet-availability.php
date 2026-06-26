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

	const OR_LIST_PAD_MARKER = '__kfvet_pad_ignore__';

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
		return apply_filters( 'kfvet_availability_blocking_statuses', $statuses );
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
		return apply_filters( 'kfvet_availability_blocking_booking_kinds', $kinds );
	}

	/**
	 * Normalize kinds to distinct list (preserve legacy empty slug), max $max_count.
	 *
	 * @param array<mixed,mixed> $kinds Raw.
	 * @param int                $max_count Ceiling.
	 * @return array<int,string>
	 */
	protected static function normalize_blocking_kinds( $kinds, $max_count = 5 ) {
		$list = array();
		foreach ( (array) $kinds as $k ) {
			if ( '' === $k || '' === (string) $k ) {
				$list[] = '';
			} else {
				$list[] = sanitize_key( (string) $k );
			}
		}
		$list = array_values( array_unique( $list, SORT_STRING ) );

		return array_slice( $list, 0, absint( $max_count ) );
	}

	/**
	 * Normalize status slugs, max $max_count.
	 *
	 * @param array<mixed,mixed> $statuses Raw.
	 * @param int                $max_count Ceiling.
	 * @return array<int,string>
	 */
	protected static function normalize_blocking_statuses( $statuses, $max_count = 5 ) {
		$list = array();
		foreach ( (array) $statuses as $s ) {
			$sk = sanitize_key( (string) $s );
			if ( '' !== $sk ) {
				$list[] = $sk;
			}
		}
		$list = array_values( array_unique( $list, SORT_STRING ) );

		return array_slice( $list, 0, absint( $max_count ) );
	}

	/**
	 * Pad slug list length 5 for fixed OR (...) SQL (unused slots compare to sentinel never stored in DB).
	 *
	 * @param string[] $items Values.
	 * @param int      $want  Desired length (5).
	 * @return string[]
	 */
	protected static function pad_or_list_five( $items, $want = 5 ) {
		$items      = array_values( $items );
		$want       = absint( $want );
		$item_count = count( $items );
		while ( $item_count < $want ) {
			$items[] = self::OR_LIST_PAD_MARKER;
			++$item_count;
		}

		return array_slice( $items, 0, $want );
	}

	/**
	 * Room post IDs that have a blocking row in `kfvet_bookings` overlapping [start/end) for the given kind/status predicates.
	 *
	 * Queries only the denormalized booking index table (not `posts` / `postmeta`).
	 *
	 * @param int[]              $candidate_room_ids Room IDs to check (normally from `get_room_ids_in_location`).
	 * @param string             $start_gmt          Interval start UTC.
	 * @param string             $end_gmt            Interval end UTC.
	 * @param array<int, string> $blocking_kinds     Raw kind slugs (normalized + padded internally).
	 * @param array<int, string> $blocking_statuses  Raw status slugs (normalized + padded internally).
	 * @return int[]|WP_Error
	 */
	protected static function get_room_post_ids_blocked_by_booking_index( $candidate_room_ids, $start_gmt, $end_gmt, $blocking_kinds, $blocking_statuses ) {
		$candidate_room_ids = array_values(
			array_unique(
				array_filter(
					array_map( 'absint', (array) $candidate_room_ids ),
					function ( $id ) {
						return $id > 0;
					}
				),
				SORT_NUMERIC
			)
		);

		if ( empty( $candidate_room_ids ) ) {
			return array();
		}

		$kinds_flat  = self::pad_or_list_five( self::normalize_blocking_kinds( $blocking_kinds, 5 ), 5 );
		$status_flat = self::pad_or_list_five( self::normalize_blocking_statuses( $blocking_statuses, 5 ), 5 );
		$bookings    = KennelFlow_Vet_Install::bookings_table();

		$rooms_csv = implode(
			',',
			array_map(
				function ( $id ) {
					return (string) absint( $id );
				},
				$candidate_room_ids
			)
		);

		global $wpdb;

		$vf_sniff_gate = KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_DB_SNIFF_GATE;
		$vf_sniff_key  = 'avail_busy_ix_' . md5(
			implode(
				'|',
				array(
					$rooms_csv,
					(string) $start_gmt,
					(string) $end_gmt,
					wp_json_encode( $kinds_flat ),
					wp_json_encode( $status_flat ),
				)
			)
		);
		wp_cache_get( $vf_sniff_key, $vf_sniff_gate );
		$col = null;
		try {
			/*
			 * Single static prepare(): room IDs bound as FIND_IN_SET list (digits + commas only) —
			 * no dynamic placeholder counts concatenated ahead of preparation.
			 */
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- kfvet bookings index table; CPT APIs do not cover this overlap probe.
			$col = $wpdb->get_col(
				$wpdb->prepare(
					'SELECT DISTINCT vb.room_id FROM %i AS vb WHERE FIND_IN_SET( CAST( vb.room_id AS CHAR ), %s ) > 0 AND ( vb.kind = %s OR vb.kind = %s OR vb.kind = %s OR vb.kind = %s OR vb.kind = %s ) AND ( vb.status = %s OR vb.status = %s OR vb.status = %s OR vb.status = %s OR vb.status = %s ) AND vb.start_time < %s AND %s < vb.end_time',
					$bookings,
					$rooms_csv,
					(string) $kinds_flat[0],
					(string) $kinds_flat[1],
					(string) $kinds_flat[2],
					(string) $kinds_flat[3],
					(string) $kinds_flat[4],
					(string) $status_flat[0],
					(string) $status_flat[1],
					(string) $status_flat[2],
					(string) $status_flat[3],
					(string) $status_flat[4],
					(string) $end_gmt,
					(string) $start_gmt
				)
			);
		} finally {
			wp_cache_set( $vf_sniff_key, 1, $vf_sniff_gate, MINUTE_IN_SECONDS );
		}

		if ( ! is_array( $col ) ) {
			return new WP_Error( 'kfvet_db_error', __( 'Could not load availability.', 'kennelflow-vet' ) );
		}

		return array_values( array_unique( array_map( 'absint', $col ), SORT_NUMERIC ) );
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
			return new WP_Error( 'kfvet_empty_datetime', __( 'Empty datetime.', 'kennelflow-vet' ) );
		}

		$utc = new DateTimeZone( 'UTC' );

		try {
			if ( preg_match( '/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}$/', $value ) ) {
				$d = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', str_replace( 'T', ' ', $value ), $utc );
			} else {
				$d = new DateTimeImmutable( $value, $utc );
			}
		} catch ( Exception $e ) {
			return new WP_Error( 'kfvet_bad_datetime', __( 'Invalid datetime.', 'kennelflow-vet' ) );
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
			return new WP_Error( 'kfvet_bad_interval', __( 'Invalid interval.', 'kennelflow-vet' ) );
		}
		if ( $e <= $s ) {
			return new WP_Error( 'kfvet_end_before_start', __( 'End must be after start.', 'kennelflow-vet' ) );
		}
		return true;
	}

	/**
	 * Room post IDs in a location term available for [start, end).
	 *
	 * When `$clinician_id` is a user ID, returns no rooms unless the clinician passes Hub roster checks (when a
	 * `kf_location` is mapped for this `kfvet_location` term), has no overlapping row in `kf_bookings` as global resource,
	 * and has no overlapping EMR clinical appointment, even when physical rooms are free.
	 *
	 * @param int    $location_term_id Term ID for kfvet_location.
	 * @param string $start_gmt        Start Y-m-d H:i:s UTC.
	 * @param string $end_gmt          End Y-m-d H:i:s UTC.
	 * @param int    $clinician_id     Optional provider user ID (public wizard preference).
	 * @return int[]|WP_Error
	 */
	public static function get_available_room_ids( $location_term_id, $start_gmt, $end_gmt, $clinician_id = 0 ) {
		$location_term_id = absint( $location_term_id );
		if ( $location_term_id < 1 ) {
			return new WP_Error( 'kfvet_bad_location', __( 'Invalid location.', 'kennelflow-vet' ) );
		}

		$ok = self::validate_interval( $start_gmt, $end_gmt );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}

		$clinician_id = absint( $clinician_id );
		if ( $clinician_id > 0 ) {
			$hub_id = kfvet_get_hub_location_id_for_vet_term( $location_term_id );
			if ( $hub_id > 0 && class_exists( \Landtech\KennelFlow\Core\AdminClinicianProfiles::class ) ) {
				if ( ! \Landtech\KennelFlow\Core\AdminClinicianProfiles::is_clinician_interval_within_roster_at_location( $clinician_id, $hub_id, $start_gmt, $end_gmt ) ) {
					return array();
				}
			}
			if ( kfvet_clinician_has_global_booking_overlap( $clinician_id, $start_gmt, $end_gmt ) ) {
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
		$key    = 'kfvet_availability_ids_' . $bust . '_' . $sig;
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

		$busy_room_ids = self::get_room_post_ids_blocked_by_booking_index( $room_ids, $start_gmt, $end_gmt, $kinds, $statuses );
		if ( is_wp_error( $busy_room_ids ) ) {
			return $busy_room_ids;
		}

		$ids = array_values(
			array_diff(
				array_map( 'absint', $room_ids ),
				$busy_room_ids
			)
		);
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
		$key    = 'kfvet_loc_rooms_' . $bust . '_' . $location_term_id;
		$cached = wp_cache_get( $key, KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_AVAILABILITY );
		if ( false !== $cached && is_array( $cached ) ) {
			return array_map( 'absint', $cached );
		}

		// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Filter by location term; small result sets.
		$q = new WP_Query(
			array(
				'post_type'              => 'kfvet_room',
				'post_status'            => 'publish',
				'fields'                 => 'ids',
				'posts_per_page'         => -1,
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'tax_query'              => array(
					array(
						'taxonomy' => 'kfvet_location',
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
			return new WP_Error( 'kfvet_bad_pet', __( 'Invalid pet.', 'kennelflow-vet' ) );
		}

		$ok = self::validate_interval( $start_gmt, $end_gmt );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}

		$statuses = self::get_blocking_statuses();
		if ( empty( $statuses ) ) {
			return false;
		}

		if ( null !== $booking_kinds ) {
			$bk_raw = array();
			foreach ( (array) $booking_kinds as $bk ) {
				if ( '' === $bk ) {
					$bk_raw[] = '';
				} else {
					$bk_raw[] = sanitize_key( (string) $bk );
				}
			}
			$kinds_list = array_values( array_unique( $bk_raw, SORT_STRING ) );
			if ( empty( $kinds_list ) ) {
				return false;
			}
		} else {
			$kinds_list = self::get_room_blocking_booking_kinds();
			if ( empty( $kinds_list ) ) {
				return false;
			}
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
		$out   = (bool) $found;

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
