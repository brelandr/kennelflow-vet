<?php
/**
 * Custom database tables (dbDelta) for EMR, audit, and transactional data.
 *
 * Strategy: CPTs (kf_pet, kennelflow_vet_room, kennelflow_vet_booking) stay for permalinks and core WP UI;
 * high-volume EMR, audit, and booking-index rows use custom InnoDB tables with indexes (and optional FKs).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Install
 */
class KennelFlow_Vet_Install {

	/**
	 * Schema version.
	 */
	const DB_VERSION = '11';

	/**
	 * Option key for installed schema version.
	 */
	const OPTION_DB_VERSION = 'kennelflow_vet_db_version';

	/**
	 * Create or upgrade tables.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();

		$audit = self::audit_table();
		$sql   = "CREATE TABLE {$audit} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			entity_type varchar(32) NOT NULL,
			entity_id bigint(20) unsigned NOT NULL,
			pet_post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned NOT NULL,
			action varchar(32) NOT NULL,
			old_value longtext NULL,
			new_value longtext NULL,
			created_gmt datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY entity (entity_type, entity_id),
			KEY pet_post_id (pet_post_id),
			KEY created_gmt (created_gmt),
			KEY user_id (user_id)
		) {$charset_collate};";
		dbDelta( $sql );

		self::maybe_backfill_audit_pet_post_ids();

		$vac = self::vaccinations_table();
		$sql = "CREATE TABLE {$vac} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			pet_post_id bigint(20) unsigned NOT NULL,
			vaccine_name varchar(191) NOT NULL,
			administered_gmt datetime NOT NULL,
			expires_gmt datetime NULL,
			lot_number varchar(64) NULL,
			created_by bigint(20) unsigned NOT NULL,
			created_gmt datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY pet (pet_post_id),
			KEY administered (administered_gmt)
		) {$charset_collate};";
		dbDelta( $sql );

		$soap = self::soap_table();
		$sql  = "CREATE TABLE {$soap} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			pet_post_id bigint(20) unsigned NOT NULL,
			encounter_id bigint(20) unsigned NULL,
			author_id bigint(20) unsigned NOT NULL,
			body longtext NOT NULL,
			parent_id bigint(20) unsigned NULL,
			created_gmt datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY pet (pet_post_id),
			KEY encounter (encounter_id),
			KEY parent (parent_id),
			KEY created (created_gmt)
		) {$charset_collate};";
		dbDelta( $sql );

		$appt = self::clinical_appointments_table();
		$sql  = "CREATE TABLE {$appt} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			pet_post_id bigint(20) unsigned NOT NULL,
			start_gmt datetime NOT NULL,
			end_gmt datetime NOT NULL,
			status varchar(32) NOT NULL,
			notes text NULL,
			provider_user_id bigint(20) unsigned NULL,
			exam_room_id bigint(20) unsigned NULL,
			created_by bigint(20) unsigned NOT NULL,
			created_gmt datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY pet_time (pet_post_id, start_gmt),
			KEY status (status),
			KEY provider_time (provider_user_id, start_gmt),
			KEY exam_room_time (exam_room_id, start_gmt)
		) {$charset_collate};";
		dbDelta( $sql );

		$enc = self::encounters_table();
		$sql = "CREATE TABLE {$enc} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			pet_post_id bigint(20) unsigned NOT NULL,
			encounter_gmt datetime NOT NULL,
			status varchar(20) NOT NULL,
			subjective longtext NULL,
			objective longtext NULL,
			assessment longtext NULL,
			plan longtext NULL,
			created_by bigint(20) unsigned NOT NULL,
			created_gmt datetime NOT NULL,
			finalized_gmt datetime NULL,
			finalized_by bigint(20) unsigned NULL,
			PRIMARY KEY  (id),
			KEY pet_time (pet_post_id, encounter_gmt),
			KEY status (status)
		) {$charset_collate};";
		dbDelta( $sql );

		$gr  = self::grooming_table();
		$sql = "CREATE TABLE {$gr} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			pet_post_id bigint(20) unsigned NOT NULL,
			performed_gmt datetime NOT NULL,
			notes longtext NOT NULL,
			created_by bigint(20) unsigned NOT NULL,
			created_gmt datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY pet_time (pet_post_id, performed_gmt)
		) {$charset_collate};";
		dbDelta( $sql );

		$lab = self::lab_results_table();
		$sql = "CREATE TABLE {$lab} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			pet_post_id bigint(20) unsigned NOT NULL,
			format_slug varchar(32) NOT NULL,
			analyte_name varchar(191) NOT NULL,
			analyte_code varchar(64) NULL,
			value_text varchar(255) NULL,
			unit varchar(64) NULL,
			reference_text varchar(255) NULL,
			flag varchar(16) NULL,
			collected_gmt datetime NULL,
			reported_gmt datetime NULL,
			raw_json longtext NULL,
			created_by bigint(20) unsigned NOT NULL,
			created_gmt datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY pet_time (pet_post_id, created_gmt),
			KEY format (format_slug)
		) {$charset_collate};";
		dbDelta( $sql );

		$med = self::medical_records_table();
		$sql = "CREATE TABLE {$med} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			pet_post_id bigint(20) unsigned NOT NULL,
			user_id bigint(20) unsigned NOT NULL,
			record_type varchar(32) NOT NULL,
			title varchar(191) NULL,
			content longtext NULL,
			meta_json longtext NULL,
			created_gmt datetime NOT NULL,
			updated_gmt datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY pet_post (pet_post_id),
			KEY user_id (user_id),
			KEY record_type (record_type),
			KEY created (created_gmt)
		) {$charset_collate};";
		dbDelta( $sql );

		$rx  = self::prescriptions_table();
		$sql = "CREATE TABLE {$rx} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			pet_id bigint(20) unsigned NOT NULL,
			drug_name varchar(191) NOT NULL,
			dosage varchar(255) NOT NULL DEFAULT '',
			instructions text NULL,
			refills_allowed smallint unsigned NOT NULL DEFAULT 0,
			vet_user_id bigint(20) unsigned NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'active',
			created_gmt datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY pet_status (pet_id, status),
			KEY vet (vet_user_id)
		) {$charset_collate};";
		dbDelta( $sql );

		$kf_mr = self::kf_medical_records_table();
		$sql   = "CREATE TABLE {$kf_mr} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			pet_post_id bigint(20) unsigned NOT NULL,
			pid_primary_id varchar(191) NOT NULL DEFAULT '',
			hl7_message_type varchar(64) NOT NULL DEFAULT '',
			hl7_control_id varchar(191) NOT NULL DEFAULT '',
			obx_set_id varchar(16) NOT NULL DEFAULT '',
			obx_sequence smallint unsigned NOT NULL DEFAULT 0,
			analyte_code varchar(64) NULL,
			analyte_name varchar(191) NOT NULL DEFAULT '',
			value_text varchar(255) NULL,
			unit varchar(64) NULL,
			reference_text varchar(255) NULL,
			flag varchar(16) NULL,
			collected_gmt datetime NULL,
			reported_gmt datetime NULL,
			expiration_gmt datetime NULL,
			meta_json longtext NULL,
			created_gmt datetime NOT NULL,
			created_by bigint(20) unsigned NOT NULL,
			PRIMARY KEY  (id),
			KEY pet_post (pet_post_id),
			KEY pid (pid_primary_id),
			KEY hl7_control (hl7_control_id),
			KEY created (created_gmt),
			KEY expiration_gmt (expiration_gmt)
		) {$charset_collate};";
		dbDelta( $sql );

		$bookings = self::bookings_table();
		$sql      = "CREATE TABLE {$bookings} (
			booking_id bigint(20) unsigned NOT NULL,
			room_id bigint(20) unsigned NOT NULL DEFAULT 0,
			pet_post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			start_time datetime NOT NULL,
			end_time datetime NOT NULL,
			status varchar(32) NOT NULL DEFAULT '',
			kind varchar(32) NOT NULL DEFAULT '',
			PRIMARY KEY  (booking_id),
			KEY room_time (room_id, start_time, end_time),
			KEY pet_time (pet_post_id, start_time, end_time),
			KEY status_kind (status, kind)
		) {$charset_collate};";
		dbDelta( $sql );

		self::maybe_backfill_kennelflow_vet_bookings_index();

		self::maybe_add_kf_medical_records_expiration_column();

		self::maybe_add_medical_records_user_foreign_key();

		update_option( self::OPTION_DB_VERSION, self::DB_VERSION );
	}

	/**
	 * One-time backfill of audit.pet_post_id for rows created before schema v9.
	 *
	 * @return void
	 */
	protected static function maybe_backfill_audit_pet_post_ids() {
		if ( '1' === get_option( 'kennelflow_vet_audit_pet_backfill_v9', '' ) ) {
			return;
		}

		global $wpdb;

		$audit = self::audit_table();
		$soap  = self::soap_table();
		$appt  = self::clinical_appointments_table();
		$vac   = self::vaccinations_table();
		$enc   = self::encounters_table();
		$groom = self::grooming_table();
		$rx    = self::prescriptions_table();
		$posts = $wpdb->posts;
		$pmeta = $wpdb->postmeta;
		// BOOKING_PET_ID meta key matches KennelFlow_Vet_Post_Meta::BOOKING_PET_ID (avoid loading meta class during early install).

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i a INNER JOIN %i s ON a.entity_type = %s AND a.entity_id = s.id SET a.pet_post_id = s.pet_post_id WHERE a.pet_post_id = 0',
				$audit,
				$soap,
				'emr_soap_note'
			)
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i a INNER JOIN %i ap ON a.entity_type = %s AND a.entity_id = ap.id SET a.pet_post_id = ap.pet_post_id WHERE a.pet_post_id = 0',
				$audit,
				$appt,
				'emr_clinical_appointment'
			)
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i a INNER JOIN %i v ON a.entity_type = %s AND a.entity_id = v.id SET a.pet_post_id = v.pet_post_id WHERE a.pet_post_id = 0',
				$audit,
				$vac,
				'emr_vaccination'
			)
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i a INNER JOIN %i e ON a.entity_type = %s AND a.entity_id = e.id SET a.pet_post_id = e.pet_post_id WHERE a.pet_post_id = 0',
				$audit,
				$enc,
				'emr_encounter'
			)
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i a INNER JOIN %i g ON a.entity_type = %s AND a.entity_id = g.id SET a.pet_post_id = g.pet_post_id WHERE a.pet_post_id = 0',
				$audit,
				$groom,
				'emr_grooming'
			)
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i a INNER JOIN %i pr ON a.entity_type = %s AND a.entity_id = pr.id SET a.pet_post_id = pr.pet_id WHERE a.pet_post_id = 0',
				$audit,
				$rx,
				'emr_prescription'
			)
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i a INNER JOIN %i p ON a.entity_type = %s AND a.entity_id = p.ID AND p.post_type = %s INNER JOIN %i pm ON pm.post_id = p.ID AND pm.meta_key = %s SET a.pet_post_id = CAST( pm.meta_value AS UNSIGNED ) WHERE a.pet_post_id = 0',
				$audit,
				$posts,
				'kennelflow_vet_booking',
				'kennelflow_vet_booking',
				$pmeta,
				'_kf_pet_id'
			)
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i a SET a.pet_post_id = a.entity_id WHERE a.entity_type = %s AND a.pet_post_id = 0',
				$audit,
				'kf_pet'
			)
		);

		update_option( 'kennelflow_vet_audit_pet_backfill_v9', '1' );
	}

	/**
	 * One-time backfill of kennelflow_vet_bookings from CPT meta (schema v10).
	 *
	 * @return void
	 */
	protected static function maybe_backfill_kennelflow_vet_bookings_index() {
		if ( '1' === get_option( 'kennelflow_vet_bookings_backfill_v10', '' ) ) {
			return;
		}

		if ( class_exists( 'KennelFlow_Vet_Bookings_Index' ) ) {
			KennelFlow_Vet_Bookings_Index::backfill_all();
		}

		update_option( 'kennelflow_vet_bookings_backfill_v10', '1' );
	}

	/**
	 * Ensure kf_medical_records has expiration_gmt (dbDelta may skip in edge cases).
	 *
	 * @return void
	 */
	protected static function maybe_add_kf_medical_records_expiration_column() {
		global $wpdb;

		$table = self::kf_medical_records_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $table, 'expiration_gmt' ),
			ARRAY_A
		);
		if ( ! empty( $rows ) ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				'ALTER TABLE %i ADD COLUMN `expiration_gmt` datetime NULL AFTER `reported_gmt`, ADD KEY `expiration_gmt` (`expiration_gmt`)',
				$table
			)
		);
	}

	/**
	 * Optional FOREIGN KEY (user_id) → wp_users(ID). dbDelta does not create FKs; run ALTER on InnoDB.
	 *
	 * Disable with add_filter( 'kennelflow_vet_enable_medical_records_user_foreign_key', '__return_false' );
	 *
	 * @return void
	 */
	protected static function maybe_add_medical_records_user_foreign_key() {
		if ( ! apply_filters( 'kennelflow_vet_enable_medical_records_user_foreign_key', true ) ) {
			return;
		}
		$fk_status = get_option( 'kennelflow_vet_mr_user_fk_added', '' );
		if ( in_array( $fk_status, array( '1', 'failed', 'skipped_non_innodb' ), true ) ) {
			return;
		}

		global $wpdb;

		$table = self::medical_records_table();
		$users = $wpdb->users;

		$engine = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s',
				DB_NAME,
				$table
			)
		);
		if ( 'InnoDB' !== $engine ) {
			update_option( 'kennelflow_vet_mr_user_fk_added', 'skipped_non_innodb' );
			return;
		}

		$exists = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = %s AND TABLE_NAME = %s AND CONSTRAINT_NAME = %s',
				DB_NAME,
				$table,
				'kennelflow_vet_mr_user_fk'
			)
		);
		if ( $exists > 0 ) {
			update_option( 'kennelflow_vet_mr_user_fk_added', '1' );
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->query(
			$wpdb->prepare(
				'ALTER TABLE %i ADD CONSTRAINT `kennelflow_vet_mr_user_fk` FOREIGN KEY (`user_id`) REFERENCES %i (`ID`) ON DELETE RESTRICT',
				$table,
				$users
			)
		);

		if ( false !== $result && '' === $wpdb->last_error ) {
			update_option( 'kennelflow_vet_mr_user_fk_added', '1' );
		} else {
			update_option( 'kennelflow_vet_mr_user_fk_added', 'failed' );
			update_option( 'kennelflow_vet_mr_user_fk_last_error', sanitize_text_field( (string) $wpdb->last_error ) );
		}
	}

	/**
	 * Booking index for availability / overlap queries (denormalized from kennelflow_vet_booking postmeta).
	 *
	 * @return string
	 */
	public static function bookings_table() {
		global $wpdb;
		return $wpdb->prefix . 'kennelflow_vet_bookings';
	}

	/**
	 * Audit log table name.
	 *
	 * @return string
	 */
	public static function audit_table() {
		global $wpdb;
		return $wpdb->prefix . 'kennelflow_vet_audit_log';
	}

	/**
	 * Vaccinations ledger.
	 *
	 * @return string
	 */
	public static function vaccinations_table() {
		global $wpdb;
		return $wpdb->prefix . 'kennelflow_vet_emr_vaccinations';
	}

	/**
	 * SOAP notes (append-only revisions via parent_id).
	 *
	 * @return string
	 */
	public static function soap_table() {
		global $wpdb;
		return $wpdb->prefix . 'kennelflow_vet_emr_soap_notes';
	}

	/**
	 * Clinical appointments (non-boarding calendar).
	 *
	 * @return string
	 */
	public static function clinical_appointments_table() {
		global $wpdb;
		return $wpdb->prefix . 'kennelflow_vet_emr_clinical_appointments';
	}

	/**
	 * Clinical encounters (structured SOAP; draft vs finalized).
	 *
	 * @return string
	 */
	public static function encounters_table() {
		global $wpdb;
		return $wpdb->prefix . 'kennelflow_vet_emr_encounters';
	}

	/**
	 * Grooming visit log.
	 *
	 * @return string
	 */
	public static function grooming_table() {
		global $wpdb;
		return $wpdb->prefix . 'kennelflow_vet_emr_grooming';
	}

	/**
	 * Imported / manual lab analyte rows.
	 *
	 * @return string
	 */
	public static function lab_results_table() {
		global $wpdb;
		return $wpdb->prefix . 'kennelflow_vet_emr_lab_results';
	}

	/**
	 * General medical record rows (per pet, linked to a user — optional FK to wp_users).
	 *
	 * Table name: {$prefix}kf_pet_medical_records (not the literal wp_ prefix in multisite).
	 *
	 * @return string
	 */
	public static function medical_records_table() {
		global $wpdb;
		return $wpdb->prefix . 'ltkf_pet_medical_records';
	}

	/**
	 * KennelFlow-aligned HL7 / lab observation rows (IDEXX, Zoetis, etc.).
	 *
	 * Full name is typically wp_kf_medical_records when the DB prefix is wp_.
	 *
	 * @return string
	 */
	public static function kf_medical_records_table() {
		global $wpdb;
		return $wpdb->prefix . 'kf_medical_records';
	}

	/**
	 * Prescriptions (Rx) ledger per pet.
	 *
	 * Table name is typically wp_kf_prescriptions when the DB prefix is wp_.
	 *
	 * @return string
	 */
	public static function prescriptions_table() {
		global $wpdb;
		return $wpdb->prefix . 'ltkf_prescriptions';
	}

	/**
	 * Pass-through for KennelFlow: append to SELECT queries so archived (retention) rows stay in Data Vault only.
	 *
	 * @since 0.1.0
	 *
	 * @return array{sql:string,value:string|string[]} See ltkf_medical_records_where_not_archived_for_prepare().
	 */
	public static function kf_medical_records_exclude_archived_prepare_parts() {
		if ( ! function_exists( 'ltkf_medical_records_where_not_archived_for_prepare' ) ) {
			return array(
				'sql'   => '',
				'value' => '',
			);
		}

		return ltkf_medical_records_where_not_archived_for_prepare();
	}

	/**
	 * Upgrade if needed.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		$v = get_option( self::OPTION_DB_VERSION, '' );
		if ( self::DB_VERSION !== $v ) {
			self::install();
		}
	}
}
