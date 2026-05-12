<?php
/**
 * Admin: read-only EMR audit log (custom table).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Admin_Audit_Log
 */
class KennelFlow_Vet_Admin_Audit_Log {

	const PAGE_SLUG = 'kennelflow-vet-audit-log';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 29 );
	}

	/**
	 * Submenu under KennelFlow Vet Clinical.
	 *
	 * @return void
	 */
	public static function register_menu() {
		add_submenu_page(
			KennelFlow_Vet_Pet_Types::admin_clinical_parent_slug(),
			__( 'Audit log', 'kennelflow-vet' ),
			__( 'Audit log', 'kennelflow-vet' ),
			KennelFlow_Vet_Capabilities::CAP_VIEW_AUDIT_LOG,
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Render list + filters (WP_List_Table, read-only).
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( KennelFlow_Vet_Capabilities::CAP_VIEW_AUDIT_LOG ) ) {
			wp_die( esc_html__( 'You do not have permission to view the audit log.', 'kennelflow-vet' ) );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filter query args.
		$entity_type = isset( $_GET['kennelflow_vet_audit_type'] ) ? sanitize_key( wp_unslash( $_GET['kennelflow_vet_audit_type'] ) ) : '';
		$per_page    = isset( $_GET['kennelflow_vet_audit_per_page'] ) ? absint( wp_unslash( $_GET['kennelflow_vet_audit_per_page'] ) ) : 50;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( $per_page < 1 ) {
			$per_page = 50;
		}
		if ( $per_page > 100 ) {
			$per_page = 100;
		}

		$types = KennelFlow_Vet_EMR_Audit::get_distinct_entity_types();

		$table = new KennelFlow_Vet_Audit_Log_Table(
			array(
				'entity_type' => $entity_type,
				'per_page'    => $per_page,
				'compact'     => false,
				'pet_post_id' => 0,
			)
		);
		$table->prepare_items();

		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Audit log', 'kennelflow-vet' ); ?></h1>
			<p class="description">
				<?php esc_html_e( 'Read-only, append-only history of medical record and related changes. Use the patient screen for a per-pet trail.', 'kennelflow-vet' ); ?>
			</p>

			<form method="get" action="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>" class="kennelflow-vet-audit-filters">
				<input type="hidden" name="post_type" value="<?php echo esc_attr( KennelFlow_Vet_Pet_Types::primary_pet_post_type() ); ?>" />
				<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE_SLUG ); ?>" />

				<label for="kennelflow_vet_audit_type" class="screen-reader-text"><?php esc_html_e( 'Entity type', 'kennelflow-vet' ); ?></label>
				<select name="kennelflow_vet_audit_type" id="kennelflow_vet_audit_type">
					<option value=""><?php esc_html_e( 'All entity types', 'kennelflow-vet' ); ?></option>
					<?php foreach ( $types as $t ) : ?>
						<option value="<?php echo esc_attr( $t ); ?>" <?php selected( $entity_type, $t ); ?>><?php echo esc_html( $t ); ?></option>
					<?php endforeach; ?>
				</select>

				<label for="kennelflow_vet_audit_per_page"><?php esc_html_e( 'Per page', 'kennelflow-vet' ); ?></label>
				<select name="kennelflow_vet_audit_per_page" id="kennelflow_vet_audit_per_page">
					<?php foreach ( array( 25, 50, 100 ) as $n ) : ?>
						<option value="<?php echo esc_attr( (string) $n ); ?>" <?php selected( $per_page, $n ); ?>><?php echo esc_html( (string) $n ); ?></option>
					<?php endforeach; ?>
				</select>

				<?php submit_button( __( 'Filter', 'kennelflow-vet' ), 'secondary', '', false ); ?>
			</form>

			<?php $table->display(); ?>
		</div>
		<?php
	}
}
