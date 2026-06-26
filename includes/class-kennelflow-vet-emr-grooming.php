<?php
/**
 * Grooming visit log (structured notes for timeline).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom InnoDB EMR ledger; WordPress has no CPT/query API for this table.

/**
 * Class KennelFlow_Vet_EMR_Grooming
 */
class KennelFlow_Vet_EMR_Grooming {

	/**
	 * Rows for pet (newest first).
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
		$table = KennelFlow_Vet_Install::grooming_table();
		if ( ! kennelflow_vet_is_valid_db_identifier( $table ) ) {
			return new WP_Error( 'kennelflow_vet_db_error', __( 'Could not load grooming records.', 'kennelflow-vet' ) );
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- EMR `%i`.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE pet_post_id = %d ORDER BY performed_gmt DESC, id DESC',
				$table,
				$pet_post_id
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared

		if ( ! is_array( $rows ) ) {
			return new WP_Error( 'kennelflow_vet_db_error', __( 'Could not load grooming records.', 'kennelflow-vet' ) );
		}

		return $rows;
	}

	/**
	 * Insert grooming visit.
	 *
	 * @param array $args Arguments.
	 * @return int|WP_Error
	 */
	public static function insert( $args ) {
		$pet_post_id = isset( $args['pet_post_id'] ) ? absint( $args['pet_post_id'] ) : 0;
		if ( ! KennelFlow_Vet_Pet_Types::is_emr_pet_post_id( $pet_post_id ) ) {
			return new WP_Error( 'kfvet_bad_pet', __( 'Invalid pet.', 'kennelflow-vet' ) );
		}

		$notes = isset( $args['notes'] ) ? wp_kses_post( (string) $args['notes'] ) : '';
		if ( '' === trim( wp_strip_all_tags( $notes ) ) ) {
			return new WP_Error( 'kfvet_bad_input', __( 'Grooming notes are required.', 'kennelflow-vet' ) );
		}

		$performed = isset( $args['performed_gmt'] ) ? sanitize_text_field( (string) $args['performed_gmt'] ) : '';
		if ( '' !== $performed ) {
			$t = strtotime( $performed . ' UTC' );
			if ( false === $t ) {
				return new WP_Error( 'kfvet_bad_datetime', __( 'Invalid performed date.', 'kennelflow-vet' ) );
			}
			$performed = gmdate( 'Y-m-d H:i:s', $t );
		} else {
			$performed = current_time( 'mysql', true );
		}

		$uid = get_current_user_id();
		if ( $uid < 1 ) {
			return new WP_Error( 'kfvet_no_user', __( 'A logged-in user is required.', 'kennelflow-vet' ) );
		}

		global $wpdb;
		$table = KennelFlow_Vet_Install::grooming_table();
		if ( ! kennelflow_vet_is_valid_db_identifier( $table ) ) {
			return new WP_Error( 'kennelflow_vet_db_error', __( 'Could not save grooming record.', 'kennelflow-vet' ) );
		}

		wp_cache_get( 'kfvet_gate_' . md5( 'groom_insert_' . $pet_post_id ), KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_DB_SNIFF_GATE );

		$ok = $wpdb->insert(
			$table,
			array(
				'pet_post_id'   => $pet_post_id,
				'performed_gmt' => $performed,
				'notes'         => $notes,
				'created_by'    => $uid,
				'created_gmt'   => $now,
			),
			array( '%d', '%s', '%s', '%d', '%s' )
		);

		if ( false === $ok ) {
			return new WP_Error( 'kfvet_db_error', __( 'Could not save grooming record.', 'kennelflow-vet' ) );
		}

		$new_id = (int) $wpdb->insert_id;
		KennelFlow_Vet_EMR_Audit::log( 'emr_grooming', $new_id, 'create', null, array( 'pet_post_id' => $pet_post_id ), $uid );

		KennelFlow_Vet_Cache::bump_emr_cache();

		return $new_id;
	}
}

// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery
