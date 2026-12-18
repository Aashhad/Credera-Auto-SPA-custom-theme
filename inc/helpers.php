<?php
/**
 * Helper functions.
 *
 * @package Credera
 */

defined( 'ABSPATH' ) || exit;

/**
 * Default values for every Customizer option.
 *
 * @return array
 */
function cs_defaults() {
	return array(
		'business_name' => 'Credera Auto Spa',
		'tagline'       => 'Premium Car Wash & Detailing in Houston, TX',
		'phone'         => '(713) 555-0142',
		'email'         => 'credersautospatx@gmail.com',
		'address'       => '1200 Main St, Houston, TX 77002',
		'open_time'     => '10:00',
		'close_time'    => '19:00',
		'slot_minutes'  => 60,
		'slot_capacity' => 2,
		'daily_limit'   => 30,
		'booking_days'  => 30,
		'no_show_minutes' => 30,   // Auto-expire unmarked bookings this long after their slot ends; 0 = off.
		'closed_0'      => true,  // Sunday.
		'closed_1'      => false,
		'closed_2'      => false,
		'closed_3'      => false,
		'closed_4'      => false,
		'closed_5'      => false,
		'closed_6'      => false,
		'hero_title'    => 'Showroom Shine, Right Here in Houston',
		'hero_text'     => 'Professional hand wash, interior detailing and full body polishing. Pick a package, choose your time slot and drive in — we handle the rest.',
		'hero_image'    => '',
		'hero_video'    => '',
		'footer_about'  => 'Houston\'s trusted car wash & detailing station. Book online in under a minute or give us a call.',

		// Homepage section text (Appearance → Customize → Service Station Settings → Homepage Sections).
		'hero_eyebrow'      => 'Houston, TX · Car Wash & Detailing',
		'hero_trust_1'      => 'Secure online booking',
		'hero_trust_2'      => 'Hand-finished by pros',
		'hero_trust_3'      => 'No waiting in line',
		'hero_card_title'   => 'Simple, honest pricing',
		'packages_eyebrow'  => 'Our Packages',
		'packages_title'    => 'Choose the Care Your Car Deserves',
		'packages_lead'     => 'Clear prices, no hidden fees. Pick your vehicle to see its price, then book a time that suits you.',
		'process_eyebrow'   => 'How It Works',
		'process_title'     => 'Clean Car in Three Easy Steps',
		'step_1_title'      => 'Choose a Package',
		'step_1_text'       => 'From a quick shower wash to a full detail with engine clean and body polish.',
		'step_2_title'      => 'Book Your Slot',
		'step_2_text'       => 'Pick a date and a free time slot online — or simply give us a call.',
		'step_3_title'      => 'Drive In & Shine',
		'step_3_text'       => 'Arrive at your time, skip the line, and drive away with a spotless car.',
		'book_eyebrow'      => 'Appointments',
		'book_title'        => 'Book Your Slot',
		'book_lead'         => 'Reserve your wash in under a minute. Choose a package, pick a free time and we\'ll have a bay ready for you.',
		'location_eyebrow'  => 'Find Us',
		'location_title'    => 'Visit Us in Houston',
	);
}

/**
 * Homepage text keys editable in the Customizer: key => array( label, control type ).
 *
 * @return array
 */
function cs_home_text_fields() {
	return array(
		'hero_eyebrow'     => array( __( 'Hero: small line above the heading', 'credera' ), 'text' ),
		'hero_trust_1'     => array( __( 'Hero: trust point 1', 'credera' ), 'text' ),
		'hero_trust_2'     => array( __( 'Hero: trust point 2', 'credera' ), 'text' ),
		'hero_trust_3'     => array( __( 'Hero: trust point 3', 'credera' ), 'text' ),
		'hero_card_title'  => array( __( 'Hero: price card heading', 'credera' ), 'text' ),
		'packages_eyebrow' => array( __( 'Packages: small label', 'credera' ), 'text' ),
		'packages_title'   => array( __( 'Packages: heading', 'credera' ), 'text' ),
		'packages_lead'    => array( __( 'Packages: intro text', 'credera' ), 'textarea' ),
		'process_eyebrow'  => array( __( 'How it works: small label', 'credera' ), 'text' ),
		'process_title'    => array( __( 'How it works: heading', 'credera' ), 'text' ),
		'step_1_title'     => array( __( 'Step 1: title', 'credera' ), 'text' ),
		'step_1_text'      => array( __( 'Step 1: text', 'credera' ), 'textarea' ),
		'step_2_title'     => array( __( 'Step 2: title', 'credera' ), 'text' ),
		'step_2_text'      => array( __( 'Step 2: text', 'credera' ), 'textarea' ),
		'step_3_title'     => array( __( 'Step 3: title', 'credera' ), 'text' ),
		'step_3_text'      => array( __( 'Step 3: text', 'credera' ), 'textarea' ),
		'book_eyebrow'     => array( __( 'Booking: small label', 'credera' ), 'text' ),
		'book_title'       => array( __( 'Booking: heading', 'credera' ), 'text' ),
		'book_lead'        => array( __( 'Booking: intro text', 'credera' ), 'textarea' ),
		'location_eyebrow' => array( __( 'Location: small label', 'credera' ), 'text' ),
		'location_title'   => array( __( 'Location: heading', 'credera' ), 'text' ),
	);
}

/**
 * Print a homepage section header (eyebrow, title, lead) from the Customizer.
 * Empty fields are skipped; nothing is printed when all are empty.
 *
 * @param string $prefix Option prefix, e.g. "packages".
 */
function cs_section_head( $prefix ) {
	$eyebrow = cs_opt( $prefix . '_eyebrow' );
	$title   = cs_opt( $prefix . '_title' );
	$lead    = cs_opt( $prefix . '_lead' );
	if ( ! $eyebrow && ! $title && ! $lead ) {
		return;
	}
	echo '<header class="section__head">';
	if ( $eyebrow ) {
		echo '<p class="eyebrow">' . esc_html( $eyebrow ) . '</p>';
	}
	if ( $title ) {
		echo '<h2 class="section__title">' . esc_html( $title ) . '</h2>';
	}
	if ( $lead ) {
		echo '<p class="section__lead">' . esc_html( $lead ) . '</p>';
	}
	echo '</header>';
}

/**
 * Read a theme option with its default.
 *
 * @param string $key Option key without the cs_ prefix.
 * @return mixed
 */
function cs_opt( $key ) {
	$defaults = cs_defaults();
	$value    = get_theme_mod( 'cs_' . $key, isset( $defaults[ $key ] ) ? $defaults[ $key ] : '' );
	if ( 'email' === $key && ! is_email( $value ) ) {
		$value = get_option( 'admin_email' );
	}
	return $value;
}

/**
 * Where the station's "new booking" notifications go: the WordPress admin email
 * (Settings → General), falling back to the site contact email.
 *
 * @return string
 */
function cs_admin_notify_email() {
	$email = get_option( 'admin_email' );
	return is_email( $email ) ? $email : cs_opt( 'email' );
}

/**
 * tel: link for the business phone.
 *
 * @return string
 */
function cs_phone_href() {
	return 'tel:' . preg_replace( '/[^0-9+]/', '', (string) cs_opt( 'phone' ) );
}

/**
 * Format a price, e.g. 50 => $50, 49.5 => $49.50.
 *
 * @param float $amount Amount.
 * @return string
 */
function cs_money( $amount ) {
	$amount = (float) $amount;
	return '$' . ( floor( $amount ) === $amount ? number_format( $amount, 0 ) : number_format( $amount, 2 ) );
}

/**
 * 24h "HH:MM" to "8:00 AM".
 *
 * @param string $hhmm Time.
 * @return string
 */
function cs_format_time( $hhmm ) {
	$dt = DateTime::createFromFormat( 'H:i', (string) $hhmm, wp_timezone() );
	return $dt ? $dt->format( 'g:i A' ) : (string) $hhmm;
}

/**
 * Whether the station is closed on a weekday (0 = Sunday).
 *
 * @param int $weekday Weekday.
 * @return bool
 */
function cs_is_closed_day( $weekday ) {
	return (bool) cs_opt( 'closed_' . (int) $weekday );
}

/**
 * Opening hours grouped into lines, built from the booking settings.
 *
 * @return array[] Each item: days, hours.
 */
function cs_hours_lines() {
	$names  = array(
		1 => __( 'Mon', 'credera' ),
		2 => __( 'Tue', 'credera' ),
		3 => __( 'Wed', 'credera' ),
		4 => __( 'Thu', 'credera' ),
		5 => __( 'Fri', 'credera' ),
		6 => __( 'Sat', 'credera' ),
		0 => __( 'Sun', 'credera' ),
	);
	$groups  = array();
	$current = array();
	$closed  = array();
	foreach ( array_keys( $names ) as $day ) {
		if ( cs_is_closed_day( $day ) ) {
			$closed[] = $names[ $day ];
			if ( $current ) {
				$groups[] = $current;
				$current  = array();
			}
		} else {
			$current[] = $day;
		}
	}
	if ( $current ) {
		$groups[] = $current;
	}

	$range = cs_format_time( cs_opt( 'open_time' ) ) . ' – ' . cs_format_time( cs_opt( 'close_time' ) );
	$lines = array();
	foreach ( $groups as $group ) {
		$label   = count( $group ) > 1 ? $names[ $group[0] ] . ' – ' . $names[ end( $group ) ] : $names[ $group[0] ];
		$lines[] = array( 'days' => $label, 'hours' => $range );
	}
	if ( $closed ) {
		$lines[] = array( 'days' => implode( ', ', $closed ), 'hours' => __( 'Closed', 'credera' ) );
	}
	return $lines;
}

/**
 * Link to a front-page section from anywhere on the site.
 *
 * @param string $id Section id.
 * @return string
 */
function cs_anchor( $id ) {
	return is_front_page() ? '#' . $id : home_url( '/#' . $id );
}

/**
 * Menu fallback when no menu is assigned.
 *
 * @param array $args wp_nav_menu() arguments.
 */
function cs_default_menu( $args = array() ) {
	$items = array(
		'home'     => __( 'Home', 'credera' ),
		'packages' => __( 'Packages', 'credera' ),
		'process'  => __( 'How It Works', 'credera' ),
		'book'     => __( 'Book a Slot', 'credera' ),
		'location' => __( 'Location', 'credera' ),
	);
	// Keep the caller's classes (e.g. "menu footer__menu") so the fallback is styled like a real menu.
	$class = ! empty( $args['menu_class'] ) ? $args['menu_class'] : 'menu';
	echo '<ul class="' . esc_attr( $class ) . '">';
	foreach ( $items as $id => $label ) {
		printf( '<li><a href="%s">%s</a></li>', esc_url( cs_anchor( $id ) ), esc_html( $label ) );
	}
	if ( isset( $args['theme_location'] ) && 'footer' === $args['theme_location'] && function_exists( 'cs_feedback_url' ) ) {
		printf( '<li><a href="%s">%s</a></li>', esc_url( cs_feedback_url() ), esc_html__( 'Leave Feedback', 'credera' ) );
	}
	echo '</ul>';
}

/**
 * Inline SVG icons (fixed, trusted markup).
 *
 * @param string $name Icon name.
 * @return string
 */
function cs_icon( $name ) {
	$paths = array(
		'phone'    => '<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z"/>',
		'pin'      => '<path d="M21 10c0 7-9 13-9 13S3 17 3 10a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/>',
		'clock'    => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
		'mail'     => '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/>',
		'check'    => '<path d="M20 6 9 17l-5-5"/>',
		'shield'   => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/>',
		'car'      => '<path d="M5 17H3v-5l2-5h14l2 5v5h-2"/><circle cx="7.5" cy="17" r="2"/><circle cx="16.5" cy="17" r="2"/><path d="M9.5 17h5M3 12h18"/>',
		'calendar' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
		'sparkle'  => '<path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9z"/><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/>',
		'droplet'  => '<path d="M12 2.7s-7 7.6-7 12.3a7 7 0 0 0 14 0c0-4.7-7-12.3-7-12.3z"/>',
		'lock'     => '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
		'arrow'    => '<path d="M5 12h14M13 5l7 7-7 7"/>',
		'cart'     => '<circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.7 13.4a2 2 0 0 0 2 1.6h9.7a2 2 0 0 0 2-1.6L23 6H6"/>',
		'trash'    => '<path d="M3 6h18M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2m3 0v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6M10 11v6M14 11v6"/>',
		'edit'     => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
		'plus'     => '<path d="M12 5v14M5 12h14"/>',
	);
	if ( ! isset( $paths[ $name ] ) ) {
		return '';
	}
	return '<svg class="icon icon--' . $name . '" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
}

/**
 * Set the site timezone to Houston (America/Chicago) on activation if none is set,
 * so time slots line up with local time.
 */
function cs_set_default_timezone() {
	if ( '' === (string) get_option( 'timezone_string' ) && 0.0 === (float) get_option( 'gmt_offset' ) ) {
		update_option( 'timezone_string', 'America/Chicago' );
	}
}
add_action( 'after_switch_theme', 'cs_set_default_timezone' );
