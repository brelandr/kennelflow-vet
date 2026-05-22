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

	/** @var string Transient cache for clinical provider dropdown (ordered user IDs). */
	const TRANSIENT_CLINICAL_PROVIDERS_DROPDOWN = 'kennelflow_vet_clinical_provider_dropdown_ids';

	/** @var string Transient cache for pet owner dropdown (ordered user IDs). */
	const TRANSIENT_PET_OWNERS_DROPDOWN = 'kennelflow_vet_pet_owner_dropdown_ids';

	/**
	 * Role slug for pet owners (shared convention with Kennel Press).
	 */
	const ROLE_PET_OWNER = 'pet_owner';

	/**
	 * Staff/veterinarian assignable to clinical appointments.
	 */
	const ROLE_PROVIDER = 'kfvet_provider';

	/**
	 * Register hooks that bust dropdown user-ID transients after role or profile changes.
	 *
	 * @return void
	 */
	public static function register_dropdown_cache_hooks() {
		static $registered = false;
		if ( $registered ) {
			return;
		}
		$registered = true;

		foreach ( array( 'set_user_role', 'add_user_role', 'remove_user_role', 'delete_user', 'user_register', 'profile_update' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'invalidate_dropdown_user_transients' ) );
		}
	}

	/**
	 * Drop cached dropdown user-ID lists so they regenerate on next admin render.
	 *
	 * @return void
	 */
	public static function invalidate_dropdown_user_transients() {
		delete_transient( self::TRANSIENT_CLINICAL_PROVIDERS_DROPDOWN );
		delete_transient( self::TRANSIENT_PET_OWNERS_DROPDOWN );
	}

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
	 * @param int $pet_id  kfvet_pet post ID.
	 * @return bool
	 */
	public static function user_owns_pet( $user_id, $pet_id ) {
		$user_id = absint( $user_id );
		$pet_id  = absint( $pet_id );
		if ( $user_id < 1 || $pet_id < 1 ) {
			return false;
		}
		if ( 'kfvet_pet' !== get_post_type( $pet_id ) ) {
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

		$users = array();
		if ( $include_user_id < 1 ) {
			$cached_ids = get_transient( self::TRANSIENT_PET_OWNERS_DROPDOWN );
			if ( is_array( $cached_ids ) ) {
				foreach ( $cached_ids as $id ) {
					$id = absint( $id );
					if ( $id > 0 ) {
						$u = get_userdata( $id );
						if ( $u ) {
							$users[] = $u;
						}
					}
				}
			}
		}

		if ( empty( $users ) ) {
			$users = get_users(
				array(
					'role'    => self::ROLE_PET_OWNER,
					'orderby' => 'display_name',
					'order'   => 'ASC',
				)
			);
			if ( ! is_array( $users ) ) {
				$users = array();
			}

			if ( $include_user_id < 1 && ! empty( $users ) ) {
				set_transient( self::TRANSIENT_PET_OWNERS_DROPDOWN, wp_list_pluck( $users, 'ID' ), DAY_IN_SECONDS );
			}
		}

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

		$users = array();
		if ( $include_user_id < 1 ) {
			$cached_ids = get_transient( self::TRANSIENT_CLINICAL_PROVIDERS_DROPDOWN );
			if ( is_array( $cached_ids ) ) {
				foreach ( $cached_ids as $id ) {
					$id = absint( $id );
					if ( $id > 0 ) {
						$u = get_userdata( $id );
						if ( $u ) {
							$users[] = $u;
						}
					}
				}
			}
		}

		if ( empty( $users ) ) {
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

			if ( $include_user_id < 1 && ! empty( $users ) ) {
				set_transient( self::TRANSIENT_CLINICAL_PROVIDERS_DROPDOWN, wp_list_pluck( $users, 'ID' ), DAY_IN_SECONDS );
			}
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
