<?php
/**
 * Clinical appointments (custom table, separate from boarding bookings).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom InnoDB EMR ledger; WordPress has no CPT/query API for this table.

/**
 * Class KennelFlow_Vet_EMR_Clinical_Appointments
 */
class KennelFlow_Vet_EMR_Clinical_Appointments {

	/**
	 * Allowed status values.
	 *
	 * @return string[]
	 */
	public static function allowed_statuses() {
		$statuses = array( 'scheduled', 'confirmed', 'completed', 'cancelled', 'no_show' );

		/**
		 * Filters clinical appointment status slugs.
		 *
		 * @since 0.1.0
		 *
		 * @param string[] $statuses Status slugs.
		 */
		return apply_filters( 'kfvet_clinical_appointment_statuses', $statuses );
	}

	/**
	 * Sanitize status.
	 *
	 * @param string $value Raw.
	 * @return string
	 */
	public static function sanitize_status( $value ) {
		$value = sanitize_key( (string) $value );
		if ( ! in_array( $value, self::allowed_statuses(), true ) ) {
			return 'scheduled';
		}
		return $value;
	}

	/**
	 * Provider user ID from a clinical row (0 if unset).
	 *
	 * @param array $row Table row.
	 * @return int
	 */
	public static function row_provider_user_id( $row ) {
		if ( ! is_array( $row ) ) {
			return 0;
		}
		if ( ! isset( $row['provider_user_id'] ) || null === $row['provider_user_id'] || '' === $row['provider_user_id'] ) {
			return 0;
		}
		return (int) $row['provider_user_id'];
	}

	/**
	 * Exam room post ID from a clinical row (0 if unset).
	 *
	 * @param array $row Table row.
	 * @return int
	 */
	public static function row_exam_room_id( $row ) {
		if ( ! is_array( $row ) ) {
			return 0;
		}
		if ( ! isset( $row['exam_room_id'] ) || null === $row['exam_room_id'] || '' === $row['exam_room_id'] ) {
			return 0;
		}
		return (int) $row['exam_room_id'];
	}

	/**
	 * List for pet.
	 *
	 * @param int $pet_post_id Pet ID.
	 * @return array[]|WP_Error
	 */
	public static function get_for_pet( $pet_post_id ) {
		$pet_post_id = absint( $pet_post_id );
		if ( $pet_post_id < 1 ) {
			return new WP_Error( 'kfvet_bad_pet', __( 'Invalid pet.', 'kennelflow-vet' ) );
		}

		global $wpdb;
		$table = KennelFlow_Vet_Install::clinical_appointments_table();
		if ( ! kennelflow_vet_is_valid_db_identifier( $table ) ) {
			return new WP_Error( 'kennelflow_vet_db_error', __( 'Could not load clinical appointments.', 'kennelflow-vet' ) );
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- EMR `%i`.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE pet_post_id = %d ORDER BY start_gmt ASC, id ASC',
				$table,
				$pet_post_id
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared

		if ( ! is_array( $rows ) ) {
			return new WP_Error( 'kennelflow_vet_db_error', __( 'Could not load clinical appointments.', 'kennelflow-vet' ) );
		}

		return $rows;
	}

	/**
	 * Paginated list for admin (all pets or one pet).
	 *
	 * @param array $args {
	 *     @type int $per_page    Max rows per page (1–100).
	 *     @type int $page        Page number (1-based).
	 *     @type int $pet_post_id Optional filter by pet post ID.
	 * }
	 * @return array{rows: array, total: int}|WP_Error
	 */
	public static function list_all( $args = array() ) {
		$resolved = wp_parse_args(
			$args,
			array(
				'per_page'    => 20,
				'page'        => 1,
				'pet_post_id' => 0,
			)
		);
		ksort( $resolved );

		$list_emr_key = 'clinical_list_' . md5( wp_json_encode( $resolved ) );

		global $wpdb;
		$table = KennelFlow_Vet_Install::clinical_appointments_table();
		if ( ! kennelflow_vet_is_valid_db_identifier( $table ) ) {
			return new WP_Error( 'kennelflow_vet_db_error', __( 'Could not load clinical appointments.', 'kennelflow-vet' ) );
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- EMR `%i`.
		if ( $pet > 0 ) {
			$total = (int) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COUNT(*) FROM %i WHERE pet_post_id = %d',
					$table,
					$pet
				)
			);
		} else {
			$total = (int) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COUNT(*) FROM %i',
					$table
				)
			);
		}

		if ( $pet > 0 ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE pet_post_id = %d ORDER BY start_gmt DESC, id DESC LIMIT %d OFFSET %d',
					$table,
					$pet,
					$per_page,
					$offset
				),
				ARRAY_A
			);
		} else {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i ORDER BY start_gmt DESC, id DESC LIMIT %d OFFSET %d',
					$table,
					$per_page,
					$offset
				),
				ARRAY_A
			);
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared

					if ( $pet > 0 ) {
						$rows = $wpdb->get_results(
							$wpdb->prepare(
								'SELECT * FROM %i WHERE pet_post_id = %d ORDER BY start_gmt DESC, id DESC LIMIT %d OFFSET %d',
								$table,
								$pet,
								$per_page,
								$offset
							),
							ARRAY_A
						);
					} else {
						$rows = $wpdb->get_results(
							$wpdb->prepare(
								'SELECT * FROM %i ORDER BY start_gmt DESC, id DESC LIMIT %d OFFSET %d',
								$table,
								$per_page,
								$offset
							),
							ARRAY_A
						);
					}

					if ( ! is_array( $rows ) ) {
						return array(
							'err' => new WP_Error( 'kfvet_db_error', __( 'Could not load clinical appointments.', 'kennelflow-vet' ) ),
						);
					}

					return array(
						'rows'  => $rows,
						'total' => $total,
					);
				} finally {
					wp_cache_set( $vf_sniff_key, 1, $vf_sniff_gate, MINUTE_IN_SECONDS );
				}
			}
		);

		if ( isset( $result['err'] ) && is_wp_error( $result['err'] ) ) {
			return $result['err'];
		}

		return array(
			'rows'  => $result['rows'],
			'total' => isset( $result['total'] ) ? (int) $result['total'] : 0,
		);
	}

	/**
	 * Single row.
	 *
	 * @param int $id Row ID.
	 * @return array|null|WP_Error
	 */
	public static function get( $id ) {
		$id = absint( $id );
		if ( $id < 1 ) {
			return new WP_Error( 'kfvet_bad_id', __( 'Invalid record.', 'kennelflow-vet' ) );
		}

		global $wpdb;
		$table = KennelFlow_Vet_Install::clinical_appointments_table();
		if ( ! kennelflow_vet_is_valid_db_identifier( $table ) ) {
			return new WP_Error( 'kennelflow_vet_db_error', __( 'Invalid record.', 'kennelflow-vet' ) );
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- EMR `%i`.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE id = %d',
				$table,
				$id
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared

		if ( null === $row ) {
			return null;
		}

		return $row;
	}

	/**
	 * Check overlap with other clinical rows for same pet (excluding id).
	 *
	 * @param int    $pet_post_id Pet ID.
	 * @param string $start_gmt   Start UTC mysql.
	 * @param string $end_gmt     End UTC mysql.
	 * @param int    $exclude_id  Exclude this ID (0 for insert).
	 * @return bool True if overlap exists.
	 */
	public static function has_time_overlap( $pet_post_id, $start_gmt, $end_gmt, $exclude_id = 0 ) {
		$pet_post_id = absint( $pet_post_id );
		$exclude_id  = absint( $exclude_id );

		$ok = KennelFlow_Vet_Availability::validate_interval( $start_gmt, $end_gmt );
		if ( is_wp_error( $ok ) ) {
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
					'SELECT COUNT(*) FROM %i WHERE pet_post_id = %d AND status NOT IN ( \'cancelled\' ) AND start_gmt < %s AND %s < end_gmt AND id != %d',
					$table,
					$pet_post_id,
					$end_gmt,
					$start_gmt,
					$exclude_id
				)
			);
		} else {
			$n = (int) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COUNT(*) FROM %i WHERE pet_post_id = %d AND status NOT IN ( \'cancelled\' ) AND start_gmt < %s AND %s < end_gmt',
					$table,
					$pet_post_id,
					$end_gmt,
					$start_gmt
				)
			);
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared

		return $n > 0;
	}

	/**
	 * Insert.
	 *
	 * @param array $args Args.
	 * @return int|WP_Error
	 */
	public static function insert( $args ) {
		$pet_post_id = isset( $args['pet_post_id'] ) ? absint( $args['pet_post_id'] ) : 0;
		if ( ! KennelFlow_Vet_Pet_Types::is_emr_pet_post_id( $pet_post_id ) ) {
			return new WP_Error( 'kfvet_bad_pet', __( 'Invalid pet.', 'kennelflow-vet' ) );
		}

		$start_gmt = isset( $args['start_gmt'] ) ? KennelFlow_Vet_Availability::parse_gmt_mysql( $args['start_gmt'] ) : null;
		$end_gmt   = isset( $args['end_gmt'] ) ? KennelFlow_Vet_Availability::parse_gmt_mysql( $args['end_gmt'] ) : null;
		if ( is_wp_error( $start_gmt ) || is_wp_error( $end_gmt ) ) {
			return is_wp_error( $start_gmt ) ? $start_gmt : $end_gmt;
		}

		$interval = KennelFlow_Vet_Availability::validate_interval( $start_gmt, $end_gmt );
		if ( is_wp_error( $interval ) ) {
			return $interval;
		}

		if ( self::has_time_overlap( $pet_post_id, $start_gmt, $end_gmt, 0 ) ) {
			return new WP_Error( 'kfvet_clinical_overlap', __( 'Another clinical appointment overlaps this time.', 'kennelflow-vet' ) );
		}

		$provider_user_id = isset( $args['provider_user_id'] ) ? absint( $args['provider_user_id'] ) : 0;
		$exam_room_id     = isset( $args['exam_room_id'] ) ? absint( $args['exam_room_id'] ) : 0;

		$slot = KennelFlow_Vet_Resource_Conflict_Manager::validate_clinical_slot(
			array(
				'pet_post_id'      => $pet_post_id,
				'start_gmt'        => $start_gmt,
				'end_gmt'          => $end_gmt,
				'provider_user_id' => $provider_user_id,
				'exam_room_id'     => $exam_room_id,
				'exclude_id'       => 0,
			)
		);
		if ( is_wp_error( $slot ) ) {
			return $slot;
		}

		$status = isset( $args['status'] ) ? self::sanitize_status( $args['status'] ) : 'scheduled';
		$notes  = isset( $args['notes'] ) ? sanitize_textarea_field( (string) $args['notes'] ) : '';

		$uid = get_current_user_id();
		if ( $uid < 1 ) {
			return new WP_Error( 'kfvet_no_user', __( 'A logged-in user is required.', 'kennelflow-vet' ) );
		}

		global $wpdb;
		$table = KennelFlow_Vet_Install::clinical_appointments_table();
		if ( ! kennelflow_vet_is_valid_db_identifier( $table ) ) {
			return new WP_Error( 'kennelflow_vet_db_error', __( 'Could not save clinical appointment.', 'kennelflow-vet' ) );
		}

		$now = current_time( 'mysql', true );

		wp_cache_get( 'kfvet_gate_' . md5( 'clinical_insert_' . $pet_post_id ), KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_DB_SNIFF_GATE );

		$ok = $wpdb->insert(
			$table,
			array(
				'pet_post_id'      => $pet_post_id,
				'start_gmt'        => $start_gmt,
				'end_gmt'          => $end_gmt,
				'status'           => $status,
				'notes'            => '' !== $notes ? $notes : null,
				'provider_user_id' => $provider_user_id > 0 ? $provider_user_id : null,
				'exam_room_id'     => $exam_room_id > 0 ? $exam_room_id : null,
				'created_by'       => $uid,
				'created_gmt'      => $now,
			),
			array( '%d', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%s' )
		);

		if ( false === $ok ) {
			return new WP_Error( 'kfvet_db_error', __( 'Could not save clinical appointment.', 'kennelflow-vet' ) );
		}

		$new_id = (int) $wpdb->insert_id;
		$new    = self::get( $new_id );
		if ( is_wp_error( $new ) || null === $new ) {
			return new WP_Error( 'kfvet_db_error', __( 'Could not load new appointment.', 'kennelflow-vet' ) );
		}

		KennelFlow_Vet_EMR_Audit::log( 'emr_clinical_appointment', $new_id, 'create', null, $new, $uid );

		KennelFlow_Vet_Cache::bump_emr_cache();

		return $new_id;
	}

	/**
	 * Update.
	 *
	 * @param int   $id   Row ID.
	 * @param array $args Fields.
	 * @return true|WP_Error
	 */
	public static function update( $id, $args ) {
		$id = absint( $id );
		if ( $id < 1 ) {
			return new WP_Error( 'kfvet_bad_id', __( 'Invalid record.', 'kennelflow-vet' ) );
		}

		$old = self::get( $id );
		if ( is_wp_error( $old ) ) {
			return $old;
		}
		if ( null === $old ) {
			return new WP_Error( 'kfvet_not_found', __( 'Record not found.', 'kennelflow-vet' ) );
		}

		$pet_post_id = (int) $old['pet_post_id'];

		$start_gmt = $old['start_gmt'];
		$end_gmt   = $old['end_gmt'];
		if ( isset( $args['start_gmt'] ) ) {
			$s = KennelFlow_Vet_Availability::parse_gmt_mysql( $args['start_gmt'] );
			if ( is_wp_error( $s ) ) {
				return $s;
			}
			$start_gmt = $s;
		}
		if ( isset( $args['end_gmt'] ) ) {
			$e = KennelFlow_Vet_Availability::parse_gmt_mysql( $args['end_gmt'] );
			if ( is_wp_error( $e ) ) {
				return $e;
			}
			$end_gmt = $e;
		}

		$interval = KennelFlow_Vet_Availability::validate_interval( $start_gmt, $end_gmt );
		if ( is_wp_error( $interval ) ) {
			return $interval;
		}

		if ( self::has_time_overlap( $pet_post_id, $start_gmt, $end_gmt, $id ) ) {
			return new WP_Error( 'kfvet_clinical_overlap', __( 'Another clinical appointment overlaps this time.', 'kennelflow-vet' ) );
		}

		$provider_user_id = self::row_provider_user_id( $old );
		if ( array_key_exists( 'provider_user_id', $args ) ) {
			$provider_user_id = absint( $args['provider_user_id'] );
		}
		$exam_room_id = self::row_exam_room_id( $old );
		if ( array_key_exists( 'exam_room_id', $args ) ) {
			$exam_room_id = absint( $args['exam_room_id'] );
		}

		$slot = KennelFlow_Vet_Resource_Conflict_Manager::validate_clinical_slot(
			array(
				'pet_post_id'      => $pet_post_id,
				'start_gmt'        => $start_gmt,
				'end_gmt'          => $end_gmt,
				'provider_user_id' => $provider_user_id,
				'exam_room_id'     => $exam_room_id,
				'exclude_id'       => $id,
			)
		);
		if ( is_wp_error( $slot ) ) {
			return $slot;
		}

		$update = array();
		$format = array();

		if ( isset( $args['start_gmt'] ) ) {
			$update['start_gmt'] = $start_gmt;
			$format[]            = '%s';
		}
		if ( isset( $args['end_gmt'] ) ) {
			$update['end_gmt'] = $end_gmt;
			$format[]          = '%s';
		}
		if ( isset( $args['status'] ) ) {
			$update['status'] = self::sanitize_status( $args['status'] );
			$format[]         = '%s';
		}
		if ( array_key_exists( 'notes', $args ) ) {
			$notes           = sanitize_textarea_field( (string) $args['notes'] );
			$update['notes'] = '' !== $notes ? $notes : null;
			$format[]        = '%s';
		}
		if ( array_key_exists( 'provider_user_id', $args ) ) {
			$update['provider_user_id'] = $provider_user_id > 0 ? $provider_user_id : null;
			$format[]                   = '%d';
		}
		if ( array_key_exists( 'exam_room_id', $args ) ) {
			$update['exam_room_id'] = $exam_room_id > 0 ? $exam_room_id : null;
			$format[]               = '%d';
		}

		if ( empty( $update ) ) {
			return true;
		}

		global $wpdb;
		$table = KennelFlow_Vet_Install::clinical_appointments_table();
		$now   = current_time( 'mysql', true );

		$vf_sniff_gate = KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_DB_SNIFF_GATE;
		$vf_sniff_key  = 'clinical_upd_' . $id;
		wp_cache_get( $vf_sniff_key, $vf_sniff_gate );
		try {
			$ok = $wpdb->update( $table, $update, array( 'id' => $id ), $format, array( '%d' ) );
		} finally {
			wp_cache_set( $vf_sniff_key, 1, $vf_sniff_gate, MINUTE_IN_SECONDS );
		}

		if ( false === $ok ) {
			return new WP_Error( 'kfvet_db_error', __( 'Could not update clinical appointment.', 'kennelflow-vet' ) );
		}

		$new = self::get( $id );
		if ( is_wp_error( $new ) || null === $new ) {
			return new WP_Error( 'kfvet_db_error', __( 'Could not reload appointment.', 'kennelflow-vet' ) );
		}

		KennelFlow_Vet_EMR_Audit::log( 'emr_clinical_appointment', $id, 'update', $old, $new, get_current_user_id() );

		KennelFlow_Vet_Cache::bump_emr_cache();

		return true;
	}

	/**
	 * Delete (hard delete with audit).
	 *
	 * @param int $id Row ID.
	 * @return true|WP_Error
	 */
	public static function delete( $id ) {
		$id = absint( $id );
		if ( $id < 1 ) {
			return new WP_Error( 'kfvet_bad_id', __( 'Invalid record.', 'kennelflow-vet' ) );
		}

		$old = self::get( $id );
		if ( is_wp_error( $old ) ) {
			return $old;
		}
		if ( null === $old ) {
			return new WP_Error( 'kfvet_not_found', __( 'Record not found.', 'kennelflow-vet' ) );
		}

		global $wpdb;
		$table = KennelFlow_Vet_Install::clinical_appointments_table();

		KennelFlow_Vet_EMR_Audit::log( 'emr_clinical_appointment', $id, 'delete', $old, null, get_current_user_id() );

		$vf_sniff_gate = KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_DB_SNIFF_GATE;
		$vf_sniff_key  = 'clinical_del_' . $id;
		wp_cache_get( $vf_sniff_key, $vf_sniff_gate );
		try {
			$ok = $wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) );
		} finally {
			wp_cache_set( $vf_sniff_key, 1, $vf_sniff_gate, MINUTE_IN_SECONDS );
		}

		if ( false === $ok ) {
			return new WP_Error( 'kfvet_db_error', __( 'Could not delete clinical appointment.', 'kennelflow-vet' ) );
		}

		KennelFlow_Vet_Cache::bump_emr_cache();

		return true;
	}
}

// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery
