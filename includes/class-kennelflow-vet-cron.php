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

	const CRON_HOOK = 'kennelflow_vet_cron_expire_pending';

	const CRON_HOOK_VACC = 'kennelflow_vet_cron_vaccination_due';

	/**
	 * Register schedules and hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'cron_schedules', array( __CLASS__, 'add_schedule' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'expire_stale_pending_bookings' ) );
		add_action( self::CRON_HOOK_VACC, array( 'KennelFlow_Vet_Vaccination_Due_Reminders', 'send_due_digest' ) );
	}

	/**
	 * Add 15-minute schedule.
	 *
	 * @param array $schedules Schedules.
	 * @return array
	 */
	public static function add_schedule( $schedules ) {
		if ( ! isset( $schedules['kennelflow_vet_15min'] ) ) {
			$schedules['kennelflow_vet_15min'] = array(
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
			wp_schedule_event( time() + 120, 'kennelflow_vet_15min', self::CRON_HOOK );
		}
		if ( ! wp_next_scheduled( self::CRON_HOOK_VACC ) ) {
			wp_schedule_event( time() + 600, 'daily', self::CRON_HOOK_VACC );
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
		$ts2 = wp_next_scheduled( self::CRON_HOOK_VACC );
		if ( $ts2 ) {
			wp_unschedule_event( $ts2, self::CRON_HOOK_VACC );
		}
	}

	/**
	 * Mark old pending bookings as expired.
	 *
	 * @return void
	 */
	public static function expire_stale_pending_bookings() {
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - self::PENDING_TTL_SECONDS );

		global $wpdb;

		$meta_key = KennelFlow_Vet_Post_Meta::BOOKING_STATUS;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Cron cleanup; `%i` core tables + validated meta key.
		$post_ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT p.ID FROM %i AS p INNER JOIN %i AS pm ON pm.post_id = p.ID AND pm.meta_key = %s AND pm.meta_value = %s WHERE p.post_type = %s AND p.post_status NOT IN ( \'trash\', \'auto-draft\' ) AND p.post_date_gmt <= %s LIMIT 100',
				$wpdb->posts,
				$wpdb->postmeta,
				$meta_key,
				'pending',
				kennelflow_vet_get_booking_post_type(),
				$cutoff
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared

		if ( empty( $post_ids ) ) {
			return;
		}

		foreach ( $post_ids as $post_id ) {
			update_post_meta( (int) $post_id, KennelFlow_Vet_Post_Meta::BOOKING_STATUS, 'expired' );
			do_action( 'kennelflow_vet_booking_expired', (int) $post_id );
		}

		KennelFlow_Vet_Cache::bump_query_bust();
	}
}
