<?php
/**
 * REST API surface for KennelFlow Vet (`kennelflow-vet/v1`).
 *
 * ## Outbound HTTP from PHP
 *
 * This plugin’s PHP sources do **not** perform remote HTTP calls (no `curl_*`, no `file_get_contents()` on URLs).
 * Browser/JS in this plugin talks to same-origin `admin-ajax.php` and local REST routes only. If you add outbound
 * integrations, use the WordPress HTTP API only (`wp_remote_get()`, `wp_safe_remote_post()`, etc.), always wrap the
 * response with `is_wp_error()`, validate status via `wp_remote_retrieve_response_code()` before consuming the body,
 * and JSON-decode defensively.
 *
 * ## Authentication & nonces (WP REST)
 *
 * - Logged-in cookie sessions: send `X-WP-Nonce` with the value from `wp_create_nonce( 'wp_rest' )` for same-origin JS.
 * - Integrations: Application Passwords or other authentication supported by WordPress core REST.
 * - Do **not** duplicate manual `wp_verify_nonce()` inside `permission_callback` for standard cookie REST requests;
 *   core validates the nonce when credentials are present.
 *
 * ## Public routes (anonymous `permission_callback` → true)
 *
 * Only non-sensitive catalog data: `/availability`, `/locations`, `/rooms`. Staff/pet-owner routes require capabilities
 * or logged-in ownership checks implemented per controller.
 *
 * @package KennelFlow_Vet
 */

defined( 'ABSPATH' ) || exit;
