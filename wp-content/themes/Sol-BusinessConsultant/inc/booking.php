<?php
/**
 * Online booking (v2.31.0). Visitors pick a real consultation time on the consultation form
 * (Book a Consultation page), instead of a preferred day and time of day.
 *
 * - Times come from the booking hours (default Monday to Friday, 8:30 am to 5:30 pm, 30 minutes each, site time:
 *   Melbourne), minus times already booked and times the team has blocked. Bookings close 4 hours before and open
 *   21 days ahead.
 * - A time can only be booked once: it is reserved before anything else is saved.
 * - The visitor gets a confirmation email with a calendar file, an "Add to Google Calendar" button and a cancel
 *   link, and a reminder the day before. The team email has the calendar file too.
 * - The team sees bookings, cancels them and blocks busy times under Help Desk → Bookings. Admins set the hours there.
 * - Without JavaScript, or if the times can't load, the form falls back to the preferred date and time fields.
 */

defined( 'ABSPATH' ) || exit;

const SOL_BOOKING_PAGE = 'sol-bookings';

add_action( 'init', function () {
	register_post_type( 'sol_booking', array(
		'label'           => 'Bookings',
		'public'          => false,
		'show_ui'         => false,
		'supports'        => array( 'title' ),
		'capability_type' => 'post',
	) );
} );

/* ------------------------------------------------------------------ */
/* Settings and times                                                  */
/* ------------------------------------------------------------------ */

function sol_booking_settings() {
	$d = array(
		'on'     => 1,
		'days'   => array( 1, 2, 3, 4, 5 ), // ISO weekdays, 1 = Monday
		'start'  => '08:30',
		'end'    => '17:30',
		'length' => 30, // minutes
		'notice' => 4,  // hours
		'ahead'  => 21, // days
	);
	$s = get_option( 'sol_booking_settings' );
	return is_array( $s ) ? array_merge( $d, $s ) : $d;
}

function sol_booking_on() {
	return (bool) sol_booking_settings()['on'];
}

/** "Melbourne time" for the site's own time zone name, otherwise the zone itself. */
function sol_booking_tz_label() {
	$tz = wp_timezone_string();
	return 0 === strpos( $tz, 'Australia/' ) ? str_replace( '_', ' ', substr( $tz, 10 ) ) . ' time' : $tz;
}

function sol_booking_when( $ts, $format = 'l j F Y, g:i a' ) {
	return wp_date( $format, (int) $ts );
}

/** Blocked times: array of array( id, date Y-m-d, from H:i or '', to H:i or '', note ). Past ones are dropped. */
function sol_booking_blocks() {
	$today = wp_date( 'Y-m-d' );
	return array_values( array_filter( (array) get_option( 'sol_booking_blocks', array() ), function ( $b ) use ( $today ) {
		return is_array( $b ) && ! empty( $b['date'] ) && $b['date'] >= $today;
	} ) );
}

/** Start times (timestamps) of confirmed bookings in a range, as keys. */
function sol_booking_taken( $from, $to ) {
	$q = new WP_Query( array(
		'post_type'      => 'sol_booking',
		'post_status'    => 'private',
		'posts_per_page' => 500,
		'fields'         => 'ids',
		'no_found_rows'  => true,
		'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
			array( 'key' => '_status', 'value' => 'confirmed' ),
			array( 'key' => '_start', 'value' => array( (int) $from, (int) $to ), 'compare' => 'BETWEEN', 'type' => 'NUMERIC' ),
		),
	) );
	$out = array();
	foreach ( $q->posts as $id ) {
		$out[ (int) get_post_meta( $id, '_start', true ) ] = true;
	}
	return $out;
}

/** Free times, by day: array( array( date, label, slots => array( array( t, label ) ) ) ). Days without free times are left out. */
function sol_booking_slots() {
	$s      = sol_booking_settings();
	$tz     = wp_timezone();
	$len    = max( 15, (int) $s['length'] );
	$open   = time() + (int) $s['notice'] * HOUR_IN_SECONDS;
	$today  = new DateTimeImmutable( 'today', $tz );
	$taken  = sol_booking_taken( $today->getTimestamp(), $today->modify( '+' . ( (int) $s['ahead'] + 1 ) . ' days' )->getTimestamp() );
	$blocks = array();
	foreach ( sol_booking_blocks() as $b ) {
		$blocks[ $b['date'] ][] = $b;
	}
	$days = array();
	for ( $i = 0; $i <= (int) $s['ahead']; $i++ ) {
		$day = $today->modify( '+' . $i . ' days' );
		$ymd = $day->format( 'Y-m-d' );
		if ( ! in_array( (int) $day->format( 'N' ), array_map( 'intval', (array) $s['days'] ), true ) ) {
			continue;
		}
		$slot  = new DateTimeImmutable( $ymd . ' ' . $s['start'], $tz );
		$end   = new DateTimeImmutable( $ymd . ' ' . $s['end'], $tz );
		$slots = array();
		while ( $slot->modify( '+' . $len . ' minutes' ) <= $end ) {
			$t    = $slot->getTimestamp();
			$hm   = $slot->format( 'H:i' );
			$hm2  = $slot->modify( '+' . $len . ' minutes' )->format( 'H:i' );
			$busy = isset( $taken[ $t ] ) || $t < $open;
			foreach ( isset( $blocks[ $ymd ] ) ? $blocks[ $ymd ] : array() as $b ) {
				if ( '' === $b['from'] || ( $hm < ( '' === $b['to'] ? '24:00' : $b['to'] ) && $hm2 > $b['from'] ) ) {
					$busy = true;
				}
			}
			if ( ! $busy ) {
				$slots[] = array( 't' => $t, 'label' => wp_date( 'g:i a', $t ) );
			}
			$slot = $slot->modify( '+' . $len . ' minutes' );
		}
		if ( $slots ) {
			$days[] = array( 'date' => $ymd, 'day' => wp_date( 'D', $day->getTimestamp() ), 'num' => wp_date( 'j M', $day->getTimestamp() ), 'label' => wp_date( 'l j F', $day->getTimestamp() ), 'slots' => $slots );
		}
	}
	return $days;
}

function sol_booking_is_free( $ts ) {
	foreach ( sol_booking_slots() as $d ) {
		foreach ( $d['slots'] as $sl ) {
			if ( (int) $sl['t'] === (int) $ts ) {
				return true;
			}
		}
	}
	return false;
}

/* ------------------------------------------------------------------ */
/* Booking                                                             */
/* ------------------------------------------------------------------ */

/**
 * Reserve a free time and save the booking. Returns the booking ID, or 0 if the time is no longer free.
 * The reservation is an option named after the time: adding it fails if it already exists, so two people
 * can't book the same time even at the same moment.
 */
function sol_booking_take( $ts, $data ) {
	$ts = (int) $ts;
	if ( ! sol_booking_on() || ! sol_booking_is_free( $ts ) ) {
		return 0;
	}
	$lock = 'sol_bk_' . $ts;
	if ( ! add_option( $lock, time(), '', false ) ) {
		// A reservation left behind by a failed request (no booking for it after 2 minutes) is cleared once.
		if ( sol_booking_taken( $ts, $ts ) || time() - (int) get_option( $lock ) < 2 * MINUTE_IN_SECONDS ) {
			return 0;
		}
		delete_option( $lock );
		if ( ! add_option( $lock, time(), '', false ) ) {
			return 0;
		}
	}
	$len = max( 15, (int) sol_booking_settings()['length'] );
	$id  = wp_insert_post( array(
		'post_type'   => 'sol_booking',
		'post_status' => 'private',
		'post_title'  => $data['name'] . ' — ' . sol_booking_when( $ts, 'D j M, g:i a' ),
	) );
	if ( ! $id || is_wp_error( $id ) ) {
		delete_option( $lock );
		return 0;
	}
	$meta = array(
		'_start'   => $ts,
		'_end'     => $ts + $len * MINUTE_IN_SECONDS,
		'_status'  => 'confirmed',
		'_token'   => wp_generate_password( 24, false ),
		'_name'    => $data['name'],
		'_email'   => $data['email'],
		'_phone'   => $data['phone'],
		'_company' => $data['company'],
		'_service' => sol_booking_service_label( $data ),
		'_meeting' => $data['meeting'],
		'_message' => $data['message'],
	);
	foreach ( $meta as $k => $v ) {
		update_post_meta( $id, $k, $v );
	}
	if ( $ts - DAY_IN_SECONDS > time() + HOUR_IN_SECONDS ) {
		wp_schedule_single_event( $ts - DAY_IN_SECONDS, 'sol_booking_reminder', array( (int) $id ) );
	}
	return (int) $id;
}

function sol_booking_service_label( $data ) {
	$services = sol_service_options();
	$v        = '' !== $data['selection'] ? $data['selection'] : $data['service'];
	if ( isset( $services[ $v ] ) ) {
		return $services[ $v ];
	}
	return 'general_enquiry' === $v || '' === $v ? 'Consultation' : $v;
}

function sol_booking_meetings() {
	return array( 'phone' => 'Phone call', 'video' => 'Video call (Microsoft Teams or Zoom)' );
}

function sol_booking_get( $id ) {
	$m = function ( $k ) use ( $id ) {
		return get_post_meta( $id, $k, true );
	};
	$meet = sol_booking_meetings();
	return array(
		'id'      => (int) $id,
		'start'   => (int) $m( '_start' ),
		'end'     => (int) $m( '_end' ),
		'status'  => (string) $m( '_status' ),
		'token'   => (string) $m( '_token' ),
		'name'    => (string) $m( '_name' ),
		'email'   => (string) $m( '_email' ),
		'phone'   => (string) $m( '_phone' ),
		'company' => (string) $m( '_company' ),
		'service' => (string) $m( '_service' ),
		'meeting' => isset( $meet[ $m( '_meeting' ) ] ) ? $meet[ $m( '_meeting' ) ] : $meet['phone'],
		'message' => (string) $m( '_message' ),
		'enquiry' => (int) $m( '_enquiry' ),
	);
}

function sol_booking_manage_url( $b ) {
	return add_query_arg( 'sol_booking', rawurlencode( $b['token'] ), home_url( '/' ) );
}

function sol_booking_google_url( $b ) {
	return add_query_arg( array(
		'action'  => 'TEMPLATE',
		'text'    => rawurlencode( 'Consultation with ' . sol_email_company() ),
		'dates'   => gmdate( 'Ymd\THis\Z', $b['start'] ) . '/' . gmdate( 'Ymd\THis\Z', $b['end'] ),
		'details' => rawurlencode( $b['service'] . ' — ' . $b['meeting'] . '. To change or cancel: ' . sol_booking_manage_url( $b ) ),
	), 'https://calendar.google.com/calendar/render' );
}

/** A calendar file (.ics) for the booking, written to a temporary file for the email. '' if it can't be written. */
function sol_booking_ics_file( $id, $cancel = false ) {
	$b    = sol_booking_get( $id );
	$host = wp_parse_url( home_url(), PHP_URL_HOST );
	$esc  = function ( $s ) {
		return str_replace( array( '\\', ';', ',', "\r\n", "\n" ), array( '\\\\', '\;', '\,', '\n', '\n' ), (string) $s );
	};
	$team = sol_opt( 'notification_email', get_option( 'admin_email' ) );
	$ics  = implode( "\r\n", array(
		'BEGIN:VCALENDAR',
		'VERSION:2.0',
		'PRODID:-//SOL Business Consultant//Bookings//EN',
		'METHOD:PUBLISH',
		'BEGIN:VEVENT',
		'UID:booking-' . $b['id'] . '@' . $host,
		'DTSTAMP:' . gmdate( 'Ymd\THis\Z' ),
		'DTSTART:' . gmdate( 'Ymd\THis\Z', $b['start'] ),
		'DTEND:' . gmdate( 'Ymd\THis\Z', $b['end'] ),
		'SUMMARY:' . $esc( ( $cancel ? 'Cancelled: ' : '' ) . 'Consultation with ' . sol_email_company() . ' (' . $b['name'] . ')' ),
		'DESCRIPTION:' . $esc( $b['service'] . ' — ' . $b['meeting'] . "\nPhone: " . $b['phone'] . "\nEmail: " . $b['email'] . "\nChange or cancel: " . sol_booking_manage_url( $b ) ),
		'ORGANIZER;CN=' . $esc( sol_email_company() ) . ':mailto:' . $team,
		'STATUS:' . ( $cancel ? 'CANCELLED' : 'CONFIRMED' ),
		'BEGIN:VALARM',
		'TRIGGER:-PT30M',
		'ACTION:DISPLAY',
		'DESCRIPTION:Consultation with ' . $esc( sol_email_company() ),
		'END:VALARM',
		'END:VEVENT',
		'END:VCALENDAR',
	) ) . "\r\n";
	// Calendar files wrap lines longer than 75 bytes (a space starts each continuation), without splitting a character.
	$ics = preg_replace_callback( '/^.{75,}$/m', function ( $m ) {
		$line = rtrim( $m[0], "\r" );
		$out  = array();
		while ( strlen( $line ) > 74 ) {
			$part  = mb_strcut( $line, 0, 74, 'UTF-8' );
			$out[] = $part;
			$line  = ' ' . substr( $line, strlen( $part ) );
		}
		$out[] = $line;
		return implode( "\r\n", $out ) . "\r";
	}, $ics );
	$dir = trailingslashit( get_temp_dir() ) . 'sol-ics-' . wp_hash( 'ics' );
	if ( ! wp_mkdir_p( $dir ) ) {
		return '';
	}
	foreach ( (array) glob( $dir . '/*.ics' ) as $old ) { // files from earlier days
		if ( $old && filemtime( $old ) < time() - DAY_IN_SECONDS ) {
			@unlink( $old ); // phpcs:ignore
		}
	}
	$file = $dir . '/sol-consultation-' . (int) $id . ( $cancel ? '-cancelled' : '' ) . '.ics';
	return false !== file_put_contents( $file, $ics ) ? $file : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
}

/** The fields the enquiry and its emails carry for a booking. */
function sol_booking_fill( $id, $data ) {
	$b                      = sol_booking_get( $id );
	$data['booking']        = $b['id'];
	$data['booked_time']    = sol_booking_when( $b['start'] ) . ' (' . sol_booking_tz_label() . ')';
	$data['meeting']        = $b['meeting'];
	$data['preferred_date'] = wp_date( 'Y-m-d', $b['start'] );
	$data['preferred_time'] = wp_date( 'g:i a', $b['start'] ) . ' (booked)';
	return $data;
}

function sol_booking_message( $id ) {
	$b = sol_booking_get( $id );
	return 'You’re booked for ' . sol_booking_when( $b['start'] ) . ' (' . sol_booking_tz_label() . '). A confirmation email with a calendar invite is on its way.';
}

/** Cancel a booking: frees the time, updates the calendar and emails the visitor and the team. */
function sol_booking_cancel( $id, $by ) {
	$b = sol_booking_get( $id );
	if ( 'confirmed' !== $b['status'] ) {
		return false;
	}
	update_post_meta( $id, '_status', 'cancelled' );
	update_post_meta( $id, '_cancelled_by', $by );
	delete_option( 'sol_bk_' . $b['start'] );
	wp_clear_scheduled_hook( 'sol_booking_reminder', array( (int) $id ) );
	$ics  = sol_booking_ics_file( $id, true );
	$team = sol_opt( 'notification_email', get_option( 'admin_email' ) );
	sol_email_send_template( 'booking_cancelled', $b['email'], array( 'name' => strtok( $b['name'], ' ' ), 'when' => sol_booking_when( $b['start'] ) . ' (' . sol_booking_tz_label() . ')', 'service' => $b['service'], 'by' => $by, 'rebook' => sol_booking_page_url() ), is_email( $team ) ? array( 'Reply-To: <' . $team . '>' ) : array(), $ics ? array( $ics ) : array() );
	sol_email_send_template( 'enquiry_notification', $team, array( 'variant' => 'consultation', 'fields' => array(
		'Form'        => 'Booking cancelled (' . ( 'visitor' === $by ? 'by the visitor' : 'by the team' ) . ')',
		'Booked time' => sol_booking_when( $b['start'] ) . ' (' . sol_booking_tz_label() . ')',
		'Name'        => $b['name'],
		'Email'       => $b['email'],
		'Phone'       => $b['phone'],
		'Service'     => $b['service'],
	) ), array( 'Reply-To: <' . $b['email'] . '>' ), $ics ? array( $ics ) : array() );
	return true;
}

/** The Book a Consultation page, for "book another time" links. */
function sol_booking_page_url() {
	$p = get_page_by_path( 'book-consultation' );
	return $p ? get_permalink( $p ) : home_url( '/book-consultation/' );
}

// Reminder the day before.
add_action( 'sol_booking_reminder', function ( $id ) {
	$b = sol_booking_get( (int) $id );
	if ( 'confirmed' !== $b['status'] || $b['start'] < time() ) {
		return;
	}
	sol_email_send_template( 'consultation_reminder', $b['email'], array( 'name' => strtok( $b['name'], ' ' ), 'when' => $b['start'], 'service' => $b['service'] ) );
} );

/* ------------------------------------------------------------------ */
/* Emails                                                              */
/* ------------------------------------------------------------------ */

add_filter( 'sol_email_templates', function ( $t ) {
	$soon = time() + 2 * DAY_IN_SECONDS;
	$t['booking_confirmed'] = array( 'group' => 'Website forms', 'label' => 'Consultation booked', 'used' => 'A visitor books a time online (sent to the visitor).', 'sample' => array( 'name' => 'Jane', 'when' => wp_date( 'l j F Y, g:i a', $soon ) . ' (Melbourne time)', 'service' => 'NDIS Registration Support', 'meeting' => 'Phone call', 'phone' => '0400 000 000', 'manage' => home_url( '/' ), 'google' => 'https://calendar.google.com/' ), 'build' => 'sol_email_tpl_booking_confirmed' );
	$t['booking_cancelled'] = array( 'group' => 'Website forms', 'label' => 'Consultation cancelled', 'used' => 'A booking is cancelled by the visitor or the team (sent to the visitor).', 'sample' => array( 'name' => 'Jane', 'when' => wp_date( 'l j F Y, g:i a', $soon ) . ' (Melbourne time)', 'service' => 'NDIS Registration Support', 'by' => 'visitor', 'rebook' => home_url( '/book-consultation/' ) ), 'build' => 'sol_email_tpl_booking_cancelled' );
	return $t;
} );

function sol_email_tpl_booking_confirmed( $d ) {
	$rows = array(
		array( 'Date and time', sol_email_value( $d['when'] ) ),
		array( 'Service', sol_email_value( $d['service'] ) ),
		array( 'How we’ll meet', sol_email_value( $d['meeting'] ) ),
	);
	$how = false !== stripos( (string) $d['meeting'], 'video' )
		? 'We’ll email you a video call link before the meeting.'
		: ( '' !== (string) sol_get( $d, 'phone' ) ? 'We’ll call you on ' . sol_email_value( $d['phone'] ) . '.' : 'We’ll call you at that time. Reply with your best phone number if you haven’t given one.' );
	return array(
		'subject'   => 'Booked: your SOL consultation on ' . sol_email_value( $d['when'] ),
		'title'     => 'Your consultation is booked',
		'preheader' => 'See you on ' . sol_email_value( $d['when'] ) . '.',
		'note'      => 'This is a service email about your consultation with ' . sol_email_company() . '.',
		'blocks'    => array(
			array( 'p', sol_email_hello( $d['name'] ) ),
			array( 'p', 'Thanks for booking. Your consultation with ' . sol_email_company() . ' is confirmed.' ),
			array( 'rows', $rows ),
			array( 'p', $how . ' The calendar file attached adds it to Outlook or Apple Calendar.' ),
			array( 'button', 'Add to Google Calendar', sol_email_value( $d['google'] ) ),
			array( 'p', 'Need a different time? [Change or cancel your booking](' . sol_email_value( $d['manage'] ) . ') or reply to this email.' ),
		),
	);
}

function sol_email_tpl_booking_cancelled( $d ) {
	return array(
		'subject'   => 'Cancelled: your SOL consultation on ' . sol_email_value( $d['when'] ),
		'title'     => 'Consultation cancelled',
		'preheader' => 'Your booking has been cancelled.',
		'note'      => 'This is a service email about your consultation with ' . sol_email_company() . '.',
		'blocks'    => array(
			array( 'p', sol_email_hello( $d['name'] ) ),
			array( 'p', 'visitor' === sol_get( $d, 'by' ) ? 'Your consultation has been cancelled, as you asked.' : 'We’ve had to cancel your consultation. Sorry for the change. Please pick another time that suits you.' ),
			array( 'rows', array( array( 'Was booked for', sol_email_value( $d['when'] ) ), array( 'Service', sol_email_value( $d['service'] ) ) ) ),
			array( 'button', 'Book another time', sol_email_value( $d['rebook'] ) ),
		),
	);
}

/* ------------------------------------------------------------------ */
/* Times for the form (not cached, so they're always current)          */
/* ------------------------------------------------------------------ */

add_action( 'rest_api_init', function () {
	register_rest_route( 'sol/v1', '/booking-slots', array(
		'methods'             => 'GET',
		'permission_callback' => '__return_true',
		'callback'            => function () {
			$r = new WP_REST_Response( array( 'on' => sol_booking_on(), 'tz' => sol_booking_tz_label(), 'days' => sol_booking_on() ? sol_booking_slots() : array() ) );
			$r->header( 'Cache-Control', 'no-store, max-age=0' );
			return $r;
		},
	) );
} );

/** The time picker inside the consultation form (assets/js/sol-booking.js fills it). */
function sol_booking_picker( $uid ) {
	if ( ! sol_booking_on() ) {
		return false;
	}
	wp_enqueue_style( 'sol-booking', SOL_URI . 'assets/css/sol-booking.css', array( 'sol' ), SOL_THEME_VERSION );
	wp_enqueue_script( 'sol-booking', SOL_URI . 'assets/js/sol-booking.js', array(), SOL_THEME_VERSION, true );
	wp_localize_script( 'sol-booking', 'SOLBOOK', array( 'api' => esc_url_raw( rest_url( 'sol/v1/booking-slots' ) ) ) );
	?>
	<fieldset class="sol-book" data-sol-book hidden>
		<legend>Pick a time <span class="sol-book__tz"></span></legend>
		<div class="sol-book__days" role="tablist" aria-label="Day"></div>
		<div class="sol-book__times" role="radiogroup" aria-label="Time"></div>
		<p class="sol-book__picked" aria-live="polite"></p>
		<input type="hidden" name="slot" value="">
		<div class="sol-form__row">
			<label class="sol-field" for="<?php echo esc_attr( $uid ); ?>-meeting"><span>How should we meet?</span>
				<select id="<?php echo esc_attr( $uid ); ?>-meeting" name="meeting">
					<?php foreach ( sol_booking_meetings() as $k => $v ) : ?><option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $v ); ?></option><?php endforeach; ?>
				</select>
			</label>
		</div>
		<button type="button" class="sol-book__other" data-sol-book-other>None of these times suit me</button>
	</fieldset>
	<?php
	return true;
}

/* ------------------------------------------------------------------ */
/* Change or cancel (link in the confirmation email)                   */
/* ------------------------------------------------------------------ */

function sol_booking_by_token( $token ) {
	if ( ! is_string( $token ) || ! preg_match( '/^[A-Za-z0-9]{24}$/', $token ) ) {
		return 0;
	}
	$ids = get_posts( array( 'post_type' => 'sol_booking', 'post_status' => 'private', 'fields' => 'ids', 'posts_per_page' => 1, 'meta_key' => '_token', 'meta_value' => $token ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
	return $ids ? (int) $ids[0] : 0;
}

add_action( 'template_redirect', function () {
	if ( empty( $_GET['sol_booking'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		return;
	}
	$token = sanitize_text_field( wp_unslash( $_GET['sol_booking'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
	$id    = sol_booking_by_token( $token );
	$done  = false;
	// The cancel button posts back with the token, so link checkers and email scanners opening the link don't cancel.
	if ( $id && 'POST' === ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) && isset( $_POST['sol_booking_cancel'] ) && hash_equals( $token, sanitize_text_field( wp_unslash( $_POST['sol_booking_cancel'] ) ) ) ) { // phpcs:ignore
		$done = sol_booking_cancel( $id, 'visitor' );
	}
	nocache_headers();
	header( 'X-Robots-Tag: noindex, nofollow' );
	add_filter( 'wp_robots', 'wp_robots_no_robots' );
	add_filter( 'pre_get_document_title', function () {
		return 'Your consultation booking';
	}, 99 );
	$b = $id ? sol_booking_get( $id ) : null;
	add_action( 'wp_enqueue_scripts', function () {
		wp_enqueue_style( 'sol-booking', SOL_URI . 'assets/css/sol-booking.css', array( 'sol' ), SOL_THEME_VERSION );
	}, 30 );
	get_header();
	?>
	<main id="sol-main" class="sol-main">
		<section class="sol-section">
			<div class="sol-container sol-container--narrow sol-book-manage">
				<?php if ( ! $b ) : ?>
					<h1>Booking not found</h1>
					<p>This link doesn’t match a booking. Please check the link in your email, or call us on <?php echo esc_html( sol_opt( 'phone' ) ); ?>.</p>
				<?php elseif ( 'cancelled' === $b['status'] ) : ?>
					<h1><?php echo $done ? 'Your booking is cancelled' : 'This booking was cancelled'; ?></h1>
					<p><?php echo esc_html( sol_booking_when( $b['start'] ) . ' (' . sol_booking_tz_label() . ')' ); ?><?php echo $done ? '. We’ve emailed you a confirmation.' : '.'; ?></p>
					<p><a class="sol-btn sol-btn--primary" href="<?php echo esc_url( sol_booking_page_url() ); ?>">Book another time</a></p>
				<?php elseif ( $b['start'] < time() ) : ?>
					<h1>This consultation has passed</h1>
					<p><?php echo esc_html( sol_booking_when( $b['start'] ) ); ?>.</p>
					<p><a class="sol-btn sol-btn--primary" href="<?php echo esc_url( sol_booking_page_url() ); ?>">Book a new consultation</a></p>
				<?php else : ?>
					<h1>Your consultation</h1>
					<ul class="sol-book-manage__list">
						<li><span>Date and time</span><strong><?php echo esc_html( sol_booking_when( $b['start'] ) . ' (' . sol_booking_tz_label() . ')' ); ?></strong></li>
						<li><span>Service</span><strong><?php echo esc_html( $b['service'] ); ?></strong></li>
						<li><span>How we’ll meet</span><strong><?php echo esc_html( $b['meeting'] ); ?></strong></li>
					</ul>
					<p>To move it, cancel this booking and pick a new time.</p>
					<form method="post" class="sol-book-manage__actions">
						<input type="hidden" name="sol_booking_cancel" value="<?php echo esc_attr( $token ); ?>">
						<button type="submit" class="sol-btn sol-btn--outline">Cancel this booking</button>
						<a class="sol-btn sol-btn--primary" href="<?php echo esc_url( sol_booking_page_url() ); ?>">Book another time</a>
					</form>
				<?php endif; ?>
			</div>
		</section>
	</main>
	<?php
	get_footer();
	exit;
}, 1 );

/* ------------------------------------------------------------------ */
/* Help Desk → Bookings                                                */
/* ------------------------------------------------------------------ */

add_action( 'admin_menu', function () {
	if ( ! defined( 'SOL_LIVE_PAGE' ) ) {
		return;
	}
	add_submenu_page( SOL_LIVE_PAGE, 'Bookings', 'Bookings', 'sol_help_desk', SOL_BOOKING_PAGE, 'sol_booking_admin_page' );
}, 20 );

add_action( 'admin_post_sol_booking_admin', function () {
	if ( ! current_user_can( 'sol_help_desk' ) ) {
		wp_die( 'Not allowed.' );
	}
	check_admin_referer( 'sol_booking_admin' );
	$do  = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
	$msg = '';
	if ( 'cancel' === $do && ! empty( $_POST['id'] ) ) {
		$msg = sol_booking_cancel( (int) $_POST['id'], 'team' ) ? 'cancelled' : 'error';
	} elseif ( 'block' === $do ) {
		$date = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';
		$from = isset( $_POST['from'] ) ? sanitize_text_field( wp_unslash( $_POST['from'] ) ) : '';
		$to   = isset( $_POST['to'] ) ? sanitize_text_field( wp_unslash( $_POST['to'] ) ) : '';
		$ok   = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) && ( '' === $from || preg_match( '/^\d{2}:\d{2}$/', $from ) ) && ( '' === $to || preg_match( '/^\d{2}:\d{2}$/', $to ) );
		if ( $ok ) {
			$blocks   = sol_booking_blocks();
			$blocks[] = array( 'id' => wp_generate_password( 8, false ), 'date' => $date, 'from' => $from, 'to' => '' === $from ? '' : $to, 'note' => isset( $_POST['note'] ) ? sanitize_text_field( wp_unslash( $_POST['note'] ) ) : '' );
			usort( $blocks, function ( $a, $b ) {
				return strcmp( $a['date'] . $a['from'], $b['date'] . $b['from'] );
			} );
			update_option( 'sol_booking_blocks', $blocks, false );
		}
		$msg = $ok ? 'blocked' : 'error';
	} elseif ( 'unblock' === $do && ! empty( $_POST['block'] ) ) {
		$id = sanitize_key( wp_unslash( $_POST['block'] ) );
		update_option( 'sol_booking_blocks', array_values( array_filter( sol_booking_blocks(), function ( $b ) use ( $id ) {
			return strtolower( $b['id'] ) !== $id;
		} ) ), false );
		$msg = 'unblocked';
	} elseif ( 'settings' === $do && current_user_can( 'manage_options' ) ) {
		$p    = wp_unslash( $_POST );
		$time = function ( $v, $d ) {
			return preg_match( '/^\d{2}:\d{2}$/', (string) $v ) ? $v : $d;
		};
		update_option( 'sol_booking_settings', array(
			'on'     => empty( $p['on'] ) ? 0 : 1,
			'days'   => array_values( array_intersect( array_map( 'intval', (array) ( isset( $p['days'] ) ? $p['days'] : array() ) ), range( 1, 7 ) ) ),
			'start'  => $time( isset( $p['start'] ) ? $p['start'] : '', '08:30' ),
			'end'    => $time( isset( $p['end'] ) ? $p['end'] : '', '17:30' ),
			'length' => in_array( (int) ( isset( $p['length'] ) ? $p['length'] : 30 ), array( 15, 20, 30, 45, 60, 90 ), true ) ? (int) $p['length'] : 30,
			'notice' => max( 0, min( 168, (int) ( isset( $p['notice'] ) ? $p['notice'] : 4 ) ) ),
			'ahead'  => max( 1, min( 90, (int) ( isset( $p['ahead'] ) ? $p['ahead'] : 21 ) ) ),
		), false );
		$msg = 'saved';
	}
	wp_safe_redirect( add_query_arg( array( 'page' => SOL_BOOKING_PAGE, 'msg' => $msg ), admin_url( 'admin.php' ) ) );
	exit;
} );

function sol_booking_admin_page() {
	if ( ! current_user_can( 'sol_help_desk' ) ) {
		return;
	}
	$s    = sol_booking_settings();
	$msgs = array( 'cancelled' => 'Booking cancelled. The visitor has been emailed.', 'blocked' => 'Time blocked.', 'unblocked' => 'Block removed.', 'saved' => 'Booking hours saved.', 'error' => 'That didn’t work. Please check and try again.' );
	$msg  = isset( $_GET['msg'] ) ? sanitize_key( wp_unslash( $_GET['msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	$q    = new WP_Query( array(
		'post_type'      => 'sol_booking',
		'post_status'    => 'private',
		'posts_per_page' => 200,
		'fields'         => 'ids',
		'meta_key'       => '_start', // phpcs:ignore WordPress.DB.SlowDBQuery
		'orderby'        => 'meta_value_num',
		'order'          => 'ASC',
		'meta_query'     => array( array( 'key' => '_start', 'value' => time() - 7 * DAY_IN_SECONDS, 'compare' => '>=', 'type' => 'NUMERIC' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
	) );
	$form = function ( $do, $fields, $label, $class = 'button' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">';
		wp_nonce_field( 'sol_booking_admin' );
		echo '<input type="hidden" name="action" value="sol_booking_admin"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">';
		foreach ( $fields as $k => $v ) {
			echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
		}
		echo '<button class="' . esc_attr( $class ) . '"' . ( 'cancel' === $do ? ' onclick="return confirm(\'Cancel this booking and email the visitor?\')"' : '' ) . '>' . esc_html( $label ) . '</button></form>';
	};
	$days = array( 1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun' );
	?>
	<div class="wrap sol-bk-admin">
		<h1>Bookings</h1>
		<?php if ( isset( $msgs[ $msg ] ) ) : ?><div class="notice notice-<?php echo 'error' === $msg ? 'error' : 'success'; ?> is-dismissible"><p><?php echo esc_html( $msgs[ $msg ] ); ?></p></div><?php endif; ?>
		<p>Visitors book from the consultation form on <a href="<?php echo esc_url( sol_booking_page_url() ); ?>" target="_blank">Book a Consultation</a>. Times are <?php echo esc_html( sol_booking_tz_label() ); ?>.<?php echo sol_booking_on() ? '' : ' <strong>Online booking is switched off.</strong>'; ?></p>

		<h2>Upcoming and last 7 days</h2>
		<table class="widefat striped">
			<thead><tr><th>When</th><th>Who</th><th>Service and meeting</th><th>Status</th><th></th></tr></thead>
			<tbody>
			<?php if ( ! $q->posts ) : ?><tr><td colspan="5">No bookings yet.</td></tr><?php endif; ?>
			<?php foreach ( $q->posts as $id ) : $b = sol_booking_get( $id ); ?>
				<tr<?php echo $b['start'] < time() ? ' style="opacity:.6"' : ''; ?>>
					<td><strong><?php echo esc_html( sol_booking_when( $b['start'], 'D j M' ) ); ?></strong><br><?php echo esc_html( sol_booking_when( $b['start'], 'g:i a' ) . ' – ' . sol_booking_when( $b['end'], 'g:i a' ) ); ?></td>
					<td><?php echo esc_html( $b['name'] ); ?><?php echo $b['company'] ? '<br>' . esc_html( $b['company'] ) : ''; ?><br><a href="mailto:<?php echo esc_attr( $b['email'] ); ?>"><?php echo esc_html( $b['email'] ); ?></a><?php echo $b['phone'] ? '<br><a href="tel:' . esc_attr( sol_tel( $b['phone'] ) ) . '">' . esc_html( $b['phone'] ) . '</a>' : ''; ?></td>
					<td><?php echo esc_html( $b['service'] ); ?><br><?php echo esc_html( $b['meeting'] ); ?><?php echo $b['message'] ? '<br><em>' . esc_html( wp_trim_words( $b['message'], 25 ) ) . '</em>' : ''; ?></td>
					<td><?php echo 'confirmed' === $b['status'] ? 'Booked' : 'Cancelled'; ?></td>
					<td><?php if ( 'confirmed' === $b['status'] && $b['start'] > time() ) { $form( 'cancel', array( 'id' => $id ), 'Cancel' ); } ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>

		<h2>Block time</h2>
		<p>Holidays, leave and meetings: blocked times can’t be booked. Leave “From” empty to block the whole day.</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sol-bk-admin__block">
			<?php wp_nonce_field( 'sol_booking_admin' ); ?>
			<input type="hidden" name="action" value="sol_booking_admin"><input type="hidden" name="do" value="block">
			<label>Date <input type="date" name="date" required min="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>"></label>
			<label>From <input type="time" name="from" step="900"></label>
			<label>To <input type="time" name="to" step="900"></label>
			<label>Reason <input type="text" name="note" placeholder="Public holiday, leave…"></label>
			<button class="button button-primary">Block</button>
		</form>
		<?php $blocks = sol_booking_blocks(); ?>
		<?php if ( $blocks ) : ?>
			<table class="widefat striped" style="max-width:720px;margin-top:12px">
				<tbody>
				<?php foreach ( $blocks as $bl ) : ?>
					<tr><td><?php echo esc_html( wp_date( 'D j M Y', strtotime( $bl['date'] . ' 12:00' ) ) ); ?></td><td><?php echo esc_html( '' === $bl['from'] ? 'All day' : $bl['from'] . ' – ' . ( $bl['to'] ? $bl['to'] : 'end of day' ) ); ?></td><td><?php echo esc_html( $bl['note'] ); ?></td><td><?php $form( 'unblock', array( 'block' => $bl['id'] ), 'Remove' ); ?></td></tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<?php if ( current_user_can( 'manage_options' ) ) : ?>
			<h2>Booking hours</h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'sol_booking_admin' ); ?>
				<input type="hidden" name="action" value="sol_booking_admin"><input type="hidden" name="do" value="settings">
				<table class="form-table" role="presentation">
					<tr><th>Online booking</th><td><label><input type="checkbox" name="on" value="1" <?php checked( $s['on'] ); ?>> Visitors can book a time (otherwise they request a preferred day)</label></td></tr>
					<tr><th>Days</th><td><?php foreach ( $days as $n => $d ) : ?><label style="margin-right:12px"><input type="checkbox" name="days[]" value="<?php echo (int) $n; ?>" <?php checked( in_array( $n, array_map( 'intval', $s['days'] ), true ) ); ?>> <?php echo esc_html( $d ); ?></label><?php endforeach; ?></td></tr>
					<tr><th>Hours</th><td><input type="time" name="start" value="<?php echo esc_attr( $s['start'] ); ?>"> to <input type="time" name="end" value="<?php echo esc_attr( $s['end'] ); ?>"></td></tr>
					<tr><th>Length</th><td><select name="length"><?php foreach ( array( 15, 20, 30, 45, 60, 90 ) as $l ) : ?><option value="<?php echo (int) $l; ?>" <?php selected( (int) $s['length'], $l ); ?>><?php echo (int) $l; ?> minutes</option><?php endforeach; ?></select></td></tr>
					<tr><th>Minimum notice</th><td><input type="number" name="notice" min="0" max="168" value="<?php echo (int) $s['notice']; ?>" style="width:80px"> hours</td></tr>
					<tr><th>Book up to</th><td><input type="number" name="ahead" min="1" max="90" value="<?php echo (int) $s['ahead']; ?>" style="width:80px"> days ahead</td></tr>
				</table>
				<?php submit_button( 'Save booking hours' ); ?>
			</form>
		<?php endif; ?>
	</div>
	<?php
}
