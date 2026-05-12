<?php
/**
 * WordPress roles: pet owner (linked to pets).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Roles
 */
class KennelFlow_Vet_Roles {

	/**
	 * Role slug for pet owners (shared convention with Kennel Press).
	 */
	const ROLE_PET_OWNER = 'pet_owner';

	/**
	 * Staff/veterinarian assignable to clinical appointments.
	 */
	const ROLE_PROVIDER = 'kennelflow_vet_provider';

	/**
	 * Register roles on init / activation.
	 *
	 * @return void
	 */
	public static function register_roles() {
		if ( ! get_role( self::ROLE_PET_OWNER ) ) {
			add_role(
				self::ROLE_PET_OWNER,
				__( 'Pet Owner', 'kennelflow-vet' ),
				array(
					'read' => true,
				)
			);
		}

		if ( ! get_role( self::ROLE_PROVIDER ) ) {
			add_role(
				self::ROLE_PROVIDER,
				__( 'KennelFlow Vet provider', 'kennelflow-vet' ),
				array(
					'read' => true,
				)
			);
		}
	}

	/**
	 * Whether a user has the pet owner role.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function user_is_pet_owner( $user_id ) {
		$user_id = absint( $user_id );
		if ( $user_id < 1 ) {
			return false;
		}
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return false;
		}
		return in_array( self::ROLE_PET_OWNER, (array) $user->roles, true );
	}

	/**
	 * Whether the user is linked as owner on the pet patient record.
	 *
	 * @param int $user_id User ID.
	 * @param int $pet_id  kf_pet post ID.
	 * @return bool
	 */
	public static function user_owns_pet( $user_id, $pet_id ) {
		$user_id = absint( $user_id );
		$pet_id  = absint( $pet_id );
		if ( $user_id < 1 || $pet_id < 1 ) {
			return false;
		}
		if ( 'kf_pet' !== get_post_type( $pet_id ) ) {
			return false;
		}
		$owner = (int) get_post_meta( $pet_id, KennelFlow_Vet_Post_Meta::PET_OWNER_USER_ID, true );
		return $owner === $user_id;
	}

	/**
	 * Sanitize owner user ID for post meta (must be pet owner or empty).
	 *
	 * @param mixed $value Meta value.
	 * @return int
	 */
	public static function sanitize_pet_owner_user_id( $value ) {
		$id = absint( $value );
		if ( $id < 1 ) {
			return 0;
		}
		if ( ! self::user_is_pet_owner( $id ) ) {
			return 0;
		}
		return $id;
	}

	/**
	 * Users with the pet owner role for dropdowns (plus optional include ID).
	 *
	 * @param int $include_user_id Always include this user if set (e.g. legacy assignment).
	 * @return \WP_User[]
	 */
	public static function get_pet_owner_users_for_dropdown( $include_user_id = 0 ) {
		$include_user_id = absint( $include_user_id );
		$users           = get_users(
			array(
				'role'    => self::ROLE_PET_OWNER,
				'orderby' => 'display_name',
				'order'   => 'ASC',
			)
		);

		if ( $include_user_id > 0 ) {
			$ids = wp_list_pluck( $users, 'ID' );
			if ( ! in_array( $include_user_id, $ids, true ) ) {
				$extra = get_userdata( $include_user_id );
				if ( $extra ) {
					array_unshift( $users, $extra );
				}
			}
		}

		return $users;
	}

	/**
	 * Users shown in clinical provider dropdowns (admins + KennelFlow Vet providers), plus optional include.
	 *
	 * @param int $include_user_id Always include this user if set (e.g. legacy assignment).
	 * @return \WP_User[]
	 */
	public static function get_clinical_provider_users_for_dropdown( $include_user_id = 0 ) {
		$include_user_id = absint( $include_user_id );

		$users = get_users(
			array(
				'role__in' => array( 'administrator', self::ROLE_PROVIDER ),
				'orderby'  => 'display_name',
				'order'    => 'ASC',
			)
		);

		if ( ! is_array( $users ) ) {
			$users = array();
		}

		if ( $include_user_id > 0 ) {
			$ids = wp_list_pluck( $users, 'ID' );
			if ( ! in_array( $include_user_id, $ids, true ) ) {
				$extra = get_userdata( $include_user_id );
				if ( $extra ) {
					$users[] = $extra;
				}
			}
		}

		return $users;
	}
}
