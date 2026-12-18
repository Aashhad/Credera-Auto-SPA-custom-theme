<?php
/**
 * Customer feedback: a Feedback page with a star-rating form ([credera_feedback]),
 * stored as private "cs_feedback" posts under Bookings in the admin.
 *
 * Anyone can leave feedback. A link from the after-visit email carries a signed
 * key, so that feedback is tied to the booking and the name/email are filled in.
 * The form posts to admin-post.php and works without JavaScript.
 *
 * @package Credera
 */

defined( 'ABSPATH' ) || exit;

/* ======================================================================
 * Post type
 * ==================================================================== */

/**
 * Register feedback entries (private; same capabilities as bookings).
 */
function cs_register_feedback_cpt() {
	register_post_type( 'cs_feedback', array(
		'labels'              => array(
			'name'          => __( 'Feedback', 'credera' ),
			'singular_name' => __( 'Feedback', 'credera' ),
			'all_items'     => __( 'Feedback', 'credera' ),
			'edit_item'     => __( 'Feedback', 'credera' ),
			'not_found'     => __( 'No feedback yet.', 'credera' ),
		),
		'public'              => false,
		'publicly_queryable'  => false,
		'exclude_from_search' => true,
		'show_ui'             => true,
		'show_in_menu'        => 'edit.php?post_type=cs_booking',
		'show_in_rest'        => false,
		'supports'            => false,
		'capability_type'     => array( 'cs_booking', 'cs_bookings' ),
		'capabilities'        => array( 'create_posts' => 'do_not_allow' ), // Only customers add feedback.
		'map_meta_cap'        => true,
		'rewrite'             => false,
		'query_var'           => false,
	) );
}
add_action( 'init', 'cs_register_feedback_cpt' );

/* ======================================================================
 * Page & links
 * ==================================================================== */

/**
 * ID of the Feedback page, created once like the Cart page.
 *
 * @return int
 */
function cs_feedback_page_id() {
	static $id = null;
	if ( null !== $id ) {
		return $id;
	}
	$id = (int) get_option( 'cs_feedback_page_id' );
	if ( $id && 'page' === get_post_type( $id ) && 'publish' === get_post_status( $id ) ) {
		return $id;
	}
	$found = get_posts( array(
		'post_type'     => 'page',
		'post_status'   => 'publish',
		'numberposts'   => 1,
		'fields'        => 'ids',
		's'             => '[credera_feedback]',
		'sentence'      => true,
		'no_found_rows' => true,
	) );
	$id = $found ? (int) $found[0] : (int) wp_insert_post( array(
		'post_type'      => 'page',
		'post_status'    => 'publish',
		'post_title'     => __( 'Feedback', 'credera' ),
		'post_name'      => 'feedback',
		'post_content'   => "<!-- wp:shortcode -->\n[credera_feedback]\n<!-- /wp:shortcode -->",
		'comment_status' => 'closed',
		'ping_status'    => 'closed',
	) );
	if ( $id ) {
		update_option( 'cs_feedback_page_id', $id );
	}
	return $id;
}
add_action( 'after_switch_theme', 'cs_feedback_page_id' );

/**
 * Create the page on existing installs too (the theme is already active there).
 */
function cs_ensure_feedback_page() {
	if ( ! get_option( 'cs_feedback_page_id' ) ) {
		cs_feedback_page_id();
	}
}
add_action( 'admin_init', 'cs_ensure_feedback_page' );

/**
 * Signed key that ties a feedback link to one booking.
 *
 * @param int $booking_id Booking.
 * @return string
 */
function cs_feedback_key( $booking_id ) {
	return substr( wp_hash( 'cs_feedback|' . (int) $booking_id . '|' . get_post_meta( $booking_id, '_cs_ref', true ) ), 0, 24 );
}

/**
 * Feedback page URL, optionally for a booking and with a rating chosen.
 *
 * @param int $booking_id Booking (0 = general feedback).
 * @param int $rating     1–5 to preselect, 0 for none.
 * @return string
 */
function cs_feedback_url( $booking_id = 0, $rating = 0 ) {
	$id   = cs_feedback_page_id();
	$url  = $id ? get_permalink( $id ) : home_url( '/' );
	$args = array();
	if ( $booking_id ) {
		$args['fb'] = (int) $booking_id;
		$args['k']  = cs_feedback_key( $booking_id );
	}
	if ( $rating >= 1 && $rating <= 5 ) {
		$args['rating'] = (int) $rating;
	}
	return $args ? add_query_arg( $args, $url ) : $url;
}

/**
 * Booking ID from a signed link, or 0.
 *
 * @param mixed $id  Booking ID from the request.
 * @param mixed $key Key from the request.
 * @return int
 */
function cs_feedback_booking_from_request( $id, $key ) {
	$id  = absint( $id );
	$key = is_string( $key ) ? sanitize_key( $key ) : '';
	if ( ! $id || ! $key || 'cs_booking' !== get_post_type( $id ) ) {
		return 0;
	}
	return hash_equals( cs_feedback_key( $id ), $key ) ? $id : 0;
}

/**
 * Feedback already left for a booking, or 0.
 *
 * @param int $booking_id Booking.
 * @return int
 */
function cs_feedback_for_booking( $booking_id ) {
	$ids = get_posts( array(
		'post_type'        => 'cs_feedback',
		'post_status'      => 'any',
		'numberposts'      => 1,
		'fields'           => 'ids',
		'suppress_filters' => true,
		'meta_key'         => '_cs_booking_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		'meta_value'       => (int) $booking_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
	) );
	return $ids ? (int) $ids[0] : 0;
}

/**
 * Footer quick link to the Feedback page.
 *
 * @param string   $items Menu HTML.
 * @param stdClass $args  Menu args.
 * @return string
 */
function cs_feedback_footer_link( $items, $args ) {
	if ( isset( $args->theme_location ) && 'footer' === $args->theme_location ) {
		$items .= '<li class="menu-item"><a href="' . esc_url( cs_feedback_url() ) . '">' . esc_html__( 'Leave Feedback', 'credera' ) . '</a></li>';
	}
	return $items;
}
add_filter( 'wp_nav_menu_items', 'cs_feedback_footer_link', 10, 2 );

/* ======================================================================
 * Form handling
 * ==================================================================== */

/**
 * Save a feedback form post, then redirect back to the Feedback page.
 */
function cs_handle_feedback() {
	$raw  = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified below.
	$back = cs_feedback_url();
	$fail = function ( $code, $booking_id = 0 ) {
		$url = add_query_arg( 'feedback', $code, $booking_id ? cs_feedback_url( $booking_id ) : cs_feedback_url() );
		wp_safe_redirect( $url . '#feedback' );
		exit;
	};

	$booking_id = cs_feedback_booking_from_request( isset( $raw['fb'] ) ? $raw['fb'] : 0, isset( $raw['k'] ) ? $raw['k'] : '' );

	if ( ! wp_verify_nonce( isset( $raw['cs_feedback_nonce'] ) ? sanitize_text_field( $raw['cs_feedback_nonce'] ) : '', 'cs_feedback' ) ) {
		$fail( 'expired', $booking_id );
	}
	if ( is_wp_error( cs_bot_check( $raw ) ) || cs_rate_limited( 'feedback', 5 ) ) {
		$fail( 'blocked', $booking_id );
	}

	foreach ( array( 'cs_rating', 'cs_message', 'cs_name', 'cs_email' ) as $field ) {
		if ( isset( $raw[ $field ] ) && ! is_string( $raw[ $field ] ) ) {
			unset( $raw[ $field ] ); // Scalar strings only.
		}
	}
	$rating  = isset( $raw['cs_rating'] ) ? absint( $raw['cs_rating'] ) : 0;
	$message = isset( $raw['cs_message'] ) ? sanitize_textarea_field( $raw['cs_message'] ) : '';
	$message = function_exists( 'mb_substr' ) ? mb_substr( $message, 0, 2000 ) : substr( $message, 0, 2000 );
	if ( $booking_id ) {
		$b     = cs_booking_data( $booking_id );
		$name  = $b['name'];
		$email = $b['email'];
	} else {
		$name  = isset( $raw['cs_name'] ) ? mb_substr( sanitize_text_field( $raw['cs_name'] ), 0, 80 ) : ''; // mb_: never cut a UTF-8 character in half.
		$email = isset( $raw['cs_email'] ) ? sanitize_email( $raw['cs_email'] ) : '';
	}
	if ( $rating < 1 || $rating > 5 || strlen( trim( $name ) ) < 2 || ( ! $booking_id && ! is_email( $email ) ) ) {
		$fail( 'invalid', $booking_id );
	}

	// One entry per booking: a second visit to the link updates it.
	$existing = $booking_id ? cs_feedback_for_booking( $booking_id ) : 0;
	$post     = array(
		'post_type'    => 'cs_feedback',
		'post_status'  => 'publish',
		'post_title'   => str_repeat( '★', $rating ) . ' – ' . $name,
		'post_content' => $message,
		'post_author'  => 0,
	);
	if ( $existing ) {
		$post['ID'] = $existing;
		$fid        = wp_update_post( $post, true );
	} else {
		$fid = wp_insert_post( $post, true );
	}
	if ( is_wp_error( $fid ) ) {
		$fail( 'error', $booking_id );
	}
	update_post_meta( $fid, '_cs_rating', $rating );
	update_post_meta( $fid, '_cs_name', $name );
	update_post_meta( $fid, '_cs_email', $email );
	if ( $booking_id ) {
		update_post_meta( $fid, '_cs_booking_id', $booking_id );
		update_post_meta( $booking_id, '_cs_feedback_id', $fid );
	}

	cs_send_feedback_owner_email( $fid, (bool) $existing );

	wp_safe_redirect( add_query_arg( 'feedback', 'thanks', $back ) . '#feedback' );
	exit;
}
add_action( 'admin_post_cs_feedback', 'cs_handle_feedback' );
add_action( 'admin_post_nopriv_cs_feedback', 'cs_handle_feedback' );

/**
 * Tell the station about new feedback.
 *
 * @param int  $fid     Feedback post.
 * @param bool $updated Whether the customer changed earlier feedback.
 */
function cs_send_feedback_owner_email( $fid, $updated ) {
	$owner = cs_admin_notify_email();
	if ( ! $owner ) {
		return;
	}
	$biz        = wp_strip_all_tags( (string) cs_opt( 'business_name' ) );
	$rating     = (int) get_post_meta( $fid, '_cs_rating', true );
	$email      = (string) get_post_meta( $fid, '_cs_email', true );
	$booking_id = (int) get_post_meta( $fid, '_cs_booking_id', true );
	$ref        = $booking_id ? (string) get_post_meta( $booking_id, '_cs_ref', true ) : '';
	$message    = get_post_field( 'post_content', $fid );

	wp_mail(
		$owner,
		/* translators: 1: business name, 2: rating out of 5, 3: customer name. */
		sprintf( __( '[%1$s] %2$d/5 feedback from %3$s', 'credera' ), $biz, $rating, get_post_meta( $fid, '_cs_name', true ) ) . ( $updated ? ' ' . __( '(updated)', 'credera' ) : '' ),
		__( 'Rating', 'credera' ) . ': ' . str_repeat( '★', $rating ) . str_repeat( '☆', 5 - $rating ) . " ({$rating}/5)\n"
		. __( 'Name', 'credera' ) . ': ' . get_post_meta( $fid, '_cs_name', true ) . "\n"
		. __( 'Email', 'credera' ) . ': ' . $email . "\n"
		. ( $ref ? __( 'Booking', 'credera' ) . ': ' . $ref . "\n" : '' )
		. "\n" . ( '' !== $message ? $message : __( '(no comment)', 'credera' ) ) . "\n\n"
		. admin_url( 'edit.php?post_type=cs_feedback' ),
		is_email( $email ) ? array( 'Reply-To: ' . $email ) : array()
	);
}

/* ======================================================================
 * Front end
 * ==================================================================== */

/**
 * [credera_feedback] shortcode.
 *
 * @return string
 */
function cs_feedback_shortcode() {
	ob_start();
	get_template_part( 'template-parts/feedback' );
	return (string) ob_get_clean();
}
add_shortcode( 'credera_feedback', 'cs_feedback_shortcode' );

/**
 * Feedback links are personal: keep the page out of caches and search engines.
 */
function cs_feedback_nocache() {
	$id = (int) get_option( 'cs_feedback_page_id' );
	if ( $id && is_page( $id ) ) {
		nocache_headers();
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		add_filter( 'wp_robots', 'wp_robots_no_robots' );
	}
}
add_action( 'template_redirect', 'cs_feedback_nocache' );

/* ======================================================================
 * Admin
 * ==================================================================== */

/**
 * List columns.
 *
 * @param array $cols Columns.
 * @return array
 */
function cs_feedback_columns( $cols ) {
	return array(
		'cb'          => $cols['cb'],
		'title'       => __( 'Rating & name', 'credera' ),
		'cs_comment'  => __( 'Comment', 'credera' ),
		'cs_email'    => __( 'Email', 'credera' ),
		'cs_booking'  => __( 'Booking', 'credera' ),
		'date'        => __( 'Date', 'credera' ),
	);
}
add_filter( 'manage_cs_feedback_posts_columns', 'cs_feedback_columns' );

/**
 * List column values.
 *
 * @param string $col     Column.
 * @param int    $post_id Feedback.
 */
function cs_feedback_column_values( $col, $post_id ) {
	if ( 'cs_comment' === $col ) {
		echo esc_html( wp_trim_words( get_post_field( 'post_content', $post_id ), 30 ) );
	} elseif ( 'cs_email' === $col ) {
		$email = (string) get_post_meta( $post_id, '_cs_email', true );
		echo $email ? '<a href="' . esc_url( 'mailto:' . $email ) . '">' . esc_html( $email ) . '</a>' : '—';
	} elseif ( 'cs_booking' === $col ) {
		$bid = (int) get_post_meta( $post_id, '_cs_booking_id', true );
		echo $bid ? '<a href="' . esc_url( get_edit_post_link( $bid ) ) . '">' . esc_html( get_post_meta( $bid, '_cs_ref', true ) ) . '</a>' : '—';
	}
}
add_action( 'manage_cs_feedback_posts_custom_column', 'cs_feedback_column_values', 10, 2 );

/**
 * Read-only details box on the feedback screen.
 */
function cs_feedback_meta_box() {
	add_meta_box( 'cs_feedback_details', __( 'Feedback', 'credera' ), 'cs_render_feedback_meta_box', 'cs_feedback', 'normal', 'high' );
}
add_action( 'add_meta_boxes_cs_feedback', 'cs_feedback_meta_box' );

/**
 * Render the details box.
 *
 * @param WP_Post $post Feedback.
 */
function cs_render_feedback_meta_box( $post ) {
	$rating = (int) get_post_meta( $post->ID, '_cs_rating', true );
	$bid    = (int) get_post_meta( $post->ID, '_cs_booking_id', true );
	$email  = (string) get_post_meta( $post->ID, '_cs_email', true );
	echo '<p style="font-size:22px;color:#b7791f;margin:0 0 8px">' . esc_html( str_repeat( '★', $rating ) . str_repeat( '☆', 5 - $rating ) ) . ' <span style="font-size:14px;color:#50575e">(' . (int) $rating . '/5)</span></p>';
	echo '<p><strong>' . esc_html__( 'Name', 'credera' ) . ':</strong> ' . esc_html( get_post_meta( $post->ID, '_cs_name', true ) ) . '<br>';
	echo '<strong>' . esc_html__( 'Email', 'credera' ) . ':</strong> ' . ( $email ? '<a href="' . esc_url( 'mailto:' . $email ) . '">' . esc_html( $email ) . '</a>' : '—' ) . '<br>';
	echo '<strong>' . esc_html__( 'Booking', 'credera' ) . ':</strong> ' . ( $bid ? '<a href="' . esc_url( get_edit_post_link( $bid ) ) . '">' . esc_html( get_post_meta( $bid, '_cs_ref', true ) ) . '</a>' : '—' ) . '</p>';
	echo '<div style="padding:12px 16px;background:#f6f7f7;border-radius:6px;white-space:pre-wrap">' . esc_html( '' !== $post->post_content ? $post->post_content : __( '(no comment)', 'credera' ) ) . '</div>';
}
