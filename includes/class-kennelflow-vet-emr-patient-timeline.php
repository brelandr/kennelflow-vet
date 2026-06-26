<?php
/**
 * Aggregated patient history for a single pet (bookings, EMR, lab, grooming).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_EMR_Patient_Timeline
 */
class KennelFlow_Vet_EMR_Patient_Timeline {

	/**
	 * Build unified timeline events (sorted newest first).
	 *
	 * @param int $pet_post_id Pet post ID.
	 * @return array<int, array{type: string, sort_gmt: string, label: string, detail: string}>|WP_Error Event type may include lab_result.
	 */
	public static function get_events( $pet_post_id ) {
		$pet_post_id = absint( $pet_post_id );
		if ( $pet_post_id < 1 || ! KennelFlow_Vet_Pet_Types::is_emr_pet_post_id( $pet_post_id ) ) {
			return new WP_Error( 'kennelflow_vet_bad_pet', __( 'Invalid pet.', 'kennelflow-vet' ) );
		}

		$events = array();

		// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Small per-pet booking list.
		$bookings = get_posts(
			array(
				'post_type'      => kennelflow_vet_get_booking_post_type(),
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'meta_query'     => array(
					array(
						'key'   => KennelFlow_Vet_Post_Meta::BOOKING_PET_ID,
						'value' => $pet_post_id,
					),
				),
			)
		);
		// phpcs:enable

		foreach ( $bookings as $b ) {
			$bid   = (int) $b->ID;
			$start = (string) get_post_meta( $bid, KennelFlow_Vet_Post_Meta::BOOKING_START_GMT, true );
			$end   = (string) get_post_meta( $bid, KennelFlow_Vet_Post_Meta::BOOKING_END_GMT, true );
			$kind  = (string) get_post_meta( $bid, KennelFlow_Vet_Post_Meta::BOOKING_KIND, true );
			if ( '' === $kind ) {
				$kind = 'boarding';
			}
			$status     = (string) get_post_meta( $bid, KennelFlow_Vet_Post_Meta::BOOKING_STATUS, true );
			$kind_label = 'clinic' === $kind ? __( 'Clinic visit (booking)', 'kennelflow-vet' ) : __( 'Boarding / room booking', 'kennelflow-vet' );
			$sort       = '' !== $start ? $start : get_post_time( 'Y-m-d H:i:s', true, $b );

			$events[] = array(
				'type'     => 'booking',
				'sort_gmt' => $sort,
				'label'    => sprintf(
					/* translators: 1: booking kind label, 2: status */
					__( '%1$s — %2$s', 'kennelflow-vet' ),
					$kind_label,
					$status
				),
				'detail'   => sprintf(
					/* translators: 1: start UTC, 2: end UTC */
					__( 'Start: %1$s UTC · End: %2$s UTC · Booking #%3$d', 'kennelflow-vet' ),
					$start,
					$end,
					$bid
				),
			);
		}

		$vac_rows = KennelFlow_Vet_EMR_Vaccinations::get_for_pet( $pet_post_id );
		if ( is_wp_error( $vac_rows ) ) {
			return $vac_rows;
		}
		foreach ( $vac_rows as $row ) {
			$events[] = array(
				'type'     => 'vaccination',
				'sort_gmt' => (string) $row['administered_gmt'],
				'label'    => sprintf(
					/* translators: %s: vaccine name */
					__( 'Vaccination: %s', 'kennelflow-vet' ),
					(string) $row['vaccine_name']
				),
				'detail'   => sprintf(
					/* translators: 1: expires UTC or em dash */
					__( 'Administered (UTC): %1$s · Expires: %2$s · Lot: %3$s', 'kennelflow-vet' ),
					(string) $row['administered_gmt'],
					$row['expires_gmt'] ? (string) $row['expires_gmt'] : '—',
					$row['lot_number'] ? (string) $row['lot_number'] : '—'
				),
			);
		}

		$enc_rows = KennelFlow_Vet_EMR_Encounters::get_for_pet( $pet_post_id );
		if ( is_wp_error( $enc_rows ) ) {
			return $enc_rows;
		}
		foreach ( $enc_rows as $row ) {
			$st       = (string) $row['status'];
			$events[] = array(
				'type'     => 'encounter',
				'sort_gmt' => (string) $row['encounter_gmt'],
				'label'    => sprintf(
					/* translators: 1: status */
					__( 'Clinical encounter (SOAP) — %s', 'kennelflow-vet' ),
					$st
				),
				'detail'   => self::format_soap_detail( $row ),
			);
		}

		$soap_rows = KennelFlow_Vet_EMR_Soap_Notes::get_for_pet( $pet_post_id );
		if ( is_wp_error( $soap_rows ) ) {
			return $soap_rows;
		}
		foreach ( $soap_rows as $row ) {
			$snippet = wp_strip_all_tags( (string) $row['body'] );
			if ( strlen( $snippet ) > 120 ) {
				$snippet = substr( $snippet, 0, 117 ) . '…';
			}
			$events[] = array(
				'type'     => 'soap_legacy',
				'sort_gmt' => (string) $row['created_gmt'],
				'label'    => __( 'Legacy SOAP note (free text)', 'kennelflow-vet' ),
				'detail'   => $snippet,
			);
		}

		$cl_rows = KennelFlow_Vet_EMR_Clinical_Appointments::get_for_pet( $pet_post_id );
		if ( is_wp_error( $cl_rows ) ) {
			return $cl_rows;
		}
		foreach ( $cl_rows as $row ) {
			$events[] = array(
				'type'     => 'clinical',
				'sort_gmt' => (string) $row['start_gmt'],
				'label'    => sprintf(
					/* translators: %s: status */
					__( 'Clinical appointment — %s', 'kennelflow-vet' ),
					(string) $row['status']
				),
				'detail'   => sprintf(
					'%s – %s UTC · %s',
					(string) $row['start_gmt'],
					(string) $row['end_gmt'],
					$row['notes'] ? wp_strip_all_tags( (string) $row['notes'] ) : '—'
				),
			);
		}

		$lab_rows = KennelFlow_Vet_EMR_Lab_Results::get_for_pet( $pet_post_id );
		if ( is_wp_error( $lab_rows ) ) {
			return $lab_rows;
		}
		foreach ( $lab_rows as $row ) {
			$sort = '';
			if ( ! empty( $row['collected_gmt'] ) ) {
				$sort = (string) $row['collected_gmt'];
			} elseif ( ! empty( $row['reported_gmt'] ) ) {
				$sort = (string) $row['reported_gmt'];
			} else {
				$sort = (string) $row['created_gmt'];
			}
			$parts = array();
			if ( ! empty( $row['value_text'] ) ) {
				$parts[] = (string) $row['value_text'];
			}
			if ( ! empty( $row['unit'] ) ) {
				$parts[] = (string) $row['unit'];
			}
			if ( ! empty( $row['flag'] ) ) {
				$parts[] = (string) $row['flag'];
			}
			$val = implode( ' ', $parts );
			if ( '' === $val ) {
				$val = '—';
			}
			$events[] = array(
				'type'     => 'lab_result',
				'sort_gmt' => $sort,
				'label'    => sprintf(
					/* translators: %s: analyte name */
					__( 'Lab: %s', 'kennelflow-vet' ),
					(string) $row['analyte_name']
				),
				'detail'   => sprintf(
					/* translators: 1: value/unit/flag, 2: format slug */
					__( '%1$s · %2$s', 'kennelflow-vet' ),
					$val,
					(string) $row['format_slug']
				),
			);
		}

		$gr_rows = KennelFlow_Vet_EMR_Grooming::get_for_pet( $pet_post_id );
		if ( is_wp_error( $gr_rows ) ) {
			return $gr_rows;
		}
		foreach ( $gr_rows as $row ) {
			$events[] = array(
				'type'     => 'grooming',
				'sort_gmt' => (string) $row['performed_gmt'],
				'label'    => __( 'Grooming', 'kennelflow-vet' ),
				'detail'   => wp_strip_all_tags( (string) $row['notes'] ),
			);
		}

		usort(
			$events,
			static function ( $a, $b ) {
				return strcmp( (string) $b['sort_gmt'], (string) $a['sort_gmt'] );
			}
		);

		return $events;
	}

	/**
	 * Build encounter detail string from SOAP fields.
	 *
	 * @param array $row Encounter row.
	 * @return string
	 */
	protected static function format_soap_detail( $row ) {
		$parts = array();
		if ( ! empty( $row['subjective'] ) ) {
			$parts[] = __( 'S:', 'kennelflow-vet' ) . ' ' . wp_strip_all_tags( (string) $row['subjective'] );
		}
		if ( ! empty( $row['objective'] ) ) {
			$parts[] = __( 'O:', 'kennelflow-vet' ) . ' ' . wp_strip_all_tags( (string) $row['objective'] );
		}
		if ( ! empty( $row['assessment'] ) ) {
			$parts[] = __( 'A:', 'kennelflow-vet' ) . ' ' . wp_strip_all_tags( (string) $row['assessment'] );
		}
		if ( ! empty( $row['plan'] ) ) {
			$parts[] = __( 'P:', 'kennelflow-vet' ) . ' ' . wp_strip_all_tags( (string) $row['plan'] );
		}
		$s = implode( ' · ', $parts );
		if ( strlen( $s ) > 400 ) {
			return substr( $s, 0, 397 ) . '…';
		}
		return $s;
	}
}
