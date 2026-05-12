<?php
/**
 * Copy this file to: wp-content/mu-plugins/doing-it-wrong-trace.php
 *
 * When WordPress logs "map_meta_cap was called incorrectly" (read_post/delete_post without a post ID),
 * core fires _doing_it_wrong(), which runs the **doing_it_wrong_run** action (not "doing_it_wrong" — renamed in core).
 *
 * Requires WP_DEBUG and WP_DEBUG_LOG. Remove this file when finished debugging.
 *
 * @package KennelFlow_Vet (dev helper — not loaded by the plugin)
 */

defined( 'ABSPATH' ) || exit;

/**
 * Write to the same log file WordPress uses (wp-content/debug.log when WP_DEBUG_LOG is true).
 *
 * @param string $message Log line.
 * @return void
 */
function kennelflow_vet_mu_debug_log( $message ) {
	if ( ! defined( 'WP_DEBUG_LOG' ) || ! WP_DEBUG_LOG ) {
		return;
	}
	if ( function_exists( 'wp_debug_log' ) ) {
		wp_debug_log( $message );
		return;
	}
	// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Dev-only MU fallback when wp_debug_log is unavailable.
	error_log( $message );
}

/**
 * Format stack frames after the innermost map_meta_cap() call.
 *
 * @return string
 */
function kennelflow_vet_mu_trace_after_map_meta_cap() {
	// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- Dev-only MU stack trace for map_meta_cap _doing_it_wrong debugging.
	$bt = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 35 );

	$start = 0;
	foreach ( $bt as $i => $frame ) {
		if ( isset( $frame['function'] ) && 'map_meta_cap' === $frame['function'] ) {
			$start = $i + 1;
			break;
		}
	}

	$lines  = array();
	$max    = 12;
	$bt_len = count( $bt );
	$i      = $start;
	$n      = 0;
	while ( $i < $bt_len && $n < $max ) {
		$f = $bt[ $i ];
		++$i;
		++$n;

		$fn = isset( $f['function'] ) ? $f['function'] : '?';
		if ( isset( $f['class'] ) ) {
			$type = isset( $f['type'] ) ? $f['type'] : '::';
			$fn   = $f['class'] . $type . $fn;
		}

		$file = isset( $f['file'] ) ? str_replace( '\\', '/', str_replace( ABSPATH, '', $f['file'] ) ) : '?';
		$line = isset( $f['line'] ) ? (int) $f['line'] : 0;

		$lines[] = $fn . ' @ ' . $file . ':' . $line;
	}

	return implode( ' <- ', $lines );
}

/**
 * Shared handler for _doing_it_wrong() notices.
 *
 * @param string $function_name Function name passed to _doing_it_wrong().
 * @param string $message       Message.
 * @param string $version       Version string.
 * @return void
 */
function kennelflow_vet_mu_on_doing_it_wrong( $function_name, $message, $version ) {
	if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG || ! defined( 'WP_DEBUG_LOG' ) || ! WP_DEBUG_LOG ) {
		return;
	}

	$message_plain = is_string( $message ) ? wp_strip_all_tags( $message ) : '';

	// Core uses __FUNCTION__ === 'map_meta_cap' for read_post/delete_post without post ID (WP 6.1+).
	$is_map_meta = is_string( $function_name ) && 'map_meta_cap' === $function_name;

	$needles = array( 'read_post', 'delete_post', 'edit_post', 'WP_Abilities_Registry' );
	$match   = $is_map_meta;
	if ( ! $match ) {
		foreach ( $needles as $needle ) {
			if ( false !== strpos( $message_plain, $needle ) ) {
				$match = true;
				break;
			}
		}
	}

	if ( ! $match ) {
		return;
	}

	$callee_chain = kennelflow_vet_mu_trace_after_map_meta_cap();

	kennelflow_vet_mu_debug_log(
		sprintf(
			'[doing_it_wrong trace] function=%s version=%s message=%s callers=%s',
			is_string( $function_name ) ? $function_name : '(unknown)',
			is_string( $version ) ? $version : '',
			$message_plain,
			$callee_chain
		)
	);
}

// WordPress 6.3+ fires this (see _doing_it_wrong() in wp-includes/functions.php).
add_action( 'doing_it_wrong_run', 'kennelflow_vet_mu_on_doing_it_wrong', 10, 3 );

// Older docs referred to "doing_it_wrong"; hook it if something still dispatches it.
add_action( 'doing_it_wrong', 'kennelflow_vet_mu_on_doing_it_wrong', 10, 3 );

add_action(
	'muplugins_loaded',
	static function () {
		kennelflow_vet_mu_debug_log( '[doing-it-wrong-trace MU] loaded — look for [doing_it_wrong trace] lines after reproducing the notice.' );
	},
	0
);
