<?php
/**
 * Front-end Hub calendar and Hub admin access for clinical / veterinarian staff.
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Calendar_Access
 */
class KennelFlow_Vet_Calendar_Access {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'ltkf_hub_menu_capability', array( __CLASS__, 'filter_hub_menu_capability' ), 25 );
		add_filter( 'ltkf_hub_calendar_shortcode_atts', array( __CLASS__, 'filter_shortcode_atts' ), 20 );
		add_filter( 'ltkf_admin_calendar_localized_settings', array( __CLASS__, 'filter_calendar_localized_settings' ), 20 );
		add_filter( 'posts_clauses', array( __CLASS__, 'filter_hub_pet_admin_search_clauses' ), 10, 2 );
	}

	/**
	 * Whether the user is clinical staff (veterinarian or vet front desk), not site admin.
	 *
	 * @param int $user_id User ID (0 = current).
	 * @return bool
	 */
	public static function user_is_clinical_staff( $user_id = 0 ) {
		$user_id = absint( $user_id );
		if ( $user_id < 1 ) {
			$user_id = get_current_user_id();
		}
		if ( $user_id < 1 ) {
			return false;
		}

		if ( user_can( $user_id, 'manage_options' ) ) {
			return false;
		}

		$user = get_userdata( $user_id );
		if ( ! $user instanceof WP_User ) {
			return false;
		}

		$clinical_roles = array( 'kfvet_veterinarian', 'kfvet_staff' );
		$clinical_roles = apply_filters( 'kfvet_clinical_staff_role_slugs', $clinical_roles );

		foreach ( (array) $clinical_roles as $role ) {
			if ( in_array( sanitize_key( (string) $role ), (array) $user->roles, true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * KennelFlow Hub top-level menu for veterinarians without boarding desk caps.
	 *
	 * @param string $cap Default capability.
	 * @return string
	 */
	public static function filter_hub_menu_capability( $cap ) {
		if ( ! self::user_is_clinical_staff() ) {
			return $cap;
		}

		if ( current_user_can( KennelFlow_Vet_Capabilities::CAP_MANAGE_BOOKINGS ) ) {
			return KennelFlow_Vet_Capabilities::CAP_MANAGE_BOOKINGS;
		}

		if ( current_user_can( KennelFlow_Vet_Capabilities::CAP_READ_EMR ) ) {
			return KennelFlow_Vet_Capabilities::CAP_READ_EMR;
		}

		return 'edit_posts';
	}

	/**
	 * Default clinic rows on the shared staff calendar for veterinarian sessions.
	 *
	 * @param array<string, string> $atts Shortcode attributes.
	 * @return array<string, string>
	 */
	public static function filter_shortcode_atts( $atts ) {
		if ( ! is_array( $atts ) ) {
			$atts = array();
		}
		if ( ! self::user_is_clinical_staff() ) {
			return $atts;
		}
		if ( empty( $atts['booking_kind'] ) ) {
			$atts['booking_kind'] = 'clinic';
		}
		if ( empty( $atts['corner_label'] ) ) {
			$atts['corner_label'] = __( 'Clinic', 'kennelflow-vet' );
		}
		return $atts;
	}

	/**
	 * Calendar script settings for clinical staff (default booking kind clinic).
	 *
	 * @param array<string, mixed> $settings Localized settings.
	 * @return array<string, mixed>
	 */
	public static function filter_calendar_localized_settings( $settings ) {
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		if ( class_exists( 'KennelFlow_Vet_Admin_Booking_Session_Media' ) ) {
			$settings = KennelFlow_Vet_Admin_Booking_Session_Media::append_calendar_settings( $settings );
		}

		if ( ! self::user_is_clinical_staff() ) {
			return $settings;
		}

		$settings['default_booking_kind'] = 'clinic';
		if ( current_user_can( KennelFlow_Vet_Capabilities::CAP_MANAGE_BOOKINGS )
			|| current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_EMR ) ) {
			$settings['can_create_bookings'] = true;
		}

		return $settings;
	}

	/**
	 * Extend Hub pet list search (wp-admin) to match owner display name or login.
	 *
	 * @param string[] $clauses Query clauses.
	 * @param WP_Query $query   Query.
	 * @return string[]
	 */
	public static function filter_hub_pet_admin_search_clauses( $clauses, $query ) {
		if ( ! is_admin() || ! $query->is_main_query() || ! $query->is_search() ) {
			return $clauses;
		}

		$pet_pt = function_exists( 'ltkf_get_pet_post_type' ) ? ltkf_get_pet_post_type() : 'kf_pet';
		$pt     = $query->get( 'post_type' );
		if ( $pet_pt !== $pt && ( ! is_array( $pt ) || ! in_array( $pet_pt, $pt, true ) ) ) {
			return $clauses;
		}

		$term = $query->get( 's' );
		if ( ! is_string( $term ) || strlen( trim( $term ) ) < 1 ) {
			return $clauses;
		}

		global $wpdb;

		$owner_key = function_exists( 'ltkf_get_pet_owner_user_meta_key' )
			? ltkf_get_pet_owner_user_meta_key()
			: 'kf_owner_user_id';
		$like      = '%' . $wpdb->esc_like( trim( $term ) ) . '%';

		$clauses['join'] .= $wpdb->prepare(
			" LEFT JOIN {$wpdb->postmeta} AS kfvet_owner_pm ON ({$wpdb->posts}.ID = kfvet_owner_pm.post_id AND kfvet_owner_pm.meta_key = %s)
			LEFT JOIN {$wpdb->users} AS kfvet_owner_u ON (kfvet_owner_pm.meta_value = kfvet_owner_u.ID)",
			$owner_key
		);

		$clauses['where'] .= $wpdb->prepare(
			" OR (kfvet_owner_u.display_name LIKE %s OR kfvet_owner_u.user_login LIKE %s)",
			$like,
			$like
		);

		return $clauses;
	}
}
