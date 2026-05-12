/**
 * Vet Press admin AJAX helpers.
 *
 * Localized object: `kennelflowVetAjax` (see KennelFlow_Vet_Admin::enqueue_admin_scripts).
 * Hub ping: POST to admin-ajax.php with action=kennelflowVetAjax.action, nonce=kennelflowVetAjax.nonce.
 * Response: wp_send_json_success payload from KennelFlow_Vet_Ajax::handle_hub_ping().
 */
/* global kennelflowVetAjax */
