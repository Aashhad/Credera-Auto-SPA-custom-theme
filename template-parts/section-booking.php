<?php
/**
 * Booking / contact form. Works with JavaScript (AJAX, live slots) and without (admin-post fallback).
 *
 * @package Credera
 */

defined( 'ABSPATH' ) || exit;

$cs_packages = cs_get_packages();
list( $cs_min, $cs_max ) = cs_booking_date_bounds();

// Result of a no-JS submission. Only whitelisted values are ever displayed.
// phpcs:disable WordPress.Security.NonceVerification.Recommended
$cs_result = isset( $_GET['booking'] ) ? sanitize_key( wp_unslash( $_GET['booking'] ) ) : '';
$cs_ref    = isset( $_GET['ref'] ) ? substr( preg_replace( '/[^A-Z0-9-]/', '', strtoupper( sanitize_text_field( wp_unslash( $_GET['ref'] ) ) ) ), 0, 12 ) : '';
$cs_code   = isset( $_GET['code'] ) ? sanitize_key( wp_unslash( $_GET['code'] ) ) : '';
$cs_pre    = isset( $_GET['package'] ) ? absint( $_GET['package'] ) : 0;
// phpcs:enable
$cs_methods = cs_pay_methods();
$cs_deposit = cs_deposit_per_slot();
?>
<section class="section section--book" id="book">
	<div class="container book">
		<div class="book__info">
			<?php if ( cs_opt( 'book_eyebrow' ) ) : ?>
				<p class="eyebrow eyebrow--light"><?php echo esc_html( cs_opt( 'book_eyebrow' ) ); ?></p>
			<?php endif; ?>
			<?php if ( cs_opt( 'book_title' ) ) : ?>
				<h2 class="section__title section__title--light"><?php echo esc_html( cs_opt( 'book_title' ) ); ?></h2>
			<?php endif; ?>
			<?php if ( cs_opt( 'book_lead' ) ) : ?>
				<p class="book__lead"><?php echo esc_html( cs_opt( 'book_lead' ) ); ?></p>
			<?php endif; ?>

			<a class="call-card" href="<?php echo esc_url( cs_phone_href() ); ?>">
				<span class="call-card__icon"><?php echo cs_icon( 'phone' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
				<span>
					<span class="call-card__label"><?php esc_html_e( 'Prefer to book by phone?', 'credera' ); ?></span>
					<span class="call-card__number"><?php echo esc_html( cs_opt( 'phone' ) ); ?></span>
				</span>
			</a>

			<ul class="hours-list hours-list--light">
				<?php foreach ( cs_hours_lines() as $cs_line ) : ?>
					<li><span><?php echo esc_html( $cs_line['days'] ); ?></span><span><?php echo esc_html( $cs_line['hours'] ); ?></span></li>
				<?php endforeach; ?>
			</ul>

			<p class="book__secure"><?php echo cs_icon( 'lock' ); // phpcs:ignore WordPress.Security.EscapeOutput ?> <?php esc_html_e( 'Your details are kept private and only used for your appointment.', 'credera' ); ?></p>
		</div>

		<div class="book__card">
			<?php if ( 'success' === $cs_result && $cs_ref ) : ?>
				<div class="alert alert--success" role="status">
					<strong><?php esc_html_e( 'Your slot is booked!', 'credera' ); ?></strong>
					<?php
					/* translators: %s: booking reference. */
					printf( esc_html__( 'Booking reference: %s. A confirmation has been sent to your email.', 'credera' ), '<strong>' . esc_html( $cs_ref ) . '</strong>' );
					$cs_done = cs_find_booking_by_ref( $cs_ref );
					$cs_done = $cs_done ? cs_booking_data( $cs_done ) : null;
					if ( $cs_done && $cs_done['paid'] ) {
						echo '<br>' . esc_html( implode( ' · ', cs_booking_money_lines( $cs_done ) ) );
					}
					?>
				</div>
			<?php elseif ( 'error' === $cs_result ) : ?>
				<div class="alert alert--error" role="alert"><?php echo esc_html( cs_booking_error_message( $cs_code ) ); ?></div>
			<?php endif; ?>

			<?php if ( ! $cs_packages ) : ?>
				<p class="notice"><?php esc_html_e( 'Online booking is temporarily unavailable. Please call us.', 'credera' ); ?></p>
			<?php else : ?>
			<form id="cs-booking-form" class="booking-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" novalidate>
				<input type="hidden" name="action" value="cs_book">
				<input type="hidden" name="cs_ts" value="<?php echo esc_attr( cs_form_timestamp() ); ?>">
				<?php wp_nonce_field( 'cs_booking_submit', 'cs_booking_nonce' ); ?>

				<!-- Honeypot: leave empty. -->
				<div class="hp-field" aria-hidden="true">
					<label for="cs_website">Website</label>
					<input type="text" id="cs_website" name="cs_website" value="" tabindex="-1" autocomplete="off">
				</div>

				<fieldset class="form-step">
					<legend class="form-step__title"><span>1</span> <?php esc_html_e( 'Choose your vehicle & package', 'credera' ); ?></legend>
					<p class="field__label" id="cs-vtype-label"><?php esc_html_e( 'Vehicle type', 'credera' ); ?> <abbr title="<?php esc_attr_e( 'required', 'credera' ); ?>">*</abbr></p>
					<div class="vtype-options" role="radiogroup" aria-labelledby="cs-vtype-label">
						<?php $cs_first = true; foreach ( cs_vehicle_types() as $cs_key => $cs_type ) : ?>
							<label class="vtype-option">
								<input type="radio" name="cs_vehicle_type" value="<?php echo esc_attr( $cs_key ); ?>" data-pct="<?php echo esc_attr( $cs_type['pct'] ); ?>" data-duration="<?php echo esc_attr( cs_vehicle_duration_label( $cs_key ) ); ?>" required <?php checked( $cs_first ); ?>>
								<span class="vtype-option__body">
									<span class="vtype-option__name"><?php echo esc_html( $cs_type['label'] ); ?></span>
									<span class="vtype-option__hint"><?php echo esc_html( $cs_type['hint'] ); ?></span>
									<span class="vtype-option__pct"><?php echo esc_html( ( $cs_type['pct'] ? '+' . $cs_type['pct'] . '%' : __( 'Base price', 'credera' ) ) . ' · ' . cs_vehicle_duration_label( $cs_key ) ); ?></span>
								</span>
							</label>
						<?php $cs_first = false; endforeach; ?>
					</div>
					<p class="field__label" id="cs-pkg-label"><?php esc_html_e( 'Package', 'credera' ); ?> <abbr title="<?php esc_attr_e( 'required', 'credera' ); ?>">*</abbr></p>
					<div class="pkg-options" role="radiogroup" aria-labelledby="cs-pkg-label">
						<?php foreach ( $cs_packages as $cs_pkg ) : ?>
							<label class="pkg-option">
								<input type="radio" name="cs_package" value="<?php echo esc_attr( $cs_pkg['id'] ); ?>" data-price="<?php echo esc_attr( $cs_pkg['price'] ); ?>" required <?php checked( $cs_pre, $cs_pkg['id'] ); ?>>
								<span class="pkg-option__body">
									<span class="pkg-option__name"><?php echo esc_html( $cs_pkg['name'] ); ?></span>
									<span class="pkg-option__price" data-base="<?php echo esc_attr( $cs_pkg['price'] ); ?>"><?php echo esc_html( cs_money( $cs_pkg['price'] ) ); ?></span>
								</span>
							</label>
						<?php endforeach; ?>
					</div>
				</fieldset>

				<fieldset class="form-step">
					<legend class="form-step__title"><span>2</span> <?php esc_html_e( 'Pick a date & time', 'credera' ); ?></legend>
					<div class="field">
						<label for="cs-date"><?php esc_html_e( 'Date', 'credera' ); ?> <abbr title="<?php esc_attr_e( 'required', 'credera' ); ?>">*</abbr></label>
						<input type="date" id="cs-date" name="cs_date" required
							min="<?php echo esc_attr( $cs_min->format( 'Y-m-d' ) ); ?>"
							max="<?php echo esc_attr( $cs_max->format( 'Y-m-d' ) ); ?>">
					</div>
					<div class="field">
						<span class="field__label" id="cs-time-label"><?php esc_html_e( 'Time slot(s)', 'credera' ); ?> <abbr title="<?php esc_attr_e( 'required', 'credera' ); ?>">*</abbr></span>
						<p class="field__hint"><?php esc_html_e( 'Times shown fit your vehicle: sedans and SUVs take about 30 minutes, trucks about 1.5 hours. Booking more than one car? Pick a slot for each, or pick one slot and choose how many cars.', 'credera' ); ?></p>
						<div id="cs-slots" class="slots" aria-labelledby="cs-time-label" aria-live="polite">
							<?php /* No-JS fallback; replaced by live availability when JavaScript runs. */ ?>
							<select name="cs_time[]" aria-labelledby="cs-time-label" multiple size="5" required>
								<?php foreach ( cs_all_slot_times() as $cs_t ) : ?>
									<option value="<?php echo esc_attr( $cs_t ); ?>"><?php echo esc_html( cs_format_time( $cs_t ) ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
					</div>
				</fieldset>

				<fieldset class="form-step">
					<legend class="form-step__title"><span>3</span> <?php esc_html_e( 'Your details', 'credera' ); ?></legend>
					<div class="field-grid">
						<div class="field">
							<label for="cs-name"><?php esc_html_e( 'Full name', 'credera' ); ?> <abbr title="<?php esc_attr_e( 'required', 'credera' ); ?>">*</abbr></label>
							<input type="text" id="cs-name" name="cs_name" autocomplete="name" maxlength="80" required>
						</div>
						<div class="field">
							<label for="cs-phone"><?php esc_html_e( 'Phone', 'credera' ); ?> <abbr title="<?php esc_attr_e( 'required', 'credera' ); ?>">*</abbr></label>
							<input type="tel" id="cs-phone" name="cs_phone" autocomplete="tel" maxlength="25" placeholder="(713) 000-0000" required>
						</div>
						<div class="field">
							<label for="cs-email"><?php esc_html_e( 'Email', 'credera' ); ?> <abbr title="<?php esc_attr_e( 'required', 'credera' ); ?>">*</abbr></label>
							<input type="email" id="cs-email" name="cs_email" autocomplete="email" maxlength="100" required>
						</div>
						<div class="field">
							<label for="cs-vehicle"><?php esc_html_e( 'Vehicle (make & model)', 'credera' ); ?></label>
							<input type="text" id="cs-vehicle" name="cs_vehicle" maxlength="100" placeholder="<?php esc_attr_e( 'e.g. Toyota Camry', 'credera' ); ?>">
						</div>
					</div>
					<div class="field">
						<label for="cs-notes"><?php esc_html_e( 'Notes (optional)', 'credera' ); ?></label>
						<textarea id="cs-notes" name="cs_notes" rows="3" maxlength="500" placeholder="<?php esc_attr_e( 'Anything we should know?', 'credera' ); ?>"></textarea>
					</div>
				</fieldset>

				<?php if ( $cs_methods ) : ?>
				<fieldset class="form-step">
					<legend class="form-step__title"><span>4</span> <?php esc_html_e( 'Pay the advance', 'credera' ); ?></legend>
					<p class="field__hint">
						<?php
						/* translators: %s: advance per car. */
						printf( esc_html__( 'Secure your booking with a %s advance per car (one per slot booked). The rest is paid at the station after your service.', 'credera' ), esc_html( cs_money( $cs_deposit ) ) );
						?>
					</p>
					<div class="pay-options">
						<?php $cs_first = true; foreach ( $cs_methods as $cs_key => $cs_label ) : ?>
							<label class="pay-option">
								<input type="radio" name="cs_pay_method" value="<?php echo esc_attr( $cs_key ); ?>" required <?php checked( $cs_first ); ?>>
								<span class="pay-option__body">
									<span class="pay-option__name"><?php echo esc_html( $cs_label ); ?></span>
									<span class="pay-option__brands"><?php echo esc_html( array( 'stripe' => 'Visa · Mastercard · Amex · Apple Pay', 'paypal' => 'PayPal balance, bank or card', 'test' => 'Fake checkout · no real money' )[ $cs_key ] ); ?></span>
								</span>
							</label>
						<?php $cs_first = false; endforeach; ?>
					</div>
				</fieldset>
				<?php else : ?>
				<p class="alert alert--error" role="alert"><?php esc_html_e( 'Online booking is unavailable right now. Please call us to book.', 'credera' ); ?></p>
				<?php endif; ?>

				<div id="cs-pay-summary" class="pay-summary" aria-live="polite" hidden></div>

				<div class="form-status" role="status" aria-live="polite"></div>

				<button type="submit" class="btn btn--primary btn--lg btn--block" <?php disabled( ! $cs_methods ); ?>>
					<?php echo cs_icon( $cs_methods ? 'lock' : 'calendar' ); // phpcs:ignore WordPress.Security.EscapeOutput ?> <?php $cs_methods ? esc_html_e( 'Continue to Payment', 'credera' ) : esc_html_e( 'Confirm Booking', 'credera' ); ?>
				</button>
				<?php if ( $cs_methods ) : ?>
					<button type="submit" name="cs_intent" value="cart" class="btn btn--outline btn--block booking-form__cart" formnovalidate>
						<?php echo cs_icon( 'cart' ); // phpcs:ignore WordPress.Security.EscapeOutput ?> <?php esc_html_e( 'Add to Cart & Book More', 'credera' ); ?>
					</button>
				<?php endif; ?>
				<p class="form-note">
					<?php
					if ( $cs_methods ) {
						esc_html_e( 'You will be taken to a secure Stripe or PayPal page. Your slots are held for 30 minutes while you pay.', 'credera' );
					} else {
						esc_html_e( 'Payment is taken at the station after your service.', 'credera' );
					}
					?>
				</p>
			</form>
			<?php endif; ?>
		</div>
	</div>
</section>
