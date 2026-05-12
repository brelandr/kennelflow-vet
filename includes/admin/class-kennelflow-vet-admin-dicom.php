<?php
/**
 * DICOM viewer: admin assets and meta box on pet profiles.
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Admin_DICOM
 */
class KennelFlow_Vet_Admin_DICOM {

	/**
	 * Script handle for the built React bundle.
	 */
	const SCRIPT_HANDLE = 'kennelflow-vet-dicom-viewer';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'register_meta_box' ), 12, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_scripts' ), 20 );
	}

	/**
	 * Whether the current user may use the in-admin DICOM viewer.
	 *
	 * @return bool
	 */
	public static function can_view_dicom() {
		return current_user_can( KennelFlow_Vet_Capabilities::CAP_READ_EMR )
			|| current_user_can( KennelFlow_Vet_Capabilities::CAP_EDIT_EMR )
			|| current_user_can( 'manage_options' );
	}

	/**
	 * Attachment rows for this pet (DICOM / .dcm only).
	 *
	 * @param int $pet_post_id Pet post ID (kf_pet).
	 * @return array<int, array{id:int, title:string, url:string}>
	 */
	public static function get_dicom_attachments_for_pet( $pet_post_id ) {
		$pet_post_id = absint( $pet_post_id );
		if ( $pet_post_id < 1 ) {
			return array();
		}

		// phpcs:disable WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Admin list of medical files.
		$q = new WP_Query(
			array(
				'post_type'              => 'attachment',
				'post_status'            => 'inherit',
				'posts_per_page'         => 200,
				'post_parent'            => 0,
				'orderby'                => 'date',
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin-only pet attachment list.
				'meta_query'             => array(
					array(
						'key'   => KennelFlow_Vet_Protected_Uploads::META_PET_POST_ID,
						'value' => $pet_post_id,
					),
				),
			)
		);
		// phpcs:enable WordPress.WP.PostsPerPage.posts_per_page_posts_per_page

		$out = array();
		foreach ( $q->posts as $p ) {
			if ( ! $p instanceof WP_Post ) {
				continue;
			}
			$aid  = (int) $p->ID;
			$mime = get_post_mime_type( $aid );
			$file = get_attached_file( $aid );
			$ext  = $file ? strtolower( pathinfo( $file, PATHINFO_EXTENSION ) ) : '';

			$is_dicom = ( 'application/dicom' === $mime ) || ( 'dcm' === $ext );
			if ( ! $is_dicom ) {
				continue;
			}

			$url = wp_get_attachment_url( $aid );
			if ( ! $url ) {
				continue;
			}

			$title = get_the_title( $aid );
			if ( '' === (string) $title ) {
				$title = sprintf(
					/* translators: %d: attachment ID */
					__( 'Attachment %d', 'kennelflow-vet' ),
					$aid
				);
			}

			$out[] = array(
				'id'    => $aid,
				'title' => $title,
				'url'   => $url,
			);
		}

		return $out;
	}

	/**
	 * Meta box on pet edit (DICOM list + React mount).
	 *
	 * @param string  $post_type Post type.
	 * @param WP_Post $post      Post object.
	 * @return void
	 */
	public static function register_meta_box( $post_type, $post = null ) {
		unset( $post );
		if ( 'kf_pet' !== $post_type ) {
			return;
		}
		if ( ! self::can_view_dicom() ) {
			return;
		}

		add_meta_box(
			'kennelflow_vet_dicom_viewer',
			__( 'X-Ray / DICOM', 'kennelflow-vet' ),
			array( __CLASS__, 'render_meta_box' ),
			'kf_pet',
			'normal',
			'default'
		);
	}

	/**
	 * Meta box markup (React root).
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function render_meta_box( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return;
		}
		echo '<div id="kennelflow-vet-dicom-root" class="kennelflow-vet-dicom-root" aria-live="polite"></div>';
		echo '<p class="description">';
		esc_html_e( 'DICOM files uploaded from the EMR or medical uploader appear here. Use View X-Ray to open the viewer.', 'kennelflow-vet' );
		echo '</p>';
	}

	/**
	 * Cornerstone (CDN) + viewer bundle on kf_pet edit screens.
	 *
	 * @param string $hook_suffix Current admin screen.
	 * @return void
	 */
	public static function enqueue_scripts( $hook_suffix ) {
		if ( 'post.php' !== $hook_suffix && 'post-new.php' !== $hook_suffix ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'kf_pet' !== $screen->post_type ) {
			return;
		}

		if ( ! self::can_view_dicom() ) {
			return;
		}

		global $post;
		$pet_id = ( $post && isset( $post->ID ) ) ? absint( $post->ID ) : 0;

		$cornerstone_ver  = '2.6.1';
		$dicom_parser_ver = '1.8.21';
		$wado_ver         = '4.2.1';

		$vendor_dir  = KENNELFLOW_VET_PLUGIN_DIR . 'assets/vendor/cornerstone/';
		$core_path   = $vendor_dir . 'cornerstone.min.js';
		$dp_path     = $vendor_dir . 'dicomParser.min.js';
		$wado_path   = $vendor_dir . 'cornerstoneWADOImageLoader.bundle.min.js';
		$vendor_base = KENNELFLOW_VET_PLUGIN_URL . 'assets/vendor/cornerstone/';

		if ( ! is_readable( $core_path ) || ! is_readable( $dp_path ) || ! is_readable( $wado_path ) ) {
			add_action(
				'admin_notices',
				static function () {
					printf(
						'<div class="notice notice-warning"><p>%s</p></div>',
						esc_html__( 'DICOM viewer libraries are missing. From the kennelflow-vet plugin folder run: npm install && npm run vendor:cornerstone', 'kennelflow-vet' )
					);
				}
			);
			return;
		}

		wp_register_script(
			'kennelflow-vet-cornerstone-core',
			$vendor_base . 'cornerstone.min.js',
			array(),
			$cornerstone_ver,
			true
		);

		wp_register_script(
			'kennelflow-vet-dicom-parser',
			$vendor_base . 'dicomParser.min.js',
			array(),
			$dicom_parser_ver,
			true
		);

		wp_register_script(
			'kennelflow-vet-cornerstone-wado',
			$vendor_base . 'cornerstoneWADOImageLoader.bundle.min.js',
			array( 'kennelflow-vet-cornerstone-core', 'kennelflow-vet-dicom-parser' ),
			$wado_ver,
			true
		);

		wp_register_script(
			'kennelflow-vet-cornerstone-wado-init',
			KENNELFLOW_VET_PLUGIN_URL . 'assets/js/kennelflow-vet-cornerstone-wado-init.js',
			array( 'kennelflow-vet-cornerstone-wado' ),
			KENNELFLOW_VET_VERSION,
			true
		);

		$bundle = KENNELFLOW_VET_PLUGIN_DIR . 'assets/dist/dicom-viewer.js';
		$css    = KENNELFLOW_VET_PLUGIN_DIR . 'assets/dist/dicom-viewer.css';
		if ( ! is_readable( $bundle ) ) {
			add_action(
				'admin_notices',
				static function () {
					printf(
						'<div class="notice notice-warning"><p>%s</p></div>',
						esc_html__( 'DICOM viewer assets are missing. From the kennelflow-vet plugin folder run: npm install && npm run build', 'kennelflow-vet' )
					);
				}
			);
			return;
		}

		$attachments = self::get_dicom_attachments_for_pet( $pet_id );

		wp_register_script(
			self::SCRIPT_HANDLE,
			KENNELFLOW_VET_PLUGIN_URL . 'assets/dist/dicom-viewer.js',
			array( 'kennelflow-vet-cornerstone-wado-init' ),
			KENNELFLOW_VET_VERSION,
			true
		);

		wp_localize_script(
			self::SCRIPT_HANDLE,
			'kennelflowVetDicom',
			array(
				'petId'       => $pet_id,
				'attachments' => $attachments,
				'restNonce'   => wp_create_nonce( 'wp_rest' ),
				'i18n'        => array(
					'viewXRay'    => __( 'View X-Ray', 'kennelflow-vet' ),
					'close'       => __( 'Close', 'kennelflow-vet' ),
					'zoom'        => __( 'Zoom', 'kennelflow-vet' ),
					'pan'         => __( 'Pan', 'kennelflow-vet' ),
					'windowLevel' => __( 'Window / Level', 'kennelflow-vet' ),
					'zoomIn'      => __( 'Zoom in', 'kennelflow-vet' ),
					'zoomOut'     => __( 'Zoom out', 'kennelflow-vet' ),
					'noDicom'     => __( 'No DICOM files are linked to this pet yet.', 'kennelflow-vet' ),
					'viewerTitle' => __( 'DICOM viewer', 'kennelflow-vet' ),
					'loadError'   => __( 'Could not load this image. Check that the file is a valid DICOM.', 'kennelflow-vet' ),
				),
			)
		);

		wp_enqueue_script( self::SCRIPT_HANDLE );

		if ( is_readable( $css ) ) {
			wp_enqueue_style(
				'kennelflow-vet-dicom-viewer',
				KENNELFLOW_VET_PLUGIN_URL . 'assets/dist/dicom-viewer.css',
				array(),
				KENNELFLOW_VET_VERSION
			);
		}
	}
}
