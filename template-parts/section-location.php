<?php
/**
 * Location & contact details with map.
 *
 * @package Credera
 */

defined( 'ABSPATH' ) || exit;

$cs_address = cs_opt( 'address' );
$cs_map     = 'https://maps.google.com/maps?q=' . rawurlencode( $cs_address ) . '&output=embed';
$cs_dir     = 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode( $cs_address );
?>
<section class="section" id="location">
	<div class="container">
		<?php cs_section_head( 'location' ); ?>

		<div class="location">
			<div class="location__card">
				<ul class="contact-list">
					<li>
						<span class="contact-list__icon"><?php echo cs_icon( 'pin' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
						<span><strong><?php esc_html_e( 'Address', 'credera' ); ?></strong><?php echo esc_html( $cs_address ); ?></span>
					</li>
					<li>
						<span class="contact-list__icon"><?php echo cs_icon( 'phone' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
						<span><strong><?php esc_html_e( 'Phone', 'credera' ); ?></strong><a href="<?php echo esc_url( cs_phone_href() ); ?>"><?php echo esc_html( cs_opt( 'phone' ) ); ?></a></span>
					</li>
					<li>
						<span class="contact-list__icon"><?php echo cs_icon( 'mail' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
						<span><strong><?php esc_html_e( 'Email', 'credera' ); ?></strong><a href="<?php echo esc_url( 'mailto:' . cs_opt( 'email' ) ); ?>"><?php echo esc_html( cs_opt( 'email' ) ); ?></a></span>
					</li>
					<li>
						<span class="contact-list__icon"><?php echo cs_icon( 'clock' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
						<span><strong><?php esc_html_e( 'Hours', 'credera' ); ?></strong>
							<?php foreach ( cs_hours_lines() as $cs_line ) : ?>
								<span class="contact-list__line"><?php echo esc_html( $cs_line['days'] . ': ' . $cs_line['hours'] ); ?></span>
							<?php endforeach; ?>
						</span>
					</li>
				</ul>
				<div class="location__actions">
					<a class="btn btn--primary" href="<?php echo esc_url( $cs_dir ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get Directions', 'credera' ); ?></a>
					<a class="btn btn--outline" href="<?php echo esc_url( cs_phone_href() ); ?>"><?php esc_html_e( 'Call Now', 'credera' ); ?></a>
				</div>
			</div>
			<div class="location__map">
				<iframe width="600" height="450" src="<?php echo esc_url( $cs_map ); ?>" title="<?php echo esc_attr( sprintf( /* translators: %s: street address. */ __( 'Map showing %s', 'credera' ), $cs_address ) ); ?>" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe>
			</div>
		</div>
	</div>
</section>
