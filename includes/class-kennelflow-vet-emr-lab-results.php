<?php
/**
 * Lab / diagnostic analyte rows (imported CSV, JSON, or manual entry).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom InnoDB EMR ledger; WordPress has no CPT/query API for this table.

/**
 * Class KennelFlow_Vet_EMR_Lab_Results
 */
class KennelFlow_Vet_EMR_Lab_Results {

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
		$table = KennelFlow_Vet_Install::lab_results_table();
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
	 * Insert one row.
	 *
	 * @param array $args Row fields.
	 * @return int|WP_Error New row ID.
	 */
	public static function insert( $args ) {
		$pet_post_id = isset( $args['pet_post_id'] ) ? absint( $args['pet_post_id'] ) : 0;
		if ( $pet_post_id < 1 || 'kfvet_pet' !== get_post_type( $pet_post_id ) ) {
			return new WP_Error( 'kfvet_bad_pet', __( 'Invalid pet.', 'kennelflow-vet' ) );
		}

		$format_slug = isset( $args['format_slug'] ) ? sanitize_key( (string) $args['format_slug'] ) : 'manual';
		if ( '' === $format_slug ) {
			$format_slug = 'manual';
		}

		$analyte_name = isset( $args['analyte_name'] ) ? sanitize_text_field( (string) $args['analyte_name'] ) : '';
		if ( '' === $analyte_name ) {
			return new WP_Error( 'kfvet_lab_bad_name', __( 'Analyte name is required.', 'kennelflow-vet' ) );
		}

		$analyte_code = isset( $args['analyte_code'] ) ? sanitize_text_field( (string) $args['analyte_code'] ) : '';
		$value_text   = isset( $args['value_text'] ) ? sanitize_text_field( (string) $args['value_text'] ) : '';
		$unit         = isset( $args['unit'] ) ? sanitize_text_field( (string) $args['unit'] ) : '';
		$reference    = isset( $args['reference_text'] ) ? sanitize_text_field( (string) $args['reference_text'] ) : '';
		$flag         = isset( $args['flag'] ) ? sanitize_key( (string) $args['flag'] ) : '';

		$collected_gmt = null;
		if ( ! empty( $args['collected_gmt'] ) ) {
			$c             = KennelFlow_Vet_Availability::parse_gmt_mysql( $args['collected_gmt'] );
			$collected_gmt = is_wp_error( $c ) ? null : $c;
		}

		$reported_gmt = null;
		if ( ! empty( $args['reported_gmt'] ) ) {
			$r            = KennelFlow_Vet_Availability::parse_gmt_mysql( $args['reported_gmt'] );
			$reported_gmt = is_wp_error( $r ) ? null : $r;
		}

		$raw_json = null;
		if ( isset( $args['raw_json'] ) && null !== $args['raw_json'] && '' !== (string) $args['raw_json'] ) {
			$raw_json = wp_json_encode( $args['raw_json'] );
		}

		$uid = get_current_user_id();
		if ( isset( $args['created_by'] ) && KennelFlow_Vet_Lab_Integration::is_trusted_context() ) {
			$uid = absint( $args['created_by'] );
		}
		if ( $uid < 1 ) {
			return new WP_Error( 'kfvet_no_user', __( 'A logged-in user is required.', 'kennelflow-vet' ) );
		}

		global $wpdb;
		$table = KennelFlow_Vet_Install::lab_results_table();
		if ( ! kennelflow_vet_is_valid_db_identifier( $table ) ) {
			return new WP_Error( 'kennelflow_vet_db_error', __( 'Could not save lab result.', 'kennelflow-vet' ) );
		}

		$now = current_time( 'mysql', true );

		wp_cache_get( 'kfvet_gate_' . md5( 'lab_insert_' . $pet_post_id ), KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_DB_SNIFF_GATE );

		$ok = $wpdb->insert(
			$table,
			array(
				'pet_post_id'    => $pet_post_id,
				'format_slug'    => $format_slug,
				'analyte_name'   => $analyte_name,
				'analyte_code'   => '' !== $analyte_code ? $analyte_code : null,
				'value_text'     => '' !== $value_text ? $value_text : null,
				'unit'           => '' !== $unit ? $unit : null,
				'reference_text' => '' !== $reference ? $reference : null,
				'flag'           => '' !== $flag ? $flag : null,
				'collected_gmt'  => $collected_gmt,
				'reported_gmt'   => $reported_gmt,
				'raw_json'       => $raw_json,
				'created_by'     => $uid,
				'created_gmt'    => $now,
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s' )
		);

		if ( false === $ok ) {
			return new WP_Error( 'kfvet_db_error', __( 'Could not save lab result.', 'kennelflow-vet' ) );
		}

		KennelFlow_Vet_Cache::bump_emr_cache();

		return (int) $wpdb->insert_id;
	}

	/**
	 * Recent rows for a pet.
	 *
	 * @param int $pet_post_id Pet ID.
	 * @param int $limit       Max rows.
	 * @return array[]|WP_Error
	 */
	public static function get_for_pet( $pet_post_id, $limit = 100 ) {
		$pet_post_id = absint( $pet_post_id );
		$limit       = max( 1, min( 500, absint( $limit ) ) );
		if ( $pet_post_id < 1 ) {
			return new WP_Error( 'kfvet_bad_pet', __( 'Invalid pet.', 'kennelflow-vet' ) );
		}

		global $wpdb;
		$table = KennelFlow_Vet_Install::lab_results_table();
		if ( ! kennelflow_vet_is_valid_db_identifier( $table ) ) {
			return new WP_Error( 'kennelflow_vet_db_error', __( 'Could not load lab results.', 'kennelflow-vet' ) );
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- EMR `%i`.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE pet_post_id = %d ORDER BY created_gmt DESC, id DESC LIMIT %d',
				$table,
				$pet_post_id,
				$limit
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared

		if ( ! is_array( $rows ) ) {
			return new WP_Error( 'kennelflow_vet_db_error', __( 'Could not load lab results.', 'kennelflow-vet' ) );
		}

		return $rows;
	}
}

// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery
