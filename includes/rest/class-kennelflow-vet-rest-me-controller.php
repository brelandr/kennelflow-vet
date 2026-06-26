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
}
