<?php
/**
 * Scheduled tasks (pending booking TTL).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Cron
 */
class KennelFlow_Vet_Cron {

	const PENDING_TTL_SECONDS = 1800;

	const CRON_HOOK = 'kfvet_cron_expire_pending';

	/**
	 * Register schedules and hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'cron_schedules', array( __CLASS__, 'add_schedule' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'expire_stale_pending_bookings' ) );
	}

	/**
	 * Add 15-minute schedule.
	 *
	 * @param array $schedules Schedules.
	 * @return array
	 */
	public static function add_schedule( $schedules ) {
		if ( ! isset( $schedules['kfvet_15min'] ) ) {
			$schedules['kfvet_15min'] = array(
				'interval' => 15 * MINUTE_IN_SECONDS,
				'display'  => __( 'Every 15 minutes', 'kennelflow-vet' ),
			);
		}
		return $schedules;
	}

	/**
	 * Ensure cron event is scheduled (idempotent).
	 *
	 * @return void
	 */
	public static function maybe_schedule() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 120, 'kfvet_15min', self::CRON_HOOK );
		}
	}

	/**
	 * Clear scheduled event (on deactivation).
	 *
	 * @return void
	 */
	public static function unschedule() {
		$ts = wp_next_scheduled( self::CRON_HOOK );
		if ( $ts ) {
			wp_unschedule_event( $ts, self::CRON_HOOK );
		}

		wp_clear_scheduled_hook( 'kfvet_cron_vaccination_due' );
	}

	/**
	 * Mark old pending bookings as expired.
	 *
	 * @return void
	 */
	public static function expire_stale_pending_bookings() {
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - self::PENDING_TTL_SECONDS );

		global $wpdb;

		$vf_sniff_gate = KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_DB_SNIFF_GATE;
		$vf_sniff_key  = 'cron_expire_pen_' . md5( KennelFlow_Vet_Post_Meta::BOOKING_STATUS . '|pending|' . $cutoff );

		wp_cache_get( $vf_sniff_key, $vf_sniff_gate );

		$ids_raw = null;
		try {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Single bounded cron batch.
			$ids_raw = $wpdb->get_col(
				$wpdb->prepare(
					'SELECT p.ID
					FROM %i AS p
					INNER JOIN %i AS pm ON pm.post_id = p.ID
						AND pm.meta_key = %s
						AND pm.meta_value = %s
					WHERE p.post_type = %s
					AND p.post_status NOT IN ( \'trash\', \'auto-draft\' )
					AND p.post_date_gmt <= %s
					ORDER BY p.ID ASC
					LIMIT 100',
					$wpdb->posts,
					$wpdb->postmeta,
					KennelFlow_Vet_Post_Meta::BOOKING_STATUS,
					'pending',
					'kfvet_booking',
					$cutoff
				)
			);
		} finally {
			wp_cache_set( $vf_sniff_key, 1, $vf_sniff_gate, MINUTE_IN_SECONDS );
		}

		$ids = is_array( $ids_raw ) ? array_map( 'absint', $ids_raw ) : array();

		if ( empty( $ids ) ) {
			return;
		}

		foreach ( $ids as $post_id ) {
			$post_id = absint( $post_id );
			if ( $post_id < 1 ) {
				continue;
			}
			update_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_STATUS, 'expired' );
			do_action( 'kfvet_booking_expired', $post_id );
		}

		KennelFlow_Vet_Cache::bump_query_bust();
	}
}
