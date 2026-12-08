<?php
/**
 * Register custom post types and taxonomies.
 *
 * Pet profiles use KennelFlow Hub (`kf_pet` from KennelFlow Core). KennelFlow Vet only
 * registers rooms, bookings, and the location taxonomy (boarding stays under KennelFlow Hub).
 * Clinical EMR menus use `kfvet-clinic` (see `kfvet_get_clinic_menu_slug()`); add-on prescription CPTs should use that parent.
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

		/*
		 * Vet CPTs stay in REST for the block editor / staff tools, but must not be
		 * anonymously listable (public => false does not gate /wp/v2 published reads).
		 */
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'guard_vet_cpt_rest' ), 10, 3 );

		/**
		 * Fires after KennelFlow Vet post types and taxonomy are registered.
		 *
		 * @since 0.1.0
		 */
		do_action( 'kfvet_after_register_post_types' );
	}

	/**
	 * Whether the current user may access Vet CPT routes under `/wp/v2/kfvet-*`.
	 *
	 * Curated public catalogs use `/kennelflow-vet/v1/rooms` and `/locations`.
	 *
	 * @since 0.2.12
	 *
	 * @return bool
	 */
	public static function current_user_can_access_vet_cpt_rest() {
		$allowed = current_user_can( 'edit_posts' )
			|| current_user_can( KennelFlow_Vet_Capabilities::CAP_VIEW_BOOKINGS )
			|| current_user_can( KennelFlow_Vet_Capabilities::CAP_MANAGE_BOOKINGS )
			|| current_user_can( KennelFlow_Vet_Capabilities::CAP_READ_FACILITY )
			|| current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_EMR )
			|| current_user_can( 'manage_options' );

		/**
		 * Filter who may read/write Vet rooms/bookings via core REST.
		 * Dual-fired as `kfvet_cpt_rest_allowed` and `kennelflow_vet_cpt_rest_allowed`.
		 *
		 * @since 0.2.12
		 *
		 * @param bool $allowed Default: staff with edit_posts or Vet booking/facility caps.
		 */
		return (bool) kennelflow_vet_apply_filters( 'cpt_rest_allowed', $allowed );
	}

	/**
	 * Block unauthenticated / non-staff access to `/wp/v2/kfvet-rooms` and `/wp/v2/kfvet-bookings`.
	 *
	 * @since 0.2.12
	 *
	 * @param mixed           $result  Response to replace the requested. Default null.
	 * @param WP_REST_Server  $server  Server instance.
	 * @param WP_REST_Request $request Request used to generate the response.
	 * @return mixed|WP_Error
	 */
	public static function guard_vet_cpt_rest( $result, $server, $request ) {
		unset( $server );

		if ( null !== $result ) {
			return $result;
		}

		if ( ! $request instanceof WP_REST_Request ) {
			return $result;
		}

		$route = (string) $request->get_route();
		// WordPress matches REST routes case-insensitively, so this pattern must too.
		if ( ! preg_match( '#^/wp/v2/kfvet-(rooms|bookings)(/|$)#i', $route ) ) {
			return $result;
		}

		if ( 'OPTIONS' === $request->get_method() ) {
			return $result;
		}

		if ( self::current_user_can_access_vet_cpt_rest() ) {
			return $result;
		}

		return new WP_Error(
			'rest_forbidden',
			__( 'Sorry, you are not allowed to access KennelFlow Vet rooms or bookings via the REST API.', 'kennelflow-vet' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	/**
	 * Location taxonomy (assigned to rooms).
	 *
	 * @return void
	 */
	protected static function register_taxonomy() {
		$labels = array(
			'name'              => __( 'Clinic locations', 'kennelflow-vet' ),
			'singular_name'     => __( 'Clinic location', 'kennelflow-vet' ),
			'search_items'      => __( 'Search clinic locations', 'kennelflow-vet' ),
			'all_items'         => __( 'All clinic locations', 'kennelflow-vet' ),
			'parent_item'       => __( 'Parent clinic location', 'kennelflow-vet' ),
			'parent_item_colon' => __( 'Parent clinic location:', 'kennelflow-vet' ),
			'edit_item'         => __( 'Edit clinic location', 'kennelflow-vet' ),
			'update_item'       => __( 'Update clinic location', 'kennelflow-vet' ),
			'add_new_item'      => __( 'Add new clinic location', 'kennelflow-vet' ),
			'new_item_name'     => __( 'New clinic location name', 'kennelflow-vet' ),
			'menu_name'         => __( 'Clinic locations', 'kennelflow-vet' ),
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

		register_taxonomy( 'kfvet_location', array( 'kfvet_room' ), $args );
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
			'show_in_menu'    => kfvet_get_hub_menu_slug(),
			'menu_icon'       => 'dashicons-admin-home',
			'capability_type' => 'post',
			'map_meta_cap'    => true,
			'supports'        => array( 'title', 'editor' ),
			'has_archive'     => false,
			'show_in_rest'    => true,
			'rest_base'       => 'kfvet-rooms',
			'taxonomies'      => array( 'kfvet_location' ),
			'rewrite'         => false,
		);

		register_post_type( 'kfvet_room', $args );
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
			'show_in_menu'    => kfvet_get_hub_menu_slug(),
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
			'rest_base'       => 'kfvet-bookings',
			'rewrite'         => false,
		);

		$post_type = kennelflow_vet_get_booking_post_type();
		if ( strlen( $post_type ) < 1 || strlen( $post_type ) > 20 ) {
			return;
		}

		register_post_type( $post_type, $args );
	}
}
