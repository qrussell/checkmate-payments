<?php
/**
 * The Payments section of CheckMate → Settings (site admins only): currency,
 * giving buttons and each online provider's keys. Secret keys are never shown
 * again after saving.
 *
 * @package CheckMatePayments
 */

defined( 'ABSPATH' ) || exit;

add_action( 'chkm_settings_sections', 'chkm_pay_render_settings' );
/** The Payments section. */
function chkm_pay_render_settings() {
	$s = chkm_pay_settings();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag set by our own redirect.
	$saved = ! empty( $_GET['chkm_pay_saved'] );
	?>
	<h2 id="chkm-payments"><?php esc_html_e( 'Payments', 'checkmate-payments' ); ?></h2>
	<p class="description"><?php esc_html_e( 'From the CheckMate Payments add-on. Each paid activity then chooses how people pay: a link to any payment page, your Tithe.ly or Pushpay giving page, or a provider connected here, which marks registrations paid by itself. People pay on the provider\'s own secure page or fields: card numbers never reach this site. Refunds are made in the provider\'s dashboard.', 'checkmate-payments' ); ?></p>
	<?php if ( $saved ) : ?>
		<div class="notice notice-success inline"><p><?php esc_html_e( 'Payment settings saved.', 'checkmate-payments' ); ?></p></div>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-payment-settings">
		<input type="hidden" name="action" value="chkm_pay_settings">
		<?php wp_nonce_field( 'chkm_pay_settings' ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="chkm-pay-currency"><?php esc_html_e( 'Currency', 'checkmate-payments' ); ?></label></th>
				<td><select id="chkm-pay-currency" name="currency">
					<?php foreach ( chkm_pay_currencies() as $code => $label ) : ?>
						<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $s['currency'], $code ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select></td>
			</tr>
			<?php
			foreach ( array(
				'tithely' => array( 'Tithe.ly', 'https://tithe.ly/give?c=1234567' ),
				'pushpay' => array( 'Pushpay', 'https://pushpay.com/g/yourchurch' ),
			) as $key => $info ) :
				?>
				<tr>
					<th scope="row"><?php echo esc_html( $info[0] ); ?></th>
					<td>
						<p><label for="chkm-pay-<?php echo esc_attr( $key ); ?>-url"><?php esc_html_e( 'Giving page link', 'checkmate-payments' ); ?></label><br>
						<input type="text" inputmode="url" id="chkm-pay-<?php echo esc_attr( $key ); ?>-url" name="<?php echo esc_attr( $key ); ?>_url" class="large-text" placeholder="<?php echo esc_attr( $info[1] ); ?>" value="<?php echo esc_attr( $s[ $key . '_url' ] ); ?>"></p>
						<p><label for="chkm-pay-<?php echo esc_attr( $key ); ?>-label"><?php esc_html_e( 'Button text', 'checkmate-payments' ); ?></label><br>
						<?php /* translators: %s: Tithe.ly or Pushpay */ ?>
						<input type="text" id="chkm-pay-<?php echo esc_attr( $key ); ?>-label" name="<?php echo esc_attr( $key ); ?>_label" class="regular-text" maxlength="40" placeholder="<?php echo esc_attr( sprintf( __( 'Give with %s', 'checkmate-payments' ), $info[0] ) ); ?>" value="<?php echo esc_attr( $s[ $key . '_label' ] ); ?>"></p>
						<p class="description">
							<?php
							echo esc_html(
								sprintf(
									/* translators: %s: Tithe.ly or Pushpay */
									__( 'Your %s giving page, for a Pay button on paid activities that choose it. Add {amount} or {code} where the page takes an amount or a note, and they are filled in for each registration. Staff tick Paid once the gift comes in.', 'checkmate-payments' ),
									$info[0]
								)
							);
							?>
						</p>
					</td>
				</tr>
			<?php endforeach; ?>
			<?php foreach ( chkm_pay_gateways() as $key => $gateway ) : ?>
				<tr>
					<th scope="row">
						<?php echo esc_html( $gateway->name() ); ?>
						<?php if ( $gateway->connected() ) : ?>
							<br><span class="chkm-pay-connected"><?php esc_html_e( 'Connected', 'checkmate-payments' ); ?></span>
						<?php endif; ?>
					</th>
					<td>
						<?php foreach ( $gateway->fields() as $field => $spec ) : ?>
							<?php
							$name  = $key . '_' . $field;
							$id    = 'chkm-pay-' . $key . '-' . $field;
							$value = (string) ( $s[ $name ] ?? '' );
							?>
							<?php if ( 'check' === $spec['type'] ) : ?>
								<p><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( '1', $value ); ?>> <?php echo esc_html( $spec['label'] ); ?></label></p>
							<?php elseif ( 'secret' === $spec['type'] ) : ?>
								<p><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $spec['label'] ); ?></label><br>
								<input type="password" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" class="regular-text" autocomplete="new-password" placeholder="<?php echo '' !== $value ? esc_attr__( 'Saved. Type to replace it.', 'checkmate-payments' ) : ''; ?>">
								<?php if ( '' !== $value ) : ?>
									<label class="chkm-check"><input type="checkbox" name="forget_<?php echo esc_attr( $name ); ?>" value="1"> <?php esc_html_e( 'Remove', 'checkmate-payments' ); ?></label>
								<?php endif; ?></p>
							<?php else : ?>
								<p><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $spec['label'] ); ?></label><br>
								<input type="text" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" class="regular-text" value="<?php echo esc_attr( $value ); ?>"></p>
							<?php endif; ?>
							<?php if ( ! empty( $spec['help'] ) ) : ?>
								<p class="description"><?php echo esc_html( $spec['help'] ); ?></p>
							<?php endif; ?>
						<?php endforeach; ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</table>
		<?php submit_button( __( 'Save payment settings', 'checkmate-payments' ) ); ?>
	</form>
	<?php
	if ( function_exists( 'chkm_pay_render_license_box' ) ) {
		chkm_pay_render_license_box();
	}
}

/**
 * Clean posted settings. A blank secret keeps the saved one; Remove clears it.
 *
 * @param array $input Posted values.
 * @param array $saved Current settings.
 * @return array
 */
function chkm_pay_clean_settings( array $input, array $saved ) {
	$currency = strtoupper( (string) ( $input['currency'] ?? 'USD' ) );
	$out      = array(
		'currency' => isset( chkm_pay_currencies()[ $currency ] ) ? $currency : 'USD',
	);
	foreach ( array( 'tithely', 'pushpay' ) as $key ) {
		$out[ $key . '_url' ]   = chkm_pay_clean_url( $input[ $key . '_url' ] ?? '' );
		$out[ $key . '_label' ] = mb_substr( trim( sanitize_text_field( (string) ( $input[ $key . '_label' ] ?? '' ) ) ), 0, 40 );
	}
	foreach ( chkm_pay_gateways() as $key => $gateway ) {
		foreach ( $gateway->fields() as $field => $spec ) {
			$name  = $key . '_' . $field;
			$value = trim( (string) ( $input[ $name ] ?? '' ) );
			if ( 'check' === $spec['type'] ) {
				$out[ $name ] = '' !== $value ? '1' : '';
			} elseif ( 'secret' === $spec['type'] ) {
				if ( ! empty( $input[ 'forget_' . $name ] ) ) {
					$out[ $name ] = '';
				} else {
					$out[ $name ] = '' === $value ? (string) ( $saved[ $name ] ?? '' ) : (string) preg_replace( '/[^A-Za-z0-9_\-.:\/+=]/', '', $value );
				}
			} else {
				$out[ $name ] = (string) preg_replace( '/[^A-Za-z0-9_\-.@]/', '', $value );
			}
		}
	}
	return $out;
}

add_action( 'admin_post_chkm_pay_settings', 'chkm_pay_handle_settings' );
/** Save the Payments section. Site admins only. */
function chkm_pay_handle_settings() {
	if ( ! current_user_can( CHKM_CAP_MANAGE_SETTINGS ) ) {
		wp_die( esc_html__( 'You do not have permission to do that.', 'checkmate-payments' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'chkm_pay_settings' );
	$input = wp_unslash( $_POST );
	update_option( CHKM_PAY_OPTION, chkm_pay_clean_settings( is_array( $input ) ? $input : array(), chkm_pay_settings() ), false );
	wp_safe_redirect( add_query_arg( 'chkm_pay_saved', '1', admin_url( 'admin.php?page=chkm-settings' ) ) . '#chkm-payments' );
	exit;
}
