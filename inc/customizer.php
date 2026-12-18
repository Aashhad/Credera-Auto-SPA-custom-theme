<?php
/**
 * Customizer: business details, booking rules and homepage text.
 * Appearance → Customize → Service Station Settings.
 *
 * @package Credera
 */

defined( 'ABSPATH' ) || exit;

/**
 * Register settings & controls.
 *
 * @param WP_Customize_Manager $wp_customize Manager.
 */
function cs_customize_register( $wp_customize ) {
	$d = cs_defaults();

	$wp_customize->add_panel( 'cs_panel', array(
		'title'    => __( 'Service Station Settings', 'credera' ),
		'priority' => 30,
	) );
	$wp_customize->add_section( 'cs_business', array( 'title' => __( 'Business Info', 'credera' ), 'panel' => 'cs_panel' ) );
	$wp_customize->add_section( 'cs_booking', array( 'title' => __( 'Booking & Hours', 'credera' ), 'panel' => 'cs_panel' ) );
	$wp_customize->add_section( 'cs_home', array( 'title' => __( 'Homepage', 'credera' ), 'panel' => 'cs_panel' ) );

	$add = function ( $key, $section, $label, $type, $sanitize, $extra = array() ) use ( $wp_customize, $d ) {
		$wp_customize->add_setting( 'cs_' . $key, array(
			'default'           => $d[ $key ],
			'sanitize_callback' => $sanitize,
			'capability'        => 'edit_theme_options',
		) );
		$wp_customize->add_control( 'cs_' . $key, array_merge( array(
			'label'   => $label,
			'section' => $section,
			'type'    => $type,
		), $extra ) );
	};

	// Business info.
	$add( 'business_name', 'cs_business', __( 'Business name', 'credera' ), 'text', 'sanitize_text_field' );
	$add( 'tagline', 'cs_business', __( 'Tagline', 'credera' ), 'text', 'sanitize_text_field' );
	$add( 'phone', 'cs_business', __( 'Phone number', 'credera' ), 'text', 'cs_sanitize_phone' );
	$add( 'email', 'cs_business', __( 'Booking notification email', 'credera' ), 'email', 'sanitize_email', array(
		'description' => __( 'New bookings are sent here. Leave empty to use the site admin email.', 'credera' ),
	) );
	$add( 'address', 'cs_business', __( 'Street address (also used for the map)', 'credera' ), 'text', 'sanitize_text_field' );
	$add( 'footer_about', 'cs_business', __( 'Footer about text', 'credera' ), 'textarea', 'sanitize_textarea_field' );

	// Booking rules.
	$add( 'open_time', 'cs_booking', __( 'Opening time', 'credera' ), 'time', 'cs_sanitize_time' );
	$add( 'close_time', 'cs_booking', __( 'Closing time', 'credera' ), 'time', 'cs_sanitize_time' );
	$add( 'slot_minutes', 'cs_booking', __( 'Time slot length', 'credera' ), 'select', 'cs_sanitize_slot_minutes', array(
		'choices' => array(
			30  => __( '30 minutes', 'credera' ),
			45  => __( '45 minutes', 'credera' ),
			60  => __( '1 hour', 'credera' ),
			90  => __( '1.5 hours', 'credera' ),
			120 => __( '2 hours', 'credera' ),
		),
	) );
	$add( 'slot_capacity', 'cs_booking', __( 'Cars per time slot (wash bays)', 'credera' ), 'number', 'cs_sanitize_capacity', array(
		'input_attrs' => array( 'min' => 1, 'max' => 20 ),
	) );
	$add( 'daily_limit', 'cs_booking', __( 'Maximum car washes per day', 'credera' ), 'number', 'cs_sanitize_daily_limit', array(
		'description' => __( 'Once this many cars are booked for a day, every remaining slot on that day shows as booked.', 'credera' ),
		'input_attrs' => array( 'min' => 1, 'max' => 500 ),
	) );
	$add( 'booking_days', 'cs_booking', __( 'How many days ahead customers can book', 'credera' ), 'number', 'cs_sanitize_booking_days', array(
		'input_attrs' => array( 'min' => 1, 'max' => 180 ),
	) );
	$add( 'no_show_minutes', 'cs_booking', __( 'Auto-expire no-shows', 'credera' ), 'select', 'cs_sanitize_no_show_minutes', array(
		'description' => __( 'A booking still Pending or Confirmed this long after its slot ends is marked Expired and the customer gets a "your slot has expired" email. Mark customers who came as Completed (Bookings → Mark Completed) before then.', 'credera' ),
		'choices'     => array(
			0   => __( 'Off – I mark no-shows myself', 'credera' ),
			15  => __( '15 minutes after the slot ends', 'credera' ),
			30  => __( '30 minutes after the slot ends', 'credera' ),
			60  => __( '1 hour after the slot ends', 'credera' ),
			120 => __( '2 hours after the slot ends', 'credera' ),
			240 => __( '4 hours after the slot ends', 'credera' ),
		),
	) );
	$days = array(
		0 => __( 'Sunday', 'credera' ),
		1 => __( 'Monday', 'credera' ),
		2 => __( 'Tuesday', 'credera' ),
		3 => __( 'Wednesday', 'credera' ),
		4 => __( 'Thursday', 'credera' ),
		5 => __( 'Friday', 'credera' ),
		6 => __( 'Saturday', 'credera' ),
	);
	foreach ( $days as $num => $name ) {
		/* translators: %s: weekday name. */
		$add( 'closed_' . $num, 'cs_booking', sprintf( __( 'Closed on %s', 'credera' ), $name ), 'checkbox', 'cs_sanitize_checkbox' );
	}

	// Homepage.
	$add( 'hero_title', 'cs_home', __( 'Hero heading', 'credera' ), 'text', 'sanitize_text_field' );
	$add( 'hero_text', 'cs_home', __( 'Hero text', 'credera' ), 'textarea', 'sanitize_textarea_field' );
	$wp_customize->add_setting( 'cs_hero_image', array(
		'default'           => '',
		'sanitize_callback' => 'esc_url_raw',
		'capability'        => 'edit_theme_options',
	) );
	$wp_customize->add_control( new WP_Customize_Image_Control( $wp_customize, 'cs_hero_image', array(
		'label'       => __( 'Hero background photo (optional)', 'credera' ),
		'description' => __( 'A navy overlay is applied automatically.', 'credera' ),
		'section'     => 'cs_home',
	) ) );
	$wp_customize->add_setting( 'cs_hero_video', array(
		'default'           => '',
		'sanitize_callback' => 'esc_url_raw',
		'capability'        => 'edit_theme_options',
	) );
	$wp_customize->add_control( new WP_Customize_Upload_Control( $wp_customize, 'cs_hero_video', array(
		'label'       => __( 'Hero background video (optional)', 'credera' ),
		'description' => __( 'A short, silent MP4 clip of a car being washed. It loops behind the hero text, and the photo above is shown while it loads. Keep it under 10 MB.', 'credera' ),
		'section'     => 'cs_home',
		'mime_type'   => 'video',
	) ) );

	// Homepage section text. Leave a field empty to hide that line.
	$wp_customize->add_section( 'cs_home_text', array(
		'title'       => __( 'Homepage Sections', 'credera' ),
		'description' => __( 'Headings and text of each homepage section. Empty a field to hide it.', 'credera' ),
		'panel'       => 'cs_panel',
	) );
	foreach ( cs_home_text_fields() as $key => $field ) {
		$add( $key, 'cs_home_text', $field[0], $field[1], 'textarea' === $field[1] ? 'sanitize_textarea_field' : 'sanitize_text_field' );
	}
}
add_action( 'customize_register', 'cs_customize_register' );

/**
 * @param string               $value   Value.
 * @param WP_Customize_Setting $setting Setting.
 * @return string
 */
function cs_sanitize_time( $value, $setting ) {
	return preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', (string) $value ) ? $value : $setting->default;
}

/**
 * @param mixed $value Value.
 * @return bool
 */
function cs_sanitize_checkbox( $value ) {
	return ! empty( $value );
}

/**
 * @param string $value Value.
 * @return string
 */
function cs_sanitize_phone( $value ) {
	return trim( preg_replace( '/[^0-9+\-\s().]/', '', (string) $value ) );
}

/**
 * @param mixed                $value   Value.
 * @param WP_Customize_Setting $setting Setting.
 * @return int
 */
function cs_sanitize_slot_minutes( $value, $setting ) {
	$value = absint( $value );
	return in_array( $value, array( 30, 45, 60, 90, 120 ), true ) ? $value : (int) $setting->default;
}

/**
 * @param mixed $value Value.
 * @return int
 */
function cs_sanitize_capacity( $value ) {
	return min( 20, max( 1, absint( $value ) ) );
}

/**
 * @param mixed $value Value.
 * @return int
 */
function cs_sanitize_daily_limit( $value ) {
	return min( 500, max( 1, absint( $value ) ) );
}

/**
 * @param mixed $value Value.
 * @return int
 */
function cs_sanitize_no_show_minutes( $value ) {
	$value = absint( $value );
	return in_array( $value, array( 0, 15, 30, 60, 120, 240 ), true ) ? $value : 0;
}

/**
 * @param mixed $value Value.
 * @return int
 */
function cs_sanitize_booking_days( $value ) {
	return min( 180, max( 1, absint( $value ) ) );
}
