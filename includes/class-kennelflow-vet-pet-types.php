<?php
/**
 * Pet post types shared by EMR (Hub `kf_pet` and legacy `kf_pet`).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Pet_Types
 */
class KennelFlow_Vet_Pet_Types {

	/**
	 * Canonical pet CPT: Hub `kf_pet` when present, else legacy `kf_pet`.
	 *
	 * @return string
	 */
	public static function primary_pet_post_type() {
		if ( function_exists( 'ltkf_get_pet_post_type' ) && post_type_exists( ltkf_get_pet_post_type() ) ) {
			return ltkf_get_pet_post_type();
		}
		if ( post_type_exists( 'kf_pet' ) ) {
			return 'kf_pet';
		}
		return 'kf_pet';
	}

	/**
	 * Parent admin menu slug for the Pets list and boarding / scheduling submenus.
	 *
	 * @return string e.g. kennelflow-hub or edit.php?post_type=kf_pet
	 */
	public static function admin_pets_parent_slug() {
		if ( function_exists( 'ltkf_get_hub_menu_slug' ) && post_type_exists( ltkf_get_pet_post_type() ) ) {
			return ltkf_get_hub_menu_slug();
		}
		return 'edit.php?post_type=' . self::primary_pet_post_type();
	}

	/**
	 * Parent admin menu slug for EMR and clinical tools (KennelFlow Vet Clinical top-level menu).
	 *
	 * @return string e.g. kennelflow-vet-clinic
	 */
	public static function admin_clinical_parent_slug() {
		if ( function_exists( 'kennelflow_vet_get_clinic_menu_slug' ) ) {
			return kennelflow_vet_get_clinic_menu_slug();
		}
		return self::admin_pets_parent_slug();
	}

	/**
	 * Post types that may carry KennelFlow Vet EMR data.
	 *
	 * @return string[]
	 */
	public static function emr_pet_post_types() {
		$types = array( 'kf_pet' );
		if ( post_type_exists( 'kf_pet' ) ) {
			$types[] = 'kf_pet';
		}

		/**
		 * Filters pet post types that use KennelFlow Vet EMR meta boxes and tables.
		 *
		 * @since 0.1.0
		 *
		 * @param string[] $types Post type names.
		 */
		return apply_filters( 'kennelflow_vet_emr_pet_post_types', array_values( array_unique( $types ) ) );
	}

	/**
	 * Whether a post type is an EMR pet type.
	 *
	 * @param string $post_type Post type slug.
	 * @return bool
	 */
	public static function is_emr_pet_post_type( $post_type ) {
		return '' !== (string) $post_type && in_array( (string) $post_type, self::emr_pet_post_types(), true );
	}

	/**
	 * Whether a post ID refers to an EMR pet.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_emr_pet_post_id( $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id < 1 ) {
			return false;
		}

		return self::is_emr_pet_post_type( get_post_type( $post_id ) );
	}

	/**
	 * Whether a post object is an EMR pet.
	 *
	 * @param WP_Post|null $post Post.
	 * @return bool
	 */
	public static function is_emr_pet_post( $post ) {
		return $post instanceof WP_Post && self::is_emr_pet_post_type( $post->post_type );
	}
}
