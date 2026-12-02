<?php
/**
 * SEO gaps found in the page audit of 2 Dec 2026 (v2.32.0). Yoast stays in charge; these only fill what is empty
 * or fix what clashes. Anything typed into Yoast for a page still wins, except where noted.
 *
 * - Pages with no meta description get one: products from their short description, categories from their
 *   description or a sentence about them, other pages from their excerpt or first paragraph.
 * - Product titles longer than 60 characters end in "| SOL" instead of the full business name.
 * - Blog and shop categories no longer share titles ("NDIS Archives" was both).
 * - The course shop (/training-courses/) gets a title and description of its own, so it doesn't repeat the
 *   Training page.
 * - Empty shop categories are left out of search: noindex and out of the sitemap.
 */

defined( 'ABSPATH' ) || exit;

function sol_seo_clip( $text, $max = 155 ) {
	$text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( strip_shortcodes( (string) $text ) ) ) );
	if ( mb_strlen( $text ) <= $max ) {
		return $text;
	}
	$cut = mb_substr( $text, 0, $max - 1 );
	$cut = preg_replace( '/\s+\S*$/', '', $cut );
	return rtrim( $cut, ' ,;:–—-' ) . '…';
}

function sol_seo_brand() {
	return (string) sol_opt( 'company_name', 'SOL Business Consultant' );
}

/** The course shop page (WooCommerce shop). */
function sol_seo_is_course_shop() {
	return function_exists( 'is_shop' ) && is_shop();
}

function sol_seo_fallback_description() {
	if ( sol_seo_is_course_shop() ) {
		return 'Buy NDIS support coordinator training online: Level 1, 2 and 3 courses with self-paced lessons, quizzes and certificates. Prices include GST.';
	}
	if ( function_exists( 'is_product' ) && is_product() ) {
		$p = wc_get_product( get_queried_object_id() );
		if ( $p ) {
			$text = $p->get_short_description() ? $p->get_short_description() : $p->get_description();
			$text = sol_seo_clip( $text, 150 );
			return $text ? $text : sol_seo_clip( $p->get_name() . ' from ' . sol_seo_brand() . '. See what is included and pay securely online.' );
		}
	}
	if ( is_category() || is_tag() || ( function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() ) ) {
		$term = get_queried_object();
		if ( $term instanceof WP_Term ) {
			if ( trim( (string) $term->description ) ) {
				return sol_seo_clip( $term->description );
			}
			return 'product_cat' === $term->taxonomy
				? sol_seo_clip( $term->name . ' packages and courses from ' . sol_seo_brand() . ', with what is included, prices and secure online checkout.' )
				: sol_seo_clip( $term->name . ' articles from ' . sol_seo_brand() . ': practical guides for NDIS providers and small businesses.' );
		}
	}
	if ( is_singular() ) {
		$post = get_queried_object();
		if ( $post instanceof WP_Post ) {
			$text = has_excerpt( $post ) ? $post->post_excerpt : $post->post_content;
			$text = sol_seo_clip( preg_replace( '/<h[1-6][^>]*>.*?<\/h[1-6]>/is', ' ', (string) $text ) );
			return $text ? $text : sol_seo_clip( get_the_title( $post ) . ' — ' . sol_seo_brand() . '.' );
		}
	}
	return '';
}

foreach ( array( 'wpseo_metadesc', 'wpseo_opengraph_desc', 'wpseo_twitter_description' ) as $sol_hook ) {
	add_filter( $sol_hook, function ( $desc ) {
		if ( is_admin() ) {
			return $desc;
		}
		// The course shop always uses its own text, since it otherwise repeated the Training page word for word.
		if ( sol_seo_is_course_shop() ) {
			return sol_seo_fallback_description();
		}
		return '' !== trim( (string) $desc ) ? $desc : sol_seo_fallback_description();
	}, 110 );
}
unset( $sol_hook );

add_filter( 'wpseo_title', function ( $title ) {
	if ( is_admin() ) {
		return $title;
	}
	$brand = sol_seo_brand();
	if ( sol_seo_is_course_shop() ) {
		return 'Buy NDIS Training Courses Online: Levels 1–3 | SOL';
	}
	if ( is_category() || ( function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() ) ) {
		$term = get_queried_object();
		if ( $term instanceof WP_Term && preg_match( '/\bArchives\b/i', $title ) ) {
			$title = 'product_cat' === $term->taxonomy ? $term->name . ' Packages & Courses | SOL' : $term->name . ' Articles & Guides | SOL';
		}
	}
	if ( mb_strlen( $title ) > 60 ) {
		$short = preg_replace( '/\s*[|\-–—]\s*' . preg_quote( $brand, '/' ) . '\s*$/iu', ' | SOL', $title );
		$short = preg_replace( '/\s*[|\-–—]\s*(?:Sol Business Consultant|' . preg_quote( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), '/' ) . ')\s*$/iu', ' | SOL', $short );
		$title = $short;
	}
	return $title;
}, 120 );

/** Empty shop categories: not indexed, not in the sitemap. */
function sol_seo_empty_product_cats() {
	if ( ! taxonomy_exists( 'product_cat' ) ) {
		return array();
	}
	$counts = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false, 'fields' => 'id=>count' ) );
	if ( ! is_array( $counts ) ) {
		return array();
	}
	return array_map( 'intval', array_keys( array_filter( $counts, function ( $c ) {
		return 0 === (int) $c;
	} ) ) );
}

add_filter( 'wpseo_robots', function ( $robots ) {
	if ( function_exists( 'is_product_category' ) && is_product_category() ) {
		$term = get_queried_object();
		if ( $term instanceof WP_Term && 0 === (int) $term->count ) {
			return 'noindex, follow';
		}
	}
	return $robots;
}, 20 );

add_filter( 'wpseo_exclude_from_sitemap_by_term_ids', function ( $ids ) {
	return array_values( array_unique( array_merge( (array) $ids, sol_seo_empty_product_cats() ) ) );
} );
