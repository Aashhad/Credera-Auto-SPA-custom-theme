<?php
/**
 * Site header.
 *
 * @package Credera
 */

defined( 'ABSPATH' ) || exit;
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php if ( is_front_page() ) : ?>
		<meta name="description" content="<?php echo esc_attr( cs_opt( 'tagline' ) ); ?>">
	<?php endif; ?>
	<meta name="theme-color" content="#0b2447">
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="skip-link screen-reader-text" href="#main"><?php esc_html_e( 'Skip to content', 'credera' ); ?></a>

<div class="topbar">
	<div class="container topbar__inner">
		<span class="topbar__item"><?php echo cs_icon( 'pin' ); // phpcs:ignore WordPress.Security.EscapeOutput ?> <?php echo esc_html( cs_opt( 'address' ) ); ?></span>
		<?php $hours = cs_hours_lines(); ?>
		<?php if ( $hours ) : ?>
			<span class="topbar__item topbar__hours"><?php echo cs_icon( 'clock' ); // phpcs:ignore WordPress.Security.EscapeOutput ?> <?php echo esc_html( $hours[0]['days'] . ': ' . $hours[0]['hours'] ); ?></span>
		<?php endif; ?>
		<a class="topbar__item topbar__phone" href="<?php echo esc_url( cs_phone_href() ); ?>"><?php echo cs_icon( 'phone' ); // phpcs:ignore WordPress.Security.EscapeOutput ?> <?php echo esc_html( cs_opt( 'phone' ) ); ?></a>
	</div>
</div>

<header class="site-header" id="top">
	<div class="container header__inner">
		<?php if ( has_custom_logo() ) : ?>
			<div class="brand brand--logo"><?php the_custom_logo(); ?></div>
		<?php else : ?>
			<a class="brand" href="<?php echo esc_url( home_url( '/' ) ); ?>" rel="home">
				<span class="brand__mark"><?php echo cs_icon( 'droplet' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
				<span class="brand__name"><?php echo esc_html( cs_opt( 'business_name' ) ); ?></span>
			</a>
		<?php endif; ?>

		<nav id="primary-nav" class="primary-nav" aria-label="<?php esc_attr_e( 'Primary', 'credera' ); ?>">
			<?php
			wp_nav_menu( array(
				'theme_location' => 'primary',
				'container'      => false,
				'menu_class'     => 'menu',
				'depth'          => 1,
				'fallback_cb'    => 'cs_default_menu',
			) );
			?>
			<a class="btn btn--outline nav__call" href="<?php echo esc_url( cs_phone_href() ); ?>"><?php echo cs_icon( 'phone' ); // phpcs:ignore WordPress.Security.EscapeOutput ?> <?php echo esc_html( cs_opt( 'phone' ) ); ?></a>
		</nav>

		<div class="header__actions">
			<?php $cs_cart_count = cs_cart_count(); ?>
			<a class="cart-link" href="<?php echo esc_url( cs_cart_url() ); ?>">
				<?php echo cs_icon( 'cart' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<span class="screen-reader-text"><?php esc_html_e( 'Cart', 'credera' ); ?></span>
				<span class="cart-link__count" data-cart-count <?php echo $cs_cart_count ? '' : 'hidden'; ?>><?php echo esc_html( $cs_cart_count ); ?></span>
			</a>
			<a class="btn btn--primary header__book" href="<?php echo esc_url( cs_anchor( 'book' ) ); ?>"><?php esc_html_e( 'Book Now', 'credera' ); ?></a>
			<button class="nav-toggle" type="button" aria-controls="primary-nav" aria-expanded="false">
				<span class="screen-reader-text"><?php esc_html_e( 'Menu', 'credera' ); ?></span>
				<span class="nav-toggle__bar"></span><span class="nav-toggle__bar"></span><span class="nav-toggle__bar"></span>
			</button>
		</div>
	</div>
</header>

<main id="main" class="site-main">
