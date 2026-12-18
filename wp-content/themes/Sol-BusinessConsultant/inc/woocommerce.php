<?php
/**
 * WooCommerce in the SOL Training Academy style:
 * course cards, product image fallback, Enrol buttons, header cart, branded cart/checkout
 * header, and the hand-off to the training site after payment.
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WooCommerce' ) ) {
	return;
}

/* ------------------------------------------------------------------ */
/* Course helpers                                                      */
/* ------------------------------------------------------------------ */

/** True when a product carries training-site Course Details (the LMS courses). */
function sol_is_course_product( $product_id ) {
	return function_exists( 'get_field' ) && (bool) get_field( 'level', $product_id );
}

/** True when the cart holds at least one course. */
function sol_cart_has_course() {
	if ( ! WC()->cart ) {
		return false;
	}
	foreach ( WC()->cart->get_cart() as $item ) {
		if ( sol_is_course_product( $item['product_id'] ) ) {
			return true;
		}
	}
	return false;
}

/** Published course products, ordered by level. */
function sol_course_product_ids( $exclude = array() ) {
	$ids = get_posts( array(
		'post_type'   => 'product',
		'post_status' => 'publish',
		'numberposts' => 12,
		'fields'      => 'ids',
		'meta_key'    => 'level', // phpcs:ignore WordPress.DB.SlowDBQuery
		'orderby'     => 'meta_value',
		'order'       => 'ASC',
		'exclude'     => $exclude, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams
	) );
	return array_values( array_filter( $ids, 'sol_is_course_product' ) );
}

/** Where "All training courses" links go: the training page, else the shop. */
function sol_courses_url() {
	$page = sol_training_page();
	return $page ? get_permalink( $page ) : wc_get_page_permalink( 'shop' );
}

/**
 * The real course outline (v2.25.2), as set up on the training platform: Level 1 has 3 modules, Level 2 has 16 and
 * Level 3 has 6 (25 modules, 272 topics). Product ID => module title => number of topics.
 * Topic names are listed only where the course fields hold every topic of that module.
 */
function sol_course_modules() {
	return (array) apply_filters( 'sol_course_modules', array(
		3255 => array(
			'Introduction to the NDIS'                  => 17,
			'Person-Centered Support Principles'        => 22,
			'Rights and Responsibilities'               => 13,
		),
		495  => array(
			'Advanced Person-Centered Practice'         => 17,
			'Complex Support Needs'                     => 15,
			'Specialist Communication Approaches'       => 15,
			'Advanced Rights and Advocacy'              => 15,
			'Positive Behavior Support'                 => 14,
			'Community Inclusion and Capacity Building' => 15,
			'Professional Practice and Leadership'      => 15,
			'NDIS Quality and Safeguards Framework'     => 16,
			'Real-World Scenarios'                      => 7,
			'Assessment Components'                     => 5,
			'Cultural Competence and Diversity'         => 3,
			'Complex Communication Support - Special Requirements' => 1,
			'Practice Leadership Development'           => 2,
			'Integration with Qualification Frameworks' => 1,
			'Supplementary Resources'                   => 1,
			'Practical Tools and Templates'             => 3,
		),
		499  => array(
			'Introduction to Level 3 NDIS Support'      => 14,
			'Complex Support Needs'                     => 13,
			'Advanced Person-Centered Practice Level 3' => 13,
			'Medication Management and Health Support'  => 15,
			'Leadership in Support Settings'            => 17,
			'Resource Materials'                        => 3,
		),
	) );
}

/**
 * A course's modules: list of array( title, count, topics ). Uses sol_course_modules() when the product is listed
 * there, otherwise the curriculum field.
 */
function sol_course_outline( $product_id ) {
	$fields = array();
	foreach ( sol_rows( get_field( 'curriculum', $product_id ) ) as $m ) {
		$title            = trim( preg_replace( '/^Module\s+\d+\s*:\s*/i', '', (string) sol_get( $m, 'title' ) ) );
		$fields[ $title ] = sol_list( sol_get( $m, 'topics', array() ) );
	}
	$real = sol_course_modules();
	$out  = array();
	if ( isset( $real[ (int) $product_id ] ) ) {
		foreach ( $real[ (int) $product_id ] as $title => $count ) {
			$names = isset( $fields[ $title ] ) && count( $fields[ $title ] ) === (int) $count ? $fields[ $title ] : array();
			$out[] = array( 'title' => $title, 'count' => (int) $count, 'topics' => $names );
		}
		return $out;
	}
	foreach ( $fields as $title => $names ) {
		$out[] = array( 'title' => $title, 'count' => count( $names ), 'topics' => $names );
	}
	return $out;
}

/** Total topics in a course outline. */
function sol_course_topic_total( $outline ) {
	return (int) array_sum( wp_list_pluck( $outline, 'count' ) );
}

/** One curriculum row: expandable when the topic names are known, a plain row otherwise. */
function sol_course_module_row( $n, $m, $title_html, $icon = 'play-circle' ) {
	if ( $m['topics'] ) {
		echo '<details class="sol-accordion__item"' . ( 0 === $n ? ' open' : '' ) . '><summary>' . $title_html . sol_icon( 'chevron-down', 'sol-accordion__chev' ) . '</summary><ul class="sol-course__topics">'; // phpcs:ignore
		foreach ( $m['topics'] as $t ) {
			echo '<li>' . sol_icon( $icon ) . ' <span>' . esc_html( $t ) . '</span></li>'; // phpcs:ignore
		}
		echo '</ul></details>';
		return;
	}
	echo '<div class="sol-accordion__item sol-accordion__item--static"><div class="sol-accordion__row">' . $title_html . '</div></div>'; // phpcs:ignore
}

/** Course / product card used on the shop, categories and "other levels". */
function sol_course_card( $product_id ) {
	$product = wc_get_product( $product_id );
	if ( ! $product ) {
		return;
	}
	$is_course = sol_is_course_product( $product_id );
	$color     = $is_course ? preg_replace( '/[^a-z]/', '', (string) get_field( 'color', $product_id ) ) : 'amber';
	$curr      = $is_course ? sol_course_outline( $product_id ) : array();
	$topics    = sol_course_topic_total( $curr );
	$level   = $is_course ? get_field( 'level', $product_id ) : '';
	$badge   = $is_course ? get_field( 'badge', $product_id ) : '';
	$desc    = $is_course && get_field( 'description', $product_id ) ? get_field( 'description', $product_id ) : wp_strip_all_tags( $product->get_short_description() );
	$url     = get_permalink( $product_id );
	$buy_url = $product->is_purchasable() && $product->is_in_stock() && $product->is_type( 'simple' ) ? add_query_arg( 'add-to-cart', $product_id, wc_get_checkout_url() ) : $url;
	?>
	<article class="sol-course-card sol-color-<?php echo esc_attr( $color ); ?>">
		<a class="sol-course-card__media" href="<?php echo esc_url( $url ); ?>" tabindex="-1" aria-hidden="true">
			<?php echo $product->get_image_id() ? sol_image( $product->get_image_id(), 'medium_large', $product->get_name() ) : ''; // phpcs:ignore ?>
			<?php if ( $level ) : ?><span class="sol-level-pill sol-course-card__pill"><?php echo esc_html( $level . ( $badge ? ' · ' . $badge : '' ) ); ?></span><?php endif; ?>
			<?php if ( $is_course && get_field( 'popular', $product_id ) ) : ?><span class="sol-badge sol-course-card__popular">Most Popular</span><?php endif; ?>
		</a>
		<div class="sol-course-card__body">
			<?php $ct = function_exists( 'is_shop' ) && ( is_shop() || is_product_taxonomy() ) ? 'h2' : 'h3'; ?>
			<<?php echo $ct; ?> class="sol-course-card__title"><a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $product->get_name() ); ?></a></<?php echo $ct; ?>>
			<?php if ( $desc ) : ?><p class="sol-course-card__text"><?php echo esc_html( wp_trim_words( $desc, 26 ) ); ?></p><?php endif; ?>
			<?php if ( $is_course ) : ?>
				<p class="sol-course__facts">
					<?php if ( get_field( 'duration', $product_id ) ) : ?><span><?php echo sol_icon( 'clock' ); // phpcs:ignore ?> <?php echo esc_html( get_field( 'duration', $product_id ) ); ?></span><?php endif; ?>
					<span><?php echo sol_icon( 'book-open' ); // phpcs:ignore ?> <?php echo (int) count( $curr ); ?> modules</span>
					<span><?php echo sol_icon( 'video' ); // phpcs:ignore ?> <?php echo (int) $topics; ?> topics</span>
				</p>
			<?php endif; ?>
			<div class="sol-course-card__foot">
				<span class="sol-course-card__price price"><?php echo wp_kses_post( $product->get_price_html() ); ?></span>
				<div class="sol-course-card__actions">
					<a class="sol-btn sol-btn--outline sol-btn--sm" href="<?php echo esc_url( $url ); ?>">Details</a>
					<a class="sol-btn sol-btn--primary sol-btn--sm" href="<?php echo esc_url( $buy_url ); ?>" rel="nofollow"><?php echo $is_course ? 'Enrol Now' : 'Buy Now'; ?></a>
				</div>
			</div>
		</div>
	</article>
	<?php
}

/* ------------------------------------------------------------------ */
/* Product behaviour                                                   */
/* ------------------------------------------------------------------ */

// Courses use their Course Details thumbnail when the product has no image (product page, cart, checkout, emails).
add_filter( 'woocommerce_product_get_image_id', function ( $image_id, $product ) {
	if ( $image_id || ! function_exists( 'get_field' ) ) {
		return $image_id;
	}
	$thumb = get_field( 'thumbnail', $product->get_parent_id() ? $product->get_parent_id() : $product->get_id() );
	return $thumb ? (int) $thumb : $image_id;
}, 10, 2 );

// Button labels.
add_filter( 'woocommerce_product_single_add_to_cart_text', function ( $text, $product ) {
	return sol_is_course_product( $product->get_id() ) ? 'Enrol Now' : 'Buy Now';
}, 10, 2 );
add_filter( 'woocommerce_product_add_to_cart_text', function ( $text, $product ) {
	return $product->is_purchasable() && sol_is_course_product( $product->get_id() ) ? 'Enrol Now' : $text;
}, 10, 2 );

// "Enrol Now" goes straight to checkout, like the training site.
add_filter( 'woocommerce_add_to_cart_redirect', function ( $url, $product = null ) {
	if ( $product instanceof WC_Product && sol_is_course_product( $product->get_id() ) ) {
		return wc_get_checkout_url();
	}
	return $url;
}, 10, 2 );

// Buttons that link to checkout?add-to-cart=ID shouldn't add the same item twice on refresh.
add_filter( 'woocommerce_add_to_cart_validation', function ( $passed, $product_id ) {
	if ( WC()->cart && isset( $_GET['add-to-cart'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		foreach ( WC()->cart->get_cart() as $item ) {
			if ( (int) $item['product_id'] === (int) $product_id ) {
				return false;
			}
		}
	}
	return $passed;
}, 10, 2 );

// The theme draws its own wrappers, title and breadcrumbs on shop pages.
add_action( 'init', function () {
	remove_action( 'woocommerce_before_main_content', 'woocommerce_output_content_wrapper', 10 );
	remove_action( 'woocommerce_after_main_content', 'woocommerce_output_content_wrapper_end', 10 );
	remove_action( 'woocommerce_before_main_content', 'woocommerce_breadcrumb', 20 );
	remove_action( 'woocommerce_sidebar', 'woocommerce_get_sidebar', 10 );
	add_filter( 'woocommerce_show_page_title', '__return_false' );
} );

/* ------------------------------------------------------------------ */
/* Header cart                                                         */
/* ------------------------------------------------------------------ */

/** Cart link with item count for the header. */
function sol_header_cart( $class = '' ) {
	if ( ! WC()->cart ) {
		return '';
	}
	$count = WC()->cart->get_cart_contents_count();
	return sprintf(
		'<a class="sol-cart-link %1$s" href="%2$s" aria-label="%3$s">%4$s<span class="sol-cart-count%5$s">%6$d</span></a>',
		esc_attr( $class ),
		esc_url( wc_get_cart_url() ),
		/* translators: %d: number of items */
		esc_attr( sprintf( _n( 'Cart, %d item', 'Cart, %d items', $count, 'sol-business-consultant' ), $count ) ),
		sol_icon( 'shopping-cart' ),
		$count ? '' : ' is-empty',
		$count
	);
}

// Keep the count fresh after AJAX add-to-cart.
add_filter( 'woocommerce_add_to_cart_fragments', function ( $fragments ) {
	$count = WC()->cart ? WC()->cart->get_cart_contents_count() : 0;
	$fragments['span.sol-cart-count'] = '<span class="sol-cart-count' . ( $count ? '' : ' is-empty' ) . '">' . (int) $count . '</span>';
	$fragments['span.sol-fcart__count'] = sol_fcart_count_html();
	$fragments['span.sol-fcart__total'] = sol_fcart_total_html();
	$fragments['span.sol-fcart__heading-count'] = sol_fcart_heading_count_html();
	return $fragments;
} );

/* ------------------------------------------------------------------ */
/* Floating cart (left edge) + slide-in cart drawer                    */
/* ------------------------------------------------------------------ */

function sol_fcart_count_html() {
	$count = WC()->cart ? WC()->cart->get_cart_contents_count() : 0;
	return '<span class="sol-fcart__count' . ( $count ? '' : ' is-empty' ) . '" data-count="' . (int) $count . '">' . (int) $count . '</span>';
}
function sol_fcart_total_html() {
	return '<span class="sol-fcart__total">' . ( WC()->cart ? wp_kses_post( WC()->cart->get_cart_subtotal() ) : '' ) . '</span>';
}
function sol_fcart_heading_count_html() {
	$count = WC()->cart ? WC()->cart->get_cart_contents_count() : 0;
	/* translators: %d: number of items */
	return '<span class="sol-fcart__heading-count">' . esc_html( sprintf( _n( '%d item', '%d items', $count, 'sol-business-consultant' ), $count ) ) . '</span>';
}

// The mini cart in the drawer is refreshed by WooCommerce's cart fragments script.
add_action( 'wp_enqueue_scripts', function () {
	if ( ! is_cart() && ! is_checkout() ) {
		wp_enqueue_script( 'wc-cart-fragments' );
		wp_enqueue_script( 'wc-add-to-cart' );
	}
}, 30 );

add_action( 'wp_footer', function () {
	if ( ! WC()->cart || is_cart() || is_checkout() || ! apply_filters( 'sol_show_floating_cart', true ) ) {
		return;
	}
	$browse = apply_filters( 'sol_fcart_browse_url', home_url( '/pricing/' ) );
	?>
	<div class="sol-fcart" data-sol-fcart>
		<button type="button" class="sol-fcart__tab" aria-controls="sol-fcart-drawer" aria-expanded="false" data-sol-fcart-open>
			<span class="sol-fcart__ring" aria-hidden="true"></span>
			<span class="sol-fcart__icon"><?php echo sol_icon( 'shopping-bag' ); // phpcs:ignore ?><?php echo sol_fcart_count_html(); // phpcs:ignore ?></span>
			<span class="sol-fcart__label"><b>Your cart</b><?php echo sol_fcart_total_html(); // phpcs:ignore ?></span>
			<span class="screen-reader-text">Open cart</span>
		</button>
		<div class="sol-fcart__backdrop" data-sol-fcart-close></div>
		<aside class="sol-fcart__drawer" id="sol-fcart-drawer" role="dialog" aria-modal="true" aria-labelledby="sol-fcart-title" aria-hidden="true">
			<header class="sol-fcart__head">
				<span class="sol-fcart__head-icon" aria-hidden="true"><?php echo sol_icon( 'shopping-bag' ); // phpcs:ignore ?></span>
				<div>
					<p class="sol-fcart__title" id="sol-fcart-title">Your cart</p>
					<?php echo sol_fcart_heading_count_html(); // phpcs:ignore ?>
				</div>
				<button type="button" class="sol-fcart__close" aria-label="Close cart" data-sol-fcart-close><?php echo sol_icon( 'x' ); // phpcs:ignore ?></button>
			</header>
			<div class="sol-fcart__body">
				<div class="widget_shopping_cart_content"><?php woocommerce_mini_cart(); ?></div>
			</div>
			<footer class="sol-fcart__foot">
				<a class="sol-fcart__browse" href="<?php echo esc_url( $browse ); ?>"><?php echo sol_icon( 'sparkles' ); // phpcs:ignore ?> Browse packages and courses</a>
				<p class="sol-fcart__secure"><?php echo sol_icon( 'lock' ); // phpcs:ignore ?> Secure checkout · GST shown before you pay</p>
			</footer>
		</aside>
	</div>
	<?php
}, 20 );

/* ------------------------------------------------------------------ */
/* Cart and checkout                                                   */
/* ------------------------------------------------------------------ */

/** Branded header with steps above the cart / checkout. */
function sol_checkout_header() {
	$step = is_checkout() ? 2 : 1;
	$has_course = sol_cart_has_course();
	?>
	<section class="sol-checkout-head">
		<div class="sol-container">
			<a class="sol-back" href="<?php echo esc_url( $has_course ? sol_courses_url() : home_url( '/services/' ) ); ?>"><?php echo sol_icon( 'arrow-left' ); // phpcs:ignore ?> <?php echo $has_course ? 'Back to courses' : 'Back to services'; ?></a>
			<h1 class="sol-checkout-head__title"><?php echo 2 === $step ? 'Complete Your Purchase' : 'Your Cart'; ?></h1>
			<p class="sol-checkout-head__text"><?php echo $has_course ? 'Enrol now and continue learning on the SOL Training Academy straight after payment.' : 'Secure checkout. Your tax invoice is emailed straight away.'; ?></p>
			<ol class="sol-steps-bar" aria-label="Checkout steps">
				<?php
				$steps = array( 'Cart', 'Checkout', $has_course ? 'Start learning' : 'Client portal' );
				foreach ( $steps as $i => $label ) :
					$n     = $i + 1;
					$state = $n < $step ? 'is-done' : ( $n === $step ? 'is-current' : '' );
					?>
					<li class="<?php echo esc_attr( $state ); ?>" <?php echo $n === $step ? 'aria-current="step"' : ''; ?>>
						<span><?php echo $n < $step ? sol_icon( 'check' ) : (int) $n; // phpcs:ignore ?></span><?php echo esc_html( $label ); ?>
					</li>
				<?php endforeach; ?>
			</ol>
			<?php if ( $has_course && is_checkout() ) : ?>
				<div class="sol-notice sol-notice--warning sol-checkout-head__notice">
					<p>This course is non-accredited professional development unless expressly delivered by an authorised RTO under its own scope. Completion certificates are not nationally recognised AQF qualifications.</p>
				</div>
			<?php endif; ?>
			<ul class="sol-checkout-trust">
				<li><?php echo sol_icon( 'lock' ); // phpcs:ignore ?> Secure, encrypted payment</li>
				<li><?php echo sol_icon( 'receipt' ); // phpcs:ignore ?> Tax invoice by email</li>
				<li><?php echo sol_icon( $has_course ? 'graduation-cap' : 'layout-dashboard' ); // phpcs:ignore ?> <?php echo $has_course ? 'Instant course access on the training site' : 'Track your service in the client portal'; ?></li>
			</ul>
		</div>
	</section>
	<?php
}

/*
 * Thank-you page: send the customer on to the training site, where the LMS,
 * student dashboard and client portal live. The training site creates the
 * enrolment from the WooCommerce order webhook.
 */
add_action( 'woocommerce_thankyou', function ( $order_id ) {
	$order = $order_id ? wc_get_order( $order_id ) : null;
	if ( ! $order || $order->has_status( array( 'failed', 'cancelled' ) ) ) {
		return;
	}
	$has_course = false;
	foreach ( $order->get_items() as $item ) {
		if ( sol_is_course_product( $item->get_product_id() ) ) {
			$has_course = true;
		}
	}
	$email = $order->get_billing_email();
	?>
	<section class="sol-handoff">
		<span class="sol-eyebrow">Next step</span>
		<h2><?php echo $has_course ? 'Start learning on the SOL Training Academy' : 'Track your service in the SOL client portal'; ?></h2>
		<p>
			<?php if ( $has_course ) : ?>
				Your course access is set up on the training site. Register or sign in with <strong><?php echo esc_html( $email ); ?></strong> to open your student dashboard, lessons, quizzes and certificates.
			<?php else : ?>
				Register or sign in with <strong><?php echo esc_html( $email ); ?></strong> to view your purchased service, upload documents, raise requests and download deliverables.
			<?php endif; ?>
		</p>
		<div class="sol-buttons">
			<?php
			if ( $has_course ) {
				echo sol_button( array( 'url' => sol_app_url( '/student-dashboard' ), 'title' => 'Go to Student Dashboard' ), 'primary' ); // phpcs:ignore
			} else {
				echo sol_button( array( 'url' => sol_app_url( '/client-portal' ), 'title' => 'Open Client Portal' ), 'primary' ); // phpcs:ignore
			}
			echo sol_button( array( 'url' => sol_app_url( '/register' ), 'title' => 'Create your account' ), 'outline', '', false ); // phpcs:ignore
			?>
		</div>
	</section>
	<?php
}, 5 );

// Product edit screen: always show WooCommerce's main boxes, even if they were unticked in Screen Options.
add_filter( 'hidden_meta_boxes', function ( $hidden, $screen ) {
	if ( $screen && 'product' === $screen->id && is_array( $hidden ) ) {
		$hidden = array_values( array_diff( $hidden, array( 'woocommerce-product-data', 'postexcerpt', 'product_catdiv', 'tagsdiv-product_tag', 'product_branddiv', 'woocommerce-product-images', 'postimagediv' ) ) );
	}
	return $hidden;
}, 20, 2 );

/**
 * The price a simple product should charge, worked out from its Regular price, Sale price and sale dates
 * the same way WooCommerce does when a product is saved.
 */
function sol_expected_price( $p ) {
	$regular = (string) $p->get_regular_price( 'edit' );
	$sale    = (string) $p->get_sale_price( 'edit' );
	$from    = $p->get_date_on_sale_from( 'edit' );
	$to      = $p->get_date_on_sale_to( 'edit' );
	$on_sale = '' !== $sale && ( '' === $regular || (float) $sale < (float) $regular )
		&& ( ! $from || $from->getTimestamp() <= time() ) && ( ! $to || $to->getTimestamp() > time() );
	return $on_sale ? $sale : $regular;
}

/** Simple products whose stored price doesn't match their Regular/Sale price (for example after a sale ended). */
function sol_products_with_wrong_price() {
	if ( ! function_exists( 'wc_get_products' ) ) {
		return array();
	}
	$out = array();
	foreach ( wc_get_products( array( 'type' => array( 'simple', 'external' ), 'status' => array( 'publish', 'private', 'draft', 'pending', 'future' ), 'limit' => -1 ) ) as $p ) {
		$want = sol_expected_price( $p );
		$have = (string) $p->get_price( 'edit' );
		if ( '' !== $want && ( '' === $have || abs( (float) $want - (float) $have ) > 0.0001 ) ) {
			$out[] = array( 'product' => $p, 'have' => $have, 'want' => $want );
		}
	}
	return $out;
}

// Products screens: warn when the price customers see doesn't match the product's Regular/Sale price, with a fix button.
add_action( 'admin_notices', function () {
	$screen = get_current_screen();
	if ( ! $screen || ! in_array( $screen->id, array( 'edit-product', 'product' ), true ) || ! current_user_can( 'edit_products' ) ) {
		return;
	}
	if ( isset( $_GET['sol_prices_fixed'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( '%d product price(s) updated to match their Regular/Sale price.', absint( $_GET['sol_prices_fixed'] ) ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification
	}
	$wrong = sol_products_with_wrong_price();
	if ( ! $wrong ) {
		return;
	}
	echo '<div class="notice notice-warning"><p><strong>Some products are charging a different price from their Regular/Sale price.</strong> This usually happens when a scheduled sale ended but WooCommerce didn\'t switch the price back.</p><ul style="list-style:disc;padding-left:20px">';
	foreach ( $wrong as $w ) {
		echo '<li>' . esc_html( $w['product']->get_name() ) . ': charging ' . wp_kses_post( wc_price( $w['have'] ) ) . ', should be ' . wp_kses_post( wc_price( $w['want'] ) ) . '</li>';
	}
	echo '</ul><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:0 0 10px"><input type="hidden" name="action" value="sol_fix_prices">';
	wp_nonce_field( 'sol_fix_prices' );
	echo '<button type="submit" class="button button-primary">Fix prices</button> <span class="description">To keep a discount instead, open the product and set its Sale price in Product data → General.</span></form></div>';
} );

add_action( 'admin_post_sol_fix_prices', function () {
	if ( ! current_user_can( 'edit_products' ) ) {
		wp_die( 'Not allowed.' );
	}
	check_admin_referer( 'sol_fix_prices' );
	$n = 0;
	foreach ( sol_products_with_wrong_price() as $w ) {
		$p  = $w['product'];
		$to = $p->get_date_on_sale_to( 'edit' );
		if ( $to && $to->getTimestamp() <= time() ) { // the sale is over: clear it, as WooCommerce's daily sale check would have
			$p->set_sale_price( '' );
			$p->set_date_on_sale_from( '' );
			$p->set_date_on_sale_to( '' );
		}
		$p->save();
		// WooCommerce only recalculates the stored price when a price field changes, so write it directly.
		update_post_meta( $p->get_id(), '_price', wc_format_decimal( $w['want'] ) );
		wc_delete_product_transients( $p->get_id() );
		clean_post_cache( $p->get_id() );
		++$n;
	}
	if ( $n && function_exists( 'wc_update_product_lookup_tables_column' ) ) {
		wc_update_product_lookup_tables_column( 'min_max_price' ); // keeps shop sorting and price filters in step
	}
	wp_safe_redirect( add_query_arg( 'sol_prices_fixed', $n, wp_get_referer() ? wp_get_referer() : admin_url( 'edit.php?post_type=product' ) ) );
	exit;
} );

/* ------------------------------------------------------------------ */
/* Service Payment product                                             */
/* ------------------------------------------------------------------ */
/*
 * "Service Payment" (SKU SOL-SERVICE-PAYMENT) is how the service payment form takes an agreed amount:
 * the form puts it in the cart at the amount the visitor enters. It isn't something to buy on its own,
 * so it's kept out of the shop, categories, search, related products and the sitemap, and its
 * product page sends visitors to the form.
 */

/** ID of the Service Payment product, or 0. */
function sol_service_payment_product_id() {
	static $id = null;
	if ( null === $id ) {
		$id = (int) wc_get_product_id_by_sku( 'SOL-SERVICE-PAYMENT' );
		if ( ! $id ) {
			$p  = get_page_by_path( 'service-payment', OBJECT, 'product' );
			$id = $p ? (int) $p->ID : 0;
		}
		$id = (int) apply_filters( 'sol_service_payment_product_id', $id );
	}
	return $id;
}

/** True for the Service Payment product (or a variation of it). */
function sol_is_service_payment( $product ) {
	$id = sol_service_payment_product_id();
	if ( ! $id || ! $product ) {
		return false;
	}
	if ( $product instanceof WC_Product ) {
		return $id === $product->get_id() || $id === $product->get_parent_id();
	}
	return $id === (int) $product;
}

// Shop, category, tag and product search pages.
add_action( 'woocommerce_product_query', function ( $q ) {
	$id = sol_service_payment_product_id();
	if ( $id ) {
		$q->set( 'post__not_in', array_merge( (array) $q->get( 'post__not_in' ), array( $id ) ) );
	}
} );

// Site search.
add_action( 'pre_get_posts', function ( $q ) {
	$id = sol_service_payment_product_id();
	if ( $id && ! is_admin() && $q->is_main_query() && $q->is_search() ) {
		$q->set( 'post__not_in', array_merge( (array) $q->get( 'post__not_in' ), array( $id ) ) );
	}
} );

// Product shortcodes, blocks, widgets and "you may also like".
add_filter( 'woocommerce_product_is_visible', function ( $visible, $product_id ) {
	return sol_is_service_payment( $product_id ) ? false : $visible;
}, 10, 2 );
add_filter( 'woocommerce_related_products', function ( $ids ) {
	return array_values( array_diff( (array) $ids, array( sol_service_payment_product_id() ) ) );
} );
add_filter( 'woocommerce_product_get_upsell_ids', function ( $ids ) {
	return array_values( array_diff( (array) $ids, array( sol_service_payment_product_id() ) ) );
} );
add_filter( 'woocommerce_product_get_cross_sell_ids', function ( $ids ) {
	return array_values( array_diff( (array) $ids, array( sol_service_payment_product_id() ) ) );
} );

// Store API (used by the cart and product blocks).
add_filter( 'woocommerce_store_api_product_collection_query_args', function ( $args ) {
	$id = sol_service_payment_product_id();
	if ( $id ) {
		$args['post__not_in'] = array_merge( isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array(), array( $id ) );
	}
	return $args;
} );

// Yoast: leave it out of the sitemap and search results.
add_filter( 'wpseo_exclude_from_sitemap_by_post_ids', function ( $ids ) {
	$id = sol_service_payment_product_id();
	return $id ? array_merge( (array) $ids, array( $id ) ) : $ids;
} );

// Its product page goes to the payment form, which is where the amount is entered.
add_action( 'template_redirect', function () {
	$id = sol_service_payment_product_id();
	if ( $id && is_singular( 'product' ) && (int) get_queried_object_id() === $id && ! current_user_can( 'edit_post', $id ) ) {
		wp_safe_redirect( sol_payment_url( 'product' ), 302 );
		exit;
	}
} );

// In the cart and checkout, its name links back to the form, not the product page.
add_filter( 'woocommerce_cart_item_permalink', function ( $link, $item ) {
	return isset( $item['product_id'] ) && sol_is_service_payment( (int) $item['product_id'] ) ? sol_payment_url( 'cart' ) : $link;
}, 10, 2 );

/*
 * Only the payment form may set its amount. Added any other way (an ?add-to-cart= link, the Store API)
 * the line keeps the placeholder price, so it would check out for $1. Such lines are removed at the
 * cart and checkout, with a pointer to the form. The check looks at the price, not at how the form
 * adds the item, so it keeps working however the form's snippet is written.
 */
function sol_service_payment_unpriced_keys() {
	$keys = array();
	if ( ! WC()->cart ) {
		return $keys;
	}
	foreach ( WC()->cart->get_cart() as $key => $item ) {
		if ( empty( $item['data'] ) || ! sol_is_service_payment( (int) $item['product_id'] ) ) {
			continue;
		}
		$saved = wc_get_product( $item['product_id'] );
		if ( $saved && abs( (float) $item['data']->get_price( 'edit' ) - (float) $saved->get_price( 'edit' ) ) < 0.005 ) {
			$keys[] = $key;
		}
	}
	return $keys;
}
add_action( 'woocommerce_check_cart_items', function () {
	$keys = sol_service_payment_unpriced_keys();
	if ( ! $keys ) {
		return;
	}
	foreach ( $keys as $key ) {
		WC()->cart->remove_cart_item( $key );
	}
	wc_add_notice( sprintf( 'To make a service payment, please enter the agreed amount on the <a href="%s">service payment form</a>.', esc_url( sol_payment_url( 'cart' ) ) ), 'error' );
} );

/** The Terms & Conditions page: WooCommerce's terms page when set, else the page at /terms-conditions/. */
function sol_terms_url() {
	$id = function_exists( 'wc_terms_and_conditions_page_id' ) ? (int) wc_terms_and_conditions_page_id() : 0;
	if ( ! $id || 'publish' !== get_post_status( $id ) ) {
		$p  = get_page_by_path( 'terms-conditions' );
		$id = $p && 'publish' === $p->post_status ? $p->ID : 0;
	}
	return $id ? get_permalink( $id ) : '';
}

// The service payment form (a Code Snippets shortcode) links "Terms & Conditions" to the home page.
// Point that link at the terms page instead.
add_filter( 'the_content', function ( $html ) {
	if ( false === strpos( $html, 'sol-terms' ) || ! ( $terms = sol_terms_url() ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition
		return $html;
	}
	$home = preg_quote( untrailingslashit( home_url() ), '#' );
	return preg_replace_callback( '#(<div class="sol-terms">.*?</div>)#s', function ( $m ) use ( $home, $terms ) {
		return preg_replace( '#href=(["\'])' . $home . '/?\1#', 'href="' . esc_url( $terms ) . '"', $m[1] );
	}, $html );
}, 99 );

// Admin: say what the product is for, so nobody deletes or "fixes" it.
add_action( 'admin_notices', function () {
	$screen = get_current_screen();
	$id     = sol_service_payment_product_id();
	if ( ! $id || ! $screen || 'product' !== $screen->id || (int) ( isset( $_GET['post'] ) ? $_GET['post'] : 0 ) !== $id ) { // phpcs:ignore WordPress.Security.NonceVerification
		return;
	}
	echo '<div class="notice notice-info"><p><strong>This product powers the <a href="' . esc_url( sol_payment_url( 'admin' ) ) . '" target="_blank">service payment form</a>.</strong> Visitors enter the agreed amount on the form, so the price here is only a placeholder. The theme hides it from the shop, search and sitemap. Keep it published, and don’t delete it or change its SKU (SOL-SERVICE-PAYMENT).</p></div>';
} );
