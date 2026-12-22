<?php
/**
 * Structured data (JSON-LD) for every page (v2.45.0).
 *
 * Yoast prints a graph on each page and WooCommerce prints one on products. Both are built from raw settings, so they
 * disagreed with the page: old titles and descriptions, US English, "Training Courses" as the parent of every product,
 * a loading spinner as the Contact page's image and the admin login name as the blog author. This file corrects the
 * graph just before it is printed and adds the missing parts:
 *
 * - every page: the title and description Google sees, en-AU, the share image, a correct breadcrumb
 * - About, Contact, Checkout, lists and products: their specific page type
 * - service pages: a Service; package pages: a Service with its prices
 * - Training: the three courses as a list; each course product: a Course next to the Product
 * - blog, categories, services: the list of items on the page
 * - blog posts: BlogPosting, written by the business (what the page shows)
 *
 * Prices, names and course facts are read from the products themselves, so they stay right when those change.
 * Never add ratings or reviews here unless they are real and shown on the page.
 */

defined( 'ABSPATH' ) || exit;

function sol_schema_ref( $hash = '#organization' ) {
	return array( '@id' => home_url( '/' . $hash ) );
}

function sol_schema_text( $text ) {
	return trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
}

function sol_schema_money( $n ) {
	return number_format( (float) $n, 2, '.', '' );
}

/** Path of the current page without slashes ("services/payroll-services"), or ''. */
function sol_schema_path() {
	return is_page() ? (string) get_page_uri( get_queried_object_id() ) : '';
}

/** A published page as array( name, url ), or null. */
function sol_schema_page( $path ) {
	$p = get_page_by_path( $path );
	return $p && 'publish' === $p->post_status ? array( sol_schema_text( get_the_title( $p ) ), get_permalink( $p ) ) : null;
}

/** en-AU at every level of a piece (the site language setting is US English). */
function sol_schema_language( $piece ) {
	foreach ( $piece as $k => $v ) {
		if ( 'inLanguage' === $k ) {
			$piece[ $k ] = 'en-AU';
		} elseif ( is_array( $v ) ) {
			$piece[ $k ] = sol_schema_language( $v );
		}
	}
	return $piece;
}

/* ---------- Pieces ---------- */

/** The Service on a service page. */
function sol_schema_service( $url, $desc ) {
	$id   = get_queried_object_id();
	$name = sol_schema_text( get_the_title( $id ) );
	return array_filter( array(
		'@type'            => 'Service',
		'@id'              => $url . '#service',
		'name'             => $name,
		'serviceType'      => $name,
		'description'      => $desc,
		'url'              => $url,
		'image'            => sol_share_image()['url'],
		'areaServed'       => array( '@type' => 'Country', 'name' => 'Australia' ),
		'provider'         => sol_schema_ref(),
		'mainEntityOfPage' => array( '@id' => $url ),
	) );
}

/** Products whose prices are shown on a package page: path => array( service name, slugs, shows GST-inclusive price ). */
function sol_schema_packages() {
	$ndis = array( 'sol-start-ndis-registration-pay-in-full', 'sol-certified-ndis-registration-pay-in-full', 'sol-complete-ndis-registration-pay-in-full' );
	$mkt  = array( 'marketing-starter-package-per-month', 'marketing-growth-package-per-month', 'marketing-enterprise-package-per-month' );
	return (array) apply_filters( 'sol_schema_packages', array(
		'ndis-packages'      => array( 'NDIS registration support packages', $ndis, true ),
		'marketing-packages' => array( 'Digital marketing packages', $mkt, false ),
		'pricing'            => array(
			'Business consulting, NDIS registration, automation and finance support packages',
			array_merge( $ndis, array( 'automation-starter', 'automation-pro', 'monthly-finance-support-per-month', 'finance-operations-support-per-month', 'ndis-financial-pack-per-month' ) ),
			false,
		),
	) );
}

/** One package as an Offer. The price is the one shown on the page: with or without GST, and says which. */
function sol_schema_offer( $slug, $incl ) {
	$post = function_exists( 'wc_get_product' ) ? get_page_by_path( $slug, OBJECT, 'product' ) : null;
	$p    = $post && 'publish' === $post->post_status ? wc_get_product( $post->ID ) : null;
	if ( ! $p || '' === (string) $p->get_price() ) {
		return null;
	}
	$price = array(
		'@type'                 => 'UnitPriceSpecification',
		'price'                 => sol_schema_money( $incl ? wc_get_price_including_tax( $p ) : wc_get_price_excluding_tax( $p ) ),
		'priceCurrency'         => get_woocommerce_currency(),
		'valueAddedTaxIncluded' => (bool) $incl,
	);
	if ( false !== strpos( $slug, '-per-month' ) ) {
		$price['referenceQuantity'] = array( '@type' => 'QuantitativeValue', 'value' => 1, 'unitCode' => 'MON' );
	}
	return array(
		'@type'              => 'Offer',
		'name'               => trim( preg_replace( '/\s*\((?:Pay in full|per month)\)\s*$/i', '', sol_schema_text( $p->get_name() ) ) ),
		'url'                => get_permalink( $post ),
		'priceSpecification' => $price,
		'seller'             => sol_schema_ref(),
	);
}

function sol_schema_package_service( $path, $url, $desc ) {
	$all = sol_schema_packages();
	if ( ! isset( $all[ $path ] ) ) {
		return null;
	}
	list( $name, $slugs, $incl ) = $all[ $path ];
	$offers = array_values( array_filter( array_map( function ( $s ) use ( $incl ) {
		return sol_schema_offer( $s, $incl );
	}, $slugs ) ) );
	if ( ! $offers ) {
		return null;
	}
	return array(
		'@type'            => 'Service',
		'@id'              => $url . '#service',
		'name'             => $name,
		'description'      => $desc,
		'url'              => $url,
		'areaServed'       => array( '@type' => 'Country', 'name' => 'Australia' ),
		'provider'         => sol_schema_ref(),
		'offers'           => $offers,
		'mainEntityOfPage' => array( '@id' => $url ),
	);
}

/** A training level as a Course, from its Course Details. */
function sol_schema_course( $product_id ) {
	$p = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
	if ( ! $p || ! function_exists( 'sol_is_course_product' ) || ! sol_is_course_product( $product_id ) ) {
		return null;
	}
	$url      = get_permalink( $product_id );
	$duration = sol_schema_text( get_field( 'duration', $product_id ) );
	$teaches  = array_values( array_filter( array_map( 'sol_schema_text', sol_list( get_field( 'outcomes', $product_id ) ) ) ) );
	return array_filter( array(
		'@type'            => 'Course',
		'@id'              => $url . '#course',
		'name'             => sol_schema_text( $p->get_name() ),
		'description'      => sol_schema_text( get_field( 'description', $product_id ) ),
		'url'              => $url,
		'provider'         => array( '@type' => 'Organization', '@id' => home_url( '/#organization' ), 'name' => sol_opt( 'company_name', 'SOL Business Consultant' ), 'url' => home_url( '/' ) ),
		'educationalLevel' => sol_schema_text( get_field( 'badge', $product_id ) ),
		'teaches'          => $teaches,
		'inLanguage'       => 'en-AU',
		'offers'           => array(
			'@type'         => 'Offer',
			'category'      => 'Paid',
			'price'         => sol_schema_money( wc_get_price_including_tax( $p ) ),
			'priceCurrency' => get_woocommerce_currency(),
			'url'           => $url,
		),
		'hasCourseInstance' => array_filter( array(
			'@type'          => 'CourseInstance',
			'courseMode'     => 'Online',
			'courseWorkload' => $duration ? $duration . ' of self-paced learning' : '',
		) ),
	) );
}

/** ItemList of array( name, url ) rows. */
function sol_schema_list( $url, $rows ) {
	$rows = array_values( array_filter( $rows, function ( $r ) {
		return ! empty( $r[1] );
	} ) );
	if ( ! $rows ) {
		return null;
	}
	return array(
		'@type'           => 'ItemList',
		'@id'             => $url . '#list',
		'numberOfItems'   => count( $rows ),
		'itemListElement' => array_map( function ( $r, $i ) {
			return array( '@type' => 'ListItem', 'position' => $i + 1, 'name' => sol_schema_text( $r[0] ), 'url' => $r[1] );
		}, $rows, array_keys( $rows ) ),
	);
}

/** The things listed on this page, if it is a list page. */
function sol_schema_page_items() {
	global $wp_query;
	$path = sol_schema_path();
	if ( 'services' === $path ) {
		return array_map( function ( $c ) { // the same cards the page shows
			$link = (string) $c['link']['url'];
			return array( $c['title'], 0 === strpos( $link, '/' ) ? home_url( $link ) : $link );
		}, sol_cards_from_posts( 'services' ) );
	}
	if ( 'blog' === $path || is_home() ) {
		return array_map( function ( $p ) {
			return array( get_the_title( $p ), get_permalink( $p ) );
		}, get_posts( array( 'numberposts' => 24 ) ) );
	}
	if ( 'training-2' === $path && function_exists( 'sol_course_product_ids' ) ) {
		$ids = sol_course_product_ids();
	} elseif ( is_category() || ( function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() ) || ( function_exists( 'is_shop' ) && is_shop() && ! is_search() ) ) {
		$ids = wp_list_pluck( $wp_query->posts, 'ID' );
	} else {
		return array();
	}
	return array_map( function ( $id ) {
		return array( get_the_title( $id ), get_permalink( $id ) );
	}, $ids );
}

/** The page a product belongs under: its packages page, the training page or Pricing. */
function sol_schema_product_parent( $id ) {
	if ( has_term( 'ndis-registration', 'product_cat', $id ) ) {
		return 'ndis-packages';
	}
	if ( has_term( 'marketing-packages', 'product_cat', $id ) ) {
		return 'marketing-packages';
	}
	if ( has_term( 'training-packages', 'product_cat', $id ) || ( function_exists( 'sol_is_course_product' ) && sol_is_course_product( $id ) ) ) {
		return 'training-2';
	}
	return 'pricing';
}

/** Breadcrumb parents that Yoast gets wrong or leaves out: rows between Home and this page, or null to keep Yoast's. */
function sol_schema_parents() {
	$blog = function () {
		$id = (int) get_option( 'page_for_posts' );
		return $id ? array( sol_schema_text( get_the_title( $id ) ), get_permalink( $id ) ) : sol_schema_page( 'blog' );
	};
	if ( is_singular( 'post' ) || is_category() ) {
		return array_filter( array( $blog() ) );
	}
	if ( is_singular( 'product' ) ) {
		return array_filter( array( sol_schema_page( sol_schema_product_parent( get_queried_object_id() ) ) ) );
	}
	return null;
}

function sol_schema_breadcrumb( $url, $parents, $name ) {
	$rows  = array_merge( array( array( 'Home', home_url( '/' ) ) ), array_values( $parents ), array( array( $name, $url ) ) );
	$items = array();
	foreach ( $rows as $i => $r ) {
		$items[] = array( '@type' => 'ListItem', 'position' => $i + 1, 'name' => $r[0], 'item' => $r[1] );
	}
	return array( '@type' => 'BreadcrumbList', '@id' => $url . '#breadcrumb', 'itemListElement' => $items );
}

/* ---------- Yoast's graph, corrected ---------- */

add_filter( 'wpseo_schema_graph', function ( $graph, $context = null ) {
	if ( ! is_array( $graph ) || is_admin() ) {
		return $graph;
	}
	$pres  = is_object( $context ) && isset( $context->presentation ) ? $context->presentation : null;
	$graph = array_map( 'sol_schema_language', array_values( $graph ) );
	$is    = function ( $piece, $type ) {
		return in_array( $type, (array) ( $piece['@type'] ?? array() ), true );
	};

	$page = null;
	foreach ( $graph as $i => $piece ) {
		if ( $is( $piece, 'WebPage' ) || $is( $piece, 'CollectionPage' ) ) {
			$page = $i;
			break;
		}
	}
	if ( null === $page ) {
		return $graph; // 404
	}
	$w   = $graph[ $page ];
	$url = ! empty( $w['url'] ) ? $w['url'] : $w['@id'];

	// The title and description Google sees, through the same filters as the page's own tags.
	$name = sol_schema_text( apply_filters( 'wpseo_title', (string) ( $w['name'] ?? '' ), $pres ) );
	$desc = sol_schema_text( apply_filters( 'wpseo_metadesc', (string) ( $w['description'] ?? '' ), $pres ) );
	if ( $name ) {
		$w['name'] = $name;
	}
	if ( $desc ) {
		$w['description'] = $desc;
	}

	// Page type.
	$path  = sol_schema_path();
	$types = array( 'about' => 'AboutPage', 'contact' => 'ContactPage', 'services' => 'CollectionPage', 'blog' => 'CollectionPage', 'training-2' => 'CollectionPage' );
	$type  = $types[ $path ] ?? '';
	if ( is_home() || ( function_exists( 'is_shop' ) && is_shop() && ! is_search() ) ) {
		$type = 'CollectionPage';
	} elseif ( is_singular( 'product' ) ) {
		$type = 'ItemPage';
	} elseif ( function_exists( 'is_checkout' ) && is_checkout() ) {
		$type = 'CheckoutPage';
	}
	if ( $type ) {
		$w['@type'] = array( 'WebPage', $type );
	}
	if ( in_array( $type, array( 'AboutPage', 'ContactPage' ), true ) ) {
		$w['about']      = sol_schema_ref();
		$w['mainEntity'] = sol_schema_ref();
	}

	// Main image: the share card (blog posts keep their own photo).
	if ( ! is_singular( 'post' ) && ! is_search() && ! sol_yoast_custom_image() ) {
		$img     = sol_share_image();
		$img_id  = $url . '#primaryimage';
		$graph   = array_filter( $graph, function ( $p ) use ( $is ) {
			return ! $is( $p, 'ImageObject' );
		} );
		$graph[] = array(
			'@type'      => 'ImageObject',
			'@id'        => $img_id,
			'url'        => $img['url'],
			'contentUrl' => $img['url'],
			'width'      => $img['width'],
			'height'     => $img['height'],
			'caption'    => sol_schema_text( $img['alt'] ),
			'inLanguage' => 'en-AU',
		);
		$w['primaryImageOfPage'] = array( '@id' => $img_id );
		$w['image']              = array( '@id' => $img_id );
		$w['thumbnailUrl']       = $img['url'];
	}

	// What the page is about.
	$extra = null;
	if ( is_page() && SOL_TPL_SERVICE === get_page_template_slug() ) {
		$extra = sol_schema_service( $url, $desc );
	} elseif ( $path ) {
		$extra = sol_schema_package_service( $path, $url, $desc );
	}
	if ( ! $extra ) {
		$extra = sol_schema_list( $url, sol_schema_page_items() );
	}
	if ( $extra ) {
		$graph[]         = $extra;
		$w['mainEntity'] = array( '@id' => $extra['@id'] );
	}
	if ( is_singular( 'product' ) ) {
		$w['mainEntity'] = array( '@id' => $url . '#product' );
		$course          = sol_schema_course( get_queried_object_id() );
		if ( $course ) {
			$graph[] = $course;
		}
	}

	// Breadcrumb: right parents, and one on every page that has none.
	$crumb = null;
	foreach ( $graph as $i => $piece ) {
		if ( $is( $piece, 'BreadcrumbList' ) ) {
			$crumb = $i;
		}
	}
	$parents = sol_schema_parents();
	// A page with a blank title (the payment form) gives a step with no name, and Yoast then drops the whole trail.
	$steps = null !== $crumb ? (array) ( $graph[ $crumb ]['itemListElement'] ?? array() ) : array();
	$last  = $steps ? end( $steps ) : array();
	$blank = null === $crumb || '' === sol_schema_text( $last['name'] ?? '' );
	if ( is_front_page() ) {
		// "Home" alone isn't a trail: Google asks for at least two steps.
		if ( null !== $crumb ) {
			unset( $graph[ $crumb ] );
		}
		unset( $w['breadcrumb'] );
	} elseif ( null !== $parents || ( $blank && ! is_search() ) ) {
		if ( is_category() ) {
			$here = single_term_title( '', false );
		} else {
			$here = get_the_title( get_queried_object_id() );
		}
		$here = sol_schema_text( $here );
		if ( null !== $crumb ) {
			unset( $graph[ $crumb ] );
		}
		$graph[]         = sol_schema_breadcrumb( $url, (array) $parents, $here ? $here : trim( strtok( $w['name'], '|' ) ) );
		$w['breadcrumb'] = array( '@id' => $url . '#breadcrumb' );
	} elseif ( null !== $crumb ) {
		foreach ( $graph[ $crumb ]['itemListElement'] as $k => $li ) {
			$graph[ $crumb ]['itemListElement'][ $k ]['name'] = sol_schema_text( $li['name'] ?? '' );
		}
	}
	$graph[ $page ] = $w;

	// Blog posts: written by the business, as the page says; no WordPress login names.
	$has_person = false;
	foreach ( $graph as $i => $piece ) {
		if ( $is( $piece, 'Article' ) || $is( $piece, 'BlogPosting' ) ) {
			unset( $piece['wordCount'], $piece['commentCount'], $piece['potentialAction'] ); // text lives in fields Yoast can't count; no comment form
			$piece['@type']       = 'BlogPosting';
			$piece['headline']    = sol_schema_text( $piece['headline'] ?? get_the_title( get_queried_object_id() ) );
			$piece['description'] = $desc;
			if ( empty( $piece['dateModified'] ) && ! empty( $piece['datePublished'] ) ) {
				$piece['dateModified'] = $piece['datePublished']; // Yoast leaves it out when a post was never changed
			}
			$piece['author']      = array( '@type' => 'Organization', '@id' => home_url( '/#organization' ), 'name' => sol_opt( 'company_name', 'SOL Business Consultant' ), 'url' => home_url( '/' ) );
			$graph[ $i ]          = $piece;
			$has_person           = true;
		}
	}
	if ( $has_person || is_author() ) {
		$graph = array_filter( $graph, function ( $p ) use ( $is ) {
			return ! $is( $p, 'Person' );
		} );
	}
	return array_values( $graph );
}, 100, 2 );

// The same login name was in the page's author tag and in link previews ("Written by").
add_filter( 'wpseo_meta_author', function () {
	return sol_opt( 'company_name', 'SOL Business Consultant' );
}, 20 );
add_filter( 'wpseo_enhanced_slack_data', function ( $data ) {
	if ( is_array( $data ) && is_singular( 'post' ) ) {
		foreach ( $data as $label => $value ) {
			if ( $value === get_the_author_meta( 'display_name', (int) get_post_field( 'post_author', get_queried_object_id() ) ) ) {
				$data[ $label ] = sol_opt( 'company_name', 'SOL Business Consultant' );
			}
		}
	}
	return $data;
}, 20 );

/* ---------- WooCommerce products ---------- */

add_filter( 'woocommerce_structured_data_product', function ( $m, $product ) {
	if ( ! is_array( $m ) || ! is_object( $product ) ) {
		return $m;
	}
	$m['name'] = sol_schema_text( $m['name'] ?? $product->get_name() );
	$desc      = sol_schema_text( $m['description'] ?? '' );
	if ( ! $desc && function_exists( 'get_field' ) ) {
		$desc = sol_schema_text( get_field( 'description', $product->get_id() ) );
	}
	if ( $desc ) {
		$m['description'] = $desc;
	} else {
		unset( $m['description'] );
	}
	if ( empty( $m['image'] ) && is_singular( 'product' ) ) {
		$m['image'] = sol_share_image()['url'];
	}
	if ( isset( $m['sku'] ) ) {
		$m['sku'] = (string) $m['sku'];
	}
	$m['brand'] = array( '@type' => 'Brand', 'name' => sol_opt( 'company_name', 'SOL Business Consultant' ) );
	foreach ( (array) ( $m['offers'] ?? array() ) as $i => $o ) {
		if ( is_array( $o ) && isset( $o['seller'] ) ) {
			$m['offers'][ $i ]['seller']['@id'] = home_url( '/#organization' );
			$m['offers'][ $i ]['seller']['url'] = home_url( '/' );
		}
	}
	return $m;
}, 20, 2 );
