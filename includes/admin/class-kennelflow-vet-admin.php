<?php
/**
 * Admin meta boxes and list tables.
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Admin
 */
class KennelFlow_Vet_Admin {

	/**
	 * Hook admin UI.
	 *
	 * @return void
	 */
	public static function init() {
		KennelFlow_Vet_Admin_Audit_Log::init();
		KennelFlow_Vet_Admin_Prescriptions::init();
		add_action( 'admin_init', array( 'KennelFlow_Vet_Admin_EMR_Pages', 'maybe_handle_post' ) );
		add_action( 'admin_enqueue_scripts', array( 'KennelFlow_Vet_Admin_EMR_Pages', 'enqueue_scripts' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_scripts' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_confirm_submit' ), 25 );
		add_action( 'add_meta_boxes', array( __CLASS__, 'register_meta_boxes' ) );
		add_action( 'add_meta_boxes', array( 'KennelFlow_Vet_Admin_EMR', 'register_meta_boxes' ), 11 );
		add_action( 'admin_notices', array( __CLASS__, 'maybe_kf_pet_emr_block_editor_notice' ) );
		add_action( 'save_post', array( __CLASS__, 'save_post' ), 10, 2 );
		add_filter( 'redirect_post_location', array( 'KennelFlow_Vet_Admin_EMR', 'redirect_strip_emr_args' ), 10, 2 );

		add_filter( 'manage_' . kennelflow_vet_get_booking_post_type() . '_posts_columns', array( __CLASS__, 'booking_columns' ) );
		add_action( 'manage_' . kennelflow_vet_get_booking_post_type() . '_posts_custom_column', array( __CLASS__, 'booking_custom_column' ), 10, 2 );
	}

	/**
	 * Screens that render EMR destructive submit buttons requiring confirm (no inline JS).
	 *
	 * @param string $hook_suffix admin_enqueue_scripts $hook_suffix.
	 * @return bool
	 */
	protected static function should_enqueue_admin_confirm_submit( $hook_suffix ) {
		$hook_suffix = (string) $hook_suffix;

		if ( false !== strpos( $hook_suffix, 'kfvet-emr-' )
			|| false !== strpos( $hook_suffix, 'kfvet-patient-history' ) ) {
			return true;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen instanceof WP_Screen ) {
			if ( 'post' === $screen->base && KennelFlow_Vet_Pet_Types::is_emr_pet_post_type( $screen->post_type ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Delegated window.confirm() for destructive admin actions (data-kfvet-confirm).
	 *
	 * @param string $hook_suffix Current hook suffix.
	 * @return void
	 */
	public static function enqueue_admin_confirm_submit( $hook_suffix ) {
		if ( ! self::should_enqueue_admin_confirm_submit( $hook_suffix ) ) {
			return;
		}

		$path = KENNELFLOW_VET_PLUGIN_DIR . 'assets/js/admin-confirm-submit.js';
		if ( ! is_readable( $path ) ) {
			return;
		}

		wp_enqueue_script(
			'kfvet-admin-confirm-submit',
			KENNELFLOW_VET_PLUGIN_URL . 'assets/js/admin-confirm-submit.js',
			array(),
			KENNELFLOW_VET_VERSION,
			true
		);
	}

	/**
	 * Whether we are on a KennelFlow Vet submenu under Pets (facility, calendar, etc.).
	 *
	 * Some WordPress versions pass a $hook_suffix that does not include the menu slug as a substring;
	 * fall back to current screen ID and $_GET for reliable asset loading.
	 *
	 * @param string $hook_suffix Current admin screen ID.
	 * @param string $menu_slug   Submenu slug (e.g. kfvet-facility-settings).
	 * @return bool
	 */
	protected static function is_kfvet_pets_submenu_screen( $hook_suffix, $menu_slug ) {
		if ( '' !== (string) $hook_suffix && false !== strpos( (string) $hook_suffix, $menu_slug ) ) {
			return true;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && isset( $screen->id ) && false !== strpos( (string) $screen->id, $menu_slug ) ) {
			return true;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Admin screen detection for enqueue only.
		if ( isset( $_GET['page'] ) ) {
			$page = sanitize_key( wp_unslash( $_GET['page'] ) );
			if ( $menu_slug === $page ) {
				return true;
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		return false;
	}

	/**
	 * Block editor: EMR meta boxes render below the canvas — point staff to scroll or menu.
	 *
	 * @return void
	 */
	public static function maybe_kf_pet_emr_block_editor_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'post' !== $screen->base || 'kf_pet' !== $screen->post_type ) {
			return;
		}
		if ( ! $screen->is_block_editor() ) {
			return;
		}
		if ( ! KennelFlow_Vet_Admin_EMR::can_read_emr() && ! KennelFlow_Vet_Admin_EMR::can_read_soap() && ! KennelFlow_Vet_Admin_EMR::can_read_grooming_log() ) {
			return;
		}
		global $post;
		if ( ! $post instanceof WP_Post || ! current_user_can( 'edit_post', $post->ID ) ) {
			return;
		}

		echo '<div class="notice notice-info is-dismissible"><p>';
		echo esc_html__( 'Vaccinations, clinical encounters, grooming log, legacy SOAP, and clinical appointments appear in panels below the editor. Scroll down on this page, or use EMR Vaccinations / EMR clinical / Patient history under KennelFlow Vet in the left menu.', 'kennelflow-vet' );
		echo '</p></div>';
	}

	/**
	 * Admin scripts (localized data for AJAX; matches KennelFlow_Vet_Ajax::HUB_PING_NONCE_ACTION).
	 *
	 * @param string $hook_suffix Current admin screen ID.
	 * @return void
	 */
	public static function enqueue_admin_scripts( $hook_suffix ) {
		if ( self::is_kfvet_pets_submenu_screen( $hook_suffix, 'kfvet-facility-settings' ) ) {
			$fs_js  = KENNELFLOW_VET_PLUGIN_DIR . 'assets/dist/facility-settings.js';
			$fs_css = KENNELFLOW_VET_PLUGIN_DIR . 'assets/dist/facility-settings.css';
			if ( is_readable( $fs_js ) ) {
				wp_enqueue_script(
					'kfvet-facility-settings',
					KENNELFLOW_VET_PLUGIN_URL . 'assets/dist/facility-settings.js',
					kennelflow_vet_react_script_dependencies(),
					KENNELFLOW_VET_VERSION,
					true
				);
				wp_localize_script(
					'kfvet-facility-settings',
					'kennelflowVetFacilitySettings',
					array(
						'restUrl'           => esc_url_raw( rest_url( 'kennelflow-vet/v1/facility-settings' ) ),
						'nonce'             => wp_create_nonce( 'wp_rest' ),
						'canEdit'           => current_user_can( KennelFlow_Vet_Capabilities::CAP_MANAGE_BOOKINGS )
							|| current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_EMR )
							|| current_user_can( 'manage_options' ),
						'locationsAdminUrl' => admin_url( 'edit-tags.php?taxonomy=kfvet_location&post_type=kfvet_room' ),
					)
				);
			}
			if ( is_readable( $fs_css ) ) {
				wp_enqueue_style(
					'kfvet-facility-settings',
					KENNELFLOW_VET_PLUGIN_URL . 'assets/dist/facility-settings.css',
					array(),
					KENNELFLOW_VET_VERSION
				);
			}
		}

		if ( self::is_kfvet_pets_submenu_screen( $hook_suffix, 'kfvet-calendar' ) ) {
			$cal_js  = KENNELFLOW_VET_PLUGIN_DIR . 'assets/dist/admin-calendar.js';
			$cal_css = KENNELFLOW_VET_PLUGIN_DIR . 'assets/dist/admin-calendar.css';
			if ( is_readable( $cal_js ) ) {
				wp_enqueue_script(
					'kfvet-admin-calendar',
					KENNELFLOW_VET_PLUGIN_URL . 'assets/dist/admin-calendar.js',
					kennelflow_vet_react_script_dependencies(),
					KENNELFLOW_VET_VERSION,
					true
				);
				$site_tz = function_exists( 'wp_timezone_string' ) ? (string) wp_timezone_string() : 'UTC';
				if ( '' === $site_tz ) {
					$site_tz = 'UTC';
				}
				wp_localize_script(
					'kfvet-admin-calendar',
					'kennelflowVetCalendar',
					array(
						'restUrl'      => esc_url_raw( rest_url( 'kennelflow-vet/v1/bookings' ) ),
						'nonce'        => wp_create_nonce( 'wp_rest' ),
						'siteTimezone' => $site_tz,
					)
				);
			}
			if ( is_readable( $cal_css ) ) {
				wp_enqueue_style(
					'kfvet-admin-calendar',
					KENNELFLOW_VET_PLUGIN_URL . 'assets/dist/admin-calendar.css',
					array(),
					KENNELFLOW_VET_VERSION
				);
			}
		}

		if ( in_array( (string) $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			if ( $screen && isset( $screen->post_type ) && in_array( (string) $screen->post_type, KennelFlow_Vet_Pet_Types::emr_pet_post_types(), true ) ) {
				KennelFlow_Vet_Admin_EMR::enqueue_confirm_script();
			}
		}

		wp_enqueue_script(
			'kfvet-admin-ajax',
			KENNELFLOW_VET_PLUGIN_URL . 'assets/js/admin-ajax.js',
			array(),
			KENNELFLOW_VET_VERSION,
			true
		);

		wp_localize_script(
			'kfvet-admin-ajax',
			'kfvetAjax',
			array(
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'nonce'       => wp_create_nonce( KennelFlow_Vet_Ajax::HUB_PING_NONCE_ACTION ),
				'nonceAction' => KennelFlow_Vet_Ajax::HUB_PING_NONCE_ACTION,
				'action'      => 'kfvet_hub_ping',
			)
		);
	}

	/**
	 * Submenu: REST-fed booking calendar.
	 *
	 * @return void
	 */
	public static function register_calendar_page() {
		$parent = kfvet_get_hub_menu_slug();
		add_submenu_page(
			$parent,
			__( 'Vet calendar', 'kennelflow-vet' ),
			__( 'Vet calendar', 'kennelflow-vet' ),
			KennelFlow_Vet_Capabilities::CAP_VIEW_BOOKINGS,
			'kfvet-calendar',
			array( __CLASS__, 'render_calendar_page' )
		);
	}

	/**
	 * Top-level menu for read-only booking viewers (no edit_posts — cannot see Pets parent).
	 *
	 * @return void
	 */
	public static function register_booking_viewer_menu() {
		if ( ! current_user_can( KennelFlow_Vet_Capabilities::CAP_VIEW_BOOKINGS ) ) {
			return;
		}
		if ( current_user_can( 'edit_posts' ) ) {
			return;
		}

		add_menu_page(
			__( 'KennelFlow Vet bookings', 'kennelflow-vet' ),
			__( 'KennelFlow Vet', 'kennelflow-vet' ),
			KennelFlow_Vet_Capabilities::CAP_VIEW_BOOKINGS,
			'kfvet-booking-viewer-hub',
			array( __CLASS__, 'render_booking_viewer_hub' ),
			'dashicons-heart',
			26
		);

		add_submenu_page(
			'kfvet-booking-viewer-hub',
			__( 'Vet bookings', 'kennelflow-vet' ),
			__( 'Vet bookings', 'kennelflow-vet' ),
			KennelFlow_Vet_Capabilities::CAP_VIEW_BOOKINGS,
			'edit.php?post_type=' . kennelflow_vet_get_booking_post_type(),
			array( __CLASS__, 'render_booking_viewer_hub' )
		);

		add_submenu_page(
			'kfvet-booking-viewer-hub',
			__( 'Vet calendar', 'kennelflow-vet' ),
			__( 'Vet calendar', 'kennelflow-vet' ),
			KennelFlow_Vet_Capabilities::CAP_VIEW_BOOKINGS,
			'kfvet-calendar',
			array( __CLASS__, 'render_calendar_page' )
		);
	}

	/**
	 * Hub landing: redirect to booking list.
	 *
	 * @return void
	 */
	public static function render_booking_viewer_hub() {
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . kennelflow_vet_get_booking_post_type() ) );
		exit;
	}

	/**
	 * Submenu: per-location hours, holidays, blackouts (React).
	 *
	 * @return void
	 */
	public static function register_facility_settings_page() {
		$parent = kfvet_get_hub_menu_slug();
		add_submenu_page(
			$parent,
			__( 'Facility rules', 'kennelflow-vet' ),
			__( 'Facility rules', 'kennelflow-vet' ),
			KennelFlow_Vet_Capabilities::CAP_READ_FACILITY,
			'kfvet-facility-settings',
			array( __CLASS__, 'render_facility_settings_page' )
		);
	}

	/**
	 * Submenu: location terms (taxonomy UI).
	 *
	 * Shortcut to kfvet_location terms (exam rooms). KennelFlow Hub locations (kf_location) are separate.
	 *
	 * @return void
	 */
	public static function register_locations_page() {
		$parent = kfvet_get_hub_menu_slug();
		add_submenu_page(
			$parent,
			__( 'Clinic locations (rooms)', 'kennelflow-vet' ),
			__( 'Clinic locations', 'kennelflow-vet' ),
			KennelFlow_Vet_Capabilities::CAP_MANAGE_BOOKINGS,
			'kfvet-locations',
			array( __CLASS__, 'redirect_to_locations_terms_screen' )
		);
	}

	/**
	 * Send staff to the kfvet_location term screen (rooms use this taxonomy).
	 *
	 * @return void
	 */
	public static function redirect_to_locations_terms_screen() {
		wp_safe_redirect( admin_url( 'edit-tags.php?taxonomy=kfvet_location&post_type=kfvet_room' ) );
		exit;
	}

	/**
	 * Runs late on admin_menu after KennelFlow Vet submenus are added.
	 *
	 * @return void
	 */
	public static function on_admin_menus_registered() {
		/**
		 * Fires after KennelFlow Vet registers admin submenus under Pets (Calendar, EMR screens, etc.).
		 * Add-ons may hook here (priority 999) to append submenu pages.
		 *
		 * @since 0.1.0
		 */
		do_action( 'kfvet_admin_menus_registered' );
	}

	/**
	 * Calendar screen markup (data loaded via REST in admin-calendar.js).
	 *
	 * @return void
	 */
	public static function render_calendar_page() {
		$hub_calendar_url = '';
		if ( function_exists( 'ltkf_get_pet_post_type' ) && post_type_exists( ltkf_get_pet_post_type() ) ) {
			if ( class_exists( '\Landtech\KennelFlow\Core\AdminCalendar' ) && method_exists( '\Landtech\KennelFlow\Core\AdminCalendar', 'required_cap' ) ) {
				$hub_cap = apply_filters( 'kennelflow_vet_admin_calendar_capability', \Landtech\KennelFlow\Core\AdminCalendar::required_cap() );
			} else {
				$hub_cap = apply_filters( 'kennelflow_vet_admin_calendar_capability', 'edit_posts' );
			}
			if ( current_user_can( $hub_cap ) ) {
				$hub_calendar_url = admin_url( 'admin.php?page=kf-calendar' );
			}
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Vet booking calendar', 'kennelflow-vet' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Month, week, day, and list views use UTC times from your bookings. Navigate with the calendar controls.', 'kennelflow-vet' ); ?></p>
			<?php if ( '' !== $hub_calendar_url ) : ?>
				<p class="description">
					<?php
					printf(
						'<a href="%1$s">%2$s</a> — %3$s',
						esc_url( $hub_calendar_url ),
						esc_html__( 'Pets → Calendar', 'kennelflow-vet' ),
						esc_html__( 'add or edit bookings in the KennelFlow Omni-Booking calendar.', 'kennelflow-vet' )
					);
					?>
				</p>
			<?php endif; ?>
			<?php if ( ! is_readable( KENNELFLOW_VET_PLUGIN_DIR . 'assets/dist/admin-calendar.js' ) ) : ?>
				<div class="notice notice-warning inline"><p>
					<?php esc_html_e( 'Calendar UI assets are missing. From the kennelflow_vet plugin folder run: npm install && npm run build', 'kennelflow-vet' ); ?>
				</p></div>
			<?php endif; ?>
			<div id="kennelflow-vet-calendar-root" class="kfvet-calendar-root" aria-live="polite"></div>
		</div>
		<?php
	}

	/**
	 * Facility rules (hours, holidays, blackouts per location).
	 *
	 * @return void
	 */
	public static function render_facility_settings_page() {
		if ( ! current_user_can( KennelFlow_Vet_Capabilities::CAP_READ_FACILITY )
			&& ! current_user_can( KennelFlow_Vet_Capabilities::CAP_MANAGE_BOOKINGS )
			&& ! current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_EMR )
			&& ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view facility rules.', 'kennelflow-vet' ) );
		}
		$can_edit_facility = current_user_can( KennelFlow_Vet_Capabilities::CAP_MANAGE_BOOKINGS )
			|| current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_EMR )
			|| current_user_can( 'manage_options' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Facility rules', 'kennelflow-vet' ); ?></h1>
			<p class="description">
				<?php esc_html_e( 'Configure operating hours, holiday closures, and blackout windows per location. Rules apply when “enforce rules” is on. Drop-off and pick-up times are checked in the location timezone.', 'kennelflow-vet' ); ?>
			</p>
			<?php if ( ! $can_edit_facility ) : ?>
				<div class="notice notice-info inline"><p>
					<?php esc_html_e( 'You can view facility rules but not change them. Clinical and billing roles can edit.', 'kennelflow-vet' ); ?>
				</p></div>
			<?php endif; ?>
			<?php if ( ! is_readable( KENNELFLOW_VET_PLUGIN_DIR . 'assets/dist/facility-settings.js' ) ) : ?>
				<div class="notice notice-warning inline"><p>
					<?php esc_html_e( 'Facility settings UI is missing. From the kennelflow_vet plugin folder run: npm install && npm run build', 'kennelflow-vet' ); ?>
				</p></div>
			<?php endif; ?>
			<div id="kennelflow-vet-facility-settings-root" class="kfvet-facility-settings-root" aria-live="polite"></div>
		</div>
		<?php
	}

	/**
	 * Register meta boxes.
	 *
	 * @return void
	 */
	public static function register_meta_boxes() {
		/**
		 * Whether to register the kf_pet Owner meta box in KennelFlow Vet.
		 *
		 * KennelFlow Core registers the Hub owner box and sets this to false to avoid duplicates.
		 *
		 * @since 0.1.0
		 *
		 * @param bool $register Default true.
		 */
		if ( apply_filters( 'kfvet_register_pet_owner_meta_box', true ) ) {
			add_meta_box(
				'kfvet_pet_owner',
				__( 'Owner', 'kennelflow-vet' ),
				array( __CLASS__, 'render_pet_owner_box' ),
				'kf_pet',
				'side',
				'default'
			);
		}

		add_meta_box(
			'kfvet_room_capacity',
			__( 'Capacity', 'kennelflow-vet' ),
			array( __CLASS__, 'render_room_capacity_box' ),
			'kfvet_room',
			'side',
			'default'
		);

		add_meta_box(
			'kfvet_booking_details',
			__( 'Booking details', 'kennelflow-vet' ),
			array( __CLASS__, 'render_booking_details_box' ),
			kennelflow_vet_get_booking_post_type(),
			'normal',
			'high'
		);

		$post_types = apply_filters( 'kfvet_audit_trail_meta_box_post_types', array( 'kf_pet' ) );
		if ( is_array( $post_types ) ) {
			foreach ( $post_types as $pet_pt ) {
				$pet_pt = sanitize_key( (string) $pet_pt );
				if ( '' === $pet_pt || ! post_type_exists( $pet_pt ) ) {
					continue;
				}
				add_meta_box(
					'kfvet_medical_audit_trail',
					__( 'Medical Audit Trail', 'kennelflow-vet' ),
					array( 'KennelFlow_Vet_Audit_Log_Table', 'render_meta_box' ),
					$pet_pt,
					'normal',
					'low'
				);
			}
		}
	}

	/**
	 * Pet: owner user ID.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function render_pet_owner_box( $post ) {
		wp_nonce_field( 'kfvet_save_pet_meta', 'kfvet_pet_meta_nonce', true );
		$uid  = kfvet_get_pet_owner_user_id( $post->ID );
		$user = $uid ? get_userdata( $uid ) : null;

		$users = KennelFlow_Vet_Roles::get_pet_owner_users_for_dropdown( $uid );
		?>
		<p>
			<label for="kfvet_owner_user_id"><?php esc_html_e( 'Owner', 'kennelflow-vet' ); ?></label>
		</p>
		<select name="kfvet_owner_user_id" id="kfvet_owner_user_id" class="widefat">
			<option value="0"><?php esc_html_e( '— No owner —', 'kennelflow-vet' ); ?></option>
			<?php foreach ( $users as $u ) : ?>
				<option value="<?php echo esc_attr( (string) $u->ID ); ?>" <?php selected( $uid, $u->ID ); ?>>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: display name, 2: login */
							__( '%1$s (%2$s)', 'kennelflow-vet' ),
							$u->display_name,
							$u->user_login
						)
					);
					?>
				</option>
			<?php endforeach; ?>
		</select>
		<p class="description">
			<?php esc_html_e( 'Only users with the Pet Owner role can be assigned. Add users under Users → Add New and assign them the Pet Owner role.', 'kennelflow-vet' ); ?>
		</p>
		<?php if ( $user && ! KennelFlow_Vet_Roles::user_is_pet_owner( $uid ) ) : ?>
			<div class="notice notice-warning inline" style="margin-top:8px;padding:8px;">
				<p><?php esc_html_e( 'The saved owner does not have the Pet Owner role. Assign that role to this user or pick another owner.', 'kennelflow-vet' ); ?></p>
			</div>
		<?php endif; ?>
		<?php
	}

	/**
	 * Kennel: capacity.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function render_room_capacity_box( $post ) {
		wp_nonce_field( 'kfvet_save_room_meta', 'kfvet_room_meta_nonce', true );
		$cap = (int) get_post_meta( $post->ID, KennelFlow_Vet_Post_Meta::ROOM_CAPACITY, true );
		if ( $cap < 1 ) {
			$cap = 1;
		}
		?>
		<p>
			<label for="kfvet_capacity"><?php esc_html_e( 'Capacity (animals)', 'kennelflow-vet' ); ?></label>
			<input type="number" min="1" class="small-text" id="kfvet_capacity" name="kfvet_capacity" value="<?php echo esc_attr( (string) $cap ); ?>" />
		</p>
		<?php
	}

	/**
	 * Booking: pet, kennel, interval, status.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function render_booking_details_box( $post ) {
		$can_edit = current_user_can( 'edit_post', $post->ID );

		if ( ! $can_edit ) {
			self::render_booking_details_readonly( $post );
			return;
		}

		wp_nonce_field( 'kfvet_save_booking_meta', 'kfvet_booking_meta_nonce', true );

		$pet_id  = (int) get_post_meta( $post->ID, KennelFlow_Vet_Post_Meta::BOOKING_PET_ID, true );
		$room_id = (int) get_post_meta( $post->ID, KennelFlow_Vet_Post_Meta::BOOKING_ROOM_ID, true );
		$start_gmt = (string) get_post_meta( $post->ID, KennelFlow_Vet_Post_Meta::BOOKING_START_GMT, true );
		$end_gmt   = (string) get_post_meta( $post->ID, KennelFlow_Vet_Post_Meta::BOOKING_END_GMT, true );
		$status  = (string) get_post_meta( $post->ID, KennelFlow_Vet_Post_Meta::BOOKING_STATUS, true );
		if ( '' === $status ) {
			$status = 'pending';
		}
		$reason_for_visit   = (string) get_post_meta( $post->ID, KennelFlow_Vet_Post_Meta::BOOKING_REASON_FOR_VISIT, true );
		$appointment_notes  = (string) get_post_meta( $post->ID, KennelFlow_Vet_Post_Meta::BOOKING_APPOINTMENT_NOTES, true );

		$display_tz = function_exists( 'wp_timezone_string' ) ? (string) wp_timezone_string() : 'UTC';
		if ( '' === $display_tz ) {
			$display_tz = 'UTC';
		}
		$start = function_exists( 'ltkf_gmt_to_local_mysql' ) ? ltkf_gmt_to_local_mysql( $start_gmt, $display_tz ) : $start_gmt;
		$end   = function_exists( 'ltkf_gmt_to_local_mysql' ) ? ltkf_gmt_to_local_mysql( $end_gmt, $display_tz ) : $end_gmt;

		$pets  = self::get_posts_options( 'kf_pet' );
		$rooms = self::get_room_options();

		$statuses = array(
			'pending'    => __( 'Pending', 'kennelflow-vet' ),
			'confirmed'  => __( 'Confirmed', 'kennelflow-vet' ),
			'checked_in' => __( 'Checked in', 'kennelflow-vet' ),
			'cancelled'  => __( 'Cancelled', 'kennelflow-vet' ),
			'expired'    => __( 'Expired', 'kennelflow-vet' ),
		);
		?>
		<table class="form-table"><tbody>
		<tr>
			<th scope="row"><label for="kfvet_booking_pet_id"><?php esc_html_e( 'Pet', 'kennelflow-vet' ); ?></label></th>
			<td>
				<select name="kfvet_booking_pet_id" id="kfvet_booking_pet_id">
					<option value="0"><?php esc_html_e( '— Select —', 'kennelflow-vet' ); ?></option>
					<?php foreach ( $pets as $pid => $label ) : ?>
						<option value="<?php echo esc_attr( (string) $pid ); ?>" <?php selected( $pet_id, $pid ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="kfvet_booking_room_id"><?php esc_html_e( 'Kennel', 'kennelflow-vet' ); ?></label></th>
			<td>
				<select name="kfvet_booking_room_id" id="kfvet_booking_room_id">
					<option value="0"><?php esc_html_e( '— Select —', 'kennelflow-vet' ); ?></option>
					<?php foreach ( $rooms as $rid => $label ) : ?>
						<option value="<?php echo esc_attr( (string) $rid ); ?>" <?php selected( $room_id, $rid ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="kfvet_booking_start_gmt"><?php esc_html_e( 'Start', 'kennelflow-vet' ); ?></label></th>
			<td>
				<input type="text" class="regular-text" name="kfvet_booking_start_gmt" id="kfvet_booking_start_gmt" value="<?php echo esc_attr( $start ); ?>" placeholder="<?php echo esc_attr__( 'YYYY-MM-DD HH:MM:SS', 'kennelflow-vet' ); ?>" />
				<p class="description">
					<?php
					printf(
						/* translators: %s: IANA timezone string */
						esc_html__( 'Local time in %s. Stored as UTC in the database.', 'kennelflow-vet' ),
						esc_html( $display_tz )
					);
					?>
				</p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="kfvet_booking_end_gmt"><?php esc_html_e( 'End', 'kennelflow-vet' ); ?></label></th>
			<td>
				<input type="text" class="regular-text" name="kfvet_booking_end_gmt" id="kfvet_booking_end_gmt" value="<?php echo esc_attr( $end ); ?>" placeholder="<?php echo esc_attr__( 'YYYY-MM-DD HH:MM:SS', 'kennelflow-vet' ); ?>" />
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="kfvet_booking_status"><?php esc_html_e( 'Status', 'kennelflow-vet' ); ?></label></th>
			<td>
				<select name="kfvet_booking_status" id="kfvet_booking_status">
					<?php foreach ( $statuses as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $status, $value ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="kfvet_booking_reason_for_visit"><?php esc_html_e( 'Reason for visit', 'kennelflow-vet' ); ?></label></th>
			<td>
				<input type="text" class="large-text" name="kfvet_booking_reason_for_visit" id="kfvet_booking_reason_for_visit" value="<?php echo esc_attr( $reason_for_visit ); ?>" />
				<p class="description"><?php esc_html_e( 'Chief complaint or visit purpose shown to clinical staff.', 'kennelflow-vet' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="kfvet_booking_appointment_notes"><?php esc_html_e( 'Appointment notes', 'kennelflow-vet' ); ?></label></th>
			<td>
				<textarea class="large-text" rows="4" name="kfvet_booking_appointment_notes" id="kfvet_booking_appointment_notes"><?php echo esc_textarea( $appointment_notes ); ?></textarea>
				<p class="description"><?php esc_html_e( 'Internal notes for the care team (not shown on the owner portal).', 'kennelflow-vet' ); ?></p>
			</td>
		</tr>
		</tbody></table>
		<?php
		self::render_boarding_booking_snapshot( (int) $post->ID );
	}

	/**
	 * Show boarding quote / intake / interview meta when present.
	 *
	 * @param int $post_id Booking post ID.
	 * @return void
	 */
	protected static function render_boarding_booking_snapshot( $post_id ) {
		$post_id    = absint( $post_id );
		$quote_raw  = (string) get_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_BOARDING_QUOTE_JSON, true );
		$intake_raw = (string) get_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_BOARDING_INTAKE_JSON, true );
		$interview  = (string) get_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_BOARDING_INTERVIEW_REQUESTED, true );
		$price_app  = (string) get_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_BOARDING_PRICE_APPLICATION, true );
		$wc_oid     = (int) get_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_WC_ORDER_ID, true );
		if ( '' === $quote_raw && '' === $intake_raw && '1' !== $interview && '' === $price_app && $wc_oid < 1 ) {
			return;
		}
		$quote  = $quote_raw ? json_decode( $quote_raw, true ) : null;
		$intake = $intake_raw ? json_decode( $intake_raw, true ) : null;
		?>
		<h4><?php esc_html_e( 'Boarding snapshot', 'kennelflow-vet' ); ?></h4>
		<?php if ( '' !== $price_app ) : ?>
			<p><strong><?php esc_html_e( 'Price mode (at booking):', 'kennelflow-vet' ); ?></strong> <?php echo esc_html( $price_app ); ?></p>
		<?php endif; ?>
		<?php if ( is_array( $quote ) ) : ?>
			<p>
				<strong><?php esc_html_e( 'Quoted total:', 'kennelflow-vet' ); ?></strong>
				<?php
				if ( isset( $quote['total'] ) ) {
					echo esc_html( (string) $quote['total'] );
					if ( ! empty( $quote['currency'] ) ) {
						echo ' ' . esc_html( (string) $quote['currency'] );
					}
				} else {
					echo esc_html( '—' );
				}
				?>
			</p>
			<?php if ( ! empty( $quote['line_items'] ) && is_array( $quote['line_items'] ) ) : ?>
				<ul style="list-style:disc;margin-left:1.25em;">
					<?php foreach ( $quote['line_items'] as $li ) : ?>
						<?php
						if ( ! is_array( $li ) ) {
							continue;
						}
						$lab = isset( $li['label'] ) ? (string) $li['label'] : '';
						$tot = isset( $li['total'] ) ? (string) $li['total'] : '';
						?>
						<li><?php echo esc_html( $lab . ( '' !== $tot ? ' — ' . $tot : '' ) ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		<?php endif; ?>
		<?php if ( is_array( $intake ) && ( ! empty( $intake['emergency_contact_name'] ) || ! empty( $intake['emergency_contact_phone'] ) || ! empty( $intake['special_instructions'] ) ) ) : ?>
			<p><strong><?php esc_html_e( 'Intake', 'kennelflow-vet' ); ?></strong></p>
			<table class="form-table"><tbody>
				<?php if ( ! empty( $intake['emergency_contact_name'] ) ) : ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Emergency contact', 'kennelflow-vet' ); ?></th>
						<td><?php echo esc_html( (string) $intake['emergency_contact_name'] ); ?></td>
					</tr>
				<?php endif; ?>
				<?php if ( ! empty( $intake['emergency_contact_phone'] ) ) : ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Emergency phone', 'kennelflow-vet' ); ?></th>
						<td><?php echo esc_html( (string) $intake['emergency_contact_phone'] ); ?></td>
					</tr>
				<?php endif; ?>
				<?php if ( ! empty( $intake['special_instructions'] ) ) : ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Special instructions', 'kennelflow-vet' ); ?></th>
						<td><?php echo nl2br( esc_html( (string) $intake['special_instructions'] ) ); ?></td>
					</tr>
				<?php endif; ?>
			</tbody></table>
		<?php endif; ?>
		<?php if ( '1' === $interview ) : ?>
			<p><strong><?php esc_html_e( 'Pre-boarding interview requested.', 'kennelflow-vet' ); ?></strong></p>
		<?php endif; ?>
		<?php if ( $wc_oid > 0 ) : ?>
			<p>
				<strong><?php esc_html_e( 'WooCommerce order ID:', 'kennelflow-vet' ); ?></strong>
				<?php echo esc_html( (string) $wc_oid ); ?>
			</p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Booking meta read-only (view bookings role).
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	protected static function render_booking_details_readonly( $post ) {
		$pet_id  = (int) get_post_meta( $post->ID, KennelFlow_Vet_Post_Meta::BOOKING_PET_ID, true );
		$room_id = (int) get_post_meta( $post->ID, KennelFlow_Vet_Post_Meta::BOOKING_ROOM_ID, true );
		$start_gmt = (string) get_post_meta( $post->ID, KennelFlow_Vet_Post_Meta::BOOKING_START_GMT, true );
		$end_gmt   = (string) get_post_meta( $post->ID, KennelFlow_Vet_Post_Meta::BOOKING_END_GMT, true );
		$status  = (string) get_post_meta( $post->ID, KennelFlow_Vet_Post_Meta::BOOKING_STATUS, true );
		if ( '' === $status ) {
			$status = 'pending';
		}
		$reason_for_visit  = (string) get_post_meta( $post->ID, KennelFlow_Vet_Post_Meta::BOOKING_REASON_FOR_VISIT, true );
		$appointment_notes = (string) get_post_meta( $post->ID, KennelFlow_Vet_Post_Meta::BOOKING_APPOINTMENT_NOTES, true );

		$start = function_exists( 'ltkf_format_gmt_datetime' ) ? ltkf_format_gmt_datetime( $start_gmt ) : $start_gmt;
		$end   = function_exists( 'ltkf_format_gmt_datetime' ) ? ltkf_format_gmt_datetime( $end_gmt ) : $end_gmt;

		$pet_title  = $pet_id > 0 ? get_the_title( $pet_id ) : '—';
		$room_title = $room_id > 0 ? get_the_title( $room_id ) : '—';
		?>
		<p class="description"><?php esc_html_e( 'You can view this booking but not edit it.', 'kennelflow-vet' ); ?></p>
		<table class="form-table"><tbody>
			<tr>
				<th scope="row"><?php esc_html_e( 'Pet', 'kennelflow-vet' ); ?></th>
				<td><?php echo esc_html( $pet_title ); ?></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Kennel', 'kennelflow-vet' ); ?></th>
				<td><?php echo esc_html( $room_title ); ?></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Start', 'kennelflow-vet' ); ?></th>
				<td><?php echo esc_html( $start ); ?></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'End', 'kennelflow-vet' ); ?></th>
				<td><?php echo esc_html( $end ); ?></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Status', 'kennelflow-vet' ); ?></th>
				<td><?php echo esc_html( $status ); ?></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Reason for visit', 'kennelflow-vet' ); ?></th>
				<td><?php echo '' !== $reason_for_visit ? esc_html( $reason_for_visit ) : '—'; ?></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Appointment notes', 'kennelflow-vet' ); ?></th>
				<td><?php echo '' !== $appointment_notes ? nl2br( esc_html( $appointment_notes ) ) : '—'; ?></td>
			</tr>
		</tbody></table>
		<?php
		self::render_boarding_booking_snapshot( (int) $post->ID );
	}

	/**
	 * Posts map id => title for select.
	 *
	 * @param string $post_type Post type.
	 * @return array<int,string>
	 */
	protected static function get_posts_options( $post_type ) {
		// phpcs:disable WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Admin dropdowns.
		$q   = new WP_Query(
			array(
				'post_type'      => $post_type,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page' => 500,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);
		$out = array();
		foreach ( $q->posts as $p ) {
			$out[ (int) $p->ID ] = get_the_title( $p ) ? get_the_title( $p ) : '#' . (int) $p->ID;
		}
		// phpcs:enable WordPress.WP.PostsPerPage.posts_per_page_posts_per_page
		return $out;
	}

	/**
	 * Rooms with location labels.
	 *
	 * @return array<int,string>
	 */
	protected static function get_room_options() {
		// phpcs:disable WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Admin dropdowns.
		$q   = new WP_Query(
			array(
				'post_type'      => 'kfvet_room',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page' => 500,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);
		$out = array();
		foreach ( $q->posts as $p ) {
			$title = get_the_title( $p ) ? get_the_title( $p ) : '#' . (int) $p->ID;
			$terms = get_the_terms( $p->ID, 'kfvet_location' );
			if ( is_array( $terms ) && ! empty( $terms ) ) {
				$names  = wp_list_pluck( $terms, 'name' );
				$title .= ' — ' . implode( ', ', $names );
			}
			$out[ (int) $p->ID ] = $title;
		}
		// phpcs:enable WordPress.WP.PostsPerPage.posts_per_page_posts_per_page
		return $out;
	}

	/**
	 * Save meta for our CPTs.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 * @return void
	 */
	public static function save_post( $post_id, $post ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ! $post instanceof WP_Post ) {
			return;
		}

		$type = $post->post_type;

		if ( 'kf_pet' === $type ) {
			self::save_pet_meta( $post_id );
			KennelFlow_Vet_Admin_EMR::save_post( $post_id, $post );
			return;
		}
		if ( 'kfvet_room' === $type ) {
			self::save_room_meta( $post_id );
			return;
		}
		if ( kennelflow_vet_get_booking_post_type() === $type ) {
			self::save_booking_meta( $post_id );
		}
	}

	/**
	 * Verify meta box nonce without using check_admin_referer().
	 *
	 * The check_admin_referer() function calls wp_die() when verification fails; save_post handlers must
	 * return early instead so the rest of the post save can complete.
	 *
	 * Security: If the nonce field is missing or invalid, this returns false and callers must return
	 * before any post meta changes. Meta writes cannot proceed without a true return, so a missing
	 * nonce is not a bypass. wp_die() is not used here because save_post runs for many requests
	 * (REST, autosave, bulk actions) that may omit a given meta box nonce while still saving the post;
	 * wp_die() would abort the entire save and corrupt core/editor flows (WordPress coding practice).
	 *
	 * @param string $action Nonce action string.
	 * @param string $field  $_POST key holding the nonce value.
	 * @return bool True when the nonce is present and valid; false otherwise.
	 */
	protected static function verify_meta_box_nonce( $action, $field ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce value read for wp_verify_nonce() (same check check_admin_referer() uses internally).
		if ( ! isset( $_POST[ $field ] ) ) {
			return false;
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST[ $field ] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( ! wp_verify_nonce( $nonce, $action ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Save pet meta.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	protected static function save_pet_meta( $post_id ) {
		if ( ! self::verify_meta_box_nonce( 'kfvet_save_pet_meta', 'kfvet_pet_meta_nonce' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified via verify_meta_box_nonce().
		$uid = isset( $_POST['kfvet_owner_user_id'] ) ? absint( wp_unslash( $_POST['kfvet_owner_user_id'] ) ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( $uid > 0 && ! KennelFlow_Vet_Roles::user_is_pet_owner( $uid ) ) {
			return;
		}
		if ( $uid > 0 ) {
			update_post_meta( $post_id, KennelFlow_Vet_Post_Meta::PET_OWNER_USER_ID, $uid );
			update_post_meta( $post_id, kfvet_hub_owner_user_meta_key(), $uid );
		} else {
			delete_post_meta( $post_id, KennelFlow_Vet_Post_Meta::PET_OWNER_USER_ID );
			delete_post_meta( $post_id, kfvet_hub_owner_user_meta_key() );
		}
	}

	/**
	 * Save kennel meta.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	protected static function save_room_meta( $post_id ) {
		if ( ! self::verify_meta_box_nonce( 'kfvet_save_room_meta', 'kfvet_room_meta_nonce' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified via verify_meta_box_nonce().
		$cap = isset( $_POST['kfvet_capacity'] ) ? absint( wp_unslash( $_POST['kfvet_capacity'] ) ) : 1;
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( $cap < 1 ) {
			$cap = 1;
		}
		update_post_meta( $post_id, KennelFlow_Vet_Post_Meta::ROOM_CAPACITY, $cap );
	}

	/**
	 * Save booking meta.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	protected static function save_booking_meta( $post_id ) {
		if ( ! self::verify_meta_box_nonce( 'kfvet_save_booking_meta', 'kfvet_booking_meta_nonce' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified via verify_meta_box_nonce().
		$pet_id = isset( $_POST['kfvet_booking_pet_id'] ) ? absint( wp_unslash( $_POST['kfvet_booking_pet_id'] ) ) : 0;
		$room   = isset( $_POST['kfvet_booking_room_id'] ) ? absint( wp_unslash( $_POST['kfvet_booking_room_id'] ) ) : 0;

		if ( $pet_id > 0 ) {
			update_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_PET_ID, $pet_id );
		} else {
			delete_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_PET_ID );
		}
		if ( $room > 0 ) {
			update_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_ROOM_ID, $room );
		} else {
			delete_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_ROOM_ID );
		}

		$start_local = isset( $_POST['kfvet_booking_start_gmt'] ) ? sanitize_text_field( wp_unslash( $_POST['kfvet_booking_start_gmt'] ) ) : '';
		$end_local   = isset( $_POST['kfvet_booking_end_gmt'] ) ? sanitize_text_field( wp_unslash( $_POST['kfvet_booking_end_gmt'] ) ) : '';

		$status = isset( $_POST['kfvet_booking_status'] ) ? sanitize_key( wp_unslash( $_POST['kfvet_booking_status'] ) ) : 'pending';
		$reason = isset( $_POST['kfvet_booking_reason_for_visit'] ) ? KennelFlow_Vet_Post_Meta::sanitize_clinic_text( wp_unslash( $_POST['kfvet_booking_reason_for_visit'] ) ) : '';
		$notes  = isset( $_POST['kfvet_booking_appointment_notes'] ) ? KennelFlow_Vet_Post_Meta::sanitize_clinic_text( wp_unslash( $_POST['kfvet_booking_appointment_notes'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$start = function_exists( 'ltkf_local_mysql_to_gmt' ) ? ltkf_local_mysql_to_gmt( $start_local ) : $start_local;
		$end   = function_exists( 'ltkf_local_mysql_to_gmt' ) ? ltkf_local_mysql_to_gmt( $end_local ) : $end_local;

		$start_ok = KennelFlow_Vet_Availability::parse_gmt_mysql( $start );
		if ( ! is_wp_error( $start_ok ) ) {
			update_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_START_GMT, $start_ok );
		} elseif ( '' === $start_local ) {
			delete_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_START_GMT );
		}

		$end_ok = KennelFlow_Vet_Availability::parse_gmt_mysql( $end );
		if ( ! is_wp_error( $end_ok ) ) {
			update_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_END_GMT, $end_ok );
		} elseif ( '' === $end_local ) {
			delete_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_END_GMT );
		}

		$status = KennelFlow_Vet_Post_Meta::sanitize_booking_status( $status );
		update_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_STATUS, $status );

		if ( '' !== $reason ) {
			update_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_REASON_FOR_VISIT, $reason );
		} else {
			delete_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_REASON_FOR_VISIT );
		}
		if ( '' !== $notes ) {
			update_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_APPOINTMENT_NOTES, $notes );
		} else {
			delete_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_APPOINTMENT_NOTES );
		}
	}

	/**
	 * Booking list columns.
	 *
	 * @param string[] $columns Columns.
	 * @return string[]
	 */
	public static function booking_columns( $columns ) {
		$extra = array(
			'kfvet_booking_status' => __( 'Status', 'kennelflow-vet' ),
			'kfvet_booking_pet'    => __( 'Pet', 'kennelflow-vet' ),
			'kfvet_booking_room'   => __( 'Room', 'kennelflow-vet' ),
			'kfvet_booking_start'  => __( 'Start', 'kennelflow-vet' ),
			'kfvet_booking_end'    => __( 'End', 'kennelflow-vet' ),
		);
		if ( isset( $columns['title'] ) ) {
			$out = array();
			foreach ( $columns as $key => $label ) {
				$out[ $key ] = $label;
				if ( 'title' === $key ) {
					$out = array_merge( $out, $extra );
				}
			}
			return $out;
		}
		return array_merge( $columns, $extra );
	}

	/**
	 * Booking list column output.
	 *
	 * @param string $column Column key.
	 * @param int    $post_id Post ID.
	 * @return void
	 */
	public static function booking_custom_column( $column, $post_id ) {
		switch ( $column ) {
			case 'kfvet_booking_status':
				$s = (string) get_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_STATUS, true );
				echo $s ? esc_html( $s ) : esc_html__( '—', 'kennelflow-vet' );
				break;
			case 'kfvet_booking_pet':
				$pid = (int) get_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_PET_ID, true );
				echo $pid ? esc_html( get_the_title( $pid ) ) : esc_html__( '—', 'kennelflow-vet' );
				break;
			case 'kfvet_booking_room':
				$rid = (int) get_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_ROOM_ID, true );
				echo $rid ? esc_html( get_the_title( $rid ) ) : esc_html__( '—', 'kennelflow-vet' );
				break;
			case 'kfvet_booking_start':
				$sgmt = (string) get_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_START_GMT, true );
				$out  = function_exists( 'ltkf_format_gmt_datetime' ) ? ltkf_format_gmt_datetime( $sgmt ) : $sgmt;
				echo esc_html( $out );
				break;
			case 'kfvet_booking_end':
				$egmt = (string) get_post_meta( $post_id, KennelFlow_Vet_Post_Meta::BOOKING_END_GMT, true );
				$out  = function_exists( 'ltkf_format_gmt_datetime' ) ? ltkf_format_gmt_datetime( $egmt ) : $egmt;
				echo esc_html( $out );
				break;
			default:
				break;
		}
	}
}
