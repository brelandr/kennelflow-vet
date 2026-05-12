<?php
/**
 * Plugin Name:       KennelFlow Vet
 * Plugin URI:        https://wordpress.org/plugins/kennelflow-vet/
 * Description:       Clinical foundation: patients, rooms, locations, and bookings with availability checks and REST API.
 * Version:           0.1.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            LandTech Web Designs
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kennelflow-vet
 * Requires Plugins:  kennelflow-core
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

define( 'KENNELFLOW_VET_VERSION', '0.1.0' );
define( 'KENNELFLOW_VET_PLUGIN_FILE', __FILE__ );
define( 'KENNELFLOW_VET_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'KENNELFLOW_VET_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'KENNELFLOW_VET_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Load translations at init priority 0 (WordPress 6.7+: avoid _load_textdomain_just_in_time before init).
 *
 * @return void
 */
function kennelflow_vet_load_textdomain() {
	// phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- Explicit load avoids _load_textdomain_just_in_time before init (WP 6.7+).
	load_plugin_textdomain( 'kennelflow-vet', false, dirname( KENNELFLOW_VET_PLUGIN_BASENAME ) . '/languages' );
}
add_action( 'init', 'kennelflow_vet_load_textdomain', 0 );

require_once KENNELFLOW_VET_PLUGIN_DIR . 'includes/class-kennelflow-vet-autoloader.php';

KennelFlow_Vet_Autoloader::register();

require_once KENNELFLOW_VET_PLUGIN_DIR . 'includes/functions-kennelflow-vet.php';
require_once KENNELFLOW_VET_PLUGIN_DIR . 'includes/hook-aliases-kennelflow-vet.php';

/**
 * Returns the main plugin instance.
 *
 * @return KennelFlow_Vet_Plugin
 */
function kennelflow_vet() {
	static $instance = null;
	if ( null === $instance ) {
		$instance = new KennelFlow_Vet_Plugin();
	}
	return $instance;
}

/**
 * Legacy alias.
 *
 * @return KennelFlow_Vet_Plugin
 */
function vetpress() {
	return kennelflow_vet();
}

/**
 * Boot only when KennelFlow Core (Hub) is active.
 *
 * @return void
 */
function kennelflow_vet_load() {
	if ( ! defined( 'LTKF_CORE_VERSION' ) ) {
		add_action( 'admin_notices', 'kennelflow_vet_notice_kf_core_required' );
		return;
	}

	add_action( 'init', 'kennelflow_vet_boot', 1 );
}

/**
 * @return void
 */
function kennelflow_vet_boot() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;

	kennelflow_vet()->init();
}
add_action( 'plugins_loaded', 'kennelflow_vet_load', 5 );

/**
 * Admin notice when KennelFlow Core is missing.
 *
 * @return void
 */
function kennelflow_vet_notice_kf_core_required() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	if ( defined( 'LTKF_CORE_VERSION' ) ) {
		return;
	}

	printf(
		'<div class="notice notice-error"><p>%s</p></div>',
		esc_html__( 'KennelFlow Vet requires KennelFlow Core to be installed and active.', 'kennelflow-vet' )
	);
}

register_activation_hook( KENNELFLOW_VET_PLUGIN_FILE, array( 'KennelFlow_Vet_Plugin', 'activate' ) );
register_deactivation_hook( KENNELFLOW_VET_PLUGIN_FILE, array( 'KennelFlow_Vet_Plugin', 'deactivate' ) );
