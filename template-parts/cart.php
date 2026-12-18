<?php
/**
 * Cart page (rendered by the [credera_cart] shortcode). Every action is a plain form
 * posted to admin-post.php, so the cart works without JavaScript; main.js only adds
 * live time-slot availability to the edit forms and checks the checkout form.
 *
 * @package Credera
 */

defined( 'ABSPATH' ) || exit;

$cs_view    = cs_cart_view();
$cs_flash   = cs_cart_take_flash();
$cs_form    = $cs_flash && isset( $cs_flash['form'] ) && is_array( $cs_flash['form'] ) ? $cs_flash['form'] : array();
$cs_methods = cs_pay_methods();
$cs_post    = admin_url( 'admin-post.php' );
$cs_nonce   = wp_create_nonce( 'cs_cart' );
list( $cs_min, $cs_max ) = cs_booking_date_bounds();

// Result of a payment (only whitelisted values are displayed).
// phpcs:disable WordPress.Security.NonceVerification.Recommended
$cs_result = isset( $_GET['cart'] ) ? sanitize_key( wp_unslash( $_GET['cart'] ) ) : '';
$cs_code   = isset( $_GET['code'] ) ? sanitize_key( wp_unslash( $_GET['code'] ) ) : '';
$cs_order  = isset( $_GET['order'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_GET['order'] ) ) ) : '';
// phpcs:enable
$cs_paid = array();
if ( 'success' === $cs_result && cs_is_order_ref( $cs_order ) ) {
	foreach ( cs_order_booking_ids( $cs_order ) as $cs_id ) {
		$cs_b = cs_booking_data( $cs_id );
		if ( $cs_b['paid'] ) {
			$cs_paid[] = $cs_b;
		}
	}
}

/**
 * Hidden fields every cart form needs.
 *
 * @param string $action  update|delete|clear.
 * @param string $nonce   Nonce.
 * @param int    $item_id Item ID (0 for the whole cart).
 */
$cs_hidden = function ( $action, $nonce, $item_id = 0 ) {
	echo '<input type="hidden" name="action" value="cs_cart">';
	echo '<input type="hidden" name="cs_cart_action" value="' . esc_attr( $action ) . '">';
	echo '<input type="hidden" name="cs_cart_nonce" value="' . esc_attr( $nonce ) . '">';
	if ( $item_id ) {
		echo '<input type="hidden" name="cs_item" value="' . esc_attr( $item_id ) . '">';
	}
};
?>
<div class="cart" id="cart">

	<?php if ( $cs_paid ) : ?>
		<div class="alert alert--success cart__done" role="status">
			<strong><?php esc_html_e( 'Your bookings are confirmed!', 'credera' ); ?></strong>
			<?php
			/* translators: %s: order reference. */
			printf( esc_html__( 'Order %s — a confirmation has been sent to your email.', 'credera' ), '<strong>' . esc_html( $cs_order ) . '</strong>' );
			?>
			<ul class="cart__done-list">
				<?php foreach ( $cs_paid as $cs_b ) : ?>
					<?php list( $cs_dl, $cs_tl ) = cs_booking_labels( $cs_b ); ?>
					<li><strong><?php echo esc_html( $cs_b['ref'] ); ?></strong> — <?php echo esc_html( $cs_b['package_name'] . ', ' . $cs_dl . ' · ' . $cs_tl ); ?></li>
				<?php endforeach; ?>
			</ul>
		</div>
	<?php elseif ( 'error' === $cs_result ) : ?>
		<div class="alert alert--error" role="alert"><?php echo esc_html( cs_booking_error_message( $cs_code ) ); ?></div>
	<?php endif; ?>

	<?php if ( $cs_flash && empty( $cs_flash['item'] ) ) : ?>
		<div class="alert alert--<?php echo 'success' === $cs_flash['type'] ? 'success' : 'error'; ?>" role="<?php echo 'success' === $cs_flash['type'] ? 'status' : 'alert'; ?>"><?php echo esc_html( $cs_flash['message'] ); ?></div>
	<?php endif; ?>

	<?php if ( ! $cs_view['lines'] ) : ?>
		<div class="cart__empty">
			<span class="cart__empty-icon"><?php echo cs_icon( 'cart' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
			<h2><?php echo $cs_paid ? esc_html__( 'Thank you!', 'credera' ) : esc_html__( 'Your cart is empty', 'credera' ); ?></h2>
			<p><?php esc_html_e( 'Pick a package, a date and a time, then choose "Add to Cart" to book several washes and pay for them together.', 'credera' ); ?></p>
			<a class="btn btn--primary" href="<?php echo esc_url( cs_anchor( 'book' ) ); ?>"><?php echo cs_icon( 'calendar' ); // phpcs:ignore WordPress.Security.EscapeOutput ?> <?php esc_html_e( 'Book a Slot', 'credera' ); ?></a>
		</div>
	<?php else : ?>

	<div class="cart__layout">
		<section class="cart__items" aria-labelledby="cart-title">
			<header class="cart__head">
				<h2 id="cart-title" class="cart__title">
					<?php
					/* translators: 1: number of bookings, 2: number of cars. */
					echo esc_html( sprintf( _n( '%1$d booking · %2$d car(s)', '%1$d bookings · %2$d car(s)', count( $cs_view['lines'] ), 'credera' ), count( $cs_view['lines'] ), $cs_view['cars'] ) );
					?>
				</h2>
				<form method="post" action="<?php echo esc_url( $cs_post ); ?>" data-confirm="<?php esc_attr_e( 'Remove every booking from your cart?', 'credera' ); ?>">
					<?php $cs_hidden( 'clear', $cs_nonce ); ?>
					<button type="submit" class="cart__link-btn"><?php echo cs_icon( 'trash' ); // phpcs:ignore WordPress.Security.EscapeOutput ?> <?php esc_html_e( 'Empty cart', 'credera' ); ?></button>
				</form>
			</header>

			<?php foreach ( $cs_view['lines'] as $cs_line ) : ?>
				<?php
				$cs_item  = $cs_line['item'];
				$cs_iid   = (int) $cs_item['id'];
				$cs_note  = $cs_flash && isset( $cs_flash['item'] ) && (int) $cs_flash['item'] === $cs_iid ? $cs_flash : null;
				$cs_open  = $cs_note && 'error' === $cs_note['type'];
				$cs_count = cs_count_times( $cs_item['times'] );
				$cs_times = array_values( array_unique( array_merge( cs_all_slot_times(), array_map( 'strval', array_keys( $cs_count ) ) ) ) );
				sort( $cs_times );
				?>
				<article class="cart-item<?php echo $cs_line['error'] ? ' has-error' : ''; ?>" id="cart-item-<?php echo esc_attr( $cs_iid ); ?>">
					<div class="cart-item__main">
						<div class="cart-item__info">
							<h3 class="cart-item__name"><?php echo esc_html( $cs_line['package'] ); ?></h3>
							<ul class="cart-item__meta">
								<li><?php echo cs_icon( 'car' ); // phpcs:ignore WordPress.Security.EscapeOutput ?> <?php echo esc_html( ( $cs_line['vehicle'] ? $cs_line['vehicle'] : '—' ) . ( $cs_line['duration'] ? ' · ' . $cs_line['duration'] . ' ' . __( 'per car', 'credera' ) : '' ) ); ?></li>
								<li><?php echo cs_icon( 'calendar' ); // phpcs:ignore WordPress.Security.EscapeOutput ?> <?php echo esc_html( $cs_line['date_label'] ); ?></li>
								<li><?php echo cs_icon( 'clock' ); // phpcs:ignore WordPress.Security.EscapeOutput ?> <?php echo esc_html( $cs_line['times'] ); ?></li>
							</ul>
						</div>
						<div class="cart-item__price">
							<span class="cart-item__total"><?php echo esc_html( cs_money( $cs_line['total'] ) ); ?></span>
							<?php /* translators: 1: number of cars, 2: price per car. */ ?>
							<span class="cart-item__each"><?php echo esc_html( sprintf( _n( '%1$d car × %2$s', '%1$d cars × %2$s', $cs_line['cars'], 'credera' ), $cs_line['cars'], cs_money( $cs_line['price'] ) ) ); ?></span>
						</div>
					</div>

					<?php if ( $cs_line['error'] ) : ?>
						<p class="cart-item__error" role="alert"><?php echo esc_html( $cs_line['error'] ); ?></p>
					<?php endif; ?>
					<?php if ( $cs_note ) : ?>
						<p class="cart-item__note cart-item__note--<?php echo esc_attr( 'success' === $cs_note['type'] ? 'success' : 'error' ); ?>" role="<?php echo 'success' === $cs_note['type'] ? 'status' : 'alert'; ?>"><?php echo esc_html( $cs_note['message'] ); ?></p>
					<?php endif; ?>

					<div class="cart-item__actions">
						<details class="cart-item__edit"<?php echo $cs_open ? ' open' : ''; ?>>
							<summary class="cart__link-btn"><?php echo cs_icon( 'edit' ); // phpcs:ignore WordPress.Security.EscapeOutput ?> <?php esc_html_e( 'Edit', 'credera' ); ?></summary>
							<form class="cart-edit" method="post" action="<?php echo esc_url( $cs_post ); ?>">
								<?php $cs_hidden( 'update', $cs_nonce, $cs_iid ); ?>
								<div class="field-grid">
									<div class="field">
										<label for="cs-edit-<?php echo esc_attr( $cs_iid ); ?>-vtype"><?php esc_html_e( 'Vehicle type', 'credera' ); ?></label>
										<select id="cs-edit-<?php echo esc_attr( $cs_iid ); ?>-vtype" name="cs_vehicle_type" required>
											<?php foreach ( cs_vehicle_types() as $cs_key => $cs_type ) : ?>
												<option value="<?php echo esc_attr( $cs_key ); ?>" <?php selected( $cs_item['vehicle_type'], $cs_key ); ?>><?php echo esc_html( $cs_type['label'] . ( $cs_type['pct'] ? ' (+' . $cs_type['pct'] . '%)' : '' ) ); ?></option>
											<?php endforeach; ?>
										</select>
									</div>
									<div class="field">
										<label for="cs-edit-<?php echo esc_attr( $cs_iid ); ?>-pkg"><?php esc_html_e( 'Package', 'credera' ); ?></label>
										<select id="cs-edit-<?php echo esc_attr( $cs_iid ); ?>-pkg" name="cs_package" required>
											<?php foreach ( cs_get_packages() as $cs_pkg ) : ?>
												<option value="<?php echo esc_attr( $cs_pkg['id'] ); ?>" <?php selected( $cs_item['package_id'], $cs_pkg['id'] ); ?>><?php echo esc_html( $cs_pkg['name'] . ' — ' . cs_money( $cs_pkg['price'] ) . ' ' . __( '(sedan)', 'credera' ) ); ?></option>
											<?php endforeach; ?>
										</select>
									</div>
								</div>
								<div class="field">
									<label for="cs-edit-<?php echo esc_attr( $cs_iid ); ?>-date"><?php esc_html_e( 'Date', 'credera' ); ?></label>
									<input type="date" id="cs-edit-<?php echo esc_attr( $cs_iid ); ?>-date" name="cs_date" value="<?php echo esc_attr( $cs_item['date'] ); ?>" min="<?php echo esc_attr( $cs_min->format( 'Y-m-d' ) ); ?>" max="<?php echo esc_attr( $cs_max->format( 'Y-m-d' ) ); ?>" required>
								</div>
								<fieldset class="cart-slots-field">
									<legend class="field__label"><?php esc_html_e( 'Cars per time slot', 'credera' ); ?></legend>
									<p class="field__hint"><?php esc_html_e( 'Set how many cars you are bringing at each time (0 = none).', 'credera' ); ?></p>
									<div class="cart-slots" data-cart-slots aria-live="polite">
										<?php /* No-JS: every slot of the day; replaced by live availability when JavaScript runs. */ ?>
										<div class="cart-slots__grid">
											<?php foreach ( $cs_times as $cs_t ) : ?>
												<label class="cart-slot">
													<span class="cart-slot__time"><?php echo esc_html( cs_format_time( $cs_t ) ); ?></span>
													<input type="number" name="cs_qty[<?php echo esc_attr( $cs_t ); ?>]" data-time="<?php echo esc_attr( $cs_t ); ?>" value="<?php echo esc_attr( isset( $cs_count[ $cs_t ] ) ? $cs_count[ $cs_t ] : 0 ); ?>" min="0" max="10" step="1" inputmode="numeric">
												</label>
											<?php endforeach; ?>
										</div>
									</div>
								</fieldset>
								<div class="cart-edit__buttons">
									<button type="submit" class="btn btn--primary"><?php esc_html_e( 'Save changes', 'credera' ); ?></button>
								</div>
							</form>
						</details>
						<form method="post" action="<?php echo esc_url( $cs_post ); ?>" class="cart-item__remove">
							<?php $cs_hidden( 'delete', $cs_nonce, $cs_iid ); ?>
							<button type="submit" class="cart__link-btn cart__link-btn--danger"><?php echo cs_icon( 'trash' ); // phpcs:ignore WordPress.Security.EscapeOutput ?> <?php esc_html_e( 'Remove', 'credera' ); ?></button>
						</form>
					</div>
				</article>
			<?php endforeach; ?>

			<a class="btn btn--outline cart__more" href="<?php echo esc_url( cs_anchor( 'book' ) ); ?>"><?php echo cs_icon( 'plus' ); // phpcs:ignore WordPress.Security.EscapeOutput ?> <?php esc_html_e( 'Add another booking', 'credera' ); ?></a>
		</section>

		<aside class="cart__summary" id="cart-checkout" aria-labelledby="cart-checkout-title">
			<h2 id="cart-checkout-title" class="cart__summary-title"><?php esc_html_e( 'Checkout', 'credera' ); ?></h2>
			<div class="pay-summary">
				<p class="pay-summary__row"><span><?php esc_html_e( 'Total', 'credera' ); ?></span><span><?php echo esc_html( cs_money( $cs_view['total'] ) ); ?></span></p>
				<?php if ( $cs_view['deposit'] > 0 ) : ?>
					<p class="pay-summary__row is-strong"><span><?php esc_html_e( 'Advance due now', 'credera' ); ?></span><span><?php echo esc_html( cs_money( $cs_view['deposit'] ) ); ?></span></p>
					<p class="pay-summary__row"><span><?php esc_html_e( 'Balance at the station', 'credera' ); ?></span><span><?php echo esc_html( cs_money( $cs_view['balance'] ) ); ?></span></p>
				<?php endif; ?>
			</div>

			<?php if ( ! $cs_methods ) : ?>
				<p class="alert alert--error" role="alert"><?php echo esc_html( cs_booking_error_message( 'payment_unavailable' ) ); ?></p>
			<?php elseif ( $cs_view['has_errors'] ) : ?>
				<p class="alert alert--error" role="alert"><?php esc_html_e( 'Some bookings in your cart need attention. Please edit or remove them to check out.', 'credera' ); ?></p>
			<?php else : ?>
				<form class="cart-checkout booking-form" method="post" action="<?php echo esc_url( $cs_post ); ?>" novalidate>
					<input type="hidden" name="action" value="cs_cart">
					<input type="hidden" name="cs_cart_action" value="checkout">
					<input type="hidden" name="cs_ts" value="<?php echo esc_attr( cs_form_timestamp() ); ?>">
					<input type="hidden" name="cs_cart_nonce" value="<?php echo esc_attr( wp_create_nonce( 'cs_cart_checkout' ) ); ?>">
					<div class="hp-field" aria-hidden="true">
						<label for="cs-co-website">Website</label>
						<input type="text" id="cs-co-website" name="cs_website" value="" tabindex="-1" autocomplete="off">
					</div>

					<div class="field">
						<label for="cs-co-name"><?php esc_html_e( 'Full name', 'credera' ); ?> <abbr title="<?php esc_attr_e( 'required', 'credera' ); ?>">*</abbr></label>
						<input type="text" id="cs-co-name" name="cs_name" autocomplete="name" maxlength="80" value="<?php echo esc_attr( isset( $cs_form['cs_name'] ) ? $cs_form['cs_name'] : '' ); ?>" required>
					</div>
					<div class="field">
						<label for="cs-co-phone"><?php esc_html_e( 'Phone', 'credera' ); ?> <abbr title="<?php esc_attr_e( 'required', 'credera' ); ?>">*</abbr></label>
						<input type="tel" id="cs-co-phone" name="cs_phone" autocomplete="tel" maxlength="25" placeholder="(713) 000-0000" value="<?php echo esc_attr( isset( $cs_form['cs_phone'] ) ? $cs_form['cs_phone'] : '' ); ?>" required>
					</div>
					<div class="field">
						<label for="cs-co-email"><?php esc_html_e( 'Email', 'credera' ); ?> <abbr title="<?php esc_attr_e( 'required', 'credera' ); ?>">*</abbr></label>
						<input type="email" id="cs-co-email" name="cs_email" autocomplete="email" maxlength="100" value="<?php echo esc_attr( isset( $cs_form['cs_email'] ) ? $cs_form['cs_email'] : '' ); ?>" required>
					</div>
					<div class="field">
						<label for="cs-co-vehicle"><?php esc_html_e( 'Vehicle(s) — make & model', 'credera' ); ?></label>
						<input type="text" id="cs-co-vehicle" name="cs_vehicle" maxlength="100" placeholder="<?php esc_attr_e( 'e.g. Toyota Camry, Ford F-150', 'credera' ); ?>" value="<?php echo esc_attr( isset( $cs_form['cs_vehicle'] ) ? $cs_form['cs_vehicle'] : '' ); ?>">
					</div>
					<div class="field">
						<label for="cs-co-notes"><?php esc_html_e( 'Notes (optional)', 'credera' ); ?></label>
						<textarea id="cs-co-notes" name="cs_notes" rows="3" maxlength="500"><?php echo esc_textarea( isset( $cs_form['cs_notes'] ) ? $cs_form['cs_notes'] : '' ); ?></textarea>
					</div>

					<p class="field__label"><?php esc_html_e( 'Pay the advance with', 'credera' ); ?></p>
					<div class="pay-options">
						<?php $cs_chosen = isset( $cs_form['cs_pay_method'], $cs_methods[ $cs_form['cs_pay_method'] ] ) ? $cs_form['cs_pay_method'] : (string) key( $cs_methods ); ?>
						<?php foreach ( $cs_methods as $cs_key => $cs_label ) : ?>
							<label class="pay-option">
								<input type="radio" name="cs_pay_method" value="<?php echo esc_attr( $cs_key ); ?>" required <?php checked( $cs_chosen, $cs_key ); ?>>
								<span class="pay-option__body">
									<span class="pay-option__name"><?php echo esc_html( $cs_label ); ?></span>
									<span class="pay-option__brands"><?php echo esc_html( array( 'stripe' => 'Visa · Mastercard · Amex · Apple Pay', 'paypal' => 'PayPal balance, bank or card', 'test' => 'Fake checkout · no real money' )[ $cs_key ] ); ?></span>
								</span>
							</label>
						<?php endforeach; ?>
					</div>

					<div class="form-status" role="status" aria-live="polite"></div>

					<button type="submit" class="btn btn--primary btn--lg btn--block">
						<?php echo cs_icon( 'lock' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
						<?php
						/* translators: %s: advance amount. */
						echo esc_html( sprintf( __( 'Pay %s advance', 'credera' ), cs_money( $cs_view['deposit'] ) ) );
						?>
					</button>
					<p class="form-note"><?php esc_html_e( 'You will be taken to a secure Stripe or PayPal page. Your slots are held for 30 minutes while you pay. Times are only reserved once you check out.', 'credera' ); ?></p>
				</form>
			<?php endif; ?>
		</aside>
	</div>
	<?php endif; ?>
</div>
