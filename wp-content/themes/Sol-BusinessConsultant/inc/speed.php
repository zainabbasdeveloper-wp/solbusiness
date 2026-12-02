<?php
/**
 * Page speed (v2.28.0). The pages draw sooner:
 *
 * 1. Stylesheets that nothing at the top of the page needs (WooCommerce outside the shop, the icon font of the
 *    side buttons, the cart drawer and the chat) load without holding up the first paint.
 * 2. jQuery and the scripts that need it load at the end of the page instead of in <head>.
 * 3. WordPress's emoji script is not loaded (browsers show emoji themselves).
 * 4. The browser connects to Google Fonts straight away.
 * Front end only: wp-admin, the login page and the customizer are unchanged.
 */

defined( 'ABSPATH' ) || exit;

function sol_speed_on() {
	return ! is_admin() && ! wp_doing_ajax() && ! is_customize_preview() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST )
		&& (bool) apply_filters( 'sol_speed', true );
}

/** Shop, cart, checkout and account pages need the WooCommerce styles straight away. */
function sol_is_shop_page() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		return false;
	}
	if ( is_woocommerce() || is_cart() || is_checkout() || is_account_page() ) {
		return true;
	}
	$post = get_queried_object();
	return $post instanceof WP_Post && ( has_shortcode( $post->post_content, 'woocommerce_cart' ) || has_shortcode( $post->post_content, 'woocommerce_checkout' )
		|| has_shortcode( $post->post_content, 'products' ) || has_shortcode( $post->post_content, 'woocommerce_my_account' ) || false !== strpos( $post->post_content, '<!-- wp:woocommerce/' ) );
}

/* 1. Stylesheets loaded after the first paint ("print" until loaded, then "all"; <noscript> keeps them without JS). */
add_filter( 'style_loader_tag', function ( $tag, $handle ) {
	if ( ! sol_speed_on() ) {
		return $tag;
	}
	$later = array( 'sticky-buttons-fontawesome', 'sol-fcart', 'sol-chat', 'wc-ppcp-mini-cart-buttons' );
	if ( ! sol_is_shop_page() ) {
		$later = array_merge( $later, array( 'woocommerce-general', 'woocommerce-layout', 'woocommerce-smallscreen', 'wc-blocks-style', 'sol-woo' ) );
	}
	if ( ! in_array( $handle, (array) apply_filters( 'sol_speed_late_styles', $later ), true ) || false !== strpos( $tag, 'onload=' ) ) {
		return $tag;
	}
	if ( ! preg_match( "/media=(['\"])([^'\"]*)\\1/", $tag, $m ) ) {
		return $tag;
	}
	$media = '' === $m[2] ? 'all' : $m[2];
	$late  = str_replace( $m[0], "media='print' onload=\"this.media='" . esc_attr( $media ) . "';this.onload=null\"", $tag );
	return $late . '<noscript>' . trim( $tag ) . "</noscript>\n";
}, 10, 2 );

/* 2. jQuery, and every script that needs it, at the end of the page. Kept in <head> if a script there still needs it. */
add_action( 'wp_enqueue_scripts', function () {
	if ( ! sol_speed_on() ) {
		return;
	}
	$scripts = wp_scripts();
	$jq      = array( 'jquery', 'jquery-core', 'jquery-migrate' );
	$needs   = function ( $handle, $seen = array() ) use ( &$needs, $scripts, $jq ) {
		if ( in_array( $handle, $jq, true ) ) {
			return true;
		}
		if ( isset( $seen[ $handle ] ) || empty( $scripts->registered[ $handle ] ) ) {
			return false;
		}
		$seen[ $handle ] = true;
		foreach ( (array) $scripts->registered[ $handle ]->deps as $dep ) {
			if ( $needs( $dep, $seen ) ) {
				return true;
			}
		}
		return false;
	};
	foreach ( $scripts->registered as $handle => $script ) {
		if ( $needs( $handle ) ) {
			$scripts->add_data( $handle, 'group', 1 );
		}
	}
}, 9999 );

/* 3. No emoji script. */
add_action( 'init', function () {
	remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
	remove_action( 'wp_print_styles', 'print_emoji_styles' );
	remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
	remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
	remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
	add_filter( 'emoji_svg_url', '__return_false' );
} );

/* 4. Connect to Google Fonts early. */
add_filter( 'wp_resource_hints', function ( $urls, $type ) {
	if ( 'preconnect' === $type ) {
		$urls[] = 'https://fonts.googleapis.com';
		$urls[] = array( 'href' => 'https://fonts.gstatic.com', 'crossorigin' );
	}
	return $urls;
}, 10, 2 );
