<?php
/**
 * Appointment booking: storage, time slots, secure form handling, emails and admin screens.
 *
 * @package Credera
 */

defined( 'ABSPATH' ) || exit;

/* ======================================================================
 * Post type & capabilities
 * ==================================================================== */

/**
 * Booking statuses.
 *
 * @return array
 */
function cs_booking_statuses() {
	return array(
		'awaiting_payment' => __( 'Awaiting payment', 'credera' ),
		'pending'   => __( 'Pending', 'credera' ),
		'confirmed' => __( 'Confirmed', 'credera' ),
		'completed' => __( 'Completed', 'credera' ),
		'expired'   => __( 'Expired (no-show)', 'credera' ), // Set by the station when the customer did not come.
		'cancelled' => __( 'Cancelled', 'credera' ),
	);
}

/**
 * Register bookings. They hold customer data, so they use their own
 * capabilities (granted to administrators only) and are never public.
 */
function cs_register_booking_cpt() {
	register_post_type( 'cs_booking', array(
		'labels'              => array(
			'name'          => __( 'Bookings', 'credera' ),
			'singular_name' => __( 'Booking', 'credera' ),
			'add_new'       => __( 'Add Booking', 'credera' ),
			'add_new_item'  => __( 'Add New Booking', 'credera' ),
			'edit_item'     => __( 'Edit Booking', 'credera' ),
			'all_items'     => __( 'All Bookings', 'credera' ),
			'not_found'     => __( 'No bookings yet.', 'credera' ),
		),
		'public'              => false,
		'publicly_queryable'  => false,
		'exclude_from_search' => true,
		'show_ui'             => true,
		'show_in_menu'        => true,
		'show_in_rest'        => false,
		'menu_position'       => 26,
		'menu_icon'           => 'dashicons-calendar-alt',
		'supports'            => false,
		'capability_type'     => array( 'cs_booking', 'cs_bookings' ),
		'map_meta_cap'        => true,
		'rewrite'             => false,
		'query_var'           => false,
	) );
}
add_action( 'init', 'cs_register_booking_cpt' );

/**
 * Minutes after a slot ends before an unmarked booking expires automatically (0 = off).
 *
 * @return int
 */
function cs_no_show_minutes() {
	return absint( cs_opt( 'no_show_minutes' ) );
}

/**
 * Whether a booking can still be marked Completed or Expired (it is open: pending or confirmed).
 *
 * @param int $post_id Booking.
 * @return bool
 */
function cs_booking_is_open( $post_id ) {
	return in_array( get_post_meta( $post_id, '_cs_status', true ), array( 'pending', 'confirmed' ), true );
}

/**
 * Change a booking's status and send the email that goes with the change.
 * Used by the edit screen, the dashboard quick/bulk actions and the auto-expiry job.
 *
 * @param int    $post_id Booking.
 * @param string $status  New status.
 * @param string $by      Who changed it: admin|auto.
 * @return bool Whether the status changed.
 */
function cs_set_booking_status( $post_id, $status, $by = 'admin' ) {
	$old = (string) get_post_meta( $post_id, '_cs_status', true );
	if ( $old === $status || ! isset( cs_booking_statuses()[ $status ] ) ) {
		return false;
	}
	update_post_meta( $post_id, '_cs_status', $status );
	if ( 'expired' === $status ) {
		// Cancelled by the customer, or expired by the station before the slot began = they can't come; otherwise a no-show.
		$start  = cs_booking_start_timestamp( cs_booking_data( $post_id ) );
		$reason = 'customer' === $by || ( 'auto' !== $by && $start && $start > time() ) ? 'cant_come' : 'no_show';
		update_post_meta( $post_id, '_cs_expired_by', in_array( $by, array( 'auto', 'customer' ), true ) ? $by : 'admin' );
		update_post_meta( $post_id, '_cs_expired_at', time() );
		update_post_meta( $post_id, '_cs_expired_reason', $reason );
		delete_post_meta( $post_id, '_cs_expired_mailed' );
		delete_post_meta( $post_id, '_cs_expired_mail_failed' );
	} else {
		delete_post_meta( $post_id, '_cs_expired_by' );
		delete_post_meta( $post_id, '_cs_expired_at' );
		delete_post_meta( $post_id, '_cs_expired_reason' );
		delete_post_meta( $post_id, '_cs_expired_mailed' );
		delete_post_meta( $post_id, '_cs_expired_mail_failed' );
	}

	// Emails only on a real change; a booking added by hand ('' before) gets no cancelled/expired email.
	if ( 'confirmed' === $status ) {
		cs_send_booking_confirmed_email( cs_booking_data( $post_id ) );
	} elseif ( 'cancelled' === $status && '' !== $old ) {
		cs_send_booking_cancelled_emails( cs_booking_data( $post_id ) );
	} elseif ( 'expired' === $status && '' !== $old ) {
		cs_send_booking_expired_email( cs_booking_data( $post_id ) );
	} elseif ( 'completed' === $status && '' !== $old && ! get_post_meta( $post_id, '_cs_completed_mailed', true ) ) {
		// Thank the customer once, even if the booking is later toggled back and marked Completed again.
		cs_send_booking_completed_email( cs_booking_data( $post_id ) );
	}
	return true;
}

/**
 * When the first car of a booking is due.
 *
 * @param array $b Booking (cs_booking_data()).
 * @return int Unix time, 0 when unknown.
 */
function cs_booking_start_timestamp( $b ) {
	$first = 0;
	foreach ( array_unique( $b['times'] ) as $time ) {
		$ts    = cs_slot_timestamp( $b['date'], $time );
		$first = $ts && ( ! $first || $ts < $first ) ? $ts : $first;
	}
	return $first;
}

/**
 * Why an expired booking expired, for the admin screens.
 *
 * @param int $post_id Booking.
 * @return string
 */
function cs_expired_reason_label( $post_id ) {
	if ( 'customer' === get_post_meta( $post_id, '_cs_expired_by', true ) ) {
		return __( 'Cancelled by the customer (reminder email link) – slot released', 'credera' );
	}
	if ( 'cant_come' === get_post_meta( $post_id, '_cs_expired_reason', true ) ) {
		return __( "Customer couldn't come – slot released", 'credera' );
	}
	return 'auto' === get_post_meta( $post_id, '_cs_expired_by', true )
		? __( 'No-show – expired automatically (not marked Completed in time)', 'credera' )
		: __( 'No-show – marked by the station', 'credera' );
}

/**
 * Grant booking capabilities to administrators (runs once).
 */
function cs_grant_booking_caps() {
	if ( 1 === (int) get_option( 'cs_caps_version' ) ) {
		return;
	}
	$role = get_role( 'administrator' );
	if ( $role ) {
		$caps = array( 'edit_cs_bookings', 'edit_others_cs_bookings', 'edit_published_cs_bookings', 'edit_private_cs_bookings', 'publish_cs_bookings', 'read_private_cs_bookings', 'delete_cs_bookings', 'delete_others_cs_bookings', 'delete_published_cs_bookings', 'delete_private_cs_bookings' );
		foreach ( $caps as $cap ) {
			$role->add_cap( $cap );
		}
		update_option( 'cs_caps_version', 1 );
	}
}
add_action( 'init', 'cs_grant_booking_caps', 5 );

/* ======================================================================
 * Dates & time slots
 * ==================================================================== */

/**
 * Parse a strict Y-m-d date in the site timezone.
 *
 * @param string $date Date.
 * @return DateTimeImmutable|false
 */
function cs_parse_date( $date ) {
	if ( ! is_string( $date ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
		return false;
	}
	$dt = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, wp_timezone() );
	return ( $dt && $dt->format( 'Y-m-d' ) === $date ) ? $dt : false;
}

/**
 * First and last bookable dates.
 *
 * @return DateTimeImmutable[] [min, max]
 */
function cs_booking_date_bounds() {
	$today = new DateTimeImmutable( 'today', wp_timezone() );
	return array( $today, $today->modify( '+' . max( 1, (int) cs_opt( 'booking_days' ) ) . ' days' ) );
}

/**
 * "HH:MM" to minutes after midnight.
 *
 * @param string $hhmm Time.
 * @return int
 */
function cs_to_minutes( $hhmm ) {
	$p = array_map( 'intval', explode( ':', (string) $hhmm ) );
	return $p[0] * 60 + ( isset( $p[1] ) ? $p[1] : 0 );
}

/**
 * Minutes after midnight to "HH:MM".
 *
 * @param int $minutes Minutes.
 * @return string
 */
function cs_from_minutes( $minutes ) {
	return sprintf( '%02d:%02d', intdiv( (int) $minutes, 60 ), (int) $minutes % 60 );
}

/**
 * Slot length in minutes.
 *
 * @return int
 */
function cs_slot_step() {
	return max( 15, (int) cs_opt( 'slot_minutes' ) );
}

/**
 * Every slot start time in a day ("HH:MM").
 *
 * @return string[]
 */
function cs_all_slot_times() {
	$step  = cs_slot_step();
	$end   = cs_to_minutes( cs_opt( 'close_time' ) );
	$times = array();
	for ( $m = cs_to_minutes( cs_opt( 'open_time' ) ); $m + $step <= $end; $m += $step ) {
		$times[] = cs_from_minutes( $m );
	}
	return $times;
}

/**
 * Slots in which a car starting at $time keeps a bay busy, e.g. a 90-minute
 * wash at 10:00 with 1-hour slots holds a bay at 10:00 and 11:00.
 *
 * @param string $time    Start "HH:MM".
 * @param int    $minutes Wash length (0 = one slot, for bookings made before vehicle types).
 * @return string[]
 */
function cs_span_times( $time, $minutes ) {
	$step  = cs_slot_step();
	$start = cs_to_minutes( $time );
	$times = array();
	for ( $i = 0, $n = max( 1, (int) ceil( max( 0, (int) $minutes ) / $step ) ); $i < $n; $i++ ) {
		$times[] = cs_from_minutes( $start + $i * $step );
	}
	return $times;
}

/**
 * Time slots held by a booking (one car per slot). Older bookings only have _cs_time.
 *
 * @param int $post_id Booking.
 * @return string[]
 */
function cs_booking_times( $post_id ) {
	$times = get_post_meta( $post_id, '_cs_times', true );
	if ( ! is_array( $times ) || ! $times ) {
		$single = (string) get_post_meta( $post_id, '_cs_time', true );
		$times  = $single ? array( $single ) : array();
	}
	return array_values( $times );
}

/**
 * Cars per time slot. A booking stores one entry per car, so a time repeats when
 * the customer books several cars in the same slot.
 *
 * @param string[] $times Times (may repeat).
 * @return int[] time => cars, sorted by time
 */
function cs_count_times( array $times ) {
	$counts = array_count_values( array_map( 'strval', $times ) );
	ksort( $counts );
	return $counts;
}

/**
 * Human-readable slot list, e.g. "10:00 AM (2 cars), 11:00 AM".
 *
 * @param string[] $times Times (may repeat).
 * @return string
 */
function cs_format_times( array $times ) {
	$parts = array();
	foreach ( cs_count_times( $times ) as $time => $cars ) {
		/* translators: 1: time, 2: number of cars. */
		$parts[] = $cars > 1 ? sprintf( __( '%1$s (%2$d cars)', 'credera' ), cs_format_time( $time ), $cars ) : cs_format_time( $time );
	}
	return implode( ', ', $parts );
}

/**
 * Whether an unpaid booking's slot hold has run out (it then frees its slots).
 *
 * @param int $post_id Booking.
 * @return bool
 */
function cs_hold_expired( $post_id ) {
	return 'awaiting_payment' === get_post_meta( $post_id, '_cs_status', true )
		&& (int) get_post_meta( $post_id, '_cs_hold_until', true ) < time();
}

/**
 * All stored data for a booking.
 *
 * @param int $post_id Booking.
 * @return array
 */
function cs_booking_data( $post_id ) {
	$m     = function ( $key ) use ( $post_id ) {
		return get_post_meta( $post_id, '_cs_' . $key, true );
	};
	$times = cs_booking_times( $post_id );
	$cars  = max( 1, count( $times ) );
	$total = (float) $m( 'price' ) * $cars;
	$dep   = (float) $m( 'deposit' );
	$paid  = (bool) $m( 'paid' );
	return array(
		'id'           => (int) $post_id,
		'ref'          => (string) $m( 'ref' ),
		'name'         => (string) $m( 'name' ),
		'phone'        => (string) $m( 'phone' ),
		'email'        => (string) $m( 'email' ),
		'package_id'   => (int) $m( 'package_id' ),
		'package_name' => (string) $m( 'package_name' ),
		'price'        => (float) $m( 'price' ),
		'vehicle_type' => (string) $m( 'vehicle_type' ), // Empty on bookings made before vehicle types.
		'minutes'      => (int) $m( 'minutes' ),         // Wash length per car; 0 on older bookings (= one slot).
		'date'         => (string) $m( 'date' ),
		'times'        => $times,
		'time'         => $times ? $times[0] : '',
		'vehicle'      => (string) $m( 'vehicle' ),
		'notes'        => (string) $m( 'notes' ),
		'status'       => (string) $m( 'status' ),
		'total'        => $total,
		'deposit'      => $dep,
		'paid'         => $paid,
		'paid_amount'  => (float) $m( 'paid_amount' ),
		'balance'      => max( 0, $total - ( $paid ? (float) $m( 'paid_amount' ) : 0 ) ),
		'pay_method'   => (string) $m( 'pay_method' ),
		'pay_txn'      => (string) $m( 'pay_txn' ),
		'return_key'   => (string) $m( 'return_key' ),
	);
}

/**
 * What active (non-cancelled, not expired) bookings use on a date: busy bays per
 * slot (a long wash counts in every slot it runs into) and the number of cars.
 *
 * @param string $date Y-m-d.
 * @return array { bays: int[] time => busy bays, cars: int }
 */
function cs_booked_usage( $date ) {
	$ids = get_posts( array(
		'post_type'        => 'cs_booking',
		'post_status'      => array( 'publish', 'private', 'pending', 'draft', 'future' ),
		'numberposts'      => -1,
		'fields'           => 'ids',
		'no_found_rows'    => true,
		'suppress_filters' => true,
		'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'relation' => 'AND',
			array( 'key' => '_cs_date', 'value' => $date ),
			array( 'key' => '_cs_status', 'value' => array( 'cancelled', 'expired' ), 'compare' => 'NOT IN' ),
		),
	) );
	// One query for all their meta instead of several per booking.
	update_meta_cache( 'post', $ids );
	$bays = array();
	$cars = 0;
	foreach ( $ids as $id ) {
		if ( cs_hold_expired( $id ) ) {
			continue; // Unpaid and out of time: its slots are free again.
		}
		$minutes = (int) get_post_meta( $id, '_cs_minutes', true );
		foreach ( cs_booking_times( $id ) as $time ) {
			++$cars;
			foreach ( cs_span_times( $time, $minutes ) as $t ) {
				$bays[ $t ] = ( isset( $bays[ $t ] ) ? $bays[ $t ] : 0 ) + 1;
			}
		}
	}
	return array(
		'bays' => $bays,
		'cars' => $cars,
	);
}

/**
 * Daily wash limit and how many washes are still free on a date.
 *
 * @param string     $date  Y-m-d.
 * @param array|null $usage Optional result of cs_booked_usage() to skip a second query.
 * @return int[] [limit, remaining]
 */
function cs_day_capacity( $date, $usage = null ) {
	$limit = max( 1, (int) cs_opt( 'daily_limit' ) );
	$usage = is_array( $usage ) ? $usage : cs_booked_usage( $date );
	return array( $limit, max( 0, $limit - (int) $usage['cars'] ) );
}

/**
 * Bookable slots for a date with remaining capacity.
 *
 * @param string $date    Y-m-d.
 * @param int    $minutes Wash length per car.
 * @return array[]|WP_Error
 */
function cs_get_slots( $date, $minutes = 0 ) {
	$avail = cs_slot_availability( $date, $minutes );
	return is_wp_error( $avail ) ? $avail : $avail['slots'];
}

/**
 * Start times a car of the given wash length can book, plus the day's capacity, from one bookings query.
 * A start time is offered only if the wash ends by closing time, and never with more spots than
 * the busiest slot it runs into or than are left of the daily limit.
 *
 * @param string $date    Y-m-d.
 * @param int    $minutes Wash length per car.
 * @return array|WP_Error { slots: array[], free: int[] time => free bays, limit: int, day_left: int }
 */
function cs_slot_availability( $date, $minutes = 0 ) {
	$dt = cs_parse_date( $date );
	if ( ! $dt ) {
		return new WP_Error( 'invalid_date', __( 'Please choose a valid date.', 'credera' ) );
	}
	list( $min, $max ) = cs_booking_date_bounds();
	if ( $dt < $min || $dt > $max ) {
		/* translators: %s: last bookable date. */
		return new WP_Error( 'date_range', sprintf( __( 'Please choose a date between today and %s.', 'credera' ), wp_date( 'F j, Y', $max->getTimestamp() ) ) );
	}
	if ( cs_is_closed_day( (int) $dt->format( 'w' ) ) ) {
		return new WP_Error( 'closed', __( 'Sorry, we are closed on that day. Please choose another date.', 'credera' ) );
	}

	$capacity = max( 1, (int) cs_opt( 'slot_capacity' ) );
	$usage    = cs_booked_usage( $date );
	list( $limit, $day_left ) = cs_day_capacity( $date, $usage );
	$cutoff   = ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( '+30 minutes' );
	$close    = cs_to_minutes( cs_opt( 'close_time' ) );
	$all      = cs_all_slot_times();
	$free     = array();
	foreach ( $all as $time ) {
		$free[ $time ] = max( 0, $capacity - ( isset( $usage['bays'][ $time ] ) ? $usage['bays'][ $time ] : 0 ) );
	}

	$slots = array();
	foreach ( $all as $time ) {
		$slot_dt = DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $date . ' ' . $time, wp_timezone() );
		if ( ! $slot_dt || $slot_dt <= $cutoff ) {
			continue; // Already passed (or too soon) today.
		}
		if ( cs_to_minutes( $time ) + (int) $minutes > $close ) {
			continue; // This wash would not finish before closing.
		}
		$covers = cs_span_times( $time, $minutes );
		$left   = $day_left;
		foreach ( $covers as $t ) {
			$left = min( $left, isset( $free[ $t ] ) ? $free[ $t ] : 0 );
		}
		$slots[] = array(
			'time'   => $time,
			'label'  => cs_format_time( $time ),
			'left'   => $left,
			'covers' => $covers,
		);
	}
	return array(
		'slots'    => $slots,
		'free'     => $free,
		'limit'    => $limit,
		'day_left' => $day_left,
	);
}

/**
 * Whether every car in $times still fits: each start time is bookable, every slot the
 * washes run into has enough free bays, and the day has enough washes left.
 *
 * @param string   $date    Y-m-d.
 * @param string[] $times   One entry per car (a time repeats for several cars in one slot).
 * @param int      $minutes Wash length per car.
 * @return true|WP_Error
 */
function cs_check_availability( $date, array $times, $minutes = 0 ) {
	$cars = array();
	foreach ( $times as $time ) {
		$cars[] = array(
			'time'    => (string) $time,
			'minutes' => (int) $minutes,
		);
	}
	return cs_check_cars_availability( $date, $cars );
}

/**
 * Whether a set of cars, each with its own start time and wash length, still fits on a date
 * (used for a single booking and for every cart booking on the same day together).
 *
 * @param string  $date Y-m-d.
 * @param array[] $cars Each { time: "HH:MM", minutes: wash length }.
 * @return true|WP_Error
 */
function cs_check_cars_availability( $date, array $cars ) {
	if ( ! $cars ) {
		return true;
	}
	$startable = array(); // Wash length => start times a car of that length can book.
	$avail     = null;    // Free bays and day capacity do not depend on the wash length.
	foreach ( $cars as $car ) {
		$len = (int) $car['minutes'];
		if ( ! isset( $startable[ $len ] ) ) {
			$a = cs_slot_availability( $date, $len );
			if ( is_wp_error( $a ) ) {
				return $a;
			}
			$avail             = $avail ? $avail : $a;
			$startable[ $len ] = array_flip( wp_list_pluck( $a['slots'], 'time' ) );
		}
	}
	$day_left = $avail['day_left'];
	if ( $day_left < count( $cars ) ) {
		return new WP_Error( 'day_full', $day_left < 1
			? __( 'Sorry, we are fully booked on that day. Please choose another date.', 'credera' )
			/* translators: %d: washes left that day. */
			: sprintf( _n( 'Sorry, only %d wash is left on that day. Please choose fewer cars.', 'Sorry, only %d washes are left on that day. Please choose fewer cars.', $day_left, 'credera' ), $day_left ) );
	}
	$need = array(); // time => bays these cars need, including long washes running into later slots.
	$long = false;
	foreach ( $cars as $car ) {
		$time = (string) $car['time'];
		$len  = (int) $car['minutes'];
		if ( ! isset( $startable[ $len ][ $time ] ) ) {
			/* translators: %s: time. */
			return new WP_Error( 'slot_full', sprintf( __( 'Sorry, %s is not available for this vehicle. Please choose again.', 'credera' ), cs_format_time( $time ) ) );
		}
		foreach ( cs_span_times( $time, $len ) as $t ) {
			$need[ $t ] = ( isset( $need[ $t ] ) ? $need[ $t ] : 0 ) + 1;
		}
		$long = $long || $len > cs_slot_step();
	}
	$long = $long
		? ' ' . __( 'Longer washes also use the next time slot.', 'credera' )
		: '';
	foreach ( $need as $t => $n ) {
		$free = isset( $avail['free'][ $t ] ) ? (int) $avail['free'][ $t ] : 0;
		if ( $free < $n ) {
			return new WP_Error( 'slot_full', ( $free < 1
				/* translators: %s: time. */
				? sprintf( __( 'Sorry, every bay is taken at %s. Please choose another time.', 'credera' ), cs_format_time( $t ) )
				/* translators: 1: free bays, 2: time. */
				: sprintf( _n( 'Sorry, only %1$d bay is free at %2$s. Please choose fewer cars or another time.', 'Sorry, only %1$d bays are free at %2$s. Please choose fewer cars or another time.', $free, 'credera' ), $free, cs_format_time( $t ) ) ) . $long );
		}
	}
	return true;
}

/* ======================================================================
 * Form processing
 * ==================================================================== */

/**
 * Signed timestamp for the anti-bot time trap.
 *
 * @return string
 */
function cs_form_timestamp() {
	$ts = time();
	return $ts . '|' . wp_hash( 'cs_ts|' . $ts );
}

/**
 * Unique booking reference, e.g. CS-7KQ2MX.
 *
 * @return string
 */
function cs_generate_ref() {
	do {
		$ref   = 'CS-' . strtoupper( wp_generate_password( 6, false, false ) );
		$taken = get_posts( array(
			'post_type'   => 'cs_booking',
			'post_status' => 'any',
			'numberposts' => 1,
			'fields'      => 'ids',
			'meta_key'    => '_cs_ref', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value'  => $ref, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		) );
	} while ( $taken );
	return $ref;
}

/**
 * Cars requested in a form, one time entry per car.
 * Booking form: cs_time[] holds the chosen slots and cs_qty[HH:MM] the cars in each (a slot without a count = 1 car).
 * Cart editor: only cs_qty[HH:MM] is sent and 0 means the slot is not used.
 *
 * @param array $raw Unslashed request data.
 * @return array { cars: string[] sorted, slots: int chosen slots, valid: bool every time is HH:MM }
 */
function cs_cars_from_input( array $raw ) {
	$qty_in = isset( $raw['cs_qty'] ) && is_array( $raw['cs_qty'] ) ? $raw['cs_qty'] : array();
	if ( isset( $raw['cs_time'] ) ) {
		$times = array_map( 'sanitize_text_field', array_filter( (array) $raw['cs_time'], 'is_string' ) );
	} else {
		$times = array();
		foreach ( $qty_in as $time => $n ) {
			if ( is_scalar( $n ) && absint( $n ) > 0 ) {
				$times[] = sanitize_text_field( (string) $time );
			}
		}
	}
	$times = array_values( array_unique( array_filter( $times ) ) );
	sort( $times );
	$cars = array();
	foreach ( $times as $time ) {
		$n    = isset( $qty_in[ $time ] ) && is_scalar( $qty_in[ $time ] ) ? absint( $qty_in[ $time ] ) : 1;
		$cars = array_merge( $cars, array_fill( 0, min( 10, max( 1, $n ) ), $time ) );
	}
	return array(
		'cars'  => $cars,
		'slots' => count( $times ),
		'valid' => ! preg_grep( '/^([01]\d|2[0-3]):[0-5]\d$/', $times, PREG_GREP_INVERT ),
	);
}

/**
 * Bot checks shared by the booking and cart checkout forms: the honeypot must be empty and
 * the signed form timestamp genuine and at least 3 seconds old.
 *
 * @param array $raw Unslashed request data.
 * @return true|WP_Error
 */
function cs_bot_check( array $raw ) {
	if ( ! empty( $raw['cs_website'] ) ) {
		return new WP_Error( 'spam', __( 'Your request could not be processed. Please call us to book.', 'credera' ) );
	}
	$ts_parts = explode( '|', isset( $raw['cs_ts'] ) && is_string( $raw['cs_ts'] ) ? sanitize_text_field( $raw['cs_ts'] ) : '' );
	if ( 2 !== count( $ts_parts ) || ! ctype_digit( $ts_parts[0] ) || ! hash_equals( wp_hash( 'cs_ts|' . $ts_parts[0] ), $ts_parts[1] ) || ( time() - (int) $ts_parts[0] ) < 3 ) {
		return new WP_Error( 'spam', __( 'Your request could not be processed. Please call us to book.', 'credera' ) );
	}
	return true;
}

/**
 * Count one attempt for this visitor's IP and say whether they are over the hourly limit.
 *
 * @param string $bucket Counter name ('booking' is shared by bookings and cart checkouts).
 * @param int    $max    Attempts allowed per hour.
 * @return bool True when the limit is reached (the attempt is then refused).
 */
function cs_rate_limited( $bucket, $max ) {
	$key      = 'cs_rl_' . ( 'booking' === $bucket ? '' : $bucket . '_' ) . md5( wp_hash( cs_client_ip() ) );
	$attempts = (int) get_transient( $key );
	if ( $attempts >= $max ) {
		return true;
	}
	set_transient( $key, $attempts + 1, HOUR_IN_SECONDS );
	return false;
}

/**
 * Save a booking post with its meta under a fresh reference.
 *
 * @param string $name Customer name (for the admin list title).
 * @param array  $meta Meta keys without the _cs_ prefix.
 * @return int|WP_Error Post ID.
 */
function cs_insert_booking( $name, array $meta ) {
	$ref     = cs_generate_ref();
	$post_id = wp_insert_post( array(
		'post_type'   => 'cs_booking',
		'post_status' => 'publish',
		'post_title'  => $ref . ' – ' . $name,
		'post_author' => 0,
	), true );
	if ( is_wp_error( $post_id ) ) {
		return $post_id;
	}
	foreach ( array( 'ref' => $ref ) + $meta as $key => $value ) {
		update_post_meta( $post_id, '_cs_' . $key, $value );
	}
	return $post_id;
}

/**
 * Validate and store a booking request.
 *
 * Security layers: nonce (CSRF), honeypot + signed time trap (bots),
 * per-IP rate limiting, strict sanitisation/validation, server-side slot
 * availability check under a MySQL lock (no double booking).
 *
 * @param array $raw Raw request data ($_POST).
 * @return array|WP_Error Booking data on success.
 */
function cs_process_booking( array $raw ) {
	$raw = wp_unslash( $raw );

	// 1. CSRF.
	$nonce = isset( $raw['cs_booking_nonce'] ) ? sanitize_text_field( $raw['cs_booking_nonce'] ) : '';
	if ( ! wp_verify_nonce( $nonce, 'cs_booking_submit' ) ) {
		return new WP_Error( 'nonce', __( 'Your session has expired. Please refresh the page and try again.', 'credera' ) );
	}

	// 2. Bots: honeypot must be empty, form must be genuine and not submitted instantly.
	$bot = cs_bot_check( $raw );
	if ( is_wp_error( $bot ) ) {
		return $bot;
	}

	// 3. Rate limit: 10 attempts per IP per hour.
	if ( cs_rate_limited( 'booking', 10 ) ) {
		return new WP_Error( 'rate', __( 'Too many booking attempts. Please try again later or call us.', 'credera' ) );
	}

	// 4. Sanitise & validate.
	// Only scalar strings are accepted; arrays/objects (e.g. cs_email[]=x) are treated as empty.
	foreach ( array( 'cs_name', 'cs_phone', 'cs_email', 'cs_package', 'cs_date', 'cs_pay_method', 'cs_vehicle', 'cs_notes' ) as $field ) {
		if ( isset( $raw[ $field ] ) && ! is_string( $raw[ $field ] ) ) {
			unset( $raw[ $field ] );
		}
	}
	$name       = isset( $raw['cs_name'] ) ? sanitize_text_field( $raw['cs_name'] ) : '';
	$phone      = isset( $raw['cs_phone'] ) ? trim( preg_replace( '/[^0-9+\-\s().]/', '', sanitize_text_field( $raw['cs_phone'] ) ) ) : '';
	$email      = isset( $raw['cs_email'] ) ? sanitize_email( $raw['cs_email'] ) : '';
	$package_id = isset( $raw['cs_package'] ) ? absint( $raw['cs_package'] ) : 0;
	$date       = isset( $raw['cs_date'] ) ? sanitize_text_field( $raw['cs_date'] ) : '';
	// Cars per chosen slot, stored as one entry per car.
	$picked     = cs_cars_from_input( $raw );
	$times      = $picked['cars'];
	$slot_count = $picked['slots'];
	$methods    = cs_pay_methods();
	$pay_method = isset( $raw['cs_pay_method'] ) ? sanitize_key( $raw['cs_pay_method'] ) : '';
	$vtype      = isset( $raw['cs_vehicle_type'] ) && is_string( $raw['cs_vehicle_type'] ) ? sanitize_key( $raw['cs_vehicle_type'] ) : '';
	$vehicle    = isset( $raw['cs_vehicle'] ) ? mb_substr( sanitize_text_field( $raw['cs_vehicle'] ), 0, 100 ) : '';
	$notes      = isset( $raw['cs_notes'] ) ? mb_substr( sanitize_textarea_field( $raw['cs_notes'] ), 0, 500 ) : '';

	// The advance payment is mandatory: no working payment method means no online bookings.
	if ( ! $methods ) {
		return new WP_Error( 'payment_unavailable', __( 'Online booking is unavailable right now. Please call us to book.', 'credera' ) );
	}

	$errors = new WP_Error();
	$pkg    = $package_id ? cs_package_data( $package_id ) : null;
	if ( ! $pkg || 'publish' !== $pkg['status'] ) {
		$errors->add( 'validation', __( 'Please choose a package.', 'credera' ) );
	}
	if ( ! isset( cs_vehicle_types()[ $vtype ] ) ) {
		$errors->add( 'validation', __( 'Please choose your vehicle type.', 'credera' ) );
	}
	if ( mb_strlen( $name ) < 2 || mb_strlen( $name ) > 80 ) {
		$errors->add( 'validation', __( 'Please enter your full name.', 'credera' ) );
	}
	$digits = strlen( preg_replace( '/\D/', '', $phone ) );
	if ( $digits < 10 || $digits > 15 ) {
		$errors->add( 'validation', __( 'Please enter a valid phone number.', 'credera' ) );
	}
	if ( ! is_email( $email ) ) {
		$errors->add( 'validation', __( 'Please enter a valid email address.', 'credera' ) );
	}
	if ( ! cs_parse_date( $date ) ) {
		$errors->add( 'validation', __( 'Please choose a date.', 'credera' ) );
	}
	if ( ! $times || $slot_count > 10 || ! $picked['valid'] ) {
		$errors->add( 'validation', __( 'Please choose at least one time slot (up to 10).', 'credera' ) );
	} elseif ( count( $times ) > 10 ) {
		$errors->add( 'validation', __( 'You can book up to 10 cars at once. Please call us for larger bookings.', 'credera' ) );
	}
	if ( $methods && ! isset( $methods[ $pay_method ] ) ) {
		$errors->add( 'validation', __( 'Please choose a payment method.', 'credera' ) );
	}
	if ( $errors->has_errors() ) {
		return $errors;
	}

	// 5. Re-check availability and save under a lock so two people can't grab the last spot.
	global $wpdb;
	$lock = 'cs_booking_' . $date;
	if ( ! (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $lock, 5 ) ) ) {
		return new WP_Error( 'busy', __( 'We are handling many bookings right now. Please try again in a moment.', 'credera' ) );
	}
	try {
		$available = cs_check_availability( $date, $times, cs_vehicle_minutes( $vtype ) );
		if ( is_wp_error( $available ) ) {
			return $available;
		}

		$meta = array(
			'name'         => $name,
			'phone'        => $phone,
			'email'        => $email,
			'package_id'   => $pkg['id'],
			'package_name' => $pkg['name'],
			'base_price'   => $pkg['price'],
			'vehicle_type' => $vtype,
			'minutes'      => cs_vehicle_minutes( $vtype ), // Bay time per car; decides which slots the booking holds.
			'price'        => cs_vehicle_price( $pkg['price'], $vtype ), // Per car, priced on the server.
			'date'         => $date,
			'times'        => $times,
			'time'         => $times[0],
			'vehicle'      => $vehicle,
			'notes'        => $notes,
			'deposit'      => $methods ? cs_deposit_per_slot() * count( $times ) : 0,
			'status'       => $methods ? 'awaiting_payment' : 'pending',
			'return_key'   => wp_generate_password( 32, false, false ),
		);
		if ( $methods ) {
			$meta['pay_method'] = $pay_method;
			$meta['hold_until'] = time() + CS_PAY_HOLD_MINUTES * MINUTE_IN_SECONDS;
		}
		$post_id = cs_insert_booking( $name, $meta );
		if ( is_wp_error( $post_id ) ) {
			return new WP_Error( 'server', __( 'We could not save your booking. Please call us to book.', 'credera' ) );
		}
	} finally {
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
	}

	$booking = cs_booking_data( $post_id );
	if ( ! $methods ) {
		cs_send_booking_emails( $booking );
		return $booking;
	}

	// Send the customer to Stripe / PayPal; the booking is confirmed when payment is verified.
	$url = cs_start_payment( $booking );
	if ( is_wp_error( $url ) ) {
		cs_cancel_unpaid_booking( $post_id, 'Could not start payment: ' . $url->get_error_message() );
		return new WP_Error( 'payment_setup', __( 'We could not start the payment. Please try again, choose another payment method or call us.', 'credera' ) );
	}
	$booking['redirect'] = $url;
	return $booking;
}

/**
 * Human-readable date & time for a booking.
 *
 * @param array $b Booking.
 * @return string[] [date label, time label]
 */
function cs_booking_labels( $b ) {
	$dt    = cs_parse_date( $b['date'] );
	$times = ! empty( $b['times'] ) ? $b['times'] : array( $b['time'] );
	return array(
		$dt ? wp_date( 'l, F j, Y', $dt->getTimestamp() ) : $b['date'],
		cs_format_times( $times ),
	);
}

/**
 * Payment summary lines for a booking.
 *
 * @param array $b Booking (from cs_booking_data()).
 * @return string[]
 */
function cs_booking_money_lines( $b ) {
	$cars  = count( $b['times'] );
	$lines = array(
		/* translators: 1: price per car, 2: number of cars, 3: total. */
		__( 'Total', 'credera' ) . ': ' . sprintf( __( '%1$s × %2$d car(s) = %3$s', 'credera' ), cs_money( $b['price'] ), $cars, cs_money( $b['total'] ) ),
	);
	if ( $b['paid'] ) {
		$via     = 'stripe' === $b['pay_method'] ? __( 'card', 'credera' ) : cs_pay_method_label( $b['pay_method'] );
		/* translators: %s: payment method. */
		$lines[] = __( 'Advance paid', 'credera' ) . ': ' . cs_money( $b['paid_amount'] ) . ' ' . sprintf( __( '(via %s)', 'credera' ), $via );
	}
	$lines[] = __( 'Balance due at the station', 'credera' ) . ': ' . cs_money( $b['balance'] );
	return $lines;
}

/**
 * Email the station and the customer (plain text).
 *
 * @param array $b Booking.
 */
function cs_send_booking_emails( $b ) {
	$biz   = wp_strip_all_tags( (string) cs_opt( 'business_name' ) );
	$owner = cs_opt( 'email' );
	list( $date_label, $time_label ) = cs_booking_labels( $b );
	$details = cs_booking_details_text( $b );

	// To the admin.
	wp_mail(
		cs_admin_notify_email(),
		sprintf( '[%s] New booking %s – %s %s', $biz, $b['ref'], $date_label, $time_label ),
		__( 'A new appointment was booked on the website:', 'credera' ) . "\n\n" . $details . "\n\n" . admin_url( 'edit.php?post_type=cs_booking' ),
		array( 'Reply-To: ' . $b['email'] )
	);

	// To the customer.
	wp_mail(
		$b['email'],
		/* translators: 1: business name, 2: reference. */
		sprintf( __( 'Your %1$s booking (%2$s)', 'credera' ), $biz, $b['ref'] ),
		/* translators: %s: customer name. */
		sprintf( __( 'Hi %s,', 'credera' ), $b['name'] ) . "\n\n"
		. __( 'Thanks for booking with us! Here are your appointment details:', 'credera' ) . "\n\n"
		. $details . "\n\n"
		. cs_cancel_links_text( array( $b ) ) . "\n"
		/* translators: %s: phone number. */
		. sprintf( __( 'Need to change your booking? Call us at %s.', 'credera' ), cs_opt( 'phone' ) ) . "\n"
		. cs_opt( 'address' ) . "\n\n" . $biz,
		array( 'Reply-To: ' . $owner )
	);
}

/**
 * Email the customer that the station has confirmed their booking (plain text).
 *
 * @param array $b Booking.
 */
function cs_send_booking_confirmed_email( $b ) {
	if ( empty( $b['email'] ) || ! is_email( $b['email'] ) ) {
		return;
	}
	$biz = wp_strip_all_tags( (string) cs_opt( 'business_name' ) );
	wp_mail(
		$b['email'],
		/* translators: 1: business name, 2: reference. */
		sprintf( __( 'Your %1$s booking is confirmed (%2$s)', 'credera' ), $biz, $b['ref'] ),
		/* translators: %s: customer name. */
		sprintf( __( 'Hi %s,', 'credera' ), $b['name'] ) . "\n\n"
		. __( 'Good news – your appointment is confirmed. Here are the details:', 'credera' ) . "\n\n"
		. cs_booking_details_text( $b ) . "\n\n"
		. cs_cancel_links_text( array( $b ) ) . "\n"
		/* translators: %s: phone number. */
		. sprintf( __( 'Need to change your booking? Call us at %s.', 'credera' ), cs_opt( 'phone' ) ) . "\n"
		. cs_opt( 'address' ) . "\n\n" . $biz,
		array( 'Reply-To: ' . cs_opt( 'email' ) )
	);
}

/**
 * Email the customer and the station that a booking was cancelled (plain text).
 *
 * @param array $b Booking.
 */
function cs_send_booking_cancelled_emails( $b ) {
	$biz     = wp_strip_all_tags( (string) cs_opt( 'business_name' ) );
	$owner   = cs_admin_notify_email();
	$details = cs_booking_details_text( $b );
	list( $date_label, $time_label ) = cs_booking_labels( $b );

	// To the admin.
	if ( $owner ) {
		$headers = ! empty( $b['email'] ) && is_email( $b['email'] ) ? array( 'Reply-To: ' . $b['email'] ) : array();
		wp_mail(
			$owner,
			sprintf( '[%s] Booking cancelled %s – %s %s', $biz, $b['ref'], $date_label, $time_label ),
			__( 'This appointment has been cancelled:', 'credera' ) . "\n\n" . $details . "\n\n" . admin_url( 'edit.php?post_type=cs_booking' ),
			$headers
		);
	}

	// To the customer (HTML, styled like the feedback request email).
	if ( ! empty( $b['email'] ) && is_email( $b['email'] ) ) {
		wp_mail(
			$b['email'],
			/* translators: 1: business name, 2: reference. */
			sprintf( __( 'Your %1$s booking has been cancelled (%2$s)', 'credera' ), $biz, $b['ref'] ),
			cs_booking_email_html(
				__( 'Your booking has been cancelled', 'credera' ),
				$b,
				__( 'Your appointment has been cancelled. These were the booking details:', 'credera' ),
				/* translators: %s: phone number. */
				sprintf( __( 'Questions, or want to book again? Call us at %s.', 'credera' ), cs_opt( 'phone' ) ),
				__( 'Book a new time', 'credera' )
			),
			array( 'Content-Type: text/html; charset=UTF-8', 'Reply-To: ' . cs_opt( 'email' ) )
		);
	}
}

/**
 * A customer email in the site's card style (same look as the feedback request email):
 * heading, greeting, intro, the booking details as a table, an outro, a button to the
 * booking form and the business footer.
 *
 * @param string $heading Heading.
 * @param array  $b       Booking.
 * @param string $intro   Paragraph above the details.
 * @param string $outro   Paragraph below the details.
 * @param string $button  Button label (links to the booking form).
 * @return string HTML document.
 */
function cs_booking_email_html( $heading, $b, $intro, $outro, $button ) {
	$biz = wp_strip_all_tags( (string) cs_opt( 'business_name' ) );

	// Booking details as a two-column table (same lines as the plain-text emails).
	$rows = '';
	foreach ( explode( "\n", cs_booking_details_text( $b ) ) as $line ) {
		$parts = explode( ': ', $line, 2 );
		$rows .= '<tr>'
			. '<td style="padding:6px 12px 6px 0;font-size:13px;color:#55657e;white-space:nowrap;vertical-align:top">' . esc_html( $parts[0] ) . '</td>'
			. '<td style="padding:6px 0;font-size:14px;color:#0f1d33;vertical-align:top">' . esc_html( isset( $parts[1] ) ? $parts[1] : '' ) . '</td>'
			. '</tr>';
	}

	$p = 'margin:0 0 16px;font-size:15px;line-height:1.6;color:#0f1d33';
	return '<!DOCTYPE html><html><body style="margin:0;padding:24px;background:#f3f7fd;font-family:Segoe UI,Roboto,Helvetica,Arial,sans-serif">'
		. '<div style="max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #d9e2ef;border-radius:14px;padding:32px">'
		. '<h1 style="margin:0 0 16px;font-size:22px;color:#0b2447">' . esc_html( $heading ) . '</h1>'
		/* translators: %s: customer name. */
		. '<p style="' . $p . '">' . esc_html( sprintf( __( 'Hi %s,', 'credera' ), $b['name'] ) ) . '</p>'
		. '<p style="' . $p . '">' . esc_html( $intro ) . '</p>'
		. '<div style="margin:0 0 24px;padding:16px 20px;background:#f3f7fd;border:1px solid #d9e2ef;border-radius:10px">'
		. '<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse">' . $rows . '</table>'
		. '</div>'
		. '<p style="' . $p . '">' . esc_html( $outro ) . '</p>'
		. '<p style="text-align:center;margin:0 0 24px"><a href="' . esc_url( home_url( '/#book' ) ) . '" style="display:inline-block;padding:12px 24px;border-radius:8px;background:#0b2447;color:#ffffff;font-weight:600;text-decoration:none">' . esc_html( $button ) . '</a></p>'
		. '<p style="margin:0;font-size:13px;line-height:1.6;color:#55657e">' . esc_html( $biz ) . ' · ' . esc_html( cs_opt( 'phone' ) ) . '<br>' . esc_html( cs_opt( 'address' ) ) . '</p>'
		. '</div></body></html>';
}

/**
 * Email the customer that their slot expired (HTML, styled like the feedback request email):
 * either they did not come, or they told the station they can't come and the slot was released.
 * The advance payment is not refunded automatically.
 *
 * @param array $b Booking.
 * @return bool Whether the email was handed to the mailer.
 */
function cs_send_booking_expired_email( $b ) {
	// Only an Expired booking gets this email, so the email and the status always agree.
	if ( empty( $b['email'] ) || ! is_email( $b['email'] ) || 'expired' !== get_post_meta( $b['id'], '_cs_status', true ) ) {
		return false;
	}
	$biz       = wp_strip_all_tags( (string) cs_opt( 'business_name' ) );
	$cant_come = 'cant_come' === get_post_meta( $b['id'], '_cs_expired_reason', true );
	$html      = cs_booking_email_html(
		$cant_come ? __( 'Your time slot has been released', 'credera' ) : __( 'We missed you!', 'credera' ),
		$b,
		$cant_come
			? __( "As you can't make it to your appointment, we have released your time slot and this booking has expired. These were the booking details:", 'credera' )
			: __( 'You did not arrive for your appointment, so your time slot has expired. These were the booking details:', 'credera' ),
		/* translators: %s: phone number. */
		sprintf( __( 'Want to book a new time, or have a question about your advance payment? Call us at %s.', 'credera' ), cs_opt( 'phone' ) ),
		__( 'Book a new time', 'credera' )
	);
	$sent = wp_mail(
		$b['email'],
		$cant_come
			/* translators: 1: business name, 2: reference. */
			? sprintf( __( 'Your %1$s booking has been cancelled (%2$s)', 'credera' ), $biz, $b['ref'] )
			/* translators: 1: business name, 2: reference. */
			: sprintf( __( 'Your %1$s booking slot has expired (%2$s)', 'credera' ), $biz, $b['ref'] ),
		$html,
		array( 'Content-Type: text/html; charset=UTF-8', 'Reply-To: ' . cs_opt( 'email' ) )
	);
	if ( $sent ) {
		update_post_meta( $b['id'], '_cs_expired_mailed', time() );
		delete_post_meta( $b['id'], '_cs_expired_mail_failed' );
	} else {
		update_post_meta( $b['id'], '_cs_expired_mail_failed', time() );
	}
	return (bool) $sent;
}

/**
 * Email the customer a thank-you for coming once the station marks the booking Completed
 * (HTML, styled like the feedback request email).
 *
 * @param array $b Booking.
 * @return bool Whether the email was handed to the mailer.
 */
function cs_send_booking_completed_email( $b ) {
	// Only a Completed booking gets this email, so the email and the status always agree.
	if ( empty( $b['email'] ) || ! is_email( $b['email'] ) || 'completed' !== get_post_meta( $b['id'], '_cs_status', true ) ) {
		return false;
	}
	$biz = wp_strip_all_tags( (string) cs_opt( 'business_name' ) );
	list( $date_label ) = cs_booking_labels( $b );

	$html = cs_booking_email_html(
		__( 'Thank you for coming!', 'credera' ),
		$b,
		/* translators: 1: package name, 2: date. */
		sprintf( __( 'Thank you for coming in for your %1$s on %2$s. Your appointment is now complete – we hope you are happy with the result!', 'credera' ), $b['package_name'], $date_label ),
		/* translators: %s: phone number. */
		sprintf( __( 'We look forward to seeing you again. To book your next visit or ask a question, call us at %s.', 'credera' ), cs_opt( 'phone' ) ),
		__( 'Book your next visit', 'credera' )
	);

	$sent = wp_mail(
		$b['email'],
		/* translators: 1: business name, 2: reference. */
		sprintf( __( 'Thank you for visiting %1$s (%2$s)', 'credera' ), $biz, $b['ref'] ),
		$html,
		array( 'Content-Type: text/html; charset=UTF-8', 'Reply-To: ' . cs_opt( 'email' ) )
	);
	if ( $sent ) {
		update_post_meta( $b['id'], '_cs_completed_mailed', time() );
	}
	return (bool) $sent;
}

/**
 * Whether the customer of an expired booking was emailed that their slot expired.
 *
 * @param int $post_id Booking.
 * @return array { state: sent|failed|no_email|not_sent, label: string }
 */
function cs_expiry_email_status( $post_id ) {
	$fmt    = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
	$email  = (string) get_post_meta( $post_id, '_cs_email', true );
	$sent   = (int) get_post_meta( $post_id, '_cs_expired_mailed', true );
	$failed = (int) get_post_meta( $post_id, '_cs_expired_mail_failed', true );
	if ( $sent ) {
		/* translators: 1: email address, 2: date and time. */
		return array( 'state' => 'sent', 'label' => sprintf( __( 'Expiry email sent to %1$s on %2$s', 'credera' ), $email, wp_date( $fmt, $sent ) ) );
	}
	if ( ! is_email( $email ) ) {
		return array( 'state' => 'no_email', 'label' => __( 'Expiry email not sent – no email address on this booking', 'credera' ) );
	}
	if ( $failed ) {
		/* translators: 1: email address, 2: date and time. */
		return array( 'state' => 'failed', 'label' => sprintf( __( 'Expiry email to %1$s FAILED on %2$s – use "Resend expiry email"', 'credera' ), $email, wp_date( $fmt, $failed ) ) );
	}
	/* translators: %s: email address. */
	return array( 'state' => 'not_sent', 'label' => sprintf( __( 'Expiry email not sent to %s – use "Resend expiry email"', 'credera' ), $email ) );
}

/**
 * The expiry-email status as a coloured line for the admin screens.
 *
 * @param int $post_id Booking.
 * @return string HTML.
 */
function cs_expiry_email_badge( $post_id ) {
	$st = cs_expiry_email_status( $post_id );
	$ok = 'sent' === $st['state'];
	return '<span class="cs-mail cs-mail--' . ( $ok ? 'sent' : 'unsent' ) . '">' . ( $ok ? '&#10003; ' : '&#10007; ' ) . esc_html( $st['label'] ) . '</span>';
}

/**
 * Plain-text booking details used in the emails.
 *
 * @param array $b Booking.
 * @return string
 */
function cs_booking_details_text( $b ) {
	list( $date_label, $time_label ) = cs_booking_labels( $b );

	return implode( "\n", array_merge( array(
		__( 'Reference', 'credera' ) . ': ' . $b['ref'],
		__( 'Package', 'credera' ) . ': ' . $b['package_name'] . ' (' . cs_money( $b['price'] ) . ' ' . __( 'per car', 'credera' ) . ')',
		__( 'Vehicle type', 'credera' ) . ': ' . ( cs_vehicle_label( $b['vehicle_type'] ) ? cs_vehicle_label( $b['vehicle_type'] ) . ' (' . cs_vehicle_duration_label( $b['vehicle_type'] ) . ' ' . __( 'per car', 'credera' ) . ')' : '—' ),
		__( 'Date', 'credera' ) . ': ' . $date_label,
		__( 'Time slot(s)', 'credera' ) . ': ' . $time_label,
	), cs_booking_money_lines( $b ), array(
		__( 'Name', 'credera' ) . ': ' . $b['name'],
		__( 'Phone', 'credera' ) . ': ' . $b['phone'],
		__( 'Email', 'credera' ) . ': ' . $b['email'],
		__( 'Vehicle', 'credera' ) . ': ' . ( $b['vehicle'] ? $b['vehicle'] : '—' ),
		__( 'Notes', 'credera' ) . ': ' . ( $b['notes'] ? $b['notes'] : '—' ),
	) ) );
}

/* ======================================================================
 * Endpoints
 * ==================================================================== */

/**
 * AJAX: available slots for a date.
 */
function cs_ajax_get_slots() {
	if ( ! check_ajax_referer( 'cs_slots', 'nonce', false ) ) {
		wp_send_json_error( array( 'message' => __( 'Your session has expired. Please refresh the page.', 'credera' ) ), 403 );
	}
	// Public endpoint: cap lookups per IP so it cannot be used to hammer the database.
	if ( cs_rate_limited( 'slots', 300 ) ) {
		wp_send_json_error( array( 'message' => __( 'Too many requests. Please wait a few minutes and try again.', 'credera' ) ), 429 );
	}
	$date  = isset( $_POST['date'] ) && is_string( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';
	$vtype = isset( $_POST['vehicle_type'] ) && is_string( $_POST['vehicle_type'] ) ? sanitize_key( wp_unslash( $_POST['vehicle_type'] ) ) : '';
	$avail = cs_slot_availability( $date, cs_vehicle_minutes( $vtype ) );
	if ( is_wp_error( $avail ) ) {
		wp_send_json_error( array( 'message' => $avail->get_error_message() ), 400 );
	}
	wp_send_json_success( array(
		'slots'    => $avail['slots'],
		'free'     => $avail['free'],
		'dayLimit' => $avail['limit'],
		'dayLeft'  => $avail['day_left'],
	) );
}
add_action( 'wp_ajax_cs_get_slots', 'cs_ajax_get_slots' );
add_action( 'wp_ajax_nopriv_cs_get_slots', 'cs_ajax_get_slots' );

/**
 * AJAX: submit a booking (JS-enabled browsers).
 */
function cs_ajax_book() {
	$result = cs_process_booking( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified inside.
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( array(
			'code'    => $result->get_error_code(),
			'message' => implode( ' ', $result->get_error_messages() ),
		), 400 );
	}
	if ( ! empty( $result['redirect'] ) ) {
		wp_send_json_success( array( 'redirect' => esc_url_raw( $result['redirect'] ) ) );
	}
	list( $date_label, $time_label ) = cs_booking_labels( $result );
	wp_send_json_success( array(
		'ref'     => $result['ref'],
		'message' => __( 'We have sent a confirmation to your email. See you soon!', 'credera' ),
		'summary' => array_merge( array(
			$result['package_name'] . ' (' . cs_vehicle_label( $result['vehicle_type'] ) . ') — ' . cs_money( $result['price'] ) . ' ' . __( 'per car', 'credera' ),
			$date_label . ' · ' . $time_label,
		), cs_booking_money_lines( $result ) ),
	) );
}
add_action( 'wp_ajax_cs_book', 'cs_ajax_book' );
add_action( 'wp_ajax_nopriv_cs_book', 'cs_ajax_book' );

/**
 * admin-post.php fallback when JavaScript is disabled.
 */
function cs_post_book() {
	// The form's "Add to Cart" button (no-JS): same fields, stored in the cart instead of booked now.
	if ( isset( $_POST['cs_intent'] ) && 'cart' === $_POST['cs_intent'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in cs_cart_post_add().
		cs_cart_post_add();
		exit;
	}
	$result = cs_process_booking( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified inside.
	$target = wp_validate_redirect( (string) wp_get_referer(), home_url( '/' ) );
	$target = strtok( remove_query_arg( array( 'booking', 'ref', 'code' ), $target ), '#' );
	if ( is_wp_error( $result ) ) {
		$target = add_query_arg( array( 'booking' => 'error', 'code' => $result->get_error_code() ), $target );
	} elseif ( ! empty( $result['redirect'] ) ) {
		wp_safe_redirect( $result['redirect'] ); // Stripe / PayPal hosts are allow-listed in payments.php.
		exit;
	} else {
		$target = add_query_arg( array( 'booking' => 'success', 'ref' => $result['ref'] ), $target );
	}
	wp_safe_redirect( $target . '#book' );
	exit;
}
add_action( 'admin_post_cs_book', 'cs_post_book' );
add_action( 'admin_post_nopriv_cs_book', 'cs_post_book' );

/**
 * Message for a no-JS error code (never echoes user input).
 *
 * @param string $code Error code.
 * @return string
 */
function cs_booking_error_message( $code ) {
	$messages = array(
		'nonce'        => __( 'Your session has expired. Please try again.', 'credera' ),
		'spam'         => __( 'Your request could not be processed. Please call us to book.', 'credera' ),
		'rate'         => __( 'Too many booking attempts. Please try again later or call us.', 'credera' ),
		'validation'   => __( 'Please fill in all required fields correctly.', 'credera' ),
		'invalid_date' => __( 'Please choose a valid date.', 'credera' ),
		'date_range'   => __( 'That date is outside our booking window.', 'credera' ),
		'closed'       => __( 'Sorry, we are closed on that day.', 'credera' ),
		'slot_full'    => __( 'Sorry, that time slot no longer has enough room. Please choose again.', 'credera' ),
		'day_full'     => __( 'Sorry, there are not enough washes left on that day. Please choose fewer cars or another date.', 'credera' ),
		'busy'         => __( 'Please try again in a moment.', 'credera' ),
		'payment_setup'     => __( 'We could not start the payment. Please try again or call us.', 'credera' ),
		'payment_cancelled' => __( 'Payment was cancelled, so your slots were released. You can book again below.', 'credera' ),
		'payment_failed'    => __( 'We could not confirm your payment. If you were charged, please call us with your booking reference.', 'credera' ),
		'payment_expired'   => __( 'Your payment took too long and the slots were given to someone else. You have not been charged. Please book again.', 'credera' ),
		'payment_unavailable' => __( 'Online booking is unavailable right now. Please call us to book.', 'credera' ),
		'cart_rate'         => __( 'Too many cart changes. Please try again later or call us.', 'credera' ),
		'cart_full'         => __( 'Your cart is full. Please check out or remove a booking first.', 'credera' ),
		'empty_cart'        => __( 'Your cart is empty.', 'credera' ),
		'cart_invalid'      => __( 'A booking in your cart is no longer available. Please edit or remove it.', 'credera' ),
		'not_found'         => __( 'That booking is no longer in your cart.', 'credera' ),
	);
	return isset( $messages[ $code ] ) ? $messages[ $code ] : __( 'Something went wrong. Please call us to book.', 'credera' );
}

/* ======================================================================
 * Admin screens
 * ==================================================================== */

/**
 * Columns.
 *
 * @return array
 */
function cs_booking_columns() {
	return array(
		'cb'             => '<input type="checkbox">',
		'title'          => __( 'Booking', 'credera' ),
		'cs_appointment' => __( 'Appointment', 'credera' ),
		'cs_package'     => __( 'Package', 'credera' ),
		'cs_contact'     => __( 'Contact', 'credera' ),
		'cs_payment'     => __( 'Advance', 'credera' ),
		'cs_status'      => __( 'Status', 'credera' ),
		'date'           => __( 'Received', 'credera' ),
	);
}
add_filter( 'manage_cs_booking_posts_columns', 'cs_booking_columns' );

/**
 * @param string $column  Column.
 * @param int    $post_id Post ID.
 */
function cs_booking_column_content( $column, $post_id ) {
	$m = function ( $key ) use ( $post_id ) {
		return (string) get_post_meta( $post_id, '_cs_' . $key, true );
	};
	switch ( $column ) {
		case 'cs_appointment':
			$dt    = cs_parse_date( $m( 'date' ) );
			$times = cs_booking_times( $post_id );
			echo esc_html( ( $dt ? wp_date( 'D, M j, Y', $dt->getTimestamp() ) : '—' ) . ' · ' . cs_format_times( $times ) );
			if ( count( $times ) > 1 ) {
				/* translators: %d: number of cars. */
				echo '<br><small>' . esc_html( sprintf( __( '%d cars', 'credera' ), count( $times ) ) ) . '</small>';
			}
			if ( $m( 'order' ) ) {
				/* translators: %s: cart order reference. */
				echo '<br><small>' . esc_html( sprintf( __( 'Cart order %s', 'credera' ), $m( 'order' ) ) ) . '</small>';
			}
			break;
		case 'cs_package':
			echo esc_html( $m( 'package_name' ) . ' (' . cs_money( $m( 'price' ) ) . ')' );
			if ( cs_vehicle_label( $m( 'vehicle_type' ) ) ) {
				echo '<br><small>' . esc_html( cs_vehicle_label( $m( 'vehicle_type' ) ) ) . '</small>';
			}
			break;
		case 'cs_payment':
			$b = cs_booking_data( $post_id );
			if ( $b['paid'] ) {
				echo esc_html( cs_money( $b['paid_amount'] ) . ' · ' . cs_pay_method_label( $b['pay_method'] ) );
			} elseif ( $b['deposit'] > 0 ) {
				echo esc_html( cs_money( $b['deposit'] ) . ' ' . ( cs_hold_expired( $post_id ) || 'cancelled' === $b['status'] ? __( 'not paid', 'credera' ) : __( 'awaiting', 'credera' ) ) );
			} else {
				echo '—';
			}
			echo '<br><small>' . esc_html( __( 'Balance', 'credera' ) . ' ' . cs_money( $b['balance'] ) ) . '</small>';
			break;
		case 'cs_contact':
			printf(
				'<a href="%1$s">%2$s</a><br><a href="%3$s">%4$s</a>',
				esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $m( 'phone' ) ) ),
				esc_html( $m( 'phone' ) ),
				esc_url( 'mailto:' . $m( 'email' ) ),
				esc_html( $m( 'email' ) )
			);
			break;
		case 'cs_status':
			$statuses = cs_booking_statuses();
			$status   = isset( $statuses[ $m( 'status' ) ] ) ? $m( 'status' ) : 'pending';
			if ( cs_hold_expired( $post_id ) ) {
				echo '<span class="cs-status cs-status--cancelled">' . esc_html__( 'Payment expired', 'credera' ) . '</span>';
				break;
			}
			printf( '<span class="cs-status cs-status--%1$s">%2$s</span>', esc_attr( $status ), esc_html( $statuses[ $status ] ) );
			if ( 'expired' === $status ) {
				echo '<br><small>' . esc_html( cs_expired_reason_label( $post_id ) ) . '</small>';
				echo '<br><small>' . cs_expiry_email_badge( $post_id ) . '</small>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in cs_expiry_email_badge().
			}
			// The appointment is over but nobody closed it: ask the station whether the customer came.
			if ( in_array( $status, array( 'pending', 'confirmed' ), true ) ) {
				$end    = cs_booking_end_timestamp( cs_booking_data( $post_id ) );
				$expire = cs_auto_expire_timestamp( $end );
				if ( $end && $end < time() ) {
					echo '<br><small class="cs-past-due">' . esc_html( $expire
						/* translators: %s: time. */
						? sprintf( __( 'Time passed – expires automatically at %s unless marked Completed', 'credera' ), wp_date( get_option( 'time_format' ), $expire ) )
						: __( 'Time passed – mark Completed or Expired', 'credera' ) ) . '</small>';
				}
			}
			break;
	}
}
add_action( 'manage_cs_booking_posts_custom_column', 'cs_booking_column_content', 10, 2 );

/**
 * Sortable appointment column.
 *
 * @param array $columns Columns.
 * @return array
 */
function cs_booking_sortable( $columns ) {
	$columns['cs_appointment'] = 'cs_appointment';
	return $columns;
}
add_filter( 'manage_edit-cs_booking_sortable_columns', 'cs_booking_sortable' );

/**
 * Status filter dropdown.
 *
 * @param string $post_type Post type.
 */
function cs_booking_status_filter( $post_type ) {
	if ( 'cs_booking' !== $post_type ) {
		return;
	}
	$current = isset( $_GET['cs_status'] ) ? sanitize_key( wp_unslash( $_GET['cs_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	echo '<select name="cs_status"><option value="">' . esc_html__( 'All statuses', 'credera' ) . '</option>';
	foreach ( cs_booking_statuses() as $key => $label ) {
		printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $key ), selected( $current, $key, false ), esc_html( $label ) );
	}
	echo '</select>';
}
add_action( 'restrict_manage_posts', 'cs_booking_status_filter' );

/**
 * Apply sorting & status filter.
 *
 * @param WP_Query $query Query.
 */
function cs_booking_admin_query( $query ) {
	if ( ! is_admin() || ! $query->is_main_query() || 'cs_booking' !== $query->get( 'post_type' ) ) {
		return;
	}
	if ( 'cs_appointment' === $query->get( 'orderby' ) ) {
		$query->set( 'meta_key', '_cs_date' );
		$query->set( 'orderby', 'meta_value' );
	}
	$status = isset( $_GET['cs_status'] ) ? sanitize_key( wp_unslash( $_GET['cs_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( $status && isset( cs_booking_statuses()[ $status ] ) ) {
		$query->set( 'meta_query', array( array( 'key' => '_cs_status', 'value' => $status ) ) );
	}
}
add_action( 'pre_get_posts', 'cs_booking_admin_query' );

/**
 * Status tabs above the list (Pending, Confirmed, Completed, Expired …) with counts.
 * Expired always shows, so no-shows and released slots are one click away.
 *
 * @param array $views Views.
 * @return array
 */
function cs_booking_status_views( $views ) {
	$current = isset( $_GET['cs_status'] ) ? sanitize_key( wp_unslash( $_GET['cs_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( $current && isset( $views['all'] ) ) {
		$views['all'] = str_replace( array( ' class="current"', ' aria-current="page"' ), '', $views['all'] );
	}
	$tabs = array();
	foreach ( cs_booking_statuses() as $key => $label ) {
		$q     = new WP_Query( array(
			'post_type'      => 'cs_booking',
			'post_status'    => array( 'publish', 'private', 'pending', 'draft', 'future' ),
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_key'       => '_cs_status', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value'     => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		) );
		$count = (int) $q->found_posts;
		if ( ! $count && 'expired' !== $key && $current !== $key ) {
			continue;
		}
		$tabs[ 'cs_' . $key ] = sprintf(
			'<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
			esc_url( admin_url( 'edit.php?post_type=cs_booking&cs_status=' . $key ) ),
			$current === $key ? ' class="current" aria-current="page"' : '',
			esc_html( 'expired' === $key ? __( 'Expired', 'credera' ) : $label ),
			esc_html( number_format_i18n( $count ) )
		);
	}
	// After "All", before WordPress's own Published / Drafts / Trash links.
	$all = isset( $views['all'] ) ? array( 'all' => $views['all'] ) : array();
	unset( $views['all'] );
	return array_merge( $all, $tabs, $views );
}
add_filter( 'views_edit-cs_booking', 'cs_booking_status_views' );

/**
 * Details meta box.
 */
function cs_booking_meta_box() {
	add_meta_box( 'cs_booking_details', __( 'Booking Details', 'credera' ), 'cs_render_booking_meta_box', 'cs_booking', 'normal', 'high' );
}
add_action( 'add_meta_boxes', 'cs_booking_meta_box' );

/**
 * @param WP_Post $post Post.
 */
function cs_render_booking_meta_box( $post ) {
	wp_nonce_field( 'cs_save_booking', 'cs_booking_admin_nonce' );
	$m = function ( $key ) use ( $post ) {
		return (string) get_post_meta( $post->ID, '_cs_' . $key, true );
	};
	$status = $m( 'status' ) ? $m( 'status' ) : 'pending';
	$chosen = cs_count_times( cs_booking_times( $post->ID ) );
	$times  = array_values( array_unique( array_merge( cs_all_slot_times(), array_map( 'strval', array_keys( $chosen ) ) ) ) );
	sort( $times );
	$b      = cs_booking_data( $post->ID );
	?>
	<style>.cs-admin-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px 20px}.cs-admin-grid label{display:block;font-weight:600;margin-bottom:4px}.cs-admin-grid input,.cs-admin-grid select,.cs-admin-grid textarea{width:100%}.cs-admin-times{margin:14px 0;padding:0;border:0}.cs-admin-times legend{font-weight:600;margin-bottom:6px}.cs-admin-times__grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:6px 14px}.cs-admin-times__grid label{display:flex;align-items:center;justify-content:space-between;gap:8px}.cs-admin-times__grid input{width:64px}.cs-admin-expiry{margin:0 0 14px;padding:4px 14px;border-left:4px solid #b45309;background:#fffbeb}.cs-admin-expiry.is-expired{border-color:#991b1b;background:#fef2f2}.cs-admin-expiry__actions .button{margin:0 6px 6px 0}</style>
	<?php if ( $m( 'ref' ) ) : ?>
		<p><strong><?php esc_html_e( 'Reference:', 'credera' ); ?></strong> <?php echo esc_html( $m( 'ref' ) ); ?> &nbsp; <strong><?php esc_html_e( 'Price:', 'credera' ); ?></strong> <?php echo esc_html( cs_money( $m( 'price' ) ) ); ?> <?php esc_html_e( 'per car', 'credera' ); ?>
			<?php if ( $m( 'order' ) ) : ?>
				&nbsp; <strong><?php esc_html_e( 'Cart order:', 'credera' ); ?></strong> <?php echo esc_html( $m( 'order' ) ); ?>
				<?php /* translators: %d: bookings in the order. */ ?>
				<small>(<?php echo esc_html( sprintf( __( '%d bookings paid together', 'credera' ), count( cs_order_booking_ids( $m( 'order' ) ) ) ) ); ?>)</small>
			<?php endif; ?></p>
		<p><?php echo esc_html( implode( '  ·  ', cs_booking_money_lines( $b ) ) ); ?>
			<?php if ( $b['pay_txn'] ) : ?><br><small><?php echo esc_html( cs_pay_method_label( $b['pay_method'] ) . ' ' . __( 'transaction', 'credera' ) . ' ' . $b['pay_txn'] ); ?></small><?php endif; ?>
			<?php if ( $m( 'pay_note' ) ) : ?><br><small><?php echo esc_html( $m( 'pay_note' ) ); ?></small><?php endif; ?>
			<?php if ( cs_hold_expired( $post->ID ) ) : ?><br><strong><?php esc_html_e( 'The customer did not finish paying in time; this booking no longer holds its slots.', 'credera' ); ?></strong><?php endif; ?></p>
	<?php endif; ?>
	<?php
	$quick = 'auto-draft' !== $post->post_status ? cs_booking_quick_actions( $post->ID ) : array();
	if ( 'expired' === $status || $quick ) :
		$expired = 'expired' === $status;
		?>
		<div class="cs-admin-expiry<?php echo $expired ? ' is-expired' : ''; ?>">
			<?php if ( $expired ) : ?>
				<p><strong><?php esc_html_e( 'This booking has expired.', 'credera' ); ?></strong> <?php echo esc_html( cs_expired_reason_label( $post->ID ) ); ?>
					<?php if ( $m( 'expired_at' ) ) : ?>
						<?php /* translators: %s: date and time. */ ?>
						<br><?php echo esc_html( sprintf( __( 'Expired on %s.', 'credera' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $m( 'expired_at' ) ) ) ); ?>
					<?php endif; ?>
					<br><?php echo cs_expiry_email_badge( $post->ID ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in cs_expiry_email_badge(). ?>
					<br><small><?php esc_html_e( 'The slot is free again for other customers. Any advance payment is not refunded automatically.', 'credera' ); ?></small></p>
			<?php else : ?>
				<p><?php esc_html_e( "Customer can't come, or didn't turn up? Expire the slot: it is freed for other customers and the customer is emailed automatically.", 'credera' ); ?></p>
			<?php endif; ?>
			<?php if ( $quick ) : ?>
				<p class="cs-admin-expiry__actions">
					<?php
					foreach ( $quick as $to => $action ) {
						echo cs_booking_quick_link( $post->ID, $to, $action, 'expired' === $to ? 'button button-primary' : 'button' ) . ' '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in cs_booking_quick_link().
					}
					?>
				</p>
			<?php endif; ?>
		</div>
	<?php endif; ?>
	<div class="cs-admin-grid">
		<p><label for="cs_status"><?php esc_html_e( 'Status', 'credera' ); ?></label>
			<select id="cs_status" name="cs_status">
				<?php foreach ( cs_booking_statuses() as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $status, $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select></p>
		<p><label for="cs_package"><?php esc_html_e( 'Package', 'credera' ); ?></label>
			<select id="cs_package" name="cs_package">
				<?php foreach ( cs_get_packages() as $pkg ) : ?>
					<option value="<?php echo esc_attr( $pkg['id'] ); ?>" <?php selected( (int) $m( 'package_id' ), $pkg['id'] ); ?>><?php echo esc_html( $pkg['name'] . ' — ' . cs_money( $pkg['price'] ) ); ?></option>
				<?php endforeach; ?>
			</select></p>
		<p><label for="cs_vehicle_type"><?php esc_html_e( 'Vehicle type', 'credera' ); ?></label>
			<select id="cs_vehicle_type" name="cs_vehicle_type">
				<?php if ( ! $m( 'vehicle_type' ) ) : ?>
					<option value="" selected><?php esc_html_e( '— Not set —', 'credera' ); ?></option>
				<?php endif; ?>
				<?php foreach ( cs_vehicle_types() as $key => $type ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $m( 'vehicle_type' ), $key ); ?>><?php echo esc_html( $type['pct'] ? sprintf( '%1$s (+%2$s%%)', $type['label'], $type['pct'] ) : $type['label'] ); ?></option>
				<?php endforeach; ?>
			</select></p>
		<p><label for="cs_date"><?php esc_html_e( 'Date', 'credera' ); ?></label>
			<input type="date" id="cs_date" name="cs_date" value="<?php echo esc_attr( $m( 'date' ) ); ?>" required></p>
		<p><label for="cs_name"><?php esc_html_e( 'Customer name', 'credera' ); ?></label>
			<input type="text" id="cs_name" name="cs_name" value="<?php echo esc_attr( $m( 'name' ) ); ?>" maxlength="80" required></p>
		<p><label for="cs_phone"><?php esc_html_e( 'Phone', 'credera' ); ?></label>
			<input type="tel" id="cs_phone" name="cs_phone" value="<?php echo esc_attr( $m( 'phone' ) ); ?>" maxlength="25"></p>
		<p><label for="cs_email"><?php esc_html_e( 'Email', 'credera' ); ?></label>
			<input type="email" id="cs_email" name="cs_email" value="<?php echo esc_attr( $m( 'email' ) ); ?>"></p>
		<p><label for="cs_vehicle"><?php esc_html_e( 'Vehicle', 'credera' ); ?></label>
			<input type="text" id="cs_vehicle" name="cs_vehicle" value="<?php echo esc_attr( $m( 'vehicle' ) ); ?>" maxlength="100"></p>
	</div>
	<fieldset class="cs-admin-times">
		<legend><?php esc_html_e( 'Cars per time slot (0 = not booked)', 'credera' ); ?></legend>
		<div class="cs-admin-times__grid">
			<?php foreach ( $times as $t ) : ?>
				<label><?php echo esc_html( cs_format_time( $t ) ); ?>
					<input type="number" name="cs_qty[<?php echo esc_attr( $t ); ?>]" value="<?php echo esc_attr( isset( $chosen[ $t ] ) ? $chosen[ $t ] : 0 ); ?>" min="0" max="20" step="1"></label>
			<?php endforeach; ?>
		</div>
	</fieldset>
	<p><label for="cs_notes"><strong><?php esc_html_e( 'Notes', 'credera' ); ?></strong></label>
		<textarea id="cs_notes" name="cs_notes" rows="3" class="widefat" maxlength="500"><?php echo esc_textarea( $m( 'notes' ) ); ?></textarea></p>
	<?php
}

/**
 * Save booking edits made in wp-admin (admins may override capacity, e.g. phone bookings).
 *
 * @param int $post_id Post ID.
 */
function cs_save_booking_meta( $post_id ) {
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}
	if ( ! isset( $_POST['cs_booking_admin_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cs_booking_admin_nonce'] ) ), 'cs_save_booking' ) ) {
		return;
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	$in = wp_unslash( $_POST );
	foreach ( array( 'cs_status', 'cs_package', 'cs_vehicle_type', 'cs_date', 'cs_name', 'cs_phone', 'cs_email', 'cs_vehicle', 'cs_notes' ) as $field ) {
		if ( isset( $in[ $field ] ) && ! is_string( $in[ $field ] ) ) {
			unset( $in[ $field ] ); // Scalar strings only.
		}
	}

	$status = isset( $in['cs_status'] ) ? sanitize_key( $in['cs_status'] ) : 'pending';
	$status = isset( cs_booking_statuses()[ $status ] ) ? $status : 'pending';

	// Reprice only when the package or vehicle type changes, so an unchanged booking keeps the price it was booked at.
	$pkg       = isset( $in['cs_package'] ) ? cs_package_data( absint( $in['cs_package'] ) ) : null;
	$old_vtype = (string) get_post_meta( $post_id, '_cs_vehicle_type', true );
	$vtype     = isset( $in['cs_vehicle_type'] ) && isset( cs_vehicle_types()[ $in['cs_vehicle_type'] ] ) ? (string) $in['cs_vehicle_type'] : $old_vtype;
	if ( $pkg && ( (int) get_post_meta( $post_id, '_cs_package_id', true ) !== $pkg['id'] || $vtype !== $old_vtype ) ) {
		update_post_meta( $post_id, '_cs_package_id', $pkg['id'] );
		update_post_meta( $post_id, '_cs_package_name', $pkg['name'] );
		update_post_meta( $post_id, '_cs_base_price', $pkg['price'] );
		update_post_meta( $post_id, '_cs_vehicle_type', $vtype );
		update_post_meta( $post_id, '_cs_price', cs_vehicle_price( $pkg['price'], $vtype ) );
		if ( $vtype ) {
			update_post_meta( $post_id, '_cs_minutes', cs_vehicle_minutes( $vtype ) );
		}
	}
	if ( isset( $in['cs_date'] ) && cs_parse_date( $in['cs_date'] ) ) {
		update_post_meta( $post_id, '_cs_date', $in['cs_date'] );
	}
	// One stored entry per car; a booking keeps its old times if every count was set to 0.
	$times = array();
	if ( isset( $in['cs_qty'] ) && is_array( $in['cs_qty'] ) ) {
		ksort( $in['cs_qty'] );
		foreach ( $in['cs_qty'] as $time => $n ) {
			$n = is_scalar( $n ) ? min( 20, absint( $n ) ) : 0;
			if ( $n && preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', (string) $time ) ) {
				$times = array_merge( $times, array_fill( 0, $n, (string) $time ) );
			}
		}
	}
	if ( $times ) {
		update_post_meta( $post_id, '_cs_times', $times );
		update_post_meta( $post_id, '_cs_time', $times[0] );
	}
	$name = isset( $in['cs_name'] ) ? mb_substr( sanitize_text_field( $in['cs_name'] ), 0, 80 ) : '';
	update_post_meta( $post_id, '_cs_name', $name );
	update_post_meta( $post_id, '_cs_phone', isset( $in['cs_phone'] ) ? mb_substr( trim( preg_replace( '/[^0-9+\-\s().]/', '', $in['cs_phone'] ) ), 0, 30 ) : '' );
	update_post_meta( $post_id, '_cs_email', isset( $in['cs_email'] ) ? sanitize_email( $in['cs_email'] ) : '' );
	update_post_meta( $post_id, '_cs_vehicle', isset( $in['cs_vehicle'] ) ? mb_substr( sanitize_text_field( $in['cs_vehicle'] ), 0, 100 ) : '' );
	update_post_meta( $post_id, '_cs_notes', isset( $in['cs_notes'] ) ? mb_substr( sanitize_textarea_field( $in['cs_notes'] ), 0, 500 ) : '' );

	$ref = (string) get_post_meta( $post_id, '_cs_ref', true );
	if ( '' === $ref ) {
		$ref = cs_generate_ref();
		update_post_meta( $post_id, '_cs_ref', $ref );
	}

	// Keep the list title in sync without recursion.
	remove_action( 'save_post_cs_booking', 'cs_save_booking_meta' );
	wp_update_post( array( 'ID' => $post_id, 'post_title' => $ref . ' – ' . $name ) );
	add_action( 'save_post_cs_booking', 'cs_save_booking_meta' );

	// Last, so the emails show the edited details: confirmed / cancelled / expired emails go out on the change only.
	cs_set_booking_status( $post_id, $status, 'admin' );
}
add_action( 'save_post_cs_booking', 'cs_save_booking_meta' );

/* ======================================================================
 * Dashboard quick actions: Mark Completed / Mark Expired (no-show)
 * ==================================================================== */

/**
 * Statuses the quick and bulk actions can set.
 *
 * @return array status => label
 */
function cs_quick_statuses() {
	return array(
		'completed' => __( 'Mark Completed', 'credera' ),
		'expired'   => __( 'Mark Expired (no-show)', 'credera' ),
	);
}

/**
 * The one-click actions a booking offers right now.
 *
 * Open (Pending / Confirmed): Mark Completed, and Expire – worded "customer can't come"
 * before the slot starts, "no-show" after. Expired: resend the expiry email, Mark Completed
 * (the customer did come) once the slot has started, Reopen while the slot is still ahead.
 *
 * @param int $post_id Booking.
 * @return array action => [ label, confirm text or '' ]
 */
function cs_booking_quick_actions( $post_id ) {
	$status  = (string) get_post_meta( $post_id, '_cs_status', true );
	$b       = cs_booking_data( $post_id );
	$start   = cs_booking_start_timestamp( $b );
	$end     = cs_booking_end_timestamp( $b );
	$now     = time();
	$actions = array();
	if ( cs_booking_is_open( $post_id ) ) {
		$actions['completed'] = array( __( 'Mark Completed', 'credera' ), '' );
		$actions['expired']   = $start > $now
			? array( __( "Expire slot (customer can't come)", 'credera' ), __( 'Release this slot? The booking will be marked Expired and the customer emailed that it has expired.', 'credera' ) )
			: array( __( 'Mark Expired (no-show)', 'credera' ), __( 'Mark this booking as a no-show? The customer will be emailed that their slot has expired.', 'credera' ) );
	} elseif ( 'expired' === $status ) {
		if ( is_email( $b['email'] ) ) {
			$actions['resend'] = array( __( 'Resend expiry email', 'credera' ), __( 'Email the customer again that this booking has expired?', 'credera' ) );
		}
		if ( $start && $start <= $now ) {
			$actions['completed'] = array( __( 'Mark Completed (customer came)', 'credera' ), '' );
		}
		if ( $end > $now ) {
			$actions['reopen'] = array( __( 'Reopen booking', 'credera' ), __( 'Put this booking back as Confirmed? Its slots must still be free, and the customer will be emailed a confirmation.', 'credera' ) );
		}
	}
	return $actions;
}

/**
 * Quick-action links under each booking in the list.
 *
 * @param array   $actions Row actions.
 * @param WP_Post $post    Post.
 * @return array
 */
function cs_booking_row_actions( $actions, $post ) {
	if ( 'cs_booking' !== $post->post_type || ! current_user_can( 'edit_post', $post->ID ) ) {
		return $actions;
	}
	foreach ( cs_booking_quick_actions( $post->ID ) as $to => $action ) {
		$actions[ 'cs_' . $to ] = cs_booking_quick_link( $post->ID, $to, $action );
	}
	return $actions;
}
add_filter( 'post_row_actions', 'cs_booking_row_actions', 10, 2 );

/**
 * One quick-action link.
 *
 * @param int    $post_id Booking.
 * @param string $to      Action.
 * @param array  $action  [ label, confirm text ].
 * @param string $class   Optional CSS class.
 * @return string HTML.
 */
function cs_booking_quick_link( $post_id, $to, $action, $class = '' ) {
	$url     = wp_nonce_url( admin_url( 'admin-post.php?action=cs_booking_status&booking=' . $post_id . '&to=' . $to ), 'cs_booking_status_' . $post_id );
	$confirm = $action[1] ? ' onclick="return confirm(\'' . esc_js( $action[1] ) . '\');"' : '';
	return '<a href="' . esc_url( $url ) . '"' . ( $class ? ' class="' . esc_attr( $class ) . '"' : '' ) . $confirm . '>' . esc_html( $action[0] ) . '</a>';
}

/**
 * Handle a quick-action link.
 */
function cs_admin_booking_status() {
	$id = isset( $_GET['booking'] ) ? absint( $_GET['booking'] ) : 0;
	$to = isset( $_GET['to'] ) ? sanitize_key( wp_unslash( $_GET['to'] ) ) : '';
	check_admin_referer( 'cs_booking_status_' . $id );
	if ( ! $id || 'cs_booking' !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
		wp_die( esc_html__( 'You cannot change this booking.', 'credera' ), '', array( 'response' => 403 ) );
	}
	$done = false;
	if ( isset( cs_booking_quick_actions( $id )[ $to ] ) ) {
		if ( 'resend' === $to ) {
			$done = cs_send_booking_expired_email( cs_booking_data( $id ) );
		} elseif ( 'reopen' === $to ) {
			$b    = cs_booking_data( $id );
			$free = cs_check_availability( $b['date'], $b['times'], $b['minutes'] ); // An expired booking holds no slots, so this checks against everyone else.
			if ( is_wp_error( $free ) ) {
				$to = 'full';
			} else {
				$done = cs_set_booking_status( $id, 'confirmed', 'admin' );
			}
		} else {
			$done = cs_set_booking_status( $id, $to, 'admin' );
		}
	}
	$target = wp_validate_redirect( (string) wp_get_referer(), admin_url( 'edit.php?post_type=cs_booking' ) );
	wp_safe_redirect( add_query_arg( array( 'cs_marked' => $to, 'cs_count' => $done ? 1 : 0 ), $target ) );
	exit;
}
add_action( 'admin_post_cs_booking_status', 'cs_admin_booking_status' );

/**
 * The same two actions in the Bulk actions menu.
 *
 * @param array $actions Bulk actions.
 * @return array
 */
function cs_booking_bulk_actions( $actions ) {
	foreach ( cs_quick_statuses() as $to => $label ) {
		$actions[ 'cs_mark_' . $to ] = $label;
	}
	return $actions;
}
add_filter( 'bulk_actions-edit-cs_booking', 'cs_booking_bulk_actions' );

/**
 * Apply a bulk action (WordPress has already checked the list nonce). Only open bookings change.
 *
 * @param string $redirect Redirect URL.
 * @param string $action   Action.
 * @param int[]  $ids      Bookings.
 * @return string
 */
function cs_handle_booking_bulk_actions( $redirect, $action, $ids ) {
	$to = 0 === strpos( $action, 'cs_mark_' ) ? substr( $action, 8 ) : '';
	if ( ! isset( cs_quick_statuses()[ $to ] ) ) {
		return $redirect;
	}
	$count = 0;
	foreach ( array_map( 'absint', $ids ) as $id ) {
		if ( current_user_can( 'edit_post', $id ) && cs_booking_is_open( $id ) && cs_set_booking_status( $id, $to, 'admin' ) ) {
			++$count;
		}
	}
	return add_query_arg( array( 'cs_marked' => $to, 'cs_count' => $count ), $redirect );
}
add_filter( 'handle_bulk_actions-edit-cs_booking', 'cs_handle_booking_bulk_actions', 10, 3 );

/**
 * Notice after a quick or bulk action.
 */
function cs_booking_marked_notice() {
	$screen = get_current_screen();
	if ( ! $screen || ( 'cs_booking' !== $screen->post_type && 'dashboard' !== $screen->id ) || ! isset( $_GET['cs_marked'], $_GET['cs_count'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}
	$to    = sanitize_key( wp_unslash( $_GET['cs_marked'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$count = absint( $_GET['cs_count'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( 'full' === $to ) {
		$text  = __( 'The booking could not be reopened: its time slots are now taken by other bookings. Open the booking, pick a free date or time, and set it to Confirmed.', 'credera' );
		$class = 'notice-error';
	} elseif ( 'resend' === $to ) {
		$text  = $count ? __( 'The expiry email was sent to the customer again.', 'credera' ) : __( 'The expiry email could not be sent. Check the booking has a valid email address.', 'credera' );
		$class = $count ? 'notice-success' : 'notice-error';
	} elseif ( 'reopen' === $to && $count ) {
		$text  = __( 'Booking reopened as Confirmed. The customer was emailed a confirmation.', 'credera' );
		$class = 'notice-success';
	} elseif ( ! $count ) {
		$text  = __( 'Nothing changed: only Pending or Confirmed bookings can be marked.', 'credera' );
		$class = 'notice-warning';
	} elseif ( 'expired' === $to ) {
		/* translators: %d: number of bookings. */
		$text  = sprintf( _n( '%d booking marked Expired. The customer was emailed that the slot has expired.', '%d bookings marked Expired. The customers were emailed that their slots have expired.', $count, 'credera' ), $count );
		$class = 'notice-success';
	} else {
		/* translators: %d: number of bookings. */
		$text  = sprintf( _n( '%d booking marked Completed. The customer was emailed a thank-you for coming.', '%d bookings marked Completed. The customers were emailed a thank-you for coming.', $count, 'credera' ), $count );
		$class = 'notice-success';
	}
	printf( '<div class="notice %1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $class ), esc_html( $text ) );
}
add_action( 'admin_notices', 'cs_booking_marked_notice' );

/**
 * Drop the notice arguments from the address bar after showing them.
 *
 * @param string[] $args Removable query args.
 * @return string[]
 */
function cs_booking_removable_args( $args ) {
	return array_merge( $args, array( 'cs_marked', 'cs_count' ) );
}
add_filter( 'removable_query_args', 'cs_booking_removable_args' );

/**
 * Status badge colours in the admin list.
 */
function cs_booking_admin_css() {
	$screen = get_current_screen();
	if ( ! $screen || ( 'cs_booking' !== $screen->post_type && 'dashboard' !== $screen->id ) ) {
		return;
	}
	echo '<style>.cs-mail{font-weight:600}.cs-mail--sent{color:#166534}.cs-mail--unsent{color:#991b1b}.cs-status{display:inline-block;padding:2px 10px;border-radius:999px;font-size:12px;font-weight:600;background:#e8eef8;color:#0b2447}.cs-status--confirmed{background:#dbeafe;color:#1e40af}.cs-status--completed{background:#dcfce7;color:#166534}.cs-status--cancelled,.cs-status--expired{background:#fee2e2;color:#991b1b}.cs-past-due{color:#b45309;font-weight:600}</style>';
}
add_action( 'admin_head', 'cs_booking_admin_css' );

/**
 * Pending-count bubble on the Bookings menu.
 */
function cs_booking_menu_bubble() {
	global $menu;
	if ( ! current_user_can( 'edit_cs_bookings' ) || ! is_array( $menu ) ) {
		return;
	}
	$pending = get_posts( array(
		'post_type'   => 'cs_booking',
		'post_status' => 'publish',
		'numberposts' => 99,
		'fields'      => 'ids',
		'meta_key'    => '_cs_status', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		'meta_value'  => 'pending', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
	) );
	$count = count( $pending );
	if ( ! $count ) {
		return;
	}
	foreach ( $menu as $i => $item ) {
		if ( isset( $item[2] ) && 'edit.php?post_type=cs_booking' === $item[2] ) {
			$menu[ $i ][0] .= ' <span class="awaiting-mod"><span class="pending-count">' . absint( $count ) . '</span></span>'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			break;
		}
	}
}
add_action( 'admin_menu', 'cs_booking_menu_bubble', 99 );

/**
 * Dashboard widget: expired slots and whether each customer was emailed about it.
 */
function cs_expiry_email_dashboard_widget() {
	global $wp_meta_boxes;
	if ( ! current_user_can( 'edit_cs_bookings' ) ) {
		return;
	}
	wp_add_dashboard_widget( 'cs_expiry_emails', __( 'Expired slots – customer emails', 'credera' ), 'cs_render_expiry_email_widget', null, null, 'normal', 'high' );

	// Put it first, above the WooCommerce / Jetpack / Wordfence boxes, so it is not buried.
	$high = &$wp_meta_boxes['dashboard']['normal']['high'];
	if ( isset( $high['cs_expiry_emails'] ) ) {
		$high = array( 'cs_expiry_emails' => $high['cs_expiry_emails'] ) + $high;
	}
}
add_action( 'wp_dashboard_setup', 'cs_expiry_email_dashboard_widget', 999 );

/**
 * The same summary at the top of the Bookings list, so it is visible where bookings are managed.
 */
function cs_expiry_email_bookings_notice() {
	$screen = get_current_screen();
	if ( ! $screen || 'edit-cs_booking' !== $screen->id || ! current_user_can( 'edit_cs_bookings' ) ) {
		return;
	}
	echo '<div class="notice notice-info"><details' . ( cs_expiry_unsent_count() ? ' open' : '' ) . '><summary style="cursor:pointer;padding:8px 0;font-weight:600">'
		. esc_html__( 'Expired slots – was the customer emailed?', 'credera' ) . '</summary>';
	cs_render_expiry_email_widget();
	echo '</details></div>';
}
add_action( 'admin_notices', 'cs_expiry_email_bookings_notice' );

/**
 * How many of the 10 latest expired bookings were not emailed.
 *
 * @return int
 */
function cs_expiry_unsent_count() {
	$unsent = 0;
	foreach ( cs_latest_expired_ids() as $id ) {
		$unsent += 'sent' === cs_expiry_email_status( $id )['state'] ? 0 : 1;
	}
	return $unsent;
}

/**
 * The 10 most recently expired bookings.
 *
 * @return int[]
 */
function cs_latest_expired_ids() {
	return get_posts( array(
		'post_type'        => 'cs_booking',
		'post_status'      => 'any',
		'numberposts'      => 10,
		'fields'           => 'ids',
		'suppress_filters' => true,
		'meta_key'         => '_cs_expired_at', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		'orderby'          => 'meta_value_num',
		'order'            => 'DESC',
		'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			array( 'key' => '_cs_status', 'value' => 'expired' ),
		),
	) );
}

/**
 * Render the widget: the 10 latest expired bookings with their email status and a resend link.
 */
function cs_render_expiry_email_widget() {
	$ids = cs_latest_expired_ids();
	if ( ! $ids ) {
		echo '<p>' . esc_html__( 'No expired slots yet.', 'credera' ) . '</p>';
		return;
	}
	update_meta_cache( 'post', $ids );
	$unsent = 0;
	$rows   = '';
	foreach ( $ids as $id ) {
		$b = cs_booking_data( $id );
		list( $date_label, $time_label ) = cs_booking_labels( $b );
		$unsent += 'sent' === cs_expiry_email_status( $id )['state'] ? 0 : 1;
		$actions = cs_booking_quick_actions( $id );
		$resend  = isset( $actions['resend'] ) && current_user_can( 'edit_post', $id ) ? ' · ' . cs_booking_quick_link( $id, 'resend', $actions['resend'] ) : '';
		$rows   .= sprintf(
			'<li style="margin-bottom:10px"><a href="%1$s"><strong>%2$s</strong></a> – %3$s<br><small>%4$s · %5$s</small><br><small>%6$s%7$s</small></li>',
			esc_url( get_edit_post_link( $id ) ),
			esc_html( $b['ref'] ),
			esc_html( $b['name'] ),
			esc_html( $date_label . ' ' . $time_label ),
			esc_html( cs_expired_reason_label( $id ) ),
			cs_expiry_email_badge( $id ),
			$resend
		);
	}
	if ( $unsent ) {
		/* translators: %d: number of bookings. */
		echo '<p class="cs-mail cs-mail--unsent">' . esc_html( sprintf( _n( '%d customer below was not emailed that their slot expired.', '%d customers below were not emailed that their slots expired.', $unsent, 'credera' ), $unsent ) ) . '</p>';
	} else {
		echo '<p class="cs-mail cs-mail--sent">' . esc_html__( 'Every customer below was emailed that their slot expired.', 'credera' ) . '</p>';
	}
	echo '<ul>' . $rows . '</ul>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	echo '<p><a href="' . esc_url( admin_url( 'edit.php?post_type=cs_booking&cs_status=expired' ) ) . '">' . esc_html__( 'All expired bookings →', 'credera' ) . '</a></p>';
}
