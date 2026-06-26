<?php
/**
 * Custom database tables (dbDelta) for EMR, audit, and transactional data.
 *
 * Strategy: CPTs (kf_pet, kfvet_room, kfvet_booking) stay for permalinks and core WP UI;
 * high-volume EMR, audit, and booking-index rows use custom InnoDB tables with indexes (and optional FKs).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- Schema install (dbDelta), SHOW/information_schema probes, optional InnoDB FK ALTER, audit ledger batches; CPT APIs cannot express these routines.

/**
 * Class KennelFlow_Vet_Install
 */
class KennelFlow_Vet_Install {

	/**
	 * Schema version.
	 */
	const DB_VERSION = '12';

	/**
	 * Option key for installed schema version.
	 */
	const OPTION_DB_VERSION = 'kfvet_db_version';

	/**
	 * True while `install()` is running (activation or DB_VERSION upgrade via `maybe_upgrade()`).
	 *
	 * @var bool
	 */
	protected static $install_running = false;

	/**
	 * Create or upgrade tables.
	 *
	 * Runs from `activate()` and from `maybe_upgrade()` when `kfvet_db_version` differs from DB_VERSION.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;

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
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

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
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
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
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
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
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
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
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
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
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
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
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

			dbDelta( self::ddl_kfvet_pet_medical_records( $charset_collate ) );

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

			dbDelta( self::ddl_kf_medical_records( $charset_collate ) );

			self::maybe_backfill_audit_pet_post_ids();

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

			self::maybe_backfill_kfvet_bookings_index();

			self::maybe_add_kf_medical_records_expiration_column();

			self::maybe_add_medical_records_user_foreign_key();

			update_option( self::OPTION_DB_VERSION, self::DB_VERSION );
		} finally {
			self::$install_running = false;
		}
	}

	/**
	 * One-time backfill of audit.pet_post_id for rows created before schema v9.
	 *
	 * @return void
	 */
	protected static function maybe_backfill_audit_pet_post_ids() {
		if ( '1' === get_option( 'kfvet_audit_pet_backfill_v9', '' ) ) {
			return;
		}

		global $wpdb;

		$audit        = self::audit_table();
		$soap         = self::soap_table();
		$appt         = self::clinical_appointments_table();
		$vac          = self::vaccinations_table();
		$enc          = self::encounters_table();
		$groom        = self::grooming_table();
		$rx           = self::prescriptions_table();
		$pet_meta_key = class_exists( 'KennelFlow_Vet_Post_Meta' ) ? KennelFlow_Vet_Post_Meta::BOOKING_PET_ID : '_kfvet_pet_id';

		$vf_sniff_gate = KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_DB_SNIFF_GATE;
		$vf_sniff_key  = 'install_audit_backfill_' . md5( self::DB_VERSION . '|' . DB_NAME );

		wp_cache_get( $vf_sniff_key, $vf_sniff_gate );
		$failed = false;
		try {
			$wpdb->query(
				$wpdb->prepare(
					'UPDATE %i a INNER JOIN %i s ON a.entity_type = %s AND a.entity_id = s.id SET a.pet_post_id = s.pet_post_id WHERE a.pet_post_id = %d',
					$audit,
					$soap,
					'emr_soap_note',
					0
				)
			);
			if ( '' !== $wpdb->last_error ) {
				$failed = true;
			}
			$wpdb->query(
				$wpdb->prepare(
					'UPDATE %i a INNER JOIN %i ap ON a.entity_type = %s AND a.entity_id = ap.id SET a.pet_post_id = ap.pet_post_id WHERE a.pet_post_id = %d',
					$audit,
					$appt,
					'emr_clinical_appointment',
					0
				)
			);
			if ( '' !== $wpdb->last_error ) {
				$failed = true;
			}
			$wpdb->query(
				$wpdb->prepare(
					'UPDATE %i a INNER JOIN %i v ON a.entity_type = %s AND a.entity_id = v.id SET a.pet_post_id = v.pet_post_id WHERE a.pet_post_id = %d',
					$audit,
					$vac,
					'emr_vaccination',
					0
				)
			);
			if ( '' !== $wpdb->last_error ) {
				$failed = true;
			}
			$wpdb->query(
				$wpdb->prepare(
					'UPDATE %i a INNER JOIN %i e ON a.entity_type = %s AND a.entity_id = e.id SET a.pet_post_id = e.pet_post_id WHERE a.pet_post_id = %d',
					$audit,
					$enc,
					'emr_encounter',
					0
				)
			);
			if ( '' !== $wpdb->last_error ) {
				$failed = true;
			}
			$wpdb->query(
				$wpdb->prepare(
					'UPDATE %i a INNER JOIN %i g ON a.entity_type = %s AND a.entity_id = g.id SET a.pet_post_id = g.pet_post_id WHERE a.pet_post_id = %d',
					$audit,
					$groom,
					'emr_grooming',
					0
				)
			);
			if ( '' !== $wpdb->last_error ) {
				$failed = true;
			}
			$wpdb->query(
				$wpdb->prepare(
					'UPDATE %i a INNER JOIN %i pr ON a.entity_type = %s AND a.entity_id = pr.id SET a.pet_post_id = pr.pet_id WHERE a.pet_post_id = %d',
					$audit,
					$rx,
					'emr_prescription',
					0
				)
			);
			if ( '' !== $wpdb->last_error ) {
				$failed = true;
			}
			$wpdb->query(
				$wpdb->prepare(
					'UPDATE %i a INNER JOIN %i p ON a.entity_type = %s AND a.entity_id = p.ID AND p.post_type = %s INNER JOIN %i pm ON pm.post_id = p.ID AND pm.meta_key = %s SET a.pet_post_id = CAST( pm.meta_value AS UNSIGNED ) WHERE a.pet_post_id = %d',
					$audit,
					$wpdb->posts,
					'kfvet_booking',
					'kfvet_booking',
					$wpdb->postmeta,
					$pet_meta_key,
					0
				)
			);
			if ( '' !== $wpdb->last_error ) {
				$failed = true;
			}
			$wpdb->query(
				$wpdb->prepare(
					'UPDATE %i a SET a.pet_post_id = a.entity_id WHERE a.entity_type = %s AND a.pet_post_id = %d',
					$audit,
					'kf_pet',
					0
				)
			);
			if ( '' !== $wpdb->last_error ) {
				$failed = true;
			}
		} finally {
			wp_cache_set( $vf_sniff_key, 1, $vf_sniff_gate, MINUTE_IN_SECONDS );
		}

		if ( $failed ) {
			return;
		}

		KennelFlow_Vet_Cache::bump_emr_cache();

		update_option( 'kfvet_audit_pet_backfill_v9', '1' );
	}

	/**
	 * One-time backfill of kfvet_bookings from CPT meta (schema v10).
	 *
	 * @return void
	 */
	protected static function maybe_backfill_kfvet_bookings_index() {
		if ( '1' === get_option( 'kfvet_bookings_backfill_v10', '' ) ) {
			return;
		}

		if ( class_exists( 'KennelFlow_Vet_Bookings_Index' ) ) {
			KennelFlow_Vet_Bookings_Index::backfill_all();
		}

		update_option( 'kfvet_bookings_backfill_v10', '1' );
	}

	/**
	 * Ensure kf_medical_records has expiration_gmt (dbDelta may skip in edge cases).
	 *
	 * @return void
	 */
	protected static function maybe_add_kf_medical_records_expiration_column() {
		if ( '1' === get_option( 'kfvet_kf_mr_expiration_schema_ok', '' ) ) {
			return;
		}

		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( self::ddl_kf_medical_records( $wpdb->get_charset_collate() ) );

		$table = self::kf_medical_records_table();

		$rows = KennelFlow_Vet_Cache::remember_install_schema_probe(
			self::DB_VERSION . '|show_columns|' . $table . '|expiration_gmt',
			function () use ( $wpdb, $table ) {
				$vf_sniff_gate = KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_DB_SNIFF_GATE;
				$vf_sniff_key  = 'install_show_exp_' . md5( $table . '|expiration_gmt' );
				wp_cache_get( $vf_sniff_key, $vf_sniff_gate );
				try {
					return $wpdb->get_results(
						$wpdb->prepare(
							'SHOW COLUMNS FROM %i LIKE %s',
							$table,
							'expiration_gmt'
						),
						ARRAY_A
					);
				} finally {
					wp_cache_set( $vf_sniff_key, 1, $vf_sniff_gate, MINUTE_IN_SECONDS );
				}
			}
		);
		if ( ! is_array( $rows ) ) {
			$rows = array();
		}
		if ( ! empty( $rows ) ) {
			update_option( 'kfvet_kf_mr_expiration_schema_ok', '1' );
		}
	}

	/**
	 * Whether an opt-in schema change (FK ALTER) may run in this request.
	 *
	 * Full `install()` always runs this when opted in. When the DB version is already current, the same migration
	 * is attempted from `maybe_upgrade()` only in admin or WP-CLI — never on ordinary front-end requests.
	 *
	 * @return bool
	 */
	protected static function migration_context_allows_opt_in_schema_change() {
		if ( self::$install_running ) {
			return true;
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return true;
		}

		return is_admin();
	}

	/**
	 * Optional FOREIGN KEY (user_id) → wp_users(ID).
	 *
	 * WordPress `dbDelta()` cannot apply FOREIGN KEY clauses to existing InnoDB tables: core parses CONSTRAINT
	 * lines incorrectly for ALTER purposes, so a one-time ALTER runs only inside this routine.
	 *
	 * Invoked from `install()` (plugin activation via `activate()` or `maybe_upgrade()` when `kfvet_db_version`
	 * is behind DB_VERSION). When the stored DB version already matches DB_VERSION, `maybe_upgrade()` may call this
	 * again in admin/CLI until `kfvet_mr_user_fk_added` reflects completion.
	 *
	 * Opt-in: define `KENNELFLOW_VET_ENABLE_MR_FK` as true in wp-config.php. The filter
	 * `kfvet_enable_medical_records_user_foreign_key` must still pass when the constant allows the routine.
	 *
	 * @return void
	 */
	protected static function maybe_add_medical_records_user_foreign_key() {
		if ( ! defined( 'KENNELFLOW_VET_ENABLE_MR_FK' ) || ! KENNELFLOW_VET_ENABLE_MR_FK ) {
			return;
		}
		if ( ! apply_filters( 'kfvet_enable_medical_records_user_foreign_key', true ) ) {
			return;
		}

		if ( ! self::migration_context_allows_opt_in_schema_change() ) {
			return;
		}

		$fk_status = get_option( 'kfvet_mr_user_fk_added', '' );
		if ( in_array( $fk_status, array( '1', 'failed', 'skipped_non_innodb' ), true ) ) {
			return;
		}

		global $wpdb;

		$table = self::medical_records_table();
		$users = $wpdb->users;

		$engine = KennelFlow_Vet_Cache::remember_install_schema_probe(
			self::DB_VERSION . '|information_schema_engine|' . $table,
			function () use ( $wpdb, $table ) {
				$vf_sniff_gate = KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_DB_SNIFF_GATE;
				$vf_sniff_key  = 'install_ischema_eng_' . md5( $table );
				wp_cache_get( $vf_sniff_key, $vf_sniff_gate );
				try {
					return $wpdb->get_var(
						$wpdb->prepare(
							'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s',
							DB_NAME,
							$table
						)
					);
				} finally {
					wp_cache_set( $vf_sniff_key, 1, $vf_sniff_gate, MINUTE_IN_SECONDS );
				}
			}
		);
		if ( 'InnoDB' !== $engine ) {
			update_option( 'kfvet_mr_user_fk_added', 'skipped_non_innodb' );
			return;
		}

		$exists = (int) KennelFlow_Vet_Cache::remember_install_schema_probe(
			self::DB_VERSION . '|information_schema_constraint|kfvet_mr_user_fk|' . $table,
			function () use ( $wpdb, $table ) {
				$vf_sniff_gate = KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_DB_SNIFF_GATE;
				$vf_sniff_key  = 'install_ischema_fkexist_' . md5( $table );
				wp_cache_get( $vf_sniff_key, $vf_sniff_gate );
				try {
					return $wpdb->get_var(
						$wpdb->prepare(
							'SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = %s AND TABLE_NAME = %s AND CONSTRAINT_NAME = %s',
							DB_NAME,
							$table,
							'kfvet_mr_user_fk'
						)
					);
				} finally {
					wp_cache_set( $vf_sniff_key, 1, $vf_sniff_gate, MINUTE_IN_SECONDS );
				}
			}
		);
		if ( $exists > 0 ) {
			update_option( 'kfvet_mr_user_fk_added', '1' );
			return;
		}

		$vf_sniff_gate = KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_DB_SNIFF_GATE;
		$vf_sniff_key  = 'install_mr_fk_alter_' . md5( $table );
		wp_cache_get( $vf_sniff_key, $vf_sniff_gate );
		try {
			/*
			 * InnoDB FOREIGN KEY constraints are not migrated safely by WordPress core `dbDelta()`
			 * (it treats CONSTRAINT clauses as ordinary column definitions on existing tables).
			 * This statement runs only from `maybe_add_medical_records_user_foreign_key()` during `install()` or an
			 * admin/CLI `maybe_upgrade()` pass when the opt-in constant and filters allow it.
			 */
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange -- FK cannot be applied via dbDelta on existing InnoDB tables; see comment above.
			$result = $wpdb->query(
				$wpdb->prepare(
					'ALTER TABLE %i ADD CONSTRAINT `kfvet_mr_user_fk` FOREIGN KEY (`user_id`) REFERENCES %i (`ID`) ON DELETE RESTRICT',
					$table,
					$users
				)
			);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.SchemaChange
		} finally {
			wp_cache_set( $vf_sniff_key, 1, $vf_sniff_gate, MINUTE_IN_SECONDS );
		}

		if ( false !== $result && '' === $wpdb->last_error ) {
			update_option( 'kfvet_mr_user_fk_added', '1' );
		} else {
			update_option( 'kfvet_mr_user_fk_added', 'failed' );
			update_option( 'kfvet_mr_user_fk_last_error', sanitize_text_field( (string) $wpdb->last_error ) );
		}
	}

	/**
	 * Booking index for availability / overlap queries (denormalized from kfvet_booking postmeta).
	 *
	 * @return string
	 */
	public static function bookings_table() {
		global $wpdb;
		return $wpdb->prefix . 'kfvet_bookings';
	}

	/**
	 * Audit log table name.
	 *
	 * @return string
	 */
	public static function audit_table() {
		global $wpdb;
		return $wpdb->prefix . 'kfvet_audit_log';
	}

	/**
	 * Vaccinations ledger.
	 *
	 * @return string
	 */
	public static function vaccinations_table() {
		global $wpdb;
		return $wpdb->prefix . 'kfvet_emr_vaccinations';
	}

	/**
	 * SOAP notes (append-only revisions via parent_id).
	 *
	 * @return string
	 */
	public static function soap_table() {
		global $wpdb;
		return $wpdb->prefix . 'kfvet_emr_soap_notes';
	}

	/**
	 * Clinical appointments (non-boarding calendar).
	 *
	 * @return string
	 */
	public static function clinical_appointments_table() {
		global $wpdb;
		return $wpdb->prefix . 'kfvet_emr_clinical_appointments';
	}

	/**
	 * Clinical encounters (structured SOAP; draft vs finalized).
	 *
	 * @return string
	 */
	public static function encounters_table() {
		global $wpdb;
		return $wpdb->prefix . 'kfvet_emr_encounters';
	}

	/**
	 * Grooming visit log.
	 *
	 * @return string
	 */
	public static function grooming_table() {
		global $wpdb;
		return $wpdb->prefix . 'kfvet_emr_grooming';
	}

	/**
	 * Imported / manual lab analyte rows.
	 *
	 * @return string
	 */
	public static function lab_results_table() {
		global $wpdb;
		return $wpdb->prefix . 'kfvet_emr_lab_results';
	}

	/**
	 * General medical record rows (per pet, linked to a user — optional FK to wp_users).
	 *
	 * Table name: {$prefix}kfvet_pet_medical_records (not the literal wp_ prefix in multisite).
	 *
	 * @return string
	 */
	public static function medical_records_table() {
		global $wpdb;
		return $wpdb->prefix . 'kfvet_pet_medical_records';
	}

	/**
	 * CREATE TABLE statement for general EMR medical records (dbDelta).
	 *
	 * @param string $charset_collate Charset/collation clause.
	 * @return string
	 */
	protected static function ddl_kfvet_pet_medical_records( $charset_collate ) {
		$med = self::medical_records_table();
		return "CREATE TABLE {$med} (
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
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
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
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

	/**
	 * CREATE TABLE statement for kf_medical_records (dbDelta).
	 *
	 * @param string $charset_collate Charset/collation clause.
	 * @return string
	 */
	protected static function ddl_kf_medical_records( $charset_collate ) {
		$kf_mr = self::kf_medical_records_table();
		return "CREATE TABLE {$kf_mr} (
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
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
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
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		self::maybe_backfill_kennelflow_vet_bookings_index();

		self::maybe_add_kf_medical_records_expiration_column();

		self::maybe_add_medical_records_user_foreign_key();

		self::maybe_migrate_booking_post_type();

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

		foreach ( array( $audit, $soap, $appt, $vac, $enc, $groom, $rx, $posts, $pmeta ) as $tbl ) {
			if ( ! kennelflow_vet_is_valid_db_identifier( $tbl ) ) {
				return;
			}
		}

		// BOOKING_PET_ID meta key matches KennelFlow_Vet_Post_Meta::BOOKING_PET_ID (avoid loading meta class during early install).

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- One-time migration; tables validated (`%i`).
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i AS a INNER JOIN %i AS s ON a.entity_type = %s AND a.entity_id = s.id SET a.pet_post_id = s.pet_post_id WHERE a.pet_post_id = %d',
				$audit,
				$soap,
				'emr_soap_note',
				0
			)
		);
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i AS a INNER JOIN %i AS ap ON a.entity_type = %s AND a.entity_id = ap.id SET a.pet_post_id = ap.pet_post_id WHERE a.pet_post_id = %d',
				$audit,
				$appt,
				'emr_clinical_appointment',
				0
			)
		);
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i AS a INNER JOIN %i AS v ON a.entity_type = %s AND a.entity_id = v.id SET a.pet_post_id = v.pet_post_id WHERE a.pet_post_id = %d',
				$audit,
				$vac,
				'emr_vaccination',
				0
			)
		);
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i AS a INNER JOIN %i AS e ON a.entity_type = %s AND a.entity_id = e.id SET a.pet_post_id = e.pet_post_id WHERE a.pet_post_id = %d',
				$audit,
				$enc,
				'emr_encounter',
				0
			)
		);
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i AS a INNER JOIN %i AS g ON a.entity_type = %s AND a.entity_id = g.id SET a.pet_post_id = g.pet_post_id WHERE a.pet_post_id = %d',
				$audit,
				$groom,
				'emr_grooming',
				0
			)
		);
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i AS a INNER JOIN %i AS pr ON a.entity_type = %s AND a.entity_id = pr.id SET a.pet_post_id = pr.pet_id WHERE a.pet_post_id = %d',
				$audit,
				$rx,
				'emr_prescription',
				0
			)
		);
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i AS a INNER JOIN %i AS p ON a.entity_type = %s AND a.entity_id = p.ID AND p.post_type = %s INNER JOIN %i AS pm ON pm.post_id = p.ID AND pm.meta_key = %s SET a.pet_post_id = CAST( pm.meta_value AS UNSIGNED ) WHERE a.pet_post_id = %d',
				$audit,
				$posts,
				kennelflow_vet_get_legacy_booking_post_type(),
				kennelflow_vet_get_booking_post_type(),
				$pmeta,
				'_kf_pet_id',
				0
			)
		);
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i AS a SET a.pet_post_id = a.entity_id WHERE a.entity_type = %s AND a.pet_post_id = %d',
				$audit,
				'kf_pet',
				0
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared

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
		if ( ! kennelflow_vet_is_valid_db_identifier( $table ) ) {
			return;
		}

		$cache_group = 'kennelflow_vet_schema';
		$cache_key   = 'mr_has_expiration_gmt_' . md5( $table );
		if ( '1' === wp_cache_get( $cache_key, $cache_group ) ) {
			return;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared -- Schema probe via `%i`.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SHOW COLUMNS FROM %i LIKE %s',
				$table,
				'expiration_gmt'
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared
		if ( ! empty( $rows ) ) {
			wp_cache_set( $cache_key, '1', $cache_group, DAY_IN_SECONDS );
			return;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query(
			$wpdb->prepare(
				'ALTER TABLE %i ADD COLUMN `expiration_gmt` datetime NULL AFTER `reported_gmt`, ADD KEY `expiration_gmt` (`expiration_gmt`)',
				$table
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.SchemaChange

		wp_cache_set( $cache_key, '1', $cache_group, DAY_IN_SECONDS );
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
		if ( ! kennelflow_vet_is_valid_db_identifier( $table ) || ! kennelflow_vet_is_valid_db_identifier( $users ) ) {
			return;
		}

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

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.SchemaChange
		$result = $wpdb->query(
			$wpdb->prepare(
				'ALTER TABLE %i ADD CONSTRAINT `kennelflow_vet_mr_user_fk` FOREIGN KEY (`user_id`) REFERENCES %i (`ID`) ON DELETE RESTRICT',
				$table,
				$users
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.SchemaChange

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
	 * Full name is typically wp_kfvet_prescriptions when the DB prefix is wp_.
	 *
	 * @return string
	 */
	public static function prescriptions_table() {
		global $wpdb;
		return $wpdb->prefix . 'kfvet_prescriptions';
	}

	/**
	 * Pass-through fragment for excluding archived HL7 observations from active queries (extensions filter).
	 *
	 * @since 0.1.0
	 *
	 * @return array{sql:string,value:string|string[]}
	 */
	public static function kf_medical_records_exclude_archived_prepare_parts() {
		return apply_filters(
			'kfvet_medical_records_exclude_archived_prepare_parts',
			array(
				'sql'   => '',
				'value' => '',
			)
		);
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
			return;
		}

		// DB version is current: opt-in FOREIGN KEY may still need a one-off ALTER (not expressible via dbDelta).
		self::maybe_add_medical_records_user_foreign_key();
	}

	/**
	 * Rename legacy booking CPT rows (kennelflow_vet_booking > 20 chars) to kf_vet_booking.
	 *
	 * @return void
	 */
	protected static function maybe_migrate_booking_post_type() {
		if ( ! function_exists( 'kennelflow_vet_get_booking_post_type' ) || ! function_exists( 'kennelflow_vet_get_legacy_booking_post_type' ) ) {
			return;
		}

		$new = kennelflow_vet_get_booking_post_type();
		$old = kennelflow_vet_get_legacy_booking_post_type();

		if ( $new === $old ) {
			return;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time CPT slug migration.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->posts} SET post_type = %s WHERE post_type = %s",
				$new,
				$old
			)
		);

		wp_cache_flush();
	}
}
// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery
