<?php
/**
 * Security hardening.
 *
 * @package Credera
 */

defined( 'ABSPATH' ) || exit;

// Disable the theme/plugin file editor in wp-admin.
if ( ! defined( 'DISALLOW_FILE_EDIT' ) ) {
	define( 'DISALLOW_FILE_EDIT', true );
}

// Hide the WordPress version.
remove_action( 'wp_head', 'wp_generator' );
add_filter( 'the_generator', '__return_empty_string' );

/**
 * Strip the WP version from asset URLs (theme versions are kept).
 *
 * @param string $src Asset URL.
 * @return string
 */
function cs_strip_wp_version( $src ) {
	if ( $src && strpos( $src, 'ver=' . get_bloginfo( 'version' ) ) !== false ) {
		$src = remove_query_arg( 'ver', $src );
	}
	return $src;
}
add_filter( 'style_loader_src', 'cs_strip_wp_version', 20 );
add_filter( 'script_loader_src', 'cs_strip_wp_version', 20 );

// Disable XML-RPC (common brute-force vector) and legacy discovery links.
add_filter( 'xmlrpc_enabled', '__return_false' );
remove_action( 'wp_head', 'rsd_link' );
remove_action( 'wp_head', 'wlwmanifest_link' );

/**
 * Remove the X-Pingback header.
 *
 * @param array $headers Headers.
 * @return array
 */
function cs_remove_pingback_header( $headers ) {
	unset( $headers['X-Pingback'] );
	return $headers;
}
add_filter( 'wp_headers', 'cs_remove_pingback_header' );

/**
 * Security headers for every front-end response.
 */
function cs_security_headers() {
	if ( headers_sent() ) {
		return;
	}
	header( 'X-Content-Type-Options: nosniff' );
	header( 'X-Frame-Options: SAMEORIGIN' );
	header( 'Referrer-Policy: strict-origin-when-cross-origin' );
	header( 'Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()' );
	// CSP limited to directives that cannot break plugins' inline scripts or the Stripe/PayPal redirects:
	// no framing by other sites (clickjacking), no <base> hijacking, no Flash/plugin objects.
	$csp = "frame-ancestors 'self'; base-uri 'self'; object-src 'none'";
	if ( is_ssl() ) {
		header( 'Strict-Transport-Security: max-age=31536000; includeSubDomains' );
		$csp .= '; upgrade-insecure-requests';
	}
	header( 'Content-Security-Policy: ' . $csp );
}
add_action( 'send_headers', 'cs_security_headers' );

/**
 * Generic login error so usernames can't be probed.
 *
 * @return string
 */
function cs_generic_login_error() {
	return __( 'Invalid login details. Please try again.', 'credera' );
}
add_filter( 'login_errors', 'cs_generic_login_error' );

/**
 * Block ?author=N username enumeration for visitors.
 */
function cs_block_author_enumeration() {
	if ( ! is_user_logged_in() && isset( $_GET['author'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		wp_safe_redirect( home_url( '/' ), 301 );
		exit;
	}
}
add_action( 'template_redirect', 'cs_block_author_enumeration', 1 );

/**
 * Hide the REST users endpoints from anonymous visitors.
 *
 * @param array $endpoints REST endpoints.
 * @return array
 */
function cs_restrict_user_endpoints( $endpoints ) {
	if ( ! is_user_logged_in() ) {
		unset( $endpoints['/wp/v2/users'], $endpoints['/wp/v2/users/(?P<id>[\d]+)'] );
	}
	return $endpoints;
}
add_filter( 'rest_endpoints', 'cs_restrict_user_endpoints' );

/**
 * Visitor IP (REMOTE_ADDR only — proxy headers are spoofable).
 *
 * @return string
 */
function cs_client_ip() {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '0.0.0.0';
}
