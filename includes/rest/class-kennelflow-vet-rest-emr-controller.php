<?php
/**
 * REST: EMR (vaccinations, SOAP notes, clinical appointments, lab results, medical file uploads).
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_REST_EMR_Controller
 */
class KennelFlow_Vet_REST_EMR_Controller extends WP_REST_Controller {

	/**
	 * Namespace.
	 *
	 * @var string
	 */
	protected $namespace = 'kennelflow-vet/v1';

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		$base = 'pets/(?P<pet_id>[\d]+)';

		$lab_import_args = array_merge(
			$this->rest_args_pet_route(),
			array(
				'format'  => array(
					'description'       => __( 'Importer format slug (CSV/JSON parsers).', 'kennelflow-vet' ),
					'type'              => 'string',
					'required'          => false,
					'default'           => 'generic_csv',
					'sanitize_callback' => 'sanitize_key',
				),
				'payload' => array(
					'description'       => __( 'Raw file body to parse.', 'kennelflow-vet' ),
					'type'              => 'string',
					'required'          => false,
					'default'           => '',
					'sanitize_callback' => array( $this, 'sanitize_rest_lab_payload_string' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $base . '/vaccinations',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_vaccinations' ),
					'permission_callback' => array( $this, 'permissions_read_emr' ),
					'args'                => $this->rest_args_pet_route(),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_vaccination' ),
					'permission_callback' => array( $this, 'permissions_edit_emr' ),
					'args'                => $this->rest_args_pet_route(),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $base . '/vaccinations/(?P<id>[\d]+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_vaccination' ),
					'permission_callback' => array( $this, 'permissions_read_emr' ),
					'args'                => $this->rest_args_pet_and_row_route(),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_vaccination' ),
					'permission_callback' => array( $this, 'permissions_edit_emr' ),
					'args'                => $this->rest_args_pet_and_row_route(),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $base . '/soap-notes',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_soap_notes' ),
					'permission_callback' => array( $this, 'permissions_read_soap' ),
					'args'                => $this->rest_args_pet_route(),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_soap_note' ),
					'permission_callback' => array( $this, 'permissions_edit_soap' ),
					'args'                => $this->rest_args_pet_route(),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $base . '/soap-notes/(?P<id>[\d]+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_soap_note' ),
					'permission_callback' => array( $this, 'permissions_read_soap' ),
					'args'                => $this->rest_args_pet_and_row_route(),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $base . '/clinical-appointments',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_clinical_appointments' ),
					'permission_callback' => array( $this, 'permissions_read_emr' ),
					'args'                => $this->rest_args_pet_route(),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_clinical_appointment' ),
					'permission_callback' => array( $this, 'permissions_edit_emr' ),
					'args'                => $this->rest_args_pet_route(),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $base . '/clinical-appointments/(?P<id>[\d]+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_clinical_appointment' ),
					'permission_callback' => array( $this, 'permissions_read_emr' ),
					'args'                => $this->rest_args_pet_and_row_route(),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_clinical_appointment' ),
					'permission_callback' => array( $this, 'permissions_edit_emr' ),
					'args'                => $this->rest_args_pet_and_row_route(),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_clinical_appointment' ),
					'permission_callback' => array( $this, 'permissions_edit_emr' ),
					'args'                => $this->rest_args_pet_and_row_route(),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $base . '/encounters',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_encounters' ),
					'permission_callback' => array( $this, 'permissions_read_soap' ),
					'args'                => $this->rest_args_pet_route(),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_encounter' ),
					'permission_callback' => array( $this, 'permissions_edit_soap' ),
					'args'                => $this->rest_args_pet_route(),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $base . '/lab-results',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_lab_results' ),
					'permission_callback' => array( $this, 'permissions_read_emr' ),
					'args'                => $this->rest_args_lab_results_collection(),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_lab_result' ),
					'permission_callback' => array( $this, 'permissions_edit_emr' ),
					'args'                => $this->rest_args_pet_route(),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $base . '/lab-results/import',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'import_lab_results' ),
					'permission_callback' => array( $this, 'permissions_edit_emr' ),
					'args'                => $lab_import_args,
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $base . '/lab-results/hl7',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'import_hl7_lab_results' ),
					'permission_callback' => array( $this, 'permissions_edit_emr' ),
					'args'                => array_merge(
						$this->rest_args_pet_route(),
						array(
							'hl7' => array(
								'description'       => __( 'Optional HL7 pipe message when Content-Type is not text/plain.', 'kennelflow-vet' ),
								'type'              => 'string',
								'required'          => false,
								'sanitize_callback' => array( $this, 'sanitize_rest_lab_payload_string' ),
							),
						)
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $base . '/lab-results/(?P<id>[\d]+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_lab_result' ),
					'permission_callback' => array( $this, 'permissions_read_emr' ),
					'args'                => $this->rest_args_pet_and_row_route(),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $base . '/medical-files',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'upload_medical_file' ),
					'permission_callback' => array( $this, 'permissions_edit_emr' ),
					'args'                => $this->rest_args_pet_route(),
				),
			)
		);
	}

	/**
	 * REST schema: `{pet_id}` route segments (validated pet record in callbacks).
	 *
	 * Used by veterinarians/clinical staff authenticated via Cookie or REST Application Passwords (`wp_rest` nonce applies for same-origin client JS).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected function rest_args_pet_route() {
		return array(
			'pet_id' => array(
				'description'       => __( 'Pet post ID (kfvet_pet or kf_pet).', 'kennelflow-vet' ),
				'type'              => 'integer',
				'required'          => true,
				'sanitize_callback' => 'absint',
			),
		);
	}

	/**
	 * REST schema: `{pet_id}` plus numeric row `{id}`.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected function rest_args_pet_and_row_route() {
		return array_merge(
			$this->rest_args_pet_route(),
			array(
				'id' => array(
					'description'       => __( 'EMR database row identifier.', 'kennelflow-vet' ),
					'type'              => 'integer',
					'required'          => true,
					'sanitize_callback' => 'absint',
				),
			)
		);
	}

	/**
	 * Same-origin lab list accepts optional pagination cap (`per_page` query string or JSON member).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected function rest_args_lab_results_collection() {
		return array_merge(
			$this->rest_args_pet_route(),
			array(
				'per_page' => array(
					'description'       => __( 'Maximum lab rows returned (cap 500).', 'kennelflow-vet' ),
					'type'              => 'integer',
					'required'          => false,
					'default'           => 100,
					'sanitize_callback' => array( $this, 'sanitize_lab_rest_per_page' ),
				),
			)
		);
	}

	/**
	 * Preserve importer / HL7 bodies as raw strings (pipes `|` must survive; do **not** use `sanitize_text_field()`).
	 *
	 * Values are parsed by HL7/CSV ingest and stored via EMR helpers — never emit this string unescaped to HTML.
	 *
	 * @param mixed $value Raw JSON member, form field, or request body fragment.
	 * @return string Preserved payload or empty string when an object/array was passed.
	 */
	public function sanitize_rest_lab_payload_string( $value ) {
		if ( is_array( $value ) || is_object( $value ) ) {
			return '';
		}
		return is_string( $value ) ? $value : (string) $value;
	}

	/**
	 * Clamp lab-results list size for REST callers.
	 *
	 * @param mixed $value Requested page size.
	 * @return int
	 */
	public function sanitize_lab_rest_per_page( $value ) {
		$n = absint( $value );
		if ( $n < 1 ) {
			return 100;
		}
		return min( 500, $n );
	}

	/**
	 * Read EMR permission.
	 *
	 * @return bool
	 */
	public function permissions_read_emr() {
		return current_user_can( KennelFlow_Vet_Capabilities::CAP_READ_EMR )
			|| current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_EMR )
			|| current_user_can( 'manage_options' );
	}

	/**
	 * Edit EMR permission.
	 *
	 * @return bool
	 */
	public function permissions_edit_emr() {
		return current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_EMR )
			|| current_user_can( 'manage_options' );
	}

	/**
	 * Read SOAP permission.
	 *
	 * @return bool
	 */
	public function permissions_read_soap() {
		return current_user_can( KennelFlow_Vet_Capabilities::CAP_READ_SOAP )
			|| current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_SOAP )
			|| current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_EMR )
			|| current_user_can( 'manage_options' );
	}

	/**
	 * Edit SOAP permission.
	 *
	 * @return bool
	 */
	public function permissions_edit_soap() {
		return current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_SOAP )
			|| current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_EMR )
			|| current_user_can( 'manage_options' );
	}

	/**
	 * Validate pet ID from route.
	 *
	 * @param int $pet_id Pet ID.
	 * @return true|WP_Error
	 */
	protected function validate_pet_route( $pet_id ) {
		$pet_id = absint( $pet_id );
		if ( $pet_id < 1 ) {
			return new WP_Error( 'kfvet_bad_pet', __( 'Invalid pet.', 'kennelflow-vet' ), array( 'status' => 404 ) );
		}
		$pt = get_post_type( $pet_id );
		if ( ! in_array( $pt, array( 'kfvet_pet', 'kf_pet' ), true ) ) {
			return new WP_Error( 'kfvet_bad_pet', __( 'Invalid pet.', 'kennelflow-vet' ), array( 'status' => 404 ) );
		}
		return true;
	}

	/**
	 * Ensure vaccination belongs to pet.
	 *
	 * @param int $pet_id Pet ID.
	 * @param int $row_id Row ID.
	 * @return array|WP_Error
	 */
	protected function get_vaccination_for_pet( $pet_id, $row_id ) {
		$row = KennelFlow_Vet_EMR_Vaccinations::get( $row_id );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		if ( null === $row ) {
			return new WP_Error( 'kfvet_not_found', __( 'Record not found.', 'kennelflow-vet' ), array( 'status' => 404 ) );
		}
		if ( absint( $pet_id ) !== (int) $row['pet_post_id'] ) {
			return new WP_Error( 'kfvet_not_found', __( 'Record not found.', 'kennelflow-vet' ), array( 'status' => 404 ) );
		}
		return $row;
	}

	/**
	 * List vaccinations for a pet.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_vaccinations( $request ) {
		$pet_id = absint( $request['pet_id'] );
		$ok     = $this->validate_pet_route( $pet_id );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$rows = KennelFlow_Vet_EMR_Vaccinations::get_for_pet( $pet_id );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		return rest_ensure_response(
			array(
				'pet_id'       => $pet_id,
				'vaccinations' => $rows,
			)
		);
	}

	/**
	 * Create vaccination row.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_vaccination( $request ) {
		$pet_id = absint( $request['pet_id'] );
		$ok     = $this->validate_pet_route( $pet_id );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = array();
		}
		$params['pet_post_id'] = $pet_id;

		$id = KennelFlow_Vet_EMR_Vaccinations::insert( $params );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$row = KennelFlow_Vet_EMR_Vaccinations::get( $id );
		if ( is_wp_error( $row ) || null === $row ) {
			return new WP_Error( 'kfvet_db_error', __( 'Could not load vaccination.', 'kennelflow-vet' ), array( 'status' => 500 ) );
		}
		$res = rest_ensure_response( $row );
		$res->set_status( 201 );
		return $res;
	}

	/**
	 * Get one vaccination.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_vaccination( $request ) {
		$pet_id = absint( $request['pet_id'] );
		$ok     = $this->validate_pet_route( $pet_id );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$id  = absint( $request['id'] );
		$row = $this->get_vaccination_for_pet( $pet_id, $id );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		return rest_ensure_response( $row );
	}

	/**
	 * Update vaccination row.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_vaccination( $request ) {
		$pet_id = absint( $request['pet_id'] );
		$ok     = $this->validate_pet_route( $pet_id );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$id = absint( $request['id'] );
		$ex = $this->get_vaccination_for_pet( $pet_id, $id );
		if ( is_wp_error( $ex ) ) {
			return $ex;
		}
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = array();
		}
		$up = KennelFlow_Vet_EMR_Vaccinations::update( $id, $params );
		if ( is_wp_error( $up ) ) {
			return $up;
		}
		$updated = KennelFlow_Vet_EMR_Vaccinations::get( $id );
		if ( is_wp_error( $updated ) || null === $updated ) {
			return new WP_Error( 'kfvet_db_error', __( 'Could not load vaccination.', 'kennelflow-vet' ), array( 'status' => 500 ) );
		}
		return rest_ensure_response( $updated );
	}

	/**
	 * List SOAP notes for a pet.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_soap_notes( $request ) {
		$pet_id = absint( $request['pet_id'] );
		$ok     = $this->validate_pet_route( $pet_id );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$rows = KennelFlow_Vet_EMR_Soap_Notes::get_for_pet( $pet_id );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		return rest_ensure_response(
			array(
				'pet_id'     => $pet_id,
				'soap_notes' => $rows,
			)
		);
	}

	/**
	 * Append a SOAP note.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_soap_note( $request ) {
		$pet_id = absint( $request['pet_id'] );
		$ok     = $this->validate_pet_route( $pet_id );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = array();
		}
		$params['pet_post_id'] = $pet_id;

		$id = KennelFlow_Vet_EMR_Soap_Notes::insert( $params );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$row = KennelFlow_Vet_EMR_Soap_Notes::get( $id );
		if ( is_wp_error( $row ) || null === $row ) {
			return new WP_Error( 'kfvet_db_error', __( 'Could not load SOAP note.', 'kennelflow-vet' ), array( 'status' => 500 ) );
		}
		$res = rest_ensure_response( $row );
		$res->set_status( 201 );
		return $res;
	}

	/**
	 * Get one SOAP note.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_soap_note( $request ) {
		$pet_id = absint( $request['pet_id'] );
		$ok     = $this->validate_pet_route( $pet_id );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$id  = absint( $request['id'] );
		$row = KennelFlow_Vet_EMR_Soap_Notes::get( $id );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		if ( null === $row || absint( $pet_id ) !== (int) $row['pet_post_id'] ) {
			return new WP_Error( 'kfvet_not_found', __( 'Record not found.', 'kennelflow-vet' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response( $row );
	}

	/**
	 * List clinical appointments for a pet.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_clinical_appointments( $request ) {
		$pet_id = absint( $request['pet_id'] );
		$ok     = $this->validate_pet_route( $pet_id );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$rows = KennelFlow_Vet_EMR_Clinical_Appointments::get_for_pet( $pet_id );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		return rest_ensure_response(
			array(
				'pet_id'                => $pet_id,
				'clinical_appointments' => $rows,
			)
		);
	}

	/**
	 * Create clinical appointment row.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_clinical_appointment( $request ) {
		$pet_id = absint( $request['pet_id'] );
		$ok     = $this->validate_pet_route( $pet_id );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = array();
		}
		$params['pet_post_id'] = $pet_id;

		$id = KennelFlow_Vet_EMR_Clinical_Appointments::insert( $params );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$row = KennelFlow_Vet_EMR_Clinical_Appointments::get( $id );
		if ( is_wp_error( $row ) || null === $row ) {
			return new WP_Error( 'kfvet_db_error', __( 'Could not load clinical appointment.', 'kennelflow-vet' ), array( 'status' => 500 ) );
		}
		$res = rest_ensure_response( $row );
		$res->set_status( 201 );
		return $res;
	}

	/**
	 * Get one clinical appointment.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_clinical_appointment( $request ) {
		$pet_id = absint( $request['pet_id'] );
		$ok     = $this->validate_pet_route( $pet_id );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$id  = absint( $request['id'] );
		$row = KennelFlow_Vet_EMR_Clinical_Appointments::get( $id );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		if ( null === $row || absint( $pet_id ) !== (int) $row['pet_post_id'] ) {
			return new WP_Error( 'kfvet_not_found', __( 'Record not found.', 'kennelflow-vet' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response( $row );
	}

	/**
	 * Update clinical appointment row.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_clinical_appointment( $request ) {
		$pet_id = absint( $request['pet_id'] );
		$ok     = $this->validate_pet_route( $pet_id );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$id = absint( $request['id'] );
		$ex = KennelFlow_Vet_EMR_Clinical_Appointments::get( $id );
		if ( is_wp_error( $ex ) ) {
			return $ex;
		}
		if ( null === $ex || absint( $pet_id ) !== (int) $ex['pet_post_id'] ) {
			return new WP_Error( 'kfvet_not_found', __( 'Record not found.', 'kennelflow-vet' ), array( 'status' => 404 ) );
		}
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = array();
		}
		$up = KennelFlow_Vet_EMR_Clinical_Appointments::update( $id, $params );
		if ( is_wp_error( $up ) ) {
			return $up;
		}
		$out = KennelFlow_Vet_EMR_Clinical_Appointments::get( $id );
		if ( is_wp_error( $out ) || null === $out ) {
			return new WP_Error( 'kfvet_db_error', __( 'Could not load clinical appointment.', 'kennelflow-vet' ), array( 'status' => 500 ) );
		}
		return rest_ensure_response( $out );
	}

	/**
	 * Delete clinical appointment row.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_clinical_appointment( $request ) {
		$pet_id = absint( $request['pet_id'] );
		$ok     = $this->validate_pet_route( $pet_id );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$id = absint( $request['id'] );
		$ex = KennelFlow_Vet_EMR_Clinical_Appointments::get( $id );
		if ( is_wp_error( $ex ) ) {
			return $ex;
		}
		if ( null === $ex || absint( $pet_id ) !== (int) $ex['pet_post_id'] ) {
			return new WP_Error( 'kfvet_not_found', __( 'Record not found.', 'kennelflow-vet' ), array( 'status' => 404 ) );
		}
		$del = KennelFlow_Vet_EMR_Clinical_Appointments::delete( $id );
		if ( is_wp_error( $del ) ) {
			return $del;
		}
		return rest_ensure_response(
			array(
				'deleted' => true,
				'id'      => $id,
			)
		);
	}

	/**
	 * List structured encounters for a pet.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_encounters( $request ) {
		$pet_id = absint( $request['pet_id'] );
		$ok     = $this->validate_pet_route( $pet_id );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$rows = KennelFlow_Vet_EMR_Encounters::get_for_pet( $pet_id );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		return rest_ensure_response(
			array(
				'pet_id'     => $pet_id,
				'encounters' => $rows,
			)
		);
	}

	/**
	 * Create draft encounter (finalize via admin or future PATCH).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_encounter( $request ) {
		$pet_id = absint( $request['pet_id'] );
		$ok     = $this->validate_pet_route( $pet_id );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = array();
		}
		$params['pet_post_id'] = $pet_id;

		$id = KennelFlow_Vet_EMR_Encounters::insert( $params );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$row = KennelFlow_Vet_EMR_Encounters::get( $id );
		if ( is_wp_error( $row ) || null === $row ) {
			return new WP_Error( 'kfvet_db_error', __( 'Could not load encounter.', 'kennelflow-vet' ), array( 'status' => 500 ) );
		}
		$res = rest_ensure_response( $row );
		$res->set_status( 201 );
		return $res;
	}

	/**
	 * List lab result rows for a pet.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_lab_results( $request ) {
		$pet_id = absint( $request['pet_id'] );
		$ok     = $this->validate_pet_route( $pet_id );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$limit = absint( $request->get_param( 'per_page' ) );
		if ( $limit < 1 ) {
			$limit = 100;
		}
		$rows = KennelFlow_Vet_EMR_Lab_Results::get_for_pet( $pet_id, $limit );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		return rest_ensure_response(
			array(
				'pet_id'      => $pet_id,
				'lab_results' => $rows,
			)
		);
	}

	/**
	 * Create one lab result row.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_lab_result( $request ) {
		$pet_id = absint( $request['pet_id'] );
		$ok     = $this->validate_pet_route( $pet_id );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = array();
		}
		$params['pet_post_id'] = $pet_id;

		$id = KennelFlow_Vet_EMR_Lab_Results::insert( $params );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$row = KennelFlow_Vet_EMR_Lab_Results::get( $id );
		if ( is_wp_error( $row ) || null === $row ) {
			return new WP_Error( 'kfvet_db_error', __( 'Could not load lab result.', 'kennelflow-vet' ), array( 'status' => 500 ) );
		}
		$res = rest_ensure_response( $row );
		$res->set_status( 201 );
		return $res;
	}

	/**
	 * Bulk import lab CSV/JSON (same parsers as admin).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function import_lab_results( $request ) {
		$pet_id = absint( $request['pet_id'] );
		$ok     = $this->validate_pet_route( $pet_id );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$format = sanitize_key( (string) $request->get_param( 'format' ) );
		if ( '' === $format ) {
			$format = 'generic_csv';
		}
		$payload = $request->get_param( 'payload' );
		if ( ! is_string( $payload ) ) {
			$payload = '';
		}

		$n = KennelFlow_Vet_EMR_Lab_Importer::import( $pet_id, $format, $payload );
		if ( is_wp_error( $n ) ) {
			return $n;
		}

		return rest_ensure_response(
			array(
				'pet_id'         => $pet_id,
				'imported_count' => $n,
				'format'         => $format,
			)
		);
	}

	/**
	 * Import HL7 v2.x message (ORU^R01-style OBX) into lab results and optional medical record row.
	 *
	 * Body: raw HL7 text (Content-Type: text/plain) or JSON { "hl7": "MSH|..." }.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function import_hl7_lab_results( $request ) {
		$pet_id = absint( $request['pet_id'] );
		$ok     = $this->validate_pet_route( $pet_id );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}

		$body = $request->get_body();

		$hl7_param = $request->get_param( 'hl7' );
		if ( is_string( $hl7_param ) && '' !== $hl7_param ) {
			$body = $hl7_param;
		}

		$params_json = $request->get_json_params();
		if ( ( ! is_string( $body ) || '' === trim( $body ) ) && is_array( $params_json ) && isset( $params_json['hl7'] ) && is_string( $params_json['hl7'] ) ) {
			$body = $params_json['hl7'];
		}
		if ( ! is_string( $body ) ) {
			$body = '';
		}

		$result = KennelFlow_Vet_HL7_Ingest::import_lab_results(
			$pet_id,
			$body,
			array(
				'actor_user_id' => get_current_user_id(),
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response(
			array_merge(
				array( 'pet_id' => $pet_id ),
				$result
			)
		);
	}

	/**
	 * Get one lab result row.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_lab_result( $request ) {
		$pet_id = absint( $request['pet_id'] );
		$ok     = $this->validate_pet_route( $pet_id );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$id  = absint( $request['id'] );
		$row = KennelFlow_Vet_EMR_Lab_Results::get( $id );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		if ( null === $row || absint( $pet_id ) !== (int) $row['pet_post_id'] ) {
			return new WP_Error( 'kfvet_not_found', __( 'Record not found.', 'kennelflow-vet' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response( $row );
	}

	/**
	 * Upload a file into the protected medical directory (multipart field: file).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function upload_medical_file( $request ) {
		$pet_id = absint( $request['pet_id'] );
		$ok     = $this->validate_pet_route( $pet_id );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}

		$files = $request->get_file_params();
		if ( empty( $files['file'] ) || ! is_array( $files['file'] ) ) {
			return new WP_Error(
				'kfvet_no_file',
				__( 'Missing file; use multipart field name "file".', 'kennelflow-vet' ),
				array( 'status' => 400 )
			);
		}

		$result = KennelFlow_Vet_Protected_Uploads::handle_upload_for_pet( $files['file'], $pet_id );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$res = rest_ensure_response( $result );
		$res->set_status( 201 );
		return $res;
	}
}
