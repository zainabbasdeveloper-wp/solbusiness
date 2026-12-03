<?php
/**
 * Service payments (v2.35.0): GST, the team's list of payments and their email.
 *
 * The service payment form itself is a Code Snippets shortcode on the live site (not in the theme). It puts the
 * "Service Payment" product (inc/woocommerce.php) in the cart at the agreed amount and sends the client to the
 * WooCommerce checkout. This file adds to that without changing the snippet:
 *
 * 1. GST. The service chosen on the form is kept with the cart line. At checkout a "GST (10%)" line is added for
 *    every service except registration and training (sol_pay_gst_applies()). The form shows the amount, GST and
 *    total as the client types (assets/js/sol.js, payForm()).
 * 2. Help Desk → Payments: every service payment, for the team (Help Desk access, no WooCommerce access needed).
 * 3. The team is emailed when a service payment is paid (to the SOL Settings notification email).
 */

defined( 'ABSPATH' ) || exit;

const SOL_GST_RATE = 0.10;

/** Services the form offers that never get GST added: registration (government fees) and training (priced incl. GST). */
function sol_pay_gst_exempt_pattern() {
	return (string) apply_filters( 'sol_pay_gst_exempt_pattern', 'registration|training|course' );
}

/** True when GST is added to a payment for this service. Unknown service: no GST (the team can invoice it). */
function sol_pay_gst_applies( $service ) {
	$service = trim( wp_strip_all_tags( (string) $service ) );
	if ( '' === $service ) {
		return false;
	}
	return ! preg_match( '/' . str_replace( '/', '\/', sol_pay_gst_exempt_pattern() ) . '/i', $service );
}

/** The service a cart line or order line is for: ours, else any "service" value the form's snippet stored. */
function sol_pay_find_service( $data ) {
	if ( ! empty( $data['sol_pay_service'] ) ) {
		return (string) $data['sol_pay_service'];
	}
	foreach ( (array) $data as $k => $v ) {
		if ( is_string( $k ) && false !== stripos( $k, 'service' ) && is_string( $v ) && '' !== trim( $v ) && strlen( $v ) < 120 ) {
			return $v;
		}
		if ( is_array( $v ) ) {
			foreach ( $v as $k2 => $v2 ) {
				if ( is_string( $k2 ) && false !== stripos( $k2, 'service' ) && is_string( $v2 ) && '' !== trim( $v2 ) && strlen( $v2 ) < 120 ) {
					return $v2;
				}
			}
		}
	}
	return '';
}

/* 1a. Keep the service (and reference) from the form with the cart line. */
add_filter( 'woocommerce_add_cart_item_data', function ( $data, $product_id ) {
	// phpcs:disable WordPress.Security.NonceVerification -- the form's snippet checks its own nonce before adding to the cart.
	if ( empty( $_POST['sol_service_payment_submit'] ) || ! function_exists( 'sol_is_service_payment' ) || ! sol_is_service_payment( (int) $product_id ) ) {
		return $data;
	}
	if ( isset( $_POST['sol_service'] ) ) {
		$data['sol_pay_service'] = sanitize_text_field( wp_unslash( $_POST['sol_service'] ) );
	}
	if ( ! empty( $_POST['sol_reference'] ) ) {
		$data['sol_pay_ref'] = sanitize_text_field( wp_unslash( $_POST['sol_reference'] ) );
	}
	// phpcs:enable
	return $data;
}, 5, 2 );

// The cart and checkout show which service the payment is for.
add_filter( 'woocommerce_get_item_data', function ( $rows, $item ) {
	if ( ! empty( $item['sol_pay_service'] ) ) {
		$have = wp_list_pluck( (array) $rows, 'value' );
		if ( ! in_array( $item['sol_pay_service'], $have, true ) ) {
			$rows[] = array( 'key' => 'Service', 'value' => $item['sol_pay_service'] );
		}
	}
	return $rows;
}, 20, 2 );

// The order keeps it too (shown on the order, the emails and Help Desk → Payments).
add_action( 'woocommerce_checkout_create_order_line_item', function ( $line, $key, $values ) {
	if ( empty( $values['sol_pay_service'] ) && empty( $values['sol_pay_ref'] ) ) {
		return;
	}
	if ( ! empty( $values['sol_pay_service'] ) ) {
		$line->add_meta_data( '_sol_pay_service', $values['sol_pay_service'], true );
		$shown = false;
		foreach ( $line->get_meta_data() as $m ) {
			$shown = $shown || ( is_string( $m->value ) && $m->value === $values['sol_pay_service'] && '_sol_pay_service' !== $m->key );
		}
		if ( ! $shown ) {
			$line->add_meta_data( 'Service', $values['sol_pay_service'], true );
		}
	}
	if ( ! empty( $values['sol_pay_ref'] ) ) {
		$line->add_meta_data( '_sol_pay_ref', $values['sol_pay_ref'], true );
	}
}, 10, 3 );

/*
 * 1b. GST (10%) on service payments for services that carry GST, none for the others.
 * With WooCommerce taxes on and a GST rate set up (SOL Setup → GST at checkout), the line is made taxable or
 * not, so WooCommerce adds the GST and shows it on the tax invoice as usual. Otherwise a "GST (10%)" line is
 * added to the order.
 */
function sol_pay_wc_gst_ready() {
	static $ready = null;
	if ( null === $ready ) {
		$ready = function_exists( 'wc_tax_enabled' ) && wc_tax_enabled() && class_exists( 'WC_Tax' ) && (bool) WC_Tax::get_base_tax_rates( '' );
	}
	return $ready;
}

add_action( 'woocommerce_before_calculate_totals', function ( $cart ) {
	if ( ! function_exists( 'sol_is_service_payment' ) || ! function_exists( 'wc_tax_enabled' ) || ! wc_tax_enabled() ) {
		return;
	}
	foreach ( $cart->get_cart() as $item ) {
		if ( empty( $item['data'] ) || ! sol_is_service_payment( (int) $item['product_id'] ) ) {
			continue;
		}
		$gst = sol_pay_gst_applies( sol_pay_find_service( $item ) ) && sol_pay_wc_gst_ready();
		$item['data']->set_tax_status( $gst ? 'taxable' : 'none' );
		if ( $gst ) {
			$item['data']->set_tax_class( '' );
		}
	}
}, 20 );

add_action( 'woocommerce_cart_calculate_fees', function ( $cart ) {
	if ( ! function_exists( 'sol_is_service_payment' ) || sol_pay_wc_gst_ready() ) {
		return;
	}
	$base = 0.0;
	foreach ( $cart->get_cart() as $item ) {
		if ( ! empty( $item['data'] ) && sol_is_service_payment( (int) $item['product_id'] ) && sol_pay_gst_applies( sol_pay_find_service( $item ) ) ) {
			$base += (float) $item['line_subtotal'];
		}
	}
	if ( $base > 0 ) {
		$cart->add_fee( sprintf( 'GST (%d%%)', (int) round( SOL_GST_RATE * 100 ) ), round( $base * SOL_GST_RATE, 2 ), false );
	}
} );

/* ------------------------------------------------------------------ */
/* Orders that are service payments                                    */
/* ------------------------------------------------------------------ */

/** The service payment line of an order, or null. */
function sol_pay_order_line( $order ) {
	if ( ! $order instanceof WC_Order || ! function_exists( 'sol_is_service_payment' ) ) {
		return null;
	}
	foreach ( $order->get_items() as $line ) {
		if ( sol_is_service_payment( (int) $line->get_product_id() ) ) {
			return $line;
		}
	}
	return null;
}

/** Plain facts about a service payment order, for the list and the email. */
function sol_pay_order_facts( $order ) {
	$line = sol_pay_order_line( $order );
	if ( ! $line ) {
		return null;
	}
	$meta = array();
	foreach ( $line->get_meta_data() as $m ) {
		if ( is_scalar( $m->value ) && '' !== (string) $m->value ) {
			$meta[ $m->key ] = (string) $m->value;
		}
	}
	$service = isset( $meta['_sol_pay_service'] ) ? $meta['_sol_pay_service'] : sol_pay_find_service( $meta );
	$ref     = isset( $meta['_sol_pay_ref'] ) ? $meta['_sol_pay_ref'] : '';
	if ( '' === $ref ) {
		foreach ( $meta as $k => $v ) {
			if ( preg_match( '/ref|invoice|quote/i', $k ) ) {
				$ref = $v;
				break;
			}
		}
	}
	$gst = 0.0;
	foreach ( $order->get_fees() as $fee ) {
		if ( 0 === stripos( $fee->get_name(), 'GST' ) ) {
			$gst += (float) $fee->get_total();
		}
	}
	$gst += (float) $order->get_total_tax();
	return array(
		'id'       => $order->get_id(),
		'number'   => $order->get_order_number(),
		'date'     => $order->get_date_created(),
		'paid'     => $order->get_date_paid(),
		'status'   => wc_get_order_status_name( $order->get_status() ),
		'is_paid'  => $order->is_paid(),
		'name'     => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
		'email'    => $order->get_billing_email(),
		'phone'    => $order->get_billing_phone(),
		'business' => $order->get_billing_company(),
		'service'  => $service,
		'ref'      => $ref,
		'amount'   => (float) $line->get_total(),
		'gst'      => $gst,
		'total'    => (float) $order->get_total(),
		'method'   => $order->get_payment_method_title(),
		'currency' => $order->get_currency(),
		'edit'     => method_exists( $order, 'get_edit_order_url' ) ? $order->get_edit_order_url() : admin_url( 'post.php?post=' . $order->get_id() . '&action=edit' ),
	);
}

/** Latest service payment orders (newest first). */
function sol_pay_recent_orders( $limit = 100 ) {
	if ( ! function_exists( 'wc_get_orders' ) ) {
		return array();
	}
	$out   = array();
	$page  = 1;
	$batch = 100;
	while ( count( $out ) < $limit && $page <= 10 ) {
		$orders = wc_get_orders( array( 'limit' => $batch, 'paged' => $page, 'orderby' => 'date', 'order' => 'DESC', 'type' => 'shop_order', 'status' => array_keys( wc_get_order_statuses() ) ) );
		if ( ! $orders ) {
			break;
		}
		foreach ( $orders as $order ) {
			$f = sol_pay_order_facts( $order );
			if ( $f ) {
				$out[] = $f;
			}
		}
		if ( count( $orders ) < $batch ) {
			break;
		}
		$page++;
	}
	return array_slice( $out, 0, $limit );
}

/* 2. Help Desk → Payments. */
add_action( 'admin_menu', function () {
	if ( ! defined( 'SOL_LIVE_PAGE' ) || ! class_exists( 'WooCommerce' ) ) {
		return;
	}
	add_submenu_page( SOL_LIVE_PAGE, 'Service payments', 'Payments', 'sol_help_desk', 'sol-payments', 'sol_pay_admin_page' );
}, 21 );

function sol_pay_admin_page() {
	if ( ! current_user_can( 'sol_help_desk' ) ) {
		wp_die( 'Not allowed.' );
	}
	$rows     = sol_pay_recent_orders( 100 );
	$can_edit = current_user_can( 'edit_shop_orders' );
	$money    = function ( $n, $cur ) {
		return html_entity_decode( wp_strip_all_tags( wc_price( $n, array( 'currency' => $cur ) ) ), ENT_QUOTES, 'UTF-8' );
	};
	$paid_total = 0.0;
	$month      = wp_date( 'Y-m' );
	foreach ( $rows as $r ) {
		if ( $r['is_paid'] && $r['paid'] && wp_date( 'Y-m', $r['paid']->getTimestamp() ) === $month ) {
			$paid_total += $r['total'];
		}
	}
	?>
	<div class="wrap">
		<h1>Service payments</h1>
		<p>Payments made through the <a href="<?php echo esc_url( sol_payment_url( 'admin' ) ); ?>" target="_blank" rel="noopener">service payment form</a>, newest first. <strong>Paid</strong> means the payment went through (status Processing or Completed). The team is emailed each time one is paid.</p>
		<p><strong>Paid this month:</strong> <?php echo esc_html( $money( $paid_total, get_woocommerce_currency() ) ); ?></p>
		<style>
			.sol-pay-table td, .sol-pay-table th { vertical-align: top; }
			.sol-pay-badge { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 12px; font-weight: 600; background: #f0f0f1; }
			.sol-pay-badge.is-paid { background: #d1fae5; color: #065f46; }
			.sol-pay-badge.is-wait { background: #fef3c7; color: #92400e; }
		</style>
		<table class="widefat striped sol-pay-table">
			<thead><tr><th>Date</th><th>Client</th><th>Service</th><th>Amount</th><th>GST</th><th>Total</th><th>Status</th><th>Reference</th><th>Order</th></tr></thead>
			<tbody>
			<?php if ( ! $rows ) : ?>
				<tr><td colspan="9">No service payments yet.</td></tr>
			<?php endif; ?>
			<?php foreach ( $rows as $r ) : ?>
				<tr>
					<td><?php echo esc_html( $r['date'] ? wp_date( 'j M Y, g:i a', $r['date']->getTimestamp() ) : '' ); ?></td>
					<td>
						<strong><?php echo esc_html( $r['name'] ); ?></strong>
						<?php if ( $r['business'] ) : ?><br><?php echo esc_html( $r['business'] ); ?><?php endif; ?>
						<br><a href="mailto:<?php echo esc_attr( $r['email'] ); ?>"><?php echo esc_html( $r['email'] ); ?></a>
						<?php if ( $r['phone'] ) : ?><br><a href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', $r['phone'] ) ); ?>"><?php echo esc_html( $r['phone'] ); ?></a><?php endif; ?>
					</td>
					<td><?php echo esc_html( $r['service'] ? $r['service'] : '—' ); ?></td>
					<td><?php echo esc_html( $money( $r['amount'], $r['currency'] ) ); ?></td>
					<td><?php echo esc_html( $r['gst'] > 0 ? $money( $r['gst'], $r['currency'] ) : '—' ); ?></td>
					<td><strong><?php echo esc_html( $money( $r['total'], $r['currency'] ) ); ?></strong></td>
					<td><span class="sol-pay-badge <?php echo $r['is_paid'] ? 'is-paid' : 'is-wait'; ?>"><?php echo esc_html( $r['is_paid'] ? 'Paid' : $r['status'] ); ?></span><?php if ( $r['method'] ) : ?><br><small><?php echo esc_html( $r['method'] ); ?></small><?php endif; ?></td>
					<td><?php echo esc_html( $r['ref'] ? $r['ref'] : '—' ); ?></td>
					<td>
						<?php if ( $can_edit ) : ?>
							<a href="<?php echo esc_url( $r['edit'] ); ?>">#<?php echo esc_html( $r['number'] ); ?></a>
						<?php else : ?>
							#<?php echo esc_html( $r['number'] ); ?>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php
}

/* 3. Email the team when a service payment is paid. */
function sol_pay_notify_team( $order_id ) {
	$order = wc_get_order( $order_id );
	if ( ! $order || $order->get_meta( '_sol_pay_notified' ) ) {
		return;
	}
	$f = sol_pay_order_facts( $order );
	if ( ! $f ) {
		return;
	}
	$order->update_meta_data( '_sol_pay_notified', time() );
	$order->save_meta_data();
	$to    = sol_opt( 'notification_email', get_option( 'admin_email' ) );
	$money = function ( $n ) use ( $f ) {
		return html_entity_decode( wp_strip_all_tags( wc_price( $n, array( 'currency' => $f['currency'] ) ) ), ENT_QUOTES, 'UTF-8' );
	};
	$rows = array(
		'Client'    => $f['name'],
		'Business'  => $f['business'],
		'Email'     => $f['email'],
		'Phone'     => $f['phone'],
		'Service'   => $f['service'],
		'Reference' => $f['ref'],
		'Amount'    => $money( $f['amount'] ),
		'GST'       => $f['gst'] > 0 ? $money( $f['gst'] ) : '',
		'Total paid' => $money( $f['total'] ),
		'Paid by'   => $f['method'],
		'Order'     => '#' . $f['number'],
	);
	$html = '<p><strong>A service payment has been made on the website.</strong></p><table cellpadding="6" style="border-collapse:collapse">';
	foreach ( $rows as $k => $v ) {
		if ( '' !== (string) $v ) {
			$html .= '<tr><td style="color:#64748b">' . esc_html( $k ) . '</td><td><strong>' . esc_html( $v ) . '</strong></td></tr>';
		}
	}
	$html   .= '</table><p><a href="' . esc_url( admin_url( 'admin.php?page=sol-payments' ) ) . '">See all payments (Help Desk → Payments)</a></p>';
	$subject = sprintf( 'Payment received: %s — %s (%s)', $money( $f['total'] ), $f['name'] ? $f['name'] : $f['email'], $f['service'] ? $f['service'] : 'service payment' );
	$headers = array( 'Content-Type: text/html; charset=UTF-8' );
	if ( $f['email'] ) {
		$headers[] = 'Reply-To: <' . sanitize_email( $f['email'] ) . '>';
	}
	wp_mail( $to, $subject, $html, $headers );
}
add_action( 'woocommerce_order_status_processing', 'sol_pay_notify_team' );
add_action( 'woocommerce_order_status_completed', 'sol_pay_notify_team' );
