<?php
/**
 * REST: pet search for admin EMR pickers.
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_REST_Pets_Controller
 */
class KennelFlow_Vet_REST_Pets_Controller extends WP_REST_Controller {

	/**
	 * Namespace.
	 *
	 * @var string
	 */
	protected $namespace = 'kennelflow-vet/v1';

	/**
	 * Base.
	 *
	 * @var string
	 */
	protected $rest_base = 'pets';

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => array( $this, 'permissions' ),
					'args'                => array(
						'search'   => array(
							'type'              => 'string',
							'required'          => false,
							'sanitize_callback' => 'sanitize_text_field',
						),
						'include'  => array(
							'type'              => 'string',
							'required'          => false,
							'description'       => __( 'Comma-separated pet IDs to hoist into results.', 'kennelflow-vet' ),
							'sanitize_callback' => array( $this, 'sanitize_include_ids_param' ),
						),
						'per_page' => array(
							'description'       => __( 'Pet results cap (≤50).', 'kennelflow-vet' ),
							'type'              => 'integer',
							'default'           => 30,
							'minimum'           => 1,
							'maximum'           => 50,
							'sanitize_callback' => array( $this, 'sanitize_pet_search_per_page' ),
						),
					),
				),
			)
		);
	}

	/**
	 * Who may search pets (matches EMR admin access).
	 *
	 * @return bool
	 */
	public function permissions() {
		return current_user_can( KennelFlow_Vet_Capabilities::CAP_READ_EMR )
			|| current_user_can( KennelFlow_Vet_Capabilities::CAP_READ_SOAP )
			|| current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_EMR )
			|| current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_SOAP )
			|| current_user_can( 'manage_options' );
	}

	/**
	 * GET /kennelflow-vet/v1/pets?search=&include=&per_page=
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_items( $request ) {
		$search   = (string) $request->get_param( 'search' );
		$search   = trim( $search );
		$per_page = (int) $request->get_param( 'per_page' );
		$per_page = max( 1, min( 50, $per_page > 0 ? $per_page : 30 ) );

		$include_raw = (string) $request->get_param( 'include' );
		$include_ids = array_filter( array_map( 'absint', explode( ',', $include_raw ) ) );

		$items = array();

		$pet_types = array( 'kfvet_pet' );
		if ( post_type_exists( 'kf_pet' ) ) {
			$pet_types[] = 'kf_pet';
		}
		$pet_types = apply_filters( 'kfvet_rest_pet_search_post_types', $pet_types );

		foreach ( $include_ids as $pid ) {
			if ( $pid < 1 ) {
				continue;
			}
			if ( ! $this->can_read_pet( $pid ) ) {
				continue;
			}
			$post = get_post( $pid );
			if ( $post && in_array( $post->post_type, $pet_types, true ) ) {
				$items[ $pid ] = $this->format_pet_search_item( $pid, $post );
			}
		}

		$min_search = 2;
		if ( strlen( $search ) >= $min_search ) {
			$exclude        = array_keys( $items );
			$exclude_lookup = array_fill_keys( $exclude, true );
			$fetch_limit    = min( 50, $per_page + count( $exclude ) + 5 );

			$q = new WP_Query(
				array(
					'post_type'              => $pet_types,
					'post_status'            => array( 'publish', 'draft', 'pending', 'private' ),
					's'                      => $search,
					'posts_per_page'         => $fetch_limit,
					'orderby'                => 'title',
					'order'                  => 'ASC',
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			);

			$added_from_search = 0;

			foreach ( $q->posts as $p ) {
				if ( $added_from_search >= $per_page ) {
					break;
				}
				$pid = (int) $p->ID;
				if ( isset( $exclude_lookup[ $pid ] ) ) {
					continue;
				}
				if ( ! $this->can_read_pet( $pid ) ) {
					continue;
				}
				$items[ $pid ] = $this->format_pet_search_item( $pid, $p );
				++$added_from_search;
			}

			if ( $added_from_search < $per_page ) {
				$owner_ids = $this->find_pet_ids_by_owner_search( $search, $pet_types, array_keys( $items ) );
				foreach ( $owner_ids as $pid ) {
					if ( $added_from_search >= $per_page ) {
						break;
					}
					if ( ! $this->can_read_pet( $pid ) ) {
						continue;
					}
					$post = get_post( $pid );
					if ( ! $post ) {
						continue;
					}
					$items[ $pid ] = $this->format_pet_search_item( $pid, $post );
					++$added_from_search;
				}
			}
		}

		$list = array_values( $items );
		usort(
			$list,
			static function ( $a, $b ) {
				return strcasecmp( (string) $a['title'], (string) $b['title'] );
			}
		);

		return rest_ensure_response(
			array(
				'items' => $list,
			)
		);
	}

	/**
	 * Whether the user may read this pet post.
	 *
	 * @param int $pet_id Pet post ID.
	 * @return bool
	 */
	protected function can_read_pet( $pet_id ) {
		$pet_id = absint( $pet_id );
		if ( $pet_id < 1 ) {
			return false;
		}

		return current_user_can( 'read_post', $pet_id );
	}

	/**
	 * REST row for autocomplete (pet name · owner when Hub helper exists).
	 *
	 * @param int           $pet_id Pet post ID.
	 * @param WP_Post|object $post  Pet post.
	 * @return array{id: int, title: string}
	 */
	protected function format_pet_search_item( $pet_id, $post ) {
		$pet_id = absint( $pet_id );
		$title  = get_the_title( $post );
		if ( function_exists( 'ltkf_get_pet_select_label' ) ) {
			$title = ltkf_get_pet_select_label( $pet_id, $title );
		}
		return array(
			'id'    => $pet_id,
			'title' => $title,
		);
	}

	/**
	 * Find pet IDs whose linked owner display name or login matches the search term.
	 *
	 * @param string   $search      Search string (≥2 chars).
	 * @param string[] $pet_types   Post types to include.
	 * @param int[]    $exclude_ids Already matched IDs.
	 * @return int[]
	 */
	protected function find_pet_ids_by_owner_search( $search, $pet_types, $exclude_ids ) {
		$search = trim( (string) $search );
		if ( strlen( $search ) < 2 || empty( $pet_types ) ) {
			return array();
		}

		$users = get_users(
			array(
				'search'         => '*' . $search . '*',
				'search_columns' => array( 'display_name', 'user_login', 'user_email' ),
				'number'         => 25,
				'fields'         => array( 'ID' ),
			)
		);

		if ( empty( $users ) ) {
			return array();
		}

		$user_ids = array_filter( array_map( 'absint', wp_list_pluck( $users, 'ID' ) ) );
		if ( empty( $user_ids ) ) {
			return array();
		}

		$owner_key = function_exists( 'ltkf_get_pet_owner_user_meta_key' )
			? ltkf_get_pet_owner_user_meta_key()
			: 'kf_owner_user_id';

		/*
		 * Owner→pet lookup is staff autocomplete only (≤25 owners, ≤50 pets). Prefer PHP
		 * exclusion over post__not_in so the SQL stays cache-friendly.
		 */
		// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded owner IN list (≤25) + posts_per_page 50; EMR pet search only.
		$q = new WP_Query(
			array(
				'post_type'              => $pet_types,
				'post_status'            => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page'         => 50,
				'orderby'                => 'title',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'meta_query'             => array(
					array(
						'key'     => $owner_key,
						'value'   => $user_ids,
						'compare' => 'IN',
						'type'    => 'NUMERIC',
					),
				),
			)
		);
		// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_query

		$found    = array_map( 'absint', wp_list_pluck( $q->posts, 'ID' ) );
		$exclude  = array_fill_keys( array_map( 'absint', (array) $exclude_ids ), true );
		$filtered = array();
		foreach ( $found as $pid ) {
			if ( $pid < 1 || isset( $exclude[ $pid ] ) ) {
				continue;
			}
			$filtered[] = $pid;
		}

		return $filtered;
	}

	/**
	 * Allow only comma-separated digits for deterministic `WP_Query::__in` lookups.
	 *
	 * @param mixed $value Raw `include` query argument.
	 * @return string
	 */
	public function sanitize_include_ids_param( $value ) {
		$value = sanitize_text_field( wp_unslash( (string) $value ) );
		return preg_replace( '/[^0-9,]/', '', $value );
	}

	/**
	 * Enforce sane upper bound identical to legacy EMR autocomplete expectations.
	 *
	 * @param mixed $value Requested page size (query string).
	 * @return int
	 */
	public function sanitize_pet_search_per_page( $value ) {
		$n = absint( $value );
		if ( $n < 1 ) {
			return 30;
		}
		return max( 1, min( 50, $n ) );
	}
}
