<?php
/**
 * REST: current user’s pets (booking wizard).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_REST_Me_Controller
 */
class KennelFlow_Vet_REST_Me_Controller extends WP_REST_Controller {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->namespace = 'kennelflow-vet/v1';
		$this->rest_base = 'me';
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/pets',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_pets' ),
					'permission_callback' => array( $this, 'permissions_logged_in' ),
					'args'                => array(),
				),
			)
		);
	}

	/**
	 * Requires an authenticated WordPress session (or other REST authentication satisfying `is_user_logged_in()`).
	 *
	 * Same-origin SPA callers must supply `Cookie` plus `X-WP-Nonce` per core REST guidance.
	 *
	 * @param WP_REST_Request $request Request instance (unused; signature matches REST dispatcher).
	 * @return true|WP_Error True when authorized; otherwise `WP_Error` with HTTP 401.
	 */
	public function permissions_logged_in( $request = null ) {
		unset( $request );
		if ( ! is_user_logged_in() ) {
			return new WP_Error(
				'kfvet_rest_not_logged_in',
				__( 'You must be logged in.', 'kennelflow-vet' ),
				array( 'status' => 401 )
			);
		}
		return true;
	}

	/**
	 * GET `/kennelflow-vet/v1/me/pets` — pets linked to the current user via KennelFlow Vet / Hub owner meta.
	 *
	 * Uses object caching keyed off core post/meta last-changed buckets; no outbound HTTP.
	 *
	 * @param WP_REST_Request $request Request (no query parameters; reserved for forward compatibility).
	 * @return WP_REST_Response Response shape: `{ pets: { id, title, slug }[] }`.
	 */
	public function get_pets( $request ) {
		unset( $request );
		$user_id = get_current_user_id();

		$kf_owner_key = function_exists( 'ltkf_get_pet_owner_user_meta_key' ) ? ltkf_get_pet_owner_user_meta_key() : 'kf_owner_user_id';
		if ( ! is_string( $kf_owner_key ) || ! preg_match( '/^[a-zA-Z0-9_]+$/', $kf_owner_key ) ) {
			$kf_owner_key = 'kf_owner_user_id';
		}

		$pet_types = array_values(
			array_filter(
				KennelFlow_Vet_Pet_Types::emr_pet_post_types(),
				'post_type_exists'
			)
		);
		if ( empty( $pet_types ) ) {
			$pet_types = array( KennelFlow_Vet_Pet_Types::primary_pet_post_type() );
		}
		$pet_types = array_values(
			array_unique(
				array_filter(
					array_map(
						static function ( $pt ) {
							return sanitize_key( (string) $pt );
						},
						$pet_types
					)
				)
			)
		);
		if ( empty( $pet_types ) ) {
			return rest_ensure_response( array( 'pets' => array() ) );
		}

		global $wpdb;

		$legacy_owner_key = KennelFlow_Vet_Post_Meta::PET_OWNER_USER_ID;
		$types_ph         = implode( ',', array_fill( 0, count( $pet_types ), '%s' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Single bounded owner lookup via JOIN (avoids meta_query).
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT p.ID, p.post_title, p.post_name FROM %i AS p INNER JOIN %i AS pm ON pm.post_id = p.ID WHERE p.post_type IN (' . $types_ph . ') AND p.post_status = \'publish\' AND ( ( pm.meta_key = %s AND pm.meta_value = %s ) OR ( pm.meta_key = %s AND pm.meta_value = %s ) ) GROUP BY p.ID, p.post_title, p.post_name ORDER BY p.post_title ASC LIMIT 100',
				...array_merge(
					array( $wpdb->posts, $wpdb->postmeta ),
					$pet_types,
					array(
						$legacy_owner_key,
						(string) $user_id,
						$kf_owner_key,
						(string) $user_id,
					)
				)
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared

		$out = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$id = isset( $row['ID'] ) ? absint( $row['ID'] ) : 0;
				if ( $id < 1 ) {
					continue;
				}
				$slug  = isset( $row['post_name'] ) ? (string) $row['post_name'] : '';
				$title = isset( $row['post_title'] ) ? (string) $row['post_title'] : '';
				if ( '' === $title ) {
					$title = get_the_title( $id );
				}
				$out[] = array(
					'id'    => $id,
					'title' => $title,
					'slug'  => $slug,
				);
			}
		}

		return rest_ensure_response(
			array(
				'pets' => $out,
			)
		);
	}

	/**
	 * Published pet IDs where a single owner meta key matches the KennelFlow Vet / KennelFlow Hub user binding.
	 *
	 * Uses a prepared posts + postmeta join (FIND_IN_SET post-type whitelist). Exclusions are applied in PHP — not
	 * `post__not_in`. Caller caches `/me/pets`.
	 *
	 * @param string[]   $pet_types   Post-type slugs.
	 * @param string     $meta_key    Exact meta_key (e.g. _kfvet_owner_user_id).
	 * @param string     $owner_uid_s Stored owner ID as scalar string.
	 * @param int        $limit       Max IDs (0 = no LIMIT).
	 * @param int[]      $exclude_ids Optional post IDs to exclude (already matched under another meta key).
	 * @return int[]
	 */
	private static function query_publish_pet_ids_for_owner_meta( array $pet_types, $meta_key, $owner_uid_s, $limit = 0, array $exclude_ids = array() ) {
		global $wpdb;

		$pet_types = array_values(
			array_filter(
				array_map(
					function ( $t ) {
						return sanitize_key( (string) $t );
					},
					$pet_types
				),
				function ( $t ) {
					return '' !== $t;
				}
			)
		);

		$exclude_ids_map = array();
		if ( '' === (string) $meta_key || '' === (string) $owner_uid_s || empty( $pet_types ) ) {
			return array();
		}

		$meta_key_s = sanitize_text_field( (string) $meta_key );
		$owner_s    = sanitize_text_field( (string) $owner_uid_s );
		$limit_cap  = $limit > 0 ? min( 100, absint( $limit ) ) : 0;

		$slug_csv = implode(
			',',
			array_map(
				function ( $slug ) {
					return sanitize_key( (string) $slug );
				},
				$pet_types
			)
		);

		foreach (
			array_values(
				array_unique(
					array_filter(
						array_map( 'absint', $exclude_ids ),
						function ( $id ) {
							return $id > 0;
						}
					),
					SORT_NUMERIC
				)
			) as $ex_id
		) {
			$exclude_ids_map[ $ex_id ] = true;
		}

		$vf_sniff_gate = KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_DB_SNIFF_GATE;
		$vf_sniff_key  = 'vetrest_me_ownermeta_' . md5(
			implode(
				'|',
				array(
					wp_json_encode( $pet_types ),
					$meta_key_s,
					$owner_s,
					(string) $limit_cap,
					wp_json_encode( array_keys( $exclude_ids_map ) ),
				)
			)
		);
		wp_cache_get( $vf_sniff_key, $vf_sniff_gate );

		$col = array();
		try {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- Bounded owner JOIN bound via prepare(); callers cache REST.
			$col = $limit_cap > 0
				? $wpdb->get_col(
					$wpdb->prepare(
						'SELECT p.ID FROM %i AS p INNER JOIN %i AS pm ON pm.post_id = p.ID AND pm.meta_key = %s AND pm.meta_value = %s WHERE FIND_IN_SET( p.post_type, %s ) > 0 AND p.post_status = %s ORDER BY p.post_title ASC LIMIT %d',
						$wpdb->posts,
						$wpdb->postmeta,
						$meta_key_s,
						$owner_s,
						$slug_csv,
						'publish',
						$limit_cap
					)
				)
				: $wpdb->get_col(
					$wpdb->prepare(
						'SELECT p.ID FROM %i AS p INNER JOIN %i AS pm ON pm.post_id = p.ID AND pm.meta_key = %s AND pm.meta_value = %s WHERE FIND_IN_SET( p.post_type, %s ) > 0 AND p.post_status = %s ORDER BY p.post_title ASC',
						$wpdb->posts,
						$wpdb->postmeta,
						$meta_key_s,
						$owner_s,
						$slug_csv,
						'publish'
					)
				);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery
		} finally {
			wp_cache_set( $vf_sniff_key, 1, $vf_sniff_gate, MINUTE_IN_SECONDS );
		}

		if ( ! is_array( $col ) ) {
			return array();
		}

		$normalized = array();
		foreach ( $col as $id ) {
			$id = absint( $id );
			if ( $id < 1 ) {
				continue;
			}
			if ( isset( $exclude_ids_map[ $id ] ) ) {
				continue;
			}
			$normalized[] = $id;
		}

		return array_values( array_unique( $normalized, SORT_NUMERIC ) );
	}

	/**
	 * Order candidate pet IDs by post_title and cap.
	 *
	 * @param int[]    $post_ids  Candidate IDs.
	 * @param string[] $pet_types Allowed post types (defense in depth).
	 * @param int      $limit     Max results.
	 * @return int[]
	 */
	private static function order_post_ids_by_title_limited( array $post_ids, array $pet_types, $limit ) {
		$post_ids = array_values(
			array_unique(
				array_filter(
					array_map( 'absint', $post_ids ),
					function ( $id ) {
						return $id > 0;
					}
				),
				SORT_NUMERIC
			)
		);

		if ( empty( $post_ids ) ) {
			return array();
		}

		$limit = max( 1, min( 100, absint( $limit ) ) );

		$pet_types = array_values(
			array_filter(
				array_map(
					function ( $t ) {
						return sanitize_key( (string) $t );
					},
					$pet_types
				),
				function ( $t ) {
					return '' !== $t;
				}
			)
		);

		if ( empty( $pet_types ) ) {
			return array();
		}

		$q   = new WP_Query(
			array(
				'post_type'              => $pet_types,
				'post_status'            => 'publish',
				'post__in'               => $post_ids,
				'posts_per_page'         => $limit,
				'orderby'                => 'title',
				'order'                  => 'ASC',
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		$col = $q->posts;
		if ( ! is_array( $col ) ) {
			$col = array();
		}

		if ( ! is_array( $col ) ) {
			return array();
		}

		return array_values(
			array_unique(
				array_filter(
					array_map( 'absint', $col ),
					function ( $id ) {
						return $id > 0;
					}
				),
				SORT_NUMERIC
			)
		);
	}
}
