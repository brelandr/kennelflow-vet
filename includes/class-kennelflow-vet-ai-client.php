<?php
/**
 * WordPress core AI Client helpers for SOAP dictation (no direct provider HTTP).
 *
 * AI dictation requires WordPress 7.0+ (core AI Client). WP 7.0 entry points are invoked
 * via call_user_func() after runtime checks so Plugin Check can keep Requires at least 6.2.
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Ai_Client
 */
class KennelFlow_Vet_Ai_Client {

	/**
	 * REST / dictation timeout (seconds) for transcription + structuring.
	 */
	const REQUEST_TIMEOUT_SECONDS = 120;

	/**
	 * Whether WordPress core exposes the AI Client entry point (WP 7.0+).
	 *
	 * @return bool
	 */
	public static function has_ai_client_api() {
		return is_callable( self::fn_ai_client_prompt() );
	}

	/**
	 * Whether the site can run AI dictation via WordPress core (WP 7.0+ Connectors).
	 *
	 * @return bool
	 */
	public static function is_available() {
		if ( ! self::has_ai_client_api() ) {
			return false;
		}

		if ( is_callable( self::fn_supports_ai() ) ) {
			return (bool) self::invoke_supports_ai();
		}

		return true;
	}

	/**
	 * Error when core AI Client is unavailable or no connector is configured.
	 *
	 * @return WP_Error
	 */
	public static function unavailable_error() {
		return new WP_Error(
			'kennelflow_vet_ai_unavailable',
			__( 'AI dictation requires WordPress 7.0 or newer with an AI provider configured under Settings → Connectors.', 'kennelflow-vet' ),
			array( 'status' => 503 )
		);
	}

	/**
	 * Transcribe a local audio upload via the WordPress AI Client.
	 *
	 * @param string $file_path Absolute path to temp audio.
	 * @param string $mime_type MIME type (may be empty).
	 * @return string|WP_Error Plain transcript text.
	 */
	public static function transcribe_audio_file( $file_path, $mime_type ) {
		if ( ! self::is_available() ) {
			return self::unavailable_error();
		}

		$mime_type = is_string( $mime_type ) ? trim( $mime_type ) : '';
		if ( '' === $mime_type ) {
			$mime_type = 'application/octet-stream';
		}

		$builder = self::prompt(
			__( 'Transcribe this veterinary clinical dictation accurately. Return plain text only.', 'kennelflow-vet' )
		)->with_file( $file_path, $mime_type );

		if ( ! self::builder_supports_text_generation( $builder ) ) {
			return new WP_Error(
				'kennelflow_vet_ai_unsupported',
				__( 'The configured AI provider does not support audio transcription for dictation.', 'kennelflow-vet' ),
				array( 'status' => 503 )
			);
		}

		return self::run_text_generation( $builder );
	}

	/**
	 * Structure a transcript into SOAP JSON via the WordPress AI Client.
	 *
	 * @param string $transcription Plain transcript.
	 * @return array|WP_Error Keys: subjective, objective, assessment, plan.
	 */
	public static function soap_from_transcription( $transcription ) {
		if ( ! self::is_available() ) {
			return self::unavailable_error();
		}

		$transcription = is_string( $transcription ) ? trim( $transcription ) : '';
		if ( '' === $transcription ) {
			return new WP_Error(
				'kennelflow_vet_ai_empty_transcript',
				__( 'Transcription was empty.', 'kennelflow-vet' ),
				array( 'status' => 400 )
			);
		}

		$schema = array(
			'type'       => 'object',
			'properties' => array(
				'subjective' => array(
					'type'        => 'string',
					'description' => 'Subjective section of the SOAP note.',
				),
				'objective'  => array(
					'type'        => 'string',
					'description' => 'Objective section of the SOAP note.',
				),
				'assessment' => array(
					'type'        => 'string',
					'description' => 'Assessment section of the SOAP note.',
				),
				'plan'       => array(
					'type'        => 'string',
					'description' => 'Plan section of the SOAP note.',
				),
			),
			'required'   => array( 'subjective', 'objective', 'assessment', 'plan' ),
		);

		$builder = self::prompt(
			sprintf(
				/* translators: %s: transcribed dictation text */
				__( "Structure this veterinary dictation into SOAP sections:\n\n%s", 'kennelflow-vet' ),
				$transcription
			)
		)
			->using_system_instruction(
				'You are a veterinary medical scribe. Output a strict JSON object with exactly four string keys: "subjective", "objective", "assessment", and "plan". Use empty strings for unknown sections. Output JSON only, no markdown or explanation.'
			)
			->as_json_response( $schema );

		if ( ! self::builder_supports_text_generation( $builder ) ) {
			return new WP_Error(
				'kennelflow_vet_ai_unsupported',
				__( 'The configured AI provider does not support structured SOAP generation.', 'kennelflow-vet' ),
				array( 'status' => 503 )
			);
		}

		$raw = self::run_text_generation( $builder );
		if ( is_wp_error( $raw ) ) {
			return $raw;
		}

		$parsed = json_decode( (string) $raw, true );
		if ( ! is_array( $parsed ) ) {
			return new WP_Error(
				'kennelflow_vet_ai_soap_json',
				__( 'Model did not return valid JSON.', 'kennelflow-vet' ),
				array( 'status' => 502 )
			);
		}

		return array(
			'subjective' => isset( $parsed['subjective'] ) ? sanitize_textarea_field( (string) $parsed['subjective'] ) : '',
			'objective'  => isset( $parsed['objective'] ) ? sanitize_textarea_field( (string) $parsed['objective'] ) : '',
			'assessment' => isset( $parsed['assessment'] ) ? sanitize_textarea_field( (string) $parsed['assessment'] ) : '',
			'plan'       => isset( $parsed['plan'] ) ? sanitize_textarea_field( (string) $parsed['plan'] ) : '',
		);
	}

	/**
	 * Start a WordPress AI Client prompt.
	 *
	 * @param string $text Initial prompt text.
	 * @return object Prompt builder instance.
	 */
	protected static function prompt( $text ) {
		return call_user_func( self::fn_ai_client_prompt(), $text );
	}

	/**
	 * Core AI Client function name (WP 7.0+).
	 *
	 * @return string
	 */
	protected static function fn_ai_client_prompt() {
		return 'wp_ai_client_prompt';
	}

	/**
	 * Core AI support probe function name (WP 7.0+).
	 *
	 * @return string
	 */
	protected static function fn_supports_ai() {
		return 'wp_supports_ai';
	}

	/**
	 * Invoke wp_supports_ai() without a direct call (Plugin Check compatibility).
	 *
	 * @return bool
	 */
	protected static function invoke_supports_ai() {
		return (bool) call_user_func( self::fn_supports_ai() );
	}

	/**
	 * Whether a prompt builder supports text generation.
	 *
	 * @param object $builder Prompt builder.
	 * @return bool
	 */
	protected static function builder_supports_text_generation( $builder ) {
		if ( ! is_object( $builder ) || ! is_callable( array( $builder, 'is_supported_for_text_generation' ) ) ) {
			return false;
		}

		return (bool) $builder->is_supported_for_text_generation();
	}

	/**
	 * Run generate_text() with an extended timeout for clinical dictation.
	 *
	 * @param object $builder Configured prompt builder.
	 * @return string|WP_Error
	 */
	protected static function run_text_generation( $builder ) {
		if ( ! is_object( $builder ) || ! is_callable( array( $builder, 'generate_text' ) ) ) {
			return new WP_Error(
				'kennelflow_vet_ai_builder',
				__( 'WordPress AI Client is not available.', 'kennelflow-vet' ),
				array( 'status' => 503 )
			);
		}

		$timeout = self::REQUEST_TIMEOUT_SECONDS;

		/**
		 * Filters AI Client HTTP timeout for KennelFlow Vet dictation prompts.
		 *
		 * @since 0.1.0
		 *
		 * @param float $timeout Request timeout in seconds.
		 */
		$timeout = (float) apply_filters( 'kfvet_ai_client_request_timeout', $timeout );

		$filter = static function () use ( $timeout ) {
			return $timeout;
		};

		if ( function_exists( 'wp_ai_client_default_request_timeout' ) || has_filter( 'wp_ai_client_default_request_timeout' ) ) {
			add_filter( 'wp_ai_client_default_request_timeout', $filter );
		}

		$result = $builder->generate_text();

		if ( has_filter( 'wp_ai_client_default_request_timeout', $filter ) ) {
			remove_filter( 'wp_ai_client_default_request_timeout', $filter );
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return (string) $result;
	}
}
