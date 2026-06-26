<?php
/**
 * Fired when the plugin is deleted from the WordPress admin.
 *
 * Removes all plugin options. Custom tables and clinical data are only dropped
 * when the site owner has explicitly opted in via the "Delete all data on uninstall"
 * setting, preserving patient records by default.
 *
 * Drops custom EMR/booking-index tables owned by KennelFlow_Vet_Install ({@see includes/class-kennelflow-vet-install.php})
 * and removes plugin options/transients for this prefix. CPTs, posts, taxonomy, and uploads are not deleted
 * so shared KennelFlow data can remain coherent if Core/other add-ons stay installed.
 *
 * @package KennelFlow_Vet
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// ---------------------------------------------------------------------------
// Always: remove plugin option keys (no clinical data, just config/flags).
// ---------------------------------------------------------------------------
$kennelflow_vet_options = array(
	'kennelflow_vet_db_version',
	'kennelflow_vet_openai_api_key',        // legacy — removed from UI since WP AI Client migration.
	'kennelflow_vet_audit_pet_backfill_v9',
	'kennelflow_vet_bookings_backfill_v10',
	'kennelflow_vet_mr_user_fk_added',
	'kennelflow_vet_mr_user_fk_last_error',
	'kennelflow_vet_lab_integration_actor_user_id',
	'kennelflow_vet_uninstall_delete_data',
);

foreach ( $kennelflow_vet_options as $kennelflow_vet_option ) {
	delete_option( $kennelflow_vet_option );
}

// Remove any per-provider lab webhook secrets stored as individual options.
global $wpdb;
$kennelflow_vet_lab_secrets = $wpdb->get_col(
	"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'kennelflow\_vet\_lab\_webhook\_%'"
);
if ( is_array( $kennelflow_vet_lab_secrets ) ) {
	foreach ( $kennelflow_vet_lab_secrets as $kennelflow_vet_secret_key ) {
		delete_option( $kennelflow_vet_secret_key );
	}
}

// ---------------------------------------------------------------------------
// Opt-in: drop custom database tables only if the site owner requested it.
// Clinical data (vaccinations, SOAP notes, encounters, lab results, etc.) is
// irreversible once deleted — require explicit consent.
// ---------------------------------------------------------------------------
if ( get_option( 'kennelflow_vet_uninstall_delete_data' ) ) {
	$kennelflow_vet_tables = array(
		$wpdb->prefix . 'kennelflow_vet_audit_log',
		$wpdb->prefix . 'kennelflow_vet_emr_vaccinations',
		$wpdb->prefix . 'kennelflow_vet_emr_soap_notes',
		$wpdb->prefix . 'kennelflow_vet_emr_clinical_appointments',
		$wpdb->prefix . 'kennelflow_vet_emr_encounters',
		$wpdb->prefix . 'kennelflow_vet_emr_grooming',
		$wpdb->prefix . 'kennelflow_vet_emr_lab_results',
		$wpdb->prefix . 'ltkf_pet_medical_records',
		$wpdb->prefix . 'kf_medical_records',
		$wpdb->prefix . 'ltkf_prescriptions',
		$wpdb->prefix . 'kennelflow_vet_bookings',
	);

	foreach ( $kennelflow_vet_tables as $kennelflow_vet_table ) {
		$wpdb->query( "DROP TABLE IF EXISTS `" . esc_sql( $kennelflow_vet_table ) . "`" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table names are hard-coded constants, not user input.
	}
}
