<?php
/**
 * Clinical encounters — structured SOAP (S/O/A/P) with draft / finalized integrity.
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom InnoDB EMR ledger; WordPress has no CPT/query API for this table.

/**
 * Class KennelFlow_Vet_EMR_Encounters
 */
class KennelFlow_Vet_EMR_Encounters {

	const STATUS_DRAFT = 'draft';

	const STATUS_FINALIZED = 'finalized';

	/**
	 * List encounters for a pet (newest first).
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
		$table = KennelFlow_Vet_Install::encounters_table();
		if ( ! kennelflow_vet_is_valid_db_identifier( $table ) ) {
			return new WP_Error( 'kennelflow_vet_db_error', __( 'Could not load encounters.', 'kennelflow-vet' ) );
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- EMR `%i`; DirectQuery remains file-disabled.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE pet_post_id = %d ORDER BY encounter_gmt DESC, id DESC',
				$table,
				$pet_post_id
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared

		if ( ! is_array( $rows ) ) {
			return new WP_Error( 'kennelflow_vet_db_error', __( 'Could not load encounters.', 'kennelflow-vet' ) );
		}

		return $rows;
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
		$table = KennelFlow_Vet_Install::encounters_table();
		if ( ! kennelflow_vet_is_valid_db_identifier( $table ) ) {
			return new WP_Error( 'kennelflow_vet_db_error', __( 'Invalid record.', 'kennelflow-vet' ) );
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- EMR `%i`; DirectQuery remains file-disabled.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE id = %d',
				$table,
				$id
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared

		if ( null === $row ) {
			return null;
		}

		return $row;
	}

	/**
	 * Insert draft encounter.
	 *
	 * @param array $args Arguments.
	 * @return int|WP_Error New ID.
	 */
	public static function insert( $args ) {
		$pet_post_id = isset( $args['pet_post_id'] ) ? absint( $args['pet_post_id'] ) : 0;
		if ( ! KennelFlow_Vet_Pet_Types::is_emr_pet_post_id( $pet_post_id ) ) {
			return new WP_Error( 'kfvet_bad_pet', __( 'Invalid pet.', 'kennelflow-vet' ) );
		}

		$encounter_gmt = isset( $args['encounter_gmt'] ) ? self::sanitize_mysql_gmt( $args['encounter_gmt'] ) : '';
		if ( is_wp_error( $encounter_gmt ) ) {
			return $encounter_gmt;
		}
		if ( '' === $encounter_gmt ) {
			$encounter_gmt = current_time( 'mysql', true );
		}

		$subjective = isset( $args['subjective'] ) ? wp_kses_post( (string) $args['subjective'] ) : '';
		$objective  = isset( $args['objective'] ) ? wp_kses_post( (string) $args['objective'] ) : '';
		$assessment = isset( $args['assessment'] ) ? wp_kses_post( (string) $args['assessment'] ) : '';
		$plan       = isset( $args['plan'] ) ? wp_kses_post( (string) $args['plan'] ) : '';

		$uid = get_current_user_id();
		if ( $uid < 1 ) {
			return new WP_Error( 'kfvet_no_user', __( 'A logged-in user is required.', 'kennelflow-vet' ) );
		}

		global $wpdb;
		$table = KennelFlow_Vet_Install::encounters_table();
		if ( ! kennelflow_vet_is_valid_db_identifier( $table ) ) {
			return new WP_Error( 'kennelflow_vet_db_error', __( 'Could not save encounter.', 'kennelflow-vet' ) );
		}

		$now = current_time( 'mysql', true );

		wp_cache_get( 'kfvet_gate_' . md5( 'enc_insert_' . $pet_post_id ), KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_DB_SNIFF_GATE );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom EMR encounters table; no CPT API.
		$ok = $wpdb->insert(
			$table,
			array(
				'pet_post_id'   => $pet_post_id,
				'encounter_gmt' => $encounter_gmt,
				'status'        => self::STATUS_DRAFT,
				'subjective'    => $subjective,
				'objective'     => $objective,
				'assessment'    => $assessment,
				'plan'          => $plan,
				'created_by'    => $uid,
				'created_gmt'   => $now,
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s' )
		);

		if ( false === $ok ) {
			return new WP_Error( 'kfvet_db_error', __( 'Could not save encounter.', 'kennelflow-vet' ) );
		}

		$new_id = (int) $wpdb->insert_id;
		$new    = self::get( $new_id );
		if ( is_wp_error( $new ) || null === $new ) {
			return new WP_Error( 'kfvet_db_error', __( 'Could not load encounter.', 'kennelflow-vet' ) );
		}

		KennelFlow_Vet_EMR_Audit::log( 'emr_encounter', $new_id, 'create', null, $new, $uid );

		KennelFlow_Vet_Cache::bump_emr_cache();

		return $new_id;
	}

	/**
	 * Update draft only.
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
		if ( self::STATUS_FINALIZED === (string) $old['status'] ) {
			return new WP_Error( 'kfvet_encounter_locked', __( 'Finalized encounters cannot be edited.', 'kennelflow-vet' ) );
		}

		$update = array();
		$format = array();

		if ( isset( $args['encounter_gmt'] ) ) {
			$g = self::sanitize_mysql_gmt( $args['encounter_gmt'] );
			if ( is_wp_error( $g ) ) {
				return $g;
			}
			$update['encounter_gmt'] = $g;
			$format[]                = '%s';
		}
		if ( isset( $args['subjective'] ) ) {
			$update['subjective'] = wp_kses_post( (string) $args['subjective'] );
			$format[]             = '%s';
		}
		if ( isset( $args['objective'] ) ) {
			$update['objective'] = wp_kses_post( (string) $args['objective'] );
			$format[]            = '%s';
		}
		if ( isset( $args['assessment'] ) ) {
			$update['assessment'] = wp_kses_post( (string) $args['assessment'] );
			$format[]             = '%s';
		}
		if ( isset( $args['plan'] ) ) {
			$update['plan'] = wp_kses_post( (string) $args['plan'] );
			$format[]       = '%s';
		}

		if ( empty( $update ) ) {
			return true;
		}

		global $wpdb;
		$table = KennelFlow_Vet_Install::encounters_table();
		if ( ! kennelflow_vet_is_valid_db_identifier( $table ) ) {
			return new WP_Error( 'kennelflow_vet_db_error', __( 'Could not update encounter.', 'kennelflow-vet' ) );
		}

		$vf_sniff_gate = KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_DB_SNIFF_GATE;
		$vf_sniff_key  = 'enc_upd_' . $id;
		wp_cache_get( $vf_sniff_key, $vf_sniff_gate );
		try {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom EMR encounters table; no CPT API.
			$n = $wpdb->update(
				$table,
				$update,
				array(
					'id'     => $id,
					'status' => self::STATUS_DRAFT,
				),
				$format,
				array( '%d', '%s' )
			);
		} finally {
			wp_cache_set( $vf_sniff_key, 1, $vf_sniff_gate, MINUTE_IN_SECONDS );
		}

		if ( false === $n ) {
			return new WP_Error( 'kfvet_db_error', __( 'Could not update encounter.', 'kennelflow-vet' ) );
		}

		$new = self::get( $id );
		if ( is_wp_error( $new ) || null === $new ) {
			return new WP_Error( 'kfvet_db_error', __( 'Could not reload encounter.', 'kennelflow-vet' ) );
		}

		KennelFlow_Vet_EMR_Audit::log( 'emr_encounter', $id, 'update', $old, $new, get_current_user_id() );

		KennelFlow_Vet_Cache::bump_emr_cache();

		return true;
	}

	/**
	 * Finalize draft (immutable after this).
	 *
	 * @param int $id Row ID.
	 * @return true|WP_Error
	 */
	public static function finalize( $id ) {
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
		if ( self::STATUS_FINALIZED === (string) $old['status'] ) {
			return new WP_Error( 'kfvet_encounter_locked', __( 'Encounter is already finalized.', 'kennelflow-vet' ) );
		}

		$uid = get_current_user_id();
		if ( $uid < 1 ) {
			return new WP_Error( 'kfvet_no_user', __( 'A logged-in user is required.', 'kennelflow-vet' ) );
		}

		global $wpdb;
		$table = KennelFlow_Vet_Install::encounters_table();
		if ( ! kennelflow_vet_is_valid_db_identifier( $table ) ) {
			return new WP_Error( 'kennelflow_vet_db_error', __( 'Could not finalize encounter.', 'kennelflow-vet' ) );
		}

		$now = current_time( 'mysql', true );

		$vf_sniff_gate = KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_DB_SNIFF_GATE;
		$vf_sniff_key  = 'enc_fin_' . $id;
		wp_cache_get( $vf_sniff_key, $vf_sniff_gate );
		try {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom EMR encounters table; no CPT API.
			$n = $wpdb->update(
				$table,
				array(
					'status'        => self::STATUS_FINALIZED,
					'finalized_gmt' => $now,
					'finalized_by'  => $uid,
				),
				array(
					'id'     => $id,
					'status' => self::STATUS_DRAFT,
				),
				array( '%s', '%s', '%d' ),
				array( '%d', '%s' )
			);
		} finally {
			wp_cache_set( $vf_sniff_key, 1, $vf_sniff_gate, MINUTE_IN_SECONDS );
		}

		if ( false === $n || $n < 1 ) {
			return new WP_Error( 'kfvet_db_error', __( 'Could not finalize encounter.', 'kennelflow-vet' ) );
		}

		$new = self::get( $id );
		if ( is_wp_error( $new ) || null === $new ) {
			return new WP_Error( 'kfvet_db_error', __( 'Could not reload encounter.', 'kennelflow-vet' ) );
		}

		KennelFlow_Vet_EMR_Audit::log( 'emr_encounter', $id, 'finalize', $old, $new, $uid );

		KennelFlow_Vet_Cache::bump_emr_cache();

		return true;
	}

	/**
	 * Delete draft only.
	 *
	 * @param int $id Row ID.
	 * @return true|WP_Error
	 */
	public static function delete_draft( $id ) {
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
		if ( self::STATUS_FINALIZED === (string) $old['status'] ) {
			return new WP_Error( 'kfvet_encounter_locked', __( 'Finalized encounters cannot be deleted.', 'kennelflow-vet' ) );
		}

		global $wpdb;
		$table = KennelFlow_Vet_Install::encounters_table();
		if ( ! kennelflow_vet_is_valid_db_identifier( $table ) ) {
			return new WP_Error( 'kennelflow_vet_db_error', __( 'Could not delete encounter.', 'kennelflow-vet' ) );
		}

		$vf_sniff_gate = KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_DB_SNIFF_GATE;
		$vf_sniff_key  = 'enc_del_' . $id;
		wp_cache_get( $vf_sniff_key, $vf_sniff_gate );
		try {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom EMR encounters table; no CPT API.
			$n = $wpdb->delete(
				$table,
				array(
					'id'     => $id,
					'status' => self::STATUS_DRAFT,
				),
				array( '%d', '%s' )
			);
		} finally {
			wp_cache_set( $vf_sniff_key, 1, $vf_sniff_gate, MINUTE_IN_SECONDS );
		}

		if ( $n < 1 ) {
			return new WP_Error( 'kfvet_db_error', __( 'Could not delete encounter.', 'kennelflow-vet' ) );
		}

		KennelFlow_Vet_EMR_Audit::log( 'emr_encounter', $id, 'delete', $old, null, get_current_user_id() );

		KennelFlow_Vet_Cache::bump_emr_cache();

		return true;
	}

	/**
	 * Sanitize MySQL datetime string (GMT).
	 *
	 * @param mixed $value Raw.
	 * @return string|WP_Error
	 */
	protected static function sanitize_mysql_gmt( $value ) {
		$s = sanitize_text_field( (string) $value );
		if ( '' === $s ) {
			return '';
		}
		$t = strtotime( $s . ' UTC' );
		if ( false === $t ) {
			return new WP_Error( 'kfvet_bad_datetime', __( 'Invalid datetime.', 'kennelflow-vet' ) );
		}
		return gmdate( 'Y-m-d H:i:s', $t );
	}
}

// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery
