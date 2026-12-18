<?php
/**
 * Default page template.
 *
 * @package Credera
 */

defined( 'ABSPATH' ) || exit;

get_header();

while ( have_posts() ) :
	the_post();
	?>
	<div class="page-hero">
		<div class="container">
			<?php the_title( '<h1 class="page-hero__title">', '</h1>' ); ?>
		</div>
	</div>
	<div class="container content-narrow">
		<article id="post-<?php the_ID(); ?>" <?php post_class( 'entry entry--page' ); ?>>
			<div class="entry__content">
				<?php
				the_content();
				wp_link_pages();
				?>
			</div>
		</article>
	</div>
	<?php
endwhile;

get_footer();
