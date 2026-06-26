<?php
/**
 * KennelFlow portal: Medications tab + refill AJAX + email + audit.
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Portal_Prescriptions
 */
class KennelFlow_Vet_Portal_Prescriptions {

	const AJAX_ACTION = 'kfvet_rx_refill';

	const NONCE_ACTION = 'kfvet_rx_refill';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_refill_script' ), 5 );
		add_filter( 'kfvet_portal_medications_panel', array( __CLASS__, 'filter_medications_panel' ), 10, 2 );
		add_filter( 'kfvet_portal_localize_vars', array( __CLASS__, 'filter_localize_vars' ) );
		add_action( 'wp_ajax_' . self::AJAX_ACTION, array( __CLASS__, 'ajax_refill' ) );
	}

	/**
	 * Register frontend refill handler (enqueued only when the medications table renders).
	 *
	 * @return void
	 */
	public static function register_refill_script() {
		wp_register_script(
			'kfvet-portal-prescriptions-refill',
			KENNELFLOW_VET_PLUGIN_URL . 'assets/js/portal-prescriptions-refill.js',
			array(),
			KENNELFLOW_VET_VERSION,
			true
		);
	}

	/**
	 * Localized strings for refill UX (portal script + Core portal bundle).
	 *
	 * @return array<string, string>
	 */
	protected static function get_refill_strings() {
		return array(
			'requesting' => __( 'Sending…', 'kennelflow-vet' ),
			'sent'       => __( 'Refill request sent. The clinic will follow up.', 'kennelflow-vet' ),
			'error'      => __( 'Something went wrong. Please try again.', 'kennelflow-vet' ),
			'network'    => __( 'Network error. Please try again.', 'kennelflow-vet' ),
		);
	}

	/**
	 * Load refill script + pass AJAX settings (late escaping via wp_localize_script JSON encoding).
	 *
	 * @return void
	 */
	protected static function enqueue_refill_script() {
		wp_enqueue_script( 'kfvet-portal-prescriptions-refill' );
		wp_localize_script(
			'kfvet-portal-prescriptions-refill',
			'kfvetPortalRx',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'action'  => self::AJAX_ACTION,
				'nonce'   => wp_create_nonce( self::NONCE_ACTION ),
				'strings' => self::get_refill_strings(),
			)
		);
	}

	/**
	 * Medications tab HTML for [kennelflow_dashboard].
	 *
	 * @param string $html    Default empty.
	 * @param int[]  $pet_ids Owned pet IDs.
	 * @param int    $user_id Current user (unused; for add-ons).
	 * @return string
	 */
	public static function filter_medications_panel( $html, $pet_ids, $user_id = 0 ) {
		unset( $html, $user_id );
		$pet_ids = array_values(
			array_filter(
				array_map(
					static function ( $v ) {
						return absint( $v );
					},
					(array) $pet_ids
				)
			)
		);
		if ( empty( $pet_ids ) ) {
			return '<p class="kf-portal__empty">' . esc_html__( 'No pets are linked to your account yet.', 'kennelflow-vet' ) . '</p>';
		}

		$rows = KennelFlow_Vet_Prescriptions::get_active_for_pet_ids( $pet_ids );
		if ( empty( $rows ) ) {
			return '<p class="kf-portal__empty">' . esc_html__( 'No active prescriptions on file.', 'kennelflow-vet' ) . '</p>';
		}

		self::enqueue_refill_script();

		ob_start();
		echo '<table class="kf-portal__table"><thead><tr>';
		echo '<th>' . esc_html__( 'Pet', 'kennelflow-vet' ) . '</th>';
		echo '<th>' . esc_html__( 'Medication', 'kennelflow-vet' ) . '</th>';
		echo '<th>' . esc_html__( 'Dosage', 'kennelflow-vet' ) . '</th>';
		echo '<th>' . esc_html__( 'Instructions', 'kennelflow-vet' ) . '</th>';
		echo '<th>' . esc_html__( 'Refills allowed', 'kennelflow-vet' ) . '</th>';
		echo '<th>' . esc_html__( 'Actions', 'kennelflow-vet' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $rows as $r ) {
			$pid   = isset( $r['pet_id'] ) ? absint( $r['pet_id'] ) : 0;
			$rid   = isset( $r['id'] ) ? absint( $r['id'] ) : 0;
			$title = $pid > 0 ? get_the_title( $pid ) : '';
			if ( '' === $title ) {
				$title = '#' . $pid;
			}
			$drug = isset( $r['drug_name'] ) ? (string) $r['drug_name'] : '';
			$dose = isset( $r['dosage'] ) ? (string) $r['dosage'] : '';
			$inst = isset( $r['instructions'] ) ? (string) $r['instructions'] : '';
			$ref  = isset( $r['refills_allowed'] ) ? (int) $r['refills_allowed'] : 0;

			echo '<tr>';
			echo '<td>' . esc_html( $title ) . '</td>';
			echo '<td>' . esc_html( $drug ) . '</td>';
			echo '<td>' . esc_html( $dose ) . '</td>';
			echo '<td>' . esc_html( $inst ) . '</td>';
			echo '<td>' . esc_html( (string) $ref ) . '</td>';
			echo '<td><button type="button" class="button" data-kfvet-refill="' . esc_attr( (string) $rid ) . '">';
			echo esc_html__( 'Request Refill', 'kennelflow-vet' );
			echo '</button></td>';
			echo '</tr>';
		}

		echo '</tbody></table>';

		return (string) ob_get_clean();
	}

	/**
	 * Merge Rx AJAX settings into kf-portal localization.
	 *
	 * @param array<string, mixed> $vars Portal vars.
	 * @return array<string, mixed>
	 */
	public static function filter_localize_vars( $vars ) {
		if ( ! is_array( $vars ) ) {
			$vars = array();
		}

		$vars['rx'] = array(
			'action'  => self::AJAX_ACTION,
			'nonce'   => wp_create_nonce( self::NONCE_ACTION ),
			'strings' => self::get_refill_strings(),
		);

		return $vars;
	}

	/**
	 * Verify refill AJAX nonce from POST (`nonce` or `_wpnonce`).
	 *
	 * @return bool
	 */
	protected static function verify_refill_ajax_nonce() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified here.
		$nonce_value = '';
		if ( isset( $_POST['nonce'] ) && is_string( $_POST['nonce'] ) ) {
			$nonce_value = sanitize_text_field( wp_unslash( $_POST['nonce'] ) );
		} elseif ( isset( $_POST['_wpnonce'] ) && is_string( $_POST['_wpnonce'] ) ) {
			$nonce_value = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( '' === $nonce_value ) {
			return false;
		}

		return (bool) wp_verify_nonce( $nonce_value, self::NONCE_ACTION );
	}

	/**
	 * AJAX: owner requests a refill; email clinic + audit log.
	 *
	 * @return void
	 */
	public static function ajax_refill() {
		$nonce_value = isset( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '';
		if ( '' === $nonce_value || ! wp_verify_nonce( $nonce_value, self::NONCE_ACTION ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid security token.', 'kennelflow-vet' ) ), 403 );
		}

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'You must be logged in.', 'kennelflow-vet' ) ), 403 );
		}

		$user_id = get_current_user_id();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified above.
		$rx_id = isset( $_POST['prescription_id'] ) ? absint( wp_unslash( $_POST['prescription_id'] ) ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( $rx_id < 1 ) {
			wp_send_json_error( array( 'message' => __( 'Invalid prescription.', 'kennelflow-vet' ) ), 400 );
		}

		if ( ! KennelFlow_Vet_Prescriptions::user_can_request_refill( $rx_id, $user_id ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to request a refill for this prescription.', 'kennelflow-vet' ) ), 403 );
		}

		$row = KennelFlow_Vet_Prescriptions::get( $rx_id );
		if ( null === $row ) {
			wp_send_json_error( array( 'message' => __( 'Prescription not found.', 'kennelflow-vet' ) ), 404 );
		}

		$pet_id = absint( $row['pet_id'] );
		$drug   = isset( $row['drug_name'] ) ? (string) $row['drug_name'] : '';

		$pet_title = $pet_id > 0 ? get_the_title( $pet_id ) : '';
		if ( '' === $pet_title ) {
			$pet_title = '#' . $pet_id;
		}

		$user = get_userdata( $user_id );
		$who  = $user ? $user->display_name : (string) $user_id;

		$blog = wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );

		$subject = sprintf(
			/* translators: 1: site name, 2: pet name */
			__( '[%1$s] Prescription refill requested — %2$s', 'kennelflow-vet' ),
			$blog,
			$pet_title
		);

		$body = sprintf(
			// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- Assembled email body.
			"%s\n\n%s\n\n%s\n%s\n%s\n%s\n%s\n%s\n",
			__( 'A pet owner requested a prescription refill from the portal.', 'kennelflow-vet' ),
			__( 'Pet:', 'kennelflow-vet' ) . ' ' . $pet_title,
			__( 'Medication:', 'kennelflow-vet' ) . ' ' . $drug,
			__( 'Prescription ID:', 'kennelflow-vet' ) . ' ' . (string) $rx_id,
			__( 'Owner:', 'kennelflow-vet' ) . ' ' . $who,
			__( 'Owner email:', 'kennelflow-vet' ) . ' ' . ( $user && ! empty( $user->user_email ) ? $user->user_email : '—' ),
			__( 'Note:', 'kennelflow-vet' ) . ' ' . __( 'Refill Requested', 'kennelflow-vet' ),
			home_url( '/' )
		);

		$recipients = apply_filters( 'kfvet_rx_refill_email_recipients', array( get_option( 'admin_email' ) ) );
		if ( ! is_array( $recipients ) ) {
			$recipients = array( get_option( 'admin_email' ) );
		}
		$recipients = array_filter( array_map( 'sanitize_email', $recipients ) );

		if ( ! empty( $recipients ) ) {
			wp_mail( $recipients, $subject, $body );
		}

		$audit_payload = array(
			'note'            => __( 'Refill Requested', 'kennelflow-vet' ),
			'prescription_id' => $rx_id,
			'drug_name'       => $drug,
			'portal_user_id'  => $user_id,
		);

		KennelFlow_Vet_EMR_Audit::log( 'kf_pet', $pet_id, 'refill_requested', null, $audit_payload, $user_id );

		wp_send_json_success(
			array(
				'message' => __( 'Refill request sent. The clinic will follow up.', 'kennelflow-vet' ),
			)
		);
	}
}
