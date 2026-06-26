<?php
/**
 * SOAP notes — append-only rows (revise by inserting with parent_id).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom InnoDB EMR ledger; WordPress has no CPT/query API for this table.

/**
 * Class KennelFlow_Vet_EMR_Soap_Notes
 */
class KennelFlow_Vet_EMR_Soap_Notes {

	/**
	 * List notes for a pet (newest first).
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
		$table = KennelFlow_Vet_Install::soap_table();
		if ( ! kennelflow_vet_is_valid_db_identifier( $table ) ) {
			return new WP_Error( 'kennelflow_vet_db_error', __( 'Could not load SOAP notes.', 'kennelflow-vet' ) );
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- EMR table via `%i`.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE pet_post_id = %d ORDER BY created_gmt DESC, id DESC',
				$table,
				$pet_post_id
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared

		if ( ! is_array( $rows ) ) {
			return new WP_Error( 'kennelflow_vet_db_error', __( 'Could not load SOAP notes.', 'kennelflow-vet' ) );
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

		$list_emr_key = 'soap_list_' . md5( wp_json_encode( $resolved ) );

		global $wpdb;
		$table = KennelFlow_Vet_Install::soap_table();
		if ( ! kennelflow_vet_is_valid_db_identifier( $table ) ) {
			return new WP_Error( 'kennelflow_vet_db_error', __( 'Could not load SOAP notes.', 'kennelflow-vet' ) );
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- EMR table via `%i`.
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
					'SELECT * FROM %i WHERE pet_post_id = %d ORDER BY created_gmt DESC, id DESC LIMIT %d OFFSET %d',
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
					'SELECT * FROM %i ORDER BY created_gmt DESC, id DESC LIMIT %d OFFSET %d',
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
								'SELECT * FROM %i WHERE pet_post_id = %d ORDER BY created_gmt DESC, id DESC LIMIT %d OFFSET %d',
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
								'SELECT * FROM %i ORDER BY created_gmt DESC, id DESC LIMIT %d OFFSET %d',
								$table,
								$per_page,
								$offset
							),
							ARRAY_A
						);
					}

					if ( ! is_array( $rows ) ) {
						return array(
							'err' => new WP_Error( 'kfvet_db_error', __( 'Could not load SOAP notes.', 'kennelflow-vet' ) ),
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
	 * Single note.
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
		$table = KennelFlow_Vet_Install::soap_table();
		if ( ! kennelflow_vet_is_valid_db_identifier( $table ) ) {
			return new WP_Error( 'kennelflow_vet_db_error', __( 'Invalid record.', 'kennelflow-vet' ) );
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- EMR table via `%i`.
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
	 * Insert new note (only way to add or revise content).
	 *
	 * @param array $args Arguments.
	 * @return int|WP_Error New ID.
	 */
	public static function insert( $args ) {
		$pet_post_id = isset( $args['pet_post_id'] ) ? absint( $args['pet_post_id'] ) : 0;
		if ( ! KennelFlow_Vet_Pet_Types::is_emr_pet_post_id( $pet_post_id ) ) {
			return new WP_Error( 'kfvet_bad_pet', __( 'Invalid pet.', 'kennelflow-vet' ) );
		}

		$body = isset( $args['body'] ) ? wp_kses_post( (string) $args['body'] ) : '';
		if ( '' === trim( $body ) ) {
			return new WP_Error( 'kfvet_bad_input', __( 'Note body is required.', 'kennelflow-vet' ) );
		}

		$encounter_id = isset( $args['encounter_id'] ) ? absint( $args['encounter_id'] ) : 0;
		$encounter_id = $encounter_id > 0 ? $encounter_id : null;

		$parent_id = isset( $args['parent_id'] ) ? absint( $args['parent_id'] ) : 0;
		if ( $parent_id > 0 ) {
			$parent = self::get( $parent_id );
			if ( null === $parent || is_wp_error( $parent ) ) {
				return new WP_Error( 'kfvet_bad_parent', __( 'Invalid parent note.', 'kennelflow-vet' ) );
			}
			if ( (int) $parent['pet_post_id'] !== $pet_post_id ) {
				return new WP_Error( 'kfvet_bad_parent', __( 'Parent note belongs to another pet.', 'kennelflow-vet' ) );
			}
		} else {
			$parent_id = null;
		}

		$uid = get_current_user_id();
		if ( $uid < 1 ) {
			return new WP_Error( 'kfvet_no_user', __( 'A logged-in user is required.', 'kennelflow-vet' ) );
		}

		global $wpdb;
		$table = KennelFlow_Vet_Install::soap_table();
		if ( ! kennelflow_vet_is_valid_db_identifier( $table ) ) {
			return new WP_Error( 'kennelflow_vet_db_error', __( 'Could not save SOAP note.', 'kennelflow-vet' ) );
		}

		$now = current_time( 'mysql', true );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- EMR INSERT via `%i`.
		if ( null === $encounter_id && null === $parent_id ) {
			$ok = $wpdb->query(
				$wpdb->prepare(
					'INSERT INTO %i (pet_post_id, encounter_id, author_id, body, parent_id, created_gmt) VALUES (%d, NULL, %d, %s, NULL, %s)',
					$table,
					$pet_post_id,
					$uid,
					$body,
					$now
				)
			);
			$formats    = array( '%d', '%d', '%s', '%s' );
		} elseif ( null !== $encounter_id && null === $parent_id ) {
			$ok = $wpdb->query(
				$wpdb->prepare(
					'INSERT INTO %i (pet_post_id, encounter_id, author_id, body, parent_id, created_gmt) VALUES (%d, %d, %d, %s, NULL, %s)',
					$table,
					$pet_post_id,
					$encounter_id,
					$uid,
					$body,
					$now
				)
			);
			$formats    = array( '%d', '%d', '%d', '%s', '%s' );
		} elseif ( null === $encounter_id && null !== $parent_id ) {
			$ok = $wpdb->query(
				$wpdb->prepare(
					'INSERT INTO %i (pet_post_id, encounter_id, author_id, body, parent_id, created_gmt) VALUES (%d, NULL, %d, %s, %d, %s)',
					$table,
					$pet_post_id,
					$uid,
					$body,
					$parent_id,
					$now
				)
			);
			$formats    = array( '%d', '%d', '%s', '%d', '%s' );
		} else {
			$ok = $wpdb->query(
				$wpdb->prepare(
					'INSERT INTO %i (pet_post_id, encounter_id, author_id, body, parent_id, created_gmt) VALUES (%d, %d, %d, %s, %d, %s)',
					$table,
					$pet_post_id,
					$encounter_id,
					$uid,
					$body,
					$parent_id,
					$now
				)
			);
			$formats    = array( '%d', '%d', '%d', '%s', '%d', '%s' );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared

		$ok = $wpdb->insert( $table, $insert_row, $formats );

		if ( false === $ok ) {
			return new WP_Error( 'kfvet_db_error', __( 'Could not save SOAP note.', 'kennelflow-vet' ) );
		}

		$new_id = (int) $wpdb->insert_id;
		$new    = self::get( $new_id );
		if ( is_wp_error( $new ) || null === $new ) {
			return new WP_Error( 'kfvet_db_error', __( 'Could not load new SOAP note.', 'kennelflow-vet' ) );
		}

		$audit_new         = $new;
		$audit_new['body'] = self::truncate_for_audit( $body );

		if ( null !== $parent_id && $parent_id > 0 ) {
			$parent_row = self::get( (int) $parent_id );
			$old_audit  = is_array( $parent_row ) ? $parent_row : null;
			if ( is_array( $old_audit ) && isset( $old_audit['body'] ) ) {
				$old_audit['body'] = self::truncate_for_audit( (string) $old_audit['body'] );
			}
			KennelFlow_Vet_EMR_Audit::log( 'emr_soap_note', $new_id, 'amend', $old_audit, $audit_new, $uid );
		} else {
			KennelFlow_Vet_EMR_Audit::log( 'emr_soap_note', $new_id, 'create', null, $audit_new, $uid );
		}

		KennelFlow_Vet_Cache::bump_emr_cache();

		return $new_id;
	}

	/**
	 * Truncate body for audit JSON size.
	 *
	 * @param string $body Full body.
	 * @return string
	 */
	protected static function truncate_for_audit( $body ) {
		$body = (string) $body;
		if ( strlen( $body ) > 2000 ) {
			return substr( $body, 0, 2000 ) . '…';
		}
		return $body;
	}
}

// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery
