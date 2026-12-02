<?php
/**
 * Admin: AI SOAP dictation (React + MediaRecorder) on pet EMR screens.
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Admin_AI_Dictation
 */
class KennelFlow_Vet_Admin_AI_Dictation {

	/**
	 * Script handle for the built React bundle.
	 */
	const SCRIPT_HANDLE = 'kennelflow-vet-ai-dictation';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_scripts' ), 20 );
	}

	/**
	 * Enqueue AI dictation bundle on EMR pet edit screens.
	 *
	 * @param string $hook_suffix Current admin screen.
	 * @return void
	 */
	public static function enqueue_scripts( $hook_suffix ) {
		if ( 'post.php' !== $hook_suffix && 'post-new.php' !== $hook_suffix ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! KennelFlow_Vet_Pet_Types::is_emr_pet_post_type( $screen->post_type ) ) {
			return;
		}

		if ( ! KennelFlow_Vet_Admin_EMR::can_edit_soap() ) {
			return;
		}

		$bundle = KENNELFLOW_VET_PLUGIN_DIR . 'assets/dist/ai-dictation.js';
		$css    = KENNELFLOW_VET_PLUGIN_DIR . 'assets/dist/ai-dictation.css';

		if ( ! is_readable( $bundle ) ) {
			add_action(
				'admin_notices',
				static function () {
					printf(
						'<div class="notice notice-warning is-dismissible"><p>%s</p></div>',
						esc_html__( 'AI dictation assets are missing. From the kennelflow_vet plugin folder run: npm install && npm run build', 'kennelflow-vet' )
					);
				}
			);
			return;
		}

		wp_enqueue_script(
			self::SCRIPT_HANDLE,
			KENNELFLOW_VET_PLUGIN_URL . 'assets/dist/ai-dictation.js',
			kennelflow_vet_react_script_dependencies(),
			KENNELFLOW_VET_VERSION,
			true
		);

		wp_localize_script(
			self::SCRIPT_HANDLE,
			'kennelflowVetAiDictation',
			array(
				'restUrl' => esc_url_raw( rest_url( 'kennelflow-vet/v1/ai/soap-parse' ) ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'i18n'    => array(
					'startRecording' => __( 'Start recording', 'kennelflow-vet' ),
					'stopRecording'  => __( 'Stop recording', 'kennelflow-vet' ),
					'processing'     => __( 'Processing with AI…', 'kennelflow-vet' ),
					'micDenied'      => __( 'Microphone access was denied. Allow microphone access for this site to use AI dictation.', 'kennelflow-vet' ),
					'apiError'       => __( 'AI processing failed. Try again or configure an AI provider under Settings → Connectors.', 'kennelflow-vet' ),
					'noAudio'        => __( 'No audio was captured.', 'kennelflow-vet' ),
					'notSupported'   => __( 'Recording is not supported in this browser.', 'kennelflow-vet' ),
				),
			)
		);

		if ( is_readable( $css ) ) {
			wp_enqueue_style(
				'kennelflow-vet-ai-dictation',
				KENNELFLOW_VET_PLUGIN_URL . 'assets/dist/ai-dictation.css',
				array(),
				KENNELFLOW_VET_VERSION
			);
		}
	}
}
