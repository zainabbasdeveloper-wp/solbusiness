<?php
/**
 * SEO / UX audit fixes (v2.40.0, audit of Dec 2026). Each item was checked on the live site first.
 *
 * 1. Page language is Australian English (en-AU), matching og:locale en_AU.
 * 2. No generator tags (they only show the WordPress and WooCommerce versions).
 * 3. og:type "website" on pages, "article" only on blog posts.
 * 4. A Twitter/X description that is a short label is replaced by the page's meta description.
 * 5. Basic security headers.
 * 6. Australian spelling "Optimisation" in titles and visible text (the address stays /search-engine-optimization/).
 * 7. One training page: /training-courses/ (a shorter copy) redirects to /training-2/, the full page the menu uses.
 * 8. Text fixes in stored content: one module count (25), no repeated trust pill,
 *    and logged-in app links in the footer marked nofollow.
 */

defined( 'ABSPATH' ) || exit;

/* 1. Language */
add_filter( 'language_attributes', function ( $out ) {
	return str_replace( array( 'lang="en-US"', 'lang="en"' ), 'lang="en-AU"', $out );
} );

/* 2. Generator tags */
remove_action( 'wp_head', 'wp_generator' );
add_filter( 'the_generator', '__return_empty_string' );
add_action( 'init', function () {
	remove_filter( 'get_the_generator_html', 'wc_generator_tag', 10 );
	remove_filter( 'get_the_generator_xhtml', 'wc_generator_tag', 10 );
}, 20 );

/* 3. og:type */
add_filter( 'wpseo_opengraph_type', function ( $type ) {
	if ( is_singular( 'post' ) ) {
		return 'article';
	}
	if ( function_exists( 'is_product' ) && is_product() ) {
		return $type;
	}
	return 'website';
}, 20 );

/* 4. Twitter/X description */
add_filter( 'wpseo_twitter_description', function ( $desc ) {
	if ( strlen( wp_strip_all_tags( (string) $desc ) ) >= 70 ) {
		return $desc;
	}
	$meta = '';
	if ( function_exists( 'YoastSEO' ) ) {
		$meta = (string) YoastSEO()->meta->for_current_page()->description;
	}
	return $meta ? $meta : $desc;
}, 220 );

/* 5. Security headers */
add_action( 'send_headers', function () {
	if ( headers_sent() || is_admin() ) {
		return;
	}
	header( 'X-Content-Type-Options: nosniff' );
	header( 'Referrer-Policy: strict-origin-when-cross-origin' );
	header( 'X-Frame-Options: SAMEORIGIN' );
	if ( is_ssl() ) {
		header( 'Strict-Transport-Security: max-age=31536000' );
	}
} );

/* 6. Australian spelling */
function sol_au_spelling( $text ) {
	return is_string( $text ) ? str_replace( array( 'Search Engine Optimization', 'search engine optimization' ), array( 'Search Engine Optimisation', 'search engine optimisation' ), $text ) : $text;
}
foreach ( array( 'wpseo_title', 'wpseo_opengraph_title', 'wpseo_twitter_title', 'pre_get_document_title', 'wpseo_metadesc', 'wpseo_opengraph_desc', 'wpseo_twitter_description' ) as $sol_af_hook ) {
	add_filter( $sol_af_hook, 'sol_au_spelling', 230 );
}
unset( $sol_af_hook );
add_filter( 'the_title', function ( $title ) {
	return is_admin() ? $title : sol_au_spelling( $title );
}, 20 );

/* 7. One training page */
add_action( 'template_redirect', function () {
	if ( ! is_page( 'training-courses' ) ) {
		return;
	}
	$full = get_page_by_path( 'training-2' );
	if ( $full && 'publish' === $full->post_status ) {
		wp_safe_redirect( get_permalink( $full ), 301 );
		exit;
	}
}, 2 );
// ...and the sitemap lists only the full page.
add_filter( 'wpseo_exclude_from_sitemap_by_post_ids', function ( $ids ) {
	$copy = get_page_by_path( 'training-courses' );
	$full = get_page_by_path( 'training-2' );
	if ( $copy && $full && 'publish' === $full->post_status ) {
		$ids[] = (int) $copy->ID;
	}
	return $ids;
} );

/* 8. Text fixes in the page sent to the browser (front end only). */
function sol_audit_fix_html( $html ) {
	if ( ! is_string( $html ) || '' === $html ) {
		return $html;
	}
	$html = strtr( $html, array(
		'<span>12 learning modules</span>'           => '<span>25 learning modules</span>',
		'<li>Independent business support</li>'      => '',
		'>Search Engine Optimization<'               => '>Search Engine Optimisation<',
		'>Search Engine Optimization (SEO)<'         => '>Search Engine Optimisation (SEO)<',
		'/training-courses/"'                        => '/training-2/"',
	) );
	// Logged-in app pages (portals, dashboards, payment history) can't rank: don't pass links to them.
	return preg_replace(
		'#<a href="(https://training\.solbusinessconsultant\.com\.au/(?:client-portal|student-dashboard|portal|payment-history)[^"]*)"(?![^>]*\brel=)#',
		'<a href="$1" rel="nofollow"',
		$html
	);
}
add_action( 'template_redirect', function () {
	if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || is_feed() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return;
	}
	ob_start( 'sol_audit_fix_html' );
}, 1 );
