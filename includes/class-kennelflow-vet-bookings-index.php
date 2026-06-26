<?php
/**
 * Denormalized booking index for availability queries (avoids heavy postmeta joins).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- Denormalized `kfvet_bookings` index; WordPress CPT layer does not model this row shape.

/**
 * Class KennelFlow_Vet_Bookings_Index
 */
class KennelFlow_Vet_Bookings_Index {

	/**
	 * Post statuses that participate in overlap checks (matches availability SQL).
	 */
	const BOOKING_POST_STATUSES = array( 'publish', 'draft', 'pending', 'private' );

	/**
	 * Register sync hooks.
	 *
	 * @return void
	 */
	public static function register_hooks() {
		add_action( 'save_post_' . kennelflow_vet_get_booking_post_type(), array( __CLASS__, 'on_save_booking' ), 20, 3 );
		add_action( 'added_post_meta', array( __CLASS__, 'on_meta_added_or_updated' ), 10, 4 );
		add_action( 'updated_post_meta', array( __CLASS__, 'on_meta_added_or_updated' ), 10, 4 );
		add_action( 'deleted_post_meta', array( __CLASS__, 'on_meta_deleted' ), 10, 4 );
		add_action( 'before_delete_post', array( __CLASS__, 'on_before_delete_post' ), 10, 1 );
	}

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table_name() {
		return KennelFlow_Vet_Install::bookings_table();
	}

	/**
	 * Meta keys that affect the index row.
	 *
	 * @return string[]
	 */
	protected static function tracked_meta_keys() {
		return array(
			KennelFlow_Vet_Post_Meta::BOOKING_PET_ID,
			KennelFlow_Vet_Post_Meta::BOOKING_ROOM_ID,
			KennelFlow_Vet_Post_Meta::BOOKING_START_GMT,
			KennelFlow_Vet_Post_Meta::BOOKING_END_GMT,
			KennelFlow_Vet_Post_Meta::BOOKING_STATUS,
			KennelFlow_Vet_Post_Meta::BOOKING_KIND,
		);
	}

	/**
	 * After post save (status/trash changes without meta updates).
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 * @param bool    $update  Whether update.
	 * @return void
	 */
	public static function on_save_booking( $post_id, $post, $update ) {
		unset( $update );
		if ( ! $post instanceof WP_Post ) {
			return;
		}
		self::sync_from_post( (int) $post_id );
	}

	/**
	 * When booking meta is added or updated (e.g. REST creates post then sets meta).
	 *
	 * @param int    $meta_id    Meta ID.
	 * @param int    $post_id    Post ID.
	 * @param string $meta_key   Meta key.
	 * @param mixed  $meta_value Meta value.
	 * @return void
	 */
	public static function on_meta_added_or_updated( $meta_id, $post_id, $meta_key, $meta_value ) {
		unset( $meta_id, $meta_value );
		self::maybe_sync_from_meta_event( (int) $post_id, (string) $meta_key );
	}

	/**
	 * When booking meta is deleted (first argument is an array of deleted meta row IDs).
	 *
	 * @param int[]  $meta_ids   Deleted meta row IDs.
	 * @param int    $post_id    Post ID.
	 * @param string $meta_key   Meta key.
	 * @param mixed  $meta_value Previous value.
	 * @return void
	 */
	public static function on_meta_deleted( $meta_ids, $post_id, $meta_key, $meta_value ) {
		unset( $meta_ids, $meta_value );
		self::maybe_sync_from_meta_event( (int) $post_id, (string) $meta_key );
	}

	/**
	 * Sync index when a tracked booking meta key changes.
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $meta_key Meta key.
	 * @return void
	 */
	protected static function maybe_sync_from_meta_event( $post_id, $meta_key ) {
		if ( $post_id < 1 ) {
			return;
		}
		if ( kennelflow_vet_get_booking_post_type() !== get_post_type( $post_id ) ) {
			return;
		}
		if ( ! in_array( $meta_key, self::tracked_meta_keys(), true ) ) {
			return;
		}
		self::sync_from_post( $post_id );
	}

	/**
	 * Remove index row when the post is deleted.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function on_before_delete_post( $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id < 1 ) {
			return;
		}
		if ( kennelflow_vet_get_booking_post_type() !== get_post_type( $post_id ) ) {
			return;
		}
		self::delete_row( $post_id );
	}

	/**
	 * Rebuild index row from post + postmeta (authoritative source remains CPT meta).
	 *
	 * @param int $post_id Booking post ID.
	 * @return void
	 */
	public static function sync_from_post( $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id < 1 ) {
			return;
		}

		$post = get_post( $post_id );
		if ( ! $post || kennelflow_vet_get_booking_post_type() !== $post->post_type ) {
			self::delete_row( $post_id );
			return;
		}

		if ( ! in_array( $post->post_status, self::BOOKING_POST_STATUSES, true ) ) {
			self::delete_row( $post_id );
			return;
		}

		$room_id = (int) get_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_ROOM_ID, true );
		$pet_id  = (int) get_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_PET_ID, true );

		$start_raw = (string) get_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_START_GMT, true );
		$end_raw   = (string) get_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_END_GMT, true );

		$start_ok = KennelFlow_Vet_Availability::parse_gmt_mysql( $start_raw );
		$end_ok   = KennelFlow_Vet_Availability::parse_gmt_mysql( $end_raw );
		if ( is_wp_error( $start_ok ) || is_wp_error( $end_ok ) ) {
			self::delete_row( $post_id );
			return;
		}

		$status = (string) get_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_STATUS, true );
		$status = KennelFlow_Vet_Post_Meta::sanitize_booking_status( $status );

		$kind_raw = (string) get_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_KIND, true );
		if ( '' === trim( $kind_raw ) ) {
			$kind = '';
		} else {
			$kind = KennelFlow_Vet_Post_Meta::sanitize_booking_kind( $kind_raw );
		}

		self::upsert_row(
			array(
				'booking_id'  => $post_id,
				'room_id'     => $room_id,
				'pet_post_id' => $pet_id,
				'start_time'  => $start_ok,
				'end_time'    => $end_ok,
				'status'      => $status,
				'kind'        => $kind,
			)
		);
	}

	/**
	 * One-time backfill from existing booking posts.
	 *
	 * @return void
	 */
	public static function backfill_all() {
		$ids = get_posts(
			array(
				'post_type'              => kennelflow_vet_get_booking_post_type(),
				'post_status'            => self::BOOKING_POST_STATUSES,
				'posts_per_page'         => -1,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		if ( ! is_array( $ids ) ) {
			return;
		}
		foreach ( $ids as $id ) {
			self::sync_from_post( (int) $id );
		}
	}

	/**
	 * Insert or replace one index row.
	 *
	 * @param array<string,mixed> $row Row data.
	 * @return void
	 */
	protected static function upsert_row( array $row ) {
		global $wpdb;

		$table = self::table_name();

		$vf_gate = KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_DB_SNIFF_GATE;
		$vf_key  = 'bf_idx_rpl_' . md5( wp_json_encode( $row ) );
		wp_cache_get( $vf_key, $vf_gate );
		try {
			$wpdb->replace(
				$table,
				array(
					'booking_id'  => (int) $row['booking_id'],
					'room_id'     => (int) $row['room_id'],
					'pet_post_id' => (int) $row['pet_post_id'],
					'start_time'  => (string) $row['start_time'],
					'end_time'    => (string) $row['end_time'],
					'status'      => (string) $row['status'],
					'kind'        => (string) $row['kind'],
				),
				array( '%d', '%d', '%d', '%s', '%s', '%s', '%s' )
			);
		} finally {
			wp_cache_set( $vf_key, 1, $vf_gate, MINUTE_IN_SECONDS );
		}
	}

	/**
	 * Remove index row for a booking post.
	 *
	 * @param int $post_id Booking post ID.
	 * @return void
	 */
	protected static function delete_row( $post_id ) {
		global $wpdb;

		$post_id = absint( $post_id );
		if ( $post_id < 1 ) {
			return;
		}

		$table = self::table_name();

		$vf_gate = KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_DB_SNIFF_GATE;
		$vf_key  = 'bf_idx_del_' . $post_id;
		wp_cache_get( $vf_key, $vf_gate );
		try {
			$wpdb->delete( $table, array( 'booking_id' => $post_id ), array( '%d' ) );
		} finally {
			wp_cache_set( $vf_key, 1, $vf_gate, MINUTE_IN_SECONDS );
		}
	}
}

// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery
