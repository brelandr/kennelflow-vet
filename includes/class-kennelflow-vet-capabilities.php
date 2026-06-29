<?php
/**
 * RBAC: EMR, boarding desk, and map_meta_cap for KennelFlow Vet CPTs.
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Capabilities
 */
class KennelFlow_Vet_Capabilities {

	const CAP_READ_EMR = 'kfvet_read_emr';

	const CAP_EDIT_EMR = 'kfvet_edit_emr';

	const CAP_READ_SOAP = 'kfvet_read_soap';

	const CAP_EDIT_SOAP = 'kfvet_edit_soap';

	const CAP_MANAGE_BOOKINGS = 'kfvet_manage_bookings';

	/**
	 * Read-only: list and view booking CPT rows (no edits; no generic edit_posts).
	 */
	const CAP_VIEW_BOOKINGS = 'kfvet_view_bookings';

	/**
	 * Singular meta caps for kfvet_booking (must differ from CAP_VIEW_BOOKINGS / CAP_MANAGE_BOOKINGS).
	 *
	 * WordPress stores CPT meta-cap primitives in $post_type_meta_caps; checking current_user_can() on those
	 * primitives re-enters map_meta_cap( read_post|edit_post|delete_post ) without a post ID (WP 6.1+ notices).
	 * Plural caps (edit_posts, etc.) use VIEW/MANAGE; these are only for read_post/edit_post/delete_post mapping.
	 */
	const CAP_META_READ_BOOKING = 'kfvet_read_booking';

	const CAP_META_EDIT_BOOKING = 'kfvet_edit_booking';

	const CAP_META_DELETE_BOOKING = 'kfvet_delete_booking';

	/**
	 * Read EMR audit log (custom table) in admin.
	 */
	const CAP_VIEW_AUDIT_LOG = 'kfvet_view_audit_log';

	/**
	 * Boarding / scheduling: pets, rooms, bookings (no clinical SOAP/EMR by default).
	 */
	const CAP_READ_FACILITY = 'kfvet_read_facility';

	/**
	 * Reserved for future billing / AR exports (RBAC hook; not wired to CPT yet).
	 */
	const CAP_READ_FINANCIAL = 'kfvet_read_financial';

	/**
	 * Reserved for DEA / controlled-substance logs (RBAC hook; wire in add-ons).
	 */
	const CAP_READ_CONTROLLED = 'kfvet_read_controlled_substances';

	/**
	 * Read grooming visit log on EMR pets (narrow access vs full EMR).
	 */
	const CAP_GROOMING_NOTES_READ = 'kfvet_grooming_notes_read';

	/**
	 * Add grooming visit log entries on EMR pets (narrow access vs full EMR).
	 */
	const CAP_GROOMING_NOTES_EDIT = 'kfvet_grooming_notes_edit';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_roles' ), 4 );
		add_filter( 'map_meta_cap', array( __CLASS__, 'map_meta_cap' ), 10, 4 );
		add_filter( 'user_has_cap', array( __CLASS__, 'grant_implied_caps' ), 10, 4 );
		add_filter( 'ltkf_user_can_view_hub_calendar', array( __CLASS__, 'filter_user_can_view_hub_calendar' ), 10, 2 );
	}

	/**
	 * Front-end Staff Calendar and Hub calendar REST for clinical / vet staff.
	 *
	 * @param bool $can     Prior result.
	 * @param int  $user_id User ID (0 = current).
	 * @return bool
	 */
	public static function filter_user_can_view_hub_calendar( $can, $user_id ) {
		if ( $can ) {
			return true;
		}
		self::register_roles();
		$caps = array(
			'edit_posts',
			self::CAP_MANAGE_BOOKINGS,
			self::CAP_READ_FACILITY,
			self::CAP_VIEW_BOOKINGS,
			self::CAP_READ_EMR,
		);
		foreach ( $caps as $cap ) {
			if ( $user_id > 0 ) {
				if ( user_can( $user_id, $cap ) ) {
					return true;
				}
			} elseif ( current_user_can( $cap ) ) {
				return true;
			}
		}
		return $can;
	}

	/**
	 * Add custom caps to roles on first run.
	 *
	 * @return void
	 */
	public static function register_roles() {
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			foreach ( self::all_caps() as $cap ) {
				$admin->add_cap( $cap );
			}
		}

		$vet = get_role( 'kfvet_veterinarian' );
		if ( ! $vet ) {
			add_role(
				'kfvet_veterinarian',
				__( 'Veterinarian (KennelFlow Vet)', 'kennelflow-vet' ),
				array(
					'read'                    => true,
					'edit_posts'              => true,
					'publish_posts'           => true,
					'edit_published_posts'    => true,
					'edit_others_posts'       => true,
					'read_private_posts'      => true,
					self::CAP_READ_EMR        => true,
					self::CAP_EDIT_EMR        => true,
					self::CAP_READ_SOAP       => true,
					self::CAP_EDIT_SOAP       => true,
					self::CAP_MANAGE_BOOKINGS => true,
				)
			);
		}

		$desk = get_role( 'kfvet_staff' );
		if ( ! $desk ) {
			add_role(
				'kfvet_staff',
				__( 'Front Desk (KennelFlow Vet)', 'kennelflow-vet' ),
				array(
					'read'                    => true,
					'edit_posts'              => true,
					self::CAP_READ_EMR        => true,
					self::CAP_MANAGE_BOOKINGS => true,
				)
			);
		}

		$kennel = get_role( 'kfvet_kennel_attendant' );
		if ( ! $kennel ) {
			add_role(
				'kfvet_kennel_attendant',
				__( 'Kennel / facility (KennelFlow Vet)', 'kennelflow-vet' ),
				array(
					'read'                    => true,
					'edit_posts'              => true,
					self::CAP_READ_FACILITY   => true,
					self::CAP_MANAGE_BOOKINGS => true,
				)
			);
		}

		$viewer = get_role( 'kfvet_booking_viewer' );
		if ( ! $viewer ) {
			add_role(
				'kfvet_booking_viewer',
				__( 'Bookings (read-only, KennelFlow Vet)', 'kennelflow-vet' ),
				array(
					'read'                  => true,
					self::CAP_VIEW_BOOKINGS => true,
				)
			);
		}

		foreach ( array( 'kfvet_veterinarian', 'kfvet_staff' ) as $role_slug ) {
			$r = get_role( $role_slug );
			if ( $r ) {
				$r->add_cap( self::CAP_READ_FACILITY );
				if ( ! $r->has_cap( 'edit_others_posts' ) ) {
					$r->add_cap( 'edit_others_posts' );
				}
			}
		}

		foreach ( array( 'kfvet_veterinarian', 'kfvet_staff' ) as $role_slug ) {
			$r = get_role( $role_slug );
			if ( $r ) {
				$r->add_cap( self::CAP_VIEW_AUDIT_LOG );
			}
		}

		self::ensure_session_photo_caps();
	}

	/**
	 * Clinical and desk staff need upload_files for visit photos on the calendar.
	 *
	 * @return void
	 */
	public static function ensure_session_photo_caps() {
		$roles = array( 'administrator', 'kfvet_veterinarian', 'kfvet_staff', 'kfvet_kennel_attendant' );
		foreach ( $roles as $role_slug ) {
			$role = get_role( sanitize_key( (string) $role_slug ) );
			if ( $role && ! $role->has_cap( 'upload_files' ) ) {
				$role->add_cap( 'upload_files' );
			}
		}
	}

	/**
	 * All custom capability strings.
	 *
	 * @return string[]
	 */
	public static function all_caps() {
		return array(
			self::CAP_READ_EMR,
			self::CAP_EDIT_EMR,
			self::CAP_READ_SOAP,
			self::CAP_EDIT_SOAP,
			self::CAP_MANAGE_BOOKINGS,
			self::CAP_VIEW_BOOKINGS,
			self::CAP_VIEW_AUDIT_LOG,
			self::CAP_READ_FACILITY,
			self::CAP_READ_FINANCIAL,
			self::CAP_READ_CONTROLLED,
			self::CAP_GROOMING_NOTES_READ,
			self::CAP_GROOMING_NOTES_EDIT,
		);
	}

	/**
	 * Grant derived caps so existing roles keep access after CPT capability changes.
	 *
	 * @param bool[]   $allcaps All capabilities for user.
	 * @param string[] $caps    Requested capability names.
	 * @param array    $args    Arguments (e.g. meta cap with post ID).
	 * @param WP_User  $user    User object.
	 * @return bool[]
	 */
	public static function grant_implied_caps( $allcaps, $caps, $args, $user ) {
		unset( $caps, $args, $user );

		if ( ! is_array( $allcaps ) ) {
			return $allcaps;
		}

		if ( ! empty( $allcaps[ self::CAP_MANAGE_BOOKINGS ] )
			|| ! empty( $allcaps[ self::CAP_EDIT_EMR ] )
			|| ! empty( $allcaps['manage_options'] )
			|| ! empty( $allcaps[ self::CAP_READ_FACILITY ] ) ) {
			$allcaps[ self::CAP_VIEW_BOOKINGS ] = true;
		}

		// Singular booking meta primitives: derived from plural caps (see CAP_META_* docblock).
		if ( ! empty( $allcaps[ self::CAP_VIEW_BOOKINGS ] ) ) {
			$allcaps[ self::CAP_META_READ_BOOKING ] = true;
		}
		if ( ! empty( $allcaps[ self::CAP_MANAGE_BOOKINGS ] ) ) {
			$allcaps[ self::CAP_META_EDIT_BOOKING ]   = true;
			$allcaps[ self::CAP_META_DELETE_BOOKING ] = true;
		}

		if ( ! empty( $allcaps[ self::CAP_EDIT_EMR ] )
			|| ! empty( $allcaps[ self::CAP_MANAGE_BOOKINGS ] )
			|| ! empty( $allcaps['manage_options'] ) ) {
			$allcaps[ self::CAP_VIEW_AUDIT_LOG ] = true;
		}

		return $allcaps;
	}

	/**
	 * Whether a user has a primitive cap, without calling user_can() (avoids nested map_meta_cap work).
	 * Mirrors grant_implied_caps() for kfvet_view_bookings so map_meta_cap stays consistent.
	 *
	 * @param int    $user_id        User ID.
	 * @param string $primitive_cap Capability string.
	 * @return bool
	 */
	private static function user_has_primitive_cap( $user_id, $primitive_cap ) {
		$user = get_userdata( $user_id );
		if ( ! $user || ! is_array( $user->allcaps ) ) {
			return false;
		}

		$allcaps = $user->allcaps;

		if ( self::CAP_VIEW_BOOKINGS === $primitive_cap ) {
			if ( ! empty( $allcaps[ self::CAP_MANAGE_BOOKINGS ] )
				|| ! empty( $allcaps[ self::CAP_EDIT_EMR ] )
				|| ! empty( $allcaps['manage_options'] )
				|| ! empty( $allcaps[ self::CAP_READ_FACILITY ] ) ) {
				return true;
			}
		}

		return ! empty( $allcaps[ $primitive_cap ] );
	}

	/**
	 * Restrict pet vs scheduling resources by role.
	 *
	 * @param string[] $caps    Required caps.
	 * @param string   $cap     Requested cap.
	 * @param int      $user_id User ID.
	 * @param array    $args    Args (post ID for meta caps).
	 * @return string[]
	 */
	public static function map_meta_cap( $caps, $cap, $user_id, $args ) {
		if ( ! in_array( $cap, array( 'read_post', 'edit_post', 'delete_post' ), true ) ) {
			return $caps;
		}

		// WordPress 6.1+ and PHP 8+: meta caps must receive a numeric post ID (never an object or empty value).
		if ( ! isset( $args[0] ) || ! is_scalar( $args[0] ) || ! is_numeric( (string) $args[0] ) ) {
			return $caps;
		}

		$post_id = absint( $args[0] );
		if ( $post_id < 1 ) {
			return $caps;
		}

		$post = get_post( $post_id );
		if ( ! $post ) {
			return $caps;
		}

		$ptype             = $post->post_type;
		$is_emr_pet        = KennelFlow_Vet_Pet_Types::is_emr_pet_post_type( $ptype );
		$is_kennel_vet_cpt = kennelflow_vet_get_booking_post_type() === $ptype || 'kennelflow_vet_room' === $ptype;

		if ( ! $is_emr_pet && ! $is_kennel_vet_cpt ) {
			return $caps;
		}

		if ( 'read_post' === $cap && $is_emr_pet ) {
			if ( self::user_has_primitive_cap( $user_id, self::CAP_READ_EMR ) || self::user_has_primitive_cap( $user_id, self::CAP_EDIT_EMR ) ) {
				return array( self::CAP_READ_EMR );
			}
			if ( self::user_has_primitive_cap( $user_id, self::CAP_GROOMING_NOTES_READ ) ) {
				return array( self::CAP_GROOMING_NOTES_READ );
			}
			if ( self::user_has_primitive_cap( $user_id, self::CAP_READ_FACILITY ) ) {
				return array( self::CAP_READ_FACILITY );
			}
			return $caps;
		}

		if ( 'read_post' === $cap && 'kfvet_room' === $ptype ) {
			if ( self::user_has_primitive_cap( $user_id, self::CAP_EDIT_EMR ) || self::user_has_primitive_cap( $user_id, self::CAP_MANAGE_BOOKINGS ) ) {
				return array( self::CAP_MANAGE_BOOKINGS );
			}
			if ( self::user_has_primitive_cap( $user_id, self::CAP_READ_FACILITY ) ) {
				return array( self::CAP_READ_FACILITY );
			}
			if ( self::user_has_primitive_cap( $user_id, self::CAP_VIEW_BOOKINGS ) ) {
				return array( self::CAP_VIEW_BOOKINGS );
			}
			return $caps;
		}

		$booking_pt = function_exists( 'kennelflow_vet_get_booking_post_type' ) ? kennelflow_vet_get_booking_post_type() : 'kf_vet_booking';
		if ( $booking_pt === $ptype ) {
			if ( 'read_post' === $cap ) {
				if ( self::user_has_primitive_cap( $user_id, self::CAP_EDIT_EMR ) || self::user_has_primitive_cap( $user_id, self::CAP_MANAGE_BOOKINGS ) ) {
					return array( self::CAP_MANAGE_BOOKINGS );
				}
				if ( self::user_has_primitive_cap( $user_id, self::CAP_VIEW_BOOKINGS ) ) {
					return array( self::CAP_VIEW_BOOKINGS );
				}
				return $caps;
			}
			if ( in_array( $cap, array( 'edit_post', 'delete_post' ), true ) ) {
				if ( 'delete_post' === $cap ) {
					if ( self::user_has_primitive_cap( $user_id, self::CAP_MANAGE_BOOKINGS ) ) {
						return array( self::CAP_MANAGE_BOOKINGS );
					}
					return array( 'do_not_allow' );
				}
				if ( self::user_has_primitive_cap( $user_id, self::CAP_MANAGE_BOOKINGS ) || self::user_has_primitive_cap( $user_id, self::CAP_EDIT_EMR ) ) {
					return array( self::CAP_MANAGE_BOOKINGS );
				}
				return array( 'do_not_allow' );
			}
		}

		if ( in_array( $cap, array( 'edit_post', 'delete_post' ), true ) ) {
			if ( $is_emr_pet ) {
				if ( 'delete_post' === $cap ) {
					if ( self::user_has_primitive_cap( $user_id, self::CAP_EDIT_EMR ) ) {
						return array( self::CAP_EDIT_EMR );
					}
					return array( 'do_not_allow' );
				}
				if ( self::user_has_primitive_cap( $user_id, self::CAP_EDIT_EMR ) ) {
					return array( self::CAP_EDIT_EMR );
				}
				if ( self::user_has_primitive_cap( $user_id, self::CAP_GROOMING_NOTES_EDIT ) ) {
					return array( self::CAP_GROOMING_NOTES_EDIT );
				}
				return array( 'do_not_allow' );
			}

			if ( 'kfvet_room' === $ptype ) {
				if ( self::user_has_primitive_cap( $user_id, self::CAP_EDIT_EMR ) || self::user_has_primitive_cap( $user_id, self::CAP_MANAGE_BOOKINGS ) ) {
					return array( self::CAP_MANAGE_BOOKINGS );
				}
				return array( 'do_not_allow' );
			}
		}

		return $caps;
	}
}
