<?php
/**
 * Post card / single post content.
 *
 * @package Credera
 */

defined( 'ABSPATH' ) || exit;
?>
<article id="post-<?php the_ID(); ?>" <?php post_class( 'entry' ); ?>>
	<?php if ( has_post_thumbnail() && ! is_singular() ) : ?>
		<a class="entry__thumb" href="<?php the_permalink(); ?>"><?php the_post_thumbnail( 'medium_large' ); ?></a>
	<?php endif; ?>
	<header class="entry__header">
		<?php if ( is_singular() ) : ?>
			<?php the_title( '<h1 class="entry__title">', '</h1>' ); ?>
		<?php else : ?>
			<?php the_title( '<h2 class="entry__title"><a href="' . esc_url( get_permalink() ) . '">', '</a></h2>' ); ?>
		<?php endif; ?>
		<?php if ( 'post' === get_post_type() ) : ?>
			<p class="entry__meta"><time datetime="<?php echo esc_attr( get_the_date( 'c' ) ); ?>"><?php echo esc_html( get_the_date() ); ?></time></p>
		<?php endif; ?>
	</header>
	<div class="entry__content">
		<?php
		if ( is_singular() ) {
			the_content();
			wp_link_pages();
		} else {
			the_excerpt();
		}
		?>
	</div>
</article>
