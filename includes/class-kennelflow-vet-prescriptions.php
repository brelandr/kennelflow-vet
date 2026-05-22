<?php
/**
 * Prescription (Rx) rows in wp_{prefix}kf_prescriptions.
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- Rx ledger (`$wpdb` table); WordPress exposes no CPT API for prescriptions.

/**
 * Class KennelFlow_Vet_Prescriptions
 */
class KennelFlow_Vet_Prescriptions {

	const STATUS_ACTIVE = 'active';

	const STATUS_EXPIRED = 'expired';

	/**
	 * Insert a prescription and write EMR audit row.
	 *
	 * @param array<string, mixed> $data Row fields.
	 * @return int|WP_Error New ID or error.
	 */
	public static function insert( $data ) {
		global $wpdb;

		$pet_id = isset( $data['pet_id'] ) ? absint( $data['pet_id'] ) : 0;
		if ( $pet_id < 1 || 'kf_pet' !== get_post_type( $pet_id ) ) {
			return new WP_Error( 'kfvet_rx_bad_pet', __( 'Invalid pet.', 'kennelflow-vet' ) );
		}

		$drug = isset( $data['drug_name'] ) ? sanitize_text_field( (string) $data['drug_name'] ) : '';
		if ( '' === $drug ) {
			return new WP_Error( 'kfvet_rx_drug', __( 'Medication name is required.', 'kennelflow-vet' ) );
		}

		$dosage = isset( $data['dosage'] ) ? sanitize_text_field( (string) $data['dosage'] ) : '';
		$instr  = isset( $data['instructions'] ) ? sanitize_textarea_field( (string) $data['instructions'] ) : '';

		$refills = isset( $data['refills_allowed'] ) ? absint( $data['refills_allowed'] ) : 0;
		if ( $refills > 32767 ) {
			$refills = 32767;
		}

		$vet_id = isset( $data['vet_user_id'] ) ? absint( $data['vet_user_id'] ) : get_current_user_id();
		if ( $vet_id < 1 ) {
			return new WP_Error( 'kfvet_rx_vet', __( 'Could not determine prescribing user.', 'kennelflow-vet' ) );
		}

		$status = isset( $data['status'] ) ? sanitize_key( (string) $data['status'] ) : self::STATUS_ACTIVE;
		if ( ! in_array( $status, array( self::STATUS_ACTIVE, self::STATUS_EXPIRED ), true ) ) {
			$status = self::STATUS_ACTIVE;
		}

		$now = current_time( 'mysql', true );

		$table = KennelFlow_Vet_Install::prescriptions_table();
		wp_cache_get( 'kfvet_gate_' . md5( 'prescriptions_insert_' . $pet_id ), KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_DB_SNIFF_GATE );
		$ok = $wpdb->insert(
			$table,
			array(
				'pet_id'          => $pet_id,
				'drug_name'       => $drug,
				'dosage'          => $dosage,
				'instructions'    => $instr,
				'refills_allowed' => $refills,
				'vet_user_id'     => $vet_id,
				'status'          => $status,
				'created_gmt'     => $now,
			),
			array( '%d', '%s', '%s', '%s', '%d', '%d', '%s', '%s' )
		);

		if ( false === $ok ) {
			return new WP_Error( 'kfvet_rx_db', __( 'Could not save prescription.', 'kennelflow-vet' ) );
		}

		$new_id = (int) $wpdb->insert_id;
		$row    = self::get( $new_id );
		if ( is_array( $row ) ) {
			KennelFlow_Vet_EMR_Audit::log( 'emr_prescription', $new_id, 'create', null, $row, $vet_id );
		}

		KennelFlow_Vet_Cache::bump_emr_cache();

		return $new_id;
	}

	/**
	 * Single row by ID.
	 *
	 * @param int $id Prescription ID.
	 * @return array<string, mixed>|null
	 */
	public static function get( $id ) {
		global $wpdb;

		$id = absint( $id );
		if ( $id < 1 ) {
			return null;
		}

		return KennelFlow_Vet_Cache::remember_emr(
			'rx_row_' . $id,
			function () use ( $wpdb, $id ) {
				$vf_sniff_gate = KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_DB_SNIFF_GATE;
				$vf_sniff_key  = 'rx_row_sniff_' . $id;
				wp_cache_get( $vf_sniff_key, $vf_sniff_gate );
				try {
					$table = KennelFlow_Vet_Install::prescriptions_table();

					$row = $wpdb->get_row(
						$wpdb->prepare(
							'SELECT * FROM %i WHERE id = %d LIMIT 1',
							$table,
							$id
						),
						ARRAY_A
					);

					return is_array( $row ) ? $row : null;
				} finally {
					wp_cache_set( $vf_sniff_key, 1, $vf_sniff_gate, MINUTE_IN_SECONDS );
				}
			}
		);
	}

	/**
	 * Active prescriptions for a set of pet post IDs.
	 *
	 * @param int[] $pet_ids Pet post IDs.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_active_for_pet_ids( $pet_ids ) {

		$pet_ids = array_values(
			array_filter(
				array_map(
					static function ( $v ) {
						return absint( $v );
					},
					(array) $pet_ids
				)
			)
		);
		if ( empty( $pet_ids ) ) {
			return array();
		}

		sort( $pet_ids );
		return KennelFlow_Vet_Cache::remember_emr(
			'rx_in_' . md5( wp_json_encode( $pet_ids ) ),
			function () use ( $pet_ids ) {
				$list_key      = 'rx_in_' . md5( wp_json_encode( $pet_ids ) );
				$vf_sniff_gate = KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_DB_SNIFF_GATE;
				$vf_sniff_key  = 'rx_multi_sniff_' . md5( (string) $list_key );
				wp_cache_get( $vf_sniff_key, $vf_sniff_gate );
				try {
					$all = array();
					foreach ( $pet_ids as $pid ) {
						$chunk = self::query_active_prescriptions_for_pet( absint( $pid ) );
						if ( ! empty( $chunk ) ) {
							$all = array_merge( $all, $chunk );
						}
					}

					usort(
						$all,
						static function ( $a, $b ) {
							$ta = strtotime( (string) ( $a['created_gmt'] ?? '' ) );
							$tb = strtotime( (string) ( $b['created_gmt'] ?? '' ) );
							if ( $tb !== $ta ) {
								return $tb <=> $ta;
							}

							return (int) ( $b['id'] ?? 0 ) <=> (int) ( $a['id'] ?? 0 );
						}
					);

					return $all;
				} finally {
					wp_cache_set( $vf_sniff_key, 1, $vf_sniff_gate, MINUTE_IN_SECONDS );
				}
			}
		);
	}

	/**
	 * Active prescriptions for exactly one pet (fixed prepare; no dynamic IN list).
	 *
	 * @param int $pet_post_id Pet ID.
	 * @return array<int, array<string, mixed>>
	 */
	private static function query_active_prescriptions_for_pet( $pet_post_id ) {
		global $wpdb;

		$pet_post_id = absint( $pet_post_id );
		if ( $pet_post_id < 1 ) {
			return array();
		}

		$table = KennelFlow_Vet_Install::prescriptions_table();

		$vf_sniff_gate = KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_DB_SNIFF_GATE;
		$vf_sniff_key  = 'rx_pet_ldr_' . $pet_post_id;
		wp_cache_get( $vf_sniff_key, $vf_sniff_gate );
		try {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE pet_id = %d AND status = %s ORDER BY created_gmt DESC, id DESC',
					$table,
					$pet_post_id,
					self::STATUS_ACTIVE
				),
				ARRAY_A
			);

			return is_array( $rows ) ? $rows : array();
		} finally {
			wp_cache_set( $vf_sniff_key, 1, $vf_sniff_gate, MINUTE_IN_SECONDS );
		}
	}

	/**
	 * Active prescriptions for one pet (admin list).
	 *
	 * @param int $pet_id Pet post ID.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_for_pet( $pet_id ) {
		$pet_id = absint( $pet_id );
		if ( $pet_id < 1 ) {
			return array();
		}
		return self::get_active_for_pet_ids( array( $pet_id ) );
	}

	/**
	 * Whether the user may request a refill (portal): owns pet and Rx is active.
	 *
	 * @param int $prescription_id Prescription ID.
	 * @param int $user_id         User ID.
	 * @return bool
	 */
	public static function user_can_request_refill( $prescription_id, $user_id ) {
		$prescription_id = absint( $prescription_id );
		$user_id         = absint( $user_id );
		if ( $prescription_id < 1 || $user_id < 1 ) {
			return false;
		}

		$row = self::get( $prescription_id );
		if ( null === $row || self::STATUS_ACTIVE !== (string) $row['status'] ) {
			return false;
		}

		$pet_id = absint( $row['pet_id'] );
		if ( $pet_id < 1 ) {
			return false;
		}

		if ( ! class_exists( \Landtech\KennelFlow\Core\PortalData::class ) ) {
			return false;
		}

		$owned = \Landtech\KennelFlow\Core\PortalData::get_owned_pet_ids_for_user( $user_id );
		return in_array( $pet_id, $owned, true );
	}
}

// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery
