<?php
/**
 * CSV migration: map columns → owners (by email), pets, optional medical record rows.
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Migration_Runner
 */
class KennelFlow_Vet_Migration_Runner {

	/**
	 * Canonical target keys for column mapping.
	 */
	const TARGET_SKIP = '';

	const TARGET_OWNER_EMAIL = 'owner_email';

	const TARGET_OWNER_FIRST = 'owner_first_name';

	const TARGET_OWNER_LAST = 'owner_last_name';

	const TARGET_OWNER_PHONE = 'owner_phone';

	const TARGET_PET_NAME = 'pet_name';

	const TARGET_PET_SPECIES = 'pet_species';

	const TARGET_PET_NOTES = 'pet_notes';

	const TARGET_MEDICAL_NOTE = 'medical_note';

	const TARGET_EXTERNAL_PET_ID = 'external_pet_id';

	/**
	 * Target labels for admin UI.
	 *
	 * @return array<string, string>
	 */
	public static function target_labels() {
		return array(
			self::TARGET_SKIP            => __( '— Skip column —', 'kennelflow-vet' ),
			self::TARGET_OWNER_EMAIL     => __( 'Owner email (match or create user)', 'kennelflow-vet' ),
			self::TARGET_OWNER_FIRST     => __( 'Owner first name', 'kennelflow-vet' ),
			self::TARGET_OWNER_LAST      => __( 'Owner last name', 'kennelflow-vet' ),
			self::TARGET_OWNER_PHONE     => __( 'Owner phone', 'kennelflow-vet' ),
			self::TARGET_PET_NAME        => __( 'Pet name (required)', 'kennelflow-vet' ),
			self::TARGET_PET_SPECIES     => __( 'Pet species / type', 'kennelflow-vet' ),
			self::TARGET_PET_NOTES       => __( 'Pet profile notes', 'kennelflow-vet' ),
			self::TARGET_MEDICAL_NOTE    => __( 'Medical / history note (creates record)', 'kennelflow-vet' ),
			self::TARGET_EXTERNAL_PET_ID => __( 'External pet ID (dedupe)', 'kennelflow-vet' ),
		);
	}

	/**
	 * Run migration.
	 *
	 * @param array[] $rows    List of associative rows (header => value).
	 * @param array   $mapping Maps CSV header labels to canonical target keys.
	 * @param array   $options Optional. Supports dry_run (bool).
	 * @return array|WP_Error Stats array.
	 */
	public static function run( $rows, $mapping, $options = array() ) {
		if ( ! is_array( $rows ) || ! is_array( $mapping ) ) {
			return new WP_Error( 'kennelflow_vet_mig_args', __( 'Invalid migration data.', 'kennelflow-vet' ) );
		}

		$defaults = array(
			'dry_run' => false,
		);
		$opts     = wp_parse_args( $options, $defaults );
		$dry      = ! empty( $opts['dry_run'] );

		$inv = self::validate_mapping( $mapping );
		if ( is_wp_error( $inv ) ) {
			return $inv;
		}

		$stats = array(
			'rows_total'       => count( $rows ),
			'rows_processed'   => 0,
			'owners_matched'   => 0,
			'owners_created'   => 0,
			'pets_created'     => 0,
			'pets_skipped_dup' => 0,
			'medical_created'  => 0,
			'errors'           => array(),
		);

		$suppress_notifications = false;
		if ( ! $dry ) {
			$suppress_notifications = true;
			add_filter( 'wp_send_new_user_notification_to_admin', '__return_false', 999 );
			add_filter( 'wp_send_new_user_notification_to_user', '__return_false', 999 );
		}

		foreach ( $rows as $index => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$mapped = self::apply_mapping( $row, $mapping );
			$line   = absint( $index ) + 2;

			$pet_name = isset( $mapped['pet_name'] ) ? trim( (string) $mapped['pet_name'] ) : '';
			$email    = isset( $mapped['owner_email'] ) ? trim( (string) $mapped['owner_email'] ) : '';

			if ( '' === $pet_name ) {
				$stats['errors'][] = sprintf(
					/* translators: %d: CSV line number */
					__( 'Line %d: missing pet name.', 'kennelflow-vet' ),
					$line
				);
				continue;
			}

			if ( '' === $email || ! is_email( $email ) ) {
				$stats['errors'][] = sprintf(
					/* translators: %d: CSV line number */
					__( 'Line %d: missing or invalid owner email.', 'kennelflow-vet' ),
					$line
				);
				continue;
			}

			++$stats['rows_processed'];

			if ( $dry ) {
				$eid = isset( $mapped['external_pet_id'] ) ? trim( (string) $mapped['external_pet_id'] ) : '';
				if ( '' !== $eid ) {
					$exists = self::find_pet_by_external_id( $eid );
					if ( $exists > 0 ) {
						++$stats['pets_skipped_dup'];
					} else {
						++$stats['pets_created'];
					}
				} else {
					++$stats['pets_created'];
				}

				$uid = email_exists( $email );
				if ( $uid ) {
					++$stats['owners_matched'];
				} else {
					++$stats['owners_created'];
				}

				if ( ! empty( $mapped['medical_note'] ) ) {
					++$stats['medical_created'];
				}
				continue;
			}

			$owner = self::find_or_create_owner( $mapped );
			if ( is_wp_error( $owner ) ) {
				$stats['errors'][] = sprintf(
					/* translators: 1: line number, 2: error message */
					__( 'Line %1$d: %2$s', 'kennelflow-vet' ),
					$line,
					$owner->get_error_message()
				);
				continue;
			}

			if ( ! empty( $owner['created'] ) ) {
				++$stats['owners_created'];
			} else {
				++$stats['owners_matched'];
			}

			$owner_id = isset( $owner['id'] ) ? absint( $owner['id'] ) : 0;

			$pet = self::find_or_create_pet( $owner_id, $mapped );
			if ( is_wp_error( $pet ) ) {
				$stats['errors'][] = sprintf(
					/* translators: 1: line number, 2: error message */
					__( 'Line %1$d: %2$s', 'kennelflow-vet' ),
					$line,
					$pet->get_error_message()
				);
				continue;
			}

			$pet_id     = isset( $pet['id'] ) ? absint( $pet['id'] ) : 0;
			$pet_is_new = ! empty( $pet['created'] );

			if ( $pet_is_new ) {
				++$stats['pets_created'];
			} else {
				++$stats['pets_skipped_dup'];
			}

			$import_medical = ! empty( $mapped['medical_note'] ) && ( $pet_is_new || apply_filters( 'kennelflow_vet_migration_medical_on_duplicate_pet', false, $pet_id, $mapped ) );
			if ( $import_medical ) {
				$mid = self::maybe_insert_medical( $pet_id, (string) $mapped['medical_note'] );
				if ( ! is_wp_error( $mid ) && $mid ) {
					++$stats['medical_created'];
				}
			}

			/**
			 * After a successful migration row (pet created or updated path).
			 *
			 * @since 0.1.0
			 *
			 * @param int   $pet_id  Pet post ID.
			 * @param int   $owner_id Owner user ID.
			 * @param array $mapped  Normalized fields.
			 * @param array $row     Original CSV row.
			 */
			do_action( 'kennelflow_vet_migration_row_imported', $pet_id, $owner_id, $mapped, $row );
		}

		if ( $suppress_notifications ) {
			remove_filter( 'wp_send_new_user_notification_to_admin', '__return_false', 999 );
			remove_filter( 'wp_send_new_user_notification_to_user', '__return_false', 999 );
		}

		return $stats;
	}

	/**
	 * Require pet_name + owner_email in mapping.
	 *
	 * @param array $mapping Mapping.
	 * @return true|WP_Error
	 */
	protected static function validate_mapping( $mapping ) {
		$vals = array_values( $mapping );
		if ( ! in_array( self::TARGET_PET_NAME, $vals, true ) ) {
			return new WP_Error( 'kennelflow_vet_mig_map', __( 'Map one column to “Pet name”.', 'kennelflow-vet' ) );
		}
		if ( ! in_array( self::TARGET_OWNER_EMAIL, $vals, true ) ) {
			return new WP_Error( 'kennelflow_vet_mig_map', __( 'Map one column to “Owner email”.', 'kennelflow-vet' ) );
		}
		return true;
	}

	/**
	 * Build canonical field array from a CSV row.
	 *
	 * @param array $row     Associative row.
	 * @param array $mapping Header => target.
	 * @return array
	 */
	protected static function apply_mapping( $row, $mapping ) {
		$out = array();
		foreach ( $mapping as $header => $target ) {
			$target = sanitize_key( (string) $target );
			if ( '' === $target || self::TARGET_SKIP === $target ) {
				continue;
			}
			$h = (string) $header;
			if ( ! isset( $row[ $h ] ) ) {
				continue;
			}
			$val = $row[ $h ];
			if ( ! is_string( $val ) ) {
				$val = (string) $val;
			}
			switch ( $target ) {
				case self::TARGET_OWNER_EMAIL:
					$out['owner_email'] = sanitize_email( trim( $val ) );
					break;
				case self::TARGET_OWNER_FIRST:
					$out['owner_first_name'] = sanitize_text_field( trim( $val ) );
					break;
				case self::TARGET_OWNER_LAST:
					$out['owner_last_name'] = sanitize_text_field( trim( $val ) );
					break;
				case self::TARGET_OWNER_PHONE:
					$out['owner_phone'] = sanitize_text_field( trim( $val ) );
					break;
				case self::TARGET_PET_NAME:
					$out['pet_name'] = sanitize_text_field( trim( $val ) );
					break;
				case self::TARGET_PET_SPECIES:
					$out['pet_species'] = sanitize_text_field( trim( $val ) );
					break;
				case self::TARGET_PET_NOTES:
					$out['pet_notes'] = wp_kses_post( trim( $val ) );
					break;
				case self::TARGET_MEDICAL_NOTE:
					$out['medical_note'] = wp_kses_post( trim( $val ) );
					break;
				case self::TARGET_EXTERNAL_PET_ID:
					$out['external_pet_id'] = sanitize_text_field( trim( $val ) );
					break;
				default:
					break;
			}
		}
		return $out;
	}

	/**
	 * Find user by email or create pet_owner with generated password.
	 *
	 * @param array $mapped Mapped row.
	 * @return array|WP_Error Array keys: id (int), created (bool).
	 */
	protected static function find_or_create_owner( $mapped ) {
		$email = isset( $mapped['owner_email'] ) ? $mapped['owner_email'] : '';
		if ( '' === $email || ! is_email( $email ) ) {
			return new WP_Error( 'kennelflow_vet_mig_email', __( 'Invalid owner email.', 'kennelflow-vet' ) );
		}

		$uid = email_exists( $email );
		if ( $uid ) {
			$uid = absint( $uid );
			self::maybe_update_owner_meta( $uid, $mapped );
			return array(
				'id'      => $uid,
				'created' => false,
			);
		}

		$login_base = sanitize_user( current( explode( '@', $email ) ), true );
		if ( '' === $login_base ) {
			$login_base = 'owner';
		}
		$login = $login_base;
		$n     = 0;
		while ( username_exists( $login ) ) {
			++$n;
			$login = $login_base . $n;
		}

		$uid = wp_insert_user(
			array(
				'user_login'   => $login,
				'user_email'   => $email,
				'user_pass'    => wp_generate_password( 24, true, true ),
				'first_name'   => isset( $mapped['owner_first_name'] ) ? $mapped['owner_first_name'] : '',
				'last_name'    => isset( $mapped['owner_last_name'] ) ? $mapped['owner_last_name'] : '',
				'display_name' => self::build_display_name( $mapped ),
				'role'         => KennelFlow_Vet_Roles::ROLE_PET_OWNER,
			)
		);

		if ( is_wp_error( $uid ) ) {
			return $uid;
		}

		$uid = absint( $uid );
		self::maybe_update_owner_meta( $uid, $mapped );
		return array(
			'id'      => $uid,
			'created' => true,
		);
	}

	/**
	 * Update optional user meta after create or match.
	 *
	 * @param int   $uid    User ID.
	 * @param array $mapped Mapped row.
	 * @return void
	 */
	protected static function maybe_update_owner_meta( $uid, $mapped ) {
		$uid = absint( $uid );
		if ( $uid < 1 ) {
			return;
		}
		if ( ! empty( $mapped['owner_first_name'] ) ) {
			update_user_meta( $uid, 'first_name', $mapped['owner_first_name'] );
		}
		if ( ! empty( $mapped['owner_last_name'] ) ) {
			update_user_meta( $uid, 'last_name', $mapped['owner_last_name'] );
		}
		if ( ! empty( $mapped['owner_phone'] ) ) {
			update_user_meta( $uid, 'kennelflow_vet_owner_phone', $mapped['owner_phone'] );
		}
	}

	/**
	 * Display name from mapped parts.
	 *
	 * @param array $mapped Mapped row.
	 * @return string
	 */
	protected static function build_display_name( $mapped ) {
		$fn = isset( $mapped['owner_first_name'] ) ? trim( (string) $mapped['owner_first_name'] ) : '';
		$ln = isset( $mapped['owner_last_name'] ) ? trim( (string) $mapped['owner_last_name'] ) : '';
		$n  = trim( $fn . ' ' . $ln );
		return '' !== $n ? $n : __( 'Pet owner', 'kennelflow-vet' );
	}

	/**
	 * Find or create pet post linked to owner.
	 *
	 * @param int   $owner_id Owner user ID.
	 * @param array $mapped   Mapped row.
	 * @return array|WP_Error Array keys: id (int), created (bool).
	 */
	protected static function find_or_create_pet( $owner_id, $mapped ) {
		$owner_id = absint( $owner_id );
		$name     = isset( $mapped['pet_name'] ) ? $mapped['pet_name'] : '';
		if ( $owner_id < 1 || '' === $name ) {
			return new WP_Error( 'kennelflow_vet_mig_pet', __( 'Could not create pet.', 'kennelflow-vet' ) );
		}

		$ext = isset( $mapped['external_pet_id'] ) ? trim( (string) $mapped['external_pet_id'] ) : '';
		if ( '' !== $ext ) {
			$existing = self::find_pet_by_external_id( $ext );
			if ( $existing > 0 ) {
				return array(
					'id'      => $existing,
					'created' => false,
				);
			}
		}

		/**
		 * Allow short-circuit: return pet ID if already migrated.
		 *
		 * @since 0.1.0
		 *
		 * @param int   $existing_id 0 if none.
		 * @param int   $owner_id    Owner user ID.
		 * @param array $mapped      Fields.
		 */
		$pre = apply_filters( 'kennelflow_vet_migration_find_existing_pet', 0, $owner_id, $mapped );
		$pre = absint( $pre );
		if ( $pre > 0 && 'kf_pet' === get_post_type( $pre ) ) {
			return array(
				'id'      => $pre,
				'created' => false,
			);
		}

		$content = isset( $mapped['pet_notes'] ) ? $mapped['pet_notes'] : '';
		$excerpt = isset( $mapped['pet_species'] ) ? $mapped['pet_species'] : '';

		$pet_id = wp_insert_post(
			array(
				'post_type'    => 'kf_pet',
				'post_status'  => 'publish',
				'post_title'   => $name,
				'post_content' => $content,
				'post_excerpt' => $excerpt,
			),
			true
		);

		if ( is_wp_error( $pet_id ) ) {
			return $pet_id;
		}

		$pet_id = absint( $pet_id );
		if ( $pet_id < 1 ) {
			return new WP_Error( 'kennelflow_vet_mig_pet', __( 'Could not create pet.', 'kennelflow-vet' ) );
		}

		update_post_meta( $pet_id, KennelFlow_Vet_Post_Meta::PET_OWNER_USER_ID, $owner_id );
		if ( function_exists( 'ltkf_get_pet_owner_user_meta_key' ) ) {
			update_post_meta( $pet_id, ltkf_get_pet_owner_user_meta_key(), $owner_id );
		}

		if ( '' !== $ext ) {
			update_post_meta( $pet_id, '_kennelflow_vet_migration_external_id', $ext );
		}

		return array(
			'id'      => $pet_id,
			'created' => true,
		);
	}

	/**
	 * Find pet by migration external ID meta.
	 *
	 * @param string $external_id External ID.
	 * @return int Post ID or 0.
	 */
	protected static function find_pet_by_external_id( $external_id ) {
		$external_id = sanitize_text_field( $external_id );
		if ( '' === $external_id ) {
			return 0;
		}

		global $wpdb;
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names from WordPress schema.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Single migration lookup.
		$pid = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID
				WHERE p.post_type = %s AND p.post_status NOT IN ('trash','auto-draft')
				AND pm.meta_key = %s AND pm.meta_value = %s
				LIMIT 1",
				'kf_pet',
				'_kennelflow_vet_migration_external_id',
				$external_id
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( null === $pid || '' === $pid ) {
			return 0;
		}

		return absint( $pid );
	}

	/**
	 * Insert medical record row for migrated note.
	 *
	 * @param int    $pet_id Pet ID.
	 * @param string $note   Note body.
	 * @return int|false|WP_Error
	 */
	protected static function maybe_insert_medical( $pet_id, $note ) {
		$pet_id = absint( $pet_id );
		$note   = trim( wp_kses_post( $note ) );
		if ( $pet_id < 1 || '' === $note ) {
			return false;
		}

		$uid = get_current_user_id();
		if ( $uid < 1 ) {
			return false;
		}

		return KennelFlow_Vet_EMR_Medical_Records::insert(
			array(
				'pet_post_id' => $pet_id,
				'user_id'     => $uid,
				'record_type' => 'migration_import',
				'title'       => __( 'Imported from CSV', 'kennelflow-vet' ),
				'content'     => $note,
				'meta'        => array(
					'source' => 'csv_migration',
				),
			)
		);
	}
}
