<?php
/**
 * "Can't make it? Cancel" link in the reminder email.
 *
 * The link opens a confirmation page on the site (opening it changes nothing, so
 * mail scanners that follow links cannot cancel a booking). When the customer
 * confirms, the booking is marked Expired ("customer couldn't come"), its slot is
 * freed, the customer gets the expiry email and the station is told. Cancellations
 * are listed on the WordPress Dashboard and under Bookings → Expired.
 *
 * @package Credera
 */

defined( 'ABSPATH' ) || exit;

/**
 * Signed key that ties a cancel link to one booking.
 *
 * @param int $booking_id Booking.
 * @return string
 */
function cs_cancel_key( $booking_id ) {
	return substr( wp_hash( 'cs_cancel|' . (int) $booking_id . '|' . get_post_meta( $booking_id, '_cs_ref', true ) ), 0, 24 );
}

/**
 * Cancel-link URL for a booking.
 *
 * @param int $booking_id Booking.
 * @return string
 */
function cs_cancel_url( $booking_id ) {
	return add_query_arg(
		array(
			'cs_cancel' => (int) $booking_id,
			'k'         => cs_cancel_key( $booking_id ),
		),
		home_url( '/' )
	);
}

/**
 * "Can't make it? Cancel" lines for the customer emails (booking received, confirmed,
 * cart order, reminder): one link per booking.
 *
 * @param array[] $bookings Bookings (cs_booking_data()).
 * @return string Plain text ending in a newline.
 */
function cs_cancel_links_text( array $bookings ) {
	$bookings = array_values( array_filter( $bookings, function ( $b ) {
		return ! empty( $b['id'] );
	} ) );
	if ( ! $bookings ) {
		return '';
	}
	$text = __( "Can't make it? Cancel online so we can give the bay to someone else:", 'credera' ) . "\n";
	if ( 1 === count( $bookings ) ) {
		return $text . cs_cancel_url( $bookings[0]['id'] ) . "\n";
	}
	foreach ( $bookings as $b ) {
		list( $date_label, $time_label ) = cs_booking_labels( $b );
		$text .= $b['ref'] . ' (' . $date_label . ' ' . $time_label . '): ' . cs_cancel_url( $b['id'] ) . "\n";
	}
	return $text;
}

/**
 * Booking ID from a signed link, or 0.
 *
 * @param mixed $id  Booking ID from the request.
 * @param mixed $key Key from the request.
 * @return int
 */
function cs_cancel_booking_from_request( $id, $key ) {
	$id  = absint( $id );
	$key = is_string( $key ) ? sanitize_key( $key ) : '';
	if ( ! $id || ! $key || 'cs_booking' !== get_post_type( $id ) ) {
		return 0;
	}
	return hash_equals( cs_cancel_key( $id ), $key ) ? $id : 0;
}

/**
 * Whether the customer can still cancel online: the booking is open and its first slot has not started.
 *
 * @param int $booking_id Booking.
 * @return bool
 */
function cs_customer_can_cancel( $booking_id ) {
	$start = cs_booking_start_timestamp( cs_booking_data( $booking_id ) );
	return cs_booking_is_open( $booking_id ) && $start > time();
}

/**
 * Cancel the booking after the customer confirmed on the page.
 */
function cs_handle_customer_cancel() {
	$raw = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified below.
	$id  = cs_cancel_booking_from_request( isset( $raw['b'] ) ? $raw['b'] : 0, isset( $raw['k'] ) ? $raw['k'] : '' );
	if ( ! $id ) {
		wp_safe_redirect( add_query_arg( 'cs_cancel', 'invalid', home_url( '/' ) ) );
		exit;
	}
	$back = cs_cancel_url( $id );
	if ( ! wp_verify_nonce( isset( $raw['cs_cancel_nonce'] ) ? sanitize_text_field( $raw['cs_cancel_nonce'] ) : '', 'cs_cancel_' . $id ) ) {
		wp_safe_redirect( add_query_arg( 'msg', 'expired', $back ) );
		exit;
	}
	if ( cs_customer_can_cancel( $id ) && cs_set_booking_status( $id, 'expired', 'customer' ) ) {
		cs_send_customer_cancel_owner_email( cs_booking_data( $id ) );
		wp_safe_redirect( add_query_arg( 'msg', 'done', $back ) );
		exit;
	}
	wp_safe_redirect( $back ); // The page explains why it could not be cancelled.
	exit;
}
add_action( 'admin_post_cs_customer_cancel', 'cs_handle_customer_cancel' );
add_action( 'admin_post_nopriv_cs_customer_cancel', 'cs_handle_customer_cancel' );

/**
 * Tell the station that a customer cancelled from the reminder email.
 *
 * @param array $b Booking.
 */
function cs_send_customer_cancel_owner_email( $b ) {
	$biz = wp_strip_all_tags( (string) cs_opt( 'business_name' ) );
	list( $date_label, $time_label ) = cs_booking_labels( $b );
	wp_mail(
		cs_admin_notify_email(),
		sprintf( '[%s] Customer cancelled %s – %s %s', $biz, $b['ref'], $date_label, $time_label ),
		__( "The customer used the \"Can't make it? Cancel\" link in their reminder email. The booking is now Expired and its slot is free for other customers:", 'credera' ) . "\n\n"
		. cs_booking_details_text( $b ) . "\n\n"
		. admin_url( 'post.php?post=' . $b['id'] . '&action=edit' ),
		is_email( $b['email'] ) ? array( 'Reply-To: ' . $b['email'] ) : array()
	);
}

/**
 * Show the confirmation page for ?cs_cancel=ID&k=KEY.
 */
function cs_customer_cancel_page() {
	if ( ! isset( $_GET['cs_cancel'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}
	$id  = cs_cancel_booking_from_request( wp_unslash( $_GET['cs_cancel'] ), isset( $_GET['k'] ) ? wp_unslash( $_GET['k'] ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in cs_cancel_booking_from_request().
	$msg = isset( $_GET['msg'] ) ? sanitize_key( wp_unslash( $_GET['msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	nocache_headers();
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	add_filter( 'wp_robots', 'wp_robots_no_robots' );
	add_filter( 'pre_get_document_title', function () {
		return __( 'Cancel your booking', 'credera' ) . ' – ' . wp_strip_all_tags( (string) cs_opt( 'business_name' ) );
	} );

	$phone = (string) cs_opt( 'phone' );
	$b     = $id ? cs_booking_data( $id ) : null;

	get_header();
	?>
	<div class="page-hero">
		<div class="container">
			<h1 class="page-hero__title"><?php esc_html_e( 'Cancel your booking', 'credera' ); ?></h1>
		</div>
	</div>
	<div class="container content-narrow">
		<div class="entry entry--page cs-cancel">
			<div class="entry__content">
				<?php if ( ! $b ) : ?>
					<p><?php esc_html_e( 'This cancel link is not valid. Please use the link from your email, or call us.', 'credera' ); ?></p>
				<?php else : ?>
					<?php
					list( $date_label, $time_label ) = cs_booking_labels( $b );
					?>
					<p><strong><?php esc_html_e( 'Booking', 'credera' ); ?>:</strong> <?php echo esc_html( $b['ref'] ); ?><br>
						<strong><?php esc_html_e( 'When', 'credera' ); ?>:</strong> <?php echo esc_html( $date_label . ' · ' . $time_label ); ?><br>
						<strong><?php esc_html_e( 'Package', 'credera' ); ?>:</strong> <?php echo esc_html( $b['package_name'] ); ?></p>

					<?php if ( 'done' === $msg && 'expired' === $b['status'] ) : ?>
						<p><strong><?php esc_html_e( 'Your booking has been cancelled and your time slot released.', 'credera' ); ?></strong>
							<?php if ( is_email( $b['email'] ) ) : ?><?php esc_html_e( 'We have sent you an email to confirm.', 'credera' ); ?><?php endif; ?></p>
						<?php if ( $b['paid'] ) : ?>
							<?php /* translators: %s: phone number. */ ?>
							<p><?php echo esc_html( sprintf( __( 'Questions about your advance payment? Call us at %s.', 'credera' ), $phone ) ); ?></p>
						<?php endif; ?>
						<p><a class="btn btn--primary" href="<?php echo esc_url( home_url( '/#book' ) ); ?>"><?php esc_html_e( 'Book a new time', 'credera' ); ?></a></p>
					<?php elseif ( cs_customer_can_cancel( $id ) ) : ?>
						<?php if ( 'expired' === $msg ) : ?>
							<p><strong><?php esc_html_e( 'The page timed out. Please press the button again.', 'credera' ); ?></strong></p>
						<?php endif; ?>
						<p><?php esc_html_e( "Can't make it? Cancel below and we will give your time slot to another customer.", 'credera' ); ?>
							<?php if ( $b['paid'] ) : ?><?php esc_html_e( 'Your advance payment is not refunded automatically; please call us about it.', 'credera' ); ?><?php endif; ?></p>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="cs_customer_cancel">
							<input type="hidden" name="b" value="<?php echo esc_attr( $id ); ?>">
							<input type="hidden" name="k" value="<?php echo esc_attr( cs_cancel_key( $id ) ); ?>">
							<?php wp_nonce_field( 'cs_cancel_' . $id, 'cs_cancel_nonce', false ); ?>
							<p><button type="submit" class="btn btn--primary"><?php esc_html_e( 'Yes, cancel my booking', 'credera' ); ?></button>
								<a class="btn btn--outline" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Keep my booking', 'credera' ); ?></a></p>
						</form>
					<?php elseif ( cs_booking_is_open( $id ) ) : ?>
						<?php /* translators: %s: phone number. */ ?>
						<p><?php echo esc_html( sprintf( __( 'Your appointment has already started, so it can no longer be cancelled online. Please call us at %s.', 'credera' ), $phone ) ); ?></p>
					<?php elseif ( in_array( $b['status'], array( 'expired', 'cancelled' ), true ) ) : ?>
						<?php /* translators: %s: phone number. */ ?>
						<p><?php echo esc_html( sprintf( __( 'This booking has already been cancelled and its time slot released. Questions? Call us at %s.', 'credera' ), $phone ) ); ?></p>
						<p><a class="btn btn--primary" href="<?php echo esc_url( home_url( '/#book' ) ); ?>"><?php esc_html_e( 'Book a new time', 'credera' ); ?></a></p>
					<?php else : ?>
						<?php $statuses = cs_booking_statuses(); ?>
						<?php /* translators: 1: booking status, 2: phone number. */ ?>
						<p><?php echo esc_html( sprintf( __( 'This booking can no longer be cancelled online (status: %1$s). Questions? Call us at %2$s.', 'credera' ), isset( $statuses[ $b['status'] ] ) ? $statuses[ $b['status'] ] : $b['status'], $phone ) ); ?></p>
					<?php endif; ?>
				<?php endif; ?>
			</div>
		</div>
	</div>
	<?php
	get_footer();
	exit;
}
add_action( 'template_redirect', 'cs_customer_cancel_page', 1 );

/**
 * Dashboard widget: bookings the customers cancelled from their reminder email.
 */
function cs_customer_cancel_dashboard_widget() {
	if ( current_user_can( 'edit_cs_bookings' ) ) {
		wp_add_dashboard_widget( 'cs_customer_cancellations', __( "Customer cancellations (can't come)", 'credera' ), 'cs_render_customer_cancel_widget' );
	}
}
add_action( 'wp_dashboard_setup', 'cs_customer_cancel_dashboard_widget' );

/**
 * Render the dashboard widget.
 */
function cs_render_customer_cancel_widget() {
	$ids = get_posts( array(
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
			array( 'key' => '_cs_expired_reason', 'value' => 'cant_come' ),
		),
	) );
	if ( ! $ids ) {
		echo '<p>' . esc_html__( 'No cancellations yet. Customers can cancel with the link in their reminder email; you can also expire a slot yourself under Bookings.', 'credera' ) . '</p>';
		return;
	}
	echo '<ul>';
	foreach ( $ids as $id ) {
		$b = cs_booking_data( $id );
		list( $date_label, $time_label ) = cs_booking_labels( $b );
		$who = 'customer' === get_post_meta( $id, '_cs_expired_by', true ) ? __( 'by the customer', 'credera' ) : __( 'by the station', 'credera' );
		printf(
			'<li><a href="%1$s"><strong>%2$s</strong></a> – %3$s<br><small>%4$s · %5$s</small></li>',
			esc_url( get_edit_post_link( $id ) ),
			esc_html( $b['ref'] ),
			esc_html( $b['name'] ),
			esc_html( $date_label . ' ' . $time_label ),
			/* translators: 1: who cancelled, 2: date and time. */
			esc_html( sprintf( __( 'Cancelled %1$s on %2$s', 'credera' ), $who, wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) get_post_meta( $id, '_cs_expired_at', true ) ) ) )
		);
	}
	echo '</ul><p><a href="' . esc_url( admin_url( 'edit.php?post_type=cs_booking&cs_status=expired' ) ) . '">' . esc_html__( 'All expired bookings →', 'credera' ) . '</a></p>';
}
