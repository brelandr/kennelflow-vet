<?php
/**
 * Admin: AI SOAP dictation — uses WordPress core AI Client (Settings → Connectors).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Admin_AI_Settings
 */
class KennelFlow_Vet_Admin_AI_Settings {

	const PAGE_SLUG = 'kennelflow-vet-ai-configuration';

	/**
	 * Legacy option from pre–AI Client builds; removed on admin_init when present.
	 */
	const LEGACY_OPTION_KEY = 'kennelflow_vet_openai_api_key';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 30 );
		add_action( 'admin_init', array( __CLASS__, 'maybe_remove_legacy_api_key_option' ) );
	}

	/**
	 * Drop deprecated per-plugin API key storage (credentials live in core Connectors).
	 *
	 * @return void
	 */
	public static function maybe_remove_legacy_api_key_option() {
		if ( false !== get_option( self::LEGACY_OPTION_KEY, false ) ) {
			delete_option( self::LEGACY_OPTION_KEY );
		}
	}

	/**
	 * Submenu under KennelFlow Vet Clinical.
	 *
	 * @return void
	 */
	public static function register_menu() {
		$parent = function_exists( 'kennelflow_vet_get_clinic_menu_slug' ) ? kennelflow_vet_get_clinic_menu_slug() : ( function_exists( 'ltkf_get_hub_menu_slug' ) ? ltkf_get_hub_menu_slug() : 'edit.php?post_type=kf_pet' );
		add_submenu_page(
			$parent,
			__( 'AI dictation', 'kennelflow-vet' ),
			__( 'AI dictation', 'kennelflow-vet' ),
			KennelFlow_Vet_Capabilities::CAP_EDIT_EMR,
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Informational screen: site-level AI Connectors (no plugin-stored API keys).
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_EMR ) ) {
			wp_die( esc_html__( 'You do not have permission to access AI dictation settings.', 'kennelflow-vet' ) );
		}

		$connectors_url = admin_url( 'options-connectors.php' );
		$available      = KennelFlow_Vet_Ai_Client::is_available();

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'AI dictation', 'kennelflow-vet' ) . '</h1>';

		if ( $available ) {
			echo '<div class="notice notice-success inline"><p>';
			esc_html_e( 'WordPress AI is available on this site. Clinicians with EMR edit access can use dictation on pet encounter forms.', 'kennelflow-vet' );
			echo '</p></div>';
		} else {
			echo '<div class="notice notice-warning inline"><p>';
			esc_html_e( 'AI dictation is unavailable until WordPress 7.0 (or newer) is running and an AI provider is configured.', 'kennelflow-vet' );
			echo '</p></div>';
		}

		echo '<p class="description">';
		esc_html_e( 'KennelFlow Vet uses the WordPress AI Client built into core. API credentials are managed once at the site level — not in this plugin.', 'kennelflow-vet' );
		echo '</p>';

		echo '<p>';
		printf(
			'<a class="button button-primary" href="%1$s">%2$s</a>',
			esc_url( $connectors_url ),
			esc_html__( 'Open Settings → Connectors', 'kennelflow-vet' )
		);
		echo '</p>';

		echo '<p class="description">';
		esc_html_e( 'When dictation runs, captured audio and derived text are sent through your configured provider strictly for transcription and SOAP structuring. Follow clinic policy for sensitive information.', 'kennelflow-vet' );
		echo '</p>';
		echo '</div>';
	}
}
