<?php
/**
 * Hook aliases for KennelFlow Vet add-on extensions.
 *
 * Prefer `kennelflow_vet_do_action()` / `kennelflow_vet_apply_filters()` so listeners may use either `kfvet_*` or `kennelflow_vet_*`.
 *
 * Plugin-owned identifiers use the `kfvet_*` prefix in code and schema.
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Fire extension hooks under unified (`kfvet_*`) and canonical (`kennelflow_vet_*`) tags.
 *
 * @param string $tag_suffix Suffix after hook prefix.
 * @param mixed  ...$args     Arguments.
 * @return void
 */
function kennelflow_vet_do_action( $tag_suffix, ...$args ) {
	do_action( 'kfvet_' . $tag_suffix, ...$args );
	do_action( 'kennelflow_vet_' . $tag_suffix, ...$args );
}

/**
 * Apply filters under unified then canonical hook tags (`kfvet_*` then `kennelflow_vet_*`).
 *
 * @param string $tag_suffix Suffix after hook prefix.
 * @param mixed  $value      Value.
 * @param mixed  ...$args    Extra arguments.
 * @return mixed
 */
function kennelflow_vet_apply_filters( $tag_suffix, $value, ...$args ) {
	$value = apply_filters( 'kfvet_' . $tag_suffix, $value, ...$args );
	return apply_filters( 'kennelflow_vet_' . $tag_suffix, $value, ...$args );
}
