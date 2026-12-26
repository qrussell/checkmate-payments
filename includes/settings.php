<?php
/**
 * The Payments section of CheckMate → Settings (site admins only): currency,
 * the add-on's license, and each payment option (giving pages and online
 * providers) in a box that opens when needed. The options in use come first.
 * Secret keys are never shown again after saving.
 *
 * @package CheckMatePayments
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_enqueue_scripts', 'chkm_pay_settings_styles', 20 );
/** Styles for the section's boxes, after CheckMate's own admin styles. */
function chkm_pay_settings_styles() {
	wp_add_inline_style(
		'chkm-admin',
		'.chkm-pay-box{max-width:800px;margin:0 0 8px;background:#fff;border:1px solid #c3c4c7;border-radius:4px}
		.chkm-pay-box>summary{padding:12px 16px;cursor:pointer;font-size:14px;font-weight:600}
		.chkm-pay-box[open]>summary{border-bottom:1px solid #dcdcde}
		.chkm-pay-box-body{padding:4px 16px 12px}
		.chkm-pay-box-body .large-text{max-width:100%}
		.chkm-pay-box .card{margin-top:12px;border:0;padding:0;box-shadow:none}
		.chkm-pay-badge{display:inline-block;margin-inline-start:8px;padding:1px 8px;border-radius:10px;background:#f0f0f1;color:#50575e;font-size:12px;font-weight:400}
		.chkm-pay-connected{background:#d7f0dc;color:#0a4b1e}
		.chkm-pay-unfinished{background:#fcf0c8;color:#614200}
		.chkm-pay-more>summary .description{display:block;margin-top:4px;font-weight:400}
		.chkm-pay-more .chkm-pay-box{margin-top:8px}'
	);
}

/**
 * Giving pages opened by a Pay button: key => name and an example link.
 *
 * @return array<string, array{name: string, example: string}>
 */
function chkm_pay_giving_pages() {
	return array(
		'tithely' => array(
			'name'    => 'Tithe.ly',
			'example' => 'https://tithe.ly/give?c=1234567',
		),
		'pushpay' => array(
			'name'    => 'Pushpay',
			'example' => 'https://pushpay.com/g/yourchurch',
		),
	);
}

/**
 * How far a payment option is set up.
 *
 * @param string $key      Giving page or provider key.
 * @param array  $settings Current settings.
 * @return string 'ready', 'unfinished' (something is saved, but not all it needs) or '' (not used).
 */
function chkm_pay_option_state( $key, array $settings ) {
	if ( isset( chkm_pay_giving_pages()[ $key ] ) ) {
		$ready  = '' !== $settings[ $key . '_url' ];
		$fields = array( 'url', 'label' );
	} else {
		$gateway = chkm_pay_gateway( $key );
		$ready   = $gateway->connected();
		$fields  = array_keys( $gateway->fields() );
	}
	if ( $ready ) {
		return 'ready';
	}
	foreach ( $fields as $field ) {
		if ( '' !== (string) ( $settings[ $key . '_' . $field ] ?? '' ) ) {
			return 'unfinished';
		}
	}
	return '';
}

add_action( 'chkm_settings_sections', 'chkm_pay_render_settings' );
/** The Payments section. */
function chkm_pay_render_settings() {
	$s = chkm_pay_settings();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag set by our own redirect.
	$saved = ! empty( $_GET['chkm_pay_saved'] );

	// The options in use come first; the others wait, folded, in one box.
	$used  = array();
	$other = array();
	$names = wp_list_pluck( chkm_pay_giving_pages(), 'name' );
	foreach ( chkm_pay_gateways() as $key => $gateway ) {
		$names[ $key ] = $gateway->name();
	}
	foreach ( $names as $key => $name ) {
		$state = chkm_pay_option_state( $key, $s );
		if ( '' === $state ) {
			$other[ $key ] = $name;
		} else {
			$used[ $key ] = $state;
		}
	}
	?>
	<h2 id="chkm-payments"><?php esc_html_e( 'Payments', 'checkmate-payments' ); ?></h2>
	<p class="description"><?php esc_html_e( 'From the CheckMate Payments add-on. Each paid activity then chooses how people pay: a link to any payment page, your Tithe.ly or Pushpay giving page, or a provider connected here, which marks registrations paid by itself. People pay on the provider\'s own secure page or fields: card numbers never reach this site. Refunds are made in the provider\'s dashboard.', 'checkmate-payments' ); ?></p>
	<?php if ( $saved ) : ?>
		<div class="notice notice-success inline"><p><?php esc_html_e( 'Payment settings saved.', 'checkmate-payments' ); ?></p></div>
	<?php endif; ?>
	<?php chkm_pay_render_license_row(); ?>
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
		</table>
		<?php if ( $used ) : ?>
			<h3><?php esc_html_e( 'Your payment options', 'checkmate-payments' ); ?></h3>
			<?php
			foreach ( $used as $key => $state ) {
				chkm_pay_render_option( $key, $names[ $key ], $state, $s );
			}
			?>
		<?php endif; ?>
		<?php if ( $other ) : ?>
			<details class="chkm-pay-box chkm-pay-more"<?php echo $used ? '' : ' open'; ?>>
				<summary>
					<?php esc_html_e( 'Add a payment option', 'checkmate-payments' ); ?>
					<span class="description"><?php echo esc_html( implode( ', ', $other ) ); ?></span>
				</summary>
				<div class="chkm-pay-box-body">
					<p class="description"><?php esc_html_e( 'Open the ones you use, fill them in and save. Most sites need only one or two.', 'checkmate-payments' ); ?></p>
					<?php
					foreach ( $other as $key => $name ) {
						chkm_pay_render_option( $key, $name, '', $s );
					}
					?>
				</div>
			</details>
		<?php endif; ?>
		<?php submit_button( __( 'Save payment settings', 'checkmate-payments' ) ); ?>
	</form>
	<?php
}

/** The add-on's license, folded, with its state on the closed row. */
function chkm_pay_render_license_row() {
	// No client: a build without the license files or the store's settings.
	if ( ! function_exists( 'chkm_pay_license_client' ) || ! chkm_pay_license_client() || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$active = chkm_pay_license_is_active();
	// Open when the box itself has something to say after its form was sent.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only opens the box.
	$open = ! empty( $_GET['chkm_pay_license_msg'] );
	?>
	<details class="chkm-pay-box chkm-pay-license-row"<?php echo $open ? ' open' : ''; ?>>
		<summary>
			<?php esc_html_e( 'CheckMate Payments license', 'checkmate-payments' ); ?>
			<?php if ( $active ) : ?>
				<span class="chkm-pay-badge chkm-pay-connected"><?php esc_html_e( 'Active', 'checkmate-payments' ); ?></span>
			<?php else : ?>
				<span class="chkm-pay-badge chkm-pay-unfinished"><?php esc_html_e( 'Not active: needed for updates', 'checkmate-payments' ); ?></span>
			<?php endif; ?>
		</summary>
		<div class="chkm-pay-box-body"><?php chkm_pay_render_license_box(); ?></div>
	</details>
	<script>
	/* Links to the license (such as the Plugins row's) open its box. */
	( function () {
		function openLicense() {
			if ( '#chkm-pay-license' === location.hash || '#chkm_pay_license' === location.hash ) {
				document.querySelector( '.chkm-pay-license-row' ).open = true;
			}
		}
		window.addEventListener( 'hashchange', openLicense );
		openLicense();
	}() );
	</script>
	<?php
}

/**
 * One payment option: its name and state, and its fields once opened. Fields
 * in a closed box are still sent, so saving never clears them.
 *
 * @param string $key   Giving page or provider key.
 * @param string $name  Name.
 * @param string $state From chkm_pay_option_state().
 * @param array  $s     Current settings.
 */
function chkm_pay_render_option( $key, $name, $state, array $s ) {
	$giving  = chkm_pay_giving_pages()[ $key ] ?? null;
	$gateway = $giving ? null : chkm_pay_gateway( $key );
	?>
	<details class="chkm-pay-box" id="chkm-pay-option-<?php echo esc_attr( $key ); ?>"<?php echo 'unfinished' === $state ? ' open' : ''; ?>>
		<summary>
			<?php echo esc_html( $name ); ?>
			<?php if ( 'ready' === $state ) : ?>
				<span class="chkm-pay-badge chkm-pay-connected"><?php echo $giving ? esc_html__( 'Link saved', 'checkmate-payments' ) : esc_html__( 'Connected', 'checkmate-payments' ); ?></span>
			<?php elseif ( 'unfinished' === $state ) : ?>
				<span class="chkm-pay-badge chkm-pay-unfinished"><?php esc_html_e( 'Not finished', 'checkmate-payments' ); ?></span>
			<?php endif; ?>
			<?php if ( $gateway && $gateway->sandbox() ) : ?>
				<span class="chkm-pay-badge chkm-pay-unfinished"><?php esc_html_e( 'Sandbox', 'checkmate-payments' ); ?></span>
			<?php endif; ?>
		</summary>
		<div class="chkm-pay-box-body">
			<?php
			if ( $giving ) {
				chkm_pay_render_giving_fields( $key, $giving, $s );
			} else {
				chkm_pay_render_gateway_fields( $key, $gateway, $s );
			}
			?>
		</div>
	</details>
	<?php
}

/**
 * A giving page's fields.
 *
 * @param string $key  Giving page key.
 * @param array  $info From chkm_pay_giving_pages().
 * @param array  $s    Current settings.
 */
function chkm_pay_render_giving_fields( $key, array $info, array $s ) {
	?>
	<p><label for="chkm-pay-<?php echo esc_attr( $key ); ?>-url"><?php esc_html_e( 'Giving page link', 'checkmate-payments' ); ?></label><br>
	<input type="text" inputmode="url" id="chkm-pay-<?php echo esc_attr( $key ); ?>-url" name="<?php echo esc_attr( $key ); ?>_url" class="large-text" placeholder="<?php echo esc_attr( $info['example'] ); ?>" value="<?php echo esc_attr( $s[ $key . '_url' ] ); ?>"></p>
	<p><label for="chkm-pay-<?php echo esc_attr( $key ); ?>-label"><?php esc_html_e( 'Button text', 'checkmate-payments' ); ?></label><br>
	<?php /* translators: %s: Tithe.ly or Pushpay */ ?>
	<input type="text" id="chkm-pay-<?php echo esc_attr( $key ); ?>-label" name="<?php echo esc_attr( $key ); ?>_label" class="regular-text" maxlength="40" placeholder="<?php echo esc_attr( sprintf( __( 'Give with %s', 'checkmate-payments' ), $info['name'] ) ); ?>" value="<?php echo esc_attr( $s[ $key . '_label' ] ); ?>"></p>
	<p class="description">
		<?php
		echo esc_html(
			sprintf(
				/* translators: %s: Tithe.ly or Pushpay */
				__( 'Your %s giving page, for a Pay button on paid activities that choose it. Add {amount} or {code} where the page takes an amount or a note, and they are filled in for each registration. Staff tick Paid once the gift comes in.', 'checkmate-payments' ),
				$info['name']
			)
		);
		?>
	</p>
	<?php
}

/**
 * An online provider's fields. A saved secret key is never shown.
 *
 * @param string           $key     Provider key.
 * @param Chkm_Pay_Gateway $gateway Provider.
 * @param array            $s       Current settings.
 */
function chkm_pay_render_gateway_fields( $key, Chkm_Pay_Gateway $gateway, array $s ) {
	?>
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
	<?php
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
	foreach ( array_keys( chkm_pay_giving_pages() ) as $key ) {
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
