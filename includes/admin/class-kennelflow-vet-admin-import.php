<?php
/**
 * Admin: CSV migration (map columns → owners & pets).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Admin_Import
 */
class KennelFlow_Vet_Admin_Import {

	const TRANSIENT_PREFIX = 'kennelflow_vet_csv_upload_';

	const NONCE_UPLOAD = 'kennelflow_vet_import_upload';

	const NONCE_RUN = 'kennelflow_vet_import_run';

	/**
	 * Hook admin.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 25 );
		add_action( 'admin_post_kennelflow_vet_import_upload', array( __CLASS__, 'handle_upload' ) );
		add_action( 'admin_post_kennelflow_vet_import_run', array( __CLASS__, 'handle_run' ) );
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
			__( 'Data import', 'kennelflow-vet' ),
			__( 'Data import', 'kennelflow-vet' ),
			'manage_options',
			'kennelflow-vet-data-import',
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Show result notice after redirect.
	 *
	 * @return void
	 */
	public static function maybe_notice() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display-only query args after redirect.
		if ( ! isset( $_GET['kennelflow_vet_import_done'] ) ) {
			return;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$key = 'kennelflow_vet_import_result_' . get_current_user_id();
		$res = get_transient( $key );
		if ( ! is_array( $res ) ) {
			return;
		}
		delete_transient( $key );

		if ( ! empty( $res['error'] ) ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( (string) $res['error'] ) . '</p></div>';
			return;
		}

		$dry = ! empty( $res['dry_run'] );
		if ( $dry ) {
			echo '<div class="notice notice-info is-dismissible"><p>';
			esc_html_e( 'Dry run completed (no data was saved).', 'kennelflow-vet' );
			echo '</p></div>';
		} else {
			echo '<div class="notice notice-success is-dismissible"><p>';
			esc_html_e( 'Import finished.', 'kennelflow-vet' );
			echo '</p></div>';
		}

		if ( ! empty( $res['stats'] ) && is_array( $res['stats'] ) ) {
			$s = $res['stats'];
			echo '<div class="notice notice-info is-dismissible"><p><strong>' . esc_html__( 'Summary', 'kennelflow-vet' ) . '</strong></p><ul style="list-style:disc;padding-left:20px;">';
			printf(
				'<li>%s</li>',
				esc_html(
					sprintf(
						/* translators: %d: row count */
						__( 'Rows processed: %d', 'kennelflow-vet' ),
						isset( $s['rows_processed'] ) ? (int) $s['rows_processed'] : 0
					)
				)
			);
			printf(
				'<li>%s</li>',
				esc_html(
					sprintf(
						/* translators: %d: count */
						__( 'Owners matched (existing email): %d', 'kennelflow-vet' ),
						isset( $s['owners_matched'] ) ? (int) $s['owners_matched'] : 0
					)
				)
			);
			printf(
				'<li>%s</li>',
				esc_html(
					sprintf(
						/* translators: %d: count */
						__( 'Owners created: %d', 'kennelflow-vet' ),
						isset( $s['owners_created'] ) ? (int) $s['owners_created'] : 0
					)
				)
			);
			printf(
				'<li>%s</li>',
				esc_html(
					sprintf(
						/* translators: %d: count */
						__( 'Pets created: %d', 'kennelflow-vet' ),
						isset( $s['pets_created'] ) ? (int) $s['pets_created'] : 0
					)
				)
			);
			printf(
				'<li>%s</li>',
				esc_html(
					sprintf(
						/* translators: %d: count */
						__( 'Pets skipped (duplicate): %d', 'kennelflow-vet' ),
						isset( $s['pets_skipped_dup'] ) ? (int) $s['pets_skipped_dup'] : 0
					)
				)
			);
			printf(
				'<li>%s</li>',
				esc_html(
					sprintf(
						/* translators: %d: count */
						__( 'Medical records created: %d', 'kennelflow-vet' ),
						isset( $s['medical_created'] ) ? (int) $s['medical_created'] : 0
					)
				)
			);
			echo '</ul>';
			if ( ! empty( $s['errors'] ) && is_array( $s['errors'] ) ) {
				echo '<p><strong>' . esc_html__( 'Row messages', 'kennelflow-vet' ) . '</strong></p><ul>';
				foreach ( array_slice( $s['errors'], 0, 20 ) as $err ) {
					echo '<li>' . esc_html( (string) $err ) . '</li>';
				}
				if ( count( $s['errors'] ) > 20 ) {
					echo '<li>' . esc_html__( '… additional messages omitted', 'kennelflow-vet' ) . '</li>';
				}
				echo '</ul>';
			}
			echo '</div>';
		}
	}

	/**
	 * Handle CSV upload → transient + redirect to mapping step.
	 *
	 * @return void
	 */
	public static function handle_upload() {
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), self::NONCE_UPLOAD ) ) {
			wp_die( esc_html__( 'Invalid security token.', 'kennelflow-vet' ) );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to import data.', 'kennelflow-vet' ) );
		}

		if ( empty( $_FILES['kennelflow_vet_csv']['name'] ) || ! isset( $_FILES['kennelflow_vet_csv']['tmp_name'] ) ) {
			wp_safe_redirect( self::url( array( 'kennelflow_vet_import_err' => '1' ) ) );
			exit;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- File array passed to wp_handle_upload().
		$file = wp_unslash( $_FILES['kennelflow_vet_csv'] );
		if ( ! empty( $file['error'] ) ) {
			wp_safe_redirect( self::url( array( 'kennelflow_vet_import_err' => '1' ) ) );
			exit;
		}

		add_filter( 'upload_mimes', array( __CLASS__, 'allow_csv_mime' ) );

		$overrides = array(
			'test_form' => false,
			'mimes'     => array(
				'csv' => 'text/csv',
				'txt' => 'text/plain',
			),
		);

		$move = wp_handle_upload( $file, $overrides );
		remove_filter( 'upload_mimes', array( __CLASS__, 'allow_csv_mime' ) );

		if ( isset( $move['error'] ) ) {
			wp_safe_redirect( self::url( array( 'kennelflow_vet_import_err' => '1' ) ) );
			exit;
		}

		$path = isset( $move['file'] ) ? $move['file'] : '';
		$ud   = wp_get_upload_dir();
		$base = isset( $ud['basedir'] ) ? trailingslashit( $ud['basedir'] ) : '';
		if ( '' === $base || 0 !== strpos( wp_normalize_path( $path ), wp_normalize_path( $base ) ) ) {
			wp_safe_redirect( self::url( array( 'kennelflow_vet_import_err' => '1' ) ) );
			exit;
		}

		if ( '' === $path || ! is_readable( $path ) ) {
			wp_safe_redirect( self::url( array( 'kennelflow_vet_import_err' => '1' ) ) );
			exit;
		}

		$parsed = KennelFlow_Vet_Import_Csv::parse_file( $path );
		if ( is_wp_error( $parsed ) ) {
			wp_delete_file( $path );
			wp_safe_redirect( self::url( array( 'kennelflow_vet_import_err' => '1' ) ) );
			exit;
		}

		$token = wp_generate_password( 32, false, false );
		set_transient(
			self::TRANSIENT_PREFIX . get_current_user_id() . '_' . $token,
			array(
				'path'    => $path,
				'headers' => $parsed['headers'],
			),
			HOUR_IN_SECONDS
		);

		wp_safe_redirect( self::url( array( 'kennelflow_vet_import_token' => $token ) ) );
		exit;
	}

	/**
	 * Allow CSV in upload.
	 *
	 * @param array $mimes Mimes.
	 * @return array
	 */
	public static function allow_csv_mime( $mimes ) {
		$mimes['csv'] = 'text/csv';
		$mimes['txt'] = 'text/plain';
		return $mimes;
	}

	/**
	 * Run migration (dry or live).
	 *
	 * @return void
	 */
	public static function handle_run() {
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), self::NONCE_RUN ) ) {
			wp_die( esc_html__( 'Invalid security token.', 'kennelflow-vet' ) );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to import data.', 'kennelflow-vet' ) );
		}

		$token = isset( $_POST['kennelflow_vet_import_token'] ) ? sanitize_text_field( wp_unslash( $_POST['kennelflow_vet_import_token'] ) ) : '';
		if ( '' === $token ) {
			wp_safe_redirect( self::url() );
			exit;
		}

		$data = get_transient( self::TRANSIENT_PREFIX . get_current_user_id() . '_' . $token );
		if ( ! is_array( $data ) || empty( $data['path'] ) ) {
			wp_safe_redirect( self::url( array( 'kennelflow_vet_import_err' => 'expired' ) ) );
			exit;
		}

		$path = (string) $data['path'];
		$ud   = wp_get_upload_dir();
		$base = isset( $ud['basedir'] ) ? trailingslashit( $ud['basedir'] ) : '';
		if ( '' === $base || 0 !== strpos( wp_normalize_path( $path ), wp_normalize_path( $base ) ) ) {
			wp_safe_redirect( self::url( array( 'kennelflow_vet_import_err' => 'expired' ) ) );
			exit;
		}

		if ( ! is_readable( $path ) ) {
			wp_safe_redirect( self::url( array( 'kennelflow_vet_import_err' => 'expired' ) ) );
			exit;
		}

		$mapping = isset( $_POST['mapping'] ) && is_array( $_POST['mapping'] )
			? map_deep( wp_unslash( $_POST['mapping'] ), 'sanitize_text_field' )
			: array();

		$clean = array();
		foreach ( $mapping as $header => $target ) {
			$h = sanitize_text_field( (string) $header );
			$t = sanitize_key( (string) $target );
			if ( '' !== $h && '' !== $t ) {
				$clean[ $h ] = $t;
			}
		}

		$parsed = KennelFlow_Vet_Import_Csv::parse_file( $path );
		if ( is_wp_error( $parsed ) ) {
			delete_transient( self::TRANSIENT_PREFIX . get_current_user_id() . '_' . $token );
			wp_delete_file( $path );
			wp_safe_redirect( self::url( array( 'kennelflow_vet_import_err' => '1' ) ) );
			exit;
		}

		$dry_raw = isset( $_POST['kennelflow_vet_dry_run'] ) ? sanitize_text_field( wp_unslash( $_POST['kennelflow_vet_dry_run'] ) ) : '';
		$dry     = ( '1' === $dry_raw );

		if ( ! $dry && ! current_user_can( 'create_users' ) ) {
			wp_die( esc_html__( 'You need permission to create users to run a live import.', 'kennelflow-vet' ) );
		}

		$result = KennelFlow_Vet_Migration_Runner::run(
			$parsed['rows'],
			$clean,
			array(
				'dry_run' => $dry,
			)
		);

		delete_transient( self::TRANSIENT_PREFIX . get_current_user_id() . '_' . $token );
		wp_delete_file( $path );

		if ( is_wp_error( $result ) ) {
			set_transient(
				'kennelflow_vet_import_result_' . get_current_user_id(),
				array(
					'error'   => $result->get_error_message(),
					'dry_run' => $dry,
				),
				120
			);
			wp_safe_redirect( self::url( array( 'kennelflow_vet_import_done' => '1' ) ) );
			exit;
		}

		set_transient(
			'kennelflow_vet_import_result_' . get_current_user_id(),
			array(
				'stats'   => $result,
				'dry_run' => $dry,
			),
			120
		);

		wp_safe_redirect( self::url( array( 'kennelflow_vet_import_done' => '1' ) ) );
		exit;
	}

	/**
	 * Build admin URL for this page.
	 *
	 * @param array $args Query args.
	 * @return string
	 */
	protected static function url( $args = array() ) {
		$url = add_query_arg(
			array_merge(
				array(
					'post_type' => KennelFlow_Vet_Pet_Types::primary_pet_post_type(),
					'page'      => 'kennelflow-vet-data-import',
				),
				$args
			),
			admin_url( 'edit.php' )
		);
		return $url;
	}

	/**
	 * Render wizard.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'kennelflow-vet' ) );
		}

		$can_create = current_user_can( 'create_users' );
		$force_dry  = ! $can_create;

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only wizard step and error display.
		$token = isset( $_GET['kennelflow_vet_import_token'] ) ? sanitize_text_field( wp_unslash( $_GET['kennelflow_vet_import_token'] ) ) : '';
		$data  = null;
		if ( '' !== $token ) {
			$data = get_transient( self::TRANSIENT_PREFIX . get_current_user_id() . '_' . $token );
		}

		$err = isset( $_GET['kennelflow_vet_import_err'] ) ? sanitize_key( wp_unslash( $_GET['kennelflow_vet_import_err'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( '' !== $err ) {
			echo '<div class="notice notice-error is-dismissible"><p>';
			if ( 'expired' === $err ) {
				esc_html_e( 'Upload expired. Please upload your CSV again.', 'kennelflow-vet' );
			} else {
				esc_html_e( 'Could not read the CSV. Check the file format and try again.', 'kennelflow-vet' );
			}
			echo '</p></div>';
		}

		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Data import (CSV migration)', 'kennelflow-vet' ); ?></h1>
			<p class="description">
				<?php esc_html_e( 'Upload an export from another system, map columns to owner and pet fields, then run a dry run or live import. Owners are matched by email; new users get the Pet Owner role and a generated password (no notification emails during import).', 'kennelflow-vet' ); ?>
			</p>

			<?php if ( $force_dry ) : ?>
				<div class="notice notice-warning inline"><p>
					<?php esc_html_e( 'Your account can preview imports (dry run) only. A live import requires permission to create users.', 'kennelflow-vet' ); ?>
				</p></div>
			<?php endif; ?>

			<?php if ( ! is_array( $data ) || empty( $data['headers'] ) ) : ?>
				<h2><?php esc_html_e( 'Step 1: Upload CSV', 'kennelflow-vet' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
					<input type="hidden" name="action" value="kennelflow_vet_import_upload" />
					<?php wp_nonce_field( self::NONCE_UPLOAD ); ?>
					<p>
						<label for="kennelflow_vet_csv"><strong><?php esc_html_e( 'CSV file', 'kennelflow-vet' ); ?></strong></label><br />
						<input type="file" name="kennelflow_vet_csv" id="kennelflow_vet_csv" accept=".csv,text/csv,text/plain" required />
					</p>
					<p class="description">
						<?php
						printf(
							/* translators: 1: max MB, 2: max rows */
							esc_html__( 'First row must be column headers. Max size %1$s MB, up to %2$s data rows.', 'kennelflow-vet' ),
							esc_html( (string) round( KennelFlow_Vet_Import_Csv::MAX_BYTES / 1048576, 1 ) ),
							esc_html( (string) KennelFlow_Vet_Import_Csv::MAX_ROWS )
						);
						?>
					</p>
					<?php submit_button( __( 'Upload and continue', 'kennelflow-vet' ), 'primary', 'submit', false ); ?>
				</form>
			<?php else : ?>
				<h2><?php esc_html_e( 'Step 2: Map columns', 'kennelflow-vet' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="kennelflow_vet_import_run" />
					<input type="hidden" name="kennelflow_vet_import_token" value="<?php echo esc_attr( $token ); ?>" />
					<?php wp_nonce_field( self::NONCE_RUN ); ?>

					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'CSV column', 'kennelflow-vet' ); ?></th>
								<th><?php esc_html_e( 'Maps to', 'kennelflow-vet' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php
							$labels = KennelFlow_Vet_Migration_Runner::target_labels();
							foreach ( $data['headers'] as $header ) {
								if ( '' === $header ) {
									continue;
								}
								?>
								<tr>
									<td><code><?php echo esc_html( $header ); ?></code></td>
									<td>
										<select name="mapping[<?php echo esc_attr( $header ); ?>]">
											<?php foreach ( $labels as $val => $lab ) : ?>
												<option value="<?php echo esc_attr( $val ); ?>"><?php echo esc_html( $lab ); ?></option>
											<?php endforeach; ?>
										</select>
									</td>
								</tr>
								<?php
							}
							?>
						</tbody>
					</table>

					<p style="margin-top:1em;">
						<?php if ( $force_dry ) : ?>
							<input type="hidden" name="kennelflow_vet_dry_run" value="1" />
							<?php esc_html_e( 'Dry run only (preview counts, no data saved).', 'kennelflow-vet' ); ?>
						<?php else : ?>
							<label>
								<input type="checkbox" name="kennelflow_vet_dry_run" value="1" checked />
								<?php esc_html_e( 'Dry run only (preview counts, do not save)', 'kennelflow-vet' ); ?>
							</label>
						<?php endif; ?>
					</p>

					<?php submit_button( __( 'Run import', 'kennelflow-vet' ), 'primary', 'submit', false ); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}
}
