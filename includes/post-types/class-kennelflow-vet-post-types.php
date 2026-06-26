<?php
/**
 * Register custom post types and taxonomies.
 *
 * Pet profiles use KennelFlow Hub (`kf_pet` from KennelFlow Core). KennelFlow Vet only
 * registers rooms, bookings, and the location taxonomy (boarding stays under KennelFlow Hub).
 * Clinical EMR menus use `kennelflow-vet-clinic` (see `kennelflow_vet_get_clinic_menu_slug()`); add-on prescription CPTs should use that parent.
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Post_Types
 */
class KennelFlow_Vet_Post_Types {

	/**
	 * Register on init.
	 *
	 * @return void
	 */
	public static function register() {
		self::register_room();
		self::register_taxonomy();
		self::register_booking();

		/**
		 * Fires after Vet Press post types and taxonomy are registered.
		 *
		 * @since 0.1.0
		 */
		do_action( 'kennelflow_vet_after_register_post_types' );
	}

	/**
	 * Location taxonomy (assigned to rooms).
	 *
	 * @return void
	 */
	protected static function register_taxonomy() {
		$labels = array(
			'name'              => __( 'Locations', 'kennelflow-vet' ),
			'singular_name'     => __( 'Location', 'kennelflow-vet' ),
			'search_items'      => __( 'Search Locations', 'kennelflow-vet' ),
			'all_items'         => __( 'All Locations', 'kennelflow-vet' ),
			'parent_item'       => __( 'Parent Location', 'kennelflow-vet' ),
			'parent_item_colon' => __( 'Parent Location:', 'kennelflow-vet' ),
			'edit_item'         => __( 'Edit Location', 'kennelflow-vet' ),
			'update_item'       => __( 'Update Location', 'kennelflow-vet' ),
			'add_new_item'      => __( 'Add New Location', 'kennelflow-vet' ),
			'new_item_name'     => __( 'New Location Name', 'kennelflow-vet' ),
			'menu_name'         => __( 'Locations', 'kennelflow-vet' ),
		);

		$args = array(
			'labels'            => $labels,
			'public'            => true,
			'hierarchical'      => true,
			'show_ui'           => true,
			'show_admin_column' => true,
			'show_in_nav_menus' => true,
			'show_tagcloud'     => false,
			'show_in_rest'      => true,
			// Sidebar link is added explicitly in KennelFlow_Vet_Admin::register_locations_page (core taxonomy menu under a CPT parent is unreliable).
			'show_in_menu'      => false,
			'rewrite'           => array( 'slug' => 'vet-location' ),
			'capabilities'      => array(
				'manage_terms' => KennelFlow_Vet_Capabilities::CAP_MANAGE_BOOKINGS,
				'edit_terms'   => KennelFlow_Vet_Capabilities::CAP_MANAGE_BOOKINGS,
				'delete_terms' => KennelFlow_Vet_Capabilities::CAP_MANAGE_BOOKINGS,
				'assign_terms' => KennelFlow_Vet_Capabilities::CAP_MANAGE_BOOKINGS,
			),
		);

		register_taxonomy( 'kennelflow_vet_location', array( 'kennelflow_vet_room' ), $args );
	}

	/**
	 * Rooms CPT.
	 *
	 * @return void
	 */
	protected static function register_room() {
		$labels = array(
			'name'               => __( 'Rooms', 'kennelflow-vet' ),
			'singular_name'      => __( 'Room', 'kennelflow-vet' ),
			'add_new_item'       => __( 'Add New Room', 'kennelflow-vet' ),
			'edit_item'          => __( 'Edit Room', 'kennelflow-vet' ),
			'new_item'           => __( 'New Room', 'kennelflow-vet' ),
			'view_item'          => __( 'View Room', 'kennelflow-vet' ),
			'search_items'       => __( 'Search Rooms', 'kennelflow-vet' ),
			'not_found'          => __( 'No rooms found', 'kennelflow-vet' ),
			'not_found_in_trash' => __( 'No rooms found in Trash', 'kennelflow-vet' ),
			'menu_name'          => __( 'Rooms', 'kennelflow-vet' ),
		);

		$args = array(
			'labels'          => $labels,
			'public'          => false,
			'show_ui'         => true,
			'show_in_menu'    => function_exists( 'ltkf_get_hub_menu_slug' ) ? ltkf_get_hub_menu_slug() : 'edit.php?post_type=kf_pet',
			'menu_icon'       => 'dashicons-admin-home',
			'capability_type' => 'post',
			'map_meta_cap'    => true,
			'supports'        => array( 'title', 'editor' ),
			'has_archive'     => false,
			'show_in_rest'    => true,
			'rest_base'       => 'kennelflow-vet-rooms',
			'taxonomies'      => array( 'kennelflow_vet_location' ),
			'rewrite'         => false,
		);

		register_post_type( 'kennelflow_vet_room', $args );
	}

	/**
	 * Bookings CPT.
	 *
	 * @return void
	 */
	protected static function register_booking() {
		$labels = array(
			'name'               => __( 'Bookings', 'kennelflow-vet' ),
			'singular_name'      => __( 'Booking', 'kennelflow-vet' ),
			'add_new_item'       => __( 'Add New Booking', 'kennelflow-vet' ),
			'edit_item'          => __( 'Edit Booking', 'kennelflow-vet' ),
			'new_item'           => __( 'New Booking', 'kennelflow-vet' ),
			'view_item'          => __( 'View Booking', 'kennelflow-vet' ),
			'search_items'       => __( 'Search Bookings', 'kennelflow-vet' ),
			'not_found'          => __( 'No bookings found', 'kennelflow-vet' ),
			'not_found_in_trash' => __( 'No bookings found in Trash', 'kennelflow-vet' ),
			'menu_name'          => __( 'Vet bookings', 'kennelflow-vet' ),
		);

		$args = array(
			'labels'          => $labels,
			'public'          => false,
			'show_ui'         => true,
			'show_in_menu'    => function_exists( 'ltkf_get_hub_menu_slug' ) ? ltkf_get_hub_menu_slug() : 'edit.php?post_type=kf_pet',
			'capability_type' => 'post',
			'map_meta_cap'    => true,
			'capabilities'    => array(
				// Singular meta must use CAP_META_* — not CAP_VIEW_BOOKINGS / CAP_MANAGE_BOOKINGS (WP 6.1+ map_meta_cap).
				'edit_post'              => KennelFlow_Vet_Capabilities::CAP_META_EDIT_BOOKING,
				'read_post'              => KennelFlow_Vet_Capabilities::CAP_META_READ_BOOKING,
				'delete_post'            => KennelFlow_Vet_Capabilities::CAP_META_DELETE_BOOKING,
				'edit_posts'             => KennelFlow_Vet_Capabilities::CAP_VIEW_BOOKINGS,
				'edit_others_posts'      => KennelFlow_Vet_Capabilities::CAP_MANAGE_BOOKINGS,
				'publish_posts'          => KennelFlow_Vet_Capabilities::CAP_MANAGE_BOOKINGS,
				'read_private_posts'     => KennelFlow_Vet_Capabilities::CAP_VIEW_BOOKINGS,
				'delete_posts'           => KennelFlow_Vet_Capabilities::CAP_MANAGE_BOOKINGS,
				'delete_private_posts'   => KennelFlow_Vet_Capabilities::CAP_MANAGE_BOOKINGS,
				'delete_published_posts' => KennelFlow_Vet_Capabilities::CAP_MANAGE_BOOKINGS,
				'delete_others_posts'    => KennelFlow_Vet_Capabilities::CAP_MANAGE_BOOKINGS,
				'edit_private_posts'     => KennelFlow_Vet_Capabilities::CAP_MANAGE_BOOKINGS,
				'edit_published_posts'   => KennelFlow_Vet_Capabilities::CAP_MANAGE_BOOKINGS,
				'create_posts'           => KennelFlow_Vet_Capabilities::CAP_MANAGE_BOOKINGS,
			),
			'supports'        => array( 'title', 'editor' ),
			'has_archive'     => false,
			'show_in_rest'    => true,
			'rest_base'       => 'kennelflow-vet-bookings',
			'rewrite'         => false,
		);

		$post_type = kennelflow_vet_get_booking_post_type();
		if ( strlen( $post_type ) < 1 || strlen( $post_type ) > 20 ) {
			return;
		}

		register_post_type( $post_type, $args );
	}
}
