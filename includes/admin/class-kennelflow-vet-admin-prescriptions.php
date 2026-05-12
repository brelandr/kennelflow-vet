<?php
/**
 * Admin: Active Prescriptions meta box on kf_pet.
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Admin_Prescriptions
 */
class KennelFlow_Vet_Admin_Prescriptions {

	const NONCE_ACTION = 'kennelflow_vet_save_rx';

	const NONCE_FIELD = 'kennelflow_vet_rx_nonce';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'register_meta_box' ), 14, 2 );
		add_action( 'save_post', array( __CLASS__, 'save_post' ), 15, 2 );
	}

	/**
	 * Whether the current user may log prescriptions.
	 *
	 * @return bool
	 */
	protected static function can_edit() {
		return current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_EMR ) || current_user_can( 'manage_options' );
	}

	/**
	 * Registers the meta box on pet edit.
	 *
	 * @param string  $post_type Post type.
	 * @param WP_Post $post      Post.
	 * @return void
	 */
	public static function register_meta_box( $post_type, $post = null ) {
		unset( $post );
		if ( 'kf_pet' !== $post_type ) {
			return;
		}
		if ( ! self::can_edit() ) {
			return;
		}

		add_meta_box(
			'kennelflow_vet_active_prescriptions',
			__( 'Active Prescriptions', 'kennelflow-vet' ),
			array( __CLASS__, 'render_meta_box' ),
			'kf_pet',
			'normal',
			'default'
		);
	}

	/**
	 * Renders active Rx list and the add-medication form.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function render_meta_box( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return;
		}

		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );

		$rows = KennelFlow_Vet_Prescriptions::get_for_pet( (int) $post->ID );

		if ( ! empty( $rows ) ) {
			echo '<table class="widefat striped" style="margin-bottom:12px;"><thead><tr>';
			echo '<th>' . esc_html__( 'Medication', 'kennelflow-vet' ) . '</th>';
			echo '<th>' . esc_html__( 'Dosage', 'kennelflow-vet' ) . '</th>';
			echo '<th>' . esc_html__( 'Refills', 'kennelflow-vet' ) . '</th>';
			echo '<th>' . esc_html__( 'Prescribed (UTC)', 'kennelflow-vet' ) . '</th>';
			echo '</tr></thead><tbody>';
			foreach ( $rows as $r ) {
				$vid = isset( $r['vet_user_id'] ) ? absint( $r['vet_user_id'] ) : 0;
				$vet = $vid > 0 ? get_userdata( $vid ) : null;
				$vn  = $vet ? $vet->display_name : '—';
				echo '<tr>';
				echo '<td>' . esc_html( (string) $r['drug_name'] ) . '<br /><span class="description">' . esc_html( $vn ) . '</span></td>';
				echo '<td>' . esc_html( (string) $r['dosage'] ) . '</td>';
				echo '<td>' . esc_html( (string) (int) $r['refills_allowed'] ) . '</td>';
				echo '<td>' . esc_html( (string) $r['created_gmt'] ) . '</td>';
				echo '</tr>';
				if ( ! empty( $r['instructions'] ) ) {
					echo '<tr><td colspan="4"><em>' . esc_html( (string) $r['instructions'] ) . '</em></td></tr>';
				}
			}
			echo '</tbody></table>';
		} else {
			echo '<p class="description">' . esc_html__( 'No active prescriptions yet.', 'kennelflow-vet' ) . '</p>';
		}

		echo '<h4>' . esc_html__( 'Log a new medication', 'kennelflow-vet' ) . '</h4>';
		echo '<p><label for="kennelflow_vet_rx_drug">' . esc_html__( 'Medication', 'kennelflow-vet' ) . '</label><br />';
		echo '<input type="text" class="widefat" id="kennelflow_vet_rx_drug" name="kennelflow_vet_rx_drug" value="" autocomplete="off" /></p>';

		echo '<p><label for="kennelflow_vet_rx_dosage">' . esc_html__( 'Dosage', 'kennelflow-vet' ) . '</label><br />';
		echo '<input type="text" class="widefat" id="kennelflow_vet_rx_dosage" name="kennelflow_vet_rx_dosage" value="" autocomplete="off" /></p>';

		echo '<p><label for="kennelflow_vet_rx_instructions">' . esc_html__( 'Instructions', 'kennelflow-vet' ) . '</label><br />';
		echo '<textarea class="widefat" rows="3" id="kennelflow_vet_rx_instructions" name="kennelflow_vet_rx_instructions"></textarea></p>';

		echo '<p><label for="kennelflow_vet_rx_refills">' . esc_html__( 'Refills allowed', 'kennelflow-vet' ) . '</label> ';
		echo '<input type="number" min="0" max="32767" class="small-text" id="kennelflow_vet_rx_refills" name="kennelflow_vet_rx_refills" value="0" /></p>';

		echo '<p><label for="kennelflow_vet_rx_status">' . esc_html__( 'Status', 'kennelflow-vet' ) . '</label> ';
		echo '<select id="kennelflow_vet_rx_status" name="kennelflow_vet_rx_status">';
		echo '<option value="' . esc_attr( KennelFlow_Vet_Prescriptions::STATUS_ACTIVE ) . '">' . esc_html__( 'Active', 'kennelflow-vet' ) . '</option>';
		echo '<option value="' . esc_attr( KennelFlow_Vet_Prescriptions::STATUS_EXPIRED ) . '">' . esc_html__( 'Expired', 'kennelflow-vet' ) . '</option>';
		echo '</select></p>';
	}

	/**
	 * Saves a new prescription when the form was submitted.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 * @return void
	 */
	public static function save_post( $post_id, $post ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ! $post instanceof WP_Post || 'kf_pet' !== $post->post_type ) {
			return;
		}
		if ( ! self::can_edit() || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce checked below.
		if ( ! isset( $_POST[ self::NONCE_FIELD ] ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified.
		$drug = isset( $_POST['kennelflow_vet_rx_drug'] ) ? sanitize_text_field( wp_unslash( $_POST['kennelflow_vet_rx_drug'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( '' === $drug ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$dosage = isset( $_POST['kennelflow_vet_rx_dosage'] ) ? sanitize_text_field( wp_unslash( $_POST['kennelflow_vet_rx_dosage'] ) ) : '';
		$instr  = isset( $_POST['kennelflow_vet_rx_instructions'] ) ? sanitize_textarea_field( wp_unslash( $_POST['kennelflow_vet_rx_instructions'] ) ) : '';
		$ref    = isset( $_POST['kennelflow_vet_rx_refills'] ) ? absint( wp_unslash( $_POST['kennelflow_vet_rx_refills'] ) ) : 0;
		$st     = isset( $_POST['kennelflow_vet_rx_status'] ) ? sanitize_key( wp_unslash( $_POST['kennelflow_vet_rx_status'] ) ) : KennelFlow_Vet_Prescriptions::STATUS_ACTIVE;
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$result = KennelFlow_Vet_Prescriptions::insert(
			array(
				'pet_id'          => absint( $post_id ),
				'drug_name'       => $drug,
				'dosage'          => $dosage,
				'instructions'    => $instr,
				'refills_allowed' => $ref,
				'vet_user_id'     => get_current_user_id(),
				'status'          => $st,
			)
		);

		if ( is_wp_error( $result ) ) {
			return;
		}
	}
}
