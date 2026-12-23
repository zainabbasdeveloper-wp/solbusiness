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
 * 7. One training page: the shop page /training-courses/ points Google (canonical) to /training-2/, the full page.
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
	return 'website'; // pages and products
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

/* 7. One training page. /training-courses/ is the WooCommerce shop page (a shorter list of the same
 *    courses), so it keeps working for the cart, but Google is told /training-2/ is the page to show. */
function sol_full_training_url() {
	$full = get_page_by_path( 'training-2' );
	return $full && 'publish' === $full->post_status ? get_permalink( $full ) : '';
}
add_filter( 'wpseo_canonical', function ( $url ) {
	if ( function_exists( 'is_shop' ) && is_shop() && sol_full_training_url() ) {
		return sol_full_training_url();
	}
	return $url;
}, 20 );
add_filter( 'wpseo_exclude_from_sitemap_by_post_ids', function ( $ids ) {
	$shop = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'shop' ) : 0;
	if ( $shop > 0 && sol_full_training_url() ) {
		$ids[] = $shop;
	}
	return $ids;
} );

// Yoast also lists the shop as the "products" archive, which the filter above doesn't reach.
add_filter( 'wpseo_sitemap_post_type_archive_link', function ( $link, $post_type ) {
	return 'product' === $post_type && sol_full_training_url() ? false : $link;
}, 20, 2 );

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
		'<small>Rank higher on Google</small>'       => '<small>Be found on Google</small>',
		'Rank higher on Google with keyword research' => 'Get found on Google with keyword research',
		// The home page has no #contact section: send the "Get Audit-Ready Now" button to the contact page.
		'href="https://solbusinessconsultant.com.au/#contact"' => 'href="https://solbusinessconsultant.com.au/contact/"',
		// Marketing consent is separate from the download (Spam Act): the resource is sent either way.
		'Send me this resource and relevant SOL updates. I can unsubscribe at any time.' => 'Optional: also send me occasional SOL updates. I can unsubscribe at any time.',
		// Training access is lifetime (owner decision, 19 Dec 2026).
		'Individual learners have email support throughout their 6-month access period.'          => 'Individual learners have lifetime access and email support.',
		'self-paced, with 6 months of access.'                             => 'self-paced, with lifetime access.',
		'<dt>6</dt><dd>Months Access</dd>'           => '<dt>Lifetime</dt><dd>Access</dd>',
		'<dt>12</dt><dd>Training Modules</dd>'       => '<dt>25</dt><dd>Training Modules</dd>',
		'>Sol Services<'                             => '>SOL Services<',
		'Sol Business Consultant'                    => 'SOL Business Consultant',
		'Optimization checklist'                     => 'Optimisation checklist',
		'Standard support is Monday-Friday 9 AM-5 PM AEST' => 'Standard support is Monday-Friday 8:30 AM-5:30 PM AEST',
		'Standard support is Monday–Friday 9 AM–5 PM AEST' => 'Standard support is Monday–Friday 8:30 AM–5:30 PM AEST',
	) );
	// Marketing package prices are ex GST (10% is added at checkout), so say so wherever they are shown.
	$fixed = preg_replace( '#(\$(?:499|999|2,499)(?:</strong><span class="sol-package__period">)?/mo)(?=</(?:span|strong)>)#', '$1 + GST', $html );
	$html  = is_string( $fixed ) ? $fixed : $html;
	if ( function_exists( 'sol_bundle_fix_html' ) ) {
		$html = sol_bundle_fix_html( $html );
	}
	// Visible option text only; the option value stays as the form expects it.
	$html = preg_replace( '#(<option value="Search Engine Optimization">\s*)Search Engine Optimization#', '$1Search Engine Optimisation', $html );
	// WooCommerce HTML-escapes its structured data, so "Q&A" reaches Google as "Q&amp;A". Same characters, JSON-escaped.
	$fixed = preg_replace_callback( '#(<script type="application/ld\+json">)(.*?)(</script>)#s', function ( $m ) {
		return $m[1] . strtr( $m[2], array( '&amp;' => '\u0026', '&lt;' => '\u003C', '&gt;' => '\u003E' ) ) . $m[3];
	}, $html );
	$html  = is_string( $fixed ) ? $fixed : $html;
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

/* 9. Schema page names follow the same title rules (brand "SOL", no "Australian", AU spelling). */
add_filter( 'wpseo_schema_webpage', function ( $d ) {
	if ( ! empty( $d['name'] ) && is_string( $d['name'] ) ) {
		$n = function_exists( 'sol_plain_wording' ) ? sol_plain_wording( $d['name'] ) : $d['name'];
		$n = function_exists( 'sol_sc_brand_case' ) ? sol_sc_brand_case( $n ) : $n;
		$d['name'] = trim( preg_replace( '/\s{2,}/', ' ', sol_au_spelling( $n ) ) );
	}
	return $d;
}, 20 );

/* 10. NDIS packages are sold as two products each (pay in full / engagement payment) with the same text,
 *     so their descriptions say which payment option the page is for. */
function sol_payment_option_prefix() {
	if ( ! function_exists( 'is_product' ) || ! is_product() ) {
		return '';
	}
	$slug = (string) get_post_field( 'post_name', get_queried_object_id() );
	if ( false !== strpos( $slug, 'pay-in-full' ) ) {
		return 'Pay in full. ';
	}
	if ( preg_match( '/-(\d{2})-engagement-payment/', $slug, $m ) ) {
		return $m[1] . '% engagement payment. ';
	}
	return '';
}
foreach ( array( 'wpseo_metadesc', 'wpseo_opengraph_desc', 'wpseo_twitter_description' ) as $sol_af_hook ) {
	add_filter( $sol_af_hook, function ( $desc ) {
		$pre = sol_payment_option_prefix();
		if ( '' === $pre || '' === trim( (string) $desc ) || 0 === strpos( (string) $desc, $pre ) ) {
			return $desc;
		}
		$d = $pre . trim( wp_strip_all_tags( (string) $desc ) );
		return function_exists( 'sol_seo_clip' ) ? sol_seo_clip( $d, 155 ) : $d;
	}, 250 );
}
unset( $sol_af_hook );

