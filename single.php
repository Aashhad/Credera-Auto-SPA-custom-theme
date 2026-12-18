<?php
/**
 * Single post.
 *
 * @package Credera
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<div class="container content-layout content-layout--single">
	<div class="content-main">
		<?php
		while ( have_posts() ) :
			the_post();
			get_template_part( 'template-parts/content' );
		endwhile;
		?>
	</div>
	<?php get_sidebar(); ?>
</div>
<?php
get_footer();
