<?php
/**
 * KennelFlow Vet public helpers.
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Top-level KennelFlow Vet Clinical admin menu slug (`add_menu_page` parent for EMR / clinical tools).
 *
 * @return string
 */
function kennelflow_vet_get_clinic_menu_slug() {
	return apply_filters( 'kennelflow_vet_clinic_menu_slug', 'kennelflow-vet-clinic' );
}

/**
 * Admin `$hook_suffix` / screen id fragment for a Clinical submenu page.
 *
 * @param string $page_slug Submenu slug passed to `add_submenu_page`.
 * @return string
 */
function kennelflow_vet_get_clinic_page_hook_suffix( $page_slug ) {
	return kennelflow_vet_get_clinic_menu_slug() . '_page_' . $page_slug;
}

/**
 * Vet booking CPT slug (WordPress max 20 characters).
 *
 * @return string
 */
function kennelflow_vet_get_booking_post_type() {
	$slug = apply_filters( 'kennelflow_vet_booking_post_type', 'kf_vet_booking' );
	$slug = sanitize_key( (string) $slug );

	if ( strlen( $slug ) < 1 || strlen( $slug ) > 20 ) {
		return 'kf_vet_booking';
	}

	return $slug;
}

/**
 * Legacy booking CPT slug (pre-0.2.x; rows may exist until migration runs).
 *
 * @return string
 */
function kennelflow_vet_get_legacy_booking_post_type() {
	return 'kennelflow_vet_booking';
}

/**
 * Whether a post is a Vet booking (current or legacy slug).
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function kennelflow_vet_is_booking_post( $post_id ) {
	$post_id = absint( $post_id );
	if ( $post_id < 1 ) {
		return false;
	}

	$type = get_post_type( $post_id );

	return in_array(
		(string) $type,
		array(
			kennelflow_vet_get_booking_post_type(),
			kennelflow_vet_get_legacy_booking_post_type(),
		),
		true
	);
}

/**
 * Whether a string is safe for use as a MySQL identifier with `$wpdb->prepare( ..., %i )`.
 *
 * @param string $identifier Table or column name fragment.
 * @return bool
 */
function kennelflow_vet_is_valid_db_identifier( $identifier ) {
	$identifier = is_string( $identifier ) ? $identifier : '';

	return ( '' !== $identifier ) && (bool) preg_match( '/^[a-zA-Z0-9_]+$/', $identifier );
}
