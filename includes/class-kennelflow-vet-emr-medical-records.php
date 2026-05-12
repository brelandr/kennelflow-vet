<?php
/**
 * Pet medical records (custom table; not post meta).
 *
 * CPTs remain for vetpress_pet and admin UI; high-volume clinical rows live here.
 *
 * @package VetPress
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_EMR_Medical_Records
 */
class KennelFlow_Vet_EMR_Medical_Records {

	/**
	 * Table name (includes prefix).
	 *
	 * @return string
	 */
	public static function table() {
		return KennelFlow_Vet_Install::medical_records_table();
	}

	/**
	 * Insert a record (user_id must exist in wp_users when FK is enforced).
	 *
	 * @param array $args {
	 *     @type int    $pet_post_id vetpress_pet ID.
	 *     @type int    $user_id     Author or subject user (FK when enabled).
	 *     @type string $record_type Slug e.g. visit_summary, lab_note.
	 *     @type string $title       Optional.
	 *     @type string $content     Optional body.
	 *     @type array  $meta        Optional; stored as JSON.
	 * }
	 * @return int|false Insert ID or false.
	 */
	public static function insert( $args ) {
		global $wpdb;

		$pet_id = isset( $args['pet_post_id'] ) ? absint( $args['pet_post_id'] ) : 0;
		$uid    = isset( $args['user_id'] ) ? absint( $args['user_id'] ) : 0;
		if ( $pet_id < 1 || $uid < 1 ) {
			return false;
		}
		if ( ! KennelFlow_Vet_Pet_Types::is_emr_pet_post_id( $pet_id ) ) {
			return false;
		}

		$type    = isset( $args['record_type'] ) ? sanitize_key( (string) $args['record_type'] ) : 'general';
		$title   = isset( $args['title'] ) ? sanitize_text_field( (string) $args['title'] ) : '';
		$content = isset( $args['content'] ) ? wp_kses_post( (string) $args['content'] ) : '';
		$meta    = isset( $args['meta'] ) && is_array( $args['meta'] ) ? $args['meta'] : array();
		$json    = wp_json_encode( $meta );
		if ( false === $json ) {
			$json = '{}';
		}

		$now = current_time( 'mysql', true );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom EMR table.
		$ok = $wpdb->insert(
			self::table(),
			array(
				'pet_post_id' => $pet_id,
				'user_id'     => $uid,
				'record_type' => $type,
				'title'       => $title,
				'content'     => $content,
				'meta_json'   => $json,
				'created_gmt' => $now,
				'updated_gmt' => $now,
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		return false !== $ok ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Rows for a pet, newest first.
	 *
	 * @param int $pet_post_id Pet post ID.
	 * @param int $limit       Max rows.
	 * @return object[] List of row objects.
	 */
	public static function get_for_pet( $pet_post_id, $limit = 50 ) {
		global $wpdb;

		$pet_post_id = absint( $pet_post_id );
		$limit       = max( 1, min( 200, absint( $limit ) ) );
		$table       = self::table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from helper.
		$sql = $wpdb->prepare(
			"SELECT * FROM {$table} WHERE pet_post_id = %d ORDER BY created_gmt DESC LIMIT %d",
			$pet_post_id,
			$limit
		);

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared above.
		$rows = $wpdb->get_results( $sql );
		return is_array( $rows ) ? $rows : array();
	}
}
