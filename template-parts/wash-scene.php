<?php
/**
 * Animated car wash scene: a dirty car drives into the wash bay, gets
 * sprayed, foamed and brushed, then leaves clean and sparkling.
 * Pure SVG + CSS, no files to load. Decorative, so hidden from screen readers.
 *
 * @package Credera
 */

defined( 'ABSPATH' ) || exit;

// Car body outline, drawn facing left and mirrored to face right.
$cs_body = 'M10,185 L10,160 Q12,148 30,145 L70,140 L100,112 Q108,104 120,104 L175,104 Q188,104 198,114 L222,140 L248,146 Q258,149 258,162 L258,185 Q258,192 250,192 L222,192 A26,26 0 0 0 170,192 L90,192 A26,26 0 0 0 38,192 L18,192 Q10,192 10,185 Z';
?>
<div class="wash" aria-hidden="true">
	<svg class="wash__svg" viewBox="0 0 1200 240" preserveAspectRatio="xMidYMax meet" focusable="false">
		<defs>
			<clipPath id="cs-wash-body"><path d="<?php echo esc_attr( $cs_body ); ?>"/></clipPath>
			<clipPath id="cs-wash-brush-l"><rect x="462" y="78" width="30" height="128" rx="12"/></clipPath>
			<clipPath id="cs-wash-brush-r"><rect x="708" y="78" width="30" height="128" rx="12"/></clipPath>
			<linearGradient id="cs-wash-glass" x1="0" y1="0" x2="1" y2="1">
				<stop offset="0" stop-color="#2a5bb8"/>
				<stop offset="1" stop-color="#0b2447"/>
			</linearGradient>
		</defs>

		<!-- Road and wet floor -->
		<rect class="wash__road" x="0" y="212" width="1200" height="28"/>
		<line class="wash__kerb" x1="0" y1="212" x2="1200" y2="212"/>
		<ellipse class="wash__puddle" cx="600" cy="216" rx="190" ry="7"/>

		<!-- Gantry -->
		<rect class="wash__post" x="438" y="44" width="16" height="168" rx="3"/>
		<rect class="wash__post" x="746" y="44" width="16" height="168" rx="3"/>
		<rect class="wash__beam" x="426" y="40" width="348" height="22" rx="5"/>
		<rect class="wash__sign" x="525" y="6" width="150" height="34" rx="6"/>
		<text class="wash__sign-text" x="600" y="29" text-anchor="middle"><?php esc_html_e( 'CAR WASH', 'credera' ); ?></text>
		<?php for ( $cs_i = 0; $cs_i < 9; $cs_i++ ) : ?>
			<rect class="wash__nozzle" x="<?php echo esc_attr( 474 + $cs_i * 32 ); ?>" y="62" width="8" height="6" rx="1"/>
		<?php endfor; ?>

		<!-- Side brushes (behind the car) -->
		<g class="wash__brushes">
			<rect class="wash__brush" x="462" y="78" width="30" height="128" rx="12"/>
			<g clip-path="url(#cs-wash-brush-l)"><g class="wash__bristles">
				<?php for ( $cs_i = 0; $cs_i < 7; $cs_i++ ) : ?>
					<line x1="<?php echo esc_attr( 454 + $cs_i * 8 ); ?>" y1="78" x2="<?php echo esc_attr( 454 + $cs_i * 8 ); ?>" y2="206"/>
				<?php endfor; ?>
			</g></g>
			<rect class="wash__brush" x="708" y="78" width="30" height="128" rx="12"/>
			<g clip-path="url(#cs-wash-brush-r)"><g class="wash__bristles">
				<?php for ( $cs_i = 0; $cs_i < 7; $cs_i++ ) : ?>
					<line x1="<?php echo esc_attr( 700 + $cs_i * 8 ); ?>" y1="78" x2="<?php echo esc_attr( 700 + $cs_i * 8 ); ?>" y2="206"/>
				<?php endfor; ?>
			</g></g>
		</g>

		<!-- The car -->
		<g class="wash__car">
			<g transform="matrix(-1 0 0 1 268 0)">
				<path class="wash__body" d="<?php echo esc_attr( $cs_body ); ?>"/>
				<path class="wash__glass" d="M78,140 L102,116 Q106,111 114,111 L140,111 L140,140 Z"/>
				<path class="wash__glass" d="M148,111 L176,111 Q186,111 193,119 L212,140 L148,140 Z"/>
				<line class="wash__trim" x1="144" y1="108" x2="144" y2="186"/>
				<line class="wash__trim" x1="96" y1="160" x2="110" y2="160"/>
				<line class="wash__trim" x1="160" y1="160" x2="174" y2="160"/>
				<rect class="wash__headlight" x="10" y="156" width="12" height="8" rx="3"/>
				<rect class="wash__taillight" x="250" y="156" width="8" height="10" rx="2"/>
				<g class="wash__dirt" clip-path="url(#cs-wash-body)">
					<ellipse cx="40" cy="178" rx="34" ry="12"/>
					<ellipse cx="120" cy="186" rx="40" ry="10"/>
					<ellipse cx="210" cy="180" rx="44" ry="14"/>
					<ellipse cx="70" cy="158" rx="14" ry="6"/>
					<ellipse cx="185" cy="154" rx="18" ry="6"/>
					<ellipse cx="130" cy="108" rx="22" ry="5"/>
					<circle cx="236" cy="160" r="6"/>
					<circle cx="98" cy="172" r="5"/>
				</g>
			</g>

			<g transform="translate(72 192)"><g class="wash__wheel">
				<circle class="wash__tyre" r="20"/>
				<circle class="wash__rim" r="11"/>
				<path class="wash__spokes" d="M0,-11 V11 M-11,0 H11 M-8,-8 L8,8 M-8,8 L8,-8"/>
			</g></g>
			<g transform="translate(204 192)"><g class="wash__wheel">
				<circle class="wash__tyre" r="20"/>
				<circle class="wash__rim" r="11"/>
				<path class="wash__spokes" d="M0,-11 V11 M-11,0 H11 M-8,-8 L8,8 M-8,8 L8,-8"/>
			</g></g>

			<g class="wash__foam">
				<circle cx="30" cy="160" r="14"/><circle cx="52" cy="150" r="12"/><circle cx="76" cy="146" r="15"/>
				<circle cx="104" cy="124" r="13"/><circle cx="128" cy="110" r="14"/><circle cx="154" cy="112" r="12"/>
				<circle cx="176" cy="122" r="13"/><circle cx="200" cy="146" r="14"/><circle cx="226" cy="152" r="12"/>
				<circle cx="248" cy="164" r="13"/><circle cx="120" cy="150" r="10"/><circle cx="168" cy="160" r="11"/>
				<circle cx="44" cy="178" r="9"/><circle cx="236" cy="180" r="10"/><circle cx="140" cy="178" r="9"/>
			</g>

			<g class="wash__sparkles">
				<path d="M0,-12 L3,-3 L12,0 L3,3 L0,12 L-3,3 L-12,0 L-3,-3 Z" transform="translate(150 96)"/>
				<path d="M0,-9 L2,-2 L9,0 L2,2 L0,9 L-2,2 L-9,0 L-2,-2 Z" transform="translate(236 140)"/>
				<path d="M0,-10 L2.5,-2.5 L10,0 L2.5,2.5 L0,10 L-2.5,2.5 L-10,0 L-2.5,-2.5 Z" transform="translate(56 136)"/>
				<path d="M0,-7 L2,-2 L7,0 L2,2 L0,7 L-2,2 L-7,0 L-2,-2 Z" transform="translate(186 170)"/>
			</g>
		</g>

		<!-- Top roller brush (in front, rolls over the roof) -->
		<g transform="translate(600 76)"><g class="wash__roller">
			<circle class="wash__roller-core" r="24"/>
			<path class="wash__roller-bristles" d="M0,-26 V26 M-26,0 H26 M-18,-18 L18,18 M-18,18 L18,-18 M-10,-24 L10,24 M-24,-10 L24,10 M-24,10 L24,-10 M-10,24 L10,-24"/>
			<circle class="wash__roller-hub" r="6"/>
		</g></g>

		<!-- Water spray -->
		<g class="wash__water">
			<?php for ( $cs_i = 0; $cs_i < 17; $cs_i++ ) : ?>
				<line class="wash__drop" x1="<?php echo esc_attr( 470 + $cs_i * 16 ); ?>" y1="70" x2="<?php echo esc_attr( 470 + $cs_i * 16 ); ?>" y2="84" style="animation-delay:-<?php echo esc_attr( ( ( $cs_i * 7 ) % 10 ) / 10 * 0.7 ); ?>s"/>
			<?php endfor; ?>
		</g>
	</svg>
</div>
