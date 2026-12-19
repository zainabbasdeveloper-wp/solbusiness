<?php
/**
 * Search Console fixes (v2.37.0), from the Coverage and Performance reports of 7 Dec 2026 and a check of every
 * page in the sitemap and the report.
 *
 * 1. Pages that aren't for search are out of the sitemap and marked noindex: cart, checkout, my account,
 *    the MailPoet subscription pages, the author archive (it repeats the blog) and the "Uncategorized" shop
 *    category. The sitemap listed pages Google was told not to index.
 * 2. The payment form page had no title ("- Sol Business Consultant" in Google); it gets a title and description.
 * 3. Addresses that are "Not found (404)" and have a clear new home are sent there (301). Only 404s are redirected.
 */

defined( 'ABSPATH' ) || exit;

/* 1. Not for search. */

/** IDs of pages that are never search results. */
function sol_sc_hidden_page_ids() {
	$ids = array();
	if ( function_exists( 'wc_get_page_id' ) ) {
		foreach ( array( 'cart', 'checkout', 'myaccount' ) as $p ) {
			$id = (int) wc_get_page_id( $p );
			if ( $id > 0 ) {
				$ids[] = $id;
			}
		}
	}
	// Transactional pages (v2.41.0): the service payment form and the after-payment page.
	foreach ( array( wp_parse_url( function_exists( 'sol_payment_url' ) ? sol_payment_url() : '/sol-service-payment-form/', PHP_URL_PATH ), '/after-payment/' ) as $path ) {
		$page = $path ? get_page_by_path( trim( (string) $path, '/' ) ) : null;
		if ( $page ) {
			$ids[] = (int) $page->ID;
		}
	}
	return array_values( array_unique( (array) apply_filters( 'sol_sc_hidden_page_ids', $ids ) ) );
}

/** True on a page that is never a search result. */
function sol_sc_is_hidden() {
	if ( is_admin() ) {
		return false;
	}
	if ( is_page( sol_sc_hidden_page_ids() ) || is_author() || is_singular( 'mailpoet_page' ) || isset( $_GET['mailpoet_page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		return true;
	}
	return is_tax( 'product_cat', 'uncategorized' ) || is_category( 'uncategorized' );
}

add_filter( 'wpseo_robots', function ( $robots ) {
	return sol_sc_is_hidden() ? 'noindex, follow' : $robots;
}, 30 );
add_filter( 'wp_robots', function ( $robots ) {
	if ( sol_sc_is_hidden() ) {
		$robots['noindex'] = true;
		$robots['follow']  = true;
		unset( $robots['index'] );
	}
	return $robots;
}, 30 );

add_filter( 'wpseo_exclude_from_sitemap_by_post_ids', function ( $ids ) {
	return array_merge( (array) $ids, sol_sc_hidden_page_ids() );
}, 30 );
add_filter( 'wpseo_sitemap_exclude_post_type', function ( $excluded, $post_type ) {
	return 'mailpoet_page' === $post_type ? true : $excluded;
}, 10, 2 );
add_filter( 'wpseo_sitemap_exclude_author', '__return_empty_array' );
add_filter( 'wpseo_exclude_from_sitemap_by_term_ids', function ( $ids ) {
	foreach ( array( 'product_cat', 'category' ) as $tax ) {
		$t = get_term_by( 'slug', 'uncategorized', $tax );
		if ( $t ) {
			$ids = array_merge( (array) $ids, array( (int) $t->term_id ) );
		}
	}
	return $ids;
}, 30 );
// WordPress's own sitemap, if Yoast is ever switched off.
add_filter( 'wp_sitemaps_add_provider', function ( $provider, $name ) {
	return 'users' === $name ? false : $provider;
}, 10, 2 );
add_filter( 'wp_sitemaps_posts_query_args', function ( $args, $post_type ) {
	if ( 'page' === $post_type ) {
		$args['post__not_in'] = array_merge( isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array(), sol_sc_hidden_page_ids() );
	}
	return $args;
}, 20, 2 );

/* 2. The payment form page. */

function sol_sc_is_payment_page() {
	if ( ! is_page() ) {
		return false;
	}
	$path = trim( (string) wp_parse_url( sol_payment_url(), PHP_URL_PATH ), '/' );
	$here = trim( (string) wp_parse_url( get_permalink( get_queried_object_id() ), PHP_URL_PATH ), '/' );
	return '' !== $path && $path === $here;
}

function sol_sc_payment_title() {
	return 'Make a Service Payment | ' . sol_seo_brand();
}

add_filter( 'wpseo_title', function ( $title ) {
	if ( ! sol_sc_is_payment_page() ) {
		return $title;
	}
	$own = trim( wp_strip_all_tags( (string) get_the_title( get_queried_object_id() ) ) );
	return '' === $own || 0 === strpos( trim( (string) $title ), '-' ) ? sol_sc_payment_title() : $title;
}, 30 );
add_filter( 'pre_get_document_title', function ( $title ) {
	return sol_sc_is_payment_page() && '' === trim( (string) get_the_title( get_queried_object_id() ) ) ? sol_sc_payment_title() : $title;
}, 30 );
add_filter( 'wpseo_opengraph_title', function ( $title ) {
	return sol_sc_is_payment_page() && 0 === strpos( trim( (string) $title ), '-' ) ? sol_sc_payment_title() : $title;
}, 30 );
add_filter( 'wpseo_metadesc', function ( $desc ) {
	return sol_sc_is_payment_page() && '' === trim( (string) $desc ) ? 'Pay for a service agreed with the SOL team: choose the service, enter the agreed amount (GST included) and pay securely online.' : $desc;
}, 30 );

foreach ( array( 'wpseo_opengraph_desc', 'wpseo_twitter_description' ) as $sol_hook ) {
	add_filter( $sol_hook, function ( $desc ) {
		$d = trim( wp_strip_all_tags( (string) $desc ) );
		return sol_sc_is_payment_page() && ( strlen( $d ) < 70 || preg_match( '/^[-–—]/u', $d ) ) ? 'Pay for a service agreed with the SOL team: choose the service, enter the agreed amount (GST included) and pay securely online.' : $desc;
	}, 260 );
}
unset( $sol_hook );
// The page's own title is empty, so its heading would be blank.
add_filter( 'the_title', function ( $title, $id = 0 ) {
	if ( is_admin() || '' !== trim( (string) $title ) || ! $id || (int) $id !== (int) get_queried_object_id() || ! sol_sc_is_payment_page() ) {
		return $title;
	}
	return 'Make a Service Payment';
}, 20, 2 );

/* 3. Addresses Google finds as 404 that have a clear new home. */

/** Where a missing address should go, or ''. $path starts with "/". */
function sol_sc_new_home( $path ) {
	$host = preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	// A second address stuck on the end: …/https:/solbusinessconsultant.com.au/page/ (servers merge "//" into "/").
	if ( $host && preg_match( '#/https?:/+(?:www\.)?' . preg_quote( $host, '#' ) . '(/.*)?$#i', $path, $m ) ) {
		return home_url( isset( $m[1] ) && '' !== $m[1] ? $m[1] : '/' );
	}
	// Old course pages (LearnPress): the matching course where there is one, else the course shop.
	if ( preg_match( '#^/(?:courses|lessons|course|lesson)(?:/|$)#i', $path ) ) {
		$map = (array) apply_filters( 'sol_sc_course_map', array(
			'ndis-support-coordinator-training-level-1' => '/product/ndis-support-training-level-1/',
			'ndis-support-coordinator-training-level-2' => '/product/ndis-support-training-level-2/',
			'ndis-support-coordinator-training-level-3' => '/product/ndis-support-workers-training-level-3/',
		) );
		foreach ( $map as $old => $new ) {
			if ( false !== stripos( $path, '/' . $old ) ) {
				return home_url( $new );
			}
		}
		return home_url( '/training-courses/' );
	}
	return '';
}

add_action( 'template_redirect', function () {
	if ( ! is_404() ) {
		return;
	}
	$path = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$to   = $path ? sol_sc_new_home( $path ) : '';
	if ( $to && untrailingslashit( $to ) !== untrailingslashit( home_url( $path ) ) ) {
		wp_safe_redirect( $to, 301, 'SOL' );
		exit;
	}
}, 1 );

/* 4. Home page title and description short enough for Google (title ≤ 60, description ≤ 155 characters). */

function sol_sc_home_seo() {
	return (array) apply_filters( 'sol_sc_home_seo', array(
		'title' => 'SOL Business Consultant | NDIS Registration & Consulting',
		'desc'  => 'NDIS registration preparation and business consultancy in Glenroy, VIC: company and ABN/GST registration, bookkeeping, BAS, payroll and websites.',
	) );
}

foreach ( array( 'wpseo_title', 'wpseo_opengraph_title', 'wpseo_twitter_title', 'pre_get_document_title' ) as $sol_hook ) {
	add_filter( $sol_hook, function ( $title ) {
		$seo = sol_sc_home_seo();
		return is_front_page() && ! empty( $seo['title'] ) ? $seo['title'] : $title;
	}, 120 );
}
foreach ( array( 'wpseo_metadesc', 'wpseo_opengraph_desc', 'wpseo_twitter_description' ) as $sol_hook ) {
	add_filter( $sol_hook, function ( $desc ) {
		$seo = sol_sc_home_seo();
		return is_front_page() && ! empty( $seo['desc'] ) ? $seo['desc'] : $desc;
	}, 120 );
}
unset( $sol_hook );
// Without Yoast the theme prints the description itself.
add_filter( 'sol_meta_description', function ( $desc ) {
	$seo = sol_sc_home_seo();
	return is_front_page() && ! empty( $seo['desc'] ) ? $seo['desc'] : $desc;
} );

/* 5. Length guard for every page, now and later: Google shows about 60 characters of a title and 155 of a description. */

/** Approved descriptions for pages whose Yoast text is too long or out of date, by path. */
function sol_sc_page_descriptions() {
	return (array) apply_filters( 'sol_sc_page_descriptions', array(
		'/about/' => 'SOL Business Consultant Pty Ltd is an independent business consultancy in Glenroy, Victoria, helping small businesses and disability service providers.',
	) );
}

function sol_sc_current_path() {
	return '/' . ltrim( trailingslashit( (string) wp_parse_url( add_query_arg( array() ), PHP_URL_PATH ) ), '/' );
}

/** A title of at most $max characters: drop " | …" parts from the end, then a trailing "(…)", then cut at a word. */
function sol_sc_fit_title( $title, $max = 60 ) {
	$t = trim( preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( (string) $title ), ENT_QUOTES, 'UTF-8' ) ) );
	if ( '' === $t || mb_strlen( $t ) <= $max ) {
		return $title;
	}
	$parts = array_map( 'trim', explode( '|', $t ) );
	$brand = strtolower( sol_seo_brand() );
	while ( mb_strlen( $t ) > $max && count( $parts ) > 1 ) {
		// Drop the last part, unless only the brand would be left: then drop the brand at the front.
		$rest = array_slice( $parts, 0, -1 );
		$parts = ( 1 === count( $rest ) && strtolower( $rest[0] ) === $brand ) ? array_slice( $parts, 1 ) : $rest;
		$t     = implode( ' | ', $parts );
	}
	if ( mb_strlen( $t ) > $max ) {
		$t = trim( preg_replace( '/\s*\([^()]*\)\s*$/', '', $t ) );
	}
	if ( mb_strlen( $t ) > $max ) {
		$t = rtrim( preg_replace( '/\s+\S*$/u', '', mb_substr( $t, 0, $max + 1 ) ), ' ,;:–—-|' );
	}
	return $t;
}

/** A description of at most $max characters, cut at a word. */
function sol_sc_fit_desc( $desc, $max = 155 ) {
	$d = trim( preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( (string) $desc ), ENT_QUOTES, 'UTF-8' ) ) );
	$own = sol_sc_page_descriptions();
	$here = sol_sc_current_path();
	if ( isset( $own[ $here ] ) && ! is_front_page() ) {
		$d = $own[ $here ];
	}
	if ( mb_strlen( $d ) <= $max ) {
		return '' === $d ? $desc : $d;
	}
	return function_exists( 'sol_seo_clip' ) ? sol_seo_clip( $d, $max ) : mb_substr( $d, 0, $max - 1 ) . '…';
}

foreach ( array( 'wpseo_title', 'pre_get_document_title' ) as $sol_hook ) {
	add_filter( $sol_hook, 'sol_sc_fit_title', 200 );
}
foreach ( array( 'wpseo_metadesc', 'sol_meta_description' ) as $sol_hook ) {
	add_filter( $sol_hook, 'sol_sc_fit_desc', 200 );
}
unset( $sol_hook );

/* ---------- 6. Brand spelling in titles (v2.39.0) ----------
 * Some page titles say "Sol Business Consultant". Google shows the brand as written, so every title,
 * share title and site name uses "SOL Business Consultant", the same as the Google Business Profile. */
function sol_sc_brand_case( $text ) {
	return is_string( $text ) ? preg_replace( '/\bSol Business Consultant\b/', 'SOL Business Consultant', $text ) : $text;
}
foreach ( array( 'wpseo_title', 'wpseo_opengraph_title', 'wpseo_twitter_title', 'pre_get_document_title', 'wpseo_opengraph_site_name' ) as $sol_sc_hook ) {
	add_filter( $sol_sc_hook, 'sol_sc_brand_case', 210 );
}
unset( $sol_sc_hook );
