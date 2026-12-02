<?php
/**
 * Pet edit screen: EMR meta boxes (vaccinations, SOAP, clinical appointments).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Admin_EMR
 */
class KennelFlow_Vet_Admin_EMR {

	/**
	 * Whether the shared EMR save nonce was printed (one per screen).
	 *
	 * @var bool
	 */
	private static $kfvet_emr_nonce_printed = false;

	/**
	 * Output the EMR save nonce once (pet edit form).
	 *
	 * @return void
	 */
	public static function maybe_render_emr_nonce_field() {
		if ( self::$kfvet_emr_nonce_printed ) {
			return;
		}
		self::$kfvet_emr_nonce_printed = true;
		wp_nonce_field( 'kfvet_save_emr_pet', 'kfvet_emr_nonce', false );
	}

	/**
	 * Register meta boxes on pet.
	 *
	 * @return void
	 */
	public static function register_meta_boxes() {
		$pet_types = KennelFlow_Vet_Pet_Types::emr_pet_post_types();
		foreach ( $pet_types as $pet_type ) {
			if ( ! post_type_exists( $pet_type ) ) {
				continue;
			}
			add_meta_box(
				'kfvet_emr_vaccinations',
				__( 'Vaccinations (EMR)', 'kennelflow-vet' ),
				array( __CLASS__, 'render_vaccinations_box' ),
				$pet_type,
				'normal',
				'high'
			);

			add_meta_box(
				'kfvet_emr_encounters',
				__( 'Clinical encounters (structured SOAP)', 'kennelflow-vet' ),
				array( __CLASS__, 'render_encounters_box' ),
				$pet_type,
				'normal',
				'high'
			);

			add_meta_box(
				'kfvet_emr_grooming',
				__( 'Grooming log', 'kennelflow-vet' ),
				array( __CLASS__, 'render_grooming_box' ),
				$pet_type,
				'normal',
				'high'
			);

			add_meta_box(
				'kfvet_emr_soap',
				__( 'Legacy SOAP notes (free text)', 'kennelflow-vet' ),
				array( __CLASS__, 'render_soap_box' ),
				$pet_type,
				'normal',
				'high'
			);

			add_meta_box(
				'kfvet_emr_clinical',
				__( 'Clinical appointments (EMR)', 'kennelflow-vet' ),
				array( __CLASS__, 'render_clinical_box' ),
				$pet_type,
				'normal',
				'high'
			);
		}
	}

	/**
	 * Strip EMR query args after save redirect.
	 *
	 * @param string $location Redirect URL.
	 * @param int    $post_id  Post ID.
	 * @return string
	 */
	public static function redirect_strip_emr_args( $location, $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id < 1 || ! KennelFlow_Vet_Pet_Types::is_emr_pet_post_id( $post_id ) ) {
			return $location;
		}
		return remove_query_arg(
			array(
				'kfvet_edit_vaccination',
				'kfvet_edit_clinical',
				'kfvet_edit_encounter',
			),
			$location
		);
	}

	/**
	 * Save EMR from pet screen (nonce verified inside).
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
		if ( ! KennelFlow_Vet_Pet_Types::is_emr_pet_post( $post ) ) {
			return;
		}

		if ( ! isset( $_POST['kfvet_emr_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kfvet_emr_nonce'] ) ), 'kfvet_save_emr_pet' ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		self::save_vaccinations( $post_id );
		self::save_encounters( $post_id );
		self::save_grooming( $post_id );
		self::save_soap( $post_id );
		self::save_clinical( $post_id );
	}

	/**
	 * Whether the current user may read EMR records.
	 *
	 * @return bool
	 */
	public static function can_read_emr() {
		return current_user_can( KennelFlow_Vet_Capabilities::CAP_READ_EMR )
			|| current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_EMR )
			|| current_user_can( 'manage_options' );
	}

	/**
	 * Whether the current user may edit EMR records.
	 *
	 * @return bool
	 */
	public static function can_edit_emr() {
		return current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_EMR )
			|| current_user_can( 'manage_options' );
	}

	/**
	 * Whether the current user may read SOAP notes.
	 *
	 * @return bool
	 */
	public static function can_read_soap() {
		return current_user_can( KennelFlow_Vet_Capabilities::CAP_READ_SOAP )
			|| current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_SOAP )
			|| current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_EMR )
			|| current_user_can( 'manage_options' );
	}

	/**
	 * Whether the current user may add or edit SOAP notes.
	 *
	 * @return bool
	 */
	public static function can_edit_soap() {
		return current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_SOAP )
			|| current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_EMR )
			|| current_user_can( 'manage_options' );
	}

	/**
	 * Whether the current user may view the grooming visit log (Grooming Notes).
	 *
	 * @return bool
	 */
	public static function can_read_grooming_log() {
		if ( self::can_read_emr() ) {
			return true;
		}
		return current_user_can( KennelFlow_Vet_Capabilities::CAP_GROOMING_NOTES_READ )
			|| current_user_can( 'manage_options' );
	}

	/**
	 * Whether the current user may add grooming visit log entries.
	 *
	 * @return bool
	 */
	public static function can_edit_grooming_log() {
		if ( self::can_edit_emr() ) {
			return true;
		}
		return current_user_can( KennelFlow_Vet_Capabilities::CAP_GROOMING_NOTES_EDIT )
			|| current_user_can( 'manage_options' );
	}

	/**
	 * Vaccinations meta box.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function render_vaccinations_box( $post ) {
		if ( ! $post instanceof WP_Post || $post->ID < 1 ) {
			echo '<p>' . esc_html__( 'Save the pet to manage vaccinations.', 'kennelflow-vet' ) . '</p>';
			return;
		}

		self::maybe_render_emr_nonce_field();

		if ( ! self::can_read_emr() ) {
			echo '<p>' . esc_html__( 'You do not have permission to view EMR data.', 'kennelflow-vet' ) . '</p>';
			return;
		}

		$rows = KennelFlow_Vet_EMR_Vaccinations::get_for_pet( $post->ID );
		if ( is_wp_error( $rows ) ) {
			printf( '<p class="notice notice-error">%s</p>', esc_html( $rows->get_error_message() ) );
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only UI mode (GET); save is nonced.
		$edit_id = isset( $_GET['kfvet_edit_vaccination'] ) ? absint( wp_unslash( $_GET['kfvet_edit_vaccination'] ) ) : 0;
		$can     = self::can_edit_emr();

		echo '<p class="description">' . esc_html__( 'Stored in the EMR vaccinations table; changes are audited.', 'kennelflow-vet' ) . '</p>';

		echo '<table class="widefat striped"><thead><tr>';
		echo '<th>' . esc_html__( 'Vaccine', 'kennelflow-vet' ) . '</th>';
		echo '<th>' . esc_html__( 'Administered (UTC)', 'kennelflow-vet' ) . '</th>';
		echo '<th>' . esc_html__( 'Expires (UTC)', 'kennelflow-vet' ) . '</th>';
		echo '<th>' . esc_html__( 'Lot #', 'kennelflow-vet' ) . '</th>';
		if ( $can ) {
			echo '<th>' . esc_html__( 'Actions', 'kennelflow-vet' ) . '</th>';
		}
		echo '</tr></thead><tbody>';

		if ( empty( $rows ) ) {
			echo '<tr><td colspan="' . esc_attr( (string) ( $can ? 5 : 4 ) ) . '">' . esc_html__( 'No vaccination records yet.', 'kennelflow-vet' ) . '</td></tr>';
		}

		foreach ( $rows as $row ) {
			$rid = (int) $row['id'];
			if ( $can && $edit_id === $rid ) {
				echo '<tr>';
				echo '<td><input type="text" class="regular-text" name="kfvet_vacc_edit_name" value="' . esc_attr( (string) $row['vaccine_name'] ) . '" required /></td>';
				echo '<td><input type="text" class="regular-text" name="kfvet_vacc_edit_administered" value="' . esc_attr( (string) $row['administered_gmt'] ) . '" placeholder="YYYY-MM-DD HH:MM:SS" /></td>';
				echo '<td><input type="text" class="regular-text" name="kfvet_vacc_edit_expires" value="' . esc_attr( (string) $row['expires_gmt'] ) . '" placeholder="' . esc_attr__( 'Optional', 'kennelflow-vet' ) . '" /></td>';
				echo '<td><input type="text" class="regular-text" name="kfvet_vacc_edit_lot" value="' . esc_attr( (string) $row['lot_number'] ) . '" /></td>';
				echo '<td><input type="hidden" name="kfvet_vaccination_update_id" value="' . esc_attr( (string) $rid ) . '" />';
				echo esc_html__( 'Save the pet to apply.', 'kennelflow-vet' ) . '</td>';
				echo '</tr>';
			} else {
				echo '<tr>';
				echo '<td>' . esc_html( (string) $row['vaccine_name'] ) . '</td>';
				echo '<td>' . esc_html( (string) $row['administered_gmt'] ) . '</td>';
				echo '<td>' . esc_html( (string) $row['expires_gmt'] ) . '</td>';
				echo '<td>' . esc_html( (string) $row['lot_number'] ) . '</td>';
				if ( $can ) {
					$edit_url = add_query_arg(
						'kfvet_edit_vaccination',
						$rid,
						get_edit_post_link( $post->ID, 'url' )
					);
					echo '<td><a href="' . esc_url( $edit_url ) . '">' . esc_html__( 'Edit', 'kennelflow-vet' ) . '</a></td>';
				}
				echo '</tr>';
			}
		}
		echo '</tbody></table>';

		if ( ! $can ) {
			return;
		}

		echo '<h4>' . esc_html__( 'Add vaccination', 'kennelflow-vet' ) . '</h4>';
		echo '<p>';
		echo '<label for="kfvet_new_vacc_name">' . esc_html__( 'Vaccine name', 'kennelflow-vet' ) . '</label><br />';
		echo '<input type="text" class="regular-text" id="kfvet_new_vacc_name" name="kfvet_new_vacc_name" value="" /></p>';
		echo '<p>';
		echo '<label for="kfvet_new_vacc_admin">' . esc_html__( 'Administered (UTC)', 'kennelflow-vet' ) . '</label><br />';
		echo '<input type="text" class="regular-text" id="kfvet_new_vacc_admin" name="kfvet_new_vacc_admin" value="" placeholder="YYYY-MM-DD HH:MM:SS" /></p>';
		echo '<p>';
		echo '<label for="kfvet_new_vacc_exp">' . esc_html__( 'Expires (UTC)', 'kennelflow-vet' ) . '</label><br />';
		echo '<input type="text" class="regular-text" id="kfvet_new_vacc_exp" name="kfvet_new_vacc_exp" value="" /></p>';
		echo '<p>';
		echo '<label for="kfvet_new_vacc_lot">' . esc_html__( 'Lot number', 'kennelflow-vet' ) . '</label><br />';
		echo '<input type="text" class="regular-text" id="kfvet_new_vacc_lot" name="kfvet_new_vacc_lot" value="" /></p>';
		echo '<p><label><input type="checkbox" name="kfvet_vaccination_add" value="1" /> ';
		echo esc_html__( 'Add this vaccination when saving', 'kennelflow-vet' ) . '</label></p>';
	}

	/**
	 * Save vaccinations from POST (pet screen or EMR admin list).
	 *
	 * @param int $post_id Pet post ID.
	 * @return void
	 */
	public static function save_vaccinations( $post_id ) {
		if ( ! self::can_edit_emr() || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in save_post().

		if ( isset( $_POST['kfvet_vaccination_update_id'] ) ) {
			$vid = absint( wp_unslash( $_POST['kfvet_vaccination_update_id'] ) );
			if ( $vid > 0 ) {
				$row = KennelFlow_Vet_EMR_Vaccinations::get( $vid );
				if ( is_array( $row ) && (int) $row['pet_post_id'] === (int) $post_id ) {
					$name = isset( $_POST['kfvet_vacc_edit_name'] ) ? sanitize_text_field( wp_unslash( $_POST['kfvet_vacc_edit_name'] ) ) : '';
					$args = array();
					if ( '' !== $name ) {
						$args['vaccine_name'] = $name;
					}
					if ( isset( $_POST['kfvet_vacc_edit_administered'] ) ) {
						$args['administered_gmt'] = sanitize_text_field( wp_unslash( $_POST['kfvet_vacc_edit_administered'] ) );
					}
					if ( isset( $_POST['kfvet_vacc_edit_expires'] ) ) {
						$expires_raw         = sanitize_text_field( wp_unslash( $_POST['kfvet_vacc_edit_expires'] ) );
						$args['expires_gmt'] = '' !== $expires_raw ? $expires_raw : null;
					}
					if ( isset( $_POST['kfvet_vacc_edit_lot'] ) ) {
						$args['lot_number'] = sanitize_text_field( wp_unslash( $_POST['kfvet_vacc_edit_lot'] ) );
					}
					KennelFlow_Vet_EMR_Vaccinations::update( $vid, $args );
				}
			}
		}

		$vacc_add = isset( $_POST['kennelflow_vet_vaccination_add'] ) ? sanitize_text_field( wp_unslash( $_POST['kennelflow_vet_vaccination_add'] ) ) : '';
		if ( '1' === $vacc_add ) {
			$name = isset( $_POST['kennelflow_vet_new_vacc_name'] ) ? sanitize_text_field( wp_unslash( $_POST['kennelflow_vet_new_vacc_name'] ) ) : '';
			if ( '' !== $name ) {
				$args = array(
					'pet_post_id'  => $post_id,
					'vaccine_name' => $name,
				);
				if ( ! empty( $_POST['kfvet_new_vacc_admin'] ) ) {
					$args['administered_gmt'] = sanitize_text_field( wp_unslash( $_POST['kfvet_new_vacc_admin'] ) );
				} else {
					$args['administered_gmt'] = current_time( 'mysql', true );
				}
				if ( isset( $_POST['kfvet_new_vacc_exp'] ) ) {
					$ex = sanitize_text_field( wp_unslash( $_POST['kfvet_new_vacc_exp'] ) );
					if ( '' !== $ex ) {
						$args['expires_gmt'] = $ex;
					}
				}
				if ( ! empty( $_POST['kfvet_new_vacc_lot'] ) ) {
					$args['lot_number'] = sanitize_text_field( wp_unslash( $_POST['kfvet_new_vacc_lot'] ) );
				}
				KennelFlow_Vet_EMR_Vaccinations::insert( $args );
			}
		}

		KennelFlow_Vet_Cache::bump_emr_cache();

		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Clinical encounters (structured SOAP) meta box.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function render_encounters_box( $post ) {
		if ( ! $post instanceof WP_Post || $post->ID < 1 ) {
			echo '<p>' . esc_html__( 'Save the pet to manage encounters.', 'kennelflow-vet' ) . '</p>';
			return;
		}
		if ( ! self::can_read_soap() ) {
			echo '<p>' . esc_html__( 'You do not have permission to view encounters.', 'kennelflow-vet' ) . '</p>';
			return;
		}

		$rows = KennelFlow_Vet_EMR_Encounters::get_for_pet( $post->ID );
		if ( is_wp_error( $rows ) ) {
			printf( '<p class="notice notice-error">%s</p>', esc_html( $rows->get_error_message() ) );
			return;
		}

		$can_edit = self::can_edit_soap();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only GET.
		$edit_id = isset( $_GET['kfvet_edit_encounter'] ) ? absint( wp_unslash( $_GET['kfvet_edit_encounter'] ) ) : 0;

		echo '<p class="description">' . esc_html__( 'Draft encounters can be edited; finalized encounters are locked for historical integrity.', 'kennelflow-vet' ) . '</p>';

		echo '<table class="widefat striped"><thead><tr>';
		echo '<th>' . esc_html__( 'Encounter (UTC)', 'kennelflow-vet' ) . '</th>';
		echo '<th>' . esc_html__( 'Status', 'kennelflow-vet' ) . '</th>';
		echo '<th>' . esc_html__( 'Preview', 'kennelflow-vet' ) . '</th>';
		if ( $can_edit ) {
			echo '<th>' . esc_html__( 'Actions', 'kennelflow-vet' ) . '</th>';
		}
		echo '</tr></thead><tbody>';

		if ( empty( $rows ) ) {
			echo '<tr><td colspan="' . esc_attr( (string) ( $can_edit ? 4 : 3 ) ) . '">' . esc_html__( 'No encounters yet.', 'kennelflow-vet' ) . '</td></tr>';
		}

		foreach ( $rows as $row ) {
			$rid    = (int) $row['id'];
			$status = (string) $row['status'];
			$prev   = wp_strip_all_tags( (string) $row['subjective'] );
			if ( strlen( $prev ) > 80 ) {
				$prev = substr( $prev, 0, 77 ) . '…';
			}
			if ( '' === $prev ) {
				$prev = '—';
			}

			if ( $can_edit && KennelFlow_Vet_EMR_Encounters::STATUS_DRAFT === $status && $edit_id === $rid ) {
				echo '<tr><td colspan="4">';
				echo '<input type="hidden" name="kfvet_encounter_update_id" value="' . esc_attr( (string) $rid ) . '" />';
				echo '<p><label>' . esc_html__( 'Encounter time (UTC)', 'kennelflow-vet' ) . '</label><br />';
				echo '<input type="text" class="regular-text" name="kfvet_encounter_edit_gmt" value="' . esc_attr( (string) $row['encounter_gmt'] ) . '" placeholder="YYYY-MM-DD HH:MM:SS" /></p>';
				echo '<p><label>' . esc_html__( 'Subjective', 'kennelflow-vet' ) . '</label><br /><textarea id="kfvet-encounter-edit-subjective" name="kfvet_encounter_edit_subjective" class="large-text" rows="3">' . esc_textarea( (string) $row['subjective'] ) . '</textarea></p>';
				echo '<p><label>' . esc_html__( 'Objective', 'kennelflow-vet' ) . '</label><br /><textarea id="kfvet-encounter-edit-objective" name="kfvet_encounter_edit_objective" class="large-text" rows="3">' . esc_textarea( (string) $row['objective'] ) . '</textarea></p>';
				echo '<p><label>' . esc_html__( 'Assessment', 'kennelflow-vet' ) . '</label><br /><textarea id="kfvet-encounter-edit-assessment" name="kfvet_encounter_edit_assessment" class="large-text" rows="3">' . esc_textarea( (string) $row['assessment'] ) . '</textarea></p>';
				echo '<p><label>' . esc_html__( 'Plan', 'kennelflow-vet' ) . '</label><br /><textarea id="kfvet-encounter-edit-plan" name="kfvet_encounter_edit_plan" class="large-text" rows="3">' . esc_textarea( (string) $row['plan'] ) . '</textarea></p>';
				echo '<p>' . esc_html__( 'Save the pet to apply changes, or use the buttons below after saving.', 'kennelflow-vet' ) . '</p>';
				echo '</td></tr>';
				continue;
			}

			echo '<tr>';
			echo '<td>' . esc_html( (string) $row['encounter_gmt'] ) . '</td>';
			echo '<td>' . esc_html( $status ) . '</td>';
			echo '<td>' . esc_html( $prev ) . '</td>';
			if ( $can_edit ) {
				echo '<td>';
				if ( KennelFlow_Vet_EMR_Encounters::STATUS_DRAFT === $status ) {
					$edit_url = add_query_arg(
						'kfvet_edit_encounter',
						$rid,
						get_edit_post_link( $post->ID, 'url' )
					);
					echo '<a href="' . esc_url( $edit_url ) . '">' . esc_html__( 'Edit draft', 'kennelflow-vet' ) . '</a> ';
					echo '<button type="submit" name="kennelflow_vet_encounter_finalize" value="' . esc_attr( (string) $rid ) . '" class="button button-small">' . esc_html__( 'Finalize', 'kennelflow-vet' ) . '</button> ';
					echo '<button type="submit" name="kennelflow_vet_encounter_delete" value="' . esc_attr( (string) $rid ) . '" class="button button-small kfv-admin-emr-confirm" data-kfv-confirm-key="deleteEncounterDraft">' . esc_html__( 'Delete draft', 'kennelflow-vet' ) . '</button>';
				} else {
					$fin = isset( $row['finalized_gmt'] ) ? (string) $row['finalized_gmt'] : '';
					echo esc_html(
						$fin ? sprintf(
						/* translators: %s: UTC datetime */
							__( 'Finalized %s UTC', 'kennelflow-vet' ),
							$fin
						) : __( 'Finalized', 'kennelflow-vet' )
					);
				}
				echo '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';

		if ( ! $can_edit ) {
			return;
		}

		echo '<h4>' . esc_html__( 'Add SOAP note', 'kennelflow-vet' ) . '</h4>';
		echo '<div id="kfvet-ai-dictation-root" class="kfvet-ai-dictation-root" aria-live="polite"></div>';
		echo '<p><label>' . esc_html__( 'Encounter time (UTC)', 'kennelflow-vet' ) . '</label><br />';
		echo '<input type="text" class="regular-text" name="kfvet_encounter_new_gmt" value="" placeholder="YYYY-MM-DD HH:MM:SS" /></p>';
		echo '<p><label>' . esc_html__( 'Subjective', 'kennelflow-vet' ) . '</label><br /><textarea id="kfvet-encounter-new-subjective" name="kfvet_encounter_new_subjective" class="large-text" rows="2"></textarea></p>';
		echo '<p><label>' . esc_html__( 'Objective', 'kennelflow-vet' ) . '</label><br /><textarea id="kfvet-encounter-new-objective" name="kfvet_encounter_new_objective" class="large-text" rows="2"></textarea></p>';
		echo '<p><label>' . esc_html__( 'Assessment', 'kennelflow-vet' ) . '</label><br /><textarea id="kfvet-encounter-new-assessment" name="kfvet_encounter_new_assessment" class="large-text" rows="2"></textarea></p>';
		echo '<p><label>' . esc_html__( 'Plan', 'kennelflow-vet' ) . '</label><br /><textarea id="kfvet-encounter-new-plan" name="kfvet_encounter_new_plan" class="large-text" rows="2"></textarea></p>';
		echo '<p><label><input type="checkbox" name="kfvet_encounter_add" value="1" /> ';
		echo esc_html__( 'Save new draft encounter when saving the pet', 'kennelflow-vet' ) . '</label></p>';
	}

	/**
	 * Grooming log meta box.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function render_grooming_box( $post ) {
		if ( ! $post instanceof WP_Post || $post->ID < 1 ) {
			echo '<p>' . esc_html__( 'Save the pet to manage grooming notes.', 'kennelflow-vet' ) . '</p>';
			return;
		}
		if ( ! self::can_read_grooming_log() ) {
			echo '<p>' . esc_html__( 'You do not have permission to view grooming records.', 'kennelflow-vet' ) . '</p>';
			return;
		}

		$rows = KennelFlow_Vet_EMR_Grooming::get_for_pet( $post->ID );
		if ( is_wp_error( $rows ) ) {
			printf( '<p class="notice notice-error">%s</p>', esc_html( $rows->get_error_message() ) );
			return;
		}

		$can = self::can_edit_grooming_log();

		echo '<table class="widefat striped"><thead><tr>';
		echo '<th>' . esc_html__( 'Performed (UTC)', 'kennelflow-vet' ) . '</th>';
		echo '<th>' . esc_html__( 'Notes', 'kennelflow-vet' ) . '</th>';
		echo '</tr></thead><tbody>';
		if ( empty( $rows ) ) {
			echo '<tr><td colspan="2">' . esc_html__( 'No grooming visits logged.', 'kennelflow-vet' ) . '</td></tr>';
		}
		foreach ( $rows as $row ) {
			echo '<tr>';
			echo '<td>' . esc_html( (string) $row['performed_gmt'] ) . '</td>';
			echo '<td>' . wp_kses_post( wpautop( (string) $row['notes'] ) ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';

		if ( ! $can ) {
			return;
		}

		echo '<h4>' . esc_html__( 'Log grooming visit', 'kennelflow-vet' ) . '</h4>';
		echo '<p><label>' . esc_html__( 'Performed (UTC)', 'kennelflow-vet' ) . '</label><br />';
		echo '<input type="text" class="regular-text" name="kfvet_grooming_performed_gmt" value="" placeholder="YYYY-MM-DD HH:MM:SS" /></p>';
		echo '<p><label>' . esc_html__( 'Notes', 'kennelflow-vet' ) . '</label><br /><textarea name="kfvet_grooming_notes" class="large-text" rows="4"></textarea></p>';
		echo '<p><label><input type="checkbox" name="kfvet_grooming_add" value="1" /> ';
		echo esc_html__( 'Save grooming visit when saving the pet', 'kennelflow-vet' ) . '</label></p>';
	}

	/**
	 * Save encounters from POST.
	 *
	 * @param int $post_id Pet post ID.
	 * @return void
	 */
	public static function save_encounters( $post_id ) {
		if ( ! self::can_edit_soap() || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in save_post().

		if ( ! empty( $_POST['kfvet_encounter_delete'] ) ) {
			$eid = absint( wp_unslash( $_POST['kfvet_encounter_delete'] ) );
			if ( $eid > 0 ) {
				$row = KennelFlow_Vet_EMR_Encounters::get( $eid );
				if ( is_array( $row ) && (int) $row['pet_post_id'] === (int) $post_id ) {
					KennelFlow_Vet_EMR_Encounters::delete_draft( $eid );
				}
			}
			KennelFlow_Vet_Cache::bump_emr_cache();
			return;
		}

		if ( ! empty( $_POST['kfvet_encounter_finalize'] ) ) {
			$eid = absint( wp_unslash( $_POST['kfvet_encounter_finalize'] ) );
			if ( $eid > 0 ) {
				$row = KennelFlow_Vet_EMR_Encounters::get( $eid );
				if ( is_array( $row ) && (int) $row['pet_post_id'] === (int) $post_id ) {
					KennelFlow_Vet_EMR_Encounters::finalize( $eid );
				}
			}
			KennelFlow_Vet_Cache::bump_emr_cache();
			return;
		}

		if ( isset( $_POST['kfvet_encounter_update_id'] ) ) {
			$eid = absint( wp_unslash( $_POST['kfvet_encounter_update_id'] ) );
			if ( $eid > 0 ) {
				$row = KennelFlow_Vet_EMR_Encounters::get( $eid );
				if ( is_array( $row ) && (int) $row['pet_post_id'] === (int) $post_id ) {
					$args = array();
					if ( isset( $_POST['kfvet_encounter_edit_gmt'] ) ) {
						$args['encounter_gmt'] = sanitize_text_field( wp_unslash( $_POST['kfvet_encounter_edit_gmt'] ) );
					}
					if ( isset( $_POST['kennelflow_vet_encounter_edit_subjective'] ) ) {
						$args['subjective'] = sanitize_textarea_field( wp_unslash( $_POST['kennelflow_vet_encounter_edit_subjective'] ) );
					}
					if ( isset( $_POST['kennelflow_vet_encounter_edit_objective'] ) ) {
						$args['objective'] = sanitize_textarea_field( wp_unslash( $_POST['kennelflow_vet_encounter_edit_objective'] ) );
					}
					if ( isset( $_POST['kennelflow_vet_encounter_edit_assessment'] ) ) {
						$args['assessment'] = sanitize_textarea_field( wp_unslash( $_POST['kennelflow_vet_encounter_edit_assessment'] ) );
					}
					if ( isset( $_POST['kennelflow_vet_encounter_edit_plan'] ) ) {
						$args['plan'] = sanitize_textarea_field( wp_unslash( $_POST['kennelflow_vet_encounter_edit_plan'] ) );
					}
					KennelFlow_Vet_EMR_Encounters::update( $eid, $args );
				}
			}
		}

		$enc_add = isset( $_POST['kennelflow_vet_encounter_add'] ) ? sanitize_text_field( wp_unslash( $_POST['kennelflow_vet_encounter_add'] ) ) : '';
		if ( '1' === $enc_add ) {
			$args = array(
				'pet_post_id' => $post_id,
			);
			if ( ! empty( $_POST['kfvet_encounter_new_gmt'] ) ) {
				$args['encounter_gmt'] = sanitize_text_field( wp_unslash( $_POST['kfvet_encounter_new_gmt'] ) );
			}
			if ( isset( $_POST['kennelflow_vet_encounter_new_subjective'] ) ) {
				$args['subjective'] = sanitize_textarea_field( wp_unslash( $_POST['kennelflow_vet_encounter_new_subjective'] ) );
			}
			if ( isset( $_POST['kennelflow_vet_encounter_new_objective'] ) ) {
				$args['objective'] = sanitize_textarea_field( wp_unslash( $_POST['kennelflow_vet_encounter_new_objective'] ) );
			}
			if ( isset( $_POST['kennelflow_vet_encounter_new_assessment'] ) ) {
				$args['assessment'] = sanitize_textarea_field( wp_unslash( $_POST['kennelflow_vet_encounter_new_assessment'] ) );
			}
			if ( isset( $_POST['kennelflow_vet_encounter_new_plan'] ) ) {
				$args['plan'] = sanitize_textarea_field( wp_unslash( $_POST['kennelflow_vet_encounter_new_plan'] ) );
			}
			KennelFlow_Vet_EMR_Encounters::insert( $args );
		}

		KennelFlow_Vet_Cache::bump_emr_cache();

		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Save grooming log from POST.
	 *
	 * @param int $post_id Pet post ID.
	 * @return void
	 */
	public static function save_grooming( $post_id ) {
		if ( ! self::can_edit_grooming_log() || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in save_post().

		$groom_add = isset( $_POST['kennelflow_vet_grooming_add'] ) ? sanitize_text_field( wp_unslash( $_POST['kennelflow_vet_grooming_add'] ) ) : '';
		if ( '1' !== $groom_add ) {
			return;
		}

		$notes = isset( $_POST['kennelflow_vet_grooming_notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['kennelflow_vet_grooming_notes'] ) ) : '';
		$notes = is_string( $notes ) ? wp_kses_post( $notes ) : '';
		if ( '' === trim( wp_strip_all_tags( $notes ) ) ) {
			return;
		}

		$args = array(
			'pet_post_id' => $post_id,
			'notes'       => $notes,
		);
		if ( ! empty( $_POST['kfvet_grooming_performed_gmt'] ) ) {
			$args['performed_gmt'] = sanitize_text_field( wp_unslash( $_POST['kfvet_grooming_performed_gmt'] ) );
		}

		KennelFlow_Vet_EMR_Grooming::insert( $args );

		KennelFlow_Vet_Cache::bump_emr_cache();

		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/**
	 * SOAP meta box.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function render_soap_box( $post ) {
		if ( ! $post instanceof WP_Post || $post->ID < 1 ) {
			echo '<p>' . esc_html__( 'Save the pet to manage SOAP notes.', 'kennelflow-vet' ) . '</p>';
			return;
		}
		if ( ! self::can_read_soap() ) {
			echo '<p>' . esc_html__( 'You do not have permission to view SOAP notes.', 'kennelflow-vet' ) . '</p>';
			return;
		}

		$rows = KennelFlow_Vet_EMR_Soap_Notes::get_for_pet( $post->ID );
		if ( is_wp_error( $rows ) ) {
			printf( '<p class="notice notice-error">%s</p>', esc_html( $rows->get_error_message() ) );
			return;
		}

		$can = self::can_edit_soap();

		echo '<p class="description">' . esc_html__( 'Append-only free-text notes (not the structured encounter SOAP above). Add a revision by setting “Amend note ID”.', 'kennelflow-vet' ) . '</p>';

		echo '<table class="widefat striped"><thead><tr>';
		echo '<th>' . esc_html__( 'Date (UTC)', 'kennelflow-vet' ) . '</th>';
		echo '<th>' . esc_html__( 'Author', 'kennelflow-vet' ) . '</th>';
		echo '<th>' . esc_html__( 'Note', 'kennelflow-vet' ) . '</th>';
		echo '<th>' . esc_html__( 'Parent ID', 'kennelflow-vet' ) . '</th>';
		echo '</tr></thead><tbody>';

		if ( empty( $rows ) ) {
			echo '<tr><td colspan="4">' . esc_html__( 'No SOAP notes yet.', 'kennelflow-vet' ) . '</td></tr>';
		}

		foreach ( $rows as $row ) {
			$author = get_userdata( (int) $row['author_id'] );
			$alogin = $author ? $author->user_login : '#' . (int) $row['author_id'];
			echo '<tr>';
			echo '<td>' . esc_html( (string) $row['created_gmt'] ) . '</td>';
			echo '<td>' . esc_html( $alogin ) . '</td>';
			echo '<td>' . wp_kses_post( wpautop( (string) $row['body'] ) ) . '</td>';
			$parent = $row['parent_id'];
			echo '<td>' . ( null !== $parent && '' !== (string) $parent ? esc_html( (string) $parent ) : '—' ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';

		if ( ! $can ) {
			return;
		}

		echo '<h4>' . esc_html__( 'Add SOAP note', 'kennelflow-vet' ) . '</h4>';
		echo '<p><textarea name="kfvet_new_soap_body" id="kfvet_new_soap_body" class="large-text" rows="6" cols="40"></textarea></p>';
		echo '<p><label for="kfvet_new_soap_parent">' . esc_html__( 'Amend note ID (optional)', 'kennelflow-vet' ) . '</label><br />';
		echo '<input type="number" min="0" class="small-text" id="kfvet_new_soap_parent" name="kfvet_new_soap_parent" value="" /></p>';
		echo '<p><label><input type="checkbox" name="kfvet_soap_add" value="1" /> ';
		echo esc_html__( 'Add this note when saving', 'kennelflow-vet' ) . '</label></p>';
	}

	/**
	 * Save SOAP from POST (pet screen or EMR admin list).
	 *
	 * @param int $post_id Pet post ID.
	 * @return void
	 */
	public static function save_soap( $post_id ) {
		if ( ! self::can_edit_soap() || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$soap_add = isset( $_POST['kennelflow_vet_soap_add'] ) ? sanitize_text_field( wp_unslash( $_POST['kennelflow_vet_soap_add'] ) ) : '';
		if ( '1' !== $soap_add ) {
			return;
		}

		$body = isset( $_POST['kennelflow_vet_new_soap_body'] ) ? wp_kses_post( wp_unslash( $_POST['kennelflow_vet_new_soap_body'] ) ) : '';
		if ( '' === trim( $body ) ) {
			return;
		}

		$args = array(
			'pet_post_id' => $post_id,
			'body'        => $body,
		);
		if ( ! empty( $_POST['kfvet_new_soap_parent'] ) ) {
			$args['parent_id'] = absint( wp_unslash( $_POST['kfvet_new_soap_parent'] ) );
		}

		KennelFlow_Vet_EMR_Soap_Notes::insert( $args );
		KennelFlow_Vet_Cache::bump_emr_cache();
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Provider dropdown for clinical appointments.
	 *
	 * @param string $name        Select name attribute.
	 * @param int    $selected_id Selected user ID (0 = none).
	 * @param string $id_attr     HTML id attribute (optional).
	 * @return void
	 */
	public static function render_clinical_provider_select( $name, $selected_id, $id_attr = '' ) {
		$selected_id = absint( $selected_id );
		$users       = KennelFlow_Vet_Roles::get_clinical_provider_users_for_dropdown( $selected_id );

		echo '<select name="' . esc_attr( $name ) . '"' . ( '' !== $id_attr ? ' id="' . esc_attr( $id_attr ) . '"' : '' ) . '>';
		echo '<option value="0">' . esc_html__( '— None —', 'kennelflow-vet' ) . '</option>';
		foreach ( $users as $u ) {
			if ( ! $u instanceof WP_User ) {
				continue;
			}
			printf(
				'<option value="%d" %s>%s</option>',
				(int) $u->ID,
				selected( $selected_id, (int) $u->ID, false ),
				esc_html( $u->display_name )
			);
		}
		echo '</select>';
	}

	/**
	 * Exam room dropdown (kfvet_room) for clinical appointments.
	 *
	 * @param string $name        Select name attribute.
	 * @param int    $selected_id Selected room post ID (0 = none).
	 * @param string $id_attr     HTML id attribute (optional).
	 * @return void
	 */
	public static function render_clinical_exam_room_select( $name, $selected_id, $id_attr = '' ) {
		$selected_id = absint( $selected_id );
		$rooms       = get_posts(
			array(
				'post_type'              => 'kfvet_room',
				'post_status'            => 'publish',
				'posts_per_page'         => -1,
				'orderby'                => 'title',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
			)
		);

		echo '<select name="' . esc_attr( $name ) . '"' . ( '' !== $id_attr ? ' id="' . esc_attr( $id_attr ) . '"' : '' ) . '>';
		echo '<option value="0">' . esc_html__( '— None —', 'kennelflow-vet' ) . '</option>';
		foreach ( $rooms as $r ) {
			if ( ! $r instanceof WP_Post ) {
				continue;
			}
			printf(
				'<option value="%d" %s>%s</option>',
				(int) $r->ID,
				selected( $selected_id, (int) $r->ID, false ),
				esc_html( get_the_title( $r ) )
			);
		}
		echo '</select>';
	}

	/**
	 * Clinical appointments meta box.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function render_clinical_box( $post ) {
		if ( ! $post instanceof WP_Post || $post->ID < 1 ) {
			echo '<p>' . esc_html__( 'Save the pet to manage clinical appointments.', 'kennelflow-vet' ) . '</p>';
			return;
		}
		if ( ! self::can_read_emr() ) {
			echo '<p>' . esc_html__( 'You do not have permission to view EMR data.', 'kennelflow-vet' ) . '</p>';
			return;
		}

		$rows = KennelFlow_Vet_EMR_Clinical_Appointments::get_for_pet( $post->ID );
		if ( is_wp_error( $rows ) ) {
			printf( '<p class="notice notice-error">%s</p>', esc_html( $rows->get_error_message() ) );
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only UI mode (GET); save is nonced.
		$edit_id = isset( $_GET['kfvet_edit_clinical'] ) ? absint( wp_unslash( $_GET['kfvet_edit_clinical'] ) ) : 0;
		$can     = self::can_edit_emr();

		$statuses = KennelFlow_Vet_EMR_Clinical_Appointments::allowed_statuses();
		$labels   = array(
			'scheduled' => __( 'Scheduled', 'kennelflow-vet' ),
			'confirmed' => __( 'Confirmed', 'kennelflow-vet' ),
			'completed' => __( 'Completed', 'kennelflow-vet' ),
			'cancelled' => __( 'Cancelled', 'kennelflow-vet' ),
			'no_show'   => __( 'No show', 'kennelflow-vet' ),
		);

		echo '<p class="description">' . esc_html__( 'Separate from boarding bookings; stored in the clinical appointments table. Provider and exam room use different resources than kennel occupancy — a pet can be boarded and have a clinical visit at the same time.', 'kennelflow-vet' ) . '</p>';

		echo '<table class="widefat striped"><thead><tr>';
		echo '<th>' . esc_html__( 'Start', 'kennelflow-vet' ) . '</th>';
		echo '<th>' . esc_html__( 'End', 'kennelflow-vet' ) . '</th>';
		echo '<th>' . esc_html__( 'Provider', 'kennelflow-vet' ) . '</th>';
		echo '<th>' . esc_html__( 'Exam room', 'kennelflow-vet' ) . '</th>';
		echo '<th>' . esc_html__( 'Status', 'kennelflow-vet' ) . '</th>';
		echo '<th>' . esc_html__( 'Notes', 'kennelflow-vet' ) . '</th>';
		if ( $can ) {
			echo '<th>' . esc_html__( 'Actions', 'kennelflow-vet' ) . '</th>';
		}
		echo '</tr></thead><tbody>';

		if ( empty( $rows ) ) {
			echo '<tr><td colspan="' . esc_attr( (string) ( $can ? 7 : 6 ) ) . '">' . esc_html__( 'No clinical appointments yet.', 'kennelflow-vet' ) . '</td></tr>';
		}

		foreach ( $rows as $row ) {
			$rid         = (int) $row['id'];
			$prov_row_id = KennelFlow_Vet_EMR_Clinical_Appointments::row_provider_user_id( $row );
			$room_row_id = KennelFlow_Vet_EMR_Clinical_Appointments::row_exam_room_id( $row );
			$start_local = function_exists( 'ltkf_gmt_to_local_mysql' ) ? ltkf_gmt_to_local_mysql( (string) $row['start_gmt'] ) : (string) $row['start_gmt'];
			$end_local   = function_exists( 'ltkf_gmt_to_local_mysql' ) ? ltkf_gmt_to_local_mysql( (string) $row['end_gmt'] ) : (string) $row['end_gmt'];
			$start_disp  = function_exists( 'ltkf_format_gmt_datetime' ) ? ltkf_format_gmt_datetime( (string) $row['start_gmt'] ) : (string) $row['start_gmt'];
			$end_disp    = function_exists( 'ltkf_format_gmt_datetime' ) ? ltkf_format_gmt_datetime( (string) $row['end_gmt'] ) : (string) $row['end_gmt'];
			if ( $can && $edit_id === $rid ) {
				echo '<tr>';
				echo '<td><input type="text" class="regular-text" name="kfvet_clinical_edit_start" value="' . esc_attr( $start_local ) . '" /></td>';
				echo '<td><input type="text" class="regular-text" name="kfvet_clinical_edit_end" value="' . esc_attr( $end_local ) . '" /></td>';
				echo '<td>';
				self::render_clinical_provider_select( 'kfvet_clinical_edit_provider', $prov_row_id, '' );
				echo '</td>';
				echo '<td>';
				self::render_clinical_exam_room_select( 'kfvet_clinical_edit_exam_room', $room_row_id, '' );
				echo '</td>';
				echo '<td><select name="kfvet_clinical_edit_status">';
				foreach ( $statuses as $st ) {
					printf(
						'<option value="%s" %s>%s</option>',
						esc_attr( $st ),
						selected( (string) $row['status'], $st, false ),
						esc_html( isset( $labels[ $st ] ) ? $labels[ $st ] : $st )
					);
				}
				echo '</select></td>';
				echo '<td><textarea name="kfvet_clinical_edit_notes" class="large-text" rows="2">' . esc_textarea( (string) $row['notes'] ) . '</textarea></td>';
				echo '<td><input type="hidden" name="kfvet_clinical_update_id" value="' . esc_attr( (string) $rid ) . '" />';
				echo esc_html__( 'Save the pet to apply.', 'kennelflow-vet' );
				echo '</td>';
				echo '</tr>';
			} else {
				$prov_disp = '';
				if ( $prov_row_id > 0 ) {
					$pu        = get_userdata( $prov_row_id );
					$prov_disp = $pu ? $pu->display_name : '#' . $prov_row_id;
				} else {
					$prov_disp = '—';
				}
				$room_disp = '';
				if ( $room_row_id > 0 ) {
					$room_disp = get_the_title( $room_row_id );
					if ( '' === $room_disp ) {
						$room_disp = '#' . $room_row_id;
					}
				} else {
					$room_disp = '—';
				}
				echo '<tr>';
				echo '<td>' . esc_html( $start_disp ) . '</td>';
				echo '<td>' . esc_html( $end_disp ) . '</td>';
				echo '<td>' . esc_html( $prov_disp ) . '</td>';
				echo '<td>' . esc_html( $room_disp ) . '</td>';
				echo '<td>' . esc_html( (string) $row['status'] ) . '</td>';
				echo '<td>' . esc_html( (string) $row['notes'] ) . '</td>';
				if ( $can ) {
					$edit_url = add_query_arg(
						'kfvet_edit_clinical',
						$rid,
						get_edit_post_link( $post->ID, 'url' )
					);
					echo '<td>';
					echo '<a href="' . esc_url( $edit_url ) . '">' . esc_html__( 'Edit', 'kennelflow-vet' ) . '</a> ';
					echo '<button type="submit" name="kennelflow_vet_clinical_delete" value="' . esc_attr( (string) $rid ) . '" class="button-link-delete kfv-admin-emr-confirm" data-kfv-confirm-key="deleteClinicalAppointment">';
					echo esc_html__( 'Delete', 'kennelflow-vet' );
					echo '</button></td>';
				}
				echo '</tr>';
			}
		}
		echo '</tbody></table>';

		if ( ! $can ) {
			return;
		}

		echo '<h4>' . esc_html__( 'Add clinical appointment', 'kennelflow-vet' ) . '</h4>';
		echo '<p><label>' . esc_html__( 'Start', 'kennelflow-vet' ) . '</label><br />';
		echo '<input type="text" class="regular-text" name="kfvet_new_clinical_start" value="" placeholder="YYYY-MM-DD HH:MM:SS" /></p>';
		echo '<p><label>' . esc_html__( 'End', 'kennelflow-vet' ) . '</label><br />';
		echo '<input type="text" class="regular-text" name="kfvet_new_clinical_end" value="" placeholder="YYYY-MM-DD HH:MM:SS" /></p>';
		$tz_label = function_exists( 'wp_timezone_string' ) ? (string) wp_timezone_string() : 'UTC';
		if ( '' === $tz_label ) {
			$tz_label = 'UTC';
		}
		echo '<p class="description">';
		printf(
			/* translators: %s: IANA timezone string */
			esc_html__( 'Enter local time in %s. Stored as UTC.', 'kennelflow-vet' ),
			esc_html( $tz_label )
		);
		echo '</p>';
		echo '<p><label>' . esc_html__( 'Provider', 'kennelflow-vet' ) . '</label><br />';
		self::render_clinical_provider_select( 'kfvet_new_clinical_provider', 0, '' );
		echo '</p>';
		echo '<p><label>' . esc_html__( 'Exam room', 'kennelflow-vet' ) . '</label><br />';
		self::render_clinical_exam_room_select( 'kfvet_new_clinical_exam_room', 0, '' );
		echo '</p>';
		echo '<p><label>' . esc_html__( 'Status', 'kennelflow-vet' ) . '</label><br />';
		echo '<select name="kfvet_new_clinical_status">';
		foreach ( $statuses as $st ) {
			printf(
				'<option value="%s">%s</option>',
				esc_attr( $st ),
				esc_html( isset( $labels[ $st ] ) ? $labels[ $st ] : $st )
			);
		}
		echo '</select></p>';
		echo '<p><label>' . esc_html__( 'Notes', 'kennelflow-vet' ) . '</label><br />';
		echo '<textarea name="kfvet_new_clinical_notes" class="large-text" rows="2"></textarea></p>';
		echo '<p><label><input type="checkbox" name="kfvet_clinical_add" value="1" /> ';
		echo esc_html__( 'Add this appointment when saving', 'kennelflow-vet' ) . '</label></p>';
	}

	/**
	 * Save clinical rows from POST (pet screen or EMR admin list).
	 *
	 * @param int $post_id Pet post ID.
	 * @return void
	 */
	public static function save_clinical( $post_id ) {
		if ( ! self::can_edit_emr() || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing

		if ( ! empty( $_POST['kfvet_clinical_delete'] ) ) {
			$del_id = absint( wp_unslash( $_POST['kfvet_clinical_delete'] ) );
			if ( $del_id > 0 ) {
				$row = KennelFlow_Vet_EMR_Clinical_Appointments::get( $del_id );
				if ( is_array( $row ) && (int) $row['pet_post_id'] === (int) $post_id ) {
					KennelFlow_Vet_EMR_Clinical_Appointments::delete( $del_id );
				}
			}
			KennelFlow_Vet_Cache::bump_emr_cache();
			return;
		}

		if ( isset( $_POST['kfvet_clinical_update_id'] ) ) {
			$cid = absint( wp_unslash( $_POST['kfvet_clinical_update_id'] ) );
			if ( $cid > 0 ) {
				$row = KennelFlow_Vet_EMR_Clinical_Appointments::get( $cid );
				if ( is_array( $row ) && (int) $row['pet_post_id'] === (int) $post_id ) {
					$args = array();
					if ( isset( $_POST['kfvet_clinical_edit_start'] ) ) {
						$start_local       = sanitize_text_field( wp_unslash( $_POST['kfvet_clinical_edit_start'] ) );
						$args['start_gmt'] = function_exists( 'ltkf_local_mysql_to_gmt' )
							? ltkf_local_mysql_to_gmt( $start_local )
							: $start_local;
					}
					if ( isset( $_POST['kfvet_clinical_edit_end'] ) ) {
						$end_local       = sanitize_text_field( wp_unslash( $_POST['kfvet_clinical_edit_end'] ) );
						$args['end_gmt'] = function_exists( 'ltkf_local_mysql_to_gmt' )
							? ltkf_local_mysql_to_gmt( $end_local )
							: $end_local;
					}
					if ( isset( $_POST['kfvet_clinical_edit_status'] ) ) {
						$args['status'] = KennelFlow_Vet_EMR_Clinical_Appointments::sanitize_status(
							sanitize_text_field( wp_unslash( $_POST['kfvet_clinical_edit_status'] ) )
						);
					}
					if ( isset( $_POST['kfvet_clinical_edit_notes'] ) ) {
						$args['notes'] = sanitize_textarea_field( wp_unslash( $_POST['kfvet_clinical_edit_notes'] ) );
					}
					if ( isset( $_POST['kfvet_clinical_edit_provider'] ) ) {
						$args['provider_user_id'] = absint( wp_unslash( $_POST['kfvet_clinical_edit_provider'] ) );
					}
					if ( isset( $_POST['kfvet_clinical_edit_exam_room'] ) ) {
						$args['exam_room_id'] = absint( wp_unslash( $_POST['kfvet_clinical_edit_exam_room'] ) );
					}
					KennelFlow_Vet_EMR_Clinical_Appointments::update( $cid, $args );
				}
			}
		}

		$clinical_add = '';
		if ( isset( $_POST['kfvet_clinical_add'] ) ) {
			$clinical_add = sanitize_text_field( wp_unslash( $_POST['kfvet_clinical_add'] ) );
		} elseif ( isset( $_POST['kennelflow_vet_clinical_add'] ) ) {
			$clinical_add = sanitize_text_field( wp_unslash( $_POST['kennelflow_vet_clinical_add'] ) );
		}
		if ( '1' === $clinical_add ) {
			$start_local = '';
			$end_local   = '';
			if ( isset( $_POST['kfvet_new_clinical_start'] ) ) {
				$start_local = sanitize_text_field( wp_unslash( $_POST['kfvet_new_clinical_start'] ) );
			} elseif ( isset( $_POST['kennelflow_vet_new_clinical_start'] ) ) {
				$start_local = sanitize_text_field( wp_unslash( $_POST['kennelflow_vet_new_clinical_start'] ) );
			}
			if ( isset( $_POST['kfvet_new_clinical_end'] ) ) {
				$end_local = sanitize_text_field( wp_unslash( $_POST['kfvet_new_clinical_end'] ) );
			} elseif ( isset( $_POST['kennelflow_vet_new_clinical_end'] ) ) {
				$end_local = sanitize_text_field( wp_unslash( $_POST['kennelflow_vet_new_clinical_end'] ) );
			}
			$start = function_exists( 'ltkf_local_mysql_to_gmt' ) ? ltkf_local_mysql_to_gmt( $start_local ) : $start_local;
			$end   = function_exists( 'ltkf_local_mysql_to_gmt' ) ? ltkf_local_mysql_to_gmt( $end_local ) : $end_local;
			if ( '' !== $start && '' !== $end ) {
				$args = array(
					'pet_post_id' => $post_id,
					'start_gmt'   => $start,
					'end_gmt'     => $end,
					'status'      => isset( $_POST['kfvet_new_clinical_status'] )
						? KennelFlow_Vet_EMR_Clinical_Appointments::sanitize_status(
							sanitize_text_field( wp_unslash( $_POST['kfvet_new_clinical_status'] ) )
						)
						: 'scheduled',
				);
				if ( isset( $_POST['kfvet_new_clinical_notes'] ) ) {
					$args['notes'] = sanitize_textarea_field( wp_unslash( $_POST['kfvet_new_clinical_notes'] ) );
				}
				if ( isset( $_POST['kfvet_new_clinical_provider'] ) ) {
					$args['provider_user_id'] = absint( wp_unslash( $_POST['kfvet_new_clinical_provider'] ) );
				}
				if ( isset( $_POST['kfvet_new_clinical_exam_room'] ) ) {
					$args['exam_room_id'] = absint( wp_unslash( $_POST['kfvet_new_clinical_exam_room'] ) );
				}
				KennelFlow_Vet_EMR_Clinical_Appointments::insert( $args );
			}
		}

		KennelFlow_Vet_Cache::bump_emr_cache();

		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Enqueues delegated confirm dialogs for EMR delete buttons (no inline onclick).
	 *
	 * @return void
	 */
	public static function enqueue_confirm_script() {
		static $did = false;
		if ( $did ) {
			return;
		}
		$did = true;

		$handle = 'kennelflow-vet-admin-emr-confirm';
		$rel    = 'assets/js/admin-emr-confirm.js';
		$file   = KENNELFLOW_VET_PLUGIN_DIR . $rel;
		if ( ! is_readable( $file ) ) {
			return;
		}

		wp_enqueue_script(
			$handle,
			KENNELFLOW_VET_PLUGIN_URL . $rel,
			array( 'jquery' ),
			(string) filemtime( $file ),
			true
		);

		wp_localize_script(
			$handle,
			'kennelFlowVetEmrConfirm',
			array(
				'deleteEncounterDraft'      => __( 'Delete this draft encounter?', 'kennelflow-vet' ),
				'deleteClinicalAppointment' => __( 'Delete this clinical appointment?', 'kennelflow-vet' ),
			)
		);
	}
}
