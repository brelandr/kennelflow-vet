<?php
/**
 * Ingest HL7 v2 messages into KennelFlow Vet EMR (lab results + optional medical record row).
 *
 * Populates kennelflow_vet_emr_lab_results and optionally kf_pet_medical_records (HL7 audit stub).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_HL7_Ingest
 */
class KennelFlow_Vet_HL7_Ingest {

	/**
	 * Import OBX observations as lab rows for a pet.
	 *
	 * @param int    $pet_post_id Target pet (kf_pet).
	 * @param string $raw_hl7     Raw HL7 message.
	 * @param array  $args {
	 *     Optional. Additional arguments.
	 *
	 *     @type int  $actor_user_id          User ID for created_by (lab rows). Default current user.
	 *     @type bool $create_medical_record  Insert kf_pet_medical_records row. Default true.
	 *     @type int  $medical_record_user_id user_id for medical record row. Default same as actor.
	 *     @type bool $insert_kf_medical_records Insert OBX rows into the kf_medical_records table (IDEXX/Zoetis index). Default true.
	 * }
	 * @return array|WP_Error {
	 *     @type int   $inserted Lab rows inserted.
	 *     @type int   $skipped  Rows skipped (empty / filtered).
	 *     @type int   $medical_record_id New medical record ID or 0.
	 *     @type int   $kf_medical_inserted Rows inserted into kf_medical_records.
	 *     @type int[] $kf_medical_row_ids  Primary keys in kf_medical_records (empty if skipped or error).
	 * }
	 */
	public static function import_lab_results( $pet_post_id, $raw_hl7, $args = array() ) {
		$pet_post_id = absint( $pet_post_id );
		if ( $pet_post_id < 1 || 'kf_pet' !== get_post_type( $pet_post_id ) ) {
			return new WP_Error( 'kennelflow_vet_bad_pet', __( 'Invalid pet.', 'kennelflow-vet' ) );
		}

		if ( ! current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_EMR ) && ! KennelFlow_Vet_Lab_Integration::is_trusted_context() ) {
			return new WP_Error( 'kennelflow_vet_forbidden', __( 'You are not allowed to import HL7 data.', 'kennelflow-vet' ) );
		}

		$defaults = array(
			'actor_user_id'             => get_current_user_id(),
			'create_medical_record'     => true,
			'medical_record_user_id'    => 0,
			'insert_kf_medical_records' => true,
		);
		$args     = wp_parse_args( $args, $defaults );

		$actor = absint( $args['actor_user_id'] );
		if ( $actor < 1 && KennelFlow_Vet_Lab_Integration::is_trusted_context() ) {
			$actor = KennelFlow_Vet_Lab_Integration::get_actor_user_id();
		}
		if ( $actor < 1 ) {
			return new WP_Error( 'kennelflow_vet_no_user', __( 'A valid user is required to import HL7.', 'kennelflow-vet' ) );
		}

		$parsed = KennelFlow_Vet_HL7_Parser::parse_message( $raw_hl7 );
		if ( is_wp_error( $parsed ) ) {
			return $parsed;
		}

		/**
		 * Resolve pet from HL7 PID when integrations map MRN → pet ID.
		 *
		 * @since 0.1.0
		 *
		 * @param int   $pet_post_id Default pet from request.
		 * @param array $parsed      Parsed HL7.
		 */
		$resolved    = apply_filters( 'kennelflow_vet_hl7_resolve_pet_post_id', $pet_post_id, $parsed );
		$pet_post_id = absint( $resolved );
		if ( $pet_post_id < 1 || 'kf_pet' !== get_post_type( $pet_post_id ) ) {
			return new WP_Error( 'kennelflow_vet_hl7_pet_resolve', __( 'Could not resolve patient for HL7 message.', 'kennelflow-vet' ) );
		}

		$obx_rows = isset( $parsed['obx_rows'] ) && is_array( $parsed['obx_rows'] ) ? $parsed['obx_rows'] : array();
		if ( empty( $obx_rows ) ) {
			return new WP_Error( 'kennelflow_vet_hl7_no_obx', __( 'No OBX observations found in HL7 message.', 'kennelflow-vet' ) );
		}

		$format_slug = 'hl7_v2';

		$inserted = 0;
		$skipped  = 0;

		foreach ( $obx_rows as $obx ) {
			if ( ! is_array( $obx ) ) {
				++$skipped;
				continue;
			}

			$row = array(
				'analyte_name'   => isset( $obx['analyte_name'] ) ? $obx['analyte_name'] : '',
				'analyte_code'   => isset( $obx['analyte_code'] ) ? $obx['analyte_code'] : '',
				'value_text'     => isset( $obx['value_text'] ) ? $obx['value_text'] : '',
				'unit'           => isset( $obx['unit'] ) ? $obx['unit'] : '',
				'reference_text' => isset( $obx['reference_text'] ) ? $obx['reference_text'] : '',
				'flag'           => isset( $obx['flag'] ) ? $obx['flag'] : '',
				'collected_gmt'  => isset( $obx['collected_gmt'] ) ? $obx['collected_gmt'] : null,
				'reported_gmt'   => isset( $obx['reported_gmt'] ) ? $obx['reported_gmt'] : null,
				'raw_json'       => isset( $obx['raw_obx'] ) ? $obx['raw_obx'] : $obx,
			);

			/**
			 * Filters one OBX-derived row before mapping to lab insert args.
			 *
			 * @since 0.1.0
			 *
			 * @param array $row         Row fields.
			 * @param array $parsed      Full parse.
			 * @param int   $pet_post_id Pet ID.
			 */
			$row = apply_filters( 'kennelflow_vet_hl7_obx_row', $row, $parsed, $pet_post_id );
			if ( ! is_array( $row ) ) {
				++$skipped;
				continue;
			}

			$mapped = KennelFlow_Vet_EMR_Lab_Importer::map_row_to_insert( $row, $format_slug, $pet_post_id );
			if ( is_wp_error( $mapped ) ) {
				++$skipped;
				continue;
			}

			if ( KennelFlow_Vet_Lab_Integration::is_trusted_context() ) {
				$mapped['created_by'] = $actor;
			}

			$r = KennelFlow_Vet_EMR_Lab_Results::insert( $mapped );
			if ( is_wp_error( $r ) ) {
				++$skipped;
				continue;
			}
			++$inserted;
		}

		if ( $inserted < 1 ) {
			return new WP_Error( 'kennelflow_vet_hl7_nothing_saved', __( 'No HL7 lab rows could be saved.', 'kennelflow-vet' ) );
		}

		$kf_medical_inserted = 0;
		$kf_medical_row_ids  = array();
		if ( ! empty( $args['insert_kf_medical_records'] ) && apply_filters( 'kennelflow_vet_hl7_insert_kf_medical_records', true, $pet_post_id, $parsed ) ) {
			$kf_r = KennelFlow_Vet_HL7_Parser::insert_parsed_into_kf_medical_records(
				$pet_post_id,
				$parsed,
				array( 'created_by' => $actor )
			);
			if ( ! is_wp_error( $kf_r ) ) {
				$kf_medical_inserted = isset( $kf_r['inserted'] ) ? (int) $kf_r['inserted'] : 0;
				$kf_medical_row_ids  = isset( $kf_r['row_ids'] ) && is_array( $kf_r['row_ids'] ) ? array_map( 'absint', $kf_r['row_ids'] ) : array();
			}
		}

		$medical_id = 0;
		if ( ! empty( $args['create_medical_record'] ) ) {
			$medical_id = self::maybe_insert_medical_record( $pet_post_id, $parsed, $inserted, $args );
		}

		/**
		 * Fires after HL7 lab ingest completes.
		 *
		 * @since 0.1.0
		 *
		 * @param int   $pet_post_id Pet ID.
		 * @param array $parsed      Parsed HL7.
		 * @param int   $inserted    Rows inserted.
		 */
		do_action( 'kennelflow_vet_hl7_lab_imported', $pet_post_id, $parsed, $inserted );

		return array(
			'inserted'              => $inserted,
			'skipped'               => $skipped,
			'medical_record_id'     => $medical_id,
			'ltkf_medical_inserted' => $kf_medical_inserted,
			'ltkf_medical_row_ids'  => $kf_medical_row_ids,
		);
	}

	/**
	 * Insert a medical_records row summarizing the HL7 import.
	 *
	 * @param int   $pet_post_id Pet ID.
	 * @param array $parsed      Parsed message.
	 * @param int   $obx_count   OBX rows saved.
	 * @param array $args        Ingest args.
	 * @return int Insert ID or 0.
	 */
	protected static function maybe_insert_medical_record( $pet_post_id, $parsed, $obx_count, $args ) {
		/**
		 * Whether to create a kf_pet_medical_records audit row for HL7 imports.
		 *
		 * @since 0.1.0
		 *
		 * @param bool  $create      Default true.
		 * @param int   $pet_post_id Pet ID.
		 * @param array $parsed      Parsed HL7.
		 */
		$create = apply_filters( 'kennelflow_vet_hl7_create_medical_record', true, $pet_post_id, $parsed );
		if ( ! $create ) {
			return 0;
		}

		$uid = absint( $args['medical_record_user_id'] );
		if ( $uid < 1 ) {
			$uid = absint( $args['actor_user_id'] );
		}
		if ( $uid < 1 ) {
			$uid = get_current_user_id();
		}
		if ( $uid < 1 && KennelFlow_Vet_Lab_Integration::is_trusted_context() ) {
			$uid = KennelFlow_Vet_Lab_Integration::get_actor_user_id();
		}
		if ( $uid < 1 || ! get_userdata( $uid ) ) {
			return 0;
		}

		$mtype = isset( $parsed['message_type'] ) ? sanitize_text_field( (string) $parsed['message_type'] ) : '';
		$cid   = isset( $parsed['control_id'] ) ? sanitize_text_field( (string) $parsed['control_id'] ) : '';

		$title = __( 'HL7 diagnostic import', 'kennelflow-vet' );
		if ( '' !== $mtype ) {
			/* translators: %s: HL7 message type e.g. ORU^R01 */
			$title = sprintf( __( 'HL7 import (%s)', 'kennelflow-vet' ), $mtype );
		}

		$meta = array(
			'source'             => 'hl7_v2',
			'message_type'       => $mtype,
			'message_control_id' => $cid,
			'obx_saved'          => $obx_count,
			'pid_primary_id'     => KennelFlow_Vet_HL7_Parser::pid_primary_id( isset( $parsed['pid'] ) ? $parsed['pid'] : null ),
		);

		$id = KennelFlow_Vet_EMR_Medical_Records::insert(
			array(
				'pet_post_id' => $pet_post_id,
				'user_id'     => $uid,
				'record_type' => 'hl7_lab',
				'title'       => $title,
				'content'     => '',
				'meta'        => $meta,
			)
		);

		return is_int( $id ) && $id > 0 ? $id : 0;
	}
}
