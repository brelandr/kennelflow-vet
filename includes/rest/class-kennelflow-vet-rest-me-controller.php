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
				),
			)
		);
	}

	/**
	 * @return bool|WP_Error
	 */
	public function permissions_logged_in() {
		if ( ! is_user_logged_in() ) {
			return new WP_Error(
				'kennelflow_vet_rest_not_logged_in',
				__( 'You must be logged in.', 'kennelflow-vet' ),
				array( 'status' => 401 )
			);
		}
		return true;
	}

	/**
	 * GET /kennelflow-vet/v1/me/pets
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_pets( $request ) {
		unset( $request );
		$user_id = get_current_user_id();

		$kf_owner_key = function_exists( 'ltkf_get_pet_owner_user_meta_key' ) ? ltkf_get_pet_owner_user_meta_key() : 'kf_owner_user_id';

		$pet_types = array_values(
			array_filter(
				KennelFlow_Vet_Pet_Types::emr_pet_post_types(),
				'post_type_exists'
			)
		);
		if ( empty( $pet_types ) ) {
			$pet_types = array( KennelFlow_Vet_Pet_Types::primary_pet_post_type() );
		}

		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- single user, small result set.
		$query = new WP_Query(
			array(
				'post_type'              => $pet_types,
				'post_status'            => 'publish',
				'posts_per_page'         => 100,
				'orderby'                => 'title',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => true,
				'meta_query'             => array(
					'relation' => 'OR',
					array(
						'key'   => KennelFlow_Vet_Post_Meta::PET_OWNER_USER_ID,
						'value' => (string) $user_id,
					),
					array(
						'key'   => $kf_owner_key,
						'value' => (string) $user_id,
					),
				),
			)
		);

		$out = array();
		foreach ( $query->posts as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}
			$out[] = array(
				'id'    => (int) $post->ID,
				'title' => get_the_title( $post ),
				'slug'  => $post->post_name,
			);
		}

		return rest_ensure_response(
			array(
				'pets' => $out,
			)
		);
	}
}
