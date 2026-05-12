<?php
/**
 * Parse CSV uploads for migration (headers + rows).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Import_Csv
 */
class KennelFlow_Vet_Import_Csv {

	/**
	 * Max file size (bytes).
	 */
	const MAX_BYTES = 2097152;

	/**
	 * Max data rows per run.
	 */
	const MAX_ROWS = 2000;

	/**
	 * Parse a local file path (UTF-8; first row = headers). Rows are split on line breaks;
	 * quoted fields must not contain raw newline characters.
	 *
	 * @param string $path Absolute path.
	 * @return array|WP_Error {
	 *     @type string[] $headers Column headers (trimmed).
	 *     @type array[]  $rows    List of associative arrays header => cell.
	 * }
	 */
	public static function parse_file( $path ) {
		$path = (string) $path;
		if ( '' === $path ) {
			return new WP_Error( 'kennelflow_vet_csv_read', __( 'Could not read the CSV file.', 'kennelflow-vet' ) );
		}

		global $wp_filesystem;
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( ! $wp_filesystem ) {
			$fs_ok = WP_Filesystem();
			if ( ! $fs_ok || ! is_object( $wp_filesystem ) ) {
				return new WP_Error( 'kennelflow_vet_csv_fs', __( 'Could not initialize the filesystem.', 'kennelflow-vet' ) );
			}
		}
		if ( ! $wp_filesystem->exists( $path ) ) {
			return new WP_Error( 'kennelflow_vet_csv_read', __( 'Could not read the CSV file.', 'kennelflow-vet' ) );
		}

		// Full-file read: cells must not contain raw line breaks (typical migration CSV).
		$raw = $wp_filesystem->get_contents( $path );
		if ( false === $raw ) {
			return new WP_Error( 'kennelflow_vet_csv_read', __( 'Could not read the CSV file.', 'kennelflow-vet' ) );
		}

		if ( strlen( $raw ) > self::MAX_BYTES ) {
			return new WP_Error( 'kennelflow_vet_csv_large', __( 'CSV file is too large.', 'kennelflow-vet' ) );
		}

		$normalized = str_replace( array( "\r\n", "\r" ), "\n", $raw );
		$lines      = explode( "\n", $normalized );
		$header     = isset( $lines[0] ) ? str_getcsv( (string) $lines[0] ) : false;
		if ( false === $header || ! is_array( $header ) || array() === $header ) {
			return new WP_Error( 'kennelflow_vet_csv_header', __( 'CSV must have a header row.', 'kennelflow-vet' ) );
		}

		$headers = array();
		foreach ( $header as $h ) {
			$headers[] = sanitize_text_field( trim( (string) $h ) );
		}

		$rows  = array();
		$count = 0;
		$total = count( $lines );
		for ( $li = 1; $li < $total; ++$li ) {
			$line = isset( $lines[ $li ] ) ? (string) $lines[ $li ] : '';
			if ( '' === trim( $line ) ) {
				continue;
			}
			$data = str_getcsv( $line );
			if ( ! is_array( $data ) ) {
				continue;
			}
			$row = array();
			foreach ( $headers as $i => $key ) {
				if ( '' === $key ) {
					continue;
				}
				$cell        = isset( $data[ $i ] ) ? $data[ $i ] : '';
				$row[ $key ] = is_string( $cell ) ? $cell : '';
			}
			if ( self::row_is_empty( $row ) ) {
				continue;
			}
			$rows[] = $row;
			++$count;
			if ( $count >= self::MAX_ROWS ) {
				break;
			}
		}

		return array(
			'headers' => $headers,
			'rows'    => $rows,
		);
	}

	/**
	 * Whether a row has any non-empty value.
	 *
	 * @param array $row Row.
	 * @return bool
	 */
	protected static function row_is_empty( $row ) {
		if ( ! is_array( $row ) ) {
			return true;
		}
		foreach ( $row as $v ) {
			if ( is_string( $v ) && '' !== trim( $v ) ) {
				return false;
			}
		}
		return true;
	}
}
