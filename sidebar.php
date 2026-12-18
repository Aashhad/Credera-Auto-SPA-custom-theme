<?php
/**
 * Sidebar: widgets, or a booking call-to-action when empty.
 *
 * @package Credera
 */

defined( 'ABSPATH' ) || exit;
?>
<aside class="sidebar" aria-label="<?php esc_attr_e( 'Sidebar', 'credera' ); ?>">
	<?php if ( is_active_sidebar( 'sidebar-1' ) ) : ?>
		<?php dynamic_sidebar( 'sidebar-1' ); ?>
	<?php else : ?>
		<section class="widget widget--cta">
			<h3 class="widget__title"><?php esc_html_e( 'Book a Wash', 'credera' ); ?></h3>
			<p><?php esc_html_e( 'Reserve your slot online or call us.', 'credera' ); ?></p>
			<a class="btn btn--light btn--block" href="<?php echo esc_url( cs_anchor( 'book' ) ); ?>"><?php esc_html_e( 'Book Your Slot', 'credera' ); ?></a>
			<a class="btn btn--ghost btn--block" href="<?php echo esc_url( cs_phone_href() ); ?>"><?php echo esc_html( cs_opt( 'phone' ) ); ?></a>
		</section>
	<?php endif; ?>
</aside>
