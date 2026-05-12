<?php
/**
 * Parse CSV / JSON lab exports and insert into kennelflow_vet_emr_lab_results.
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_EMR_Lab_Importer
 */
class KennelFlow_Vet_EMR_Lab_Importer {

	/**
	 * Import payload for one pet.
	 *
	 * @param int    $pet_post_id Target pet.
	 * @param string $format_slug generic_csv|generic_json|idexx_csv (idexx uses same parser as generic with column map filter).
	 * @param string $payload     Raw file body.
	 * @return int|WP_Error Number of rows inserted.
	 */
	public static function import( $pet_post_id, $format_slug, $payload ) {
		$pet_post_id = absint( $pet_post_id );
		if ( $pet_post_id < 1 || 'kf_pet' !== get_post_type( $pet_post_id ) ) {
			return new WP_Error( 'kennelflow_vet_bad_pet', __( 'Invalid pet.', 'kennelflow-vet' ) );
		}

		$format_slug = sanitize_key( (string) $format_slug );
		if ( '' === $format_slug ) {
			$format_slug = 'generic_csv';
		}

		$payload = (string) $payload;
		if ( strlen( $payload ) > 500000 ) {
			return new WP_Error( 'kennelflow_vet_lab_too_large', __( 'Import data is too large.', 'kennelflow-vet' ) );
		}

		if ( ! current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_EMR ) ) {
			return new WP_Error( 'kennelflow_vet_forbidden', __( 'You are not allowed to import lab data.', 'kennelflow-vet' ) );
		}

		$rows = null;
		if ( 'generic_json' === $format_slug || 'antech_json' === $format_slug ) {
			$rows = self::parse_generic_json( $payload );
		} else {
			$rows = self::parse_generic_csv( $payload );
		}

		if ( is_wp_error( $rows ) ) {
			return $rows;
		}

		/**
		 * Filters normalized lab rows before insert.
		 *
		 * @since 0.1.0
		 *
		 * @param array[] $rows        List of associative arrays.
		 * @param string  $format_slug Import format.
		 * @param int     $pet_post_id Pet ID.
		 */
		$rows = apply_filters( 'kennelflow_vet_lab_import_rows', $rows, $format_slug, $pet_post_id );
		if ( ! is_array( $rows ) ) {
			return new WP_Error( 'kennelflow_vet_lab_bad_rows', __( 'Lab import produced no rows.', 'kennelflow-vet' ) );
		}

		$inserted = 0;
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$row_pet = 0;
			if ( isset( $row['pet_post_id'] ) ) {
				$row_pet = absint( $row['pet_post_id'] );
			} elseif ( isset( $row['pet_id'] ) ) {
				$row_pet = absint( $row['pet_id'] );
			}
			$target = $row_pet > 0 ? $row_pet : $pet_post_id;
			if ( $target < 1 || 'kf_pet' !== get_post_type( $target ) ) {
				continue;
			}

			$mapped = self::map_row_to_insert( $row, $format_slug, $target );
			if ( is_wp_error( $mapped ) ) {
				continue;
			}

			$r = KennelFlow_Vet_EMR_Lab_Results::insert( $mapped );
			if ( ! is_wp_error( $r ) ) {
				++$inserted;
			}
		}

		if ( $inserted < 1 ) {
			return new WP_Error( 'kennelflow_vet_lab_nothing_imported', __( 'No valid lab rows were imported.', 'kennelflow-vet' ) );
		}

		return $inserted;
	}

	/**
	 * Map a normalized row to insert args.
	 *
	 * @param array  $row         Row.
	 * @param string $format_slug Format.
	 * @param int    $pet_post_id Pet ID.
	 * @return array|WP_Error
	 */
	public static function map_row_to_insert( $row, $format_slug, $pet_post_id ) {
		$name = '';
		if ( ! empty( $row['analyte_name'] ) ) {
			$name = (string) $row['analyte_name'];
		} elseif ( ! empty( $row['test_name'] ) ) {
			$name = (string) $row['test_name'];
		} elseif ( ! empty( $row['name'] ) ) {
			$name = (string) $row['name'];
		} elseif ( ! empty( $row['analyte'] ) ) {
			$name = (string) $row['analyte'];
		}

		$name = sanitize_text_field( $name );
		if ( '' === $name ) {
			return new WP_Error( 'kennelflow_vet_lab_skip', __( 'Skip row.', 'kennelflow-vet' ) );
		}

		$val = '';
		if ( isset( $row['value_text'] ) ) {
			$val = (string) $row['value_text'];
		} elseif ( isset( $row['result'] ) ) {
			$val = (string) $row['result'];
		} elseif ( isset( $row['value'] ) ) {
			$val = (string) $row['value'];
		}

		$code = isset( $row['analyte_code'] ) ? sanitize_text_field( (string) $row['analyte_code'] ) : '';
		if ( '' === $code && isset( $row['code'] ) ) {
			$code = sanitize_text_field( (string) $row['code'] );
		}

		$unit = isset( $row['unit'] ) ? sanitize_text_field( (string) $row['unit'] ) : '';

		$ref = '';
		if ( isset( $row['reference_text'] ) ) {
			$ref = (string) $row['reference_text'];
		} elseif ( isset( $row['reference_range'] ) ) {
			$ref = (string) $row['reference_range'];
		} elseif ( isset( $row['reference'] ) ) {
			$ref = (string) $row['reference'];
		}

		$flag = isset( $row['flag'] ) ? sanitize_key( (string) $row['flag'] ) : '';

		$collected = isset( $row['collected_gmt'] ) ? $row['collected_gmt'] : ( isset( $row['collected'] ) ? $row['collected'] : null );
		$reported  = isset( $row['reported_gmt'] ) ? $row['reported_gmt'] : ( isset( $row['reported'] ) ? $row['reported'] : null );

		$args = array(
			'pet_post_id'    => $pet_post_id,
			'format_slug'    => $format_slug,
			'analyte_name'   => $name,
			'analyte_code'   => $code,
			'value_text'     => sanitize_text_field( $val ),
			'unit'           => $unit,
			'reference_text' => sanitize_text_field( $ref ),
			'flag'           => $flag,
			'collected_gmt'  => $collected,
			'reported_gmt'   => $reported,
			'raw_json'       => $row,
		);

		/**
		 * Filters a single mapped lab row before insert.
		 *
		 * @param array  $args        Insert args for KennelFlow_Vet_EMR_Lab_Results::insert().
		 * @param string $format_slug Format slug.
		 */
		$args = apply_filters( 'kennelflow_vet_lab_import_mapped_row', $args, $format_slug );
		if ( ! is_array( $args ) || empty( $args['analyte_name'] ) ) {
			return new WP_Error( 'kennelflow_vet_lab_skip', __( 'Skip row.', 'kennelflow-vet' ) );
		}

		return $args;
	}

	/**
	 * Parse CSV with header row into list of associative arrays.
	 *
	 * @param string $csv_raw Raw CSV.
	 * @return array[]|WP_Error
	 */
	public static function parse_generic_csv( $csv_raw ) {
		$csv_raw = str_replace( "\r\n", "\n", (string) $csv_raw );
		$csv_raw = str_replace( "\r", "\n", $csv_raw );
		$lines   = explode( "\n", $csv_raw );
		$lines   = array_filter( $lines, 'strlen' );
		$lines   = array_values( $lines );
		if ( count( $lines ) < 2 ) {
			return new WP_Error( 'kennelflow_vet_lab_csv_short', __( 'CSV must include a header row and at least one data row.', 'kennelflow-vet' ) );
		}

		$header = str_getcsv( array_shift( $lines ) );
		$header = array_map(
			static function ( $h ) {
				return strtolower( trim( (string) $h ) );
			},
			$header
		);

		$out = array();
		foreach ( $lines as $line ) {
			if ( '' === trim( $line ) ) {
				continue;
			}
			$cols = str_getcsv( $line );
			$row  = array();
			foreach ( $header as $i => $key ) {
				if ( '' === $key ) {
					continue;
				}
				$row[ $key ] = isset( $cols[ $i ] ) ? $cols[ $i ] : '';
			}
			$out[] = $row;
		}

		return $out;
	}

	/**
	 * Parse JSON into list of row arrays.
	 *
	 * @param string $json_raw JSON body.
	 * @return array[]|WP_Error
	 */
	public static function parse_generic_json( $json_raw ) {
		$data = json_decode( (string) $json_raw, true );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $data ) ) {
			return new WP_Error( 'kennelflow_vet_lab_json', __( 'Invalid JSON.', 'kennelflow-vet' ) );
		}

		$rows = array();
		if ( isset( $data['results'] ) && is_array( $data['results'] ) ) {
			$rows = $data['results'];
		} elseif ( isset( $data['tests'] ) && is_array( $data['tests'] ) ) {
			$rows = $data['tests'];
		} elseif ( isset( $data['panels'] ) && is_array( $data['panels'] ) ) {
			foreach ( $data['panels'] as $panel ) {
				if ( is_array( $panel ) && isset( $panel['tests'] ) && is_array( $panel['tests'] ) ) {
					foreach ( $panel['tests'] as $t ) {
						$rows[] = $t;
					}
				}
			}
		} elseif ( isset( $data[0] ) ) {
			$rows = $data;
		} else {
			$rows = array( $data );
		}

		$normalized = array();
		foreach ( $rows as $r ) {
			if ( is_array( $r ) ) {
				$normalized[] = $r;
			}
		}

		if ( empty( $normalized ) ) {
			return new WP_Error( 'kennelflow_vet_lab_json_empty', __( 'No lab rows found in JSON.', 'kennelflow-vet' ) );
		}

		return $normalized;
	}
}
