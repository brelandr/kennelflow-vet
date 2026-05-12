/**
 * Vet Press admin AJAX helpers.
 *
 * Localized object: `vetpressAjax` (see KennelFlow_Vet_Admin::enqueue_admin_scripts).
 * Hub ping: POST to admin-ajax.php with action=vetpressAjax.action, nonce=vetpressAjax.nonce.
 * Response: wp_send_json_success payload from KennelFlow_Vet_Ajax::handle_hub_ping().
 */
/* global vetpressAjax */
