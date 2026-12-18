<?php
/**
 * Feedback form (rendered by the [credera_feedback] shortcode). Plain form posted to
 * admin-post.php; the star rating is radio buttons styled with CSS, so no JavaScript is needed.
 *
 * @package Credera
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only display values.
$cs_fb_id   = cs_feedback_booking_from_request( isset( $_GET['fb'] ) ? wp_unslash( $_GET['fb'] ) : 0, isset( $_GET['k'] ) ? wp_unslash( $_GET['k'] ) : '' );
$cs_result  = isset( $_GET['feedback'] ) ? sanitize_key( wp_unslash( $_GET['feedback'] ) ) : '';
$cs_pre     = isset( $_GET['rating'] ) ? absint( $_GET['rating'] ) : 0;
// phpcs:enable
$cs_booking = $cs_fb_id ? cs_booking_data( $cs_fb_id ) : null;
$cs_prev    = $cs_fb_id ? cs_feedback_for_booking( $cs_fb_id ) : 0;
if ( $cs_prev ) {
	$cs_pre     = $cs_pre ? $cs_pre : (int) get_post_meta( $cs_prev, '_cs_rating', true );
	$cs_prev_tx = get_post_field( 'post_content', $cs_prev );
}
$cs_pre = $cs_pre >= 1 && $cs_pre <= 5 ? $cs_pre : 0;

$cs_errors = array(
	'expired' => __( 'Your session expired. Please send the form again.', 'credera' ),
	'blocked' => __( 'Too many attempts. Please try again later or call us.', 'credera' ),
	'invalid' => __( 'Please choose a rating and fill in your name and a valid email.', 'credera' ),
	'error'   => __( 'Something went wrong. Please try again or call us.', 'credera' ),
);
$cs_labels = array(
	1 => __( 'Poor', 'credera' ),
	2 => __( 'Fair', 'credera' ),
	3 => __( 'Good', 'credera' ),
	4 => __( 'Very good', 'credera' ),
	5 => __( 'Excellent', 'credera' ),
);
?>
<div class="feedback" id="feedback">
	<?php if ( 'thanks' === $cs_result ) : ?>
		<div class="alert alert--success feedback__thanks" role="status">
			<strong><?php esc_html_e( 'Thank you for your feedback!', 'credera' ); ?></strong>
			<?php esc_html_e( 'It helps us keep every wash spotless. We read every message.', 'credera' ); ?>
		</div>
		<p><a class="btn btn--primary" href="<?php echo esc_url( cs_anchor( 'book' ) ); ?>"><?php echo cs_icon( 'calendar' ); // phpcs:ignore WordPress.Security.EscapeOutput ?> <?php esc_html_e( 'Book your next wash', 'credera' ); ?></a></p>
	<?php else : ?>

		<?php if ( isset( $cs_errors[ $cs_result ] ) ) : ?>
			<div class="alert alert--error" role="alert"><?php echo esc_html( $cs_errors[ $cs_result ] ); ?></div>
		<?php endif; ?>

		<?php if ( $cs_booking ) : ?>
			<?php list( $cs_dl, $cs_tl ) = cs_booking_labels( $cs_booking ); ?>
			<p class="feedback__visit">
				<?php
				/* translators: 1: customer name, 2: package, 3: date. */
				echo esc_html( sprintf( __( 'Hi %1$s – how was your %2$s on %3$s?', 'credera' ), $cs_booking['name'], $cs_booking['package_name'], $cs_dl ) );
				?>
				<?php if ( $cs_prev ) : ?>
					<br><small><?php esc_html_e( 'You already left feedback for this visit. Sending again will update it.', 'credera' ); ?></small>
				<?php endif; ?>
			</p>
		<?php else : ?>
			<p class="feedback__visit"><?php esc_html_e( 'Tell us how we did. Your feedback goes straight to our team.', 'credera' ); ?></p>
		<?php endif; ?>

		<form class="feedback-form booking-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="cs_feedback">
			<input type="hidden" name="cs_ts" value="<?php echo esc_attr( cs_form_timestamp() ); ?>">
			<?php wp_nonce_field( 'cs_feedback', 'cs_feedback_nonce' ); ?>
			<?php if ( $cs_booking ) : ?>
				<input type="hidden" name="fb" value="<?php echo esc_attr( $cs_fb_id ); ?>">
				<input type="hidden" name="k" value="<?php echo esc_attr( cs_feedback_key( $cs_fb_id ) ); ?>">
			<?php endif; ?>
			<div class="hp-field" aria-hidden="true">
				<label for="cs-fb-website">Website</label>
				<input type="text" id="cs-fb-website" name="cs_website" value="" tabindex="-1" autocomplete="off">
			</div>

			<fieldset class="stars-field">
				<legend class="field__label"><?php esc_html_e( 'Your rating', 'credera' ); ?> <abbr title="<?php esc_attr_e( 'required', 'credera' ); ?>">*</abbr></legend>
				<div class="stars">
					<?php for ( $cs_i = 5; $cs_i >= 1; $cs_i-- ) : // Reversed so CSS can light up the chosen star and those before it. ?>
						<input type="radio" id="cs-star-<?php echo esc_attr( $cs_i ); ?>" name="cs_rating" value="<?php echo esc_attr( $cs_i ); ?>" <?php checked( $cs_pre, $cs_i ); ?> required>
						<label for="cs-star-<?php echo esc_attr( $cs_i ); ?>" title="<?php echo esc_attr( $cs_labels[ $cs_i ] ); ?>">
							<span aria-hidden="true">★</span>
							<span class="screen-reader-text"><?php echo esc_html( sprintf( /* translators: 1: stars, 2: label. */ _n( '%1$d star – %2$s', '%1$d stars – %2$s', $cs_i, 'credera' ), $cs_i, $cs_labels[ $cs_i ] ) ); ?></span>
						</label>
					<?php endfor; ?>
				</div>
			</fieldset>

			<?php if ( ! $cs_booking ) : ?>
				<div class="field-grid">
					<div class="field">
						<label for="cs-fb-name"><?php esc_html_e( 'Your name', 'credera' ); ?> <abbr title="<?php esc_attr_e( 'required', 'credera' ); ?>">*</abbr></label>
						<input type="text" id="cs-fb-name" name="cs_name" autocomplete="name" maxlength="80" required>
					</div>
					<div class="field">
						<label for="cs-fb-email"><?php esc_html_e( 'Email', 'credera' ); ?> <abbr title="<?php esc_attr_e( 'required', 'credera' ); ?>">*</abbr></label>
						<input type="email" id="cs-fb-email" name="cs_email" autocomplete="email" maxlength="120" required>
					</div>
				</div>
			<?php endif; ?>

			<div class="field">
				<label for="cs-fb-message"><?php esc_html_e( 'Tell us more (optional)', 'credera' ); ?></label>
				<textarea id="cs-fb-message" name="cs_message" rows="5" maxlength="2000" placeholder="<?php esc_attr_e( 'What did you like? What could we do better?', 'credera' ); ?>"><?php echo esc_textarea( isset( $cs_prev_tx ) ? $cs_prev_tx : '' ); ?></textarea>
			</div>

			<button type="submit" class="btn btn--primary"><?php esc_html_e( 'Send feedback', 'credera' ); ?></button>
		</form>
	<?php endif; ?>
</div>
