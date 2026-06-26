<?php
/**
 * HL7 v2.x message parser (pipe-delimited segments; common lab ORU^R01 / OBX extraction).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- Bulk HL7 ingestion into `{prefix}kf_medical_records` (`$wpdb`); no CPT alternative for batched analyzer rows.

/**
 * Class KennelFlow_Vet_HL7_Parser
 */
class KennelFlow_Vet_HL7_Parser {

	/**
	 * Max raw message size (bytes).
	 */
	const MAX_MESSAGE_BYTES = 500000;

	/**
	 * Unescape HL7 v2 escape sequences in a field.
	 *
	 * @param string $field Raw field.
	 * @return string
	 */
	public static function unescape_field( $field ) {
		$s = (string) $field;
		if ( '' === $s || false === strpos( $s, '\\' ) ) {
			return $s;
		}
		$repl = array(
			'\\F\\'   => '|',
			'\\S\\'   => '^',
			'\\T\\'   => '~',
			'\\R\\'   => "\r",
			'\\E\\'   => '\\',
			'\\.br\\' => "\n",
		);
		return strtr( $s, $repl );
	}

	/**
	 * Split a segment into fields (respects \F\ escaped pipes).
	 *
	 * @param string $segment Full segment line (no leading BOM).
	 * @return string[]
	 */
	public static function split_segment_fields( $segment ) {
		$segment = (string) $segment;
		$len     = strlen( $segment );
		$fields  = array();
		$buf     = '';
		for ( $i = 0; $i < $len; $i++ ) {
			$c = $segment[ $i ];
			if ( '\\' === $c && $i + 3 < $len && 'F' === $segment[ $i + 1 ] && '\\' === $segment[ $i + 2 ] ) {
				$buf .= '|';
				$i   += 3;
				continue;
			}
			if ( '|' === $c ) {
				$fields[] = $buf;
				$buf      = '';
				continue;
			}
			$buf .= $c;
		}
		$fields[] = $buf;
		return $fields;
	}

	/**
	 * Split components within a field (usually ^).
	 *
	 * @param string $field Field value.
	 * @return string[]
	 */
	public static function split_components( $field ) {
		$f = self::unescape_field( $field );
		if ( '' === $f ) {
			return array();
		}
		return explode( '^', $f );
	}

	/**
	 * Normalize newlines to \n and trim outer whitespace.
	 *
	 * @param string $raw Raw HL7.
	 * @return string
	 */
	public static function normalize_newlines( $raw ) {
		$raw = (string) $raw;
		if ( '' !== $raw && "\xEF\xBB\xBF" === substr( $raw, 0, 3 ) ) {
			$raw = substr( $raw, 3 );
		}
		$raw = str_replace( array( "\r\n", "\r" ), "\n", $raw );
		return trim( $raw );
	}

	/**
	 * Split message into segment lines (HL7 typically uses \r; we accept \n).
	 *
	 * @param string $raw Raw HL7.
	 * @return string[]
	 */
	public static function split_segments( $raw ) {
		$raw   = self::normalize_newlines( $raw );
		$lines = explode( "\n", $raw );
		$out   = array();
		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			if ( strlen( $line ) >= 4 && ctype_alpha( $line[0] ) && ctype_alpha( $line[1] ) && ctype_alpha( $line[2] ) && '|' === $line[3] ) {
				$out[] = $line;
			}
		}
		return $out;
	}

	/**
	 * Parse HL7 local datetime (YYYYMMDDHHMMSS or shorter) to MySQL GMT string.
	 *
	 * @param string $hl7dt HL7 TS field.
	 * @return string|null Y-m-d H:i:s UTC or null.
	 */
	public static function parse_ts_to_gmt_mysql( $hl7dt ) {
		$hl7dt = preg_replace( '/[^0-9]/', '', (string) $hl7dt );
		if ( strlen( $hl7dt ) < 8 ) {
			return null;
		}
		$y = (int) substr( $hl7dt, 0, 4 );
		$m = (int) substr( $hl7dt, 4, 2 );
		$d = (int) substr( $hl7dt, 6, 2 );
		$h = strlen( $hl7dt ) >= 10 ? (int) substr( $hl7dt, 8, 2 ) : 0;
		$i = strlen( $hl7dt ) >= 12 ? (int) substr( $hl7dt, 10, 2 ) : 0;
		$s = strlen( $hl7dt ) >= 14 ? (int) substr( $hl7dt, 12, 2 ) : 0;
		if ( $y < 1970 || $m < 1 || $m > 12 || $d < 1 || $d > 31 ) {
			return null;
		}
		$utc = new DateTimeZone( 'UTC' );
		try {
			$dt = new DateTimeImmutable( sprintf( '%04d-%02d-%02d %02d:%02d:%02d', $y, $m, $d, $h, $i, $s ), $utc );
		} catch ( Exception $e ) {
			return null;
		}
		return $dt->format( 'Y-m-d H:i:s' );
	}

	/**
	 * Parse full message: MSH, PID (first), OBR (first datetime), all OBX.
	 *
	 * @param string $raw Raw HL7.
	 * @return array|WP_Error {
	 *     @type array      $msh        MSH fields (0 = segment name).
	 *     @type array|null $pid        PID fields or null.
	 *     @type array      $obr        First OBR fields or empty.
	 *     @type array[]    $obx_rows   Normalized OBX rows for lab mapping.
	 *     @type string     $message_type From MSH-9 e.g. ORU^R01.
	 *     @type string     $control_id   MSH-10.
	 * }
	 */
	public static function parse_message( $raw ) {
		$raw = (string) $raw;
		if ( strlen( $raw ) > self::MAX_MESSAGE_BYTES ) {
			return new WP_Error( 'kfvet_hl7_too_large', __( 'HL7 message is too large.', 'kennelflow-vet' ) );
		}

		$lines = self::split_segments( $raw );
		if ( empty( $lines ) ) {
			return new WP_Error( 'kfvet_hl7_empty', __( 'No HL7 segments found.', 'kennelflow-vet' ) );
		}

		$msh = null;
		$pid = null;
		$obr = array();
		$obx = array();

		foreach ( $lines as $line ) {
			$fields = self::split_segment_fields( $line );
			$tag    = isset( $fields[0] ) ? $fields[0] : '';
			if ( 'MSH' === $tag ) {
				$msh = $fields;
			} elseif ( 'PID' === $tag && null === $pid ) {
				$pid = $fields;
			} elseif ( 'OBR' === $tag && empty( $obr ) ) {
				$obr = $fields;
			} elseif ( 'OBX' === $tag ) {
				$row = self::parse_obx_fields( $fields );
				if ( is_array( $row ) ) {
					$obx[] = $row;
				}
			}
		}

		if ( null === $msh ) {
			return new WP_Error( 'kfvet_hl7_no_msh', __( 'HL7 message must include an MSH segment.', 'kennelflow-vet' ) );
		}

		$message_type = isset( $msh[9] ) ? self::unescape_field( $msh[9] ) : '';
		$control_id   = isset( $msh[10] ) ? self::unescape_field( $msh[10] ) : '';

		$obr_observed_gmt = null;
		if ( isset( $obr[7] ) && '' !== trim( (string) $obr[7] ) ) {
			$obr_observed_gmt = self::parse_ts_to_gmt_mysql( self::unescape_field( $obr[7] ) );
		}

		foreach ( $obx as $i => $row ) {
			if ( empty( $row['reported_gmt'] ) && $obr_observed_gmt ) {
				$obx[ $i ]['reported_gmt'] = $obr_observed_gmt;
			}
			if ( empty( $row['collected_gmt'] ) && $obr_observed_gmt ) {
				$obx[ $i ]['collected_gmt'] = $obr_observed_gmt;
			}
		}

		/**
		 * Filters parsed HL7 structure before ingest.
		 *
		 * @since 0.1.0
		 *
		 * @param array  $data Parsed data (msh, pid, obr, obx_rows, message_type, control_id).
		 * @param string $raw  Original message.
		 */
		$data = apply_filters(
			'kfvet_hl7_parsed_message',
			array(
				'msh'          => $msh,
				'pid'          => $pid,
				'obr'          => $obr,
				'obx_rows'     => $obx,
				'message_type' => $message_type,
				'control_id'   => $control_id,
				'raw_message'  => $raw,
			),
			$raw
		);

		if ( ! is_array( $data ) ) {
			return new WP_Error( 'kfvet_hl7_filter', __( 'HL7 parse filter returned invalid data.', 'kennelflow-vet' ) );
		}

		return $data;
	}

	/**
	 * Map OBX fields to a normalized row for lab ingest.
	 *
	 * @param string[] $fields OBX segment fields (index 0 = OBX).
	 * @return array|null Null if skipped (e.g. ED attachment only).
	 */
	protected static function parse_obx_fields( $fields ) {
		$value_type = isset( $fields[2] ) ? strtoupper( trim( self::unescape_field( $fields[2] ) ) ) : '';
		if ( in_array( $value_type, array( 'ED', 'RP', 'EI' ), true ) ) {
			return null;
		}

		$obs_id = isset( $fields[3] ) ? self::unescape_field( $fields[3] ) : '';
		$comps  = self::split_components( $obs_id );

		$code = '';
		if ( isset( $comps[3] ) && '' !== trim( (string) $comps[3] ) ) {
			$code = sanitize_text_field( $comps[3] );
		} elseif ( isset( $comps[0] ) && '' !== trim( (string) $comps[0] ) ) {
			$code = sanitize_text_field( $comps[0] );
		}

		$name = '';
		if ( isset( $comps[4] ) && '' !== trim( (string) $comps[4] ) ) {
			$name = sanitize_text_field( $comps[4] );
		} elseif ( isset( $comps[1] ) && '' !== trim( (string) $comps[1] ) ) {
			$name = sanitize_text_field( $comps[1] );
		} elseif ( '' !== $code ) {
			$name = $code;
		}

		$value = isset( $fields[5] ) ? self::unescape_field( $fields[5] ) : '';
		if ( 'SN' === $value_type && false !== strpos( $value, '^' ) ) {
			$vparts = explode( '^', $value );
			$value  = isset( $vparts[0] ) && '' !== trim( $vparts[0] ) ? $vparts[0] : ( isset( $vparts[1] ) ? $vparts[1] : $value );
		}

		$units = isset( $fields[6] ) ? sanitize_text_field( self::unescape_field( $fields[6] ) ) : '';
		$refs  = isset( $fields[7] ) ? sanitize_text_field( self::unescape_field( $fields[7] ) ) : '';
		$flag  = isset( $fields[8] ) ? sanitize_key( self::unescape_field( $fields[8] ) ) : '';

		$reported_gmt = null;
		if ( isset( $fields[14] ) && '' !== trim( (string) $fields[14] ) ) {
			$reported_gmt = self::parse_ts_to_gmt_mysql( self::unescape_field( $fields[14] ) );
		}

		if ( '' === trim( (string) $value ) && '' === $name && '' === $code ) {
			return null;
		}

		$row = array(
			'value_type'     => $value_type,
			'analyte_code'   => $code,
			'analyte_name'   => '' !== $name ? $name : ( '' !== $code ? $code : __( 'Observation', 'kennelflow-vet' ) ),
			'value_text'     => sanitize_text_field( (string) $value ),
			'unit'           => $units,
			'reference_text' => $refs,
			'flag'           => $flag,
			'reported_gmt'   => $reported_gmt,
			'collected_gmt'  => null,
			'expiration_gmt' => null,
			'raw_obx'        => $fields,
		);

		/**
		 * Filter a parsed OBX row before ingest (e.g. map a vendor-specific field to expiration_gmt).
		 *
		 * @param array    $row    Normalized OBX row.
		 * @param string[] $fields Raw OBX segment fields (index 0 = OBX).
		 */
		return apply_filters( 'kfvet_hl7_obx_parsed_row', $row, $fields );
	}

	/**
	 * Extract PID-3 (first repetition) patient id string for mapping hooks.
	 *
	 * @param array|null $pid_fields PID segment fields.
	 * @return string
	 */
	public static function pid_primary_id( $pid_fields ) {
		if ( ! is_array( $pid_fields ) || empty( $pid_fields[3] ) ) {
			return '';
		}
		$rep   = self::unescape_field( $pid_fields[3] );
		$first = explode( '~', $rep );
		$chunk = isset( $first[0] ) ? $first[0] : $rep;
		$comps = self::split_components( $chunk );
		return isset( $comps[0] ) ? sanitize_text_field( $comps[0] ) : '';
	}

	/**
	 * Insert parsed HL7 PID + OBX rows into {$wpdb->prefix}kf_medical_records (IDEXX/Zoetis lab pipelines).
	 *
	 * For SELECT queries against this table, exclude archived rows via
	 * {@see KennelFlow_Vet_Install::kf_medical_records_exclude_archived_prepare_parts()} (filter: `kfvet_medical_records_exclude_archived_prepare_parts`) so soft-archived labs stay in Data Vault only.
	 *
	 * One table row per OBX observation. Requires EMR edit capability or trusted lab integration context.
	 *
	 * @param int   $pet_post_id Pet post ID (kfvet_pet or kf_pet per filter).
	 * @param array $parsed      Result of self::parse_message() (must include obx_rows, optional pid).
	 * @param array $args {
	 *     Optional.
	 *
	 *     @type int $created_by User ID for created_by. Default current user or lab integration actor.
	 * }
	 * @return array|WP_Error {
	 *     @type int   $inserted Number of rows inserted.
	 *     @type int[] $row_ids  New primary keys.
	 * }
	 */
	public static function insert_parsed_into_kf_medical_records( $pet_post_id, $parsed, $args = array() ) {
		if ( ! current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_EMR ) && ! KennelFlow_Vet_Lab_Integration::is_trusted_context() ) {
			return new WP_Error( 'kfvet_forbidden', __( 'You are not allowed to save HL7 medical records.', 'kennelflow-vet' ) );
		}

		$pet_post_id = absint( $pet_post_id );
		if ( $pet_post_id < 1 || ! self::is_kf_medical_allowed_pet( $pet_post_id ) ) {
			return new WP_Error( 'kfvet_bad_pet', __( 'Invalid pet.', 'kennelflow-vet' ) );
		}

		if ( ! is_array( $parsed ) ) {
			return new WP_Error( 'kfvet_hl7_bad_parse', __( 'Invalid HL7 parse data.', 'kennelflow-vet' ) );
		}

		$defaults = array(
			'created_by' => get_current_user_id(),
		);
		$args     = wp_parse_args( $args, $defaults );

		$created_by = absint( $args['created_by'] );
		if ( $created_by < 1 && KennelFlow_Vet_Lab_Integration::is_trusted_context() ) {
			$created_by = KennelFlow_Vet_Lab_Integration::get_actor_user_id();
		}
		if ( $created_by < 1 || ! get_userdata( $created_by ) ) {
			return new WP_Error( 'kfvet_no_user', __( 'A valid user is required to save medical records.', 'kennelflow-vet' ) );
		}

		$obx_rows = isset( $parsed['obx_rows'] ) && is_array( $parsed['obx_rows'] ) ? $parsed['obx_rows'] : array();
		if ( empty( $obx_rows ) ) {
			return new WP_Error( 'kfvet_hl7_no_obx', __( 'No OBX observations found in HL7 message.', 'kennelflow-vet' ) );
		}

		$pid_primary = self::pid_primary_id( isset( $parsed['pid'] ) ? $parsed['pid'] : null );
		$mtype       = isset( $parsed['message_type'] ) ? sanitize_text_field( (string) $parsed['message_type'] ) : '';
		$cid         = isset( $parsed['control_id'] ) ? sanitize_text_field( (string) $parsed['control_id'] ) : '';

		global $wpdb;
		$table = KennelFlow_Vet_Install::kf_medical_records_table();
		$now   = current_time( 'mysql', true );

		$row_ids = array();
		$seq     = 0;

		foreach ( $obx_rows as $obx ) {
			if ( ! is_array( $obx ) ) {
				continue;
			}

			++$seq;

			$raw_obx = isset( $obx['raw_obx'] ) && is_array( $obx['raw_obx'] ) ? $obx['raw_obx'] : array();
			$set_id  = isset( $raw_obx[1] ) ? sanitize_text_field( (string) $raw_obx[1] ) : '';

			$meta = array(
				'source'       => 'hl7_v2',
				'value_type'   => isset( $obx['value_type'] ) ? sanitize_key( (string) $obx['value_type'] ) : '',
				'message_type' => $mtype,
				'control_id'   => $cid,
			);
			if ( ! empty( $raw_obx ) ) {
				$meta['raw_obx'] = array_map( 'strval', $raw_obx );
			}

			$meta_json = wp_json_encode( $meta );
			if ( false === $meta_json ) {
				$meta_json = '{}';
			}

			$collected = isset( $obx['collected_gmt'] ) ? $obx['collected_gmt'] : null;
			$reported  = isset( $obx['reported_gmt'] ) ? $obx['reported_gmt'] : null;
			$expires   = isset( $obx['expiration_gmt'] ) ? $obx['expiration_gmt'] : null;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom kf_medical_records table; values escaped via wpdb->insert.
			$inserted = $wpdb->insert(
				$table,
				array(
					'pet_post_id'      => $pet_post_id,
					'pid_primary_id'   => $pid_primary,
					'hl7_message_type' => $mtype,
					'hl7_control_id'   => $cid,
					'obx_set_id'       => $set_id,
					'obx_sequence'     => $seq,
					'analyte_code'     => isset( $obx['analyte_code'] ) ? sanitize_text_field( (string) $obx['analyte_code'] ) : '',
					'analyte_name'     => isset( $obx['analyte_name'] ) ? sanitize_text_field( (string) $obx['analyte_name'] ) : '',
					'value_text'       => isset( $obx['value_text'] ) ? sanitize_text_field( (string) $obx['value_text'] ) : '',
					'unit'             => isset( $obx['unit'] ) ? sanitize_text_field( (string) $obx['unit'] ) : '',
					'reference_text'   => isset( $obx['reference_text'] ) ? sanitize_text_field( (string) $obx['reference_text'] ) : '',
					'flag'             => isset( $obx['flag'] ) ? sanitize_key( (string) $obx['flag'] ) : '',
					'collected_gmt'    => is_string( $collected ) && '' !== $collected ? $collected : null,
					'reported_gmt'     => is_string( $reported ) && '' !== $reported ? $reported : null,
					'expiration_gmt'   => is_string( $expires ) && '' !== $expires ? $expires : null,
					'meta_json'        => $meta_json,
					'created_gmt'      => $now,
					'created_by'       => $created_by,
				),
				array(
					'%d',
					'%s',
					'%s',
					'%s',
					'%s',
					'%d',
					'%s',
					'%s',
					'%s',
					'%s',
					'%s',
					'%s',
					'%s',
					'%s',
					'%s',
					'%s',
					'%s',
					'%d',
				)
			);

			if ( false !== $inserted ) {
				$row_ids[] = (int) $wpdb->insert_id;
			}
		}

		if ( empty( $row_ids ) ) {
			return new WP_Error( 'kfvet_kf_medical_none', __( 'No HL7 observations could be saved to the medical records table.', 'kennelflow-vet' ) );
		}

		return array(
			'inserted' => count( $row_ids ),
			'row_ids'  => $row_ids,
		);
	}

	/**
	 * Whether a post may receive kf_medical_records rows.
	 *
	 * @param int $pet_post_id Pet post ID.
	 * @return bool
	 */
	protected static function is_kf_medical_allowed_pet( $pet_post_id ) {
		$pt = get_post_type( $pet_post_id );
		if ( ! $pt ) {
			return false;
		}

		$allowed = apply_filters( 'kfvet_kf_medical_records_pet_post_types', array( 'kfvet_pet', 'kf_pet' ) );

		return in_array( $pt, $allowed, true );
	}

	/**
	 * Insert a single manual row into kf_medical_records (WP Admin / CRM index).
	 *
	 * @param int   $pet_post_id Pet post ID.
	 * @param array $args {
	 *     Optional.
	 *
	 *     @type string $analyte_name   Required.
	 *     @type string $analyte_code   Optional.
	 *     @type string $value_text     Optional.
	 *     @type string $unit           Optional.
	 *     @type string $reference_text Optional.
	 *     @type string $flag           Optional.
	 *     @type string $expiration_date Optional. Date-only Y-m-d (site TZ end-of-day → stored as GMT).
	 *     @type int    $created_by     User ID. Default current user.
	 * }
	 * @return array|WP_Error Same shape as insert_parsed_into_kf_medical_records().
	 */
	public static function insert_manual_kf_medical_record( $pet_post_id, $args = array() ) {
		if ( ! current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_EMR ) ) {
			return new WP_Error( 'kfvet_forbidden', __( 'You are not allowed to save medical records.', 'kennelflow-vet' ) );
		}

		$pet_post_id = absint( $pet_post_id );
		if ( $pet_post_id < 1 || ! self::is_kf_medical_allowed_pet( $pet_post_id ) ) {
			return new WP_Error( 'kfvet_bad_pet', __( 'Invalid pet.', 'kennelflow-vet' ) );
		}

		$defaults = array(
			'analyte_name'    => '',
			'analyte_code'    => '',
			'value_text'      => '',
			'unit'            => '',
			'reference_text'  => '',
			'flag'            => '',
			'expiration_date' => '',
			'collected_gmt'   => null,
			'reported_gmt'    => null,
			'created_by'      => get_current_user_id(),
		);
		$args     = wp_parse_args( $args, $defaults );

		$analyte_name = sanitize_text_field( (string) $args['analyte_name'] );
		if ( '' === $analyte_name ) {
			return new WP_Error( 'kfvet_kf_medical_analyte', __( 'Analyte name is required.', 'kennelflow-vet' ) );
		}

		$created_by = absint( $args['created_by'] );
		if ( $created_by < 1 || ! get_userdata( $created_by ) ) {
			return new WP_Error( 'kfvet_no_user', __( 'A valid user is required to save medical records.', 'kennelflow-vet' ) );
		}

		$expiration_gmt = null;
		$exp_date       = sanitize_text_field( (string) $args['expiration_date'] );
		if ( '' !== $exp_date && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $exp_date ) ) {
			$parsed_exp = get_gmt_from_date( $exp_date . ' 23:59:59', 'Y-m-d H:i:s' );
			if ( is_string( $parsed_exp ) && '' !== $parsed_exp ) {
				$expiration_gmt = $parsed_exp;
			}
		}

		global $wpdb;
		$table = KennelFlow_Vet_Install::kf_medical_records_table();
		$now   = current_time( 'mysql', true );

		$meta      = array(
			'source' => 'manual_admin',
		);
		$meta_json = wp_json_encode( $meta );
		if ( false === $meta_json ) {
			$meta_json = '{}';
		}

		$collected = isset( $args['collected_gmt'] ) ? $args['collected_gmt'] : null;
		$reported  = isset( $args['reported_gmt'] ) ? $args['reported_gmt'] : null;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom kf_medical_records table; values escaped via wpdb->insert.
		$inserted = $wpdb->insert(
			$table,
			array(
				'pet_post_id'      => $pet_post_id,
				'pid_primary_id'   => '',
				'hl7_message_type' => '',
				'hl7_control_id'   => '',
				'obx_set_id'       => '',
				'obx_sequence'     => 1,
				'analyte_code'     => sanitize_text_field( (string) $args['analyte_code'] ),
				'analyte_name'     => $analyte_name,
				'value_text'       => sanitize_text_field( (string) $args['value_text'] ),
				'unit'             => sanitize_text_field( (string) $args['unit'] ),
				'reference_text'   => sanitize_text_field( (string) $args['reference_text'] ),
				'flag'             => sanitize_key( (string) $args['flag'] ),
				'collected_gmt'    => is_string( $collected ) && '' !== $collected ? $collected : null,
				'reported_gmt'     => is_string( $reported ) && '' !== $reported ? $reported : null,
				'expiration_gmt'   => is_string( $expiration_gmt ) && '' !== $expiration_gmt ? $expiration_gmt : null,
				'meta_json'        => $meta_json,
				'created_gmt'      => $now,
				'created_by'       => $created_by,
			),
			array(
				'%d',
				'%s',
				'%s',
				'%s',
				'%s',
				'%d',
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
				'%s',
				'%d',
			)
		);

		if ( false === $inserted ) {
			return new WP_Error( 'kfvet_kf_medical_insert', __( 'Could not save medical record.', 'kennelflow-vet' ) );
		}

		return array(
			'inserted' => 1,
			'row_ids'  => array( (int) $wpdb->insert_id ),
		);
	}
}

// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery
