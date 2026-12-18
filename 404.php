<?php
/**
 * 404 page.
 *
 * @package Credera
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<section class="section error-404">
	<div class="container content-narrow">
		<p class="error-404__code">404</p>
		<h1 class="section__title"><?php esc_html_e( 'This page took a wrong turn', 'credera' ); ?></h1>
		<p><?php esc_html_e( 'The page you are looking for does not exist. Head back home or book your wash.', 'credera' ); ?></p>
		<p class="error-404__actions">
			<a class="btn btn--primary" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Back to Home', 'credera' ); ?></a>
			<a class="btn btn--outline" href="<?php echo esc_url( cs_anchor( 'book' ) ); ?>"><?php esc_html_e( 'Book Your Slot', 'credera' ); ?></a>
		</p>
	</div>
</section>
<?php
get_footer();
