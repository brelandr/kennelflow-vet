<?php
/**
 * REST: AI SOAP note pipeline (audio → transcription → structured SOAP JSON via WordPress AI Client).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_REST_AI_Controller
 */
class KennelFlow_Vet_REST_AI_Controller extends WP_REST_Controller {

	/**
	 * Namespace.
	 *
	 * @var string
	 */
	protected $namespace = 'kennelflow-vet/v1';

	/**
	 * Max upload size for audio (bytes), aligned with practical provider limits.
	 */
	const MAX_AUDIO_BYTES = 26214400;

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/ai/soap-parse',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'soap_parse' ),
					'permission_callback' => array( $this, 'permissions_edit_emr' ),
				),
			)
		);
	}

	/**
	 * EMR edit capability.
	 *
	 * @return bool
	 */
	public function permissions_edit_emr() {
		return current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_SOAP )
			|| current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_EMR )
			|| current_user_can( 'manage_options' );
	}

	/**
	 * POST multipart audio → WordPress AI Client transcription → structured SOAP JSON.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function soap_parse( $request ) {
		if ( ! KennelFlow_Vet_Ai_Client::is_available() ) {
			return KennelFlow_Vet_Ai_Client::unavailable_error();
		}

		$uploaded = $request->get_file_params();
		$files    = isset( $uploaded['file'] ) ? $uploaded['file'] : null;
		if ( ! is_array( $files ) || empty( $files['tmp_name'] ) ) {
			return new WP_Error(
				'kennelflow_vet_no_audio',
				__( 'Audio file is required (multipart field name: file).', 'kennelflow-vet' ),
				array( 'status' => 400 )
			);
		}

		if ( ! empty( $files['error'] ) && UPLOAD_ERR_OK !== (int) $files['error'] ) {
			return new WP_Error(
				'kennelflow_vet_audio_upload',
				__( 'Audio upload failed.', 'kennelflow-vet' ),
				array( 'status' => 400 )
			);
		}

		$tmp = isset( $files['tmp_name'] ) ? (string) $files['tmp_name'] : '';
		if ( '' === $tmp || ! is_readable( $tmp ) ) {
			return new WP_Error(
				'kennelflow_vet_audio_tmp',
				__( 'Could not read uploaded audio.', 'kennelflow-vet' ),
				array( 'status' => 400 )
			);
		}

		$size = isset( $files['size'] ) ? (int) $files['size'] : 0;
		if ( $size > self::MAX_AUDIO_BYTES ) {
			return new WP_Error(
				'kennelflow_vet_audio_too_large',
				__( 'Audio file is too large.', 'kennelflow-vet' ),
				array( 'status' => 400 )
			);
		}

		$mime = isset( $files['type'] ) ? sanitize_mime_type( (string) $files['type'] ) : '';
		if ( '' === $mime ) {
			$mime = 'application/octet-stream';
		}

		$transcribed = KennelFlow_Vet_Ai_Client::transcribe_audio_file( $tmp, $mime );
		if ( is_wp_error( $transcribed ) ) {
			return $transcribed;
		}

		$soap = KennelFlow_Vet_Ai_Client::soap_from_transcription( $transcribed );
		if ( is_wp_error( $soap ) ) {
			return $soap;
		}

		return rest_ensure_response( $soap );
	}
}
