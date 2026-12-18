<?php
/**
 * Packages section (managed in wp-admin → Packages).
 *
 * @package Credera
 */

defined( 'ABSPATH' ) || exit;

$cs_packages = cs_get_packages();
?>
<section class="section" id="packages">
	<div class="container">
		<header class="section__head">
			<?php cs_section_head( 'packages' ); ?>
		</header>

		<?php if ( $cs_packages ) : ?>
			<div class="vtype-switch" role="radiogroup" aria-label="<?php esc_attr_e( 'Show prices for', 'credera' ); ?>">
				<span class="vtype-switch__label" aria-hidden="true"><?php esc_html_e( 'Prices for:', 'credera' ); ?></span>
				<?php $cs_first = true; foreach ( cs_vehicle_types() as $cs_key => $cs_type ) : ?>
					<button type="button" class="vtype-switch__btn" role="radio" aria-checked="<?php echo $cs_first ? 'true' : 'false'; ?>" data-vtype="<?php echo esc_attr( $cs_key ); ?>" data-pct="<?php echo esc_attr( $cs_type['pct'] ); ?>" data-duration="<?php echo esc_attr( cs_vehicle_duration_label( $cs_key ) ); ?>" title="<?php echo esc_attr( $cs_type['hint'] ); ?>">
						<?php echo esc_html( $cs_type['label'] ); ?>
						<?php if ( $cs_type['pct'] ) : ?><small>+<?php echo esc_html( $cs_type['pct'] ); ?>%</small><?php endif; ?>
					</button>
				<?php $cs_first = false; endforeach; ?>
			</div>
			<div class="packages">
				<?php foreach ( $cs_packages as $cs_pkg ) : ?>
					<article class="package<?php echo $cs_pkg['featured'] ? ' package--featured' : ''; ?>">
						<?php if ( $cs_pkg['featured'] ) : ?>
							<span class="package__badge"><?php esc_html_e( 'Most Popular', 'credera' ); ?></span>
						<?php endif; ?>
						<h3 class="package__name"><?php echo esc_html( $cs_pkg['name'] ); ?></h3>
						<?php if ( $cs_pkg['desc'] ) : ?>
							<p class="package__desc"><?php echo esc_html( $cs_pkg['desc'] ); ?></p>
						<?php endif; ?>
						<p class="package__price">
							<span class="package__amount" data-base="<?php echo esc_attr( $cs_pkg['price'] ); ?>"><?php echo esc_html( cs_money( $cs_pkg['price'] ) ); ?></span>
							<span class="package__duration"><?php echo cs_icon( 'clock' ); // phpcs:ignore WordPress.Security.EscapeOutput ?> <span class="package__time"><?php echo esc_html( cs_vehicle_duration_label( '' ) ); ?></span></span>
						</p>
						<?php if ( $cs_pkg['features'] ) : ?>
							<ul class="package__features">
								<?php foreach ( $cs_pkg['features'] as $cs_feature ) : ?>
									<li><?php echo cs_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput ?> <span><?php echo esc_html( $cs_feature ); ?></span></li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>
						<a class="btn <?php echo $cs_pkg['featured'] ? 'btn--light' : 'btn--primary'; ?> btn--block package__cta" href="#book" data-book-package="<?php echo esc_attr( $cs_pkg['id'] ); ?>">
							<?php esc_html_e( 'Book This Package', 'credera' ); ?>
						</a>
					</article>
				<?php endforeach; ?>
			</div>
		<?php else : ?>
			<p class="notice"><?php esc_html_e( 'Packages are coming soon. Please call us for pricing.', 'credera' ); ?></p>
		<?php endif; ?>
	</div>
</section>
