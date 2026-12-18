<?php
/**
 * Booking cart (no WooCommerce): customers collect several bookings — each a package,
 * vehicle type, date and cars per time slot — then pay one advance for all of them.
 *
 * Storage: the {prefix}cs_cart_items table. A cart belongs to a visitor through a random
 * HttpOnly cookie; only its SHA-256 hash is stored. Cart items do not hold slots: they are
 * re-checked when added, edited, shown and at checkout (see inc/orders.php).
 *
 * CRUD: add (booking form "Add to Cart"), read (Cart page + header badge), update (edit an
 * item on the Cart page), delete (remove an item / empty the cart). Admins can view and
 * delete carts under Bookings → Carts.
 *
 * @package Credera
 */

defined( 'ABSPATH' ) || exit;

const CS_CART_DB_VERSION = 1;
const CS_CART_COOKIE     = 'cs_cart';
const CS_CART_DAYS       = 14; // Untouched carts are deleted after this many days.
const CS_CART_MAX_ITEMS  = 10;
const CS_CART_MAX_CARS   = 20;

/* ======================================================================
 * Table
 * ==================================================================== */

/**
 * Cart items table name.
 *
 * @return string
 */
function cs_cart_table() {
	global $wpdb;
	return $wpdb->prefix . 'cs_cart_items';
}

/**
 * Create or upgrade the table when the schema version changes.
 */
function cs_cart_install() {
	if ( CS_CART_DB_VERSION === (int) get_option( 'cs_cart_db_version' ) ) {
		return;
	}
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$table   = cs_cart_table();
	$charset = $wpdb->get_charset_collate();
	dbDelta( "CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  cart_key char(64) NOT NULL,
  package_id bigint(20) unsigned NOT NULL,
  vehicle_type varchar(32) NOT NULL,
  wash_date date NOT NULL,
  times text NOT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY cart_key (cart_key),
  KEY updated_at (updated_at)
) {$charset};" );
	update_option( 'cs_cart_db_version', CS_CART_DB_VERSION );
}
add_action( 'init', 'cs_cart_install', 1 );

/* ======================================================================
 * Visitor's cart (cookie)
 * ==================================================================== */

/**
 * The visitor's cart token from the cookie, optionally creating one.
 *
 * @param bool $create Create (and send) a token if there is none.
 * @return string 32 characters, or '' when there is no cart.
 */
function cs_cart_token( $create = false ) {
	static $token = null;
	static $sent  = false;
	if ( null === $token ) {
		$raw   = isset( $_COOKIE[ CS_CART_COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ CS_CART_COOKIE ] ) ) : '';
		$token = preg_match( '/^[A-Za-z0-9]{32}$/', $raw ) ? $raw : '';
	}
	if ( '' === $token && $create ) {
		$token = wp_generate_password( 32, false, false );
	}
	if ( $create && ! $sent ) {
		cs_cart_send_cookie( $token ); // New cart, or keep an active one alive.
		$sent = true;
	}
	return $token;
}

/**
 * Send the cart cookie (HttpOnly, SameSite=Lax, Secure on HTTPS).
 *
 * @param string $token Token ('' deletes the cookie).
 */
function cs_cart_send_cookie( $token ) {
	if ( headers_sent() ) {
		return;
	}
	setcookie( CS_CART_COOKIE, $token, array(
		'expires'  => $token ? time() + CS_CART_DAYS * DAY_IN_SECONDS : time() - YEAR_IN_SECONDS,
		'path'     => COOKIEPATH ? COOKIEPATH : '/',
		'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
		'secure'   => is_ssl(),
		'httponly' => true,
		'samesite' => 'Lax',
	) );
}

/**
 * The key stored in the database for the visitor's cart (hash of the cookie token).
 *
 * @param bool $create Create a cart if there is none.
 * @return string 64 hex characters, or ''.
 */
function cs_cart_key( $create = false ) {
	$token = cs_cart_token( $create );
	return $token ? hash( 'sha256', $token ) : '';
}

/* ======================================================================
 * CRUD
 * ==================================================================== */

/**
 * Normalise a database row.
 *
 * @param object $row Row.
 * @return array
 */
function cs_cart_row( $row ) {
	$times = json_decode( (string) $row->times, true );
	$times = is_array( $times ) ? array_values( array_filter( $times, 'is_string' ) ) : array();
	return array(
		'id'           => (int) $row->id,
		'package_id'   => (int) $row->package_id,
		'vehicle_type' => (string) $row->vehicle_type,
		'date'         => (string) $row->wash_date,
		'times'        => $times,
		'updated'      => (string) $row->updated_at,
	);
}

/**
 * Items in a cart, by date then when they were added.
 *
 * @param string|null $key Cart key (default: the visitor's).
 * @return array[]
 */
function cs_cart_items( $key = null ) {
	global $wpdb;
	$key = null === $key ? cs_cart_key() : (string) $key;
	if ( '' === $key ) {
		return array();
	}
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . cs_cart_table() . ' WHERE cart_key = %s ORDER BY wash_date ASC, id ASC', $key ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
	return array_map( 'cs_cart_row', (array) $rows );
}

/**
 * One item of a cart (only if it belongs to that cart).
 *
 * @param int    $id  Item ID.
 * @param string $key Cart key.
 * @return array|null
 */
function cs_cart_get_item( $id, $key ) {
	global $wpdb;
	if ( ! $id || '' === $key ) {
		return null;
	}
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . cs_cart_table() . ' WHERE id = %d AND cart_key = %s', $id, $key ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
	return $row ? cs_cart_row( $row ) : null;
}

/**
 * Number of bookings in the visitor's cart.
 *
 * @return int
 */
function cs_cart_count() {
	global $wpdb;
	$key = cs_cart_key();
	if ( '' === $key ) {
		return 0;
	}
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . cs_cart_table() . ' WHERE cart_key = %s', $key ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
}

/**
 * Columns for an insert/update.
 *
 * @param array $item Validated item.
 * @return array
 */
function cs_cart_columns( array $item ) {
	return array(
		'package_id'   => (int) $item['package_id'],
		'vehicle_type' => (string) $item['vehicle_type'],
		'wash_date'    => (string) $item['date'],
		'times'        => wp_json_encode( array_values( $item['times'] ) ),
		'updated_at'   => current_time( 'mysql', true ),
	);
}

/**
 * Create an item.
 *
 * @param string $key  Cart key.
 * @param array  $item Validated item.
 * @return int|false New item ID.
 */
function cs_cart_insert( $key, array $item ) {
	global $wpdb;
	$data = cs_cart_columns( $item ) + array(
		'cart_key'   => $key,
		'created_at' => current_time( 'mysql', true ),
	);
	$ok = $wpdb->insert( cs_cart_table(), $data, array( '%d', '%s', '%s', '%s', '%s', '%s', '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return $ok ? (int) $wpdb->insert_id : false;
}

/**
 * Update an item of a cart.
 *
 * @param int    $id   Item ID.
 * @param string $key  Cart key.
 * @param array  $item Validated item.
 * @return bool
 */
function cs_cart_update( $id, $key, array $item ) {
	global $wpdb;
	$ok = $wpdb->update( cs_cart_table(), cs_cart_columns( $item ), array( 'id' => (int) $id, 'cart_key' => $key ), array( '%d', '%s', '%s', '%s', '%s' ), array( '%d', '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return false !== $ok;
}

/**
 * Delete an item of a cart.
 *
 * @param int    $id  Item ID.
 * @param string $key Cart key.
 * @return bool Whether a row was deleted.
 */
function cs_cart_delete( $id, $key ) {
	global $wpdb;
	return (bool) $wpdb->delete( cs_cart_table(), array( 'id' => (int) $id, 'cart_key' => $key ), array( '%d', '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

/**
 * Delete items of a cart: all of them, or only the given IDs.
 *
 * @param string     $key Cart key.
 * @param int[]|null $ids Item IDs (null = the whole cart).
 * @return int Rows deleted.
 */
function cs_cart_clear( $key, $ids = null ) {
	global $wpdb;
	if ( '' === (string) $key ) {
		return 0;
	}
	if ( null === $ids ) {
		return (int) $wpdb->delete( cs_cart_table(), array( 'cart_key' => $key ), array( '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
	$ids = array_filter( array_map( 'absint', (array) $ids ) );
	if ( ! $ids ) {
		return 0;
	}
	$ids          = array_values( array_unique( $ids ) );
	$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) ); // One %d per ID: every value is bound.
	return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . cs_cart_table() . " WHERE cart_key = %s AND id IN ({$placeholders})", array_merge( array( $key ), $ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
}

/* ======================================================================
 * Validation & availability
 * ==================================================================== */

/**
 * Read and validate a cart item from a form (booking form or cart editor).
 *
 * @param array $raw Unslashed request data.
 * @return array|WP_Error { package_id, vehicle_type, date, times }
 */
function cs_cart_item_from_input( array $raw ) {
	$package_id = isset( $raw['cs_package'] ) && is_scalar( $raw['cs_package'] ) ? absint( $raw['cs_package'] ) : 0;
	$vtype      = isset( $raw['cs_vehicle_type'] ) && is_string( $raw['cs_vehicle_type'] ) ? sanitize_key( $raw['cs_vehicle_type'] ) : '';
	$date       = isset( $raw['cs_date'] ) && is_string( $raw['cs_date'] ) ? sanitize_text_field( $raw['cs_date'] ) : '';
	$picked     = cs_cars_from_input( $raw );

	$errors = new WP_Error();
	$pkg    = $package_id ? cs_package_data( $package_id ) : null;
	if ( ! $pkg || 'publish' !== $pkg['status'] ) {
		$errors->add( 'validation', __( 'Please choose a package.', 'credera' ) );
	}
	if ( ! isset( cs_vehicle_types()[ $vtype ] ) ) {
		$errors->add( 'validation', __( 'Please choose your vehicle type.', 'credera' ) );
	}
	if ( ! cs_parse_date( $date ) ) {
		$errors->add( 'validation', __( 'Please choose a date.', 'credera' ) );
	}
	if ( ! $picked['cars'] || $picked['slots'] > 10 || ! $picked['valid'] ) {
		$errors->add( 'validation', __( 'Please choose at least one time slot (up to 10).', 'credera' ) );
	} elseif ( count( $picked['cars'] ) > 10 ) {
		$errors->add( 'validation', __( 'You can book up to 10 cars at once. Please call us for larger bookings.', 'credera' ) );
	}
	if ( $errors->has_errors() ) {
		return $errors;
	}
	return array(
		'package_id'   => $pkg['id'],
		'vehicle_type' => $vtype,
		'date'         => $date,
		'times'        => $picked['cars'],
	);
}

/**
 * Cars of an item for cs_check_cars_availability().
 *
 * @param array $item Item.
 * @return array[]
 */
function cs_cart_item_cars( array $item ) {
	$minutes = cs_vehicle_minutes( $item['vehicle_type'] );
	$cars    = array();
	foreach ( $item['times'] as $time ) {
		$cars[] = array(
			'time'    => $time,
			'minutes' => $minutes,
		);
	}
	return $cars;
}

/**
 * Whether an item fits in a cart: cart limits, and enough room on its day together with
 * the cart's other bookings for that day.
 *
 * @param string $key     Cart key.
 * @param array  $item    Validated item.
 * @param int    $replace Item ID being edited (left out of the totals), 0 when adding.
 * @return true|WP_Error
 */
function cs_cart_check_fit( $key, array $item, $replace = 0 ) {
	$others = array_filter( cs_cart_items( $key ), function ( $i ) use ( $replace ) {
		return $i['id'] !== (int) $replace;
	} );
	if ( ! $replace && count( $others ) >= CS_CART_MAX_ITEMS ) {
		return new WP_Error( 'cart_full', cs_booking_error_message( 'cart_full' ) );
	}
	$cars_in_cart = count( $item['times'] );
	$cars         = cs_cart_item_cars( $item );
	$same_day     = false;
	foreach ( $others as $other ) {
		$cars_in_cart += count( $other['times'] );
		if ( $other['date'] === $item['date'] && isset( cs_vehicle_types()[ $other['vehicle_type'] ] ) ) {
			$cars     = array_merge( $cars, cs_cart_item_cars( $other ) );
			$same_day = true;
		}
	}
	if ( $cars_in_cart > CS_CART_MAX_CARS ) {
		/* translators: %d: most cars in one cart. */
		return new WP_Error( 'cart_full', sprintf( __( 'A cart can hold up to %d cars. Please check out first or call us for larger bookings.', 'credera' ), CS_CART_MAX_CARS ) );
	}
	$ok = cs_check_cars_availability( $item['date'], $cars );
	if ( is_wp_error( $ok ) && $same_day && ! in_array( $ok->get_error_code(), array( 'invalid_date', 'date_range', 'closed' ), true ) ) {
		$ok = new WP_Error( $ok->get_error_code(), $ok->get_error_message() . ' ' . __( 'This includes the other bookings for this day already in your cart.', 'credera' ) );
	}
	return $ok;
}

/* ======================================================================
 * Actions (used by AJAX and admin-post handlers)
 * ==================================================================== */

/**
 * Add a booking to the visitor's cart. The caller verifies the nonce.
 *
 * @param array $raw Unslashed request data.
 * @return int|WP_Error New item ID.
 */
function cs_cart_add( array $raw ) {
	if ( ! cs_pay_methods() ) {
		return new WP_Error( 'payment_unavailable', cs_booking_error_message( 'payment_unavailable' ) );
	}
	if ( cs_rate_limited( 'cart', 60 ) ) {
		return new WP_Error( 'cart_rate', cs_booking_error_message( 'cart_rate' ) );
	}
	$item = cs_cart_item_from_input( $raw );
	if ( is_wp_error( $item ) ) {
		return $item;
	}
	$key = cs_cart_key( true );
	$fit = cs_cart_check_fit( $key, $item );
	if ( is_wp_error( $fit ) ) {
		return $fit;
	}
	$id = cs_cart_insert( $key, $item );
	return $id ? $id : new WP_Error( 'server', __( 'We could not update your cart. Please try again.', 'credera' ) );
}

/**
 * Change a booking in the visitor's cart. The caller verifies the nonce.
 *
 * @param int   $id  Item ID.
 * @param array $raw Unslashed request data.
 * @return true|WP_Error
 */
function cs_cart_edit( $id, array $raw ) {
	if ( cs_rate_limited( 'cart', 60 ) ) {
		return new WP_Error( 'cart_rate', cs_booking_error_message( 'cart_rate' ) );
	}
	$key = cs_cart_key();
	if ( ! cs_cart_get_item( $id, $key ) ) {
		return new WP_Error( 'not_found', cs_booking_error_message( 'not_found' ) );
	}
	$item = cs_cart_item_from_input( $raw );
	if ( is_wp_error( $item ) ) {
		return $item;
	}
	$fit = cs_cart_check_fit( $key, $item, $id );
	if ( is_wp_error( $fit ) ) {
		return $fit;
	}
	cs_cart_token( true ); // Keep the cookie alive.
	return cs_cart_update( $id, $key, $item ) ? true : new WP_Error( 'server', __( 'We could not update your cart. Please try again.', 'credera' ) );
}

/* ======================================================================
 * Display data
 * ==================================================================== */

/**
 * Everything the Cart page shows: one line per booking with prices and any availability
 * problem, plus totals. Prices always come from the current package prices.
 *
 * @param string|null $key Cart key (default: the visitor's).
 * @return array { lines: array[], cars, total, deposit, balance, has_errors }
 */
function cs_cart_view( $key = null ) {
	$items    = cs_cart_items( $key );
	$per_slot = cs_pay_methods() ? cs_deposit_per_slot() : 0;
	$lines    = array();
	$by_date  = array(); // date => line indexes of valid lines.
	foreach ( $items as $item ) {
		$pkg   = cs_package_data( $item['package_id'] );
		$valid = $pkg && 'publish' === $pkg['status'] && isset( cs_vehicle_types()[ $item['vehicle_type'] ] ) && $item['times'];
		$cars  = count( $item['times'] );
		$each  = $valid ? cs_vehicle_price( $pkg['price'], $item['vehicle_type'] ) : 0;
		$dt    = cs_parse_date( $item['date'] );
		$line  = array(
			'item'       => $item,
			'package'    => $pkg ? $pkg['name'] : __( 'Package no longer offered', 'credera' ),
			'vehicle'    => cs_vehicle_label( $item['vehicle_type'] ),
			'duration'   => isset( cs_vehicle_types()[ $item['vehicle_type'] ] ) ? cs_vehicle_duration_label( $item['vehicle_type'] ) : '',
			'date_label' => $dt ? wp_date( 'l, F j, Y', $dt->getTimestamp() ) : $item['date'],
			'times'      => cs_format_times( $item['times'] ),
			'cars'       => $cars,
			'price'      => $each,
			'total'      => $each * $cars,
			'deposit'    => $per_slot * $cars,
			'error'      => $valid ? '' : __( 'This package is no longer offered. Please edit or remove this booking.', 'credera' ),
		);
		$lines[] = $line;
		if ( $valid ) {
			$by_date[ $item['date'] ][] = count( $lines ) - 1;
		}
	}

	// Re-check availability per day, all of the cart's bookings for that day together.
	foreach ( $by_date as $date => $indexes ) {
		$cars = array();
		foreach ( $indexes as $i ) {
			$cars = array_merge( $cars, cs_cart_item_cars( $lines[ $i ]['item'] ) );
		}
		$ok = cs_check_cars_availability( $date, $cars );
		if ( true === $ok ) {
			continue;
		}
		foreach ( $indexes as $i ) {
			$alone              = count( $indexes ) > 1 ? cs_check_cars_availability( $date, cs_cart_item_cars( $lines[ $i ]['item'] ) ) : $ok;
			$lines[ $i ]['error'] = is_wp_error( $alone )
				? $alone->get_error_message()
				: $ok->get_error_message() . ' ' . __( 'Your bookings for this day do not all fit together.', 'credera' );
		}
	}

	$view = array(
		'lines'      => $lines,
		'cars'       => 0,
		'total'      => 0,
		'deposit'    => 0,
		'has_errors' => false,
	);
	foreach ( $lines as $line ) {
		$view['cars']      += $line['cars'];
		$view['total']     += $line['total'];
		$view['deposit']   += $line['deposit'];
		$view['has_errors'] = $view['has_errors'] || '' !== $line['error'];
	}
	$view['balance'] = max( 0, $view['total'] - $view['deposit'] );
	return $view;
}

/* ======================================================================
 * Cart page
 * ==================================================================== */

/**
 * ID of the Cart page. Created once (title "Cart", content [credera_cart]); if it is
 * deleted, a published page holding the shortcode is used, or a new one is created.
 *
 * @return int
 */
function cs_cart_page_id() {
	static $id = null;
	if ( null !== $id ) {
		return $id;
	}
	$id = (int) get_option( 'cs_cart_page_id' );
	if ( $id && 'page' === get_post_type( $id ) && 'publish' === get_post_status( $id ) ) {
		return $id;
	}
	$found = get_posts( array(
		'post_type'     => 'page',
		'post_status'   => 'publish',
		'numberposts'   => 1,
		'fields'        => 'ids',
		's'             => '[credera_cart]',
		'sentence'      => true,
		'no_found_rows' => true,
	) );
	$id = $found ? (int) $found[0] : (int) wp_insert_post( array(
		'post_type'      => 'page',
		'post_status'    => 'publish',
		'post_title'     => __( 'Cart', 'credera' ),
		'post_name'      => 'cart',
		'post_content'   => "<!-- wp:shortcode -->\n[credera_cart]\n<!-- /wp:shortcode -->",
		'comment_status' => 'closed',
		'ping_status'    => 'closed',
	) );
	if ( $id ) {
		update_option( 'cs_cart_page_id', $id );
	}
	return $id;
}
add_action( 'after_switch_theme', 'cs_cart_page_id' );

/**
 * Cart page URL.
 *
 * @return string
 */
function cs_cart_url() {
	$id  = cs_cart_page_id();
	$url = $id ? get_permalink( $id ) : '';
	return $url ? $url : home_url( '/' );
}

/**
 * Whether the current request shows the Cart page.
 *
 * @return bool
 */
function cs_is_cart_page() {
	$id = (int) get_option( 'cs_cart_page_id' );
	return $id && is_page( $id );
}

/**
 * [credera_cart] shortcode: the cart.
 *
 * @return string
 */
function cs_cart_shortcode() {
	ob_start();
	get_template_part( 'template-parts/cart' );
	return (string) ob_get_clean();
}
add_shortcode( 'credera_cart', 'cs_cart_shortcode' );

/**
 * The cart is personal: never cache it.
 */
function cs_cart_nocache() {
	if ( cs_is_cart_page() ) {
		nocache_headers();
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
	}
}
add_action( 'template_redirect', 'cs_cart_nocache' );

/**
 * Body class for the Cart page (wider layout).
 *
 * @param string[] $classes Classes.
 * @return string[]
 */
function cs_cart_body_class( $classes ) {
	if ( cs_is_cart_page() ) {
		$classes[] = 'cs-cart-page';
	}
	return $classes;
}
add_filter( 'body_class', 'cs_cart_body_class' );

/* ======================================================================
 * One-time messages for the Cart page (after a form post and redirect)
 * ==================================================================== */

/**
 * Store a message (and form values to refill) for the next Cart page view.
 *
 * @param string $type    success|error.
 * @param string $message Message.
 * @param array  $extra   e.g. form => field values, item => item ID the message is about.
 */
function cs_cart_flash( $type, $message, array $extra = array() ) {
	$key = cs_cart_key( true );
	set_transient( 'cs_cart_flash_' . substr( $key, 0, 40 ), array_merge( $extra, array(
		'type'    => $type,
		'message' => $message,
	) ), 5 * MINUTE_IN_SECONDS );
}

/**
 * Read and forget the stored message.
 *
 * @return array|null
 */
function cs_cart_take_flash() {
	$key = cs_cart_key();
	if ( '' === $key ) {
		return null;
	}
	$name  = 'cs_cart_flash_' . substr( $key, 0, 40 );
	$flash = get_transient( $name );
	if ( false === $flash ) {
		return null;
	}
	delete_transient( $name );
	return is_array( $flash ) ? $flash : null;
}

/* ======================================================================
 * Endpoints
 * ==================================================================== */

/**
 * AJAX: add the booking form's choice to the cart.
 */
function cs_ajax_cart_add() {
	if ( ! check_ajax_referer( 'cs_booking_submit', 'cs_booking_nonce', false ) ) {
		wp_send_json_error( array( 'code' => 'nonce', 'message' => cs_booking_error_message( 'nonce' ) ), 403 );
	}
	$result = cs_cart_add( wp_unslash( $_POST ) );
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( array(
			'code'    => $result->get_error_code(),
			'message' => implode( ' ', $result->get_error_messages() ),
		), 400 );
	}
	wp_send_json_success( array(
		'count'   => cs_cart_count(),
		'cartUrl' => cs_cart_url(),
		'message' => __( 'Added to your cart.', 'credera' ),
	) );
}
add_action( 'wp_ajax_cs_cart_add', 'cs_ajax_cart_add' );
add_action( 'wp_ajax_nopriv_cs_cart_add', 'cs_ajax_cart_add' );

/**
 * No-JS "Add to Cart" from the booking form (called by cs_post_book()).
 */
function cs_cart_post_add() {
	$back = wp_validate_redirect( (string) wp_get_referer(), home_url( '/' ) );
	$back = strtok( remove_query_arg( array( 'booking', 'ref', 'code' ), $back ), '#' );
	if ( ! isset( $_POST['cs_booking_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cs_booking_nonce'] ) ), 'cs_booking_submit' ) ) {
		wp_safe_redirect( add_query_arg( array( 'booking' => 'error', 'code' => 'nonce' ), $back ) . '#book' );
		exit;
	}
	$result = cs_cart_add( wp_unslash( $_POST ) );
	if ( is_wp_error( $result ) ) {
		wp_safe_redirect( add_query_arg( array( 'booking' => 'error', 'code' => $result->get_error_code() ), $back ) . '#book' );
		exit;
	}
	cs_cart_flash( 'success', __( 'Added to your cart.', 'credera' ) );
	wp_safe_redirect( cs_cart_url() );
	exit;
}

/**
 * Cart page forms (admin-post.php, action=cs_cart): update, delete, clear, checkout.
 */
function cs_cart_post() {
	$raw  = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified below / in cs_cart_checkout().
	$do   = isset( $raw['cs_cart_action'] ) && is_string( $raw['cs_cart_action'] ) ? sanitize_key( $raw['cs_cart_action'] ) : '';
	$id   = isset( $raw['cs_item'] ) && is_scalar( $raw['cs_item'] ) ? absint( $raw['cs_item'] ) : 0;
	$back = cs_cart_url();

	if ( 'checkout' === $do ) {
		$result = cs_cart_checkout( $raw );
		if ( is_wp_error( $result ) ) {
			$form = array();
			foreach ( array( 'cs_name', 'cs_phone', 'cs_email', 'cs_vehicle', 'cs_notes', 'cs_pay_method' ) as $field ) {
				$form[ $field ] = isset( $raw[ $field ] ) && is_string( $raw[ $field ] ) ? sanitize_textarea_field( mb_substr( $raw[ $field ], 0, 500 ) ) : '';
			}
			cs_cart_flash( 'error', implode( ' ', $result->get_error_messages() ), array( 'form' => $form ) );
			wp_safe_redirect( $back . '#cart-checkout' );
			exit;
		}
		wp_safe_redirect( $result['redirect'] ); // Stripe / PayPal hosts are allow-listed in payments.php.
		exit;
	}

	$nonce = isset( $raw['cs_cart_nonce'] ) && is_string( $raw['cs_cart_nonce'] ) ? sanitize_text_field( $raw['cs_cart_nonce'] ) : '';
	if ( ! wp_verify_nonce( $nonce, 'cs_cart' ) ) {
		cs_cart_flash( 'error', cs_booking_error_message( 'nonce' ) );
		wp_safe_redirect( $back );
		exit;
	}

	$key = cs_cart_key();
	switch ( $do ) {
		case 'update':
			$done = cs_cart_edit( $id, $raw );
			if ( is_wp_error( $done ) ) {
				$gone = 'not_found' === $done->get_error_code(); // Not on the page: show it at the top instead.
				cs_cart_flash( 'error', implode( ' ', $done->get_error_messages() ), $gone ? array() : array( 'item' => $id ) );
				wp_safe_redirect( $back . ( $gone ? '' : '#cart-item-' . $id ) );
				exit;
			}
			cs_cart_flash( 'success', __( 'Booking updated.', 'credera' ), array( 'item' => $id ) );
			wp_safe_redirect( $back . '#cart-item-' . $id );
			exit;

		case 'delete':
			if ( cs_cart_delete( $id, $key ) ) {
				cs_cart_flash( 'success', __( 'Booking removed from your cart.', 'credera' ) );
			} else {
				cs_cart_flash( 'error', cs_booking_error_message( 'not_found' ) );
			}
			break;

		case 'clear':
			cs_cart_clear( $key );
			cs_cart_flash( 'success', __( 'Your cart has been emptied.', 'credera' ) );
			break;
	}
	wp_safe_redirect( $back );
	exit;
}
add_action( 'admin_post_cs_cart', 'cs_cart_post' );
add_action( 'admin_post_nopriv_cs_cart', 'cs_cart_post' );

/* ======================================================================
 * Cleanup
 * ==================================================================== */

/**
 * Delete untouched carts and bookings for days that have passed. Runs daily on WP-Cron.
 */
function cs_cart_cleanup() {
	global $wpdb;
	$stale = gmdate( 'Y-m-d H:i:s', time() - CS_CART_DAYS * DAY_IN_SECONDS );
	$today = wp_date( 'Y-m-d' );
	$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . cs_cart_table() . ' WHERE updated_at < %s OR wash_date < %s', $stale, $today ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
}
add_action( 'cs_cart_cleanup', 'cs_cart_cleanup' );

/**
 * Schedule the cleanup.
 */
function cs_schedule_cart_cleanup() {
	if ( ! wp_next_scheduled( 'cs_cart_cleanup' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'cs_cart_cleanup' );
	}
}
add_action( 'init', 'cs_schedule_cart_cleanup' );

/* ======================================================================
 * Admin: Bookings → Carts (read & delete)
 * ==================================================================== */

/**
 * Add the submenu.
 */
function cs_cart_admin_menu() {
	add_submenu_page( 'edit.php?post_type=cs_booking', __( 'Carts', 'credera' ), __( 'Carts', 'credera' ), 'edit_others_cs_bookings', 'cs-carts', 'cs_render_cart_admin' );
}
add_action( 'admin_menu', 'cs_cart_admin_menu' );

/**
 * Delete a cart from the admin screen.
 */
function cs_cart_admin_delete() {
	if ( ! current_user_can( 'edit_others_cs_bookings' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'credera' ), 403 );
	}
	check_admin_referer( 'cs_cart_admin_delete' );
	$key = isset( $_POST['cart_key'] ) ? sanitize_text_field( wp_unslash( $_POST['cart_key'] ) ) : '';
	if ( preg_match( '/^[a-f0-9]{64}$/', $key ) ) {
		cs_cart_clear( $key );
	}
	wp_safe_redirect( admin_url( 'edit.php?post_type=cs_booking&page=cs-carts&deleted=1' ) );
	exit;
}
add_action( 'admin_post_cs_cart_admin_delete', 'cs_cart_admin_delete' );

/**
 * Carts screen: the 100 most recently changed carts.
 */
function cs_render_cart_admin() {
	global $wpdb;
	if ( ! current_user_can( 'edit_others_cs_bookings' ) ) {
		return;
	}
	$table = cs_cart_table();
	$carts = $wpdb->get_results( "SELECT cart_key, MAX(updated_at) AS updated FROM {$table} GROUP BY cart_key ORDER BY updated DESC LIMIT 100" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Carts', 'credera' ); ?></h1>
		<?php if ( isset( $_GET['deleted'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Cart deleted.', 'credera' ); ?></p></div>
		<?php endif; ?>
		<p>
			<?php
			/* translators: %d: days. */
			echo esc_html( sprintf( __( 'Bookings customers have put in their cart but not paid for yet. Carts do not hold time slots. Untouched carts are deleted after %d days, and bookings for past days every night.', 'credera' ), CS_CART_DAYS ) );
			?>
		</p>
		<table class="widefat striped">
			<thead><tr>
				<th><?php esc_html_e( 'Cart', 'credera' ); ?></th>
				<th><?php esc_html_e( 'Bookings', 'credera' ); ?></th>
				<th><?php esc_html_e( 'Cars', 'credera' ); ?></th>
				<th><?php esc_html_e( 'Value', 'credera' ); ?></th>
				<th><?php esc_html_e( 'Last changed', 'credera' ); ?></th>
				<th></th>
			</tr></thead>
			<tbody>
			<?php if ( ! $carts ) : ?>
				<tr><td colspan="6"><?php esc_html_e( 'No carts right now.', 'credera' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( (array) $carts as $cart ) : ?>
				<?php $view = cs_cart_view( $cart->cart_key ); ?>
				<tr>
					<td><code><?php echo esc_html( substr( $cart->cart_key, 0, 10 ) ); ?></code></td>
					<td>
						<?php foreach ( $view['lines'] as $line ) : ?>
							<?php echo esc_html( $line['package'] . ( $line['vehicle'] ? ' (' . $line['vehicle'] . ')' : '' ) . ' — ' . $line['date_label'] . ' · ' . $line['times'] ); ?>
							<?php if ( $line['error'] ) : ?><br><small style="color:#b42318"><?php echo esc_html( $line['error'] ); ?></small><?php endif; ?>
							<br>
						<?php endforeach; ?>
					</td>
					<td><?php echo esc_html( $view['cars'] ); ?></td>
					<td><?php echo esc_html( cs_money( $view['total'] ) ); ?></td>
					<td><?php echo esc_html( human_time_diff( strtotime( $cart->updated . ' UTC' ) ) . ' ' . __( 'ago', 'credera' ) ); ?></td>
					<td>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Delete this cart?', 'credera' ) ); ?>');">
							<input type="hidden" name="action" value="cs_cart_admin_delete">
							<input type="hidden" name="cart_key" value="<?php echo esc_attr( $cart->cart_key ); ?>">
							<?php wp_nonce_field( 'cs_cart_admin_delete' ); ?>
							<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Delete', 'credera' ); ?></button>
						</form>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php
}
