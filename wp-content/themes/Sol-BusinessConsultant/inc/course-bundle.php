<?php
/**
 * All three training levels for one price (v2.46.0, owner decision 23 Dec 2026: $1,097 incl. GST).
 *
 * The bundle price is the price of the product "Support Coordination Training — Individual Learner"
 * (SOL-SCT-INDIVIDUAL). Change it there and the cart follows; the advertised text is page content.
 *
 * The training site unlocks one course per product bought, so the bundle can't unlock three courses itself.
 * Adding it to the cart puts Level 1, Level 2 and Level 3 in the cart instead, and those three together cost
 * the bundle price. Choosing the three levels one by one gets the same price.
 */

defined( 'ABSPATH' ) || exit;

const SOL_BUNDLE_SKU = 'SOL-SCT-INDIVIDUAL';

/** Prices are stored without GST and WooCommerce adds it (however GST was set up: sol_gst_on() only knows about the theme's own button). */
function sol_bundle_gst_ready() {
	return function_exists( 'wc_tax_enabled' ) && wc_tax_enabled() && ! wc_prices_include_tax();
}

/** The bundle product, or null. */
function sol_bundle_product() {
	$id = function_exists( 'wc_get_product_id_by_sku' ) ? (int) wc_get_product_id_by_sku( SOL_BUNDLE_SKU ) : 0;
	$p  = $id ? wc_get_product( $id ) : null;
	return $p ? $p : null;
}

/** The three course products (ID => product), or an empty array unless all of them can be bought. */
function sol_bundle_courses() {
	$out = array();
	foreach ( sol_gst_course_ids() as $id ) {
		$p = wc_get_product( $id );
		if ( ! $p || ! $p->is_purchasable() || ! $p->is_in_stock() ) {
			return array();
		}
		$out[ $id ] = $p;
	}
	return 3 === count( $out ) ? $out : array();
}

/**
 * Ex-GST price of each level inside the bundle (ID => price). The GST-inclusive bundle price is shared out in
 * whole cents by each level's normal price, so the lines always add up to it exactly.
 * Empty when the bundle would not be cheaper than the levels bought separately.
 */
function sol_bundle_split() {
	$bundle  = sol_bundle_product();
	$courses = sol_bundle_courses();
	if ( ! $bundle || ! $courses || ! sol_bundle_gst_ready() ) {
		return array();
	}
	$total  = (int) round( 110 * (float) $bundle->get_price( 'edit' ) );
	$normal = array();
	foreach ( $courses as $id => $p ) {
		$normal[ $id ] = 110 * (float) $p->get_price( 'edit' );
	}
	$sum = array_sum( $normal );
	if ( $total <= 0 || $total >= (int) round( $sum ) ) {
		return array();
	}
	$out  = array();
	$left = $total;
	$last = array_key_last( $normal );
	foreach ( $normal as $id => $cents ) {
		$share      = $id === $last ? $left : (int) round( $total * $cents / $sum );
		$left      -= $share;
		$out[ $id ] = sol_gst_ex( $share / 100 );
	}
	return $out;
}

/* Bundle added to the cart: swap it for the three levels (levels already in the cart are kept). */
add_action( 'woocommerce_add_to_cart', function ( $key, $product_id ) {
	$bundle = sol_bundle_product();
	if ( ! $bundle || (int) $product_id !== $bundle->get_id() || ! sol_bundle_split() ) {
		return;
	}
	$cart = WC()->cart;
	$have = array();
	foreach ( $cart->get_cart() as $item ) {
		$have[] = (int) $item['product_id'];
	}
	unset( $cart->cart_contents[ $key ] );
	foreach ( array_keys( sol_bundle_courses() ) as $id ) {
		if ( ! in_array( $id, $have, true ) ) {
			$cart->add_to_cart( $id );
		}
	}
}, 5, 2 );

/* All three levels in the cart: charge the bundle price. One removed: back to normal prices. */
add_action( 'woocommerce_before_calculate_totals', function ( $cart ) {
	static $changed = array();
	$ids   = sol_gst_course_ids();
	$lines = array();
	foreach ( $cart->get_cart() as $key => $item ) {
		if ( in_array( (int) $item['product_id'], $ids, true ) && 1 === (int) $item['quantity'] ) {
			$lines[ (int) $item['product_id'] ] = $key;
		}
	}
	$split = 3 === count( $lines ) ? sol_bundle_split() : array();
	foreach ( $lines as $id => $key ) {
		if ( isset( $split[ $id ] ) ) {
			$cart->cart_contents[ $key ]['data']->set_price( $split[ $id ] );
			$cart->cart_contents[ $key ]['sol_bundle'] = 1;
			$changed[ $key ]                           = 1;
		} else {
			unset( $cart->cart_contents[ $key ]['sol_bundle'] );
			if ( isset( $changed[ $key ] ) ) {
				$cart->cart_contents[ $key ]['data']->set_price( wc_get_product( $id )->get_price( 'edit' ) );
				unset( $changed[ $key ] );
			}
		}
	}
}, 20 );

/* Say why the price is lower, in the cart and at checkout. */
add_filter( 'woocommerce_get_item_data', function ( $data, $item ) {
	if ( ! empty( $item['sol_bundle'] ) ) {
		$data[] = array( 'key' => 'Offer', 'value' => 'All 3 levels bundle price' );
	}
	return $data;
}, 10, 2 );

/* Training page: the "Best Value" banner. Its button reloaded the page, and it gave a second, wrong saving. */
function sol_bundle_fix_html( $html ) {
	$html   = str_replace( '<span>Save $200 with the full bundle</span>', '<span>Save $287 with the full bundle</span>', $html );
	$bundle = sol_bundle_product();
	if ( ! $bundle || ! sol_bundle_split() ) {
		return $html;
	}
	$url = esc_url( add_query_arg( 'add-to-cart', $bundle->get_id(), wc_get_checkout_url() ) );
	$new = preg_replace_callback( '#<a class="(sol-btn[^"]*)" href="[^"]*/training-2/"[^>]*>(\s*)Buy on Website#', function ( $m ) use ( $url ) {
		return '<a class="' . $m[1] . '" href="' . $url . '" rel="nofollow">' . $m[2] . 'Buy All 3 Levels';
	}, $html );
	return is_string( $new ) ? $new : $html;
}

/* Once: set the product to $1,097 incl. GST and lifetime access. Skipped if the price was already changed by hand. */
add_action( 'init', function () {
	if ( get_option( 'sol_bundle_price_1097' ) || ! sol_bundle_gst_ready() ) {
		return;
	}
	$p = sol_bundle_product();
	if ( ! $p || ! add_option( 'sol_bundle_price_1097', time(), '', true ) ) {
		return;
	}
	if ( 1200.0 === (float) $p->get_regular_price( 'edit' ) ) {
		$p->set_regular_price( sol_gst_ex( 1097 ) );
	}
	$p->set_short_description( str_replace( 'with 6 months of access', 'with lifetime access', $p->get_short_description( 'edit' ) ) );
	$p->save();
	// Tell the theme's content updater this product is up to date, so it isn't listed as edited by hand.
	$seed = function_exists( 'sol_seed' ) ? sol_seed() : array();
	if ( isset( $seed['fingerprints'][ 'product:' . SOL_BUNDLE_SKU ] ) && function_exists( 'sol_product_values_hash' ) ) {
		update_post_meta( $p->get_id(), '_sol_fp', $seed['fingerprints'][ 'product:' . SOL_BUNDLE_SKU ] );
		update_post_meta( $p->get_id(), '_sol_values_hash', sol_product_values_hash( $p->get_id() ) );
	}
}, 99 );
