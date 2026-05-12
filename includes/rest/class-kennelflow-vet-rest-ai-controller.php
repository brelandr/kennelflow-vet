<?php
/**
 * REST: AI SOAP note pipeline (audio → transcription → structured SOAP JSON via OpenAI).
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
	 * Max upload size for audio (bytes), aligned with OpenAI practical limits.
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
	 * POST multipart audio → OpenAI transcription → chat JSON SOAP.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function soap_parse( $request ) {
		$api_key = get_option( KennelFlow_Vet_Admin_AI_Settings::OPTION_KEY, '' );
		$api_key = is_string( $api_key ) ? trim( $api_key ) : '';
		if ( '' === $api_key ) {
			return new WP_Error(
				'kennelflow_vet_openai_missing',
				__( 'OpenAI API key is not configured. Add it under KennelFlow Vet → AI Configuration.', 'kennelflow-vet' ),
				array( 'status' => 400 )
			);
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

		$name = isset( $files['name'] ) ? sanitize_file_name( (string) $files['name'] ) : 'audio.webm';
		if ( '' === $name ) {
			$name = 'audio.webm';
		}

		$transcribed = $this->openai_transcribe( $tmp, $name, $api_key );
		if ( is_wp_error( $transcribed ) ) {
			return $transcribed;
		}

		$soap = $this->openai_chat_soap_json( $transcribed, $api_key );
		if ( is_wp_error( $soap ) ) {
			return $soap;
		}

		return rest_ensure_response( $soap );
	}

	/**
	 * OpenAI Whisper transcription (multipart).
	 *
	 * @param string $file_path Absolute temp path.
	 * @param string $filename  Sanitized filename.
	 * @param string $api_key   API key.
	 * @return string|WP_Error
	 */
	protected function openai_transcribe( $file_path, $filename, $api_key ) {
		$file_contents = file_get_contents( $file_path );
		if ( false === $file_contents ) {
			return new WP_Error(
				'kennelflow_vet_openai_read',
				__( 'Could not read audio for transcription.', 'kennelflow-vet' ),
				array( 'status' => 500 )
			);
		}

		$boundary = 'vp-' . wp_generate_password( 24, false, false );

		$body  = '--' . $boundary . "\r\n";
		$body .= 'Content-Disposition: form-data; name="model"' . "\r\n\r\n";
		$body .= 'whisper-1' . "\r\n";

		$body .= '--' . $boundary . "\r\n";
		$body .= 'Content-Disposition: form-data; name="file"; filename="' . str_replace( array( "\r", "\n", '"' ), '', $filename ) . '"' . "\r\n";
		$body .= "Content-Type: application/octet-stream\r\n\r\n";
		$body .= $file_contents . "\r\n";
		$body .= '--' . $boundary . "--\r\n";

		$response = wp_remote_post(
			'https://api.openai.com/v1/audio/transcriptions',
			array(
				'timeout' => 120,
				'headers' => array(
					'Authorization' => 'Bearer ' . $api_key,
					'Content-Type'  => 'multipart/form-data; boundary=' . $boundary,
				),
				'body'    => $body,
			)
		);

		return $this->parse_openai_json_response( $response, 'text', __( 'Transcription failed.', 'kennelflow-vet' ) );
	}

	/**
	 * OpenAI chat: transcription → strict SOAP JSON.
	 *
	 * @param string $transcription Plain text.
	 * @param string $api_key       API key.
	 * @return array|WP_Error Associative array with subjective, objective, assessment, plan.
	 */
	protected function openai_chat_soap_json( $transcription, $api_key ) {
		$system = 'You are a veterinary medical scribe. Parse the following dictation or transcript into a strict JSON object with exactly four string keys: "subjective", "objective", "assessment", and "plan". Use empty strings for unknown sections. Output JSON only, no markdown or explanation.';

		$payload = array(
			'model'           => 'gpt-4o-mini',
			'response_format' => array( 'type' => 'json_object' ),
			'messages'        => array(
				array(
					'role'    => 'system',
					'content' => $system,
				),
				array(
					'role'    => 'user',
					'content' => $transcription,
				),
			),
		);

		$response = wp_remote_post(
			'https://api.openai.com/v1/chat/completions',
			array(
				'timeout' => 120,
				'headers' => array(
					'Authorization' => 'Bearer ' . $api_key,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode( $payload ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$raw  = wp_remote_retrieve_body( $response );
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			$data = array();
		}

		if ( $code < 200 || $code >= 300 ) {
			$msg = __( 'Chat completion failed.', 'kennelflow-vet' );
			if ( isset( $data['error']['message'] ) ) {
				$msg = (string) $data['error']['message'];
			}
			return new WP_Error(
				'kennelflow_vet_openai_chat',
				$msg,
				array( 'status' => 502 )
			);
		}

		$content = isset( $data['choices'][0]['message']['content'] ) ? (string) $data['choices'][0]['message']['content'] : '';
		$parsed  = json_decode( $content, true );

		if ( ! is_array( $parsed ) ) {
			return new WP_Error(
				'kennelflow_vet_openai_soap_json',
				__( 'Model did not return valid JSON.', 'kennelflow-vet' ),
				array( 'status' => 502 )
			);
		}

		$out = array(
			'subjective' => isset( $parsed['subjective'] ) ? sanitize_textarea_field( (string) $parsed['subjective'] ) : '',
			'objective'  => isset( $parsed['objective'] ) ? sanitize_textarea_field( (string) $parsed['objective'] ) : '',
			'assessment' => isset( $parsed['assessment'] ) ? sanitize_textarea_field( (string) $parsed['assessment'] ) : '',
			'plan'       => isset( $parsed['plan'] ) ? sanitize_textarea_field( (string) $parsed['plan'] ) : '',
		);

		return $out;
	}

	/**
	 * Parse OpenAI JSON response for transcription (expects { "text": "..." }).
	 *
	 * @param array|WP_Error $response   HTTP response.
	 * @param string         $text_key   Key holding transcript (default text).
	 * @param string         $error_base User-facing fallback.
	 * @return string|WP_Error
	 */
	protected function parse_openai_json_response( $response, $text_key, $error_base ) {
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$raw  = wp_remote_retrieve_body( $response );
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			$data = array();
		}

		if ( $code < 200 || $code >= 300 ) {
			$msg = $error_base;
			if ( isset( $data['error']['message'] ) ) {
				$msg = (string) $data['error']['message'];
			}
			return new WP_Error(
				'kennelflow_vet_openai_http',
				$msg,
				array( 'status' => 502 )
			);
		}

		if ( ! isset( $data[ $text_key ] ) ) {
			return new WP_Error(
				'kennelflow_vet_openai_parse',
				$error_base,
				array( 'status' => 502 )
			);
		}

		return (string) $data[ $text_key ];
	}
}
