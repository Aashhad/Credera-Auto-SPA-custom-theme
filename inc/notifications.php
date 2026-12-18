<?php
/**
 * Automatic customer emails sent by a background job (WP-Cron, every 5 minutes):
 *  - a reminder shortly before each booked start time;
 *  - a "How was your wash?" email after the appointment, with 1–5 star buttons
 *    that open the feedback form (see inc/feedback.php).
 *
 * Booking received / confirmed / cancelled / payment-expired emails live in
 * inc/bookings.php, inc/payments.php and inc/orders.php.
 *
 * WP-Cron only runs when the site gets visits. On a live site, point a real cron
 * job at wp-cron.php every 5 minutes so reminders go out on time.
 *
 * @package Credera
 */

defined( 'ABSPATH' ) || exit;

/** Minutes before a start time that the reminder is sent. */
define( 'CS_REMINDER_MINUTES', 30 );

/** Minutes after an appointment ends that the feedback request is sent. */
define( 'CS_FEEDBACK_DELAY_MINUTES', 60 );

/** Appointments that ended longer ago than this get no feedback email (e.g. old bookings when this feature was added). */
define( 'CS_FEEDBACK_MAX_AGE_HOURS', 48 );

/* ======================================================================
 * Schedule
 * ==================================================================== */

/**
 * Schedule the notification sweep (uses the 5-minute interval from inc/payments.php).
 */
function cs_schedule_notifications() {
	if ( ! wp_next_scheduled( 'cs_booking_notifications' ) ) {
		wp_schedule_event( time() + MINUTE_IN_SECONDS, 'cs_five_minutes', 'cs_booking_notifications' );
	}
}
add_action( 'init', 'cs_schedule_notifications' );

/**
 * Remove the sweep when the theme is switched off.
 */
function cs_unschedule_notifications() {
	wp_clear_scheduled_hook( 'cs_booking_notifications' );
}
add_action( 'switch_theme', 'cs_unschedule_notifications' );

/**
 * Run both senders.
 */
function cs_run_booking_notifications() {
	cs_send_due_reminders();
	cs_expire_no_shows(); // Before feedback, so a no-show never gets "How was your wash?".
	cs_send_due_feedback_requests();
}
add_action( 'cs_booking_notifications', 'cs_run_booking_notifications' );

/* ======================================================================
 * Helpers
 * ==================================================================== */

/**
 * Unix time of a booking date + "HH:MM" in the site timezone.
 *
 * @param string $date Y-m-d.
 * @param string $time HH:MM.
 * @return int 0 when invalid.
 */
function cs_slot_timestamp( $date, $time ) {
	$dt = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $date . ' ' . $time, wp_timezone() );
	return $dt ? $dt->getTimestamp() : 0;
}

/**
 * When the last car of a booking is finished.
 *
 * @param array $b Booking (cs_booking_data()).
 * @return int Unix time, 0 when unknown.
 */
function cs_booking_end_timestamp( $b ) {
	$last = 0;
	foreach ( array_unique( $b['times'] ) as $time ) {
		$last = max( $last, cs_slot_timestamp( $b['date'], $time ) );
	}
	return $last ? $last + max( (int) $b['minutes'], cs_slot_step() ) * MINUTE_IN_SECONDS : 0;
}

/**
 * Active bookings (pending, confirmed or completed) on the given dates.
 *
 * @param string[] $dates    Y-m-d dates.
 * @param string[] $statuses Statuses to include.
 * @param string   $not_key  Skip bookings that already have this meta key.
 * @return int[]
 */
function cs_notification_candidates( array $dates, array $statuses, $not_key ) {
	$ids = get_posts( array(
		'post_type'        => 'cs_booking',
		'post_status'      => 'any',
		'numberposts'      => 200,
		'fields'           => 'ids',
		'no_found_rows'    => true,
		'suppress_filters' => true,
		'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'relation' => 'AND',
			array( 'key' => '_cs_date', 'value' => $dates, 'compare' => 'IN' ),
			array( 'key' => '_cs_status', 'value' => $statuses, 'compare' => 'IN' ),
			array( 'key' => $not_key, 'compare' => 'NOT EXISTS' ),
		),
	) );
	update_meta_cache( 'post', $ids );
	return $ids;
}

/**
 * Footer shared by the plain-text customer emails.
 *
 * @return string
 */
function cs_email_signoff() {
	$biz = wp_strip_all_tags( (string) cs_opt( 'business_name' ) );
	/* translators: %s: phone number. */
	return sprintf( __( 'Questions? Call us at %s.', 'credera' ), cs_opt( 'phone' ) ) . "\n" . cs_opt( 'address' ) . "\n\n" . $biz;
}

/* ======================================================================
 * Reminder before the appointment
 * ==================================================================== */

/**
 * Email a reminder for every start time that begins within CS_REMINDER_MINUTES.
 * A booking with several start times gets one reminder per time; cart bookings
 * for the same customer and time are combined into one email.
 */
function cs_send_due_reminders() {
	$now   = time();
	$today = new DateTimeImmutable( 'today', wp_timezone() );
	$ids   = cs_notification_candidates(
		array( $today->format( 'Y-m-d' ), $today->modify( '+1 day' )->format( 'Y-m-d' ) ),
		array( 'pending', 'confirmed' ),
		'_cs_reminders_done'
	);

	$groups = array(); // "email|start" => [ start, bookings[] ].
	foreach ( $ids as $id ) {
		$b    = cs_booking_data( $id );
		$sent = get_post_meta( $id, '_cs_reminded', true );
		$sent = is_array( $sent ) ? $sent : array();
		$todo = 0;
		foreach ( array_unique( $b['times'] ) as $time ) {
			if ( in_array( $time, $sent, true ) ) {
				continue;
			}
			$start = cs_slot_timestamp( $b['date'], $time );
			if ( ! $start ) {
				continue;
			}
			if ( $start <= $now ) {
				$sent[] = $time; // Too late to remind: never send it afterwards.
				continue;
			}
			++$todo;
			if ( $start - $now > CS_REMINDER_MINUTES * MINUTE_IN_SECONDS ) {
				continue; // Not yet.
			}
			$key = strtolower( $b['email'] ) . '|' . $start;
			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = array(
					'start'    => $start,
					'time'     => $time,
					'bookings' => array(),
				);
			}
			$groups[ $key ]['bookings'][] = $b;
			$sent[] = $time;
			--$todo;
		}
		update_post_meta( $id, '_cs_reminded', array_values( array_unique( $sent ) ) );
		if ( ! $todo ) {
			update_post_meta( $id, '_cs_reminders_done', 1 ); // Every time handled: skip it in later sweeps.
		}
	}

	foreach ( $groups as $group ) {
		cs_send_reminder_email( $group['bookings'], $group['time'] );
	}
}

/**
 * Plain-text reminder for one start time.
 *
 * @param array[] $bookings Bookings (same customer) starting at $time.
 * @param string  $time     HH:MM.
 */
function cs_send_reminder_email( array $bookings, $time ) {
	$first = $bookings[0];
	if ( empty( $first['email'] ) || ! is_email( $first['email'] ) ) {
		return;
	}
	$biz   = wp_strip_all_tags( (string) cs_opt( 'business_name' ) );
	$label = cs_format_time( $time );
	$lines = array();
	foreach ( $bookings as $b ) {
		$cars    = count( array_keys( $b['times'], $time, true ) );
		$vehicle = cs_vehicle_label( $b['vehicle_type'] );
		/* translators: 1: reference, 2: package, 3: number of cars. */
		$lines[] = '• ' . sprintf( _n( '%1$s – %2$s, %3$d car', '%1$s – %2$s, %3$d cars', $cars, 'credera' ), $b['ref'], $b['package_name'], $cars )
			. ( $vehicle ? ' (' . $vehicle . ')' : '' )
			. ( $b['balance'] > 0 ? ' · ' . __( 'booking balance due at the station', 'credera' ) . ': ' . cs_money( $b['balance'] ) : '' );
	}

	wp_mail(
		$first['email'],
		/* translators: 1: business name, 2: time. */
		sprintf( __( 'Reminder: your %1$s appointment is at %2$s today', 'credera' ), $biz, $label ),
		/* translators: %s: customer name. */
		sprintf( __( 'Hi %s,', 'credera' ), $first['name'] ) . "\n\n"
		/* translators: %d: minutes. */
		. sprintf( __( 'Just a friendly reminder: your car wash starts in about %d minutes.', 'credera' ), CS_REMINDER_MINUTES ) . "\n\n"
		. __( 'Time', 'credera' ) . ': ' . $label . "\n"
		. implode( "\n", $lines ) . "\n\n"
		. __( 'Please arrive a few minutes early and bring your booking reference.', 'credera' ) . "\n\n"
		. cs_cancel_links_text( $bookings ) . "\n"
		. __( 'Running late? Please call us so we can hold the bay for you.', 'credera' ) . "\n\n"
		. cs_email_signoff(),
		array( 'Reply-To: ' . cs_opt( 'email' ) )
	);
}

/* ======================================================================
 * Automatic no-show expiry
 * ==================================================================== */

/**
 * When an open booking that ended at $end expires automatically.
 * Bookings that ended before auto-expiry was switched on never expire on their own,
 * so turning it on does not email customers about old appointments.
 *
 * @param int $end Unix end time of the booking (cs_booking_end_timestamp()).
 * @return int Unix time, 0 when it will not auto-expire.
 */
function cs_auto_expire_timestamp( $end ) {
	$grace = cs_no_show_minutes();
	$since = (int) get_option( 'cs_no_show_since' );
	$since = $since ? $since : time(); // Not recorded yet: the job records "now" on its next run.
	if ( ! $end || ! $grace || $end < $since ) {
		return 0;
	}
	return $end + $grace * MINUTE_IN_SECONDS;
}

/**
 * Mark Pending / Confirmed bookings Expired once their slot has ended plus the grace time
 * (Customizer → Booking & Hours → Auto-expire no-shows) and email the customer.
 */
function cs_expire_no_shows() {
	if ( ! cs_no_show_minutes() ) {
		delete_option( 'cs_no_show_since' ); // Switched off: switching it on again starts from then.
		return;
	}
	if ( ! get_option( 'cs_no_show_since' ) ) {
		update_option( 'cs_no_show_since', time(), false );
	}

	$today = new DateTimeImmutable( 'today', wp_timezone() );
	$ids   = get_posts( array(
		'post_type'        => 'cs_booking',
		'post_status'      => 'any',
		'numberposts'      => 200,
		'fields'           => 'ids',
		'no_found_rows'    => true,
		'suppress_filters' => true,
		'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'relation' => 'AND',
			array( 'key' => '_cs_date', 'value' => array( $today->format( 'Y-m-d' ), $today->modify( '-1 day' )->format( 'Y-m-d' ), $today->modify( '-2 days' )->format( 'Y-m-d' ) ), 'compare' => 'IN' ),
			array( 'key' => '_cs_status', 'value' => array( 'pending', 'confirmed' ), 'compare' => 'IN' ),
		),
	) );
	update_meta_cache( 'post', $ids );

	$now = time();
	foreach ( $ids as $id ) {
		$expire = cs_auto_expire_timestamp( cs_booking_end_timestamp( cs_booking_data( $id ) ) );
		if ( $expire && $now >= $expire ) {
			cs_set_booking_status( $id, 'expired', 'auto' );
		}
	}
}

/* ======================================================================
 * Feedback request after the appointment
 * ==================================================================== */

/**
 * After an appointment is over, ask the customer for feedback (one email per
 * booking; all bookings of one cart order share one email).
 */
function cs_send_due_feedback_requests() {
	$now   = time();
	$today = new DateTimeImmutable( 'today', wp_timezone() );
	$ids   = cs_notification_candidates(
		array( $today->format( 'Y-m-d' ), $today->modify( '-1 day' )->format( 'Y-m-d' ), $today->modify( '-2 days' )->format( 'Y-m-d' ) ),
		// With auto-expiry on, an unmarked booking may be a no-show: only ask customers marked Completed.
		cs_no_show_minutes() ? array( 'completed' ) : array( 'pending', 'confirmed', 'completed' ),
		'_cs_feedback_asked'
	);

	$groups = array(); // order ref or booking ID => [ end, bookings[] ].
	foreach ( $ids as $id ) {
		$b     = cs_booking_data( $id );
		$order = (string) get_post_meta( $id, '_cs_order', true );
		$key   = $order ? 'o:' . $order : 'b:' . $id;
		if ( ! isset( $groups[ $key ] ) ) {
			$groups[ $key ] = array(
				'end'      => 0,
				'bookings' => array(),
			);
		}
		$groups[ $key ]['end']        = max( $groups[ $key ]['end'], cs_booking_end_timestamp( $b ) );
		$groups[ $key ]['bookings'][] = $b;
	}

	foreach ( $groups as $group ) {
		$end = $group['end'];
		if ( ! $end || $now < $end + CS_FEEDBACK_DELAY_MINUTES * MINUTE_IN_SECONDS ) {
			continue; // Not over yet (a cart order waits for its last booking).
		}
		$fresh = $now - $end < CS_FEEDBACK_MAX_AGE_HOURS * HOUR_IN_SECONDS;
		foreach ( $group['bookings'] as $b ) {
			update_post_meta( $b['id'], '_cs_feedback_asked', $fresh ? time() : 0 );
		}
		if ( $fresh ) {
			cs_send_feedback_request_email( $group['bookings'] );
		}
	}
}

/**
 * HTML email with 1–5 star buttons; each opens the feedback form with that rating chosen.
 * (Email apps do not run real forms reliably, so the form itself is on the website.)
 *
 * @param array[] $bookings Bookings of one visit (the first one is linked to the feedback).
 */
function cs_send_feedback_request_email( array $bookings ) {
	$b = $bookings[0];
	if ( empty( $b['email'] ) || ! is_email( $b['email'] ) ) {
		return;
	}
	$biz      = wp_strip_all_tags( (string) cs_opt( 'business_name' ) );
	list( $date_label ) = cs_booking_labels( $b );
	$packages = implode( ', ', array_unique( wp_list_pluck( $bookings, 'package_name' ) ) );

	$stars = '';
	for ( $i = 1; $i <= 5; $i++ ) {
		$stars .= '<a href="' . esc_url( cs_feedback_url( $b['id'], $i ) ) . '" style="display:inline-block;margin:0 3px;padding:10px 12px;border-radius:8px;background:#f3f7fd;border:1px solid #d9e2ef;color:#b7791f;font-size:22px;line-height:1;text-decoration:none" title="' . esc_attr( sprintf( _n( '%d star', '%d stars', $i, 'credera' ), $i ) ) . '">'
			. str_repeat( '&#9733;', $i ) . '</a>';
	}

	$p    = 'margin:0 0 16px;font-size:15px;line-height:1.6;color:#0f1d33';
	$html = '<!DOCTYPE html><html><body style="margin:0;padding:24px;background:#f3f7fd;font-family:Segoe UI,Roboto,Helvetica,Arial,sans-serif">'
		. '<div style="max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #d9e2ef;border-radius:14px;padding:32px">'
		. '<h1 style="margin:0 0 16px;font-size:22px;color:#0b2447">' . esc_html__( 'How was your wash?', 'credera' ) . '</h1>'
		/* translators: %s: customer name. */
		. '<p style="' . $p . '">' . esc_html( sprintf( __( 'Hi %s,', 'credera' ), $b['name'] ) ) . '</p>'
		/* translators: 1: package names, 2: date. */
		. '<p style="' . $p . '">' . esc_html( sprintf( __( 'Thanks for visiting us for your %1$s on %2$s. We would love to hear how it went – it only takes a few seconds.', 'credera' ), $packages, $date_label ) ) . '</p>'
		. '<p style="' . $p . ';font-weight:600">' . esc_html__( 'Tap a rating:', 'credera' ) . '</p>'
		. '<div style="margin:0 0 24px;text-align:center">' . $stars . '</div>'
		. '<p style="text-align:center;margin:0 0 24px"><a href="' . esc_url( cs_feedback_url( $b['id'] ) ) . '" style="display:inline-block;padding:12px 24px;border-radius:8px;background:#0b2447;color:#ffffff;font-weight:600;text-decoration:none">' . esc_html__( 'Leave feedback', 'credera' ) . '</a></p>'
		. '<p style="margin:0;font-size:13px;line-height:1.6;color:#55657e">' . esc_html( $biz ) . ' · ' . esc_html( cs_opt( 'phone' ) ) . '<br>' . esc_html( cs_opt( 'address' ) ) . '</p>'
		. '</div></body></html>';

	wp_mail(
		$b['email'],
		/* translators: %s: business name. */
		sprintf( __( 'How was your visit to %s?', 'credera' ), $biz ),
		$html,
		array( 'Content-Type: text/html; charset=UTF-8', 'Reply-To: ' . cs_opt( 'email' ) )
	);
}
