<?php
/**
 * Fix legacy and mistaken EMR admin URLs when menus live under KennelFlow Hub.
 *
 * When {@see KennelFlow_Vet_Pet_Types::admin_clinical_parent_slug()} is `kennelflow-hub` (or any
 * parent other than `edit.php?post_type=kf_pet`), links such as
 * `admin.php?post_type=kf_pet&page=kennelflow-vet-patient-history` or
 * `edit.php?post_type=kf_pet&page=kennelflow-vet-patient-history` are invalid and WordPress
 * shows “Cannot load …”. The canonical form is `admin.php?page=kennelflow-vet-patient-history&pet_id=…`.
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KennelFlow_Vet_Admin_Legacy_Urls
 */
class KennelFlow_Vet_Admin_Legacy_Urls {

	/**
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'redirect_misrouted_emr_request' ), 0 );
	}

	/**
	 * If both `post_type` and a KennelFlow Vet EMR `page` are present on admin.php or edit.php,
	 * and EMR is not registered under that edit screen, redirect to the Hub-style URL (no `post_type`).
	 *
	 * @return void
	 */
	public static function redirect_misrouted_emr_request() {
		if ( ! is_user_logged_in() || wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Legacy bookmarked admin URLs; inputs sanitized and constrained to allowlisted EMR pages (no state change).
		if ( ! isset( $_GET['post_type'], $_GET['page'] ) ) {
			return;
		}

		$pt   = sanitize_key( wp_unslash( $_GET['post_type'] ) );
		$page = sanitize_key( wp_unslash( $_GET['page'] ) );

		if ( ! function_exists( 'ltkf_get_pet_post_type' ) || ltkf_get_pet_post_type() !== $pt ) {
			return;
		}
		if ( ! in_array( $page, self::emr_page_slugs(), true ) ) {
			return;
		}

		$parent     = KennelFlow_Vet_Pet_Types::admin_clinical_parent_slug();
		$valid_edit = 'edit.php?post_type=' . $pt;
		$under_edit = ( (string) $valid_edit === (string) $parent );
		global $pagenow;
		$pn = isset( $pagenow ) ? (string) $pagenow : '';
		if ( 'admin.php' !== $pn && 'edit.php' !== $pn ) {
			return;
		}
		// If EMR is under the pet list, `edit.php?post_type&page=` (or the matching admin request) is valid; do not redirect.
		if ( $under_edit ) {
			return;
		}
		// Build canonical: admin.php?page=…&pet_id=…
		$q = array( 'page' => $page );
		if ( isset( $_GET['pet_id'] ) ) {
			$pet_id = absint( wp_unslash( $_GET['pet_id'] ) );
			if ( $pet_id > 0 ) {
				$q['pet_id'] = (string) $pet_id;
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$dest = add_query_arg( $q, admin_url( 'admin.php' ) );
		wp_safe_redirect( $dest, 302 );
		exit;
	}

	/**
	 * EMR page slugs registered in {@see KennelFlow_Vet_Admin_EMR_Pages::register_menus()}.
	 *
	 * @return string[]
	 */
	protected static function emr_page_slugs() {
		return array(
			'kennelflow-vet-emr-vaccinations',
			'kennelflow-vet-emr-soap',
			'kennelflow-vet-emr-clinical',
			'kennelflow-vet-patient-history',
			'kennelflow-vet-emr-lab-import',
		);
	}
}
