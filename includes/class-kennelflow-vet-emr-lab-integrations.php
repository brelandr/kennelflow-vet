<?php
/**
 * Veterinary diagnostic lab integration registry (IDEXX, Zoetis Fuse, Heska, etc.).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_EMR_Lab_Integrations
 */
class KennelFlow_Vet_EMR_Lab_Integrations {

	/**
	 * Registered diagnostic providers (extensible).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_providers() {
		$providers = array(
			'idexx'       => array(
				'label'        => __( 'IDEXX', 'kennelflow-vet' ),
				'description'  => __( 'Cloud-to-cloud orders and results (e.g. IDEXX Web Services); results often delivered as PDF or structured data via webhook.', 'kennelflow-vet' ),
				'category'     => 'diagnostics',
				'capabilities' => array( 'orders', 'webhook', 'cloud_api' ),
				'notes'        => __( 'Typical flow: send an order from the clinic dashboard, receive finalized results back into the patient record.', 'kennelflow-vet' ),
			),
			'zoetis_fuse' => array(
				'label'        => __( 'Zoetis (VETSCAN / Fuse)', 'kennelflow-vet' ),
				'description'  => __( 'Fuse bridges in-clinic analyzers to your software for automated result delivery.', 'kennelflow-vet' ),
				'category'     => 'diagnostics',
				'capabilities' => array( 'bridge', 'device', 'webhook' ),
				'notes'        => __( 'Often implemented as a local or vendor-hosted bridge that forwards results to your EMR endpoint.', 'kennelflow-vet' ),
			),
			'heska'       => array(
				'label'        => __( 'Heska', 'kennelflow-vet' ),
				'description'  => __( 'Integration points to pull analytes and panels into custom medical records.', 'kennelflow-vet' ),
				'category'     => 'diagnostics',
				'capabilities' => array( 'import', 'webhook', 'api' ),
				'notes'        => __( 'Map vendor payloads to KennelFlow Vet lab rows via the kennelflow_vet_lab_webhook_payload filter.', 'kennelflow-vet' ),
			),
		);

		/**
		 * Filters the list of known lab / diagnostic integration providers.
		 *
		 * @since 0.1.0
		 *
		 * @param array<string, array<string, mixed>> $providers Slug => metadata.
		 */
		return apply_filters( 'kennelflow_vet_lab_integration_providers', $providers );
	}

	/**
	 * Whether a slug exists after filters.
	 *
	 * @param string $slug Provider slug.
	 * @return bool
	 */
	public static function is_registered_slug( $slug ) {
		$key = sanitize_key( (string) $slug );
		if ( '' === $key ) {
			return false;
		}
		$all = self::get_providers();
		return isset( $all[ $key ] );
	}

	/**
	 * Default parser: expects JSON with pet_post_id and rows (normalized analyte objects).
	 *
	 * @param array $data Raw decoded JSON.
	 * @return array|WP_Error
	 */
	public static function parse_default_webhook_payload( $data ) {
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'kennelflow_vet_lab_webhook_payload', __( 'Invalid payload.', 'kennelflow-vet' ), array( 'status' => 400 ) );
		}

		$pet_post_id = 0;
		if ( isset( $data['pet_post_id'] ) ) {
			$pet_post_id = absint( $data['pet_post_id'] );
		} elseif ( isset( $data['pet_id'] ) ) {
			$pet_post_id = absint( $data['pet_id'] );
		}

		if ( $pet_post_id < 1 || 'kf_pet' !== get_post_type( $pet_post_id ) ) {
			return new WP_Error( 'kennelflow_vet_lab_webhook_payload', __( 'A valid pet_post_id is required.', 'kennelflow-vet' ), array( 'status' => 400 ) );
		}

		$rows = array();
		if ( isset( $data['rows'] ) && is_array( $data['rows'] ) ) {
			$rows = $data['rows'];
		} elseif ( isset( $data['results'] ) && is_array( $data['results'] ) ) {
			$rows = $data['results'];
		}

		if ( empty( $rows ) || ! is_array( $rows ) ) {
			return new WP_Error( 'kennelflow_vet_lab_webhook_payload', __( 'Payload must include rows or results.', 'kennelflow-vet' ), array( 'status' => 400 ) );
		}

		return array(
			'pet_post_id' => $pet_post_id,
			'rows'        => $rows,
		);
	}
}
