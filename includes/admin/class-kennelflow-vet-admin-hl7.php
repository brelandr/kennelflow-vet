<?php
/**
 * Admin: paste HL7 for lab import (dev / QA without Postman).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Admin_Hl7
 */
class KennelFlow_Vet_Admin_Hl7 {

	const PAGE_SLUG = 'kennelflow-vet-hl7-paste';

	const NONCE_ACTION = 'kennelflow_vet_hl7_paste';

	const TRANSIENT_KEY = 'kennelflow_vet_hl7_paste_result_';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 28 );
		add_action( 'admin_post_kennelflow_vet_hl7_paste', array( __CLASS__, 'handle_post' ) );
		add_action( 'admin_notices', array( __CLASS__, 'maybe_notice' ) );
	}

	/**
	 * Submenu under KennelFlow Vet Clinical.
	 *
	 * @return void
	 */
	public static function register_menu() {
		add_submenu_page(
			KennelFlow_Vet_Pet_Types::admin_clinical_parent_slug(),
			__( 'Paste HL7 (lab test)', 'kennelflow-vet' ),
			__( 'Paste HL7', 'kennelflow-vet' ),
			KennelFlow_Vet_Capabilities::CAP_EDIT_EMR,
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Show result after redirect.
	 *
	 * @return void
	 */
	public static function maybe_notice() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display-only query arg after redirect.
		if ( ! isset( $_GET['page'] ) || self::PAGE_SLUG !== $_GET['page'] ) {
			return;
		}
		if ( ! isset( $_GET['kennelflow_vet_hl7_done'] ) ) {
			return;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( ! current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_EMR ) ) {
			return;
		}

		$key = self::TRANSIENT_KEY . get_current_user_id();
		$res = get_transient( $key );
		if ( ! is_array( $res ) ) {
			return;
		}
		delete_transient( $key );

		if ( ! empty( $res['error'] ) ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( (string) $res['error'] ) . '</p></div>';
			return;
		}

		$inserted = isset( $res['inserted'] ) ? (int) $res['inserted'] : 0;
		$skipped  = isset( $res['skipped'] ) ? (int) $res['skipped'] : 0;
		$med      = isset( $res['medical_record_id'] ) ? (int) $res['medical_record_id'] : 0;
		$kf_med   = isset( $res['ltkf_medical_inserted'] ) ? (int) $res['ltkf_medical_inserted'] : 0;

		$msg = sprintf(
			/* translators: 1: lab rows inserted, 2: rows skipped */
			__( 'HL7 processed: %1$d lab row(s) saved, %2$d skipped.', 'kennelflow-vet' ),
			$inserted,
			$skipped
		);
		if ( $kf_med > 0 ) {
			$msg .= ' ' . sprintf(
				/* translators: %d: rows in kf_medical_records */
				__( 'kf_medical_records: %d observation row(s) stored.', 'kennelflow-vet' ),
				$kf_med
			);
		}
		if ( $med > 0 ) {
			$msg .= ' ' . sprintf(
				/* translators: %d: medical record row ID */
				__( 'Medical record stub ID: %d.', 'kennelflow-vet' ),
				$med
			);
		}

		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
	}

	/**
	 * Process pasted HL7.
	 *
	 * @return void
	 */
	public static function handle_post() {
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), self::NONCE_ACTION ) ) {
			wp_die( esc_html__( 'Invalid security token.', 'kennelflow-vet' ) );
		}

		if ( ! current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_EMR ) ) {
			wp_die( esc_html__( 'You do not have permission to import HL7.', 'kennelflow-vet' ) );
		}

		$pet_id = isset( $_POST['kennelflow_vet_hl7_pet_id'] ) ? absint( wp_unslash( $_POST['kennelflow_vet_hl7_pet_id'] ) ) : 0;
		// Raw HL7 must not be passed through sanitize_textarea_field() (would corrupt segments).
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Parsed/validated in KennelFlow_Vet_HL7_Parser::parse_message().
		$raw = isset( $_POST['kennelflow_vet_hl7_raw'] ) ? wp_unslash( $_POST['kennelflow_vet_hl7_raw'] ) : '';
		if ( ! is_string( $raw ) ) {
			$raw = '';
		}

		$create_mr = ! isset( $_POST['kennelflow_vet_hl7_skip_medical'] ) || '1' !== $_POST['kennelflow_vet_hl7_skip_medical'];

		$result = KennelFlow_Vet_HL7_Ingest::import_lab_results(
			$pet_id,
			$raw,
			array(
				'actor_user_id'         => get_current_user_id(),
				'create_medical_record' => $create_mr,
			)
		);

		$key = self::TRANSIENT_KEY . get_current_user_id();
		if ( is_wp_error( $result ) ) {
			set_transient(
				$key,
				array(
					'error' => $result->get_error_message(),
				),
				120
			);
		} else {
			set_transient( $key, $result, 120 );
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'post_type'               => KennelFlow_Vet_Pet_Types::primary_pet_post_type(),
					'page'                    => self::PAGE_SLUG,
					'kennelflow_vet_hl7_done' => '1',
				),
				admin_url( 'edit.php' )
			)
		);
		exit;
	}

	/**
	 * Render form.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_EMR ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'kennelflow-vet' ) );
		}

		$rest_example = esc_url_raw( rest_url( 'kennelflow-vet/v1/pets/123/lab-results/hl7' ) );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Paste HL7 (lab import)', 'kennelflow-vet' ); ?></h1>
			<p class="description">
				<?php esc_html_e( 'Paste a raw HL7 v2 message (e.g. ORU^R01 with OBX segments). Rows are saved as lab results for the selected patient. This uses the same logic as the REST endpoint.', 'kennelflow-vet' ); ?>
			</p>
			<p class="description">
				<?php
				printf(
					/* translators: %s: REST URL example */
					esc_html__( 'REST equivalent (replace pet ID): %s', 'kennelflow-vet' ),
					'<code>' . esc_html( $rest_example ) . '</code>'
				);
				?>
			</p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="max-width:960px;">
				<input type="hidden" name="action" value="kennelflow_vet_hl7_paste" />
				<?php wp_nonce_field( self::NONCE_ACTION ); ?>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">
							<label for="kennelflow_vet_hl7_pet_id"><?php esc_html_e( 'Patient (pet)', 'kennelflow-vet' ); ?></label>
						</th>
						<td>
							<?php self::render_pet_select(); ?>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="kennelflow_vet_hl7_raw"><?php esc_html_e( 'HL7 message', 'kennelflow-vet' ); ?></label>
						</th>
						<td>
							<textarea name="kennelflow_vet_hl7_raw" id="kennelflow_vet_hl7_raw" class="large-text code" rows="18" cols="80" required></textarea>
							<p class="description"><?php esc_html_e( 'MSH, PID, OBR, OBX segments; UTF-8 BOM is stripped automatically.', 'kennelflow-vet' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Options', 'kennelflow-vet' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="kennelflow_vet_hl7_skip_medical" value="1" />
								<?php esc_html_e( 'Do not create the “HL7 diagnostic import” medical record stub row', 'kennelflow-vet' ); ?>
							</label>
						</td>
					</tr>
				</table>

				<?php submit_button( __( 'Import lab rows', 'kennelflow-vet' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Patient dropdown (WordPress core has no wp_dropdown_posts(); build <select> from get_posts).
	 *
	 * @return void
	 */
	protected static function render_pet_select() {
		$post_type = KennelFlow_Vet_Pet_Types::primary_pet_post_type();
		if ( ! post_type_exists( $post_type ) ) {
			echo '<p class="notice notice-error inline"><span>';
			esc_html_e( 'Pet post type is not registered. Activate KennelFlow Core.', 'kennelflow-vet' );
			echo '</span></p>';
			return;
		}

		// phpcs:disable WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Admin picker, capped list.
		$posts = get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page' => 100,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);
		// phpcs:enable WordPress.WP.PostsPerPage.posts_per_page_posts_per_page

		echo '<select name="kennelflow_vet_hl7_pet_id" id="kennelflow_vet_hl7_pet_id">';
		printf(
			'<option value="0">%s</option>',
			esc_html__( '— Select —', 'kennelflow-vet' )
		);
		foreach ( $posts as $pet_post ) {
			if ( ! $pet_post instanceof WP_Post ) {
				continue;
			}
			printf(
				'<option value="%s">%s</option>',
				esc_attr( (string) $pet_post->ID ),
				esc_html( get_the_title( $pet_post ) )
			);
		}
		echo '</select>';
	}
}
