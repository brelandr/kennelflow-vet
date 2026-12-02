<?php
/**
 * KennelFlow Vet public helpers.
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether KennelFlow Core (Hub) is loaded and ready for add-ons.
 *
 * Vet uses prefixes `kfvet_*` in hooks and identifiers. KennelFlow Core still exposes bootstrap
 * constants under its historical `LTKF_*` names; newer Core releases may also define `KENNELFLOW_CORE_VERSION`.
 *
 * @return bool
 */
function kfvet_hub_core_is_active() {
	if ( defined( 'KENNELFLOW_CORE_VERSION' ) ) {
		return true;
	}
	return defined( 'LTKF_CORE_VERSION' );
}

/**
 * Top-level KennelFlow Vet Clinical admin menu slug (`add_menu_page` parent for EMR / clinical tools).
 *
 * @return string
 */
function kfvet_get_clinic_menu_slug() {
	return apply_filters( 'kfvet_clinic_menu_slug', 'kfvet-clinic' );
}

/**
 * Admin `$hook_suffix` / screen id fragment for a Clinical submenu page.
 *
 * @param string $page_slug Submenu slug passed to `add_submenu_page`.
 * @return string
 */
function kfvet_get_clinic_page_hook_suffix( $page_slug ) {
	return kfvet_get_clinic_menu_slug() . '_page_' . $page_slug;
}

/**
 * Hub-compatible admin parent for KennelFlow pet CPT menus (extensions may filter).
 *
 * @return string Parent file/slug for `add_submenu_page` / CPT `show_in_menu`.
 */
function kfvet_get_hub_menu_slug() {
	if ( function_exists( 'ltkf_get_hub_menu_slug' ) ) {
		return ltkf_get_hub_menu_slug();
	}

	if ( ! class_exists( 'KennelFlow_Vet_Pet_Types' ) ) {
		return 'edit.php?post_type=kf_pet';
	}

	$default = 'edit.php?post_type=' . KennelFlow_Vet_Pet_Types::primary_pet_post_type();

	return apply_filters( 'kfvet_hub_menu_parent', $default );
}

/**
 * KennelFlow Hub legacy owner meta key on `kf_pet` rows (`kf_owner_user_id`).
 *
 * @return string
 */
function kfvet_hub_owner_user_meta_key() {
	return 'kf_owner_user_id';
}

/**
 * Resolved owner user ID for a pet (Vet meta first, then Hub meta).
 *
 * @param int $pet_id Pet post ID.
 * @return int
 */
function kfvet_get_pet_owner_user_id( $pet_id ) {
	$pet_id = absint( $pet_id );
	if ( $pet_id < 1 ) {
		return 0;
	}
	if ( class_exists( 'KennelFlow_Vet_Post_Meta' ) ) {
		$vet_uid = (int) get_post_meta( $pet_id, KennelFlow_Vet_Post_Meta::PET_OWNER_USER_ID, true );
		if ( $vet_uid > 0 ) {
			return $vet_uid;
		}
	}

	return (int) get_post_meta( $pet_id, kfvet_hub_owner_user_meta_key(), true );
}

/**
 * Map `kfvet_location` term to Hub roster location ID (extensions filter).
 *
 * @param int $location_term_id Term ID.
 * @return int Hub location ID or 0.
 */
function kfvet_get_hub_location_id_for_vet_term( $location_term_id ) {
	$location_term_id = absint( $location_term_id );
	if ( $location_term_id < 1 ) {
		return 0;
	}

	$direct = absint( get_term_meta( $location_term_id, '_kf_hub_location_id', true ) );
	if ( $direct > 0 ) {
		return $direct;
	}

	/**
	 * Filters Hub `kf_location` post ID for a Vet `kfvet_location` term.
	 *
	 * @since 0.1.0
	 *
	 * @param int $hub_location_id Default 0.
	 * @param int $location_term_id Vet location term ID.
	 */
	return (int) apply_filters( 'kfvet_hub_location_id_for_vet_term', 0, $location_term_id );
}

/**
 * Post meta key for the veterinary clinic display name on a Hub location.
 *
 * @return string
 */
function kfvet_clinic_display_name_meta_key() {
	return '_kf_clinic_display_name';
}

/**
 * Public clinic / animal hospital name for a Hub kf_location post.
 *
 * @param int $hub_location_id Hub location post ID.
 * @return string
 */
function kfvet_get_clinic_display_name_for_hub( $hub_location_id ) {
	$hub_location_id = absint( $hub_location_id );
	if ( $hub_location_id < 1 ) {
		return '';
	}

	$meta = get_post_meta( $hub_location_id, kfvet_clinic_display_name_meta_key(), true );
	if ( is_string( $meta ) && '' !== trim( $meta ) ) {
		return sanitize_text_field( $meta );
	}

	$title = get_the_title( $hub_location_id );

	/**
	 * Filters the clinic display name when Hub location meta is unset.
	 *
	 * @since 0.1.2
	 *
	 * @param string $title           Default (usually campus post title).
	 * @param int    $hub_location_id Hub kf_location post ID.
	 */
	return (string) apply_filters( 'kfvet_clinic_display_name_for_hub', $title, $hub_location_id );
}

/**
 * Whether a clinician has overlapping global Hub bookings (extensions filter).
 *
 * @param int    $clinician_id WP user ID.
 * @param string $start_gmt    Interval start UTC mysql.
 * @param string $end_gmt      Interval end UTC mysql.
 * @return bool
 */
function kfvet_clinician_has_global_booking_overlap( $clinician_id, $start_gmt, $end_gmt ) {
	return (bool) apply_filters(
		'kfvet_clinician_has_global_booking_overlap',
		false,
		absint( $clinician_id ),
		(string) $start_gmt,
		(string) $end_gmt
	);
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

/**
 * Script dependencies for Vet React bundles that externalize React to WordPress core.
 *
 * Requires WordPress 6.6+ (`react-jsx-runtime` handle).
 *
 * @return string[]
 */
function kennelflow_vet_react_script_dependencies() {
	return array( 'wp-element', 'react', 'react-dom', 'react-jsx-runtime' );
}

/**
 * Plugins screen: Live demo (full KennelFlow suite on InstaWP) and Get Premium links.
 *
 * @return void
 */
function kennelflow_vet_register_suite_demo_links() {
	if ( ! function_exists( 'ltkf_register_suite_demo_plugin_links' ) ) {
		$core_helper = WP_PLUGIN_DIR . '/kennelflow-core/includes/plugin-suite-demo-links.php';
		if ( is_readable( $core_helper ) ) {
			require_once $core_helper;
		}
	}

	if ( function_exists( 'ltkf_register_suite_demo_plugin_links' ) ) {
		ltkf_register_suite_demo_plugin_links(
			KENNELFLOW_VET_PLUGIN_BASENAME,
			'kennelflow-vet',
			'kennelflow-vet-pro/kennelflow-vet-pro.php'
		);
	}
}

add_action( 'plugins_loaded', 'kennelflow_vet_register_suite_demo_links', 2 );
