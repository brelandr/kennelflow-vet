<?php
/**
 * REST: list location terms for rooms.
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_REST_Locations_Controller
 */
class KennelFlow_Vet_REST_Locations_Controller extends WP_REST_Controller {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->namespace = 'kennelflow-vet/v1';
		$this->rest_base = 'locations';
	}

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
					'permission_callback' => array( $this, 'permissions_public_locations_index' ),
					'args'                => $this->get_collection_params(),
				),
			)
		);
	}

	/**
	 * Query parameters for paginated collection (page, per_page).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function get_collection_params() {
		return array_merge(
			parent::get_collection_params(),
			array(
				'page'     => array(
					'description'       => __( 'Current page of the collection.', 'kennelflow-vet' ),
					'type'              => 'integer',
					'default'           => 1,
					'minimum'           => 1,
					'sanitize_callback' => array( $this, 'sanitize_paged_positive' ),
				),
				'per_page' => array(
					'description'       => __( 'Maximum number of items to be returned in result set.', 'kennelflow-vet' ),
					'type'              => 'integer',
					'default'           => 100,
					'minimum'           => 1,
					'maximum'           => 100,
					'sanitize_callback' => array( $this, 'sanitize_locations_per_page' ),
				),
			)
		);
	}

	/**
	 * Public taxonomy directory for locations (wizard + maps); only published taxonomy terms are counted.
	 *
	 * @param WP_REST_Request $request Request (unused — permission is unconditional read).
	 * @return true
	 */
	public function permissions_public_locations_index( $request ) {
		unset( $request );
		return true;
	}

	/**
	 * Clamp list pagination helpers (WP REST collection parameters).
	 *
	 * @param mixed $value Requested page.
	 * @return int
	 */
	public function sanitize_paged_positive( $value ) {
		$p = absint( $value );
		return max( 1, $p );
	}

	/**
	 * Clamp per_page for `/locations` REST consumers.
	 *
	 * @param mixed $value Requested page size.
	 * @return int
	 */
	public function sanitize_locations_per_page( $value ) {
		$n = absint( $value );
		if ( $n < 1 ) {
			return 100;
		}
		return min( 100, $n );
	}

	/**
	 * GET /kennelflow-vet/v1/locations
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_items( $request ) {
		$page     = (int) $request->get_param( 'page' );
		$per_page = (int) $request->get_param( 'per_page' );
		if ( $page < 1 ) {
			$page = 1;
		}
		if ( $per_page < 1 ) {
			$per_page = 100;
		}
		if ( $per_page > 100 ) {
			$per_page = 100;
		}

		$bust = KennelFlow_Vet_Cache::get_locations_bust();
		$key  = 'kfvet_locations_' . $bust . '_' . $page . '_' . $per_page;

		$cached = wp_cache_get( $key, KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_LOCATIONS );
		if ( false !== $cached && is_array( $cached ) && isset( $cached['items'], $cached['total'], $cached['total_pages'] ) ) {
			$out = $cached['items'];

			/**
			 * Filters the REST response for locations list.
			 *
			 * @since 0.1.0
			 *
			 * @param array $out Locations payload.
			 */
			$out = apply_filters( 'kfvet_rest_locations_response', $out );

			$response = rest_ensure_response( $out );
			$response->header( 'X-WP-Total', (int) $cached['total'] );
			$response->header( 'X-WP-TotalPages', (int) $cached['total_pages'] );

			return $response;
		}

		$total_raw = wp_count_terms(
			array(
				'taxonomy'   => 'kfvet_location',
				'hide_empty' => false,
			)
		);
		if ( is_wp_error( $total_raw ) ) {
			return $total_raw;
		}
		$total = max( 0, (int) $total_raw );

		if ( 0 === $total && class_exists( 'KennelFlow_Vet_Location_Sync' ) ) {
			KennelFlow_Vet_Location_Sync::maybe_sync_all_from_hub();
			$total_raw = wp_count_terms(
				array(
					'taxonomy'   => 'kfvet_location',
					'hide_empty' => false,
				)
			);
			if ( is_wp_error( $total_raw ) ) {
				return $total_raw;
			}
			$total = max( 0, (int) $total_raw );
		}

		$total_pages = $per_page > 0 ? (int) ceil( $total / $per_page ) : 0;

		$terms = get_terms(
			array(
				'taxonomy'   => 'kfvet_location',
				'hide_empty' => false,
				'number'     => $per_page,
				'offset'     => ( $page - 1 ) * $per_page,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);

		if ( is_wp_error( $terms ) ) {
			return $terms;
		}

		$out = array();
		foreach ( (array) $terms as $term ) {
			if ( ! $term instanceof WP_Term ) {
				continue;
			}
			$out[] = array(
				'id'              => (int) $term->term_id,
				'name'            => $term->name,
				'slug'            => $term->slug,
				'description'     => $term->description,
				'hub_location_id' => function_exists( 'kfvet_get_hub_location_id_for_vet_term' )
					? absint( kfvet_get_hub_location_id_for_vet_term( (int) $term->term_id ) )
					: 0,
				'clinic_name'     => $term->name,
				'campus_name'     => '',
			);
			$last = count( $out ) - 1;
			$hub_id = $out[ $last ]['hub_location_id'];
			if ( $hub_id > 0 ) {
				$out[ $last ]['campus_name'] = get_the_title( $hub_id );
			}
		}

		wp_cache_set(
			$key,
			array(
				'items'       => $out,
				'total'       => $total,
				'total_pages' => $total_pages,
			),
			KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_LOCATIONS,
			KennelFlow_Vet_Cache::TRANSIENT_TTL
		);

		/**
		 * Filters the REST response for locations list.
		 *
		 * @since 0.1.0
		 *
		 * @param array $out Locations payload.
		 */
		$out = apply_filters( 'kfvet_rest_locations_response', $out );

		$response = rest_ensure_response( $out );
		$response->header( 'X-WP-Total', $total );
		$response->header( 'X-WP-TotalPages', $total_pages );

		return $response;
	}
}
