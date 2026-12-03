<?php
/**
 * Page speed (v2.28.0). The pages draw sooner:
 *
 * 1. Stylesheets that nothing at the top of the page needs (WooCommerce outside the shop, the icon font of the
 *    side buttons, the cart drawer and the chat) load without holding up the first paint.
 * 2. jQuery and the scripts that need it load at the end of the page instead of in <head>.
 * 3. WordPress's emoji script is not loaded (browsers show emoji themselves).
 * 4. (v2.33.0) Fonts come from the theme (assets/fonts, built by _dev/build/fonts.py) instead of Google Fonts, and are
 *    preloaded: before, the page waited for a stylesheet from Google and then for the font files.
 * 5. (v2.33.0) The theme's own stylesheets for the top of the page are written into the page itself, so the browser
 *    can draw it without fetching them first. The page is sent compressed and the separate files were not, so this
 *    also sends about 80% fewer bytes. To use the separate files again: add_filter( 'sol_inline_css', '__return_empty_array' );
 * 6. (v2.33.0) Icons are drawn on the server (sol_icon()); the Lucide script loads only on a page that needs it.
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

/* 4. Self-hosted fonts, preloaded. Variable fonts: one file per family covers every weight. */
function sol_font_faces() {
	$base = SOL_URI . 'assets/fonts/';
	$v    = SOL_THEME_VERSION;
	foreach ( array( 'inter', 'space-grotesk' ) as $f ) {
		echo '<link rel="preload" href="' . esc_url( $base . $f . '.woff2?ver=' . $v ) . '" as="font" type="font/woff2" crossorigin>' . "\n";
	}
	echo '<style id="sol-fonts">'
		. "@font-face{font-family:'Inter';font-style:normal;font-weight:400 700;font-display:swap;src:url(" . esc_url( $base . 'inter.woff2?ver=' . $v ) . ") format('woff2')}"
		. "@font-face{font-family:'Space Grotesk';font-style:normal;font-weight:500 700;font-display:swap;src:url(" . esc_url( $base . 'space-grotesk.woff2?ver=' . $v ) . ") format('woff2')}"
		. "</style>\n";
}
add_action( 'wp_head', function () {
	if ( ! is_admin() ) {
		sol_font_faces();
	}
}, 1 );

/* 5. The theme's stylesheets for the top of the page, written into the page. */
function sol_inline_css_handles() {
	return (array) apply_filters( 'sol_inline_css', array( 'sol', 'sol-shop', 'sol-a11y', 'sol-mobile' ) );
}

add_filter( 'style_loader_tag', function ( $tag, $handle, $href ) {
	if ( ! sol_speed_on() || ! in_array( $handle, sol_inline_css_handles(), true ) || false !== strpos( $tag, 'onload=' ) ) {
		return $tag;
	}
	$src = (string) strtok( (string) $href, '?' );
	$uri = (string) strtok( SOL_URI, '?' );
	if ( 0 !== strpos( set_url_scheme( $src, 'https' ), set_url_scheme( $uri, 'https' ) ) ) {
		return $tag;
	}
	$file = SOL_DIR . substr( set_url_scheme( $src, 'https' ), strlen( set_url_scheme( $uri, 'https' ) ) );
	if ( '.css' !== substr( $file, -4 ) || false !== strpos( $file, '..' ) || ! is_readable( $file ) ) {
		return $tag;
	}
	$css = (string) @file_get_contents( $file ); // phpcs:ignore
	// Only stylesheets with nothing but data: and absolute urls can move into the page unchanged.
	$rest = preg_replace( '/url\(\s*([\'"])data:.*?\1\s*\)/is', '', $css ); // data: urls can contain url(#id) themselves
	if ( '' === $css || false !== stripos( $css, '</style' ) || preg_match( '/url\(\s*(?![\'"]?(?:data:|https?:|\/\/))/i', (string) $rest ) ) {
		return $tag;
	}
	$media = preg_match( "/media=(['\"])([^'\"]*)\\1/", $tag, $m ) && '' !== $m[2] && 'all' !== $m[2] ? ' media="' . esc_attr( $m[2] ) . '"' : '';
	return '<style id="' . esc_attr( $handle ) . '-css"' . $media . '>' . trim( $css ) . "</style>\n";
}, 20, 3 );

/* 6. The Lucide script, only when a page printed an icon that inc/icons-data.php doesn't have. */
add_action( 'wp_footer', function () {
	if ( empty( $GLOBALS['sol_lucide_needed'] ) ) {
		return;
	}
	$sol = wp_scripts()->query( 'sol', 'registered' );
	if ( $sol && ! in_array( 'lucide', $sol->deps, true ) ) {
		$sol->deps[] = 'lucide';
	}
	wp_enqueue_script( 'lucide' );
}, 1 );

/*
 * 7. (v2.35.1) After a theme update (git pull), the page cache is emptied once, so visitors get the new version
 *    straight away instead of pages saved before the update. Runs on the first request that reaches WordPress.
 */
add_action( 'init', function () {
	if ( get_option( 'sol_cache_ver' ) === SOL_THEME_VERSION ) {
		return;
	}
	update_option( 'sol_cache_ver', SOL_THEME_VERSION, true );
	if ( function_exists( 'wpo_cache_flush' ) ) { // WP-Optimize
		wpo_cache_flush();
	} elseif ( class_exists( 'WPO_Page_Cache' ) && method_exists( 'WPO_Page_Cache', 'instance' ) ) {
		$cache = WPO_Page_Cache::instance();
		if ( is_object( $cache ) && method_exists( $cache, 'purge' ) ) {
			$cache->purge();
		}
	}
	if ( function_exists( 'wp_cache_flush' ) ) {
		wp_cache_flush();
	}
	do_action( 'sol_theme_updated_cache_purged', SOL_THEME_VERSION );
}, 99 );
