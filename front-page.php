<?php
/**
 * Homepage: hero, packages, how it works, booking form, location.
 *
 * @package Credera
 */

defined( 'ABSPATH' ) || exit;

get_header();

get_template_part( 'template-parts/section', 'hero' );
get_template_part( 'template-parts/section', 'packages' );
get_template_part( 'template-parts/section', 'process' );
get_template_part( 'template-parts/section', 'booking' );
get_template_part( 'template-parts/section', 'location' );

get_footer();
