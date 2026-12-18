<?php
/**
 * Cart checkout: turns the cart into one booking per item, grouped as an order
 * (reference CO-XXXXXX), and takes one advance payment for all of them through the
 * same Stripe / PayPal / test checkout as single bookings (inc/payments.php).
 *
 * Every booking of an order stores _cs_order (order ref), _cs_order_key (secret for the
 * return URL), _cs_cart_key and _cs_cart_item (to clear the paid items from the cart).
 * The first booking of an order also stores the provider's session / order ID.
 *
 * @package Credera
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether a reference is a cart order (CO-…) rather than a single booking (CS-…).
 *
 * @param string $ref Reference.
 * @return bool
 */
function cs_is_order_ref( $ref ) {
	return is_string( $ref ) && 1 === preg_match( '/^CO-[A-Z0-9]{6}$/', $ref );
}

/**
 * Booking IDs of an order, oldest first.
 *
 * @param string $order Order reference.
 * @return int[]
 */
function cs_order_booking_ids( $order ) {
	if ( ! cs_is_order_ref( $order ) ) {
		return array();
	}
	return array_map( 'intval', get_posts( array(
		'post_type'        => 'cs_booking',
		'post_status'      => 'any',
		'numberposts'      => CS_CART_MAX_ITEMS,
		'fields'           => 'ids',
		'orderby'          => 'ID',
		'order'            => 'ASC',
		'no_found_rows'    => true,
		'suppress_filters' => true,
		'meta_key'         => '_cs_order', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		'meta_value'       => $order, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
	) ) );
}

/**
 * Unique order reference, e.g. CO-7KQ2MX.
 *
 * @return string
 */
function cs_generate_order_ref() {
	do {
		$ref = 'CO-' . strtoupper( wp_generate_password( 6, false, false ) );
	} while ( cs_order_booking_ids( $ref ) );
	return $ref;
}

/**
 * Whether every booking of an order is paid.
 *
 * @param int[] $ids Booking IDs.
 * @return bool
 */
function cs_order_all_paid( array $ids ) {
	foreach ( $ids as $id ) {
		if ( ! get_post_meta( $id, '_cs_paid', true ) ) {
			return false;
		}
	}
	return (bool) $ids;
}

/**
 * The order in the shape the payment functions expect from a booking
 * (cs_start_payment(), cs_stripe_create_session(), cs_paypal_create_order(), cs_render_test_checkout()).
 *
 * @param string $order Order reference.
 * @return array|null
 */
function cs_order_payable( $order ) {
	$ids = cs_order_booking_ids( $order );
	if ( ! $ids ) {
		return null;
	}
	$bookings = array_map( 'cs_booking_data', $ids );
	$times    = array();
	$deposit  = 0;
	foreach ( $bookings as $b ) {
		$times    = array_merge( $times, $b['times'] );
		$deposit += $b['deposit'];
	}
	/* translators: 1: number of bookings, 2: number of cars, 3: order reference. */
	$description = sprintf( _n( 'Advance – %1$d booking, %2$d car(s), order %3$s', 'Advance – %1$d bookings, %2$d cars, order %3$s', count( $bookings ), 'credera' ), count( $bookings ), count( $times ), $order );
	return array(
		'id'           => $ids[0], // Holds the provider session / order ID.
		'ref'          => $order,
		'name'         => $bookings[0]['name'],
		'email'        => $bookings[0]['email'],
		'return_key'   => (string) get_post_meta( $ids[0], '_cs_order_key', true ),
		'pay_method'   => $bookings[0]['pay_method'],
		'deposit'      => round( $deposit, 2 ),
		'times'        => $times,
		'description'  => $description,
		'package_name' => '',
		'date'         => '',
		'bookings'     => $bookings,
	);
}

/* ======================================================================
 * Checkout
 * ==================================================================== */

/**
 * Validate the visitor's cart and details, save the bookings under a lock and start the payment.
 *
 * @param array $raw Unslashed request data.
 * @return array|WP_Error { order, redirect }
 */
function cs_cart_checkout( array $raw ) {
	// 1. CSRF, bots, rate limit (shared with single bookings).
	$nonce = isset( $raw['cs_cart_nonce'] ) && is_string( $raw['cs_cart_nonce'] ) ? sanitize_text_field( $raw['cs_cart_nonce'] ) : '';
	if ( ! wp_verify_nonce( $nonce, 'cs_cart_checkout' ) ) {
		return new WP_Error( 'nonce', __( 'Your session has expired. Please refresh the page and try again.', 'credera' ) );
	}
	$bot = cs_bot_check( $raw );
	if ( is_wp_error( $bot ) ) {
		return $bot;
	}
	if ( cs_rate_limited( 'booking', 10 ) ) {
		return new WP_Error( 'rate', __( 'Too many booking attempts. Please try again later or call us.', 'credera' ) );
	}
	$methods = cs_pay_methods();
	if ( ! $methods ) {
		return new WP_Error( 'payment_unavailable', cs_booking_error_message( 'payment_unavailable' ) );
	}

	// 2. Customer details (same rules as the booking form).
	$name       = isset( $raw['cs_name'] ) && is_string( $raw['cs_name'] ) ? sanitize_text_field( $raw['cs_name'] ) : '';
	$phone      = isset( $raw['cs_phone'] ) && is_string( $raw['cs_phone'] ) ? trim( preg_replace( '/[^0-9+\-\s().]/', '', sanitize_text_field( $raw['cs_phone'] ) ) ) : '';
	$email      = isset( $raw['cs_email'] ) && is_string( $raw['cs_email'] ) ? sanitize_email( $raw['cs_email'] ) : '';
	$vehicle    = isset( $raw['cs_vehicle'] ) && is_string( $raw['cs_vehicle'] ) ? mb_substr( sanitize_text_field( $raw['cs_vehicle'] ), 0, 100 ) : '';
	$notes      = isset( $raw['cs_notes'] ) && is_string( $raw['cs_notes'] ) ? mb_substr( sanitize_textarea_field( $raw['cs_notes'] ), 0, 500 ) : '';
	$pay_method = isset( $raw['cs_pay_method'] ) && is_string( $raw['cs_pay_method'] ) ? sanitize_key( $raw['cs_pay_method'] ) : '';

	$errors = new WP_Error();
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
	if ( ! isset( $methods[ $pay_method ] ) ) {
		$errors->add( 'validation', __( 'Please choose a payment method.', 'credera' ) );
	}
	if ( $errors->has_errors() ) {
		return $errors;
	}

	// 3. The cart.
	$key   = cs_cart_key();
	$items = cs_cart_items( $key );
	if ( ! $items ) {
		return new WP_Error( 'empty_cart', cs_booking_error_message( 'empty_cart' ) );
	}
	$pkgs = array();
	foreach ( $items as $item ) {
		$pkg = cs_package_data( $item['package_id'] );
		if ( ! $pkg || 'publish' !== $pkg['status'] || ! isset( cs_vehicle_types()[ $item['vehicle_type'] ] ) || ! $item['times'] || ! cs_parse_date( $item['date'] ) ) {
			return new WP_Error( 'cart_invalid', cs_booking_error_message( 'cart_invalid' ) );
		}
		$pkgs[ $item['id'] ] = $pkg;
	}

	// An earlier unpaid checkout of this cart (e.g. the customer came back from the payment page) gives its slots back first.
	cs_order_supersede_cart( $key );

	// 4. Re-check every day and save, under the same per-day locks single bookings use.
	global $wpdb;
	$dates = array_values( array_unique( wp_list_pluck( $items, 'date' ) ) );
	sort( $dates ); // Same order every time, so two checkouts cannot deadlock.
	$locked = array();
	$ids    = array();
	$order  = '';
	try {
		foreach ( $dates as $date ) {
			$lock = 'cs_booking_' . $date;
			if ( ! (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $lock, 5 ) ) ) {
				return new WP_Error( 'busy', __( 'We are handling many bookings right now. Please try again in a moment.', 'credera' ) );
			}
			$locked[] = $lock;

			$cars = array();
			foreach ( $items as $item ) {
				if ( $item['date'] === $date ) {
					$cars = array_merge( $cars, cs_cart_item_cars( $item ) );
				}
			}
			$ok = cs_check_cars_availability( $date, $cars );
			if ( is_wp_error( $ok ) ) {
				$dt = cs_parse_date( $date );
				return new WP_Error( $ok->get_error_code(), ( $dt ? wp_date( 'D, M j', $dt->getTimestamp() ) . ': ' : '' ) . $ok->get_error_message() . ' ' . __( 'Please edit your cart.', 'credera' ) );
			}
		}

		$order     = cs_generate_order_ref();
		$order_key = wp_generate_password( 32, false, false );
		$hold      = time() + CS_PAY_HOLD_MINUTES * MINUTE_IN_SECONDS;
		foreach ( $items as $item ) {
			$pkg = $pkgs[ $item['id'] ];
			$id  = cs_insert_booking( $name, array(
				'name'         => $name,
				'phone'        => $phone,
				'email'        => $email,
				'package_id'   => $pkg['id'],
				'package_name' => $pkg['name'],
				'base_price'   => $pkg['price'],
				'vehicle_type' => $item['vehicle_type'],
				'minutes'      => cs_vehicle_minutes( $item['vehicle_type'] ),
				'price'        => cs_vehicle_price( $pkg['price'], $item['vehicle_type'] ),
				'date'         => $item['date'],
				'times'        => $item['times'],
				'time'         => $item['times'][0],
				'vehicle'      => $vehicle,
				'notes'        => $notes,
				'deposit'      => cs_deposit_per_slot() * count( $item['times'] ),
				'status'       => 'awaiting_payment',
				'return_key'   => wp_generate_password( 32, false, false ),
				'pay_method'   => $pay_method,
				'hold_until'   => $hold,
				'order'        => $order,
				'order_key'    => $order_key,
				'cart_key'     => $key,
				'cart_item'    => $item['id'],
			) );
			if ( is_wp_error( $id ) ) {
				foreach ( $ids as $done ) {
					cs_cancel_unpaid_booking( $done, 'Cart checkout could not be saved.' );
				}
				return new WP_Error( 'server', __( 'We could not save your booking. Please call us to book.', 'credera' ) );
			}
			$ids[] = $id;
		}
	} finally {
		foreach ( $locked as $lock ) {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	// 5. Off to Stripe / PayPal; the bookings are confirmed when the payment is verified.
	$url = cs_start_payment( cs_order_payable( $order ) );
	if ( is_wp_error( $url ) ) {
		cs_order_cancel_unpaid( $order, 'Could not start payment: ' . $url->get_error_message() );
		return new WP_Error( 'payment_setup', __( 'We could not start the payment. Please try again, choose another payment method or call us.', 'credera' ) );
	}
	return array(
		'order'    => $order,
		'redirect' => $url,
	);
}

/**
 * Cancel this cart's earlier unpaid checkouts (without emailing) so their slots are free again.
 * Their Stripe sessions are expired and their PayPal orders can no longer be captured.
 *
 * @param string $cart_key Cart key.
 */
function cs_order_supersede_cart( $cart_key ) {
	if ( '' === (string) $cart_key ) {
		return;
	}
	$ids = get_posts( array(
		'post_type'        => 'cs_booking',
		'post_status'      => 'any',
		'numberposts'      => 50,
		'fields'           => 'ids',
		'no_found_rows'    => true,
		'suppress_filters' => true,
		'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			array( 'key' => '_cs_cart_key', 'value' => $cart_key ),
			array( 'key' => '_cs_status', 'value' => 'awaiting_payment' ),
		),
	) );
	$orders = array_unique( array_filter( array_map( function ( $id ) {
		return (string) get_post_meta( $id, '_cs_order', true );
	}, $ids ) ) );
	foreach ( $orders as $order ) {
		$booking_ids = cs_order_booking_ids( $order );
		if ( ! $booking_ids || cs_order_all_paid( $booking_ids ) ) {
			continue;
		}
		$session = (string) get_post_meta( $booking_ids[0], '_cs_pay_session', true );
		if ( $session && 'stripe' === get_post_meta( $booking_ids[0], '_cs_pay_method', true ) ) {
			cs_stripe_request( 'POST', 'checkout/sessions/' . rawurlencode( $session ) . '/expire' ); // Best effort.
		}
		foreach ( $booking_ids as $id ) {
			update_post_meta( $id, '_cs_superseded', 1 );
		}
		cs_order_cancel_unpaid( $order, 'Replaced by a newer checkout of the same cart.' );
	}
}

/* ======================================================================
 * Paid / not paid
 * ==================================================================== */

/**
 * Mark every booking of an order paid (idempotent), confirm them, clear them from the
 * cart and send the emails once.
 *
 * @param string $order  Order reference.
 * @param string $method stripe|paypal|test.
 * @param string $txn    Provider transaction / session ID.
 * @param int    $cents  Amount received in cents.
 * @return bool
 */
function cs_order_mark_paid( $order, $method, $txn, $cents ) {
	global $wpdb;
	$ids = cs_order_booking_ids( $order );
	if ( ! $ids ) {
		return false;
	}
	$lock = 'cs_pay_' . $order;
	if ( ! (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $lock, 10 ) ) ) {
		return false;
	}
	try {
		if ( cs_order_all_paid( $ids ) ) {
			return true; // Already handled (return page and webhook can both arrive).
		}
		$expected = 0;
		foreach ( $ids as $id ) {
			$expected += cs_cents( get_post_meta( $id, '_cs_deposit', true ) );
		}
		if ( (int) $cents < $expected ) {
			foreach ( $ids as $id ) {
				update_post_meta( $id, '_cs_pay_note', sprintf( 'Amount mismatch for order %s: received %d cents, expected %d.', $order, (int) $cents, $expected ) );
			}
			return false;
		}
		foreach ( $ids as $id ) {
			update_post_meta( $id, '_cs_paid', 1 );
			update_post_meta( $id, '_cs_paid_amount', (float) get_post_meta( $id, '_cs_deposit', true ) ); // Each booking's share.
			update_post_meta( $id, '_cs_paid_at', time() );
			update_post_meta( $id, '_cs_pay_txn', sanitize_text_field( $txn ) );
			update_post_meta( $id, '_cs_pay_method', $method );
			update_post_meta( $id, '_cs_status', 'confirmed' );
			delete_post_meta( $id, '_cs_hold_until' );
		}
	} finally {
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
	}

	// The paid bookings leave the cart; anything added to it meanwhile stays.
	cs_cart_clear( (string) get_post_meta( $ids[0], '_cs_cart_key', true ), array_map( function ( $id ) {
		return (int) get_post_meta( $id, '_cs_cart_item', true );
	}, $ids ) );
	cs_send_order_emails( $order );
	return true;
}

/**
 * Cancel an order's unpaid bookings and release their slots.
 *
 * @param string $order Order reference.
 * @param string $note  Reason (admin note).
 * @param string $why   expired|cancelled to email the customer once; empty for no email.
 * @return bool Whether anything was cancelled now.
 */
function cs_order_cancel_unpaid( $order, $note, $why = '' ) {
	$ids  = cs_order_booking_ids( $order );
	$done = false;
	foreach ( $ids as $id ) {
		$done = cs_cancel_unpaid_booking( $id, $note ) || $done;
	}
	if ( $done && $why && ! get_post_meta( $ids[0], '_cs_unpaid_emailed', true ) ) {
		update_post_meta( $ids[0], '_cs_unpaid_emailed', 1 );
		cs_send_order_not_completed_email( $order, $why );
	}
	return $done;
}

/**
 * Expire unpaid cart orders as a whole (one email per order). Runs just before the
 * single-booking sweep in payments.php, which then has nothing left to do for them.
 */
function cs_expire_unpaid_orders() {
	$ids = get_posts( array(
		'post_type'        => 'cs_booking',
		'post_status'      => 'any',
		'numberposts'      => 50,
		'fields'           => 'ids',
		'no_found_rows'    => true,
		'suppress_filters' => true,
		'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			array( 'key' => '_cs_status', 'value' => 'awaiting_payment' ),
			array( 'key' => '_cs_hold_until', 'value' => time(), 'compare' => '<', 'type' => 'NUMERIC' ),
			array( 'key' => '_cs_order', 'compare' => 'EXISTS' ),
		),
	) );
	$orders = array_unique( array_map( function ( $id ) {
		return (string) get_post_meta( $id, '_cs_order', true );
	}, $ids ) );
	foreach ( $orders as $order ) {
		cs_order_cancel_unpaid( $order, 'Payment time expired.', 'expired' );
	}
}
add_action( 'cs_expire_unpaid_bookings', 'cs_expire_unpaid_orders', 5 );

/* ======================================================================
 * Providers
 * ==================================================================== */

/**
 * Confirm an order from its stored Stripe Checkout Session.
 *
 * @param string $order Order reference.
 * @return bool Paid.
 */
function cs_order_stripe_verify( $order ) {
	$ids = cs_order_booking_ids( $order );
	$sid = $ids ? (string) get_post_meta( $ids[0], '_cs_pay_session', true ) : '';
	if ( ! $sid ) {
		return false;
	}
	$session = cs_stripe_request( 'GET', 'checkout/sessions/' . rawurlencode( $sid ) );
	if ( is_wp_error( $session ) || 'paid' !== $session['payment_status'] || $order !== $session['client_reference_id'] ) {
		return false;
	}
	$txn = is_string( $session['payment_intent'] ) ? $session['payment_intent'] : $session['id'];
	return cs_order_mark_paid( $order, 'stripe', $txn, (int) $session['amount_total'] );
}

/**
 * Stripe webhook event for a cart order (signature already verified in cs_stripe_webhook()).
 *
 * @param string $type    Event type.
 * @param string $order   Order reference.
 * @param array  $session Checkout Session from the event.
 */
function cs_order_stripe_event( $type, $order, $session ) {
	$ids = cs_order_booking_ids( $order );
	if ( ! $ids || ! isset( $session['id'] ) || get_post_meta( $ids[0], '_cs_pay_session', true ) !== $session['id'] ) {
		return;
	}
	switch ( $type ) {
		case 'checkout.session.completed':
		case 'checkout.session.async_payment_succeeded':
			cs_order_stripe_verify( $order ); // Re-fetch from the API rather than trusting the payload.
			break;
		case 'checkout.session.expired':
			if ( ! get_post_meta( $ids[0], '_cs_superseded', true ) ) {
				cs_order_cancel_unpaid( $order, 'Stripe checkout expired.', 'expired' );
			}
			break;
	}
}

/**
 * Capture an approved PayPal order for a cart order. If the hold ran out meanwhile, every
 * booking is re-checked first so money is never taken for a slot someone else now has.
 *
 * @param string $order Order reference.
 * @return true|WP_Error
 */
function cs_order_paypal_capture( $order ) {
	$ids = cs_order_booking_ids( $order );
	if ( ! $ids ) {
		return new WP_Error( 'payment_failed', '' );
	}
	if ( cs_order_all_paid( $ids ) ) {
		return true;
	}
	$pp_order = (string) get_post_meta( $ids[0], '_cs_pay_session', true );
	if ( ! $pp_order || get_post_meta( $ids[0], '_cs_superseded', true ) ) {
		return new WP_Error( 'payment_failed', '' );
	}

	$expired = false;
	foreach ( $ids as $id ) {
		$status = get_post_meta( $id, '_cs_status', true );
		if ( ! in_array( $status, array( 'awaiting_payment', 'cancelled' ), true ) ) {
			return new WP_Error( 'payment_failed', '' );
		}
		$expired = $expired || 'awaiting_payment' !== $status || (int) get_post_meta( $id, '_cs_hold_until', true ) < time();
	}
	if ( $expired ) {
		// These bookings no longer count: only revive them if every day still has room for all of them.
		$by_date = array();
		foreach ( $ids as $id ) {
			$b = cs_booking_data( $id );
			foreach ( $b['times'] as $time ) {
				$by_date[ $b['date'] ][] = array(
					'time'    => $time,
					'minutes' => $b['minutes'],
				);
			}
		}
		foreach ( $by_date as $date => $cars ) {
			if ( true !== cs_check_cars_availability( $date, $cars ) ) {
				return new WP_Error( 'payment_expired', '' );
			}
		}
		foreach ( $ids as $id ) {
			update_post_meta( $id, '_cs_status', 'awaiting_payment' );
			update_post_meta( $id, '_cs_hold_until', time() + 5 * MINUTE_IN_SECONDS );
		}
	}

	$result = cs_paypal_request( 'POST', '/v2/checkout/orders/' . rawurlencode( $pp_order ) . '/capture', new stdClass(), 'cs-capture-' . $pp_order );
	if ( is_wp_error( $result ) ) {
		// Already captured (e.g. page refreshed)? Look the order up instead.
		$result = cs_paypal_request( 'GET', '/v2/checkout/orders/' . rawurlencode( $pp_order ) );
		if ( is_wp_error( $result ) ) {
			return new WP_Error( 'payment_failed', '' );
		}
	}
	$capture = isset( $result['purchase_units'][0]['payments']['captures'][0] ) ? $result['purchase_units'][0]['payments']['captures'][0] : null;
	if ( 'COMPLETED' !== $result['status'] || ! $capture || 'COMPLETED' !== $capture['status'] || 'USD' !== $capture['amount']['currency_code'] ) {
		return new WP_Error( 'payment_failed', '' );
	}
	return cs_order_mark_paid( $order, 'paypal', $capture['id'], cs_cents( $capture['amount']['value'] ) ) ? true : new WP_Error( 'payment_failed', '' );
}

/**
 * Customer back from Stripe / PayPal / the test checkout for a cart order
 * (called by cs_handle_pay_return()). Shows the result on the Cart page.
 *
 * @param string $result stripe|paypal|cancel|test_checkout|test.
 * @param string $order  Order reference.
 * @param string $key    Return key from the URL.
 */
function cs_order_handle_return( $result, $order, $key ) {
	$ids    = cs_order_booking_ids( $order );
	$target = cs_cart_url();
	if ( ! $ids || ! hash_equals( (string) get_post_meta( $ids[0], '_cs_order_key', true ), (string) $key ) ) {
		wp_safe_redirect( add_query_arg( array( 'cart' => 'error', 'code' => 'payment_failed' ), $target ) );
		exit;
	}
	$success = array( 'cart' => 'success', 'order' => $order );
	$failed  = array( 'cart' => 'error', 'code' => 'payment_failed' );

	if ( 'cancel' === $result ) {
		cs_order_cancel_unpaid( $order, 'Customer cancelled the payment.' ); // The cart still has the bookings, so no email.
		$args = array( 'cart' => 'error', 'code' => 'payment_cancelled' );
	} elseif ( 'stripe' === $result ) {
		$args = cs_order_all_paid( $ids ) || cs_order_stripe_verify( $order ) ? $success : $failed;
	} elseif ( 'paypal' === $result ) {
		$done = cs_order_paypal_capture( $order );
		$args = is_wp_error( $done ) ? array( 'cart' => 'error', 'code' => $done->get_error_code() ) : $success;
	} elseif ( in_array( $result, array( 'test_checkout', 'test' ), true ) && cs_test_pay_enabled() && 'test' === get_post_meta( $ids[0], '_cs_pay_method', true ) ) {
		if ( cs_order_all_paid( $ids ) ) {
			$args = $success;
		} elseif ( cs_hold_expired( $ids[0] ) || 'awaiting_payment' !== get_post_meta( $ids[0], '_cs_status', true ) ) {
			cs_order_cancel_unpaid( $order, 'Payment time expired.' );
			$args = array( 'cart' => 'error', 'code' => 'payment_expired' );
		} elseif ( 'test_checkout' === $result ) {
			cs_render_test_checkout( cs_order_payable( $order ) );
			exit;
		} else {
			$pay  = cs_order_payable( $order );
			$args = cs_order_mark_paid( $order, 'test', 'TEST-' . $order, cs_cents( $pay['deposit'] ) ) ? $success : $failed;
		}
	} else {
		$args = $failed;
	}
	wp_safe_redirect( add_query_arg( $args, $target ) );
	exit;
}

/* ======================================================================
 * Emails
 * ==================================================================== */

/**
 * Plain-text summary of an order: totals, then every booking's details.
 *
 * @param array[] $bookings Bookings (cs_booking_data()).
 * @param string  $order    Order reference.
 * @return string
 */
function cs_order_details_text( array $bookings, $order ) {
	$total = 0;
	$paid  = 0;
	$due   = 0;
	foreach ( $bookings as $b ) {
		$total += $b['total'];
		$paid  += $b['paid'] ? $b['paid_amount'] : 0;
		$due   += $b['balance'];
	}
	$head = array(
		__( 'Order', 'credera' ) . ': ' . $order,
		__( 'Bookings', 'credera' ) . ': ' . count( $bookings ),
		__( 'Total', 'credera' ) . ': ' . cs_money( $total ),
	);
	if ( $paid > 0 ) {
		$head[] = __( 'Advance paid', 'credera' ) . ': ' . cs_money( $paid );
	}
	$head[] = __( 'Balance due at the station', 'credera' ) . ': ' . cs_money( $due );

	$blocks = array( implode( "\n", $head ) );
	foreach ( $bookings as $i => $b ) {
		/* translators: 1: booking number, 2: number of bookings. */
		$blocks[] = sprintf( __( '— Booking %1$d of %2$d —', 'credera' ), $i + 1, count( $bookings ) ) . "\n" . cs_booking_details_text( $b );
	}
	return implode( "\n\n", $blocks );
}

/**
 * Email the station and the customer about a paid cart order (one email each).
 *
 * @param string $order Order reference.
 */
function cs_send_order_emails( $order ) {
	$bookings = array_map( 'cs_booking_data', cs_order_booking_ids( $order ) );
	if ( ! $bookings ) {
		return;
	}
	$biz     = wp_strip_all_tags( (string) cs_opt( 'business_name' ) );
	$owner   = cs_opt( 'email' );
	$first   = $bookings[0];
	$details = cs_order_details_text( $bookings, $order );

	wp_mail(
		cs_admin_notify_email(),
		/* translators: 1: business name, 2: order reference, 3: number of bookings. */
		sprintf( __( '[%1$s] New order %2$s – %3$d bookings', 'credera' ), $biz, $order, count( $bookings ) ),
		__( 'A cart order was paid on the website:', 'credera' ) . "\n\n" . $details . "\n\n" . admin_url( 'edit.php?post_type=cs_booking' ),
		array( 'Reply-To: ' . $first['email'] )
	);

	wp_mail(
		$first['email'],
		/* translators: 1: business name, 2: order reference. */
		sprintf( __( 'Your %1$s bookings (%2$s)', 'credera' ), $biz, $order ),
		/* translators: %s: customer name. */
		sprintf( __( 'Hi %s,', 'credera' ), $first['name'] ) . "\n\n"
		. __( 'Thanks for booking with us! Here are your appointments:', 'credera' ) . "\n\n"
		. $details . "\n\n"
		. cs_cancel_links_text( $bookings ) . "\n"
		/* translators: %s: phone number. */
		. sprintf( __( 'Need to change your booking? Call us at %s.', 'credera' ), cs_opt( 'phone' ) ) . "\n"
		. cs_opt( 'address' ) . "\n\n" . $biz,
		array( 'Reply-To: ' . $owner )
	);
}

/**
 * Email the customer that their cart order was not completed (one email for all its bookings).
 *
 * @param string $order Order reference.
 * @param string $why   expired|cancelled.
 */
function cs_send_order_not_completed_email( $order, $why ) {
	$bookings = array_map( 'cs_booking_data', cs_order_booking_ids( $order ) );
	if ( ! $bookings || ! is_email( $bookings[0]['email'] ) ) {
		return;
	}
	$biz    = wp_strip_all_tags( (string) cs_opt( 'business_name' ) );
	$reason = 'expired' === $why
		/* translators: %d: minutes. */
		? sprintf( __( 'We did not receive your advance payment within %d minutes, so these bookings were not completed and their time slots have been released.', 'credera' ), CS_PAY_HOLD_MINUTES )
		: __( 'The advance payment was cancelled, so these bookings were not completed and their time slots have been released.', 'credera' );
	wp_mail(
		$bookings[0]['email'],
		/* translators: 1: business name, 2: order reference. */
		sprintf( __( 'Your %1$s order was not completed (%2$s)', 'credera' ), $biz, $order ),
		/* translators: %s: customer name. */
		sprintf( __( 'Hi %s,', 'credera' ), $bookings[0]['name'] ) . "\n\n"
		. $reason . "\n\n"
		. cs_order_details_text( $bookings, $order ) . "\n\n"
		. __( 'Your cart still has these bookings if you want to try again:', 'credera' ) . ' ' . cs_cart_url() . "\n"
		/* translators: %s: phone number. */
		. sprintf( __( 'Or call us at %s.', 'credera' ), cs_opt( 'phone' ) ) . "\n\n" . $biz,
		array( 'Reply-To: ' . cs_opt( 'email' ) )
	);
}
