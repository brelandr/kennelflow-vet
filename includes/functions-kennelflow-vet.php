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
