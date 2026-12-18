<?php
/**
 * How it works.
 *
 * @package Credera
 */

defined( 'ABSPATH' ) || exit;

$cs_steps = array();
foreach ( array( 1 => 'car', 2 => 'calendar', 3 => 'sparkle' ) as $cs_n => $cs_icon_name ) {
	$cs_title = cs_opt( 'step_' . $cs_n . '_title' );
	if ( $cs_title ) {
		$cs_steps[] = array( 'icon' => $cs_icon_name, 'title' => $cs_title, 'text' => cs_opt( 'step_' . $cs_n . '_text' ) );
	}
}
?>
<section class="section section--tint" id="process">
	<div class="container">
		<?php cs_section_head( 'process' ); ?>
		<?php if ( $cs_steps ) : ?>
		<ol class="steps">
			<?php foreach ( $cs_steps as $cs_i => $cs_step ) : ?>
				<li class="step">
					<span class="step__num"><?php echo esc_html( $cs_i + 1 ); ?></span>
					<span class="step__icon"><?php echo cs_icon( $cs_step['icon'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
					<h3 class="step__title"><?php echo esc_html( $cs_step['title'] ); ?></h3>
					<?php if ( $cs_step['text'] ) : ?>
						<p><?php echo esc_html( $cs_step['text'] ); ?></p>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ol>
		<?php endif; ?>
	</div>
</section>
