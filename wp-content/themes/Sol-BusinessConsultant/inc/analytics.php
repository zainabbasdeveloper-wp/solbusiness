<?php
/**
 * Google Analytics 4 (Google tag, gtag.js), v2.38.0.
 *
 * - Loads right after the consent default in inc/setup.php, so nothing is stored until the
 *   visitor clicks Accept on the cookie banner (Google consent mode).
 * - Not loaded for logged-in staff (anyone who can edit posts), so their visits aren't counted.
 * - A successful form (?sol_sent=<form>) is sent as a generate_lead event.
 * Change the ID with define( 'SOL_GA4_ID', 'G-…' ) in wp-config.php, or '' to switch it off.
 */

defined( 'ABSPATH' ) || exit;

function sol_ga4_id() {
	$id = defined( 'SOL_GA4_ID' ) ? SOL_GA4_ID : 'G-JHT6NE4M4P';
	$id = (string) apply_filters( 'sol_ga4_id', $id );
	return preg_match( '/^G-[A-Z0-9]{4,16}$/', $id ) ? $id : '';
}

function sol_ga4_active() {
	if ( is_admin() || '' === sol_ga4_id() || is_customize_preview() ) {
		return false;
	}
	return ! ( is_user_logged_in() && current_user_can( 'edit_posts' ) );
}

add_action( 'wp_head', function () {
	if ( ! sol_ga4_active() ) {
		return;
	}
	$id = sol_ga4_id();
	echo '<script async src="https://www.googletagmanager.com/gtag/js?id=' . esc_attr( $id ) . '"></script>' . "\n";
	echo "<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config'," . wp_json_encode( $id ) . ");";
	$sent = isset( $_GET['sol_sent'] ) ? sanitize_key( wp_unslash( $_GET['sol_sent'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	if ( '' !== $sent ) {
		echo "gtag('event','generate_lead'," . wp_json_encode( array( 'form_type' => $sent ) ) . ');';
	}
	// Conversion clicks (v2.40.0): calls, WhatsApp, email, booking, quizzes, Pay Now, checkout and social links.
	echo "document.addEventListener('click',function(e){var a=e.target.closest&&e.target.closest('a[href]');if(!a)return;var h=a.getAttribute('href')||'',n='';"
		. "if(/^tel:/i.test(h))n='phone_click';else if(/wa\\.me|whatsapp/i.test(h))n='whatsapp_click';else if(/^mailto:/i.test(h))n='email_click';"
		. "else if(/sol-service-payment-form/.test(h))n='pay_now_click';else if(/book-consultation/.test(h))n='book_consultation_click';"
		. "else if(/readiness-quiz|readiness-calculator/.test(h))n='quiz_click';else if(/add-to-cart|\\/checkout\\//.test(h))n='begin_checkout_click';"
		. "else if(/facebook\\.com|linkedin\\.com/i.test(h))n='social_click';if(!n)return;"
		. "gtag('event',n,{link_url:h.slice(0,200),link_text:(a.textContent||'').trim().slice(0,80),page_path:location.pathname,transport_type:'beacon'});},true);";
	echo "</script>\n";
}, 3 );

add_filter( 'wp_resource_hints', function ( $urls, $type ) {
	if ( 'preconnect' === $type && sol_ga4_active() ) {
		$urls[] = 'https://www.googletagmanager.com';
	}
	return $urls;
}, 10, 2 );

/*
 * Sales (v2.41.0): a paid order (packages, courses and service payments are all WooCommerce
 * orders) is sent once as a GA4 "purchase" event from the order-received page, so GA4 can
 * follow a visitor from enquiry (generate_lead) through to payment.
 */
add_action( 'wp_footer', function () {
	if ( ! sol_ga4_active() || ! function_exists( 'is_order_received_page' ) || ! is_order_received_page() ) {
		return;
	}
	$order_id = absint( get_query_var( 'order-received' ) );
	$order    = $order_id ? wc_get_order( $order_id ) : false;
	$key      = isset( $_GET['key'] ) ? wc_clean( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! $order || ! hash_equals( (string) $order->get_order_key(), (string) $key ) || $order->has_status( array( 'failed', 'cancelled' ) ) || $order->get_meta( '_sol_ga4_sent' ) ) {
		return;
	}
	$items = array();
	foreach ( $order->get_items() as $item ) {
		$items[] = array(
			'item_id'   => (string) ( $item->get_product_id() ? $item->get_product_id() : $item->get_id() ),
			'item_name' => wp_strip_all_tags( $item->get_name() ),
			'quantity'  => (int) $item->get_quantity(),
			'price'     => round( (float) $order->get_item_total( $item, false ), 2 ),
		);
	}
	$data = array(
		'transaction_id' => (string) $order->get_order_number(),
		'value'          => round( (float) $order->get_total(), 2 ),
		'tax'            => round( (float) $order->get_total_tax(), 2 ),
		'currency'       => $order->get_currency(),
		'items'          => $items,
	);
	echo "<script>if(window.gtag){gtag('event','purchase'," . wp_json_encode( $data ) . ");}</script>\n";
	$order->update_meta_data( '_sol_ga4_sent', time() );
	$order->save();
}, 50 );

/*
 * Microsoft Clarity (v2.43.0): session recordings and heatmaps, project zwdeg8vplw.
 * - In the <head> on every page, not for logged-in staff (same rule as GA4).
 * - Follows the cookie banner like GA4: until the visitor clicks Accept, Clarity is told
 *   consent is denied and records without cookies; Accept or Reject updates it straight away.
 * Change the ID with define( 'SOL_CLARITY_ID', '…' ) in wp-config.php, or '' to switch it off.
 */
function sol_clarity_id() {
	$id = defined( 'SOL_CLARITY_ID' ) ? SOL_CLARITY_ID : 'zwdeg8vplw';
	$id = (string) apply_filters( 'sol_clarity_id', $id );
	return preg_match( '/^[a-z0-9]{6,16}$/', $id ) ? $id : '';
}

add_action( 'wp_head', function () {
	if ( is_admin() || is_customize_preview() || '' === sol_clarity_id() || ( is_user_logged_in() && current_user_can( 'edit_posts' ) ) ) {
		return;
	}
	?>
<script type="text/javascript">
	(function(c,l,a,r,i,t,y){
		c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};
		t=l.createElement(r);t.async=1;t.src="https://www.clarity.ms/tag/"+i;
		y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);
	})(window, document, "clarity", "script", <?php echo wp_json_encode( sol_clarity_id() ); ?>);
	(function(){
		function send(c){var v=(c==='accepted'||c==='1')?'granted':'denied';window.clarity('consentv2',{ad_Storage:v,analytics_Storage:v});}
		var c=null;try{c=localStorage.getItem('sol_cookie_consent');}catch(e){}
		send(c);
		document.addEventListener('sol:cookie-consent',function(e){send(e.detail);});
	})();
</script>
	<?php
}, 4 );
