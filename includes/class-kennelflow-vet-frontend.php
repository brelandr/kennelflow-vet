<?php
/**
 * Shortcodes and public booking UI.
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Frontend
 */
class KennelFlow_Vet_Frontend {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_shortcode( 'kennelflow_vet_booking', array( __CLASS__, 'shortcode_booking_wizard' ) );
		add_shortcode( 'kfvet_booking', array( __CLASS__, 'shortcode_booking_wizard' ) );
		// Backward compatibility: Core defers `[ltkf_booking]` when Vet is active; pages may still use it.
		add_shortcode( 'ltkf_booking', array( __CLASS__, 'shortcode_booking_wizard' ) );
	}

	/**
	 * Multi-step boarding booking wizard (React).
	 *
	 * @param string[] $atts Shortcode attributes.
	 * @return string
	 */
	public static function shortcode_booking_wizard( $atts ) {
		unset( $atts );
		$path_js = KENNELFLOW_VET_PLUGIN_DIR . 'assets/dist/booking-wizard.js';
		if ( ! is_readable( $path_js ) ) {
			return '<p class="kfvet-booking-wizard-missing">' . esc_html__( 'Booking form assets are missing. From the KennelFlow Vet plugin folder run: npm install && npm run build', 'kennelflow-vet' ) . '</p>';
		}
		self::enqueue_wizard_assets();

		return '<div id="kfvet-booking-wizard-root" class="kfvet-booking-wizard-root" aria-live="polite"></div>';
	}

	/**
	 * Scripts and styles for the booking wizard bundle.
	 *
	 * @return void
	 */
	public static function enqueue_wizard_assets() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;

		$path_js  = KENNELFLOW_VET_PLUGIN_DIR . 'assets/dist/booking-wizard.js';
		$path_css = KENNELFLOW_VET_PLUGIN_DIR . 'assets/dist/booking-wizard.css';
		if ( is_readable( $path_js ) ) {
			wp_enqueue_script(
				'kfvet-booking-wizard',
				KENNELFLOW_VET_PLUGIN_URL . 'assets/dist/booking-wizard.js',
				kennelflow_vet_react_script_dependencies(),
				KENNELFLOW_VET_VERSION,
				true
			);
			wp_localize_script(
				'kfvet-booking-wizard',
				'kfvetBookingWizard',
				array(
					'restUrl'                      => esc_url_raw( rest_url( 'kennelflow-vet/v1/' ) ),
					'kennelflowRestUrl'            => esc_url_raw( rest_url( 'kennelflow/v1/' ) ),
					'boardingRestUrl'              => defined( 'KENNELFLOW_BOARDING_VERSION' )
						? esc_url_raw( rest_url( 'kennelflow-boarding/v1/' ) )
						: '',
					'nonce'                        => wp_create_nonce( 'wp_rest' ),
					'isLoggedIn'                   => is_user_logged_in(),
					'loginUrl'                     => esc_url_raw( wp_login_url( get_permalink() ) ),
					'allowOwnerOnlineBoarding'     => function_exists( 'ltkf_is_owner_online_boarding_enabled' ) && ltkf_is_owner_online_boarding_enabled(),
					'complianceUploadUrl'          => esc_url_raw( rest_url( 'kennelflow/v1/compliance/upload' ) ),
					'complianceUploadAvailable'    => true,
					'i18n'                         => array(
						'needLogin'       => __( 'Log in with your pet owner account to request a boarding stay.', 'kennelflow-vet' ),
						'createAccount'   => __( 'Create an account', 'kennelflow-vet' ),
						'registerIntro'   => __( 'New pet owner? Create an account below. We will send a link to verify your email; then you can log in to book.', 'kennelflow-vet' ),
						'registerSuccess' => __( 'Account created. Check your email and click the verification link. After that, use Log in to continue.', 'kennelflow-vet' ),
					),
				)
			);
		}
		if ( is_readable( $path_css ) ) {
			wp_enqueue_style(
				'kfvet-booking-wizard',
				KENNELFLOW_VET_PLUGIN_URL . 'assets/dist/booking-wizard.css',
				array(),
				KENNELFLOW_VET_VERSION
			);
		}
	}
}
