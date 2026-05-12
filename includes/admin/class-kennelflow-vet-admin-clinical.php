<?php
/**
 * KennelFlow Vet Clinical: top-level admin menu (EMR, labs, audit — not boarding desk).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Admin_Clinical
 */
class KennelFlow_Vet_Admin_Clinical {

	/**
	 * Capability required to see the Clinical top-level menu (default: read EMR).
	 *
	 * @return string
	 */
	public static function required_cap() {
		return apply_filters( 'kennelflow_vet_clinic_menu_capability', KennelFlow_Vet_Capabilities::CAP_READ_EMR );
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 5 );
	}

	/**
	 * Register Clinical menu before submenus attach.
	 *
	 * @return void
	 */
	public static function register_menu() {
		add_menu_page(
			__( 'KennelFlow Vet Clinical', 'kennelflow-vet' ),
			__( 'KennelFlow Vet', 'kennelflow-vet' ),
			self::required_cap(),
			kennelflow_vet_get_clinic_menu_slug(),
			array( __CLASS__, 'render_page' ),
			'dashicons-heart',
			56
		);
	}

	/**
	 * Landing screen (submenus hold EMR tools).
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( self::required_cap() ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'kennelflow-vet' ) );
		}

		$vacc_url = admin_url( 'admin.php?page=kennelflow-vet-emr-vaccinations' );
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<p class="description">
				<?php esc_html_e( 'Patient records, prescriptions index, labs, and audit tools. Scheduling and rooms stay under KennelFlow.', 'kennelflow-vet' ); ?>
			</p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( $vacc_url ); ?>">
					<?php esc_html_e( 'Open EMR vaccinations', 'kennelflow-vet' ); ?>
				</a>
			</p>
		</div>
		<?php
	}
}
