<?php
/**
 * PSR-style autoload for KennelFlow_Vet_* classes.
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Autoloader
 */
class KennelFlow_Vet_Autoloader {

	/**
	 * Register spl autoload.
	 *
	 * @return void
	 */
	public static function register() {
		spl_autoload_register( array( __CLASS__, 'autoload' ) );
	}

	/**
	 * Autoload handler.
	 *
	 * @param string $class_name Class name.
	 * @return void
	 */
	public static function autoload( $class_name ) {
		if ( 0 !== strpos( $class_name, 'KennelFlow_Vet_' ) ) {
			return;
		}

		$relative = substr( $class_name, strlen( 'KennelFlow_Vet_' ) );
		$slug     = strtolower( str_replace( '_', '-', $relative ) );
		$file     = 'class-kennelflow-vet-' . $slug . '.php';

		$paths = array(
			KENNELFLOW_VET_PLUGIN_DIR . 'includes/' . $file,
			KENNELFLOW_VET_PLUGIN_DIR . 'includes/admin/' . $file,
			KENNELFLOW_VET_PLUGIN_DIR . 'includes/post-types/' . $file,
			KENNELFLOW_VET_PLUGIN_DIR . 'includes/meta/' . $file,
			KENNELFLOW_VET_PLUGIN_DIR . 'includes/rest/' . $file,
		);

		foreach ( $paths as $path ) {
			if ( is_readable( $path ) ) {
				require_once $path;
				return;
			}
		}
	}
}
