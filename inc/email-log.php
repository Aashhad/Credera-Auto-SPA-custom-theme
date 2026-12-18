<?php
/**
 * Local email log (development only).
 *
 * XAMPP has no mail server, so wp_mail() usually fails locally. On a local site
 * every email the site tries to send is saved here and shown under
 * Bookings → Email log, so booking emails can be checked without real delivery.
 * On a live domain this file does nothing.
 *
 * @package Credera
 */

defined( 'ABSPATH' ) || exit;

const CS_EMAIL_LOG_OPTION = 'cs_email_log';
const CS_EMAIL_LOG_MAX    = 50;

/**
 * Whether the email log is active.
 *
 * @return bool
 */
function cs_email_log_enabled() {
	return function_exists( 'cs_is_local_site' ) && cs_is_local_site();
}

/**
 * Save each outgoing email (runs before sending; does not change it).
 *
 * @param array $atts wp_mail() arguments.
 * @return array
 */
function cs_email_log_capture( $atts ) {
	if ( ! cs_email_log_enabled() ) {
		return $atts;
	}
	$log = (array) get_option( CS_EMAIL_LOG_OPTION, array() );
	array_unshift( $log, array(
		'time'    => time(),
		'to'      => implode( ', ', (array) $atts['to'] ),
		'subject' => (string) $atts['subject'],
		'message' => (string) $atts['message'],
		'status'  => 'sent',
	) );
	update_option( CS_EMAIL_LOG_OPTION, array_slice( $log, 0, CS_EMAIL_LOG_MAX ), false );
	return $atts;
}
add_filter( 'wp_mail', 'cs_email_log_capture', 999 );

/**
 * Mark the latest logged email as not delivered.
 *
 * @param WP_Error $error Error.
 */
function cs_email_log_failed( $error ) {
	if ( ! cs_email_log_enabled() ) {
		return;
	}
	$log = (array) get_option( CS_EMAIL_LOG_OPTION, array() );
	if ( $log ) {
		$log[0]['status'] = 'failed: ' . $error->get_error_message();
		update_option( CS_EMAIL_LOG_OPTION, $log, false );
	}
}
add_action( 'wp_mail_failed', 'cs_email_log_failed' );

/**
 * Add the submenu.
 */
function cs_email_log_menu() {
	if ( cs_email_log_enabled() ) {
		add_submenu_page( 'edit.php?post_type=cs_booking', __( 'Email log', 'credera' ), __( 'Email log', 'credera' ), 'manage_options', 'cs-email-log', 'cs_render_email_log' );
	}
}
add_action( 'admin_menu', 'cs_email_log_menu' );

/**
 * Clear the log.
 */
function cs_clear_email_log() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'credera' ), 403 );
	}
	check_admin_referer( 'cs_clear_email_log' );
	delete_option( CS_EMAIL_LOG_OPTION );
	wp_safe_redirect( admin_url( 'edit.php?post_type=cs_booking&page=cs-email-log' ) );
	exit;
}
add_action( 'admin_post_cs_clear_email_log', 'cs_clear_email_log' );

/**
 * Render the log screen.
 */
function cs_render_email_log() {
	$log = (array) get_option( CS_EMAIL_LOG_OPTION, array() );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Email log (local site only)', 'credera' ); ?></h1>
		<p><?php esc_html_e( 'Every email the site tried to send, newest first. "Failed" means no mail server is set up here; the email content is still shown so you can check it.', 'credera' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="cs_clear_email_log">
			<?php wp_nonce_field( 'cs_clear_email_log' ); ?>
			<?php submit_button( __( 'Clear log', 'credera' ), 'secondary', 'submit', false ); ?>
		</form>
		<?php if ( ! $log ) : ?>
			<p><em><?php esc_html_e( 'No emails yet.', 'credera' ); ?></em></p>
		<?php endif; ?>
		<?php foreach ( $log as $mail ) : ?>
			<div style="background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:12px 16px;margin:14px 0;max-width:900px">
				<p style="margin:0 0 6px"><strong><?php echo esc_html( $mail['subject'] ); ?></strong></p>
				<p style="margin:0 0 8px;color:#646970">
					<?php echo esc_html( wp_date( 'Y-m-d H:i:s', $mail['time'] ) ); ?> ·
					<?php esc_html_e( 'To:', 'credera' ); ?> <?php echo esc_html( $mail['to'] ); ?> ·
					<?php echo esc_html( $mail['status'] ); ?>
				</p>
				<?php if ( 0 === stripos( ltrim( $mail['message'] ), '<!DOCTYPE html' ) ) : ?>
					<?php // HTML email: show it as the customer sees it, sandboxed so it cannot run scripts. ?>
					<iframe sandbox="" srcdoc="<?php echo esc_attr( $mail['message'] ); ?>" style="width:100%;height:640px;border:1px solid #dcdcde;border-radius:4px"></iframe>
				<?php else : ?>
					<pre style="white-space:pre-wrap;margin:0;font:13px/1.5 monospace"><?php echo esc_html( $mail['message'] ); ?></pre>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>
	</div>
	<?php
}
