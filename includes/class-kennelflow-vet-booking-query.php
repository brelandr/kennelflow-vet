<?php
/**
 * Query bookings by time range (GMT half-open intervals).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Booking_Query
 */
class KennelFlow_Vet_Booking_Query {

	/**
	 * Booking posts overlapping [range_start, range_end) in UTC.
	 *
	 * @param string   $range_start_gmt Start Y-m-d H:i:s UTC.
	 * @param string   $range_end_gmt   End Y-m-d H:i:s UTC.
	 * @param int|null $location_term_id Optional: only rooms in this location.
	 * @return int[] Post IDs.
	 */
	public static function get_booking_ids_overlapping_range( $range_start_gmt, $range_end_gmt, $location_term_id = null ) {
		$ok = KennelFlow_Vet_Availability::validate_interval( $range_start_gmt, $range_end_gmt );
		if ( is_wp_error( $ok ) ) {
			return array();
		}

		global $wpdb;

		$location_term_id = null !== $location_term_id ? absint( $location_term_id ) : 0;

		if ( $location_term_id > 0 ) {
			$query = $wpdb->prepare(
				"
				SELECT DISTINCT b.ID
				FROM {$wpdb->posts} AS b
				INNER JOIN {$wpdb->postmeta} AS pm_k ON pm_k.post_id = b.ID AND pm_k.meta_key = %s
				INNER JOIN {$wpdb->term_relationships} AS tr ON tr.object_id = CAST( pm_k.meta_value AS UNSIGNED )
				INNER JOIN {$wpdb->term_taxonomy} AS tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
					AND tt.taxonomy = 'kennelflow_vet_location'
					AND tt.term_id = %d
				INNER JOIN {$wpdb->postmeta} AS pm_s ON pm_s.post_id = b.ID AND pm_s.meta_key = %s
				INNER JOIN {$wpdb->postmeta} AS pm_e ON pm_e.post_id = b.ID AND pm_e.meta_key = %s
				WHERE b.post_type = %s
				AND b.post_status IN ( 'publish', 'pending', 'draft', 'private' )
				AND pm_s.meta_value < %s
				AND %s < pm_e.meta_value
				ORDER BY pm_s.meta_value ASC
				",
				KennelFlow_Vet_Post_Meta::BOOKING_ROOM_ID,
				$location_term_id,
				KennelFlow_Vet_Post_Meta::BOOKING_START_GMT,
				KennelFlow_Vet_Post_Meta::BOOKING_END_GMT,
				kennelflow_vet_get_booking_post_type(),
				$range_end_gmt,
				$range_start_gmt
			);
		} else {
			$query = $wpdb->prepare(
				"
				SELECT DISTINCT b.ID
				FROM {$wpdb->posts} AS b
				INNER JOIN {$wpdb->postmeta} AS pm_s ON pm_s.post_id = b.ID AND pm_s.meta_key = %s
				INNER JOIN {$wpdb->postmeta} AS pm_e ON pm_e.post_id = b.ID AND pm_e.meta_key = %s
				WHERE b.post_type = %s
				AND b.post_status IN ( 'publish', 'pending', 'draft', 'private' )
				AND pm_s.meta_value < %s
				AND %s < pm_e.meta_value
				ORDER BY pm_s.meta_value ASC
				",
				KennelFlow_Vet_Post_Meta::BOOKING_START_GMT,
				KennelFlow_Vet_Post_Meta::BOOKING_END_GMT,
				kennelflow_vet_get_booking_post_type(),
				$range_end_gmt,
				$range_start_gmt
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
		$ids = $wpdb->get_col( $query );

		if ( ! is_array( $ids ) ) {
			return array();
		}

		return array_map( 'absint', $ids );
	}
}
