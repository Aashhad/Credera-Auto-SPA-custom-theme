<?php
/**
 * Main fallback template (blog / archives).
 *
 * @package Credera
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<div class="page-hero">
	<div class="container">
		<h1 class="page-hero__title">
			<?php
			if ( is_home() && ! is_front_page() ) {
				single_post_title();
			} elseif ( is_search() ) {
				/* translators: %s: search query. */
				printf( esc_html__( 'Search results for "%s"', 'credera' ), esc_html( get_search_query() ) );
			} elseif ( is_archive() ) {
				echo esc_html( wp_strip_all_tags( get_the_archive_title() ) );
			} else {
				esc_html_e( 'Latest News', 'credera' );
			}
			?>
		</h1>
	</div>
</div>

<div class="container content-layout">
	<div class="content-main">
		<?php if ( have_posts() ) : ?>
			<?php
			while ( have_posts() ) :
				the_post();
				get_template_part( 'template-parts/content' );
			endwhile;
			the_posts_pagination( array( 'mid_size' => 1 ) );
			?>
		<?php else : ?>
			<p><?php esc_html_e( 'Nothing found here yet.', 'credera' ); ?></p>
		<?php endif; ?>
	</div>
	<?php get_sidebar(); ?>
</div>
<?php
get_footer();
