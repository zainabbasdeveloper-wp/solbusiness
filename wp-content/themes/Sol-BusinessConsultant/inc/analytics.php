<?php
/**
 * Google Analytics 4 (Google tag, gtag.js), v2.38.0.
 *
 * - Loads right after the consent default in inc/setup.php, so nothing is stored until the
 *   visitor clicks Accept on the cookie banner (Google consent mode).
 * - Not loaded for logged-in staff (anyone who can edit posts), so their visits aren't counted.
 * - A successful form (?sol_sent=<form>) is sent as a generate_lead event.
 * Change the ID with define( 'SOL_GA4_ID', 'G-…' ) in wp-config.php, or '' to switch it off.
 */

defined( 'ABSPATH' ) || exit;

function sol_ga4_id() {
	$id = defined( 'SOL_GA4_ID' ) ? SOL_GA4_ID : 'G-JHT6NE4M4P';
	$id = (string) apply_filters( 'sol_ga4_id', $id );
	return preg_match( '/^G-[A-Z0-9]{4,16}$/', $id ) ? $id : '';
}

function sol_ga4_active() {
	if ( is_admin() || '' === sol_ga4_id() || is_customize_preview() ) {
		return false;
	}
	return ! ( is_user_logged_in() && current_user_can( 'edit_posts' ) );
}

add_action( 'wp_head', function () {
	if ( ! sol_ga4_active() ) {
		return;
	}
	$id = sol_ga4_id();
	echo '<script async src="https://www.googletagmanager.com/gtag/js?id=' . esc_attr( $id ) . '"></script>' . "\n";
	echo "<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config'," . wp_json_encode( $id ) . ");";
	$sent = isset( $_GET['sol_sent'] ) ? sanitize_key( wp_unslash( $_GET['sol_sent'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	if ( '' !== $sent ) {
		echo "gtag('event','generate_lead'," . wp_json_encode( array( 'form_type' => $sent ) ) . ');';
	}
	echo "</script>\n";
}, 3 );

add_filter( 'wp_resource_hints', function ( $urls, $type ) {
	if ( 'preconnect' === $type && sol_ga4_active() ) {
		$urls[] = 'https://www.googletagmanager.com';
	}
	return $urls;
}, 10, 2 );
