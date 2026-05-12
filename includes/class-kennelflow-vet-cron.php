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

		$q = new WP_Query(
			array(
				'post_type'              => 'kennelflow_vet_booking',
				'post_status'            => 'any',
				'posts_per_page'         => 100,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'date_query'             => array(
					array(
						'column'    => 'post_date_gmt',
						'before'    => $cutoff,
						'inclusive' => true,
					),
				),
				'meta_query'             => array(
					array(
						'key'   => KennelFlow_Vet_Post_Meta::BOOKING_STATUS,
						'value' => 'pending',
					),
				),
			)
		);

		if ( empty( $q->posts ) ) {
			return;
		}

		foreach ( $q->posts as $post_id ) {
			update_post_meta( (int) $post_id, KennelFlow_Vet_Post_Meta::BOOKING_STATUS, 'expired' );
			do_action( 'kennelflow_vet_booking_expired', (int) $post_id );
		}

		KennelFlow_Vet_Cache::bump_query_bust();
	}
}
