<?php
/**
 * Standalone EMR admin screens under Pets (vaccinations, SOAP, clinical).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Admin_EMR_Pages
 */
class KennelFlow_Vet_Admin_EMR_Pages {

	const PAGE_VACC = 'kennelflow-vet-emr-vaccinations';

	const PAGE_SOAP = 'kennelflow-vet-emr-soap';

	const PAGE_CLINICAL = 'kennelflow-vet-emr-clinical';

	const PAGE_HISTORY = 'kennelflow-vet-patient-history';

	const PAGE_LAB = 'kennelflow-vet-emr-lab-import';

	const PER_PAGE = 20;

	/**
	 * Scripts for searchable pet pickers on EMR screens.
	 *
	 * @param string $hook_suffix Current admin screen id.
	 * @return void
	 */
	public static function enqueue_scripts( $hook_suffix ) {
		$hook_suffix = (string) $hook_suffix;
		if ( false === strpos( $hook_suffix, 'kennelflow-vet-emr-' ) && false === strpos( $hook_suffix, 'kennelflow-vet-patient-history' ) ) {
			return;
		}

		KennelFlow_Vet_Admin_EMR::enqueue_confirm_script();

		wp_enqueue_script( 'jquery-ui-autocomplete' );

		$pet_search_deps = array( 'jquery', 'jquery-ui-autocomplete' );
		if ( wp_script_is( 'kf-toast', 'registered' ) ) {
			wp_enqueue_style( 'kf-toast' );
			wp_enqueue_script( 'kf-toast' );
			$pet_search_deps[] = 'kf-toast';
		}

		wp_enqueue_script(
			'kennelflow-vet-admin-emr-pet-search',
			KENNELFLOW_VET_PLUGIN_URL . 'assets/js/admin-emr-pet-search.js',
			$pet_search_deps,
			KENNELFLOW_VET_VERSION,
			true
		);

		wp_localize_script(
			'kennelflow-vet-admin-emr-pet-search',
			'kennelflowVetEmrPetSearch',
			array(
				'restUrl' => esc_url_raw( rest_url( 'kennelflow-vet/v1/pets' ) ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'i18n'    => array(
					'selectPet' => __( 'Please select a pet from the suggestions list.', 'kennelflow-vet' ),
				),
			)
		);
	}

	/**
	 * Register submenu pages under KennelFlow Vet Clinical.
	 *
	 * @return void
	 */
	public static function register_menus() {
		$parent = KennelFlow_Vet_Pet_Types::admin_clinical_parent_slug();

		add_submenu_page(
			$parent,
			__( 'EMR vaccinations', 'kennelflow-vet' ),
			__( 'EMR vaccinations', 'kennelflow-vet' ),
			KennelFlow_Vet_Capabilities::CAP_READ_EMR,
			self::PAGE_VACC,
			array( __CLASS__, 'render_vaccinations_page' )
		);

		add_submenu_page(
			$parent,
			__( 'EMR SOAP notes', 'kennelflow-vet' ),
			__( 'EMR SOAP notes', 'kennelflow-vet' ),
			KennelFlow_Vet_Capabilities::CAP_READ_SOAP,
			self::PAGE_SOAP,
			array( __CLASS__, 'render_soap_page' )
		);

		add_submenu_page(
			$parent,
			__( 'EMR clinical appointments', 'kennelflow-vet' ),
			__( 'EMR clinical', 'kennelflow-vet' ),
			KennelFlow_Vet_Capabilities::CAP_READ_EMR,
			self::PAGE_CLINICAL,
			array( __CLASS__, 'render_clinical_page' )
		);

		add_submenu_page(
			$parent,
			__( 'Patient history', 'kennelflow-vet' ),
			__( 'Patient history', 'kennelflow-vet' ),
			KennelFlow_Vet_Capabilities::CAP_READ_EMR,
			self::PAGE_HISTORY,
			array( __CLASS__, 'render_patient_history_page' )
		);

		add_submenu_page(
			$parent,
			__( 'Lab results import', 'kennelflow-vet' ),
			__( 'Lab import', 'kennelflow-vet' ),
			KennelFlow_Vet_Capabilities::CAP_EDIT_EMR,
			self::PAGE_LAB,
			array( __CLASS__, 'render_lab_import_page' )
		);
	}

	/**
	 * Process POST for EMR standalone screens (before output).
	 *
	 * @return void
	 */
	public static function maybe_handle_post() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- POST routed by GET `page`; handlers verify nonces.
		if ( empty( $_POST ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET `page` routes POST; handlers verify nonces.
		$page_raw = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( '' === $page_raw ) {
			return;
		}

		$page = $page_raw;

		if ( self::PAGE_VACC === $page ) {
			self::handle_vaccinations_post();
			return;
		}

		if ( self::PAGE_SOAP === $page ) {
			self::handle_soap_post();
			return;
		}

		if ( self::PAGE_CLINICAL === $page ) {
			self::handle_clinical_post();
			return;
		}

		if ( self::PAGE_LAB === $page ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Routed by nonce inside handlers.
			if ( ! empty( $_POST['kennelflow_vet_kf_manual_nonce'] ) ) {
				self::handle_kf_manual_medical_post();
			} else {
				self::handle_lab_import_post();
			}
		}
	}

	/**
	 * Save vaccinations from standalone screen POST.
	 *
	 * @return void
	 */
	protected static function handle_vaccinations_post() {
		if ( empty( $_POST['kennelflow_vet_emr_vacc_nonce'] ) ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kennelflow_vet_emr_vacc_nonce'] ) ), 'kennelflow_vet_emr_standalone_vacc_save' ) ) {
			wp_die( esc_html__( 'Invalid security token.', 'kennelflow-vet' ) );
		}

		if ( ! KennelFlow_Vet_Admin_EMR::can_edit_emr() ) {
			wp_die( esc_html__( 'You do not have permission to edit EMR data.', 'kennelflow-vet' ) );
		}

		$pet_id = isset( $_POST['kennelflow_vet_emr_standalone_pet'] ) ? absint( wp_unslash( $_POST['kennelflow_vet_emr_standalone_pet'] ) ) : 0;
		if ( $pet_id < 1 || ! current_user_can( 'edit_post', $pet_id ) ) {
			wp_die( esc_html__( 'Invalid pet or you cannot edit this pet.', 'kennelflow-vet' ) );
		}

		KennelFlow_Vet_Admin_EMR::save_vaccinations( $pet_id );

		$redirect = add_query_arg(
			array(
				'page'    => self::PAGE_VACC,
				'updated' => '1',
			),
			admin_url( 'admin.php' )
		);

		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Save SOAP from standalone screen POST.
	 *
	 * @return void
	 */
	protected static function handle_soap_post() {
		if ( empty( $_POST['kennelflow_vet_emr_soap_nonce'] ) ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kennelflow_vet_emr_soap_nonce'] ) ), 'kennelflow_vet_emr_standalone_soap_save' ) ) {
			wp_die( esc_html__( 'Invalid security token.', 'kennelflow-vet' ) );
		}

		if ( ! KennelFlow_Vet_Admin_EMR::can_edit_soap() ) {
			wp_die( esc_html__( 'You do not have permission to edit SOAP notes.', 'kennelflow-vet' ) );
		}

		$pet_id = isset( $_POST['kennelflow_vet_emr_standalone_pet'] ) ? absint( wp_unslash( $_POST['kennelflow_vet_emr_standalone_pet'] ) ) : 0;
		if ( $pet_id < 1 || ! current_user_can( 'edit_post', $pet_id ) ) {
			wp_die( esc_html__( 'Invalid pet or you cannot edit this pet.', 'kennelflow-vet' ) );
		}

		KennelFlow_Vet_Admin_EMR::save_soap( $pet_id );

		$redirect = add_query_arg(
			array(
				'page'    => self::PAGE_SOAP,
				'updated' => '1',
			),
			admin_url( 'admin.php' )
		);

		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Save clinical rows from standalone screen POST.
	 *
	 * @return void
	 */
	protected static function handle_clinical_post() {
		if ( empty( $_POST['kennelflow_vet_emr_clinical_nonce'] ) ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kennelflow_vet_emr_clinical_nonce'] ) ), 'kennelflow_vet_emr_standalone_clinical_save' ) ) {
			wp_die( esc_html__( 'Invalid security token.', 'kennelflow-vet' ) );
		}

		if ( ! KennelFlow_Vet_Admin_EMR::can_edit_emr() ) {
			wp_die( esc_html__( 'You do not have permission to edit EMR data.', 'kennelflow-vet' ) );
		}

		$pet_id = isset( $_POST['kennelflow_vet_emr_standalone_pet'] ) ? absint( wp_unslash( $_POST['kennelflow_vet_emr_standalone_pet'] ) ) : 0;
		if ( $pet_id < 1 || ! current_user_can( 'edit_post', $pet_id ) ) {
			wp_die( esc_html__( 'Invalid pet or you cannot edit this pet.', 'kennelflow-vet' ) );
		}

		KennelFlow_Vet_Admin_EMR::save_clinical( $pet_id );

		$redirect = add_query_arg(
			array(
				'page'    => self::PAGE_CLINICAL,
				'updated' => '1',
			),
			admin_url( 'admin.php' )
		);

		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Lab import POST handler.
	 *
	 * @return void
	 */
	protected static function handle_lab_import_post() {
		if ( empty( $_POST['kennelflow_vet_emr_lab_nonce'] ) ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kennelflow_vet_emr_lab_nonce'] ) ), 'kennelflow_vet_emr_lab_import_save' ) ) {
			wp_die( esc_html__( 'Invalid security token.', 'kennelflow-vet' ) );
		}

		if ( ! current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_EMR ) ) {
			wp_die( esc_html__( 'You do not have permission.', 'kennelflow-vet' ) );
		}

		$pet_id = isset( $_POST['kennelflow_vet_lab_pet'] ) ? absint( wp_unslash( $_POST['kennelflow_vet_lab_pet'] ) ) : 0;
		if ( $pet_id < 1 || ! current_user_can( 'edit_post', $pet_id ) ) {
			wp_die( esc_html__( 'Invalid pet.', 'kennelflow-vet' ) );
		}

		// Paste-upload text: normalize UTF-8 only so HL7/CSV delimiters are preserved (sanitize_textarea_field would strip markup-like patterns).
		$payload_raw = isset( $_POST['kennelflow_vet_lab_payload'] ) ? wp_unslash( $_POST['kennelflow_vet_lab_payload'] ) : '';
		$payload_raw = is_string( $payload_raw ) ? $payload_raw : '';
		$payload     = wp_check_invalid_utf8( $payload_raw, true );
		if ( strlen( $payload ) > 500000 ) {
			wp_die( esc_html__( 'Import payload is too large.', 'kennelflow-vet' ) );
		}

		$format = isset( $_POST['kennelflow_vet_lab_format'] ) ? sanitize_key( wp_unslash( $_POST['kennelflow_vet_lab_format'] ) ) : 'generic_csv';

		$result = KennelFlow_Vet_EMR_Lab_Importer::import( $pet_id, $format, $payload );

		if ( is_wp_error( $result ) ) {
			set_transient(
				'kennelflow_vet_lab_import_err_' . get_current_user_id(),
				$result->get_error_message(),
				120
			);
			$redirect = add_query_arg(
				array(
					'page'    => self::PAGE_LAB,
					'lab_err' => '1',
				),
				admin_url( 'admin.php' )
			);
		} else {
			$redirect = add_query_arg(
				array(
					'page'         => self::PAGE_LAB,
					'lab_imported' => absint( $result ),
				),
				admin_url( 'admin.php' )
			);
		}

		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Manual kf_medical_records row (vaccine / observation index) POST handler.
	 *
	 * @return void
	 */
	protected static function handle_kf_manual_medical_post() {
		if ( empty( $_POST['kennelflow_vet_kf_manual_nonce'] ) ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kennelflow_vet_kf_manual_nonce'] ) ), 'kennelflow_vet_kf_manual_medical_save' ) ) {
			wp_die( esc_html__( 'Invalid security token.', 'kennelflow-vet' ) );
		}

		if ( ! current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_EMR ) ) {
			wp_die( esc_html__( 'You do not have permission.', 'kennelflow-vet' ) );
		}

		$pet_id = isset( $_POST['kennelflow_vet_kf_manual_pet'] ) ? absint( wp_unslash( $_POST['kennelflow_vet_kf_manual_pet'] ) ) : 0;
		if ( $pet_id < 1 || ! current_user_can( 'edit_post', $pet_id ) ) {
			wp_die( esc_html__( 'Invalid pet.', 'kennelflow-vet' ) );
		}

		$analyte = isset( $_POST['kennelflow_vet_kf_analyte'] ) ? sanitize_text_field( wp_unslash( $_POST['kennelflow_vet_kf_analyte'] ) ) : '';
		$value   = isset( $_POST['kennelflow_vet_kf_value'] ) ? sanitize_text_field( wp_unslash( $_POST['kennelflow_vet_kf_value'] ) ) : '';
		$exp_raw = isset( $_POST['kennelflow_vet_kf_expiration_date'] ) ? sanitize_text_field( wp_unslash( $_POST['kennelflow_vet_kf_expiration_date'] ) ) : '';

		$result = KennelFlow_Vet_HL7_Parser::insert_manual_kf_medical_record(
			$pet_id,
			array(
				'analyte_name'    => $analyte,
				'value_text'      => $value,
				'expiration_date' => $exp_raw,
			)
		);

		if ( is_wp_error( $result ) ) {
			set_transient(
				'kennelflow_vet_kf_manual_err_' . get_current_user_id(),
				$result->get_error_message(),
				120
			);
			$redirect = add_query_arg(
				array(
					'page'        => self::PAGE_LAB,
					'ltkf_mr_err' => '1',
				),
				admin_url( 'admin.php' )
			);
		} else {
			$redirect = add_query_arg(
				array(
					'page'          => self::PAGE_LAB,
					'ltkf_mr_added' => '1',
				),
				admin_url( 'admin.php' )
			);
		}

		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Vaccinations list / edit.
	 *
	 * @return void
	 */
	public static function render_vaccinations_page() {
		if ( ! KennelFlow_Vet_Admin_EMR::can_read_emr() ) {
			wp_die( esc_html__( 'You do not have permission to view EMR data.', 'kennelflow-vet' ) );
		}

		$can_edit = KennelFlow_Vet_Admin_EMR::can_edit_emr();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- List filters and edit routing (GET).
		$paged      = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$pet_filter = isset( $_GET['pet_id'] ) ? absint( $_GET['pet_id'] ) : 0;
		$action     = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		$edit_id    = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( 'edit' === $action && $edit_id > 0 && $can_edit ) {
			self::render_vaccination_edit( $edit_id );
			return;
		}

		$data = KennelFlow_Vet_EMR_Vaccinations::list_all(
			array(
				'per_page'    => self::PER_PAGE,
				'page'        => $paged,
				'pet_post_id' => $pet_filter,
			)
		);

		if ( is_wp_error( $data ) ) {
			wp_die( esc_html( $data->get_error_message() ) );
		}

		$rows        = $data['rows'];
		$total       = (int) $data['total'];
		$total_pages = (int) max( 1, ceil( $total / self::PER_PAGE ) );

		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'EMR vaccinations', 'kennelflow-vet' ); ?></h1>
			<?php self::maybe_updated_notice(); ?>
			<p class="description"><?php esc_html_e( 'All vaccination records across pets. Use the pet filter to narrow the list.', 'kennelflow-vet' ); ?></p>

			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" style="margin: 1em 0;">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE_VACC ); ?>" />
				<label for="kennelflow-vet-emr-vacc-pet-filter"><?php esc_html_e( 'Pet', 'kennelflow-vet' ); ?></label>
				<?php
				self::render_pet_dropdown(
					'pet_id',
					$pet_filter,
					true,
					array(
						'id' => 'kennelflow-vet-emr-vacc-pet-filter',
					)
				);
				?>
				<?php submit_button( __( 'Filter', 'kennelflow-vet' ), 'secondary', '', false ); ?>
			</form>

			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'ID', 'kennelflow-vet' ); ?></th>
						<th><?php esc_html_e( 'Pet', 'kennelflow-vet' ); ?></th>
						<th><?php esc_html_e( 'Vaccine', 'kennelflow-vet' ); ?></th>
						<th><?php esc_html_e( 'Administered (UTC)', 'kennelflow-vet' ); ?></th>
						<th><?php esc_html_e( 'Expires (UTC)', 'kennelflow-vet' ); ?></th>
						<th><?php esc_html_e( 'Lot #', 'kennelflow-vet' ); ?></th>
						<?php if ( $can_edit ) : ?>
							<th><?php esc_html_e( 'Actions', 'kennelflow-vet' ); ?></th>
						<?php endif; ?>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $rows ) ) : ?>
						<tr>
							<td colspan="<?php echo esc_attr( $can_edit ? '7' : '6' ); ?>"><?php esc_html_e( 'No vaccination records found.', 'kennelflow-vet' ); ?></td>
						</tr>
					<?php else : ?>
						<?php
						foreach ( $rows as $row ) {
							$rid   = (int) $row['id'];
							$petid = (int) $row['pet_post_id'];
							$title = get_the_title( $petid );
							$plink = get_edit_post_link( $petid, 'raw' );
							?>
							<tr>
								<td><?php echo esc_html( (string) $rid ); ?></td>
								<td>
									<?php if ( $plink ) : ?>
										<a href="<?php echo esc_url( $plink ); ?>"><?php echo esc_html( $title ? $title : '#' . $petid ); ?></a>
									<?php else : ?>
										<?php echo esc_html( $title ? $title : '#' . $petid ); ?>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( (string) $row['vaccine_name'] ); ?></td>
								<td><?php echo esc_html( (string) $row['administered_gmt'] ); ?></td>
								<td><?php echo esc_html( (string) ( null !== $row['expires_gmt'] ? $row['expires_gmt'] : '' ) ); ?></td>
								<td><?php echo esc_html( (string) ( null !== $row['lot_number'] ? $row['lot_number'] : '' ) ); ?></td>
								<?php if ( $can_edit ) : ?>
									<td>
										<?php
										$edit_url = add_query_arg(
											array(
												'page'   => self::PAGE_VACC,
												'action' => 'edit',
												'id'     => $rid,
											),
											admin_url( 'admin.php' )
										);
										?>
										<a href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Edit', 'kennelflow-vet' ); ?></a>
									</td>
								<?php endif; ?>
							</tr>
							<?php
						}
						?>
					<?php endif; ?>
				</tbody>
			</table>

			<?php
			if ( $total_pages > 1 ) {
				echo wp_kses_post(
					self::pagination_html(
						self::PAGE_VACC,
						$paged,
						$total_pages,
						$pet_filter
					)
				);
			}
			?>

			<?php if ( $can_edit ) : ?>
				<h2><?php esc_html_e( 'Add vaccination', 'kennelflow-vet' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE_VACC ) ); ?>">
					<?php wp_nonce_field( 'kennelflow_vet_emr_standalone_vacc_save', 'kennelflow_vet_emr_vacc_nonce' ); ?>
					<p>
						<label for="kennelflow-vet-emr-vacc-add-pet"><?php esc_html_e( 'Pet', 'kennelflow-vet' ); ?></label><br />
						<?php
						self::render_pet_dropdown(
							'kennelflow_vet_emr_standalone_pet',
							0,
							false,
							array(
								'id'       => 'kennelflow-vet-emr-vacc-add-pet',
								'required' => true,
							)
						);
						?>
					</p>
					<p>
						<label for="kennelflow-vet-new-vacc-name"><?php esc_html_e( 'Vaccine name', 'kennelflow-vet' ); ?></label><br />
						<input type="text" class="regular-text" id="kennelflow-vet-new-vacc-name" name="kennelflow_vet_new_vacc_name" required />
					</p>
					<p>
						<label for="kennelflow-vet-new-vacc-admin"><?php esc_html_e( 'Administered (UTC)', 'kennelflow-vet' ); ?></label><br />
						<input type="text" class="regular-text" id="kennelflow-vet-new-vacc-admin" name="kennelflow_vet_new_vacc_admin" placeholder="YYYY-MM-DD HH:MM:SS" />
					</p>
					<p>
						<label for="kennelflow-vet-new-vacc-exp"><?php esc_html_e( 'Expires (UTC)', 'kennelflow-vet' ); ?></label><br />
						<input type="text" class="regular-text" id="kennelflow-vet-new-vacc-exp" name="kennelflow_vet_new_vacc_exp" />
					</p>
					<p>
						<label for="kennelflow-vet-new-vacc-lot"><?php esc_html_e( 'Lot number', 'kennelflow-vet' ); ?></label><br />
						<input type="text" class="regular-text" id="kennelflow-vet-new-vacc-lot" name="kennelflow_vet_new_vacc_lot" />
					</p>
					<p>
						<label><input type="checkbox" name="kennelflow_vet_vaccination_add" value="1" checked />
							<?php esc_html_e( 'Save vaccination', 'kennelflow-vet' ); ?></label>
					</p>
					<?php submit_button( __( 'Add vaccination', 'kennelflow-vet' ) ); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Single vaccination edit form.
	 *
	 * @param int $vid Row ID.
	 * @return void
	 */
	protected static function render_vaccination_edit( $vid ) {
		$row = KennelFlow_Vet_EMR_Vaccinations::get( $vid );
		if ( ! is_array( $row ) ) {
			wp_die( esc_html__( 'Record not found.', 'kennelflow-vet' ) );
		}

		$pet_id = (int) $row['pet_post_id'];
		if ( ! current_user_can( 'edit_post', $pet_id ) ) {
			wp_die( esc_html__( 'You cannot edit this pet.', 'kennelflow-vet' ) );
		}

		$rid = (int) $row['id'];

		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Edit vaccination', 'kennelflow-vet' ); ?></h1>
			<p>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE_VACC ) ); ?>"><?php esc_html_e( '&larr; Back to list', 'kennelflow-vet' ); ?></a>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE_VACC ) ); ?>">
				<?php wp_nonce_field( 'kennelflow_vet_emr_standalone_vacc_save', 'kennelflow_vet_emr_vacc_nonce' ); ?>
				<input type="hidden" name="kennelflow_vet_emr_standalone_pet" value="<?php echo esc_attr( (string) $pet_id ); ?>" />
				<input type="hidden" name="kennelflow_vet_vaccination_update_id" value="<?php echo esc_attr( (string) $rid ); ?>" />
				<p>
					<label for="kennelflow-vet-vacc-edit-name"><?php esc_html_e( 'Vaccine name', 'kennelflow-vet' ); ?></label><br />
					<input type="text" class="regular-text" id="kennelflow-vet-vacc-edit-name" name="kennelflow_vet_vacc_edit_name" value="<?php echo esc_attr( (string) $row['vaccine_name'] ); ?>" required />
				</p>
				<p>
					<label for="kennelflow-vet-vacc-edit-admin"><?php esc_html_e( 'Administered (UTC)', 'kennelflow-vet' ); ?></label><br />
					<input type="text" class="regular-text" id="kennelflow-vet-vacc-edit-admin" name="kennelflow_vet_vacc_edit_administered" value="<?php echo esc_attr( (string) $row['administered_gmt'] ); ?>" placeholder="YYYY-MM-DD HH:MM:SS" />
				</p>
				<p>
					<label for="kennelflow-vet-vacc-edit-exp"><?php esc_html_e( 'Expires (UTC)', 'kennelflow-vet' ); ?></label><br />
					<input type="text" class="regular-text" id="kennelflow-vet-vacc-edit-exp" name="kennelflow_vet_vacc_edit_expires" value="<?php echo esc_attr( (string) ( null !== $row['expires_gmt'] ? $row['expires_gmt'] : '' ) ); ?>" />
				</p>
				<p>
					<label for="kennelflow-vet-vacc-edit-lot"><?php esc_html_e( 'Lot number', 'kennelflow-vet' ); ?></label><br />
					<input type="text" class="regular-text" id="kennelflow-vet-vacc-edit-lot" name="kennelflow_vet_vacc_edit_lot" value="<?php echo esc_attr( (string) ( null !== $row['lot_number'] ? $row['lot_number'] : '' ) ); ?>" />
				</p>
				<?php submit_button( __( 'Save vaccination', 'kennelflow-vet' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * SOAP notes list / add.
	 *
	 * @return void
	 */
	public static function render_soap_page() {
		if ( ! KennelFlow_Vet_Admin_EMR::can_read_soap() ) {
			wp_die( esc_html__( 'You do not have permission to view SOAP notes.', 'kennelflow-vet' ) );
		}

		$can_edit = KennelFlow_Vet_Admin_EMR::can_edit_soap();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- List filters (GET).
		$paged      = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$pet_filter = isset( $_GET['pet_id'] ) ? absint( $_GET['pet_id'] ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$data = KennelFlow_Vet_EMR_Soap_Notes::list_all(
			array(
				'per_page'    => self::PER_PAGE,
				'page'        => $paged,
				'pet_post_id' => $pet_filter,
			)
		);

		if ( is_wp_error( $data ) ) {
			wp_die( esc_html( $data->get_error_message() ) );
		}

		$rows        = $data['rows'];
		$total       = (int) $data['total'];
		$total_pages = (int) max( 1, ceil( $total / self::PER_PAGE ) );

		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'EMR SOAP notes', 'kennelflow-vet' ); ?></h1>
			<?php self::maybe_updated_notice(); ?>
			<p class="description"><?php esc_html_e( 'Append-only notes; add a revision by setting “Amend note ID”.', 'kennelflow-vet' ); ?></p>

			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" style="margin: 1em 0;">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE_SOAP ); ?>" />
				<label for="kennelflow-vet-emr-soap-pet-filter"><?php esc_html_e( 'Pet', 'kennelflow-vet' ); ?></label>
				<?php
				self::render_pet_dropdown(
					'pet_id',
					$pet_filter,
					true,
					array(
						'id' => 'kennelflow-vet-emr-soap-pet-filter',
					)
				);
				?>
				<?php submit_button( __( 'Filter', 'kennelflow-vet' ), 'secondary', '', false ); ?>
			</form>

			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'ID', 'kennelflow-vet' ); ?></th>
						<th><?php esc_html_e( 'Pet', 'kennelflow-vet' ); ?></th>
						<th><?php esc_html_e( 'Date (UTC)', 'kennelflow-vet' ); ?></th>
						<th><?php esc_html_e( 'Author', 'kennelflow-vet' ); ?></th>
						<th><?php esc_html_e( 'Note', 'kennelflow-vet' ); ?></th>
						<th><?php esc_html_e( 'Parent ID', 'kennelflow-vet' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $rows ) ) : ?>
						<tr>
							<td colspan="6"><?php esc_html_e( 'No SOAP notes found.', 'kennelflow-vet' ); ?></td>
						</tr>
					<?php else : ?>
						<?php
						foreach ( $rows as $row ) {
							$rid   = (int) $row['id'];
							$petid = (int) $row['pet_post_id'];
							$title = get_the_title( $petid );
							$plink = get_edit_post_link( $petid, 'raw' );
							$auth  = get_userdata( (int) $row['author_id'] );
							$alog  = $auth ? $auth->user_login : '#' . (int) $row['author_id'];
							$ex    = wp_trim_words( wp_strip_all_tags( (string) $row['body'] ), 40, '…' );
							$par   = $row['parent_id'];
							?>
							<tr>
								<td><?php echo esc_html( (string) $rid ); ?></td>
								<td>
									<?php if ( $plink ) : ?>
										<a href="<?php echo esc_url( $plink ); ?>"><?php echo esc_html( $title ? $title : '#' . $petid ); ?></a>
									<?php else : ?>
										<?php echo esc_html( $title ? $title : '#' . $petid ); ?>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( (string) $row['created_gmt'] ); ?></td>
								<td><?php echo esc_html( $alog ); ?></td>
								<td><?php echo esc_html( $ex ); ?></td>
								<td><?php echo ( null !== $par && '' !== (string) $par ) ? esc_html( (string) $par ) : '—'; ?></td>
							</tr>
							<?php
						}
						?>
					<?php endif; ?>
				</tbody>
			</table>

			<?php
			if ( $total_pages > 1 ) {
				echo wp_kses_post(
					self::pagination_html(
						self::PAGE_SOAP,
						$paged,
						$total_pages,
						$pet_filter
					)
				);
			}
			?>

			<?php if ( $can_edit ) : ?>
				<h2><?php esc_html_e( 'Add SOAP note', 'kennelflow-vet' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE_SOAP ) ); ?>">
					<?php wp_nonce_field( 'kennelflow_vet_emr_standalone_soap_save', 'kennelflow_vet_emr_soap_nonce' ); ?>
					<p>
						<label for="kennelflow-vet-emr-soap-add-pet"><?php esc_html_e( 'Pet', 'kennelflow-vet' ); ?></label><br />
						<?php
						self::render_pet_dropdown(
							'kennelflow_vet_emr_standalone_pet',
							0,
							false,
							array(
								'id'       => 'kennelflow-vet-emr-soap-add-pet',
								'required' => true,
							)
						);
						?>
					</p>
					<p>
						<label for="kennelflow-vet-new-soap-body"><?php esc_html_e( 'Note', 'kennelflow-vet' ); ?></label><br />
						<textarea class="large-text" rows="8" id="kennelflow-vet-new-soap-body" name="kennelflow_vet_new_soap_body" required></textarea>
					</p>
					<p>
						<label for="kennelflow-vet-new-soap-parent"><?php esc_html_e( 'Amend note ID (optional)', 'kennelflow-vet' ); ?></label><br />
						<input type="number" min="0" class="small-text" id="kennelflow-vet-new-soap-parent" name="kennelflow_vet_new_soap_parent" value="" />
					</p>
					<p>
						<label><input type="checkbox" name="kennelflow_vet_soap_add" value="1" checked />
							<?php esc_html_e( 'Save note', 'kennelflow-vet' ); ?></label>
					</p>
					<?php submit_button( __( 'Add SOAP note', 'kennelflow-vet' ) ); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Clinical appointments list / edit / add.
	 *
	 * @return void
	 */
	public static function render_clinical_page() {
		if ( ! KennelFlow_Vet_Admin_EMR::can_read_emr() ) {
			wp_die( esc_html__( 'You do not have permission to view EMR data.', 'kennelflow-vet' ) );
		}

		$can_edit = KennelFlow_Vet_Admin_EMR::can_edit_emr();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- List filters and edit routing (GET).
		$paged      = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$pet_filter = isset( $_GET['pet_id'] ) ? absint( $_GET['pet_id'] ) : 0;
		$action     = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		$edit_id    = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( 'edit' === $action && $edit_id > 0 && $can_edit ) {
			self::render_clinical_edit( $edit_id );
			return;
		}

		$data = KennelFlow_Vet_EMR_Clinical_Appointments::list_all(
			array(
				'per_page'    => self::PER_PAGE,
				'page'        => $paged,
				'pet_post_id' => $pet_filter,
			)
		);

		if ( is_wp_error( $data ) ) {
			wp_die( esc_html( $data->get_error_message() ) );
		}

		$rows        = $data['rows'];
		$total       = (int) $data['total'];
		$total_pages = (int) max( 1, ceil( $total / self::PER_PAGE ) );

		$statuses = KennelFlow_Vet_EMR_Clinical_Appointments::allowed_statuses();
		$labels   = array(
			'scheduled' => __( 'Scheduled', 'kennelflow-vet' ),
			'confirmed' => __( 'Confirmed', 'kennelflow-vet' ),
			'completed' => __( 'Completed', 'kennelflow-vet' ),
			'cancelled' => __( 'Cancelled', 'kennelflow-vet' ),
			'no_show'   => __( 'No show', 'kennelflow-vet' ),
		);

		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'EMR clinical appointments', 'kennelflow-vet' ); ?></h1>
			<?php self::maybe_updated_notice(); ?>
			<p class="description"><?php esc_html_e( 'Separate from boarding bookings.', 'kennelflow-vet' ); ?></p>

			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" style="margin: 1em 0;">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE_CLINICAL ); ?>" />
				<label for="kennelflow-vet-emr-clinical-pet-filter"><?php esc_html_e( 'Pet', 'kennelflow-vet' ); ?></label>
				<?php
				self::render_pet_dropdown(
					'pet_id',
					$pet_filter,
					true,
					array(
						'id' => 'kennelflow-vet-emr-clinical-pet-filter',
					)
				);
				?>
				<?php submit_button( __( 'Filter', 'kennelflow-vet' ), 'secondary', '', false ); ?>
			</form>

			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'ID', 'kennelflow-vet' ); ?></th>
						<th><?php esc_html_e( 'Pet', 'kennelflow-vet' ); ?></th>
						<th><?php esc_html_e( 'Start (UTC)', 'kennelflow-vet' ); ?></th>
						<th><?php esc_html_e( 'End (UTC)', 'kennelflow-vet' ); ?></th>
						<th><?php esc_html_e( 'Provider', 'kennelflow-vet' ); ?></th>
						<th><?php esc_html_e( 'Exam room', 'kennelflow-vet' ); ?></th>
						<th><?php esc_html_e( 'Status', 'kennelflow-vet' ); ?></th>
						<th><?php esc_html_e( 'Notes', 'kennelflow-vet' ); ?></th>
						<?php if ( $can_edit ) : ?>
							<th><?php esc_html_e( 'Actions', 'kennelflow-vet' ); ?></th>
						<?php endif; ?>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $rows ) ) : ?>
						<tr>
							<td colspan="<?php echo esc_attr( $can_edit ? '9' : '8' ); ?>"><?php esc_html_e( 'No clinical appointments found.', 'kennelflow-vet' ); ?></td>
						</tr>
					<?php else : ?>
						<?php
						foreach ( $rows as $row ) {
							$rid   = (int) $row['id'];
							$petid = (int) $row['pet_post_id'];
							$title = get_the_title( $petid );
							$plink = get_edit_post_link( $petid, 'raw' );
							$st    = (string) $row['status'];
							$stlab = isset( $labels[ $st ] ) ? $labels[ $st ] : $st;
							$pid   = KennelFlow_Vet_EMR_Clinical_Appointments::row_provider_user_id( $row );
							$eid   = KennelFlow_Vet_EMR_Clinical_Appointments::row_exam_room_id( $row );
							if ( $pid > 0 ) {
								$pu         = get_userdata( $pid );
								$prov_label = $pu ? $pu->display_name : '#' . $pid;
							} else {
								$prov_label = '—';
							}
							if ( $eid > 0 ) {
								$room_label = get_the_title( $eid );
								if ( '' === $room_label ) {
									$room_label = '#' . $eid;
								}
							} else {
								$room_label = '—';
							}
							?>
							<tr>
								<td><?php echo esc_html( (string) $rid ); ?></td>
								<td>
									<?php if ( $plink ) : ?>
										<a href="<?php echo esc_url( $plink ); ?>"><?php echo esc_html( $title ? $title : '#' . $petid ); ?></a>
									<?php else : ?>
										<?php echo esc_html( $title ? $title : '#' . $petid ); ?>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( (string) $row['start_gmt'] ); ?></td>
								<td><?php echo esc_html( (string) $row['end_gmt'] ); ?></td>
								<td><?php echo esc_html( $prov_label ); ?></td>
								<td><?php echo esc_html( $room_label ); ?></td>
								<td><?php echo esc_html( $stlab ); ?></td>
								<td><?php echo esc_html( (string) $row['notes'] ); ?></td>
								<?php if ( $can_edit ) : ?>
									<td>
										<?php
										$edit_url = add_query_arg(
											array(
												'page'   => self::PAGE_CLINICAL,
												'action' => 'edit',
												'id'     => $rid,
											),
											admin_url( 'admin.php' )
										);
										?>
										<a href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Edit', 'kennelflow-vet' ); ?></a>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE_CLINICAL ) ); ?>" style="display:inline;margin-left:8px;">
											<?php wp_nonce_field( 'kennelflow_vet_emr_standalone_clinical_save', 'kennelflow_vet_emr_clinical_nonce' ); ?>
											<input type="hidden" name="kennelflow_vet_emr_standalone_pet" value="<?php echo esc_attr( (string) $petid ); ?>" />
											<button type="submit" name="kennelflow_vet_clinical_delete" value="<?php echo esc_attr( (string) $rid ); ?>" class="button-link-delete kfv-admin-emr-confirm" data-kfv-confirm-key="deleteClinicalAppointment">
												<?php esc_html_e( 'Delete', 'kennelflow-vet' ); ?>
											</button>
										</form>
									</td>
								<?php endif; ?>
							</tr>
							<?php
						}
						?>
					<?php endif; ?>
				</tbody>
			</table>

			<?php
			if ( $total_pages > 1 ) {
				echo wp_kses_post(
					self::pagination_html(
						self::PAGE_CLINICAL,
						$paged,
						$total_pages,
						$pet_filter
					)
				);
			}
			?>

			<?php if ( $can_edit ) : ?>
				<h2><?php esc_html_e( 'Add clinical appointment', 'kennelflow-vet' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE_CLINICAL ) ); ?>">
					<?php wp_nonce_field( 'kennelflow_vet_emr_standalone_clinical_save', 'kennelflow_vet_emr_clinical_nonce' ); ?>
					<p>
						<label for="kennelflow-vet-emr-clinical-add-pet"><?php esc_html_e( 'Pet', 'kennelflow-vet' ); ?></label><br />
						<?php
						self::render_pet_dropdown(
							'kennelflow_vet_emr_standalone_pet',
							0,
							false,
							array(
								'id'       => 'kennelflow-vet-emr-clinical-add-pet',
								'required' => true,
							)
						);
						?>
					</p>
					<p>
						<label for="kennelflow-vet-new-clinical-start"><?php esc_html_e( 'Start (UTC)', 'kennelflow-vet' ); ?></label><br />
						<input type="text" class="regular-text" id="kennelflow-vet-new-clinical-start" name="kennelflow_vet_new_clinical_start" placeholder="YYYY-MM-DD HH:MM:SS" required />
					</p>
					<p>
						<label for="kennelflow-vet-new-clinical-end"><?php esc_html_e( 'End (UTC)', 'kennelflow-vet' ); ?></label><br />
						<input type="text" class="regular-text" id="kennelflow-vet-new-clinical-end" name="kennelflow_vet_new_clinical_end" placeholder="YYYY-MM-DD HH:MM:SS" required />
					</p>
					<p>
						<label for="kennelflow-vet-new-clinical-provider"><?php esc_html_e( 'Provider', 'kennelflow-vet' ); ?></label><br />
						<?php KennelFlow_Vet_Admin_EMR::render_clinical_provider_select( 'kennelflow_vet_new_clinical_provider', 0, 'kennelflow-vet-new-clinical-provider' ); ?>
					</p>
					<p>
						<label for="kennelflow-vet-new-clinical-exam-room"><?php esc_html_e( 'Exam room', 'kennelflow-vet' ); ?></label><br />
						<?php KennelFlow_Vet_Admin_EMR::render_clinical_exam_room_select( 'kennelflow_vet_new_clinical_exam_room', 0, 'kennelflow-vet-new-clinical-exam-room' ); ?>
					</p>
					<p>
						<label for="kennelflow-vet-new-clinical-status"><?php esc_html_e( 'Status', 'kennelflow-vet' ); ?></label><br />
						<select name="kennelflow_vet_new_clinical_status" id="kennelflow-vet-new-clinical-status">
							<?php
							foreach ( $statuses as $st ) {
								printf(
									'<option value="%s">%s</option>',
									esc_attr( $st ),
									esc_html( isset( $labels[ $st ] ) ? $labels[ $st ] : $st )
								);
							}
							?>
						</select>
					</p>
					<p>
						<label for="kennelflow-vet-new-clinical-notes"><?php esc_html_e( 'Notes', 'kennelflow-vet' ); ?></label><br />
						<textarea class="large-text" rows="3" id="kennelflow-vet-new-clinical-notes" name="kennelflow_vet_new_clinical_notes"></textarea>
					</p>
					<p>
						<label><input type="checkbox" name="kennelflow_vet_clinical_add" value="1" checked />
							<?php esc_html_e( 'Save appointment', 'kennelflow-vet' ); ?></label>
					</p>
					<?php submit_button( __( 'Add appointment', 'kennelflow-vet' ) ); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Single clinical appointment edit form.
	 *
	 * @param int $cid Row ID.
	 * @return void
	 */
	protected static function render_clinical_edit( $cid ) {
		$row = KennelFlow_Vet_EMR_Clinical_Appointments::get( $cid );
		if ( ! is_array( $row ) ) {
			wp_die( esc_html__( 'Record not found.', 'kennelflow-vet' ) );
		}

		$pet_id = (int) $row['pet_post_id'];
		if ( ! current_user_can( 'edit_post', $pet_id ) ) {
			wp_die( esc_html__( 'You cannot edit this pet.', 'kennelflow-vet' ) );
		}

		$rid      = (int) $row['id'];
		$statuses = KennelFlow_Vet_EMR_Clinical_Appointments::allowed_statuses();
		$labels   = array(
			'scheduled' => __( 'Scheduled', 'kennelflow-vet' ),
			'confirmed' => __( 'Confirmed', 'kennelflow-vet' ),
			'completed' => __( 'Completed', 'kennelflow-vet' ),
			'cancelled' => __( 'Cancelled', 'kennelflow-vet' ),
			'no_show'   => __( 'No show', 'kennelflow-vet' ),
		);

		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Edit clinical appointment', 'kennelflow-vet' ); ?></h1>
			<p>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE_CLINICAL ) ); ?>"><?php esc_html_e( '&larr; Back to list', 'kennelflow-vet' ); ?></a>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE_CLINICAL ) ); ?>">
				<?php wp_nonce_field( 'kennelflow_vet_emr_standalone_clinical_save', 'kennelflow_vet_emr_clinical_nonce' ); ?>
				<input type="hidden" name="kennelflow_vet_emr_standalone_pet" value="<?php echo esc_attr( (string) $pet_id ); ?>" />
				<input type="hidden" name="kennelflow_vet_clinical_update_id" value="<?php echo esc_attr( (string) $rid ); ?>" />
				<p>
					<label for="kennelflow-vet-clinical-edit-start"><?php esc_html_e( 'Start (UTC)', 'kennelflow-vet' ); ?></label><br />
					<input type="text" class="regular-text" id="kennelflow-vet-clinical-edit-start" name="kennelflow_vet_clinical_edit_start" value="<?php echo esc_attr( (string) $row['start_gmt'] ); ?>" />
				</p>
				<p>
					<label for="kennelflow-vet-clinical-edit-end"><?php esc_html_e( 'End (UTC)', 'kennelflow-vet' ); ?></label><br />
					<input type="text" class="regular-text" id="kennelflow-vet-clinical-edit-end" name="kennelflow_vet_clinical_edit_end" value="<?php echo esc_attr( (string) $row['end_gmt'] ); ?>" />
				</p>
				<p>
					<label for="kennelflow-vet-clinical-edit-provider"><?php esc_html_e( 'Provider', 'kennelflow-vet' ); ?></label><br />
					<?php
					KennelFlow_Vet_Admin_EMR::render_clinical_provider_select(
						'kennelflow_vet_clinical_edit_provider',
						KennelFlow_Vet_EMR_Clinical_Appointments::row_provider_user_id( $row ),
						'kennelflow-vet-clinical-edit-provider'
					);
					?>
				</p>
				<p>
					<label for="kennelflow-vet-clinical-edit-exam-room"><?php esc_html_e( 'Exam room', 'kennelflow-vet' ); ?></label><br />
					<?php
					KennelFlow_Vet_Admin_EMR::render_clinical_exam_room_select(
						'kennelflow_vet_clinical_edit_exam_room',
						KennelFlow_Vet_EMR_Clinical_Appointments::row_exam_room_id( $row ),
						'kennelflow-vet-clinical-edit-exam-room'
					);
					?>
				</p>
				<p>
					<label for="kennelflow-vet-clinical-edit-status"><?php esc_html_e( 'Status', 'kennelflow-vet' ); ?></label><br />
					<select name="kennelflow_vet_clinical_edit_status" id="kennelflow-vet-clinical-edit-status">
						<?php
						foreach ( $statuses as $st ) {
							printf(
								'<option value="%s" %s>%s</option>',
								esc_attr( $st ),
								selected( (string) $row['status'], $st, false ),
								esc_html( isset( $labels[ $st ] ) ? $labels[ $st ] : $st )
							);
						}
						?>
					</select>
				</p>
				<p>
					<label for="kennelflow-vet-clinical-edit-notes"><?php esc_html_e( 'Notes', 'kennelflow-vet' ); ?></label><br />
					<textarea class="large-text" rows="4" id="kennelflow-vet-clinical-edit-notes" name="kennelflow_vet_clinical_edit_notes"><?php echo esc_textarea( (string) $row['notes'] ); ?></textarea>
				</p>
				<?php submit_button( __( 'Save appointment', 'kennelflow-vet' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Print admin notice after redirect.
	 *
	 * @return void
	 */
	protected static function maybe_updated_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		if ( isset( $_GET['updated'] ) && '1' === $_GET['updated'] ) {
			printf(
				'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
				esc_html__( 'Saved.', 'kennelflow-vet' )
			);
		}
	}

	/**
	 * Import lab CSV / JSON into kennelflow_vet_emr_lab_results.
	 *
	 * @return void
	 */
	public static function render_lab_import_page() {
		if ( ! current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_EMR ) ) {
			wp_die( esc_html__( 'You do not have permission to import lab data.', 'kennelflow-vet' ) );
		}

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Lab results import', 'kennelflow-vet' ) . '</h1>';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- Display only.
		if ( isset( $_GET['lab_imported'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- GET display only.
			$n = absint( wp_unslash( $_GET['lab_imported'] ) );
			if ( $n > 0 ) {
				printf(
					'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
					esc_html(
						sprintf(
							/* translators: %d: number of rows imported */
							_n( '%d lab row imported.', '%d lab rows imported.', $n, 'kennelflow-vet' ),
							$n
						)
					)
				);
			}
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		if ( isset( $_GET['lab_err'] ) && '1' === $_GET['lab_err'] ) {
			$msg = get_transient( 'kennelflow_vet_lab_import_err_' . get_current_user_id() );
			delete_transient( 'kennelflow_vet_lab_import_err_' . get_current_user_id() );
			if ( is_string( $msg ) && '' !== $msg ) {
				printf(
					'<div class="notice notice-error is-dismissible"><p>%s</p></div>',
					esc_html( $msg )
				);
			}
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		if ( isset( $_GET['ltkf_mr_added'] ) && '1' === $_GET['ltkf_mr_added'] ) {
			printf(
				'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
				esc_html__( 'Medical record saved to the KennelFlow index (kf_medical_records).', 'kennelflow-vet' )
			);
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		if ( isset( $_GET['ltkf_mr_err'] ) && '1' === $_GET['ltkf_mr_err'] ) {
			$msg = get_transient( 'kennelflow_vet_kf_manual_err_' . get_current_user_id() );
			delete_transient( 'kennelflow_vet_kf_manual_err_' . get_current_user_id() );
			if ( is_string( $msg ) && '' !== $msg ) {
				printf(
					'<div class="notice notice-error is-dismissible"><p>%s</p></div>',
					esc_html( $msg )
				);
			}
		}

		echo '<p class="description">' . esc_html__( 'Paste CSV (header row required) or JSON. Generic CSV headers are normalized to lowercase; supported analyte columns include analyte_name, test_name, name, result, value, unit, reference, flag, collected_gmt, pet_post_id.', 'kennelflow-vet' ) . '</p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE_LAB ) ) . '">';
		wp_nonce_field( 'kennelflow_vet_emr_lab_import_save', 'kennelflow_vet_emr_lab_nonce' );
		echo '<p><label for="kennelflow-vet-lab-pet">' . esc_html__( 'Pet', 'kennelflow-vet' ) . '</label><br />';
		self::render_pet_dropdown(
			'kennelflow_vet_lab_pet',
			0,
			false,
			array(
				'id'       => 'kennelflow-vet-lab-pet',
				'required' => true,
			)
		);
		echo '</p>';

		echo '<p><label for="kennelflow-vet-lab-format">' . esc_html__( 'Format', 'kennelflow-vet' ) . '</label><br />';
		echo '<select name="kennelflow_vet_lab_format" id="kennelflow-vet-lab-format">';
		printf( '<option value="generic_csv">%s</option>', esc_html__( 'Generic CSV', 'kennelflow-vet' ) );
		printf( '<option value="generic_json">%s</option>', esc_html__( 'Generic JSON', 'kennelflow-vet' ) );
		echo '</select></p>';

		echo '<p><label for="kennelflow-vet-lab-payload">' . esc_html__( 'Data', 'kennelflow-vet' ) . '</label><br />';
		echo '<textarea name="kennelflow_vet_lab_payload" id="kennelflow-vet-lab-payload" class="large-text" rows="18" cols="80" required></textarea></p>';

		submit_button( __( 'Import', 'kennelflow-vet' ) );
		echo '</form>';

		echo '<hr />';
		echo '<h2>' . esc_html__( 'Add medical record (KennelFlow index)', 'kennelflow-vet' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Adds one row to kf_medical_records for CRM and portal indexing. Use for vaccines and other observations with an optional expiration date.', 'kennelflow-vet' ) . '</p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE_LAB ) ) . '" class="kennelflow-vet-kf-manual-medical">';
		wp_nonce_field( 'kennelflow_vet_kf_manual_medical_save', 'kennelflow_vet_kf_manual_nonce' );
		echo '<p><label for="kennelflow-vet-kf-manual-pet">' . esc_html__( 'Pet', 'kennelflow-vet' ) . '</label><br />';
		self::render_pet_dropdown(
			'kennelflow_vet_kf_manual_pet',
			0,
			false,
			array(
				'id'       => 'kennelflow-vet-kf-manual-pet',
				'required' => true,
			)
		);
		echo '</p>';

		echo '<p><label for="kennelflow-vet-kf-analyte">' . esc_html__( 'Analyte / vaccine name', 'kennelflow-vet' ) . '</label><br />';
		echo '<input type="text" class="regular-text" name="kennelflow_vet_kf_analyte" id="kennelflow-vet-kf-analyte" required /></p>';

		echo '<p><label for="kennelflow-vet-kf-value">' . esc_html__( 'Value (optional)', 'kennelflow-vet' ) . '</label><br />';
		echo '<input type="text" class="regular-text" name="kennelflow_vet_kf_value" id="kennelflow-vet-kf-value" /></p>';

		echo '<p><label for="kennelflow-vet-kf-expiration">' . esc_html__( 'Expiration date (optional)', 'kennelflow-vet' ) . '</label><br />';
		echo '<input type="date" name="kennelflow_vet_kf_expiration_date" id="kennelflow-vet-kf-expiration" />';
		echo '<span class="description"> ' . esc_html__( 'Stored as end of day in the site timezone, saved in GMT.', 'kennelflow-vet' ) . '</span></p>';

		submit_button( __( 'Add medical record', 'kennelflow-vet' ) );
		echo '</form>';
		echo '</div>';
	}

	/**
	 * Aggregated patient timeline (bookings, EMR, grooming).
	 *
	 * @return void
	 */
	public static function render_patient_history_page() {
		if ( ! current_user_can( KennelFlow_Vet_Capabilities::CAP_READ_EMR ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view patient history.', 'kennelflow-vet' ) );
		}

		self::maybe_updated_notice();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET filter.
		$pet_id = isset( $_GET['pet_id'] ) ? absint( wp_unslash( $_GET['pet_id'] ) ) : 0;

		$type_labels = array(
			'booking'     => __( 'Booking', 'kennelflow-vet' ),
			'vaccination' => __( 'Vaccination', 'kennelflow-vet' ),
			'encounter'   => __( 'Encounter (SOAP)', 'kennelflow-vet' ),
			'soap_legacy' => __( 'Legacy SOAP', 'kennelflow-vet' ),
			'clinical'    => __( 'Clinical appointment', 'kennelflow-vet' ),
			'lab_result'  => __( 'Lab result', 'kennelflow-vet' ),
			'grooming'    => __( 'Grooming', 'kennelflow-vet' ),
		);

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Patient history', 'kennelflow-vet' ) . '</h1>';
		echo '<p class="description">' . esc_html__( 'Single timeline of boarding/clinic bookings, vaccinations, structured encounters, legacy SOAP notes, clinical appointments, lab results, and grooming.', 'kennelflow-vet' ) . '</p>';

		echo '<form method="get">';
		echo '<input type="hidden" name="post_type" value="' . esc_attr( KennelFlow_Vet_Pet_Types::primary_pet_post_type() ) . '" />';
		echo '<input type="hidden" name="page" value="' . esc_attr( self::PAGE_HISTORY ) . '" />';
		echo '<p>';
		self::render_pet_dropdown( 'pet_id', $pet_id, false, array( 'id' => 'kennelflow-vet-ph-pet' ) );
		submit_button( __( 'Load timeline', 'kennelflow-vet' ), 'secondary', '', false );
		echo '</p></form>';

		if ( $pet_id > 0 ) {
			$events = KennelFlow_Vet_EMR_Patient_Timeline::get_events( $pet_id );
			if ( is_wp_error( $events ) ) {
				printf( '<p class="notice notice-error">%s</p>', esc_html( $events->get_error_message() ) );
			} else {
				echo '<h2>' . esc_html( get_the_title( $pet_id ) ) . '</h2>';
				echo '<table class="widefat striped"><thead><tr>';
				echo '<th>' . esc_html__( 'When (UTC)', 'kennelflow-vet' ) . '</th>';
				echo '<th>' . esc_html__( 'Category', 'kennelflow-vet' ) . '</th>';
				echo '<th>' . esc_html__( 'Summary', 'kennelflow-vet' ) . '</th>';
				echo '<th>' . esc_html__( 'Detail', 'kennelflow-vet' ) . '</th>';
				echo '</tr></thead><tbody>';
				if ( empty( $events ) ) {
					echo '<tr><td colspan="4">' . esc_html__( 'No records found.', 'kennelflow-vet' ) . '</td></tr>';
				}
				foreach ( $events as $ev ) {
					$tk  = isset( $ev['type'] ) ? (string) $ev['type'] : '';
					$lab = isset( $type_labels[ $tk ] ) ? $type_labels[ $tk ] : $tk;
					echo '<tr>';
					echo '<td>' . esc_html( (string) $ev['sort_gmt'] ) . '</td>';
					echo '<td>' . esc_html( $lab ) . '</td>';
					echo '<td>' . esc_html( (string) $ev['label'] ) . '</td>';
					echo '<td>' . esc_html( (string) $ev['detail'] ) . '</td>';
					echo '</tr>';
				}
				echo '</tbody></table>';
				$edit = get_edit_post_link( $pet_id, 'url' );
				if ( $edit ) {
					printf(
						'<p><a href="%s">%s</a></p>',
						esc_url( $edit ),
						esc_html__( 'Edit pet record', 'kennelflow-vet' )
					);
				}
			}
		}

		echo '</div>';
	}

	/**
	 * Pagination markup.
	 *
	 * @param string $page_slug Page query arg.
	 * @param int    $paged     Current page.
	 * @param int    $total_pages Total pages.
	 * @param int    $pet_filter  Pet filter (0 = all).
	 * @return string
	 */
	protected static function pagination_html( $page_slug, $paged, $total_pages, $pet_filter ) {
		if ( $total_pages < 2 ) {
			return '';
		}

		$base_args = array(
			'page'  => $page_slug,
			'paged' => '%#%',
		);
		if ( $pet_filter > 0 ) {
			$base_args['pet_id'] = $pet_filter;
		}

		$args = array(
			'base'      => add_query_arg( $base_args, admin_url( 'admin.php' ) ),
			'format'    => '',
			'current'   => $paged,
			'total'     => $total_pages,
			'prev_text' => '&laquo;',
			'next_text' => '&raquo;',
		);

		$links = paginate_links( $args );
		return $links ? '<div class="tablenav"><div class="tablenav-pages">' . $links . '</div></div>' : '';
	}

	/**
	 * Searchable pet field (REST + jQuery UI autocomplete; no fixed cap).
	 *
	 * @param string $name        Input name for the hidden pet post ID.
	 * @param int    $selected_id Selected pet ID (0 = none / all when $allow_all).
	 * @param bool   $allow_all   Filter mode: 0 in hidden means all pets.
	 * @param array  $extra       Keys: id (base for field id), required (bool).
	 * @return void
	 */
	protected static function render_pet_dropdown( $name, $selected_id, $allow_all, $extra = array() ) {
		$selected_id = absint( $selected_id );
		$id_base     = isset( $extra['id'] ) && '' !== $extra['id'] ? $extra['id'] : 'kennelflow-vet-emr-pet-' . wp_unique_id();

		$selected_title = '';
		if ( $selected_id > 0 ) {
			$selected_title = get_the_title( $selected_id );
			if ( '' === $selected_title ) {
				$selected_title = '#' . $selected_id;
			}
		}

		if ( $allow_all ) {
			$hidden_val = $selected_id > 0 ? (string) $selected_id : '0';
		} else {
			$hidden_val = $selected_id > 0 ? (string) $selected_id : '';
		}

		$required = ! empty( $extra['required'] ) ? '1' : '0';

		?>
		<div class="kennelflow-vet-emr-pet-picker" data-allow-all="<?php echo esc_attr( $allow_all ? '1' : '0' ); ?>" data-required="<?php echo esc_attr( $required ); ?>">
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>" class="kennelflow-vet-emr-pet-id" value="<?php echo esc_attr( $hidden_val ); ?>" />
			<input
				type="search"
				class="regular-text kennelflow-vet-emr-pet-search"
				id="<?php echo esc_attr( $id_base ); ?>"
				value="<?php echo esc_attr( $selected_title ); ?>"
				placeholder="<?php esc_attr_e( 'Type at least 2 letters to search pets…', 'kennelflow-vet' ); ?>"
				autocomplete="off"
				<?php
				if ( '1' === $required ) {
					echo 'aria-required="true" ';
				}
				?>
			/>
			<?php if ( $allow_all ) : ?>
				<p class="description">
					<a href="#" class="kennelflow-vet-emr-pet-clear"><?php esc_html_e( 'Clear filter (show all pets)', 'kennelflow-vet' ); ?></a>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}
}
