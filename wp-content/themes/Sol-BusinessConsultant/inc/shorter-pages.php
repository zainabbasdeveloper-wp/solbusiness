<?php
/**
 * Shorter pages (v2.47.0). Clarity, 23 Dec 2026: visitors saw 29% of a page on average; on a phone the home page was
 * 43 screens long, and service pages opened with about five screens of general text before the service itself.
 *
 * Sections are only left out or moved when the page is shown. Nothing is deleted: the content stays in WordPress,
 * and a section added later in the editor shows as normal. Sections are matched by heading (or, without one, by
 * their first card or item), so renaming one in WordPress brings it back.
 * To see the full-length pages again: add_filter( 'sol_shorter_pages', '__return_false' );
 */

defined( 'ABSPATH' ) || exit;

/** Name of a section for matching: its heading, or its first card / item, in plain lower-case words. */
function sol_row_name( $row ) {
	$name = (string) sol_get( $row, 'heading' );
	foreach ( array( 'cards' => 'title', 'items' => 'item' ) as $list => $field ) {
		$rows = '' === $name ? sol_rows( sol_get( $row, $list, array() ) ) : array();
		if ( $rows ) {
			$name = (string) sol_get( $rows[0], $field );
		}
	}
	return trim( preg_replace( '/[^a-z0-9]+/', ' ', strtolower( wp_strip_all_tags( html_entity_decode( $name, ENT_QUOTES, 'UTF-8' ) ) ) ) );
}

/** Replace each reusable section by the sections inside it, so they can be left out one by one. */
function sol_expand_rows( $rows, $depth = 0 ) {
	$out = array();
	foreach ( sol_rows( $rows ) as $row ) {
		$id = 'reusable_block' === sol_get( $row, 'acf_fc_layout' ) ? (int) sol_get( $row, 'block' ) : 0;
		if ( ! $id || $depth > 3 ) {
			$out[] = $row;
		} elseif ( 'sol_block' === get_post_type( $id ) && 'publish' === get_post_status( $id ) ) {
			$out = array_merge( $out, sol_expand_rows( get_field( 'page_sections', $id ), $depth + 1 ) );
		}
	}
	return $out;
}

/** General blocks shown on almost every service page. They stay on /services/ and the home page. */
function sol_general_sections() {
	return array(
		'professional support from first enquiry to final delivery',
		'independent business support',
		'independent business consultancy',
		'need help choosing the right service',
		'what happens after you choose a service',
	);
}

/** Sections left out of the home page. Each one repeats another home section or has its own page. */
function sol_home_left_out() {
	return array(
		'software we work with',
		'choose the right path for your business',                              // on /services/
		'your one stop business partner',
		'business services and training organised from payment to completion',   // same steps as "What happens after…"
		'a client portal comes with every service',                             // step 4 of "What happens after…"
		'already have a quote',                                                 // Pay Now button in the header
		'transparent ndis registration pricing',                                // same prices as the pricing section
		'ndis compliance made simple',                                          // /easy-compliance/
		'the compliance lifecycle',                                             // /easy-compliance/
		'how sol supports clients and learners',                                // /case-studies/
		'current packages plans and special offers',                            // same as the services and pricing sections
		'professional support from first enquiry to final delivery',            // /services/
		'independent business support',
		'independent business consultancy',
		'need help choosing the right service',
		'precision',                                                            // /about/
		'built for ndis providers and growing businesses',
	);
}

/** Without the named sections. */
function sol_rows_without( $rows, $names ) {
	return array_values( array_filter( $rows, function ( $r ) use ( $names ) {
		return ! in_array( sol_row_name( $r ), $names, true );
	} ) );
}

/** Move the first section that $is accepts to just before the first one that $before accepts (no change if either is missing). */
function sol_rows_move( $rows, $is, $before ) {
	foreach ( $rows as $i => $row ) {
		if ( ! $is( $row ) ) {
			continue;
		}
		$rest = $rows;
		array_splice( $rest, $i, 1 );
		foreach ( $rest as $j => $r ) {
			if ( $before( $r ) ) {
				array_splice( $rest, $j, 0, array( $row ) );
				return $rest;
			}
		}
		return $rows;
	}
	return $rows;
}

/** The sections to show on a page, in order. */
function sol_shorter_rows( $rows, $post_id ) {
	$rows = sol_rows( $rows );
	if ( is_admin() || ! $rows || ! apply_filters( 'sol_shorter_pages', true ) ) {
		return $rows;
	}
	$layout = function ( $name ) {
		return function ( $r ) use ( $name ) {
			return $name === sol_get( $r, 'acf_fc_layout' );
		};
	};

	if ( (int) $post_id === (int) get_option( 'page_on_front' ) ) {
		$rows = sol_rows_without( sol_expand_rows( $rows ), sol_home_left_out() );
		$bg   = 'chalk';
		foreach ( $rows as $i => $r ) {
			if ( 'card_grid' === sol_get( $r, 'acf_fc_layout' ) && 'services' === sol_get( $r, 'source' ) ) {
				$rows[ $i ]['only_main'] = 1;
			}
			// Alternate the two light backgrounds, now that different sections meet.
			if ( in_array( sol_get( $r, 'background' ), array( 'white', 'chalk' ), true ) ) {
				$rows[ $i ]['background'] = $bg;
				$bg                       = 'chalk' === $bg ? 'white' : 'chalk';
			}
		}
		return $rows;
	}

	if ( SOL_TPL_SERVICE !== get_page_template_slug( $post_id ) ) {
		return $rows;
	}
	$rows = sol_rows_without( sol_expand_rows( $rows ), sol_general_sections() );
	$slug = get_post_field( 'post_name', $post_id );

	if ( 'ndis-registration' === $slug ) {
		$rows    = sol_rows_without( $rows, array( 'ndis support coordination training' ) );
		$options = function ( $r ) {
			return 'registration-options' === sol_get( $r, 'section_id' );
		};
		$why     = function ( $r ) {
			return 'an experienced partner for your ndis registration' === sol_row_name( $r );
		};
		$rows = sol_rows_move( $rows, $options, $why );                      // the three ways to register come first
		$rows = sol_rows_move( $rows, $why, $layout( 'directory' ) );
		foreach ( $rows as $i => $r ) {                                      // the box saying "complete the form below" becomes the form
			if ( 'cta_banner' === sol_get( $r, 'acf_fc_layout' ) && 'intake-form' === sol_get( $r, 'section_id' ) ) {
				$rows[ $i ] = array( 'acf_fc_layout' => 'service_enquiry', 'section_id' => 'intake-form' );
			}
		}
	}
	if ( 'ndis-support-coordination-training' === $slug ) {
		$rows = sol_rows_without( $rows, array( 'every package includes the complete curriculum' ) );
		$rows = sol_rows_move( $rows, $layout( 'pricing' ), $layout( 'service_details' ) ); // prices before the small print
	}
	return $rows;
}

/** Home page service cards: the main six. All of them are one click away ("View All Services") and in the menu. */
add_filter( 'sol_card_grid_cards', function ( $cards, $s ) {
	if ( empty( $s['only_main'] ) ) {
		return $cards;
	}
	$main = array( 'ndis-registration', 'ndis-support-coordination-training', 'company-business-registration', 'bookkeeping-support', 'website-development', 'search-engine-optimization' );
	$keep = array_values( array_filter( $cards, function ( $c ) use ( $main ) {
		$url = isset( $c['link']['url'] ) ? (string) $c['link']['url'] : '';
		return in_array( basename( untrailingslashit( (string) wp_parse_url( $url, PHP_URL_PATH ) ) ), $main, true );
	} ) );
	return count( $keep ) >= 3 ? $keep : $cards;
}, 10, 2 );
