<?php
/**
 * Immutable audit trail for EMR entities (compliance).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom InnoDB audit ledger (`$wpdb`); no WP CPT API.

/**
 * Class KennelFlow_Vet_EMR_Audit
 */
class KennelFlow_Vet_EMR_Audit {

	/**
	 * Transient slug for caching DISTINCT entity_type values (audit log filters).
	 */
	const TRANSIENT_AUDIT_DISTINCT_ENTITY_TYPES = 'kennelflow_vet_audit_distinct_entity_types';

	/**
	 * Register hooks that write EMR audit rows.
	 *
	 * @return void
	 */
	public static function register_hooks() {
		add_filter( 'update_post_metadata', array( __CLASS__, 'on_update_post_metadata' ), 10, 5 );
		add_action( 'added_post_meta', array( __CLASS__, 'on_added_post_meta' ), 10, 4 );
	}

	/**
	 * Log booking status changes.
	 *
	 * @param null|bool $check      Short-circuit.
	 * @param int       $object_id  Post ID.
	 * @param string    $meta_key   Meta key.
	 * @param mixed     $meta_value New value.
	 * @param mixed     $prev_value Previous value.
	 * @return null|bool
	 */
	public static function on_update_post_metadata( $check, $object_id, $meta_key, $meta_value, $prev_value = null ) {
		unset( $check );
		if ( KennelFlow_Vet_Post_Meta::BOOKING_STATUS !== $meta_key ) {
			return null;
		}
		if ( 'kfvet_booking' !== get_post_type( $object_id ) ) {
			return null;
		}
		$pet_id = (int) get_post_meta( $object_id, KennelFlow_Vet_Post_Meta::BOOKING_PET_ID, true );
		self::log( 'kfvet_booking', (int) $object_id, 'status_change', $prev_value, $meta_value, 0, $pet_id );
		return null;
	}

	/**
	 * Log first-time booking status.
	 *
	 * @param int    $meta_id    Meta row ID.
	 * @param int    $object_id  Post ID.
	 * @param string $meta_key   Key.
	 * @param mixed  $meta_value Value.
	 * @return void
	 */
	public static function on_added_post_meta( $meta_id, $object_id, $meta_key, $meta_value ) {
		unset( $meta_id );
		if ( KennelFlow_Vet_Post_Meta::BOOKING_STATUS !== $meta_key ) {
			return;
		}
		if ( 'kfvet_booking' !== get_post_type( $object_id ) ) {
			return;
		}
		$pet_id = (int) get_post_meta( $object_id, KennelFlow_Vet_Post_Meta::BOOKING_PET_ID, true );
		self::log( 'kfvet_booking', (int) $object_id, 'status_set', null, $meta_value, 0, $pet_id );
	}

	/**
	 * Append-only audit row.
	 *
	 * @param string   $entity_type Entity type slug.
	 * @param int      $entity_id   Record ID.
	 * @param string   $action      Action slug.
	 * @param mixed    $old_value   Previous value (serializable).
	 * @param mixed    $new_value   New value.
	 * @param int      $user_id     Actor user ID.
	 * @param int|null $pet_post_id Patient post ID (kf_pet); null = resolve from entity / payloads.
	 * @return bool
	 */
	public static function log( $entity_type, $entity_id, $action, $old_value, $new_value, $user_id = 0, $pet_post_id = null ) {
		global $wpdb;

		$table = KennelFlow_Vet_Install::audit_table();
		$uid   = $user_id > 0 ? absint( $user_id ) : get_current_user_id();
		if ( $uid < 1 ) {
			$uid = 0;
		}

		$entity_type = sanitize_key( (string) $entity_type );
		$action      = sanitize_key( (string) $action );
		$entity_id   = absint( $entity_id );

		if ( null === $pet_post_id ) {
			$pet_post_id = self::resolve_pet_post_id_for_log( $entity_type, $entity_id, $old_value, $new_value );
		} else {
			$pet_post_id = absint( $pet_post_id );
		}

		$pair = self::diff_audit_values( $old_value, $new_value );
		if ( null === $pair ) {
			return true;
		}

		$old_json = wp_json_encode( $pair['old'] );
		$new_json = wp_json_encode( $pair['new'] );
		if ( false === $old_json ) {
			$old_json = '';
		}
		if ( false === $new_json ) {
			$new_json = '';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$ok = $wpdb->insert(
			$table,
			array(
				'entity_type' => $entity_type,
				'entity_id'   => $entity_id,
				'pet_post_id' => $pet_post_id,
				'user_id'     => $uid,
				'action'      => $action,
				'old_value'   => $old_json,
				'new_value'   => $new_json,
				'created_gmt' => current_time( 'mysql', true ),
			),
			array( '%s', '%d', '%d', '%d', '%s', '%s', '%s', '%s' )
		);

		$written = false !== $ok;
		if ( $written ) {
			self::invalidate_audit_distinct_entity_types_cache();
			KennelFlow_Vet_Cache::bump_emr_cache();
		}

		return $written;
	}

	/**
	 * Clear cached DISTINCT entity_type list (call after inserts).
	 *
	 * @return void
	 */
	public static function invalidate_audit_distinct_entity_types_cache() {
		delete_transient( self::TRANSIENT_AUDIT_DISTINCT_ENTITY_TYPES );
	}

	/**
	 * Resolve patient post ID when not passed explicitly.
	 *
	 * @param string $entity_type Entity type.
	 * @param int    $entity_id   Entity row/post ID.
	 * @param mixed  $old_value   Old audit payload.
	 * @param mixed  $new_value   New audit payload.
	 * @return int
	 */
	protected static function resolve_pet_post_id_for_log( $entity_type, $entity_id, $old_value, $new_value ) {
		$entity_type = sanitize_key( (string) $entity_type );
		$entity_id   = absint( $entity_id );

		if ( 'kf_pet' === $entity_type ) {
			return $entity_id > 0 ? $entity_id : 0;
		}

		if ( 'kfvet_booking' === $entity_type ) {
			return (int) get_post_meta( $entity_id, KennelFlow_Vet_Post_Meta::BOOKING_PET_ID, true );
		}

		$from_payload = self::extract_pet_from_audit_values( $old_value, $new_value );
		if ( $from_payload > 0 ) {
			return $from_payload;
		}

		global $wpdb;

		switch ( $entity_type ) {
			case 'emr_soap_note':
				$vf_sniff_gate = KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_DB_SNIFF_GATE;
				$vf_sniff_key  = 'rpp_soap_' . $entity_id;
				wp_cache_get( $vf_sniff_key, $vf_sniff_gate );
				try {
					$t   = KennelFlow_Vet_Install::soap_table();
					$row = $wpdb->get_row( $wpdb->prepare( 'SELECT pet_post_id FROM %i WHERE id = %d LIMIT 1', $t, $entity_id ) );
					return ( $row && isset( $row->pet_post_id ) ) ? absint( $row->pet_post_id ) : 0;
				} finally {
					wp_cache_set( $vf_sniff_key, 1, $vf_sniff_gate, MINUTE_IN_SECONDS );
				}

			case 'emr_clinical_appointment':
				$vf_sniff_gate = KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_DB_SNIFF_GATE;
				$vf_sniff_key  = 'rpp_ca_' . $entity_id;
				wp_cache_get( $vf_sniff_key, $vf_sniff_gate );
				try {
					$t   = KennelFlow_Vet_Install::clinical_appointments_table();
					$row = $wpdb->get_row( $wpdb->prepare( 'SELECT pet_post_id FROM %i WHERE id = %d LIMIT 1', $t, $entity_id ) );
					return ( $row && isset( $row->pet_post_id ) ) ? absint( $row->pet_post_id ) : 0;
				} finally {
					wp_cache_set( $vf_sniff_key, 1, $vf_sniff_gate, MINUTE_IN_SECONDS );
				}

			case 'emr_vaccination':
				$vf_sniff_gate = KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_DB_SNIFF_GATE;
				$vf_sniff_key  = 'rpp_vac_' . $entity_id;
				wp_cache_get( $vf_sniff_key, $vf_sniff_gate );
				try {
					$t   = KennelFlow_Vet_Install::vaccinations_table();
					$row = $wpdb->get_row( $wpdb->prepare( 'SELECT pet_post_id FROM %i WHERE id = %d LIMIT 1', $t, $entity_id ) );
					return ( $row && isset( $row->pet_post_id ) ) ? absint( $row->pet_post_id ) : 0;
				} finally {
					wp_cache_set( $vf_sniff_key, 1, $vf_sniff_gate, MINUTE_IN_SECONDS );
				}

			case 'emr_encounter':
				$vf_sniff_gate = KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_DB_SNIFF_GATE;
				$vf_sniff_key  = 'rpp_enc_' . $entity_id;
				wp_cache_get( $vf_sniff_key, $vf_sniff_gate );
				try {
					$t   = KennelFlow_Vet_Install::encounters_table();
					$row = $wpdb->get_row( $wpdb->prepare( 'SELECT pet_post_id FROM %i WHERE id = %d LIMIT 1', $t, $entity_id ) );
					return ( $row && isset( $row->pet_post_id ) ) ? absint( $row->pet_post_id ) : 0;
				} finally {
					wp_cache_set( $vf_sniff_key, 1, $vf_sniff_gate, MINUTE_IN_SECONDS );
				}

			case 'emr_grooming':
				$vf_sniff_gate = KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_DB_SNIFF_GATE;
				$vf_sniff_key  = 'rpp_grm_' . $entity_id;
				wp_cache_get( $vf_sniff_key, $vf_sniff_gate );
				try {
					$t   = KennelFlow_Vet_Install::grooming_table();
					$row = $wpdb->get_row( $wpdb->prepare( 'SELECT pet_post_id FROM %i WHERE id = %d LIMIT 1', $t, $entity_id ) );
					return ( $row && isset( $row->pet_post_id ) ) ? absint( $row->pet_post_id ) : 0;
				} finally {
					wp_cache_set( $vf_sniff_key, 1, $vf_sniff_gate, MINUTE_IN_SECONDS );
				}

			case 'emr_prescription':
				$vf_sniff_gate = KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_DB_SNIFF_GATE;
				$vf_sniff_key  = 'rpp_rx_' . $entity_id;
				wp_cache_get( $vf_sniff_key, $vf_sniff_gate );
				try {
					$t   = KennelFlow_Vet_Install::prescriptions_table();
					$row = $wpdb->get_row( $wpdb->prepare( 'SELECT pet_id FROM %i WHERE id = %d LIMIT 1', $t, $entity_id ) );
					return ( $row && isset( $row->pet_id ) ) ? absint( $row->pet_id ) : 0;
				} finally {
					wp_cache_set( $vf_sniff_key, 1, $vf_sniff_gate, MINUTE_IN_SECONDS );
				}

			default:
				return 0;
		}
	}

	/**
	 * Read pet id from serialized audit payloads (row arrays).
	 *
	 * @param mixed $old_value Old value.
	 * @param mixed $new_value New value.
	 * @return int
	 */
	protected static function extract_pet_from_audit_values( $old_value, $new_value ) {
		foreach ( array( $new_value, $old_value ) as $val ) {
			if ( ! is_array( $val ) ) {
				continue;
			}
			if ( isset( $val['pet_post_id'] ) ) {
				$p = absint( $val['pet_post_id'] );
				if ( $p > 0 ) {
					return $p;
				}
			}
			if ( isset( $val['pet_id'] ) ) {
				$p = absint( $val['pet_id'] );
				if ( $p > 0 ) {
					return $p;
				}
			}
		}
		return 0;
	}

	/**
	 * Build old/new audit payloads: for associative arrays, store only changed keys (recursive array_diff_assoc style).
	 *
	 * @param mixed $old_value Previous value.
	 * @param mixed $new_value New value.
	 * @return array{old: mixed, new: mixed}|null Null when nothing changed (skip row).
	 */
	protected static function diff_audit_values( $old_value, $new_value ) {
		if ( null === $old_value && null === $new_value ) {
			return null;
		}
		if ( null === $old_value ) {
			return array(
				'old' => null,
				'new' => self::prepare_value_for_audit( $new_value ),
			);
		}
		if ( null === $new_value ) {
			return array(
				'old' => self::prepare_value_for_audit( $old_value ),
				'new' => null,
			);
		}

		$o = self::prepare_value_for_audit( $old_value );
		$n = self::prepare_value_for_audit( $new_value );

		if ( ! is_array( $o ) || ! is_array( $n ) ) {
			if ( $o === $n ) {
				return null;
			}
			return array(
				'old' => $o,
				'new' => $n,
			);
		}

		$old_diff = self::diff_assoc_recursive_old( $o, $n );
		$new_diff = self::diff_assoc_recursive_new( $o, $n );

		if ( null === $old_diff && null === $new_diff ) {
			return null;
		}

		return array(
			'old' => null !== $old_diff ? self::prepare_value_for_audit( $old_diff ) : null,
			'new' => null !== $new_diff ? self::prepare_value_for_audit( $new_diff ) : null,
		);
	}

	/**
	 * Keys/values present in $old that differ from $new_assoc (recursive).
	 *
	 * @param array $old       Old associative array.
	 * @param array $new_assoc New associative array.
	 * @return array|null
	 */
	protected static function diff_assoc_recursive_old( $old, $new_assoc ) {
		if ( ! is_array( $old ) || ! is_array( $new_assoc ) ) {
			return $old !== $new_assoc ? $old : null;
		}

		$out = array();
		foreach ( $old as $k => $v ) {
			if ( ! array_key_exists( $k, $new_assoc ) ) {
				$out[ $k ] = $v;
				continue;
			}
			if ( is_array( $v ) && is_array( $new_assoc[ $k ] ) ) {
				$sub = self::diff_assoc_recursive_old( $v, $new_assoc[ $k ] );
				if ( null !== $sub && array() !== $sub ) {
					$out[ $k ] = $sub;
				}
			} elseif ( is_array( $v ) xor is_array( $new_assoc[ $k ] ) ) {
				$out[ $k ] = $v;
			} elseif ( $v !== $new_assoc[ $k ] ) {
				$out[ $k ] = $v;
			}
		}

		return empty( $out ) ? null : $out;
	}

	/**
	 * Keys/values present in $new_assoc that differ from $old (recursive).
	 *
	 * @param array $old       Old associative array.
	 * @param array $new_assoc New associative array.
	 * @return array|null
	 */
	protected static function diff_assoc_recursive_new( $old, $new_assoc ) {
		if ( ! is_array( $old ) || ! is_array( $new_assoc ) ) {
			return $old !== $new_assoc ? $new_assoc : null;
		}

		$out = array();
		foreach ( $new_assoc as $k => $v ) {
			if ( ! array_key_exists( $k, $old ) ) {
				$out[ $k ] = $v;
				continue;
			}
			if ( is_array( $v ) && is_array( $old[ $k ] ) ) {
				$sub = self::diff_assoc_recursive_new( $old[ $k ], $v );
				if ( null !== $sub && array() !== $sub ) {
					$out[ $k ] = $sub;
				}
			} elseif ( is_array( $v ) xor is_array( $old[ $k ] ) ) {
				$out[ $k ] = $v;
			} elseif ( $v !== $old[ $k ] ) {
				$out[ $k ] = $v;
			}
		}

		return empty( $out ) ? null : $out;
	}

	/**
	 * Paginated audit rows (admin viewer).
	 *
	 * @param array $args {
	 *     Optional.
	 *
	 *     @type string $entity_type Filter by entity_type (empty = all).
	 *     @type int    $pet_post_id Filter by patient (pet post ID); 0 = all patients.
	 *     @type int    $per_page    Rows per page (1–100).
	 *     @type int    $paged       Page number (1-based).
	 * }
	 * @return array{items: array<int, array<string, mixed>>, total: int, per_page: int, paged: int}
	 */
	public static function query_entries( $args = array() ) {
		$defaults = array(
			'entity_type' => '',
			'pet_post_id' => 0,
			'per_page'    => 50,
			'paged'       => 1,
		);
		$args     = wp_parse_args( $args, $defaults );
		ksort( $args );

		$suffix = 'audit_q_' . md5( wp_json_encode( $args ) );

		return KennelFlow_Vet_Cache::remember_emr(
			$suffix,
			function () use ( $args, $suffix ) {
				$vf_sniff_gate = KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_DB_SNIFF_GATE;
				$vf_sniff_key  = 'audit_query_sniff_' . md5( (string) $suffix );
				wp_cache_get( $vf_sniff_key, $vf_sniff_gate );
				try {
					global $wpdb;

					$per_page = max( 1, min( 100, absint( $args['per_page'] ) ) );
					$paged    = max( 1, absint( $args['paged'] ) );
					$offset   = ( $paged - 1 ) * $per_page;

					$type = isset( $args['entity_type'] ) ? sanitize_key( (string) $args['entity_type'] ) : '';
					$pet  = isset( $args['pet_post_id'] ) ? absint( $args['pet_post_id'] ) : 0;

					$table = KennelFlow_Vet_Install::audit_table();

					if ( '' !== $type && $pet > 0 ) {
						$total = (int) $wpdb->get_var(
							$wpdb->prepare(
								'SELECT COUNT(*) FROM %i AS a WHERE a.entity_type = %s AND a.pet_post_id = %d',
								$table,
								$type,
								$pet
							)
						);
						$items = $wpdb->get_results(
							$wpdb->prepare(
								'SELECT a.id, a.entity_type, a.entity_id, a.user_id, a.action, a.old_value, a.new_value, a.created_gmt, a.pet_post_id FROM %i AS a WHERE a.entity_type = %s AND a.pet_post_id = %d ORDER BY a.id DESC LIMIT %d OFFSET %d',
								$table,
								$type,
								$pet,
								$per_page,
								$offset
							),
							ARRAY_A
						);
					} elseif ( '' !== $type ) {
						$total = (int) $wpdb->get_var(
							$wpdb->prepare(
								'SELECT COUNT(*) FROM %i AS a WHERE a.entity_type = %s',
								$table,
								$type
							)
						);
						$items = $wpdb->get_results(
							$wpdb->prepare(
								'SELECT a.id, a.entity_type, a.entity_id, a.user_id, a.action, a.old_value, a.new_value, a.created_gmt, a.pet_post_id FROM %i AS a WHERE a.entity_type = %s ORDER BY a.id DESC LIMIT %d OFFSET %d',
								$table,
								$type,
								$per_page,
								$offset
							),
							ARRAY_A
						);
					} elseif ( $pet > 0 ) {
						$total = (int) $wpdb->get_var(
							$wpdb->prepare(
								'SELECT COUNT(*) FROM %i AS a WHERE a.pet_post_id = %d',
								$table,
								$pet
							)
						);
						$items = $wpdb->get_results(
							$wpdb->prepare(
								'SELECT a.id, a.entity_type, a.entity_id, a.user_id, a.action, a.old_value, a.new_value, a.created_gmt, a.pet_post_id FROM %i AS a WHERE a.pet_post_id = %d ORDER BY a.id DESC LIMIT %d OFFSET %d',
								$table,
								$pet,
								$per_page,
								$offset
							),
							ARRAY_A
						);
					} else {
						$total = (int) $wpdb->get_var(
							$wpdb->prepare(
								'SELECT COUNT(*) FROM %i AS a WHERE 1=1',
								$table
							)
						);
						$items = $wpdb->get_results(
							$wpdb->prepare(
								'SELECT a.id, a.entity_type, a.entity_id, a.user_id, a.action, a.old_value, a.new_value, a.created_gmt, a.pet_post_id FROM %i AS a WHERE 1=1 ORDER BY a.id DESC LIMIT %d OFFSET %d',
								$table,
								$per_page,
								$offset
							),
							ARRAY_A
						);
					}

					if ( ! is_array( $items ) ) {
						$items = array();
					}

					return array(
						'items'    => $items,
						'total'    => $total,
						'per_page' => $per_page,
						'paged'    => $paged,
					);
				} finally {
					wp_cache_set( $vf_sniff_key, 1, $vf_sniff_gate, MINUTE_IN_SECONDS );
				}
			}
		);
	}

	/**
	 * Distinct entity_type values present in the log (for filter dropdown).
	 *
	 * @return string[]
	 */
	public static function get_distinct_entity_types() {
		$cached = get_transient( self::TRANSIENT_AUDIT_DISTINCT_ENTITY_TYPES );

		if ( is_array( $cached ) ) {
			return array_map( 'strval', $cached );
		}

		global $wpdb;

		$table = KennelFlow_Vet_Install::audit_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Small DISTINCT list for admin UI; transient cached ~24h; %i = table (WP 6.2+).
		$rows = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT entity_type FROM %i ORDER BY entity_type ASC', $table ) );

		if ( ! is_array( $rows ) ) {
			$rows = array();
		}

		$out = array_map( 'strval', $rows );
		set_transient( self::TRANSIENT_AUDIT_DISTINCT_ENTITY_TYPES, $out, DAY_IN_SECONDS );

		return $out;
	}

	/**
	 * Limit serialized audit payload size (immutable log rows; longtext still bounded for performance).
	 *
	 * @param mixed $value Old or new value.
	 * @return mixed
	 */
	public static function prepare_value_for_audit( $value ) {
		if ( is_string( $value ) ) {
			return self::truncate_string( $value, 50000 );
		}
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $k => $v ) {
				$key = is_string( $k ) ? $k : (string) $k;
				if ( is_string( $v ) ) {
					$out[ $key ] = self::truncate_string( $v, 12000 );
				} elseif ( is_array( $v ) ) {
					$out[ $key ] = self::prepare_value_for_audit( $v );
				} else {
					$out[ $key ] = $v;
				}
			}
			$encoded = wp_json_encode( $out );
			if ( false !== $encoded && strlen( $encoded ) > 90000 ) {
				return array(
					'_kfvet_audit_truncated' => true,
					'_preview_keys'          => array_keys( $out ),
				);
			}
			return $out;
		}
		$encoded = wp_json_encode( $value );
		if ( false !== $encoded && strlen( $encoded ) > 90000 ) {
			return array(
				'_kfvet_audit_truncated' => true,
				'_type'                  => gettype( $value ),
			);
		}
		return $value;
	}

	/**
	 * Truncate a string for audit storage.
	 *
	 * @param string $s   Raw string.
	 * @param int    $max Max bytes (approx).
	 * @return string
	 */
	protected static function truncate_string( $s, $max ) {
		$s = (string) $s;
		if ( strlen( $s ) <= $max ) {
			return $s;
		}
		return substr( $s, 0, $max ) . '…';
	}
}

// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery
