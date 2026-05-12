<?php
/**
 * VetPress public helpers.
 *
 * @package VetPress
 */

defined( 'ABSPATH' ) || exit;

/**
 * Top-level VetPress Clinical admin menu slug (`add_menu_page` parent for EMR / clinical tools).
 *
 * @return string
 */
function vetpress_get_clinic_menu_slug() {
	return apply_filters( 'vetpress_clinic_menu_slug', 'vetpress-clinic' );
}

/**
 * Admin `$hook_suffix` / screen id fragment for a Clinical submenu page.
 *
 * @param string $page_slug Submenu slug passed to `add_submenu_page`.
 * @return string
 */
function vetpress_get_clinic_page_hook_suffix( $page_slug ) {
	return vetpress_get_clinic_menu_slug() . '_page_' . $page_slug;
}
