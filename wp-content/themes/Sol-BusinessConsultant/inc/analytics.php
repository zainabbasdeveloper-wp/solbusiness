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
	// Conversion clicks (v2.40.0): calls, WhatsApp, email, booking, quizzes, Pay Now, checkout and social links.
	echo "document.addEventListener('click',function(e){var a=e.target.closest&&e.target.closest('a[href]');if(!a)return;var h=a.getAttribute('href')||'',n='';"
		. "if(/^tel:/i.test(h))n='phone_click';else if(/wa\\.me|whatsapp/i.test(h))n='whatsapp_click';else if(/^mailto:/i.test(h))n='email_click';"
		. "else if(/sol-service-payment-form/.test(h))n='pay_now_click';else if(/book-consultation/.test(h))n='book_consultation_click';"
		. "else if(/readiness-quiz|readiness-calculator/.test(h))n='quiz_click';else if(/add-to-cart|\\/checkout\\//.test(h))n='begin_checkout_click';"
		. "else if(/facebook\\.com|linkedin\\.com/i.test(h))n='social_click';if(!n)return;"
		. "gtag('event',n,{link_url:h.slice(0,200),link_text:(a.textContent||'').trim().slice(0,80),page_path:location.pathname,transport_type:'beacon'});},true);";
	echo "</script>\n";
}, 3 );

add_filter( 'wp_resource_hints', function ( $urls, $type ) {
	if ( 'preconnect' === $type && sol_ga4_active() ) {
		$urls[] = 'https://www.googletagmanager.com';
	}
	return $urls;
}, 10, 2 );
