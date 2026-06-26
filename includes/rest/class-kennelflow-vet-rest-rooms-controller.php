<?php
/**
 * REST: list rooms by location (paginated).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_REST_Rooms_Controller
 */
class KennelFlow_Vet_REST_Rooms_Controller extends WP_REST_Controller {

	/**
	 * Max posts per page.
	 */
	const MAX_PER_PAGE = 100;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->namespace = 'kennelflow-vet/v1';
		$this->rest_base = 'rooms';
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
					'permission_callback' => array( $this, 'permissions_public_room_directory' ),
					'args'                => $this->get_collection_params(),
				),
			)
		);
	}

	/**
	 * Public CPT directory for boarding rooms scoped to locations (published `kfvet_room` posts only).
	 *
	 * @param WP_REST_Request $request Unused.
	 * @return true
	 */
	public function permissions_public_room_directory( $request ) {
		unset( $request );
		return true;
	}

	/**
	 * REST pagination helper — minimum page index 1.
	 *
	 * @param mixed $value Raw page argument.
	 * @return int
	 */
	public function sanitize_room_page_positive( $value ) {
		return max( 1, absint( $value ) );
	}

	/**
	 * REST pagination helper — cap at {@see MAX_PER_PAGE}.
	 *
	 * @param mixed $value Raw page size argument.
	 * @return int
	 */
	public function sanitize_rooms_per_page( $value ) {
		$n = absint( $value );
		if ( $n < 1 ) {
			return 20;
		}
		return max( 1, min( self::MAX_PER_PAGE, $n ) );
	}

	/**
	 * GET /kennelflow-vet/v1/rooms
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_items( $request ) {
		$location = $request->get_param( 'location' );
		$term     = KennelFlow_Vet_REST_Availability_Controller::resolve_location_term( $location );
		if ( is_wp_error( $term ) ) {
			return $term;
		}

		$page = max( 1, absint( $request->get_param( 'page' ) ) );

		$per_raw = absint( $request->get_param( 'per_page' ) );
		if ( $per_raw < 1 ) {
			$per_raw = 20;
		}
		$per_page = max( 1, min( self::MAX_PER_PAGE, $per_raw ) );

		// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_tax_query
		$query = new WP_Query(
			array(
				'post_type'              => 'kfvet_room',
				'post_status'            => 'publish',
				'posts_per_page'         => $per_page,
				'paged'                  => $page,
				'orderby'                => 'title',
				'order'                  => 'ASC',
				'no_found_rows'          => false,
				'update_post_meta_cache' => true,
				'update_post_term_cache' => true,
				'tax_query'              => array(
					array(
						'taxonomy' => 'kfvet_location',
						'field'    => 'term_id',
						'terms'    => (int) $term->term_id,
					),
				),
			)
		);
		// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_tax_query

		$items = array();
		foreach ( $query->posts as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}
			$cap = (int) get_post_meta( $post->ID, KennelFlow_Vet_Post_Meta::ROOM_CAPACITY, true );
			if ( $cap < 1 ) {
				$cap = 1;
			}
			$items[] = array(
				'id'       => (int) $post->ID,
				'title'    => get_the_title( $post ),
				'slug'     => $post->post_name,
				'capacity' => $cap,
			);
		}

		$data = array(
			'location_id'   => (int) $term->term_id,
			'location_slug' => $term->slug,
			'page'          => $page,
			'per_page'      => $per_page,
			'total'         => (int) $query->found_posts,
			'total_pages'   => (int) $query->max_num_pages,
			'rooms'         => $items,
		);

		/**
		 * Filters the REST response for the rooms list.
		 *
		 * @since 0.1.0
		 *
		 * @param array           $data    Payload.
		 * @param WP_Term         $term    Location term.
		 * @param WP_REST_Request $request Request.
		 */
		$data = apply_filters( 'kfvet_rest_rooms_response', $data, $term, $request );

		return rest_ensure_response( $data );
	}

	/**
	 * Query args.
	 *
	 * @return array
	 */
	public function get_collection_params() {
		return array(
			'location' => array(
				'description'       => __( 'Location term ID or slug.', 'kennelflow-vet' ),
				'type'              => array( 'string', 'integer' ),
				'required'          => true,
				'sanitize_callback' => array( KennelFlow_Vet_REST_Availability_Controller::class, 'sanitize_location_rest_arg' ),
			),
			'page'     => array(
				'description'       => __( 'Page number.', 'kennelflow-vet' ),
				'type'              => 'integer',
				'default'           => 1,
				'minimum'           => 1,
				'sanitize_callback' => array( $this, 'sanitize_room_page_positive' ),
			),
			'per_page' => array(
				'description'       => __( 'Items per page (max 100).', 'kennelflow-vet' ),
				'type'              => 'integer',
				'default'           => 20,
				'minimum'           => 1,
				'maximum'           => self::MAX_PER_PAGE,
				'sanitize_callback' => array( $this, 'sanitize_rooms_per_page' ),
			),
		);
	}
}
