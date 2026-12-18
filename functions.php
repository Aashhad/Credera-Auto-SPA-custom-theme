<?php
/**
 * Credera Auto Spa — theme bootstrap.
 *
 * @package Credera
 */

defined( 'ABSPATH' ) || exit;

define( 'CS_THEME_VERSION', '1.8.0' );
define( 'CS_THEME_DIR', get_template_directory() );
define( 'CS_THEME_URI', get_template_directory_uri() );

require_once CS_THEME_DIR . '/inc/security.php';
require_once CS_THEME_DIR . '/inc/helpers.php';
require_once CS_THEME_DIR . '/inc/customizer.php';
require_once CS_THEME_DIR . '/inc/packages.php';
require_once CS_THEME_DIR . '/inc/bookings.php';
require_once CS_THEME_DIR . '/inc/payments.php';
require_once CS_THEME_DIR . '/inc/cart.php';
require_once CS_THEME_DIR . '/inc/orders.php';
require_once CS_THEME_DIR . '/inc/notifications.php';
require_once CS_THEME_DIR . '/inc/customer-cancel.php';
require_once CS_THEME_DIR . '/inc/feedback.php';
require_once CS_THEME_DIR . '/inc/email-log.php';

/**
 * Theme supports & menus.
 */
function cs_setup() {
	load_theme_textdomain( 'credera', CS_THEME_DIR . '/languages' );

	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'responsive-embeds' );
	add_theme_support( 'custom-logo', array(
		'height'      => 80,
		'width'       => 240,
		'flex-height' => true,
		'flex-width'  => true,
	) );
	add_theme_support( 'html5', array( 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script' ) );

	register_nav_menus( array(
		'primary' => __( 'Primary Menu', 'credera' ),
		'footer'  => __( 'Footer Menu', 'credera' ),
	) );
}
add_action( 'after_setup_theme', 'cs_setup' );

/**
 * Widget area used by sidebar.php.
 */
function cs_widgets_init() {
	register_sidebar( array(
		'name'          => __( 'Sidebar', 'credera' ),
		'id'            => 'sidebar-1',
		'before_widget' => '<section id="%1$s" class="widget %2$s">',
		'after_widget'  => '</section>',
		'before_title'  => '<h3 class="widget__title">',
		'after_title'   => '</h3>',
	) );
}
add_action( 'widgets_init', 'cs_widgets_init' );

/**
 * Styles & scripts. No third-party CDNs are loaded.
 */
function cs_enqueue_assets() {
	// Version = theme version + file change time, so browsers fetch the new file after every edit.
	wp_enqueue_style( 'credera-style', get_stylesheet_uri(), array(), CS_THEME_VERSION . '.' . filemtime( CS_THEME_DIR . '/style.css' ) );
	wp_enqueue_script( 'credera-main', CS_THEME_URI . '/assets/js/main.js', array(), CS_THEME_VERSION . '.' . filemtime( CS_THEME_DIR . '/assets/js/main.js' ), true );

	wp_localize_script( 'credera-main', 'csBooking', array(
		'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
		'slotsNonce' => wp_create_nonce( 'cs_slots' ),
		'deposit'    => cs_pay_methods() ? cs_deposit_per_slot() : 0,
		'cartUrl'    => cs_cart_url(),
		'i18n'       => array(
			'adding'        => __( 'Adding to your cart…', 'credera' ),
			'viewCart'      => __( 'View cart & check out', 'credera' ),
			/* translators: %s: time. */
			'carsAtTime'    => __( 'Cars at %s', 'credera' ),
			/* translators: %d: number of cars. */
			'selected'    => __( '%d car(s) booked', 'credera' ),
			'oneCar'      => __( '1 car', 'credera' ),
			/* translators: %d: number of cars. */
			'nCars'       => __( '%d cars', 'credera' ),
			'carsHere'    => __( 'Cars at this time', 'credera' ),
			/* translators: %s: time. */
			'fewerCars'   => __( 'One car fewer at %s', 'credera' ),
			/* translators: %s: time. */
			'moreCars'    => __( 'One more car at %s', 'credera' ),
			'total'       => __( 'Total', 'credera' ),
			'perCar'      => __( 'Price per car', 'credera' ),
			'needVehicle' => __( 'Please choose your vehicle type.', 'credera' ),
			'dueNow'      => __( 'Advance due now', 'credera' ),
			'balance'     => __( 'Balance at the station', 'credera' ),
			'needPay'     => __( 'Please choose a payment method.', 'credera' ),
			'redirecting' => __( 'Taking you to secure payment…', 'credera' ),
			'tooMany'     => __( 'Not enough washes left on this day for that many cars.', 'credera' ),
			'pickDate'    => __( 'Pick a date to see available time slots.', 'credera' ),
			'loading'     => __( 'Checking available slots…', 'credera' ),
			'noSlots'     => __( 'No time slots left on this day. Please choose another date.', 'credera' ),
			'allFull'     => __( 'All slots are booked on this day. Please choose another date or call us.', 'credera' ),
			'dayFull'     => __( 'We are fully booked on this day. Please choose another date or call us.', 'credera' ),
			/* translators: 1: washes still available, 2: daily limit. */
			'dayLeft'     => __( '%1$s of %2$s washes still available on this day', 'credera' ),
			'error'       => __( 'Something went wrong. Please try again or call us.', 'credera' ),
			'full'        => __( 'Booked', 'credera' ),
			'oneLeft'     => __( '1 spot left', 'credera' ),
			'left'        => __( 'spots left', 'credera' ),
			'timeLabel'   => __( 'Available time slots', 'credera' ),
			'needPackage' => __( 'Please choose a package.', 'credera' ),
			'needDate'    => __( 'Please choose a date.', 'credera' ),
			'needTime'    => __( 'Please choose at least one time slot.', 'credera' ),
			'needName'    => __( 'Please enter your full name.', 'credera' ),
			'needPhone'   => __( 'Please enter a valid phone number.', 'credera' ),
			'needEmail'   => __( 'Please enter a valid email address.', 'credera' ),
			'sending'     => __( 'Booking your slot…', 'credera' ),
			'successHead' => __( 'Your slot is booked!', 'credera' ),
			'refLabel'    => __( 'Booking reference:', 'credera' ),
			'bookAnother' => __( 'Book another slot', 'credera' ),
		),
	) );
}
add_action( 'wp_enqueue_scripts', 'cs_enqueue_assets' );
