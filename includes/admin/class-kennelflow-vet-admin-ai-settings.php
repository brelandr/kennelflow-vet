<?php
/**
 * Admin: AI SOAP note generator — OpenAI API key (Settings API).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Admin_AI_Settings
 */
class KennelFlow_Vet_Admin_AI_Settings {

	const PAGE_SLUG = 'kennelflow-vet-ai-configuration';

	const OPTION_GROUP = 'kennelflow_vet_ai_settings';

	const OPTION_KEY = 'kennelflow_vet_openai_api_key';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 30 );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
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
			__( 'AI Configuration', 'kennelflow-vet' ),
			__( 'AI Configuration', 'kennelflow-vet' ),
			KennelFlow_Vet_Capabilities::CAP_EDIT_EMR,
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Register option + field (password-style API key).
	 *
	 * @return void
	 */
	public static function register_settings() {
		register_setting(
			self::OPTION_GROUP,
			self::OPTION_KEY,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( __CLASS__, 'sanitize_api_key' ),
				'default'           => '',
			)
		);

		add_settings_section(
			'kennelflow_vet_ai_openai',
			__( 'OpenAI', 'kennelflow-vet' ),
			array( __CLASS__, 'render_section_openai' ),
			self::PAGE_SLUG
		);

		add_settings_field(
			self::OPTION_KEY,
			__( 'OpenAI API key', 'kennelflow-vet' ),
			array( __CLASS__, 'render_field_api_key' ),
			self::PAGE_SLUG,
			'kennelflow_vet_ai_openai'
		);
	}

	/**
	 * Sanitize stored API key.
	 *
	 * @param mixed $value Raw option value.
	 * @return string
	 */
	public static function sanitize_api_key( $value ) {
		if ( null === $value || false === $value ) {
			return '';
		}
		return sanitize_text_field( (string) $value );
	}

	/**
	 * Section description.
	 *
	 * @return void
	 */
	public static function render_section_openai() {
		echo '<p class="description">' . esc_html__( 'Required for AI-assisted SOAP notes (audio transcription and structured parsing). Audio is sent to OpenAI for processing.', 'kennelflow-vet' ) . '</p>';
	}

	/**
	 * Password field for API key.
	 *
	 * @return void
	 */
	public static function render_field_api_key() {
		$value = get_option( self::OPTION_KEY, '' );
		$value = is_string( $value ) ? $value : '';
		printf(
			'<input type="password" name="%1$s" id="%1$s" value="%2$s" class="regular-text" autocomplete="off" spellcheck="false" />',
			esc_attr( self::OPTION_KEY ),
			esc_attr( $value )
		);
		echo '<p class="description">' . esc_html__( 'Stored in the WordPress options table. Restrict who can access this screen.', 'kennelflow-vet' ) . '</p>';
	}

	/**
	 * Settings page markup.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_EMR ) ) {
			wp_die( esc_html__( 'You do not have permission to access AI configuration.', 'kennelflow-vet' ) );
		}

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'AI Configuration', 'kennelflow-vet' ) . '</h1>';

		echo '<form action="' . esc_url( admin_url( 'options.php' ) ) . '" method="post">';
		settings_fields( self::OPTION_GROUP );
		do_settings_sections( self::PAGE_SLUG );
		submit_button( __( 'Save changes', 'kennelflow-vet' ) );
		echo '</form>';
		echo '</div>';
	}
}
