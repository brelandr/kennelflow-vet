<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * Drops custom EMR/booking-index tables owned by KennelFlow_Vet_Install ({@see includes/class-kennelflow-vet-install.php})
 * and removes plugin options/transients for this prefix. CPTs, posts, taxonomy, and uploads are not deleted
 * so shared KennelFlow data can remain coherent if Core/other add-ons stay installed.
 *
 * @package KennelFlow_Vet
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall has no wpdb wrapper for DROP TABLE / blog iteration; intentional teardown.

/**
 * Uninstall routines for one site/blog (drops tables + Vet options/transients).
 *
 * @global wpdb $wpdb WordPress DB abstraction object.
 *
 * @return void
 */
function kfvet_uninstall_for_site() {
	global $wpdb;

	$tables = array(
		$wpdb->prefix . 'kfvet_bookings',
		$wpdb->prefix . 'kfvet_audit_log',
		$wpdb->prefix . 'kfvet_emr_vaccinations',
		$wpdb->prefix . 'kfvet_emr_soap_notes',
		$wpdb->prefix . 'kfvet_emr_clinical_appointments',
		$wpdb->prefix . 'kfvet_emr_encounters',
		$wpdb->prefix . 'kfvet_emr_grooming',
		$wpdb->prefix . 'kfvet_emr_lab_results',
		$wpdb->prefix . 'kfvet_pet_medical_records',
		$wpdb->prefix . 'kfvet_prescriptions',
		$wpdb->prefix . 'kf_medical_records',
	);

	/*
	 * Optional InnoDB FK on kfvet_pet_medical_records (user → wp_users) is cleared when tables drop.
	 * Turning checks off avoids edge cases across MySQL variants.
	 */
	$wpdb->query( 'SET foreign_key_checks = 0' );
	foreach ( $tables as $table ) {
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- DROP %i validates identifier.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) );
	}
	$wpdb->query( 'SET foreign_key_checks = 1' );

	foreach (
		array(
			'kfvet_db_version',
			'kfvet_audit_pet_backfill_v9',
			'kfvet_bookings_backfill_v10',
			'kfvet_kf_mr_expiration_schema_ok',
			'kfvet_mr_user_fk_added',
			'kfvet_mr_user_fk_last_error',
			'kfvet_query_cache_bust',
			'kfvet_locations_list_bust',
			'kfvet_emr_query_cache_bust',
			'kfvet_facility_settings_rest_bust',
			'kfvet_facility_settings',
		) as $option
	) {
		delete_option( $option );
	}

	delete_transient( 'kfvet_timezone_identifiers_v1' );
	delete_transient( 'kennelflow_vet_audit_distinct_entity_types' );
	delete_transient( 'kennelflow_vet_clinical_provider_dropdown_ids' );
	delete_transient( 'kennelflow_vet_pet_owner_dropdown_ids' );

	/*
	 * Ephemeral REST / admin flashes (patterns include wildcard users for lab/manual errors).
	 */
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options}
			WHERE option_name LIKE %s
			OR option_name LIKE %s
			OR option_name LIKE %s
			OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_kfvet_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_kfvet_' ) . '%',
			$wpdb->esc_like( '_transient_kennelflow_vet_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_kennelflow_vet_' ) . '%'
		)
	);
}

if ( is_multisite() ) {
	global $wpdb;
	foreach ( $wpdb->get_col( "SELECT blog_id FROM {$wpdb->blogs}" ) as $kfvet_blog_id ) {
		switch_to_blog( (int) $kfvet_blog_id );
		kfvet_uninstall_for_site();
		restore_current_blog();
	}
} else {
	kfvet_uninstall_for_site();
}

// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
