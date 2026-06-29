<?php
/**
 * Clinic appointment session photos (intake / discharge).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Admin_Booking_Session_Media
 */
class KennelFlow_Vet_Admin_Booking_Session_Media {

	/**
	 * @return void
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'register_meta_boxes' ), 20 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );
	}

	/**
	 * @return void
	 */
	public static function register_meta_boxes() {
		global $post;

		$pt = function_exists( 'kennelflow_vet_get_booking_post_type' ) ? kennelflow_vet_get_booking_post_type() : 'kf_vet_booking';
		if ( ! $post instanceof WP_Post || $pt !== $post->post_type ) {
			return;
		}

		if ( $post->ID > 0 && class_exists( 'KennelFlow_Vet_Post_Meta' ) ) {
			$kind = sanitize_key( (string) get_post_meta( $post->ID, KennelFlow_Vet_Post_Meta::BOOKING_KIND, true ) );
			if ( 'clinic' !== $kind && '' !== $kind ) {
				return;
			}
		}

		add_meta_box(
			'kf_vet_session_media',
			__( 'Visit photos', 'kennelflow-vet' ),
			array( __CLASS__, 'render_box' ),
			$pt,
			'normal',
			'default'
		);
	}

	/**
	 * @param string $hook Admin hook suffix.
	 * @return void
	 */
	public static function enqueue_admin_assets( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}

		global $post;
		$pt = function_exists( 'kennelflow_vet_get_booking_post_type' ) ? kennelflow_vet_get_booking_post_type() : 'kf_vet_booking';
		if ( ! $post instanceof WP_Post || $pt !== $post->post_type ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return;
		}

		wp_enqueue_media();
		wp_enqueue_style(
			'kf-vet-device-camera',
			KENNELFLOW_VET_PLUGIN_URL . 'assets/css/device-camera-capture.css',
			array(),
			KENNELFLOW_VET_VERSION
		);
		wp_enqueue_script(
			'kf-vet-device-camera',
			KENNELFLOW_VET_PLUGIN_URL . 'assets/js/device-camera-capture.js',
			array(),
			KENNELFLOW_VET_VERSION,
			true
		);
		wp_enqueue_script(
			'kf-vet-booking-media',
			KENNELFLOW_VET_PLUGIN_URL . 'assets/js/admin-booking-session-media.js',
			array( 'jquery', 'media-editor', 'kf-vet-device-camera' ),
			KENNELFLOW_VET_VERSION,
			true
		);
		wp_localize_script(
			'kf-vet-booking-media',
			'kennelflowVetBookingMedia',
			array(
				'bookingId' => (int) $post->ID,
				'restBase'  => KennelFlow_Vet_Session_Media_REST::NS,
				'nonce'     => wp_create_nonce( 'wp_rest' ),
				'i18n'      => self::script_i18n(),
			)
		);
	}

	/**
	 * @return array<string, string>
	 */
	protected static function script_i18n() {
		return array(
			'empty'             => __( 'No visit photos yet.', 'kennelflow-vet' ),
			'loading'           => __( 'Loading…', 'kennelflow-vet' ),
			'loadError'         => __( 'Could not load photos.', 'kennelflow-vet' ),
			'saving'            => __( 'Saving…', 'kennelflow-vet' ),
			'saved'             => __( 'Photo saved.', 'kennelflow-vet' ),
			'saveError'         => __( 'Could not save photo.', 'kennelflow-vet' ),
			'removing'          => __( 'Removing…', 'kennelflow-vet' ),
			'removeError'       => __( 'Could not remove photo.', 'kennelflow-vet' ),
			'remove'            => __( 'Remove', 'kennelflow-vet' ),
			'confirmRemove'     => __( 'Remove this visit photo?', 'kennelflow-vet' ),
			'pickTitle'         => __( 'Choose visit photo', 'kennelflow-vet' ),
			'usePhoto'          => __( 'Use photo', 'kennelflow-vet' ),
			'uploading'         => __( 'Uploading…', 'kennelflow-vet' ),
			'uploadError'       => __( 'Could not upload photo.', 'kennelflow-vet' ),
			'invalidImage'      => __( 'Please choose an image file.', 'kennelflow-vet' ),
			'takeIntake'        => __( 'Take intake photo', 'kennelflow-vet' ),
			'takeDischarge'     => __( 'Take discharge photo', 'kennelflow-vet' ),
			'capture'           => __( 'Capture photo', 'kennelflow-vet' ),
			'cancel'            => __( 'Cancel', 'kennelflow-vet' ),
			'cameraUnsupported' => __( 'Camera is not available in this browser.', 'kennelflow-vet' ),
			'cameraAccessError' => __( 'Could not access the camera. Check browser permissions and try again.', 'kennelflow-vet' ),
			'captureError'      => __( 'Could not capture photo.', 'kennelflow-vet' ),
		);
	}

	/**
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function render_box( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return;
		}
		?>
		<p class="description"><?php esc_html_e( 'Intake and discharge photos for this clinic appointment. Use Take photo for the device camera or Choose photo for the Media Library.', 'kennelflow-vet' ); ?></p>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Kind', 'kennelflow-vet' ); ?></th>
					<th><?php esc_html_e( 'Preview', 'kennelflow-vet' ); ?></th>
					<th><?php esc_html_e( 'Actions', 'kennelflow-vet' ); ?></th>
				</tr>
			</thead>
			<tbody id="kf-vet-media-rows">
				<tr><td colspan="3"><?php esc_html_e( 'No visit photos yet.', 'kennelflow-vet' ); ?></td></tr>
			</tbody>
		</table>
		<?php if ( current_user_can( 'upload_files' ) ) : ?>
			<p class="kf-vet-media-actions">
				<button type="button" class="button kf-vet-camera-intake"><?php esc_html_e( 'Take intake photo', 'kennelflow-vet' ); ?></button>
				<button type="button" class="button kf-vet-pick-intake"><?php esc_html_e( 'Choose intake photo', 'kennelflow-vet' ); ?></button>
				<button type="button" class="button kf-vet-camera-discharge"><?php esc_html_e( 'Take discharge photo', 'kennelflow-vet' ); ?></button>
				<button type="button" class="button kf-vet-pick-discharge"><?php esc_html_e( 'Choose discharge photo', 'kennelflow-vet' ); ?></button>
			</p>
		<?php else : ?>
			<p class="description"><?php esc_html_e( 'You can view visit photos but cannot upload. Ask an administrator to grant the Upload Files capability to your role.', 'kennelflow-vet' ); ?></p>
		<?php endif; ?>
		<p id="kf-vet-media-status" class="description" aria-live="polite"></p>
		<?php
	}

	/**
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	public static function append_calendar_settings( $settings ) {
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		$can_upload = current_user_can( 'upload_files' )
			&& (
				current_user_can( KennelFlow_Vet_Capabilities::CAP_MANAGE_BOOKINGS )
				|| current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_EMR )
				|| current_user_can( 'manage_options' )
			);
		if ( ! isset( $settings['booking_session_photos'] ) || ! is_array( $settings['booking_session_photos'] ) ) {
			$settings['booking_session_photos'] = array();
		}

		$settings['booking_session_photos']['clinic'] = array(
			'active'      => true,
			'enabled'     => $can_upload,
			'can_upload'  => $can_upload,
			'rest_ns'     => KennelFlow_Vet_Session_Media_REST::NS,
			'heading'     => __( 'Visit photos', 'kennelflow-vet' ),
			'media_kinds' => array(
				array(
					'key'         => 'intake',
					'label'       => __( 'Intake', 'kennelflow-vet' ),
					'takeLabel'   => __( 'Take intake photo', 'kennelflow-vet' ),
					'chooseLabel' => __( 'Choose intake photo', 'kennelflow-vet' ),
				),
				array(
					'key'         => 'discharge',
					'label'       => __( 'Discharge', 'kennelflow-vet' ),
					'takeLabel'   => __( 'Take discharge photo', 'kennelflow-vet' ),
					'chooseLabel' => __( 'Choose discharge photo', 'kennelflow-vet' ),
				),
			),
		);

		return $settings;
	}
}
