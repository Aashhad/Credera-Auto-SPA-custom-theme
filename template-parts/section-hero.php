<?php
/**
 * Hero section.
 *
 * @package Credera
 */

defined( 'ABSPATH' ) || exit;

$cs_hero_img   = cs_opt( 'hero_image' );
$cs_hero_video = cs_opt( 'hero_video' );
$cs_video_type = $cs_hero_video ? wp_check_filetype( $cs_hero_video ) : array( 'type' => '' );
$cs_packages   = cs_get_packages();
?>
<section class="hero" id="home">
	<?php if ( $cs_hero_video ) : ?>
		<video class="hero__bg hero__video" autoplay muted loop playsinline preload="auto" aria-hidden="true"<?php echo $cs_hero_img ? ' poster="' . esc_url( $cs_hero_img ) . '"' : ''; // phpcs:ignore WordPress.Security.EscapeOutput ?>>
			<source src="<?php echo esc_url( $cs_hero_video ); ?>"<?php echo $cs_video_type['type'] ? ' type="' . esc_attr( $cs_video_type['type'] ) . '"' : ''; // phpcs:ignore WordPress.Security.EscapeOutput ?>>
		</video>
	<?php elseif ( $cs_hero_img ) : ?>
		<img class="hero__bg" src="<?php echo esc_url( $cs_hero_img ); ?>" alt="" fetchpriority="high">
	<?php endif; ?>
	<div class="hero__bubbles" aria-hidden="true"><span></span><span></span><span></span><span></span><span></span></div>

	<div class="container hero__inner">
		<div class="hero__content">
			<?php if ( cs_opt( 'hero_eyebrow' ) ) : ?>
				<p class="eyebrow eyebrow--light"><?php echo cs_icon( 'pin' ); // phpcs:ignore WordPress.Security.EscapeOutput ?> <?php echo esc_html( cs_opt( 'hero_eyebrow' ) ); ?></p>
			<?php endif; ?>
			<h1 class="hero__title"><?php echo esc_html( cs_opt( 'hero_title' ) ); ?></h1>
			<?php if ( cs_opt( 'hero_text' ) ) : ?>
				<p class="hero__text"><?php echo esc_html( cs_opt( 'hero_text' ) ); ?></p>
			<?php endif; ?>
			<div class="hero__actions">
				<a class="btn btn--light btn--lg" href="#book"><?php echo cs_icon( 'calendar' ); // phpcs:ignore WordPress.Security.EscapeOutput ?> <?php esc_html_e( 'Book Your Slot', 'credera' ); ?></a>
				<a class="btn btn--ghost btn--lg" href="<?php echo esc_url( cs_phone_href() ); ?>"><?php echo cs_icon( 'phone' ); // phpcs:ignore WordPress.Security.EscapeOutput ?> <?php echo esc_html( cs_opt( 'phone' ) ); ?></a>
			</div>
			<?php
			$cs_trust = array_filter( array(
				'shield'  => cs_opt( 'hero_trust_1' ),
				'sparkle' => cs_opt( 'hero_trust_2' ),
				'clock'   => cs_opt( 'hero_trust_3' ),
			) );
			?>
			<?php if ( $cs_trust ) : ?>
				<ul class="hero__trust">
					<?php foreach ( $cs_trust as $cs_icon_name => $cs_trust_text ) : ?>
						<li><?php echo cs_icon( $cs_icon_name ); // phpcs:ignore WordPress.Security.EscapeOutput ?> <?php echo esc_html( $cs_trust_text ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>

		<?php if ( $cs_packages ) : ?>
			<aside class="hero__card" aria-label="<?php esc_attr_e( 'Our prices', 'credera' ); ?>">
				<?php if ( cs_opt( 'hero_card_title' ) ) : ?>
					<h2 class="hero__card-title"><?php echo esc_html( cs_opt( 'hero_card_title' ) ); ?></h2>
				<?php endif; ?>
				<ul class="price-list">
					<?php foreach ( $cs_packages as $cs_pkg ) : ?>
						<li>
							<span class="price-list__name"><?php echo esc_html( $cs_pkg['name'] ); ?></span>
							<span class="price-list__price"><?php echo esc_html( cs_money( $cs_pkg['price'] ) ); ?></span>
						</li>
					<?php endforeach; ?>
				</ul>
				<a class="btn btn--primary btn--block" href="#packages"><?php esc_html_e( 'Compare Packages', 'credera' ); ?> <?php echo cs_icon( 'arrow' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></a>
			</aside>
		<?php endif; ?>
	</div>

	<?php get_template_part( 'template-parts/wash', 'scene' ); ?>
</section>
