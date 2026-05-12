<?php
/**
 * Main plugin bootstrap.
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Plugin
 */
class KennelFlow_Vet_Plugin {

	/**
	 * Boot hooks.
	 *
	 * @return void
	 */
	public function init() {
		KennelFlow_Vet_Admin_Legacy_Urls::init();
		KennelFlow_Vet_Roles::register_roles();

		KennelFlow_Vet_Boarding_Commerce::init();

		add_action( 'init', array( 'KennelFlow_Vet_Install', 'maybe_upgrade' ), 2 );
		if ( is_admin() ) {
			KennelFlow_Vet_Admin::init();
		}
		KennelFlow_Vet_Capabilities::init();
		if ( class_exists( 'KennelFlow_Vet_Admin_Clinical' ) ) {
			KennelFlow_Vet_Admin_Clinical::init();
		}
		KennelFlow_Vet_EMR_Audit::register_hooks();
		KennelFlow_Vet_Booking_Listener::init();
		KennelFlow_Vet_Protected_Uploads::init();
		KennelFlow_Vet_Cache::register_invalidation_hooks();
		KennelFlow_Vet_Bookings_Index::register_hooks();
		KennelFlow_Vet_Cron::init();
		KennelFlow_Vet_Cron::maybe_schedule();
		KennelFlow_Vet_Ajax::register_hooks();
		KennelFlow_Vet_Frontend::init();
		KennelFlow_Vet_Portal_Prescriptions::init();
		add_action( 'init', array( $this, 'register_content' ), 5 );
		add_action( 'rest_api_init', array( $this, 'register_rest' ) );
		// admin_menu runs before admin_init; register submenus here so Calendar and EMR screens appear.
		add_action( 'admin_menu', array( 'KennelFlow_Vet_Admin', 'register_calendar_page' ) );
		add_action( 'admin_menu', array( 'KennelFlow_Vet_Admin', 'register_booking_viewer_menu' ), 11 );
		add_action( 'admin_menu', array( 'KennelFlow_Vet_Admin', 'register_facility_settings_page' ) );
		add_action( 'admin_menu', array( 'KennelFlow_Vet_Admin', 'register_locations_page' ) );
		add_action( 'admin_menu', array( 'KennelFlow_Vet_Admin_EMR_Pages', 'register_menus' ), 12 );
		add_action( 'admin_menu', array( 'KennelFlow_Vet_Admin', 'on_admin_menus_registered' ), 999 );
		add_action( 'admin_init', array( $this, 'boot_admin' ) );

		/**
		 * Fires after Vet Press registers core hooks.
		 *
		 * @since 0.1.0
		 */
		kennelflow_vet_do_action( 'init' );

		/**
		 * Fires when the KennelFlow Vet add-on is ready (after init textdomain; replaces former plugins_loaded priority 99).
		 *
		 * @since 0.1.0
		 */
		kennelflow_vet_do_action( 'hub_ready' );
	}

	/**
	 * CPT, taxonomy, meta.
	 *
	 * @return void
	 */
	public function register_content() {
		KennelFlow_Vet_Post_Types::register();
		KennelFlow_Vet_Post_Meta::register();
	}

	/**
	 * REST API controllers.
	 *
	 * @return void
	 */
	public function register_rest() {
		$availability = new KennelFlow_Vet_REST_Availability_Controller();
		$availability->register_routes();

		$locations = new KennelFlow_Vet_REST_Locations_Controller();
		$locations->register_routes();

		$rooms = new KennelFlow_Vet_REST_Rooms_Controller();
		$rooms->register_routes();

		$bookings = new KennelFlow_Vet_REST_Bookings_Controller();
		$bookings->register_routes();

		$emr = new KennelFlow_Vet_REST_EMR_Controller();
		$emr->register_routes();

		$pets = new KennelFlow_Vet_REST_Pets_Controller();
		$pets->register_routes();

		$me = new KennelFlow_Vet_REST_Me_Controller();
		$me->register_routes();

		$facility = new KennelFlow_Vet_REST_Facility_Settings_Controller();
		$facility->register_routes();

		$boarding = new KennelFlow_Vet_REST_Boarding_Controller();
		$boarding->register_routes();

		$lab_integration = new KennelFlow_Vet_REST_Lab_Integration_Controller();
		$lab_integration->register_routes();

		$ai = new KennelFlow_Vet_REST_AI_Controller();
		$ai->register_routes();

		/**
		 * Fires after Vet Press registers REST routes.
		 *
		 * @since 0.1.0
		 */
		kennelflow_vet_do_action( 'register_rest' );
	}

	/**
	 * Load admin-only UI (meta boxes, list columns).
	 *
	 * @return void
	 */
	public function boot_admin() {
		/**
		 * Fires after Vet Press admin is bootstrapped.
		 *
		 * @since 0.1.0
		 */
		kennelflow_vet_do_action( 'admin_init' );
	}

	/**
	 * Activation: rewrite rules.
	 *
	 * @return void
	 */
	public static function activate() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';

		if ( function_exists( 'kennelflow_vet_load_textdomain' ) ) {
			kennelflow_vet_load_textdomain();
		}

		if ( ! is_plugin_active( 'kennelflow-core/kennelflow-core.php' ) ) {
			deactivate_plugins( KENNELFLOW_VET_PLUGIN_BASENAME, true );
			wp_die(
				esc_html__( 'KennelFlow Vet requires KennelFlow Core. Please install and activate KennelFlow Core first.', 'kennelflow-vet' ),
				esc_html__( 'Plugin dependency', 'kennelflow-vet' ),
				array( 'back_link' => true )
			);
		}

		KennelFlow_Vet_Roles::register_roles();
		KennelFlow_Vet_Install::install();
		KennelFlow_Vet_Post_Types::register();
		KennelFlow_Vet_Cron::maybe_schedule();
		flush_rewrite_rules();

		/**
		 * Fires on plugin activation.
		 *
		 * @since 0.1.0
		 */
		kennelflow_vet_do_action( 'activate' );
	}

	/**
	 * Deactivation.
	 *
	 * @return void
	 */
	public static function deactivate() {
		KennelFlow_Vet_Cron::unschedule();
		flush_rewrite_rules();

		/**
		 * Fires on plugin deactivation.
		 *
		 * @since 0.1.0
		 */
		kennelflow_vet_do_action( 'deactivate' );
	}
}
