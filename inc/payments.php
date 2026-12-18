<?php
/**
 * Advance (deposit) payments for bookings: Stripe Checkout (cards incl. Amex,
 * Apple Pay, Google Pay) and PayPal. Settings live under Bookings → Payments.
 *
 * Flow: the booking is saved as "awaiting payment" and holds its slots for
 * CS_PAY_HOLD_MINUTES. The customer pays on Stripe/PayPal and comes back; the
 * payment is verified server-side with the provider before the booking is
 * confirmed and emails are sent. Expired holds release their slots.
 *
 * API keys are NEVER stored in the database. They come only from the .env file outside
 * the web root (loaded by wp-config.php), which defines the constants
 * CS_STRIPE_SECRET_KEY, CS_STRIPE_WEBHOOK_SECRET, CS_PAYPAL_CLIENT_ID, CS_PAYPAL_SECRET.
 *
 * @package Credera
 */

defined( 'ABSPATH' ) || exit;

// How long an unpaid booking holds its slots. Stripe needs at least 30 minutes.
define( 'CS_PAY_HOLD_MINUTES', 35 );

/* ======================================================================
 * Settings
 * ==================================================================== */

/**
 * Payment settings merged with defaults and wp-config.php constants.
 *
 * @return array
 */
function cs_pay_settings() {
	$s = wp_parse_args( (array) get_option( 'cs_payments', array() ), array(
		'deposit'        => 5,
		'stripe_enabled' => false,
		'paypal_enabled' => false,
		'paypal_mode'    => 'sandbox',
		'test_enabled'   => true,
	) );
	// Secrets: only from .env constants; anything left in the database is ignored.
	foreach ( cs_pay_secret_constants() as $key => $const ) {
		$s[ $key ] = defined( $const ) ? (string) constant( $const ) : '';
	}
	return $s;
}

/**
 * Secret setting => .env constant.
 *
 * @return array
 */
function cs_pay_secret_constants() {
	return array(
		'stripe_secret'    => 'CS_STRIPE_SECRET_KEY',
		'stripe_webhook'   => 'CS_STRIPE_WEBHOOK_SECRET',
		'paypal_client_id' => 'CS_PAYPAL_CLIENT_ID',
		'paypal_secret'    => 'CS_PAYPAL_SECRET',
	);
}

/**
 * Advance payment per booked slot (car), in dollars.
 *
 * @return float
 */
function cs_deposit_per_slot() {
	return max( 0, round( (float) cs_pay_settings()['deposit'], 2 ) );
}

/**
 * Whether this is a local/development site, where the fake "test payment" may be offered.
 * Never true on a public domain unless WP_ENVIRONMENT_TYPE says local/development.
 *
 * @return bool
 */
function cs_is_local_site() {
	$host = wp_parse_url( home_url(), PHP_URL_HOST );
	return in_array( wp_get_environment_type(), array( 'local', 'development' ), true )
		|| in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true )
		|| ( is_string( $host ) && preg_match( '/\.(test|local|localhost)$/', $host ) );
}

/**
 * Whether the test payment method is available.
 *
 * @return bool
 */
function cs_test_pay_enabled() {
	return cs_is_local_site() && ! empty( cs_pay_settings()['test_enabled'] );
}

/**
 * Display name of a payment method.
 *
 * @param string $method stripe|paypal|test.
 * @return string
 */
function cs_pay_method_label( $method ) {
	$labels = array(
		'stripe' => 'Stripe',
		'paypal' => 'PayPal',
		'test'   => __( 'Test payment', 'credera' ),
	);
	return isset( $labels[ $method ] ) ? $labels[ $method ] : (string) $method;
}

/**
 * Payment methods that are switched on and have keys.
 *
 * @return array key => label
 */
function cs_pay_methods() {
	$s       = cs_pay_settings();
	$methods = array();
	if ( cs_deposit_per_slot() <= 0 ) {
		return $methods;
	}
	if ( $s['stripe_enabled'] && $s['stripe_secret'] ) {
		$methods['stripe'] = __( 'Card, Apple Pay or Google Pay', 'credera' );
	}
	if ( $s['paypal_enabled'] && $s['paypal_client_id'] && $s['paypal_secret'] ) {
		$methods['paypal'] = __( 'PayPal', 'credera' );
	}
	if ( cs_test_pay_enabled() ) {
		$methods['test'] = __( 'Test payment (localhost only)', 'credera' );
	}
	return $methods;
}

/**
 * Dollars to cents.
 *
 * @param float $amount Amount.
 * @return int
 */
function cs_cents( $amount ) {
	return (int) round( (float) $amount * 100 );
}

/* ======================================================================
 * Booking helpers
 * ==================================================================== */

/**
 * Booking post ID for a reference.
 *
 * @param string $ref Reference.
 * @return int
 */
function cs_find_booking_by_ref( $ref ) {
	$ids = get_posts( array(
		'post_type'        => 'cs_booking',
		'post_status'      => 'any',
		'numberposts'      => 1,
		'fields'           => 'ids',
		'suppress_filters' => true,
		'meta_key'         => '_cs_ref', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		'meta_value'       => $ref, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
	) );
	return $ids ? (int) $ids[0] : 0;
}

/**
 * Line item description, e.g. "Advance – Full Detail, Dec 12 (2 cars)".
 *
 * @param array $b Booking.
 * @return string
 */
function cs_pay_description( $b ) {
	if ( ! empty( $b['description'] ) ) {
		$text = (string) $b['description']; // Cart orders describe themselves (see cs_order_payable()).
	} else {
		$dt = cs_parse_date( $b['date'] );
		/* translators: 1: package, 2: date, 3: slot times with car counts. */
		$text = sprintf( __( 'Advance – %1$s, %2$s, %3$s', 'credera' ), $b['package_name'], $dt ? wp_date( 'M j, Y', $dt->getTimestamp() ) : $b['date'], cs_format_times( $b['times'] ) );
	}
	return mb_strlen( $text ) > 127 ? mb_substr( $text, 0, 126 ) . '…' : $text; // PayPal item names max out at 127 characters.
}

/**
 * Where the provider sends the customer back.
 *
 * @param array  $b      Booking.
 * @param string $result stripe|paypal|cancel.
 * @return string
 */
function cs_pay_return_url( $b, $result ) {
	return add_query_arg( array(
		'cs_return' => $result,
		'ref'       => $b['ref'],
		'k'         => $b['return_key'],
	), home_url( '/' ) );
}

/**
 * Mark a booking paid (idempotent), confirm it and send the emails once.
 *
 * @param int    $post_id Booking.
 * @param string $method  stripe|paypal.
 * @param string $txn     Provider transaction / session ID.
 * @param int    $cents   Amount received in cents.
 * @return bool
 */
function cs_mark_booking_paid( $post_id, $method, $txn, $cents ) {
	global $wpdb;
	$lock = 'cs_pay_' . $post_id;
	if ( ! (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $lock, 10 ) ) ) {
		return false;
	}
	try {
		if ( get_post_meta( $post_id, '_cs_paid', true ) ) {
			return true; // Already handled (return page and webhook can both arrive).
		}
		$expected = cs_cents( get_post_meta( $post_id, '_cs_deposit', true ) );
		if ( (int) $cents < $expected ) {
			update_post_meta( $post_id, '_cs_pay_note', sprintf( 'Amount mismatch: received %d cents, expected %d.', (int) $cents, $expected ) );
			return false;
		}
		update_post_meta( $post_id, '_cs_paid', 1 );
		update_post_meta( $post_id, '_cs_paid_amount', round( $cents / 100, 2 ) );
		update_post_meta( $post_id, '_cs_paid_at', time() );
		update_post_meta( $post_id, '_cs_pay_txn', sanitize_text_field( $txn ) );
		update_post_meta( $post_id, '_cs_pay_method', $method );
		update_post_meta( $post_id, '_cs_status', 'confirmed' );
		delete_post_meta( $post_id, '_cs_hold_until' );
	} finally {
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
	}
	cs_send_booking_emails( cs_booking_data( $post_id ) );
	return true;
}

/**
 * Release an unpaid booking's slots.
 *
 * @param int    $post_id Booking.
 * @param string $note    Reason (admin note).
 * @param string $why     expired|cancelled to email the customer; empty for no email.
 * @return bool Whether the booking was cancelled now.
 */
function cs_cancel_unpaid_booking( $post_id, $note, $why = '' ) {
	if ( 'awaiting_payment' === get_post_meta( $post_id, '_cs_status', true ) && ! get_post_meta( $post_id, '_cs_paid', true ) ) {
		update_post_meta( $post_id, '_cs_status', 'cancelled' );
		update_post_meta( $post_id, '_cs_pay_note', $note );
		if ( $why && ! get_post_meta( $post_id, '_cs_unpaid_emailed', true ) ) {
			update_post_meta( $post_id, '_cs_unpaid_emailed', 1 );
			cs_send_payment_not_completed_email( cs_booking_data( $post_id ), $why );
		}
		return true;
	}
	return false;
}

/**
 * Cancel every unpaid booking whose payment time ran out and tell the customer.
 * Runs on WP-Cron every 5 minutes (WP-Cron fires on page visits).
 */
function cs_expire_unpaid_bookings() {
	$ids = get_posts( array(
		'post_type'      => 'cs_booking',
		'post_status'    => 'any',
		'posts_per_page' => 50,
		'fields'         => 'ids',
		'no_found_rows'  => true,
		'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			array( 'key' => '_cs_status', 'value' => 'awaiting_payment' ),
			array( 'key' => '_cs_hold_until', 'value' => time(), 'compare' => '<', 'type' => 'NUMERIC' ),
		),
	) );
	foreach ( $ids as $post_id ) {
		cs_cancel_unpaid_booking( $post_id, 'Payment time expired.', 'expired' );
	}
}
add_action( 'cs_expire_unpaid_bookings', 'cs_expire_unpaid_bookings' );

/**
 * Add a 5-minute cron interval.
 *
 * @param array $schedules Schedules.
 * @return array
 */
function cs_cron_schedules( $schedules ) {
	$schedules['cs_five_minutes'] = array(
		'interval' => 5 * MINUTE_IN_SECONDS,
		'display'  => __( 'Every 5 minutes', 'credera' ),
	);
	return $schedules;
}
add_filter( 'cron_schedules', 'cs_cron_schedules' );

/**
 * Schedule the expiry sweep.
 */
function cs_schedule_expiry_sweep() {
	if ( ! wp_next_scheduled( 'cs_expire_unpaid_bookings' ) ) {
		wp_schedule_event( time() + MINUTE_IN_SECONDS, 'cs_five_minutes', 'cs_expire_unpaid_bookings' );
	}
}
add_action( 'init', 'cs_schedule_expiry_sweep' );

/**
 * Email the customer that their booking was not completed because the advance was not paid.
 *
 * @param array  $b   Booking.
 * @param string $why expired|cancelled.
 */
function cs_send_payment_not_completed_email( $b, $why ) {
	if ( empty( $b['email'] ) || ! is_email( $b['email'] ) ) {
		return;
	}
	$biz    = wp_strip_all_tags( (string) cs_opt( 'business_name' ) );
	$reason = 'expired' === $why
		/* translators: %d: minutes. */
		? sprintf( __( 'We did not receive your advance payment within %d minutes, so your booking has been cancelled and the time slot released.', 'credera' ), CS_PAY_HOLD_MINUTES )
		: __( 'The advance payment was cancelled, so your booking was not completed and the time slot has been released.', 'credera' );
	wp_mail(
		$b['email'],
		/* translators: 1: business name, 2: reference. */
		sprintf( __( 'Your %1$s booking was not completed (%2$s)', 'credera' ), $biz, $b['ref'] ),
		/* translators: %s: customer name. */
		sprintf( __( 'Hi %s,', 'credera' ), $b['name'] ) . "\n\n"
		. $reason . "\n\n"
		. __( 'Booking details:', 'credera' ) . "\n\n"
		. cs_booking_details_text( $b ) . "\n\n"
		. __( 'You can book again any time on our website:', 'credera' ) . ' ' . home_url( '/#book' ) . "\n"
		/* translators: %s: phone number. */
		. sprintf( __( 'Or call us at %s.', 'credera' ), cs_opt( 'phone' ) ) . "\n\n" . $biz,
		array( 'Reply-To: ' . cs_opt( 'email' ) )
	);
}

/**
 * Start payment for a freshly saved booking.
 *
 * @param array $b Booking (from cs_booking_data()).
 * @return string|WP_Error Checkout URL.
 */
function cs_start_payment( $b ) {
	if ( 'stripe' === $b['pay_method'] ) {
		return cs_stripe_create_session( $b );
	}
	if ( 'paypal' === $b['pay_method'] ) {
		return cs_paypal_create_order( $b );
	}
	if ( 'test' === $b['pay_method'] && cs_test_pay_enabled() ) {
		return cs_pay_return_url( $b, 'test_checkout' );
	}
	return new WP_Error( 'pay_method', __( 'Please choose a payment method.', 'credera' ) );
}

/**
 * Let wp_safe_redirect() send customers to the payment pages.
 *
 * @param array $hosts Hosts.
 * @return array
 */
function cs_pay_redirect_hosts( $hosts ) {
	return array_merge( $hosts, array( 'checkout.stripe.com', 'www.paypal.com', 'www.sandbox.paypal.com' ) );
}
add_filter( 'allowed_redirect_hosts', 'cs_pay_redirect_hosts' );

/* ======================================================================
 * Stripe Checkout
 * ==================================================================== */

/**
 * Call the Stripe API.
 *
 * @param string     $method GET|POST.
 * @param string     $path   e.g. checkout/sessions.
 * @param array|null $body   Form fields.
 * @param string     $idem   Idempotency key.
 * @return array|WP_Error
 */
function cs_stripe_request( $method, $path, $body = null, $idem = '' ) {
	$headers = array( 'Authorization' => 'Bearer ' . cs_pay_settings()['stripe_secret'] );
	if ( $idem ) {
		$headers['Idempotency-Key'] = $idem;
	}
	$res = wp_remote_request( 'https://api.stripe.com/v1/' . $path, array(
		'method'  => $method,
		'headers' => $headers,
		'body'    => $body,
		'timeout' => 20,
	) );
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$data = json_decode( wp_remote_retrieve_body( $res ), true );
	$code = wp_remote_retrieve_response_code( $res );
	if ( $code >= 300 || ! is_array( $data ) ) {
		$msg = isset( $data['error']['message'] ) ? $data['error']['message'] : 'HTTP ' . $code;
		return new WP_Error( 'stripe', $msg );
	}
	return $data;
}

/**
 * Create a Checkout Session for the advance.
 *
 * @param array $b Booking.
 * @return string|WP_Error
 */
function cs_stripe_create_session( $b ) {
	$session = cs_stripe_request( 'POST', 'checkout/sessions', array(
		'mode'                => 'payment',
		'client_reference_id' => $b['ref'],
		'customer_email'      => $b['email'],
		'success_url'         => cs_pay_return_url( $b, 'stripe' ),
		'cancel_url'          => cs_pay_return_url( $b, 'cancel' ),
		'expires_at'          => time() + 31 * MINUTE_IN_SECONDS,
		'metadata'            => array( 'booking_ref' => $b['ref'] ),
		'payment_intent_data' => array(
			'description' => cs_pay_description( $b ),
			'metadata'    => array( 'booking_ref' => $b['ref'] ),
		),
		'line_items'          => array(
			array(
				'quantity'   => count( $b['times'] ),
				'price_data' => array(
					'currency'     => 'usd',
					'unit_amount'  => cs_cents( cs_deposit_per_slot() ),
					'product_data' => array( 'name' => cs_pay_description( $b ) ),
				),
			),
		),
	), 'cs-session-' . $b['ref'] );
	if ( is_wp_error( $session ) ) {
		return $session;
	}
	update_post_meta( $b['id'], '_cs_pay_session', sanitize_text_field( $session['id'] ) );
	return $session['url'];
}

/**
 * Confirm a booking from its stored Checkout Session.
 *
 * @param int $post_id Booking.
 * @return bool Paid.
 */
function cs_stripe_verify( $post_id ) {
	$id = (string) get_post_meta( $post_id, '_cs_pay_session', true );
	if ( ! $id ) {
		return false;
	}
	$session = cs_stripe_request( 'GET', 'checkout/sessions/' . rawurlencode( $id ) );
	if ( is_wp_error( $session ) || 'paid' !== $session['payment_status'] || get_post_meta( $post_id, '_cs_ref', true ) !== $session['client_reference_id'] ) {
		return false;
	}
	$txn = is_string( $session['payment_intent'] ) ? $session['payment_intent'] : $session['id'];
	return cs_mark_booking_paid( $post_id, 'stripe', $txn, (int) $session['amount_total'] );
}

/**
 * Stripe webhook: confirms payments even if the customer never returns to the site.
 * Events: checkout.session.completed, checkout.session.async_payment_succeeded, checkout.session.expired.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function cs_stripe_webhook( WP_REST_Request $request ) {
	$secret  = cs_pay_settings()['stripe_webhook'];
	$payload = $request->get_body();
	$sig     = (string) $request->get_header( 'stripe_signature' );
	$parts   = array();
	foreach ( explode( ',', $sig ) as $item ) {
		$kv = explode( '=', trim( $item ), 2 );
		if ( 2 === count( $kv ) ) {
			$parts[ $kv[0] ][] = $kv[1];
		}
	}
	$ts    = isset( $parts['t'][0] ) ? (int) $parts['t'][0] : 0;
	$valid = false;
	if ( $secret && $ts && abs( time() - $ts ) < 300 && ! empty( $parts['v1'] ) ) {
		$expected = hash_hmac( 'sha256', $ts . '.' . $payload, $secret );
		foreach ( $parts['v1'] as $v1 ) {
			$valid = $valid || hash_equals( $expected, $v1 );
		}
	}
	if ( ! $valid ) {
		return new WP_REST_Response( array( 'error' => 'invalid signature' ), 400 );
	}

	$event   = json_decode( $payload, true );
	$session = isset( $event['data']['object'] ) ? $event['data']['object'] : array();
	$ref     = isset( $session['client_reference_id'] ) ? sanitize_text_field( $session['client_reference_id'] ) : '';
	if ( cs_is_order_ref( $ref ) ) {
		cs_order_stripe_event( isset( $event['type'] ) ? (string) $event['type'] : '', $ref, $session );
		return new WP_REST_Response( array( 'received' => true ), 200 );
	}
	$post_id = $ref ? cs_find_booking_by_ref( $ref ) : 0;
	if ( $post_id && isset( $session['id'] ) && get_post_meta( $post_id, '_cs_pay_session', true ) === $session['id'] ) {
		switch ( $event['type'] ) {
			case 'checkout.session.completed':
			case 'checkout.session.async_payment_succeeded':
				cs_stripe_verify( $post_id ); // Re-fetch from the API rather than trusting the payload.
				break;
			case 'checkout.session.expired':
				cs_cancel_unpaid_booking( $post_id, 'Stripe checkout expired.', 'expired' );
				break;
		}
	}
	return new WP_REST_Response( array( 'received' => true ), 200 );
}

/**
 * Register the webhook route: /wp-json/credera/v1/stripe-webhook
 */
function cs_register_pay_routes() {
	register_rest_route( 'credera/v1', '/stripe-webhook', array(
		'methods'             => 'POST',
		'callback'            => 'cs_stripe_webhook',
		'permission_callback' => '__return_true', // Authenticated by the Stripe signature.
	) );
}
add_action( 'rest_api_init', 'cs_register_pay_routes' );

/* ======================================================================
 * PayPal (Orders v2)
 * ==================================================================== */

/**
 * PayPal API base URL.
 *
 * @return string
 */
function cs_paypal_base() {
	return 'live' === cs_pay_settings()['paypal_mode'] ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com';
}

/**
 * Call the PayPal API with a cached OAuth token.
 *
 * @param string     $method GET|POST.
 * @param string     $path   e.g. /v2/checkout/orders.
 * @param array|null $body   JSON body.
 * @param string     $idem   PayPal-Request-Id.
 * @return array|WP_Error
 */
function cs_paypal_request( $method, $path, $body = null, $idem = '' ) {
	$s         = cs_pay_settings();
	$cache_key = 'cs_pp_token_' . md5( $s['paypal_mode'] . $s['paypal_client_id'] );
	$token     = get_transient( $cache_key );
	if ( ! $token ) {
		$res = wp_remote_post( cs_paypal_base() . '/v1/oauth2/token', array(
			'headers' => array( 'Authorization' => 'Basic ' . base64_encode( $s['paypal_client_id'] . ':' . $s['paypal_secret'] ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
			'body'    => array( 'grant_type' => 'client_credentials' ),
			'timeout' => 20,
		) );
		$data = is_wp_error( $res ) ? null : json_decode( wp_remote_retrieve_body( $res ), true );
		if ( empty( $data['access_token'] ) ) {
			return new WP_Error( 'paypal', 'PayPal authentication failed. Check the client ID, secret and mode.' );
		}
		$token = $data['access_token'];
		set_transient( $cache_key, $token, max( 60, (int) $data['expires_in'] - 120 ) );
	}
	$headers = array(
		'Authorization' => 'Bearer ' . $token,
		'Content-Type'  => 'application/json',
		'Prefer'        => 'return=representation',
	);
	if ( $idem ) {
		$headers['PayPal-Request-Id'] = $idem;
	}
	$res = wp_remote_request( cs_paypal_base() . $path, array(
		'method'  => $method,
		'headers' => $headers,
		'body'    => null === $body ? null : wp_json_encode( $body ),
		'timeout' => 20,
	) );
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$data = json_decode( wp_remote_retrieve_body( $res ), true );
	$code = wp_remote_retrieve_response_code( $res );
	if ( 401 === $code ) {
		delete_transient( $cache_key );
	}
	if ( $code >= 300 || ! is_array( $data ) ) {
		return new WP_Error( 'paypal', isset( $data['message'] ) ? $data['message'] : 'HTTP ' . $code );
	}
	return $data;
}

/**
 * Create a PayPal order for the advance.
 *
 * @param array $b Booking.
 * @return string|WP_Error Approval URL.
 */
function cs_paypal_create_order( $b ) {
	$order = cs_paypal_request( 'POST', '/v2/checkout/orders', array(
		'intent'         => 'CAPTURE',
		'purchase_units' => array(
			array(
				'reference_id' => $b['ref'],
				'custom_id'    => $b['ref'],
				'description'  => mb_substr( cs_pay_description( $b ), 0, 127 ),
				'amount'       => array(
					'currency_code' => 'USD',
					'value'         => number_format( $b['deposit'], 2, '.', '' ),
				),
			),
		),
		'payment_source' => array(
			'paypal' => array(
				'experience_context' => array(
					'brand_name'          => mb_substr( wp_strip_all_tags( (string) cs_opt( 'business_name' ) ), 0, 127 ),
					'shipping_preference' => 'NO_SHIPPING',
					'user_action'         => 'PAY_NOW',
					'return_url'          => cs_pay_return_url( $b, 'paypal' ),
					'cancel_url'          => cs_pay_return_url( $b, 'cancel' ),
				),
			),
		),
	), 'cs-order-' . $b['ref'] );
	if ( is_wp_error( $order ) ) {
		return $order;
	}
	update_post_meta( $b['id'], '_cs_pay_session', sanitize_text_field( $order['id'] ) );
	foreach ( (array) $order['links'] as $link ) {
		if ( in_array( $link['rel'], array( 'payer-action', 'approve' ), true ) ) {
			return $link['href'];
		}
	}
	return new WP_Error( 'paypal', 'PayPal did not return an approval link.' );
}

/**
 * Capture an approved PayPal order. If the hold ran out meanwhile, the slots are
 * re-checked first so money is never taken for a slot someone else now has.
 *
 * @param int $post_id Booking.
 * @return true|WP_Error
 */
function cs_paypal_capture( $post_id ) {
	if ( get_post_meta( $post_id, '_cs_paid', true ) ) {
		return true;
	}
	$order_id = (string) get_post_meta( $post_id, '_cs_pay_session', true );
	if ( ! $order_id ) {
		return new WP_Error( 'payment_failed', '' );
	}

	$status = get_post_meta( $post_id, '_cs_status', true );
	if ( 'awaiting_payment' !== $status || (int) get_post_meta( $post_id, '_cs_hold_until', true ) < time() ) {
		if ( ! in_array( $status, array( 'awaiting_payment', 'cancelled' ), true ) ) {
			return new WP_Error( 'payment_failed', '' );
		}
		// Hold expired (this booking no longer counts): only revive it if every slot is still free.
		$b = cs_booking_data( $post_id );
		if ( true !== cs_check_availability( $b['date'], $b['times'], $b['minutes'] ) ) {
			return new WP_Error( 'payment_expired', '' );
		}
		update_post_meta( $post_id, '_cs_status', 'awaiting_payment' );
		update_post_meta( $post_id, '_cs_hold_until', time() + 5 * MINUTE_IN_SECONDS );
	}

	$order = cs_paypal_request( 'POST', '/v2/checkout/orders/' . rawurlencode( $order_id ) . '/capture', new stdClass(), 'cs-capture-' . $order_id );
	if ( is_wp_error( $order ) ) {
		// Already captured (e.g. page refreshed)? Look the order up instead.
		$order = cs_paypal_request( 'GET', '/v2/checkout/orders/' . rawurlencode( $order_id ) );
		if ( is_wp_error( $order ) ) {
			return new WP_Error( 'payment_failed', '' );
		}
	}
	$capture = isset( $order['purchase_units'][0]['payments']['captures'][0] ) ? $order['purchase_units'][0]['payments']['captures'][0] : null;
	if ( 'COMPLETED' !== $order['status'] || ! $capture || 'COMPLETED' !== $capture['status'] || 'USD' !== $capture['amount']['currency_code'] ) {
		return new WP_Error( 'payment_failed', '' );
	}
	return cs_mark_booking_paid( $post_id, 'paypal', $capture['id'], cs_cents( $capture['amount']['value'] ) ) ? true : new WP_Error( 'payment_failed', '' );
}

/* ======================================================================
 * Customer returns from Stripe / PayPal
 * ==================================================================== */

/**
 * Handle ?cs_return=stripe|paypal|cancel&ref=…&k=… and show the result in the booking section.
 */
function cs_handle_pay_return() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- authenticated by the per-booking return key.
	if ( empty( $_GET['cs_return'] ) || empty( $_GET['ref'] ) || empty( $_GET['k'] ) ) {
		return;
	}
	$result = sanitize_key( wp_unslash( $_GET['cs_return'] ) );
	$ref    = strtoupper( sanitize_text_field( wp_unslash( $_GET['ref'] ) ) );
	$key    = sanitize_text_field( wp_unslash( $_GET['k'] ) );
	// phpcs:enable

	if ( cs_is_order_ref( $ref ) ) {
		cs_order_handle_return( $result, $ref, $key ); // Cart checkout: several bookings, one payment. Redirects.
		exit;
	}

	$post_id = cs_find_booking_by_ref( $ref );
	$target  = home_url( '/' );
	if ( ! $post_id || ! hash_equals( (string) get_post_meta( $post_id, '_cs_return_key', true ), $key ) ) {
		wp_safe_redirect( add_query_arg( array( 'booking' => 'error', 'code' => 'payment_failed' ), $target ) . '#book' );
		exit;
	}

	if ( 'cancel' === $result ) {
		cs_cancel_unpaid_booking( $post_id, 'Customer cancelled the payment.', 'cancelled' );
		$args = array( 'booking' => 'error', 'code' => 'payment_cancelled' );
	} elseif ( 'stripe' === $result ) {
		$paid = get_post_meta( $post_id, '_cs_paid', true ) || cs_stripe_verify( $post_id );
		$args = $paid ? array( 'booking' => 'success', 'ref' => $ref ) : array( 'booking' => 'error', 'code' => 'payment_failed' );
	} elseif ( 'paypal' === $result ) {
		$done = cs_paypal_capture( $post_id );
		$args = is_wp_error( $done ) ? array( 'booking' => 'error', 'code' => $done->get_error_code() ) : array( 'booking' => 'success', 'ref' => $ref );
	} elseif ( in_array( $result, array( 'test_checkout', 'test' ), true ) && cs_test_pay_enabled() && 'test' === get_post_meta( $post_id, '_cs_pay_method', true ) ) {
		$paid_already = (bool) get_post_meta( $post_id, '_cs_paid', true );
		if ( $paid_already ) {
			$args = array( 'booking' => 'success', 'ref' => $ref );
		} elseif ( cs_hold_expired( $post_id ) || 'awaiting_payment' !== get_post_meta( $post_id, '_cs_status', true ) ) {
			cs_cancel_unpaid_booking( $post_id, 'Payment time expired.', 'expired' );
			$args = array( 'booking' => 'error', 'code' => 'payment_failed' );
		} elseif ( 'test_checkout' === $result ) {
			cs_render_test_checkout( cs_booking_data( $post_id ) );
			exit;
		} else {
			$paid = cs_mark_booking_paid( $post_id, 'test', 'TEST-' . $ref, cs_cents( get_post_meta( $post_id, '_cs_deposit', true ) ) );
			$args = $paid ? array( 'booking' => 'success', 'ref' => $ref ) : array( 'booking' => 'error', 'code' => 'payment_failed' );
		}
	} else {
		$args = array( 'booking' => 'error', 'code' => 'payment_failed' );
	}
	wp_safe_redirect( add_query_arg( $args, $target ) . '#book' );
	exit;
}
add_action( 'template_redirect', 'cs_handle_pay_return', 2 );

/**
 * Fake checkout page for the localhost-only test payment. No money moves.
 *
 * @param array $b Booking.
 */
function cs_render_test_checkout( $b ) {
	nocache_headers();
	header( 'Content-Type: text/html; charset=utf-8' );
	$pay    = cs_pay_return_url( $b, 'test' );
	$cancel = cs_pay_return_url( $b, 'cancel' );
	?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex">
	<title><?php esc_html_e( 'Test payment', 'credera' ); ?></title>
	<style>
		body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #f1f4f8; font: 16px/1.5 system-ui, sans-serif; color: #1b2433; }
		.box { width: min(420px, 92vw); background: #fff; border-radius: 12px; padding: 28px; box-shadow: 0 10px 30px rgba(20, 30, 50, .12); }
		.tag { display: inline-block; background: #fff3cd; color: #7a5b00; border-radius: 6px; padding: 2px 10px; font-size: 13px; font-weight: 600; }
		h1 { font-size: 22px; margin: 14px 0 4px; }
		.amount { font-size: 34px; font-weight: 700; margin: 12px 0; }
		.muted { color: #5c6878; font-size: 14px; margin: 4px 0; }
		.btn { display: block; text-align: center; text-decoration: none; padding: 12px; border-radius: 8px; font-weight: 600; margin-top: 12px; }
		.btn--pay { background: #1f6feb; color: #fff; }
		.btn--cancel { background: #eef1f5; color: #1b2433; }
	</style>
</head>
<body>
	<main class="box">
		<span class="tag"><?php esc_html_e( 'TEST MODE · no real money', 'credera' ); ?></span>
		<h1><?php esc_html_e( 'Pay booking advance', 'credera' ); ?></h1>
		<p class="muted"><?php echo esc_html( cs_pay_description( $b ) ); ?></p>
		<?php /* translators: %s: booking reference. */ ?>
		<p class="muted"><?php echo esc_html( sprintf( __( 'Reference: %s', 'credera' ), $b['ref'] ) ); ?></p>
		<div class="amount"><?php echo esc_html( cs_money( $b['deposit'] ) ); ?></div>
		<a class="btn btn--pay" href="<?php echo esc_url( $pay ); ?>"><?php esc_html_e( 'Simulate successful payment', 'credera' ); ?></a>
		<a class="btn btn--cancel" href="<?php echo esc_url( $cancel ); ?>"><?php esc_html_e( 'Cancel payment', 'credera' ); ?></a>
	</main>
</body>
</html>
	<?php
}

/* ======================================================================
 * Settings screen: Bookings → Payments
 * ==================================================================== */

/**
 * Add the submenu.
 */
function cs_pay_admin_menu() {
	add_submenu_page( 'edit.php?post_type=cs_booking', __( 'Payments', 'credera' ), __( 'Payments', 'credera' ), 'manage_options', 'cs-payments', 'cs_render_pay_settings' );
}
add_action( 'admin_menu', 'cs_pay_admin_menu' );

/**
 * Save settings. Only non-secret options are stored; API keys live in .env.
 */
function cs_save_pay_settings() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'credera' ), 403 );
	}
	check_admin_referer( 'cs_pay_settings' );
	$in  = wp_unslash( $_POST );
	$old = (array) get_option( 'cs_payments', array() );
	$new = array(
		'deposit'        => min( 1000, max( 0, round( (float) ( isset( $in['deposit'] ) && is_scalar( $in['deposit'] ) ? $in['deposit'] : 5 ), 2 ) ) ),
		'stripe_enabled' => ! empty( $in['stripe_enabled'] ),
		'paypal_enabled' => ! empty( $in['paypal_enabled'] ),
		'paypal_mode'    => ( isset( $in['paypal_mode'] ) && 'live' === $in['paypal_mode'] ) ? 'live' : 'sandbox',
		'test_enabled'   => cs_is_local_site() ? ! empty( $in['test_enabled'] ) : ! empty( $old['test_enabled'] ),
	);
	update_option( 'cs_payments', $new, false ); // Also drops any secret saved by older theme versions.
	wp_safe_redirect( admin_url( 'edit.php?post_type=cs_booking&page=cs-payments&updated=1' ) );
	exit;
}
add_action( 'admin_post_cs_save_pay_settings', 'cs_save_pay_settings' );

/**
 * Settings page.
 */
function cs_render_pay_settings() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$s       = cs_pay_settings();
	// Keys are never shown or edited here: they live in the .env file outside the web root.
	$secret  = function ( $key, $const ) use ( $s ) {
		if ( '' !== $s[ $key ] ) {
			/* translators: %s: .env key name. */
			printf( '<p><span style="color:#008a20">&#10003;</span> <em>%s</em></p>', esc_html( sprintf( __( 'Set in .env (%s).', 'credera' ), $const ) ) );
			return;
		}
		/* translators: %s: .env key name. */
		printf( '<p><span style="color:#b32d2e">&#10007;</span> <em>%s</em></p>', esc_html( sprintf( __( 'Not set. Add %s to the .env file on the server.', 'credera' ), $const ) ) );
	};
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Booking Payments', 'credera' ); ?></h1>
		<?php if ( isset( $_GET['updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'credera' ); ?></p></div>
		<?php endif; ?>
		<p><?php esc_html_e( 'Customers pay this advance for every slot (car) they book. The rest is paid at the station. If no payment method is switched on, online booking is closed.', 'credera' ); ?></p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="cs_save_pay_settings">
			<?php wp_nonce_field( 'cs_pay_settings' ); ?>
			<table class="form-table" role="presentation">
				<tr><th><label for="deposit"><?php esc_html_e( 'Advance per slot (USD)', 'credera' ); ?></label></th>
					<td><input type="number" step="0.01" min="0" max="1000" id="deposit" name="deposit" value="<?php echo esc_attr( $s['deposit'] ); ?>" class="small-text"></td></tr>
			</table>

			<h2><?php esc_html_e( 'Stripe — cards (Visa, Mastercard, American Express), Apple Pay, Google Pay', 'credera' ); ?></h2>
			<p><?php esc_html_e( 'Apple Pay and Google Pay appear automatically on supported devices once they are turned on in Stripe Dashboard → Settings → Payment methods.', 'credera' ); ?></p>
			<table class="form-table" role="presentation">
				<tr><th><?php esc_html_e( 'Enable', 'credera' ); ?></th>
					<td><label><input type="checkbox" name="stripe_enabled" value="1" <?php checked( $s['stripe_enabled'] ); ?>> <?php esc_html_e( 'Accept payments with Stripe', 'credera' ); ?></label></td></tr>
				<tr><th><label for="stripe_secret"><?php esc_html_e( 'Secret key', 'credera' ); ?></label></th>
					<td><?php $secret( 'stripe_secret', 'CS_STRIPE_SECRET_KEY' ); ?><p class="description"><?php esc_html_e( 'Starts with sk_test_ (testing) or sk_live_. Stripe Dashboard → Developers → API keys.', 'credera' ); ?></p></td></tr>
				<tr><th><label for="stripe_webhook"><?php esc_html_e( 'Webhook signing secret', 'credera' ); ?></label></th>
					<td><?php $secret( 'stripe_webhook', 'CS_STRIPE_WEBHOOK_SECRET' ); ?>
						<p class="description"><?php esc_html_e( 'Recommended. Add an endpoint in Stripe → Developers → Webhooks with this URL and the events checkout.session.completed, checkout.session.async_payment_succeeded and checkout.session.expired, then paste its whsec_ secret here:', 'credera' ); ?><br><code><?php echo esc_html( rest_url( 'credera/v1/stripe-webhook' ) ); ?></code></p></td></tr>
			</table>

			<h2><?php esc_html_e( 'PayPal', 'credera' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr><th><?php esc_html_e( 'Enable', 'credera' ); ?></th>
					<td><label><input type="checkbox" name="paypal_enabled" value="1" <?php checked( $s['paypal_enabled'] ); ?>> <?php esc_html_e( 'Accept payments with PayPal', 'credera' ); ?></label></td></tr>
				<tr><th><label for="paypal_mode"><?php esc_html_e( 'Mode', 'credera' ); ?></label></th>
					<td><select id="paypal_mode" name="paypal_mode">
						<option value="sandbox" <?php selected( $s['paypal_mode'], 'sandbox' ); ?>><?php esc_html_e( 'Sandbox (testing)', 'credera' ); ?></option>
						<option value="live" <?php selected( $s['paypal_mode'], 'live' ); ?>><?php esc_html_e( 'Live', 'credera' ); ?></option>
					</select></td></tr>
				<tr><th><label for="paypal_client_id"><?php esc_html_e( 'Client ID', 'credera' ); ?></label></th>
					<td><?php $secret( 'paypal_client_id', 'CS_PAYPAL_CLIENT_ID' ); ?>
						<p class="description"><?php esc_html_e( 'developer.paypal.com → Apps & Credentials (use the app for the selected mode).', 'credera' ); ?></p></td></tr>
				<tr><th><label for="paypal_secret"><?php esc_html_e( 'Secret', 'credera' ); ?></label></th>
					<td><?php $secret( 'paypal_secret', 'CS_PAYPAL_SECRET' ); ?></td></tr>
			</table>
			<?php if ( cs_is_local_site() ) : ?>
			<h2><?php esc_html_e( 'Test payment (localhost only)', 'credera' ); ?></h2>
			<p><?php esc_html_e( 'Shows a fake checkout page so you can try the whole booking flow without Stripe or PayPal. No money moves. It is never offered on a live domain.', 'credera' ); ?></p>
			<table class="form-table" role="presentation">
				<tr><th><?php esc_html_e( 'Enable', 'credera' ); ?></th>
					<td><label><input type="checkbox" name="test_enabled" value="1" <?php checked( ! empty( $s['test_enabled'] ) ); ?>> <?php esc_html_e( 'Offer "Test payment" on the booking form', 'credera' ); ?></label></td></tr>
			</table>
			<?php endif; ?>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}

/**
 * Remind admins on booking screens when no online payment is set up.
 */
function cs_pay_admin_notice() {
	$screen = get_current_screen();
	if ( ! $screen || 'cs_booking' !== $screen->post_type || 'cs_booking_page_cs-payments' === $screen->id || cs_pay_methods() || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	printf(
		'<div class="notice notice-warning"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
		esc_html__( 'Online booking is closed: customers must pay an advance, but no payment method is set up.', 'credera' ),
		esc_url( admin_url( 'edit.php?post_type=cs_booking&page=cs-payments' ) ),
		esc_html__( 'Set up Stripe or PayPal', 'credera' )
	);
}
add_action( 'admin_notices', 'cs_pay_admin_notice' );
