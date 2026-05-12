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
					'permission_callback' => array( $this, 'get_items_permissions_check' ),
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
					'description' => __( 'Current page of the collection.', 'kennelflow-vet' ),
					'type'        => 'integer',
					'default'     => 1,
					'minimum'     => 1,
				),
				'per_page' => array(
					'description' => __( 'Maximum number of items to be returned in result set.', 'kennelflow-vet' ),
					'type'        => 'integer',
					'default'     => 100,
					'minimum'     => 1,
					'maximum'     => 100,
				),
			)
		);
	}

	/**
	 * Public read.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function get_items_permissions_check( $request ) {
		unset( $request );
		return true;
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
		$key  = 'kennelflow_vet_locations_' . $bust . '_' . $page . '_' . $per_page;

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
			$out = apply_filters( 'kennelflow_vet_rest_locations_response', $out );

			$response = rest_ensure_response( $out );
			$response->header( 'X-WP-Total', (int) $cached['total'] );
			$response->header( 'X-WP-TotalPages', (int) $cached['total_pages'] );

			return $response;
		}

		$total_raw = wp_count_terms(
			array(
				'taxonomy'   => 'kennelflow_vet_location',
				'hide_empty' => false,
			)
		);
		if ( is_wp_error( $total_raw ) ) {
			return $total_raw;
		}
		$total = max( 0, (int) $total_raw );

		$total_pages = $per_page > 0 ? (int) ceil( $total / $per_page ) : 0;

		$terms = get_terms(
			array(
				'taxonomy'   => 'kennelflow_vet_location',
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
				'id'          => (int) $term->term_id,
				'name'        => $term->name,
				'slug'        => $term->slug,
				'description' => $term->description,
			);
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
		$out = apply_filters( 'kennelflow_vet_rest_locations_response', $out );

		$response = rest_ensure_response( $out );
		$response->header( 'X-WP-Total', $total );
		$response->header( 'X-WP-TotalPages', $total_pages );

		return $response;
	}
}
