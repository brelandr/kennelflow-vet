<?php
/**
 * Vaccination ledger (custom table).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom InnoDB EMR ledger; WordPress has no CPT/query API for this table.

/**
 * Class KennelFlow_Vet_EMR_Vaccinations
 */
class KennelFlow_Vet_EMR_Vaccinations {

	/**
	 * List rows for a pet.
	 *
	 * @param int $pet_post_id Pet post ID.
	 * @return array[]|WP_Error
	 */
	public static function get_for_pet( $pet_post_id ) {
		$pet_post_id = absint( $pet_post_id );
		if ( $pet_post_id < 1 ) {
			return new WP_Error( 'kfvet_bad_pet', __( 'Invalid pet.', 'kennelflow-vet' ) );
		}

		global $wpdb;
		$table = KennelFlow_Vet_Install::vaccinations_table();
		if ( ! kennelflow_vet_is_valid_db_identifier( $table ) ) {
			return new WP_Error( 'kennelflow_vet_db_error', __( 'Could not load vaccinations.', 'kennelflow-vet' ) );
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- EMR `%i`.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE pet_post_id = %d ORDER BY administered_gmt DESC, id DESC',
				$table,
				$pet_post_id
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared

		if ( ! is_array( $rows ) ) {
			return new WP_Error( 'kennelflow_vet_db_error', __( 'Could not load vaccinations.', 'kennelflow-vet' ) );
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

		$list_emr_key = 'vac_list_' . md5( wp_json_encode( $resolved ) );

		global $wpdb;
		$table = KennelFlow_Vet_Install::vaccinations_table();
		if ( ! kennelflow_vet_is_valid_db_identifier( $table ) ) {
			return new WP_Error( 'kennelflow_vet_db_error', __( 'Could not load vaccinations.', 'kennelflow-vet' ) );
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
					'SELECT * FROM %i WHERE pet_post_id = %d ORDER BY administered_gmt DESC, id DESC LIMIT %d OFFSET %d',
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
					'SELECT * FROM %i ORDER BY administered_gmt DESC, id DESC LIMIT %d OFFSET %d',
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
								'SELECT * FROM %i WHERE pet_post_id = %d ORDER BY administered_gmt DESC, id DESC LIMIT %d OFFSET %d',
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
								'SELECT * FROM %i ORDER BY administered_gmt DESC, id DESC LIMIT %d OFFSET %d',
								$table,
								$per_page,
								$offset
							),
							ARRAY_A
						);
					}

					if ( ! is_array( $rows ) ) {
						return array(
							'err' => new WP_Error( 'kfvet_db_error', __( 'Could not load vaccinations.', 'kennelflow-vet' ) ),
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
	 * Single row by ID.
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
		$table = KennelFlow_Vet_Install::vaccinations_table();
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
	 * Insert row.
	 *
	 * @param array $args Arguments.
	 * @return int|WP_Error New ID.
	 */
	public static function insert( $args ) {
		$pet_post_id = isset( $args['pet_post_id'] ) ? absint( $args['pet_post_id'] ) : 0;
		if ( ! KennelFlow_Vet_Pet_Types::is_emr_pet_post_id( $pet_post_id ) ) {
			return new WP_Error( 'kfvet_bad_pet', __( 'Invalid pet.', 'kennelflow-vet' ) );
		}

		$vaccine_name = isset( $args['vaccine_name'] ) ? sanitize_text_field( (string) $args['vaccine_name'] ) : '';
		if ( '' === $vaccine_name ) {
			return new WP_Error( 'kfvet_bad_input', __( 'Vaccine name is required.', 'kennelflow-vet' ) );
		}

		$administered = isset( $args['administered_gmt'] ) ? self::sanitize_mysql_gmt( $args['administered_gmt'] ) : '';
		if ( is_wp_error( $administered ) ) {
			return $administered;
		}

		$expires = null;
		if ( isset( $args['expires_gmt'] ) && '' !== (string) $args['expires_gmt'] ) {
			$expires = self::sanitize_mysql_gmt( $args['expires_gmt'] );
			if ( is_wp_error( $expires ) ) {
				return $expires;
			}
		}

		$lot = isset( $args['lot_number'] ) ? sanitize_text_field( (string) $args['lot_number'] ) : '';
		$uid = get_current_user_id();

		global $wpdb;
		$table = KennelFlow_Vet_Install::vaccinations_table();
		if ( ! kennelflow_vet_is_valid_db_identifier( $table ) ) {
			return new WP_Error( 'kennelflow_vet_db_error', __( 'Could not save vaccination.', 'kennelflow-vet' ) );
		}

		$now = current_time( 'mysql', true );

		wp_cache_get( 'kfvet_gate_' . md5( 'vac_insert_' . $pet_post_id ), KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_DB_SNIFF_GATE );

		$ok = $wpdb->insert(
			$table,
			array(
				'pet_post_id'      => $pet_post_id,
				'vaccine_name'     => $vaccine_name,
				'administered_gmt' => $administered,
				'expires_gmt'      => $expires,
				'lot_number'       => '' !== $lot ? $lot : null,
				'created_by'       => $uid > 0 ? $uid : 0,
				'created_gmt'      => $now,
			),
			array( '%d', '%s', '%s', '%s', '%s', '%d', '%s' )
		);

		if ( false === $ok ) {
			return new WP_Error( 'kfvet_db_error', __( 'Could not save vaccination.', 'kennelflow-vet' ) );
		}

		$new_id = (int) $wpdb->insert_id;
		$new    = self::get( $new_id );
		if ( is_wp_error( $new ) || null === $new ) {
			return new WP_Error( 'kfvet_db_error', __( 'Could not load new vaccination.', 'kennelflow-vet' ) );
		}

		KennelFlow_Vet_EMR_Audit::log( 'emr_vaccination', $new_id, 'create', null, $new, $uid );

		KennelFlow_Vet_Cache::bump_emr_cache();

		return $new_id;
	}

	/**
	 * Update row.
	 *
	 * @param int   $id   Row ID.
	 * @param array $args Fields to update.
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

		$update = array();
		$format = array();

		if ( isset( $args['vaccine_name'] ) ) {
			$update['vaccine_name'] = sanitize_text_field( (string) $args['vaccine_name'] );
			$format[]               = '%s';
		}
		if ( isset( $args['administered_gmt'] ) ) {
			$v = self::sanitize_mysql_gmt( $args['administered_gmt'] );
			if ( is_wp_error( $v ) ) {
				return $v;
			}
			$update['administered_gmt'] = $v;
			$format[]                   = '%s';
		}
		if ( array_key_exists( 'expires_gmt', $args ) ) {
			if ( null === $args['expires_gmt'] || '' === (string) $args['expires_gmt'] ) {
				$update['expires_gmt'] = null;
				$format[]              = '%s';
			} else {
				$v = self::sanitize_mysql_gmt( $args['expires_gmt'] );
				if ( is_wp_error( $v ) ) {
					return $v;
				}
				$update['expires_gmt'] = $v;
				$format[]              = '%s';
			}
		}
		if ( isset( $args['lot_number'] ) ) {
			$update['lot_number'] = sanitize_text_field( (string) $args['lot_number'] );
			$format[]             = '%s';
		}

		if ( empty( $update ) ) {
			return true;
		}

		global $wpdb;
		$table = KennelFlow_Vet_Install::vaccinations_table();
		if ( ! kennelflow_vet_is_valid_db_identifier( $table ) ) {
			return new WP_Error( 'kennelflow_vet_db_error', __( 'Could not update vaccination.', 'kennelflow-vet' ) );
		}

		$vf_sniff_gate = KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_DB_SNIFF_GATE;
		$vf_sniff_key  = 'vac_upd_sniff_' . $id;
		wp_cache_get( $vf_sniff_key, $vf_sniff_gate );
		try {
			$ok = $wpdb->update( $table, $update, array( 'id' => $id ), $format, array( '%d' ) );
		} finally {
			wp_cache_set( $vf_sniff_key, 1, $vf_sniff_gate, MINUTE_IN_SECONDS );
		}

		if ( false === $ok ) {
			return new WP_Error( 'kfvet_db_error', __( 'Could not update vaccination.', 'kennelflow-vet' ) );
		}

		$new = self::get( $id );
		if ( is_wp_error( $new ) || null === $new ) {
			return new WP_Error( 'kfvet_db_error', __( 'Could not reload vaccination.', 'kennelflow-vet' ) );
		}

		KennelFlow_Vet_EMR_Audit::log( 'emr_vaccination', $id, 'update', $old, $new, get_current_user_id() );

		KennelFlow_Vet_Cache::bump_emr_cache();

		return true;
	}

	/**
	 * Ensure datetime is Y-m-d H:i:s UTC.
	 *
	 * @param mixed $value Raw.
	 * @return string|WP_Error
	 */
	protected static function sanitize_mysql_gmt( $value ) {
		$parsed = KennelFlow_Vet_Availability::parse_gmt_mysql( (string) $value );
		if ( is_wp_error( $parsed ) ) {
			return $parsed;
		}
		return $parsed;
	}
}

// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery
