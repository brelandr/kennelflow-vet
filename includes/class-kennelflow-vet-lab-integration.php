<?php
/**
 * Trusted context for lab system webhooks (no logged-in WordPress user).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Lab_Integration
 */
class KennelFlow_Vet_Lab_Integration {

	/**
	 * True while processing a verified lab webhook request.
	 *
	 * @var bool
	 */
	protected static $trusted = false;

	/**
	 * Mark the current request as trusted for lab inserts.
	 *
	 * @return void
	 */
	public static function enter_trusted_context() {
		self::$trusted = true;
	}

	/**
	 * Clear trusted context.
	 *
	 * @return void
	 */
	public static function exit_trusted_context() {
		self::$trusted = false;
	}

	/**
	 * Whether lab inserts may use created_by override.
	 *
	 * @return bool
	 */
	public static function is_trusted_context() {
		return self::$trusted;
	}

	/**
	 * Shared secret for a provider (wp-config constant, option, or filter).
	 *
	 * Option key: kennelflow_vet_lab_webhook_secret_{slug}
	 * Constant:   KENNELFLOW_VET_LAB_WEBHOOK_SECRET_{SLUG} (slug uses underscores, e.g. ZOETIS_FUSE).
	 *
	 * @param string $provider_slug Provider slug.
	 * @return string
	 */
	public static function get_webhook_secret( $provider_slug ) {
		$slug   = sanitize_key( (string) $provider_slug );
		$secret = '';

		if ( '' !== $slug ) {
			$const_suffix = strtoupper( str_replace( '-', '_', $slug ) );
			$const_name   = 'KENNELFLOW_VET_LAB_WEBHOOK_SECRET_' . $const_suffix;
			if ( defined( $const_name ) ) {
				$secret = constant( $const_name );
			}
		}

		if ( '' === (string) $secret ) {
			$opt    = get_option( 'kennelflow_vet_lab_webhook_secret_' . $slug, '' );
			$secret = is_string( $opt ) ? $opt : '';
		}

		/**
		 * Filters the webhook shared secret for a lab provider.
		 *
		 * @since 0.1.0
		 *
		 * @param string $secret Secret string.
		 * @param string $slug   Sanitized provider slug.
		 */
		$secret = apply_filters( 'kennelflow_vet_lab_webhook_secret', (string) $secret, $slug );

		return is_string( $secret ) ? $secret : '';
	}

	/**
	 * Verify X-KennelFlow-Vet-Lab-Secret, X-KennelFlow-Vet-Lab-Token, or Bearer token against stored secret.
	 *
	 * @param string          $provider_slug Provider slug.
	 * @param WP_REST_Request $request       Request.
	 * @return bool
	 */
	public static function verify_webhook_request( $provider_slug, $request ) {
		$secret = self::get_webhook_secret( $provider_slug );
		if ( '' === $secret ) {
			return false;
		}

		$given = $request->get_header( 'x_kennelflow_vet_lab_secret' );
		if ( ! is_string( $given ) || '' === $given ) {
			$given = $request->get_header( 'x_kennelflow_vet_lab_token' );
		}
		if ( ! is_string( $given ) || '' === $given ) {
			$auth = $request->get_header( 'authorization' );
			if ( is_string( $auth ) && preg_match( '/^Bearer\s+(.+)$/i', $auth, $matches ) ) {
				$given = trim( $matches[1] );
			}
		}

		if ( ! is_string( $given ) || '' === $given ) {
			return false;
		}

		return hash_equals( $secret, $given );
	}

	/**
	 * User ID used as created_by for webhook inserts.
	 *
	 * @return int
	 */
	public static function get_actor_user_id() {
		$uid = absint( get_option( 'kennelflow_vet_lab_integration_actor_user_id', 1 ) );
		if ( $uid < 1 ) {
			$uid = 1;
		}
		$user = get_userdata( $uid );
		if ( ! $user ) {
			$uid = 1;
		}

		/**
		 * Filters the WordPress user ID recorded as created_by for lab webhook rows.
		 *
		 * @since 0.1.0
		 *
		 * @param int $uid Actor user ID.
		 */
		$filtered = apply_filters( 'kennelflow_vet_lab_integration_actor_user_id', $uid );
		$uid      = absint( $filtered );
		if ( $uid < 1 || ! get_userdata( $uid ) ) {
			return 1;
		}

		return $uid;
	}
}
