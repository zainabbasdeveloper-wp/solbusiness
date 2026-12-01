<?php
/**
 * Wording and numbers for text stored in WordPress (v2.27.0, meeting points of 1 Dec 2026).
 *
 * - SEO titles and descriptions typed in Yoast, and post titles, are shown without "Australian". Legal and
 *   official names keep it (Australian Consumer Law, Australian Privacy Principles...).
 * - Phone numbers are shown from 0 instead of +61. Links still dial +61.
 * The stored text isn't changed. The seed follows the same rules: _dev/build/content/meeting-2026-12.mjs.
 */

defined( 'ABSPATH' ) || exit;

function sol_plain_wording( $text ) {
	if ( ! is_string( $text ) || false === strpos( $text, 'Australian' ) ) {
		return $text;
	}
	$keep = '(?!Consumer Law|Privacy|Human Rights|Information Commissioner|Eastern|Business Number|Dollar|law\b|tax requirement|e-commerce requirements)';
	$text = str_replace( 'for Australian Businesses', 'for Small Businesses', $text );
	$text = preg_replace( '/\b([Aa])n Australian ' . $keep . '(?=[^aeiouAEIOUN])/', '$1 ', $text );
	$text = preg_replace_callback( '/(^|[.!?]\s+)Australian ' . $keep . '([a-z])/', function ( $m ) {
		return $m[1] . strtoupper( $m[2] );
	}, $text );
	return preg_replace( '/Australian ' . $keep . '/', '', $text );
}

foreach ( array( 'wpseo_title', 'wpseo_metadesc', 'wpseo_opengraph_title', 'wpseo_opengraph_desc', 'wpseo_twitter_title', 'wpseo_twitter_description' ) as $sol_hook ) {
	add_filter( $sol_hook, 'sol_plain_wording', 100 );
}
unset( $sol_hook );

add_filter( 'the_title', function ( $title ) {
	return is_admin() ? $title : sol_plain_wording( $title );
} );

/** "+61 460 003 494" or "+61460003494" → "0460 003 494". Other text is returned unchanged. */
function sol_local_phone( $number ) {
	$n = preg_replace( '/[^0-9+]/', '', (string) $number );
	if ( preg_match( '/^(?:\+61|0)(4\d{2})(\d{3})(\d{3})$/', $n, $m ) ) {
		return '0' . $m[1] . ' ' . $m[2] . ' ' . $m[3];
	}
	return $number;
}
