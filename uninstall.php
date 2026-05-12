<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * @package VetPress
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Intentionally does not delete posts or meta. Extend here if you add an opt-in cleanup setting.
