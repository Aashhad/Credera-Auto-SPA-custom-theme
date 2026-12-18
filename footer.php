<?php
/**
 * Site footer.
 *
 * @package Credera
 */

defined( 'ABSPATH' ) || exit;
?>
</main>

<footer class="site-footer">
	<div class="container footer__grid">
		<div class="footer__col footer__brand">
			<a class="brand brand--light" href="<?php echo esc_url( home_url( '/' ) ); ?>">
				<span class="brand__mark"><?php echo cs_icon( 'droplet' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
				<span class="brand__name"><?php echo esc_html( cs_opt( 'business_name' ) ); ?></span>
			</a>
			<p><?php echo esc_html( cs_opt( 'footer_about' ) ); ?></p>
			<a class="btn btn--light" href="<?php echo esc_url( cs_anchor( 'book' ) ); ?>"><?php esc_html_e( 'Book Your Slot', 'credera' ); ?></a>
		</div>

		<div class="footer__col">
			<h3 class="footer__title"><?php esc_html_e( 'Quick Links', 'credera' ); ?></h3>
			<?php
			wp_nav_menu( array(
				'theme_location' => 'footer',
				'container'      => false,
				'menu_class'     => 'menu footer__menu',
				'depth'          => 1,
				'fallback_cb'    => 'cs_default_menu',
			) );
			?>
		</div>

		<div class="footer__col">
			<h3 class="footer__title"><?php esc_html_e( 'Contact', 'credera' ); ?></h3>
			<ul class="footer__contact">
				<li><?php echo cs_icon( 'phone' ); // phpcs:ignore WordPress.Security.EscapeOutput ?> <a href="<?php echo esc_url( cs_phone_href() ); ?>"><?php echo esc_html( cs_opt( 'phone' ) ); ?></a></li>
				<li><?php echo cs_icon( 'mail' ); // phpcs:ignore WordPress.Security.EscapeOutput ?> <a href="<?php echo esc_url( 'mailto:' . cs_opt( 'email' ) ); ?>"><?php echo esc_html( cs_opt( 'email' ) ); ?></a></li>
				<li><?php echo cs_icon( 'pin' ); // phpcs:ignore WordPress.Security.EscapeOutput ?> <span><?php echo esc_html( cs_opt( 'address' ) ); ?></span></li>
			</ul>
		</div>

		<div class="footer__col">
			<h3 class="footer__title"><?php esc_html_e( 'Opening Hours', 'credera' ); ?></h3>
			<ul class="hours-list hours-list--light">
				<?php foreach ( cs_hours_lines() as $line ) : ?>
					<li><span><?php echo esc_html( $line['days'] ); ?></span><span><?php echo esc_html( $line['hours'] ); ?></span></li>
				<?php endforeach; ?>
			</ul>
		</div>
	</div>

	<div class="footer__bottom">
		<div class="container footer__bottom-inner">
			<p>&copy; <?php echo esc_html( wp_date( 'Y' ) . ' ' . cs_opt( 'business_name' ) ); ?>. <?php esc_html_e( 'All rights reserved.', 'credera' ); ?></p>
			<p class="footer__secure"><?php echo cs_icon( 'lock' ); // phpcs:ignore WordPress.Security.EscapeOutput ?> <?php esc_html_e( 'Secure online booking', 'credera' ); ?></p>
		</div>
	</div>
</footer>

<a class="call-fab" href="<?php echo esc_url( cs_phone_href() ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: phone */ __( 'Call us at %s', 'credera' ), cs_opt( 'phone' ) ) ); ?>">
	<?php echo cs_icon( 'phone' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
</a>

<?php wp_footer(); ?>
</body>
</html>
