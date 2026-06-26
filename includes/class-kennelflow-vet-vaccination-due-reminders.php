<?php
/**
 * Daily digest: vaccinations expiring within the next 14 days.
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Vaccination_Due_Reminders
 */
class KennelFlow_Vet_Vaccination_Due_Reminders {

	/**
	 * Days ahead to include in "due soon" window.
	 */
	const DAYS_AHEAD = 14;

	/**
	 * Query ledger and email site admin; fire action for extensions (e.g. owner SMS).
	 *
	 * @return void
	 */
	public static function send_due_digest() {
		global $wpdb;

		$table = KennelFlow_Vet_Install::vaccinations_table();
		if ( ! kennelflow_vet_is_valid_db_identifier( $table ) ) {
			return;
		}

		$now   = gmdate( 'Y-m-d H:i:s' );
		$until = gmdate( 'Y-m-d H:i:s', time() + self::DAYS_AHEAD * DAY_IN_SECONDS );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- EMR `%i` + core posts.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT v.*, p.post_title AS pet_title FROM %i AS v INNER JOIN %i AS p ON p.ID = v.pet_post_id WHERE v.expires_gmt IS NOT NULL AND v.expires_gmt > %s AND v.expires_gmt <= %s ORDER BY v.expires_gmt ASC',
				$table,
				$wpdb->posts,
				$now,
				$until
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared

		if ( ! is_array( $rows ) ) {
			return;
		}

		/**
		 * Fires when Vet Press evaluates vaccination due-soon rows (before email).
		 *
		 * @since 0.1.0
		 *
		 * @param array[] $rows Vaccination rows with pet_title.
		 */
		do_action( 'kennelflow_vet_vaccination_due_reminders', $rows );

		if ( empty( $rows ) ) {
			return;
		}

		$admin = get_option( 'admin_email' );
		if ( ! is_string( $admin ) || ! is_email( $admin ) ) {
			return;
		}

		$lines = array();
		foreach ( $rows as $r ) {
			$lines[] = sprintf(
				/* translators: 1: pet title, 2: vaccine, 3: expires UTC */
				__( '· %1$s — %2$s — expires %3$s UTC', 'kennelflow-vet' ),
				(string) $r['pet_title'],
				(string) $r['vaccine_name'],
				(string) $r['expires_gmt']
			);
		}

		$body  = __( 'The following vaccinations are due to expire within the next 14 days (UTC times):', 'kennelflow-vet' ) . "\n\n";
		$body .= implode( "\n", $lines );
		$body .= "\n\n" . __( 'Manage records under Vet Press → EMR vaccinations.', 'kennelflow-vet' );

		wp_mail(
			$admin,
			__( '[Vet Press] Vaccinations due soon', 'kennelflow-vet' ),
			$body
		);
	}
}
