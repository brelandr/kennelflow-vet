<?php
/**
 * Consistent KennelFlow Vet hook helpers (`kennelflow_vet_*`).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * @param string $tag_suffix Suffix after `kennelflow_vet_`.
 * @param mixed  ...$args     Arguments.
 * @return void
 */
function kennelflow_vet_do_action( $tag_suffix, ...$args ) {
	do_action( 'kennelflow_vet_' . $tag_suffix, ...$args );
}

/**
 * @param string $tag_suffix Suffix.
 * @param mixed  $value      Value.
 * @param mixed  ...$args    Extra.
 * @return mixed
 */
function kennelflow_vet_apply_filters( $tag_suffix, $value, ...$args ) {
	return apply_filters( 'kennelflow_vet_' . $tag_suffix, $value, ...$args );
}
