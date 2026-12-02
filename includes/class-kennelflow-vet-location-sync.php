<?php
/**
 * Mirror KennelFlow Hub `kf_location` posts into Vet `kfvet_location` terms for the booking wizard.
 *
 * Hub locations (CPT) and Vet clinic locations (taxonomy on rooms) are separate admin screens;
 * this sync keeps the public wizard populated when staff only create Hub locations.
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Location_Sync
 */
class KennelFlow_Vet_Location_Sync {

	/**
	 * Term meta linking a Vet location term to a Hub location post.
	 */
	const TERM_META_HUB_LOCATION_ID = '_kf_hub_location_id';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'save_post', array( __CLASS__, 'on_hub_location_saved' ), 25, 2 );
	}

	/**
	 * Sync one Hub location when saved.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 * @return void
	 */
	public static function on_hub_location_saved( $post_id, $post ) {
		if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status ) {
			return;
		}
		if ( ! self::is_hub_location_post_type( $post->post_type ) ) {
			return;
		}
		self::sync_hub_location_post( $post_id );
	}

	/**
	 * Ensure Vet terms exist for all published Hub locations (idempotent).
	 *
	 * @return void
	 */
	public static function maybe_sync_all_from_hub() {
		if ( ! taxonomy_exists( 'kfvet_location' ) || ! self::hub_location_post_type_exists() ) {
			return;
		}

		$posts = get_posts(
			array(
				'post_type'              => self::hub_location_post_type(),
				'post_status'            => 'publish',
				'posts_per_page'         => 100,
				'orderby'                => 'title',
				'order'                  => 'ASC',
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
			)
		);

		foreach ( (array) $posts as $post_id ) {
			self::sync_hub_location_post( (int) $post_id );
		}
	}

	/**
	 * Create or update a `kfvet_location` term for a Hub location post.
	 *
	 * @param int $hub_location_id Hub `kf_location` post ID.
	 * @return int Vet term ID or 0 on failure.
	 */
	public static function sync_hub_location_post( $hub_location_id ) {
		$hub_location_id = absint( $hub_location_id );
		if ( $hub_location_id < 1 || ! taxonomy_exists( 'kfvet_location' ) ) {
			return 0;
		}

		$post = get_post( $hub_location_id );
		if ( ! $post instanceof WP_Post || self::hub_location_post_type() !== $post->post_type || 'publish' !== $post->post_status ) {
			return 0;
		}

		$existing_term_id = self::find_term_id_for_hub_location( $hub_location_id );
		$name             = function_exists( 'kfvet_get_clinic_display_name_for_hub' )
			? kfvet_get_clinic_display_name_for_hub( $hub_location_id )
			: $post->post_title;
		if ( '' === trim( (string) $name ) ) {
			$name = $post->post_title;
		}
		$slug             = $post->post_name;
		$campus           = $post->post_title;
		$description      = sprintf(
			/* translators: %s: boarding campus name */
			__( 'Veterinary clinic at %s.', 'kennelflow-vet' ),
			$campus
		);

		if ( $existing_term_id > 0 ) {
			wp_update_term(
				$existing_term_id,
				'kfvet_location',
				array(
					'name'        => $name,
					'slug'        => $slug,
					'description' => $description,
				)
			);
			update_term_meta( $existing_term_id, self::TERM_META_HUB_LOCATION_ID, $hub_location_id );
			KennelFlow_Vet_Cache::bump_locations_bust();
			return $existing_term_id;
		}

		$result = wp_insert_term(
			$name,
			'kfvet_location',
			array(
				'slug'        => $slug,
				'description' => $description,
			)
		);
		if ( is_wp_error( $result ) ) {
			return 0;
		}

		$term_id = isset( $result['term_id'] ) ? absint( $result['term_id'] ) : 0;
		if ( $term_id > 0 ) {
			update_term_meta( $term_id, self::TERM_META_HUB_LOCATION_ID, $hub_location_id );
			KennelFlow_Vet_Cache::bump_locations_bust();
		}

		return $term_id;
	}

	/**
	 * Find a Vet location term linked to a Hub location post.
	 *
	 * @param int $hub_location_id Hub post ID.
	 * @return int Term ID or 0.
	 */
	public static function find_term_id_for_hub_location( $hub_location_id ) {
		$hub_location_id = absint( $hub_location_id );
		if ( $hub_location_id < 1 ) {
			return 0;
		}

		$bust      = KennelFlow_Vet_Cache::get_locations_bust();
		$cache_key = 'hub_loc_term_' . $bust . '_' . $hub_location_id;
		$cached    = wp_cache_get( $cache_key, KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_LOCATIONS );
		if ( false !== $cached ) {
			return absint( $cached );
		}

		/*
		 * One-term reverse lookup by Hub location ID. Taxonomy term meta is the supported
		 * WordPress API for this link; result is cached until locations bust.
		 */
		// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Single-term hub→clinic map; number=1; cached via locations bust.
		$terms = get_terms(
			array(
				'taxonomy'   => 'kfvet_location',
				'hide_empty' => false,
				'number'     => 1,
				'meta_query' => array(
					array(
						'key'   => self::TERM_META_HUB_LOCATION_ID,
						'value' => (string) $hub_location_id,
					),
				),
			)
		);
		// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_query

		$term_id = 0;
		if ( ! is_wp_error( $terms ) && ! empty( $terms ) && $terms[0] instanceof WP_Term ) {
			$term_id = (int) $terms[0]->term_id;
		}

		wp_cache_set(
			$cache_key,
			$term_id,
			KennelFlow_Vet_Cache::OBJECT_CACHE_GROUP_LOCATIONS,
			KennelFlow_Vet_Cache::TRANSIENT_TTL
		);

		return $term_id;
	}

	/**
	 * Hub location CPT slug.
	 *
	 * @return string
	 */
	protected static function hub_location_post_type() {
		return function_exists( 'ltkf_get_location_post_type' ) ? ltkf_get_location_post_type() : 'kf_location';
	}

	/**
	 * @param string $post_type Post type slug.
	 * @return bool
	 */
	protected static function is_hub_location_post_type( $post_type ) {
		return self::hub_location_post_type() === $post_type;
	}

	/**
	 * @return bool
	 */
	protected static function hub_location_post_type_exists() {
		return post_type_exists( self::hub_location_post_type() );
	}
}
