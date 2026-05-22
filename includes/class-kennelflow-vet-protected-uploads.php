<?php
/**
 * Medical attachments: non-public URLs and gated download.
 *
 * Files live under wp-content/uploads/{subdir}/ (default: kfvet-medical). Delivery is via admin-ajax.
 * On first setup this class ensures an **index.php** silencer exists in that folder (suppresses directory
 * listing on Apache, Nginx, IIS, and LiteSpeed). Separately, **.htaccess** with `Deny from all` is written
 * for Apache-compatible servers only—Nginx/IIS admins must deny direct HTTP to this path themselves.
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Protected_Uploads
 */
class KennelFlow_Vet_Protected_Uploads {

	const META_PROTECTED = '_kfvet_protected_attachment';

	/**
	 * Linked pet for owner access (optional).
	 */
	const META_PET_POST_ID = '_kfvet_medical_pet_id';

	/**
	 * Default uploads subdirectory (no leading/trailing slashes).
	 */
	const SUBDIR = 'kfvet-medical';

	const NONCE_ACTION = 'kfvet_medical_download';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_attachment_meta' ), 20 );
		add_filter( 'wp_get_attachment_url', array( __CLASS__, 'filter_attachment_url' ), 10, 2 );
		add_action( 'admin_init', array( __CLASS__, 'maybe_create_htaccess' ) );
		add_action( 'wp_ajax_kfvet_download_medical', array( __CLASS__, 'ajax_download_medical' ) );
	}

	/**
	 * MIME map for medical uploads (DICOM, etc.).
	 *
	 * @return array<string, string>
	 */
	public static function get_allowed_medical_mimes() {
		$mimes = array(
			'dcm' => 'application/dicom',
		);

		/**
		 * Filters extra MIME types allowed for KennelFlow Vet protected medical uploads.
		 *
		 * @since 0.2.0
		 *
		 * @param array<string, string> $mimes Extension => MIME.
		 */
		return (array) apply_filters( 'kfvet_allowed_medical_upload_mimes', $mimes );
	}

	/**
	 * Merge DICOM (and other medical) extensions into upload_mimes during handle_upload_for_pet.
	 *
	 * @param array<string, string> $mimes MIME list.
	 * @return array<string, string>
	 */
	public static function filter_upload_mimes_medical( $mimes ) {
		return array_merge( (array) $mimes, self::get_allowed_medical_mimes() );
	}

	/**
	 * Allow .dcm during wp_handle_upload when the server reports octet-stream.
	 *
	 * @param array        $types     File data.
	 * @param string       $file      Full path.
	 * @param string       $filename  Filename.
	 * @param array|null   $mimes     Mime types.
	 * @param string|false $real_mime Real MIME.
	 * @return array
	 */
	public static function filter_check_filetype_dicom( $types, $file, $filename, $mimes, $real_mime ) {
		unset( $file, $mimes, $real_mime );

		if ( ! empty( $types['ext'] ) && ! empty( $types['type'] ) ) {
			return $types;
		}

		if ( preg_match( '/\.dcm$/i', (string) $filename ) ) {
			return array(
				'ext'             => 'dcm',
				'type'            => 'application/dicom',
				'proper_filename' => $filename,
			);
		}

		return $types;
	}

	/**
	 * Register private attachment meta (not exposed in REST).
	 *
	 * @return void
	 */
	public static function register_attachment_meta() {
		register_post_meta(
			'attachment',
			self::META_PET_POST_ID,
			array(
				'type'              => 'integer',
				'single'            => true,
				'show_in_rest'      => false,
				'auth_callback'     => '__return_false',
				'sanitize_callback' => 'absint',
			)
		);
	}

	/**
	 * Mark an attachment as protected (call after upload to medical subtree).
	 *
	 * @param int $attachment_id Attachment ID.
	 * @param int $pet_post_id     Optional kfvet_pet ID for owner access.
	 * @return void
	 */
	public static function mark_attachment_protected( $attachment_id, $pet_post_id = 0 ) {
		$attachment_id = absint( $attachment_id );
		if ( $attachment_id < 1 ) {
			return;
		}
		update_post_meta( $attachment_id, self::META_PROTECTED, 1 );

		$pet_post_id = absint( $pet_post_id );
		$pet_pt      = $pet_post_id > 0 ? get_post_type( $pet_post_id ) : '';
		if ( $pet_post_id > 0 && ( 'kfvet_pet' === $pet_pt || 'kf_pet' === $pet_pt ) ) {
			update_post_meta( $attachment_id, self::META_PET_POST_ID, $pet_post_id );
		} else {
			delete_post_meta( $attachment_id, self::META_PET_POST_ID );
		}
	}

	/**
	 * Whether attachment is served through the gatekeeper.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return bool
	 */
	public static function is_protected_attachment( $attachment_id ) {
		$attachment_id = absint( $attachment_id );
		if ( $attachment_id < 1 ) {
			return false;
		}
		return (bool) get_post_meta( $attachment_id, self::META_PROTECTED, true );
	}

	/**
	 * Linked pet post ID for a medical attachment (0 if none).
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return int
	 */
	public static function get_attachment_pet_post_id( $attachment_id ) {
		$attachment_id = absint( $attachment_id );
		if ( $attachment_id < 1 ) {
			return 0;
		}
		return absint( get_post_meta( $attachment_id, self::META_PET_POST_ID, true ) );
	}

	/**
	 * Whether a user may download this protected attachment.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @param int $user_id       User ID (0 = current user).
	 * @return bool
	 */
	public static function user_can_access_medical_attachment( $attachment_id, $user_id = 0 ) {
		$attachment_id = absint( $attachment_id );
		$user_id       = absint( $user_id );
		if ( $user_id < 1 ) {
			$user_id = get_current_user_id();
		}
		if ( $attachment_id < 1 || $user_id < 1 ) {
			return false;
		}

		if ( user_can( $user_id, 'manage_options' ) ) {
			return true;
		}

		if ( user_can( $user_id, KennelFlow_Vet_Capabilities::CAP_READ_EMR )
			|| user_can( $user_id, KennelFlow_Vet_Capabilities::CAP_EDIT_EMR ) ) {
			return true;
		}

		$pet_id = self::get_attachment_pet_post_id( $attachment_id );
		$pet_pt = $pet_id > 0 ? get_post_type( $pet_id ) : '';
		if ( $pet_id > 0 && ( 'kfvet_pet' === $pet_pt || 'kf_pet' === $pet_pt ) ) {
			if ( 'kf_pet' === $pet_pt ) {
				$owner_id = kfvet_get_pet_owner_user_id( $pet_id );
			} else {
				$owner_id = absint( get_post_meta( $pet_id, KennelFlow_Vet_Post_Meta::PET_OWNER_USER_ID, true ) );
			}
			if ( $owner_id > 0 && (int) $user_id === $owner_id ) {
				return true;
			}
		}

		/**
		 * Filters whether a user can download a protected medical attachment.
		 *
		 * @param bool $allow           Default access.
		 * @param int  $attachment_id   Attachment ID.
		 * @param int  $user_id         User ID.
		 */
		return (bool) apply_filters( 'kfvet_user_can_access_medical_attachment', false, $attachment_id, $user_id );
	}

	/**
	 * Replace direct file URL with admin-ajax for protected files.
	 *
	 * @param string $url             URL.
	 * @param int    $attachment_id Attachment ID.
	 * @return string
	 */
	public static function filter_attachment_url( $url, $attachment_id ) {
		if ( ! self::is_protected_attachment( $attachment_id ) ) {
			return $url;
		}
		return add_query_arg(
			array(
				'action'        => 'kfvet_download_medical',
				'attachment_id' => absint( $attachment_id ),
				'_wpnonce'      => wp_create_nonce( self::NONCE_ACTION ),
			),
			admin_url( 'admin-ajax.php' )
		);
	}

	/**
	 * Create medical upload subdirectory protections: blank index.php (all servers), .htaccess (Apache).
	 *
	 * @return void
	 */
	public static function maybe_create_htaccess() {
		$dir = trailingslashit( self::get_medical_dir() );
		if ( ! wp_mkdir_p( $dir ) ) {
			return;
		}

		$index = $dir . 'index.php';
		if ( ! file_exists( $index ) ) {
			$stub = "<?php\n// Silence is golden.\n";
			global $wp_filesystem;
			if ( empty( $wp_filesystem ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
				WP_Filesystem( false, false, true );
			}
			if ( $wp_filesystem ) {
				$wp_filesystem->put_contents( $index, $stub, FS_CHMOD_FILE );
			}
			if ( ! file_exists( $index ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				if ( false !== file_put_contents( $index, $stub ) ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- mirror FS_CHMOD_FILE after direct write.
					chmod( $index, FS_CHMOD_FILE );
				}
			}
		}

		$file = $dir . '.htaccess';
		if ( file_exists( $file ) ) {
			return;
		}

		$rules = "# KennelFlow Vet — deny direct access to medical uploads\nDeny from all\n";

		global $wp_filesystem;
		if ( empty( $wp_filesystem ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem( false, false, true );
		}
		if ( $wp_filesystem ) {
			$wp_filesystem->put_contents( $file, $rules, FS_CHMOD_FILE );
		}
	}

	/**
	 * Absolute path to medical uploads directory.
	 *
	 * Filters: `kfvet_medical_upload_subdir` runs first (primary); `kennelflow_vet_medical_upload_subdir` receives the result for backward compatibility (relative path under uploads).
	 *
	 * @return string
	 */
	public static function get_medical_dir() {
		$upload = wp_upload_dir();
		$subdir = apply_filters( 'kfvet_medical_upload_subdir', self::SUBDIR );
		$subdir = apply_filters( 'kennelflow_vet_medical_upload_subdir', $subdir );
		$subdir = trim( str_replace( array( '..', '\\' ), '', (string) $subdir ), '/' );
		if ( '' === $subdir ) {
			$subdir = self::SUBDIR;
		}
		return trailingslashit( $upload['basedir'] ) . $subdir;
	}

	/**
	 * Redirect uploads to the medical subdirectory (use with wp_handle_upload).
	 *
	 * @param array $dirs Upload dir array from WordPress.
	 * @return array
	 */
	public static function filter_upload_dir_to_medical( $dirs ) {
		if ( ! is_array( $dirs ) ) {
			return $dirs;
		}

		$subdir = apply_filters( 'kfvet_medical_upload_subdir', self::SUBDIR );
		$subdir = apply_filters( 'kennelflow_vet_medical_upload_subdir', $subdir );
		$subdir = trim( str_replace( array( '..', '\\' ), '', (string) $subdir ), '/' );
		if ( '' === $subdir ) {
			$subdir = self::SUBDIR;
		}

		$dirs['subdir'] = '/' . $subdir;
		$dirs['path']   = trailingslashit( $dirs['basedir'] ) . $subdir;
		$dirs['url']    = trailingslashit( $dirs['baseurl'] ) . $subdir;

		return $dirs;
	}

	/**
	 * Upload a file into the medical directory, create an attachment, and mark it protected.
	 *
	 * @param array $file        Single file from $_FILES (name, type, tmp_name, error, size).
	 * @param int   $pet_post_id kfvet_pet post ID for owner access (optional).
	 * @return array|WP_Error {
	 *     @type int    $attachment_id Attachment post ID.
	 *     @type string $url           Gated download URL (admin-ajax).
	 *     @type string $mime_type     MIME type.
	 * }
	 */
	public static function handle_upload_for_pet( $file, $pet_post_id = 0 ) {
		if ( ! is_array( $file ) || ! isset( $file['tmp_name'] ) ) {
			return new WP_Error( 'kfvet_upload_no_file', __( 'No file was uploaded.', 'kennelflow-vet' ) );
		}

		if ( ! empty( $file['error'] ) && UPLOAD_ERR_OK !== (int) $file['error'] ) {
			return new WP_Error( 'kfvet_upload_php_error', __( 'File upload failed.', 'kennelflow-vet' ) );
		}

		$pet_post_id = absint( $pet_post_id );
		if ( $pet_post_id > 0 ) {
			$ppt = get_post_type( $pet_post_id );
			if ( ! in_array( $ppt, array( 'kfvet_pet', 'kf_pet' ), true ) ) {
				return new WP_Error( 'kfvet_bad_pet', __( 'Invalid pet.', 'kennelflow-vet' ) );
			}
		}

		self::maybe_create_htaccess();

		add_filter( 'upload_dir', array( __CLASS__, 'filter_upload_dir_to_medical' ) );
		add_filter( 'upload_mimes', array( __CLASS__, 'filter_upload_mimes_medical' ) );
		add_filter( 'wp_check_filetype_and_ext', array( __CLASS__, 'filter_check_filetype_dicom' ), 10, 5 );

		$medical_mimes = self::get_allowed_medical_mimes();
		$core_mimes    = wp_get_mime_types();
		$merged_mimes  = array_merge( $core_mimes, $medical_mimes );

		/**
		 * Filters MIME types allowed for KennelFlow_Vet_Protected_Uploads::handle_upload_for_pet (before wp_handle_upload).
		 *
		 * @since 0.2.0
		 *
		 * @param array<string, string> $merged_mimes Extension => MIME.
		 * @param array                 $file         Single file from $_FILES.
		 * @param int                   $pet_post_id  Pet post ID (0 if none).
		 */
		$merged_mimes = apply_filters( 'kfvet_handle_upload_medical_mimes', $merged_mimes, $file, $pet_post_id );

		require_once ABSPATH . 'wp-admin/includes/file.php';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations -- Core uploader.
		$upload = wp_handle_upload(
			$file,
			array(
				'test_form' => false,
				'action'    => 'kfvet_medical_upload',
				'mimes'     => $merged_mimes,
			)
		);

		remove_filter( 'wp_check_filetype_and_ext', array( __CLASS__, 'filter_check_filetype_dicom' ), 10 );
		remove_filter( 'upload_mimes', array( __CLASS__, 'filter_upload_mimes_medical' ) );
		remove_filter( 'upload_dir', array( __CLASS__, 'filter_upload_dir_to_medical' ) );

		if ( isset( $upload['error'] ) && '' !== $upload['error'] ) {
			return new WP_Error( 'kfvet_upload_error', $upload['error'] );
		}

		if ( empty( $upload['file'] ) || empty( $upload['type'] ) ) {
			return new WP_Error( 'kfvet_upload_error', __( 'Upload did not return a file path.', 'kennelflow-vet' ) );
		}

		$filename = wp_basename( $upload['file'] );
		$title    = sanitize_file_name( pathinfo( $filename, PATHINFO_FILENAME ) );

		$attachment_post = array(
			'post_mime_type' => $upload['type'],
			'post_title'     => $title ? $title : $filename,
			'post_content'   => '',
			'post_status'    => 'inherit',
			'post_author'    => get_current_user_id(),
		);

		$attach_id = wp_insert_attachment( $attachment_post, $upload['file'], 0, true );
		if ( is_wp_error( $attach_id ) ) {
			if ( file_exists( $upload['file'] ) ) {
				wp_delete_file( $upload['file'] );
			}
			return $attach_id;
		}
		if ( ! $attach_id ) {
			if ( file_exists( $upload['file'] ) ) {
				wp_delete_file( $upload['file'] );
			}
			return new WP_Error( 'kfvet_attachment_failed', __( 'Could not create attachment.', 'kennelflow-vet' ) );
		}

		$attach_id = absint( $attach_id );

		require_once ABSPATH . 'wp-admin/includes/image.php';
		$metadata = wp_generate_attachment_metadata( $attach_id, $upload['file'] );
		if ( ! is_wp_error( $metadata ) && ! empty( $metadata ) ) {
			wp_update_attachment_metadata( $attach_id, $metadata );
		}

		self::mark_attachment_protected( $attach_id, $pet_post_id );

		$url = wp_get_attachment_url( $attach_id );
		if ( ! $url ) {
			$url = '';
		}

		return array(
			'attachment_id' => $attach_id,
			'url'           => $url,
			'mime_type'     => $upload['type'],
		);
	}

	/**
	 * Stream file to authorized users.
	 *
	 * @return void
	 */
	public static function ajax_download_medical() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Nonce verified immediately; `_wpnonce` may arrive via GET on admin-ajax.
		$nonce_value = '';
		if ( isset( $_REQUEST['_wpnonce'] ) && is_string( $_REQUEST['_wpnonce'] ) ) {
			$nonce_value = sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( '' === $nonce_value || ! wp_verify_nonce( $nonce_value, self::NONCE_ACTION ) ) {
			wp_die( esc_html__( 'Invalid security token.', 'kennelflow-vet' ), '', array( 'response' => 403 ) );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Attachment ID consumed after nonce verification.
		if ( ! isset( $_GET['attachment_id'] ) ) {
			wp_die( esc_html__( 'Invalid request.', 'kennelflow-vet' ), '', array( 'response' => 400 ) );
		}

		$attachment_id = absint( wp_unslash( $_GET['attachment_id'] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( $attachment_id < 1 || ! self::is_protected_attachment( $attachment_id ) ) {
			wp_die( esc_html__( 'Not found.', 'kennelflow-vet' ), '', array( 'response' => 404 ) );
		}

		if ( ! self::user_can_access_medical_attachment( $attachment_id, get_current_user_id() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this file.', 'kennelflow-vet' ), '', array( 'response' => 403 ) );
		}

		$path = get_attached_file( $attachment_id );
		if ( ! $path || ! is_readable( $path ) ) {
			wp_die( esc_html__( 'Not found.', 'kennelflow-vet' ), '', array( 'response' => 404 ) );
		}

		$medical_base = trailingslashit( self::get_medical_dir() );
		$resolved     = wp_normalize_path( $path );
		if ( 0 !== strpos( $resolved, wp_normalize_path( $medical_base ) ) ) {
			wp_die( esc_html__( 'Not found.', 'kennelflow-vet' ), '', array( 'response' => 404 ) );
		}

		$mime = get_post_mime_type( $attachment_id );
		if ( ! $mime ) {
			$mime = 'application/octet-stream';
		}

		nocache_headers();
		header( 'Content-Type: ' . $mime );
		header( 'Content-Disposition: inline; filename="' . basename( $path ) . '"' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- binary stream.
		readfile( $path );
		exit;
	}
}
