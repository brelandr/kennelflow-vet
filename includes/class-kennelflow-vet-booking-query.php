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

		$meta_query = array(
			'relation' => 'AND',
			array(
				'key'     => KennelFlow_Vet_Post_Meta::BOOKING_START_GMT,
				'value'   => $range_end_gmt,
				'compare' => '<',
				'type'    => 'DATETIME',
			),
			array(
				'key'     => KennelFlow_Vet_Post_Meta::BOOKING_END_GMT,
				'value'   => $range_start_gmt,
				'compare' => '>',
				'type'    => 'DATETIME',
			),
		);

		$location_term_id = null !== $location_term_id ? absint( $location_term_id ) : 0;

		if ( $location_term_id > 0 ) {
			$room_ids = KennelFlow_Vet_Availability::get_room_ids_in_location( $location_term_id );
			$room_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $room_ids ) ) ) );

			if ( empty( $room_ids ) ) {
				return array();
			}

			$meta_query[] = array(
				'key'     => KennelFlow_Vet_Post_Meta::BOOKING_ROOM_ID,
				'value'   => $room_ids,
				'compare' => 'IN',
				'type'    => 'NUMERIC',
			);
		}

		// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Booking overlap predicates; CPT-backed.
		$q = new WP_Query(
			array(
				'post_type'              => 'kfvet_booking',
				'post_status'            => array( 'publish', 'pending', 'draft', 'private' ),
				'fields'                 => 'ids',
				'posts_per_page'         => -1,
				'no_found_rows'          => true,
				'ignore_sticky_posts'    => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'meta_query'             => $meta_query,
				'suppress_filters'       => false,
			)
		);
		// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_query

		if ( ! is_array( $q->posts ) ) {
			return array();
		}

		return array_map( 'absint', $q->posts );
	}
}
