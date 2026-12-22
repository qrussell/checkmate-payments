<?php
/**
 * Paying: the Pay box on a person's registration page, starting a checkout,
 * coming back from it, and the providers' webhooks.
 *
 * The registration's secret link (its manage token) stands in for a sign-in,
 * so people who registered as guests can pay too.
 *
 * @package CheckMatePayments
 */

defined( 'ABSPATH' ) || exit;

/**
 * Where a provider sends the person back to.
 *
 * @param object $event Event row.
 * @param object $reg   Registration row.
 * @param string $via   Provider key.
 * @return string
 */
function chkm_pay_back_url( $event, $reg, $via ) {
	return add_query_arg(
		array(
			'chkm_pay' => 'back',
			'chkm_via' => $via,
		),
		chkm_registration_manage_url( $event, $reg )
	);
}

/**
 * How a payment just went, for the Pay box: paid, cancel, error, pending or ''.
 *
 * @param string|null $set New state.
 * @return string
 */
function chkm_pay_state( $set = null ) {
	static $state = '';
	if ( null !== $set ) {
		$state = (string) $set;
	}
	return $state;
}

/**
 * Check a registration's checkout with its provider and mark it paid when
 * the full amount came in.
 *
 * @param object $event Event row.
 * @param object $reg   Registration row.
 * @param array  $query The return link's query.
 * @return bool Whether it is paid now.
 */
function chkm_pay_check_session( $event, $reg, array $query = array() ) {
	$row = chkm_pay_row( $reg );
	if ( chkm_pay_was_undone( $row ) ) {
		return false; // Refunded or charged back: the old checkout still reads paid.
	}
	$gateway = $row && '' !== (string) $row->session ? chkm_pay_gateway( (string) $row->session_via ) : null;
	if ( ! $gateway || ! $gateway->connected() ) {
		return false;
	}
	$paid = $gateway->check( $event, $reg, (string) $row->session, $query );
	if ( ! is_array( $paid ) || $paid['cents'] < chkm_pay_amount_due( $event, $reg ) ) {
		return false;
	}
	chkm_pay_set_paid( $reg, true, 0, $gateway->key(), $paid['ref'], $paid['cents'] );
	return true;
}

add_filter( 'chkm_registration_opened', 'chkm_pay_registration_opened', 10, 2 );
/**
 * A person opened their registration: finish a payment they just made, or
 * look up one still open from an earlier visit.
 *
 * @param object $reg   Registration row.
 * @param object $event Event row.
 * @return object
 */
function chkm_pay_registration_opened( $reg, $event ) {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Return from a provider; checked with the provider.
	$state = isset( $_GET['chkm_pay'] ) ? sanitize_key( wp_unslash( $_GET['chkm_pay'] ) ) : '';
	$query = array();
	foreach ( (array) $_GET as $key => $value ) {
		if ( is_string( $value ) ) {
			$query[ sanitize_key( (string) $key ) ] = sanitize_text_field( wp_unslash( $value ) );
		}
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	if ( 'cancel' === $state || 'error' === $state ) {
		chkm_pay_state( $state );
		return $reg;
	}
	$row = chkm_pay_row( $reg );
	if ( 'confirmed' !== (string) $reg->status || chkm_pay_is_paid( $reg ) || chkm_pay_was_undone( $row ) ) {
		chkm_pay_state( 'back' === $state && chkm_pay_is_paid( $reg ) ? 'paid' : '' );
		return $reg;
	}
	if ( ! $row || '' === (string) $row->session ) {
		return $reg;
	}
	// Coming back, or a later visit (at most once a minute per registration).
	$throttle = 'chkm_pay_checked_' . (int) $reg->id;
	if ( 'back' !== $state && get_transient( $throttle ) ) {
		return $reg;
	}
	set_transient( $throttle, 1, MINUTE_IN_SECONDS );
	$done = chkm_pay_check_session( $event, $reg, $query );
	if ( 'back' === $state ) {
		chkm_pay_state( $done ? 'paid' : 'pending' );
	}
	return $reg;
}

add_action( 'chkm_registration_status_extras', 'chkm_pay_render_box', 10, 2 );
/**
 * The Pay box on a person's registration page.
 *
 * @param object $event Event row.
 * @param object $reg   Registration row.
 */
function chkm_pay_render_box( $event, $reg ) {
	if ( 'confirmed' !== (string) $reg->status || ! chkm_pay_event_takes_payment( $event ) ) {
		return;
	}
	$pay     = chkm_pay_activity( $event );
	$gateway = chkm_pay_event_gateway( $event );
	$row     = chkm_pay_row( $reg );
	$state   = chkm_pay_state();
	$cents   = chkm_pay_amount_due( $event, $reg );
	$people  = chkm_pay_people_count( $reg );
	chkm_pay_print_style();
	?>
	<div class="chkm-payment" id="chkm-payment">
		<?php if ( chkm_pay_was_undone( $row ) ) : ?>
			<p class="chkm-alert" role="status"><?php echo esc_html( chkm_pay_undone_text( $row ) ); ?></p>
			<p class="chkm-note"><?php esc_html_e( 'If this is a mistake, please ask the organizers.', 'checkmate-payments' ); ?></p>
		<?php elseif ( $row && ! empty( $row->paid_at ) ) : ?>
			<p class="chkm-paid" role="status"><?php esc_html_e( 'Payment received. Thank you!', 'checkmate-payments' ); ?></p>
			<?php if ( (int) $row->paid_amount > 0 ) : ?>
				<p class="chkm-note"><?php echo esc_html( chkm_pay_money( (int) $row->paid_amount ) ); ?></p>
			<?php endif; ?>
			<?php if ( 'partial' === $row->refund_state && (int) $row->refunded_amount > 0 ) : ?>
				<p class="chkm-note">
					<?php
					/* translators: %s: amount refunded */
					echo esc_html( sprintf( __( 'Refunded: %s', 'checkmate-payments' ), chkm_pay_money( (int) $row->refunded_amount ) ) );
					?>
				</p>
			<?php endif; ?>
		<?php else : ?>
			<?php if ( 'cancel' === $state ) : ?>
				<p class="chkm-alert" role="status"><?php esc_html_e( 'Payment was not finished. You can try again.', 'checkmate-payments' ); ?></p>
			<?php elseif ( 'error' === $state ) : ?>
				<p class="chkm-alert" role="status"><?php esc_html_e( 'The payment page could not be opened. Please try again in a few minutes, or ask the organizers.', 'checkmate-payments' ); ?></p>
			<?php elseif ( 'pending' === $state ) : ?>
				<p class="chkm-alert" role="status"><?php esc_html_e( 'We have not had word of your payment yet. If you paid, it shows here within a few minutes; reload this page.', 'checkmate-payments' ); ?></p>
			<?php endif; ?>
			<p><strong><?php esc_html_e( 'Payment', 'checkmate-payments' ); ?></strong></p>
			<?php if ( $cents > 0 ) : ?>
				<p>
					<?php
					echo esc_html(
						$people > 1
							? sprintf( /* translators: 1: total, 2: number of people, 3: price per person */ __( '%1$s (%2$d × %3$s)', 'checkmate-payments' ), chkm_pay_money( $cents ), $people, chkm_pay_money( $pay->price_cents ) )
							: chkm_pay_money( $cents )
					);
					?>
				</p>
			<?php endif; ?>
			<?php if ( '' !== $pay->payment_note ) : ?>
				<p><?php echo esc_html( $pay->payment_note ); ?></p>
			<?php endif; ?>
			<?php if ( $gateway ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="chkm_pay_checkout">
					<input type="hidden" name="token" value="<?php echo esc_attr( $reg->manage_token ); ?>">
					<button type="submit" class="chkm-button chkm-pay"><?php echo esc_html( $gateway->button() ); ?></button>
				</form>
				<p class="chkm-note"><?php echo esc_html( $gateway->note() ); ?></p>
			<?php else : ?>
				<?php
				$method = chkm_pay_event_method( $event );
				$giving = chkm_pay_giving();
				$label  = isset( $giving[ $method ] ) ? $giving[ $method ]['label'] : __( 'Pay now', 'checkmate-payments' );
				?>
				<p><a class="chkm-button chkm-pay" href="<?php echo esc_url( chkm_pay_link_for( $event, $reg ) ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $label ); ?></a></p>
				<p class="chkm-note">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: confirmation code */
							__( 'Opens the payment page in a new tab. If it asks for a note, add your confirmation code %s. Staff mark your registration paid once the payment comes in.', 'checkmate-payments' ),
							$reg->confirmation_code
						)
					);
					?>
				</p>
			<?php endif; ?>
		<?php endif; ?>
	</div>
	<?php
}

/** The Pay box's few styles, once per page. */
function chkm_pay_print_style() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	echo '<style>.chkm-payment{margin:16px 0;padding:12px 14px;border:1px dashed currentColor;border-radius:10px}.chkm-payment p{margin:0 0 8px}.chkm-paid{font-weight:700}</style>';
}

/**
 * Log a checkout that could not start.
 *
 * @param object   $reg   Registration row.
 * @param string   $via   Provider key.
 * @param WP_Error $error What went wrong.
 */
function chkm_pay_log_failure( $reg, $via, $error ) {
	chkm_log(
		'payment_failed',
		(int) $reg->workspace_id,
		'registration',
		(int) $reg->id,
		array(
			'via'   => $via,
			'code'  => (string) $reg->confirmation_code,
			'error' => $error->get_error_message(),
		)
	);
}

/**
 * The registration a payment form is for, from its secret token.
 *
 * @return array{0: object, 1: object} Registration and event (or the request ends).
 */
function chkm_pay_registration_from_post() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The registration's secret token is the proof; guests have no session.
	$token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
	$reg   = '' !== $token ? chkm_get_registration_by_token( $token ) : null;
	$event = $reg ? chkm_get_event( $reg->event_id ) : null;
	if ( ! $reg || ! $event ) {
		wp_die( esc_html__( 'This registration link is no longer valid.', 'checkmate-payments' ), '', array( 'response' => 404 ) );
	}
	return array( $reg, $event );
}

add_action( 'admin_post_chkm_pay_checkout', 'chkm_pay_handle_checkout' );
add_action( 'admin_post_nopriv_chkm_pay_checkout', 'chkm_pay_handle_checkout' );
/** The Pay button: start a checkout and send the person to the provider. */
function chkm_pay_handle_checkout() {
	list( $reg, $event ) = chkm_pay_registration_from_post();
	$back                = chkm_registration_manage_url( $event, $reg );
	$gateway             = chkm_pay_event_gateway( $event );
	if ( ! $gateway || 'confirmed' !== $reg->status || chkm_pay_is_paid( $reg ) || chkm_pay_was_undone( chkm_pay_row( $reg ) ) || chkm_rate_attempt( 'checkout', 20, HOUR_IN_SECONDS ) ) {
		wp_safe_redirect( $back );
		exit;
	}
	$start = $gateway->start( $event, $reg, chkm_pay_amount_due( $event, $reg ), chkm_pay_back_url( $event, $reg, $gateway->key() ) );
	if ( is_wp_error( $start ) ) {
		chkm_pay_log_failure( $reg, $gateway->key(), $start );
		wp_safe_redirect( add_query_arg( 'chkm_pay', 'error', $back ) . '#chkm-payment' );
		exit;
	}
	chkm_pay_set_session( $reg, $gateway->key(), $start['session'] );
	if ( isset( $start['html'] ) ) {
		nocache_headers();
		echo $start['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts by chkm_pay_autopost_page() / chkm_pay_braintree_page().
		exit;
	}
	wp_redirect( $start['redirect'] ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- The provider's own checkout page, from its API.
	exit;
}

/**
 * A page that sends a form to a provider's hosted payment page at once.
 *
 * @param string $action Provider's form address.
 * @param array  $fields Hidden fields.
 * @param string $name   Provider name.
 * @return string HTML.
 */
function chkm_pay_autopost_page( $action, array $fields, $name ) {
	$inputs = '';
	foreach ( $fields as $key => $value ) {
		$inputs .= '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '">';
	}
	/* translators: %s: payment provider */
	$text = esc_html( sprintf( __( 'Opening %s…', 'checkmate-payments' ), $name ) );
	return '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>' . $text . '</title></head>'
		. '<body style="font-family:system-ui,sans-serif;text-align:center;padding:48px 16px">'
		. '<form id="chkm-pay-go" method="post" action="' . esc_url( $action ) . '">' . $inputs
		. '<p>' . $text . '</p><noscript><button type="submit">' . esc_html__( 'Continue', 'checkmate-payments' ) . '</button></noscript></form>'
		. '<script>document.getElementById("chkm-pay-go").submit();</script></body></html>';
}

/**
 * Braintree's payment page: its Drop-in fields, then our form with the token.
 *
 * @param object $event Event row.
 * @param object $reg   Registration row.
 * @param int    $cents Amount due.
 * @param string $token Braintree client token.
 * @param string $back  Return address.
 * @return string HTML.
 */
function chkm_pay_braintree_page( $event, $reg, $cents, $token, $back ) {
	$title = esc_html( $event->title );
	return '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>' . $title . '</title>'
		// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- a page of its own, outside the theme.
		. '<script src="' . esc_url( Chkm_Pay_Braintree::DROPIN ) . '"></script></head>'
		. '<body style="font-family:system-ui,sans-serif;max-width:480px;margin:0 auto;padding:24px 16px">'
		. '<h1 style="font-size:1.3rem">' . $title . '</h1>'
		. '<p>' . esc_html( sprintf( /* translators: 1: amount, 2: confirmation code */ __( 'Pay %1$s for registration %2$s.', 'checkmate-payments' ), chkm_pay_money( $cents ), $reg->confirmation_code ) ) . '</p>'
		. '<div id="chkm-dropin"></div>'
		. '<form id="chkm-pay-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
		. '<input type="hidden" name="action" value="chkm_pay_braintree">'
		. '<input type="hidden" name="token" value="' . esc_attr( $reg->manage_token ) . '">'
		. '<input type="hidden" name="nonce" id="chkm-nonce" value="">'
		. '<button type="submit" id="chkm-pay-submit" disabled style="font-size:1rem;padding:10px 20px">' . esc_html( sprintf( /* translators: %s: amount */ __( 'Pay %s', 'checkmate-payments' ), chkm_pay_money( $cents ) ) ) . '</button> '
		. '<a href="' . esc_url( add_query_arg( 'chkm_pay', 'cancel', $back ) ) . '">' . esc_html__( 'Cancel', 'checkmate-payments' ) . '</a>'
		. '</form>'
		. '<p id="chkm-pay-error" role="alert" style="color:#b32d2e"></p>'
		. '<script>(function(){var f=document.getElementById("chkm-pay-form"),b=document.getElementById("chkm-pay-submit"),n=document.getElementById("chkm-nonce"),e=document.getElementById("chkm-pay-error");'
		. 'braintree.dropin.create({authorization:' . wp_json_encode( $token ) . ',container:"#chkm-dropin",paypal:{flow:"checkout",amount:' . wp_json_encode( chkm_pay_decimal( $cents ) ) . ',currency:' . wp_json_encode( chkm_pay_settings()['currency'] ) . '}},function(err,inst){if(err){e.textContent=' . wp_json_encode( __( 'The payment form could not load. Please try again.', 'checkmate-payments' ) ) . ';return;}b.disabled=false;'
		. 'f.addEventListener("submit",function(ev){if(n.value){return;}ev.preventDefault();b.disabled=true;inst.requestPaymentMethod(function(err2,p){if(err2){b.disabled=false;return;}n.value=p.nonce;f.submit();});});});})();</script>'
		. '</body></html>';
}

add_action( 'admin_post_chkm_pay_braintree', 'chkm_pay_handle_braintree' );
add_action( 'admin_post_nopriv_chkm_pay_braintree', 'chkm_pay_handle_braintree' );
/** Braintree's form came back with a one-time token: charge it. */
function chkm_pay_handle_braintree() {
	list( $reg, $event ) = chkm_pay_registration_from_post();
	$back                = chkm_registration_manage_url( $event, $reg );
	$gateway             = chkm_pay_event_gateway( $event );
	$row                 = chkm_pay_row( $reg );
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Braintree's one-time payment token, from its Drop-in; the registration token is the proof.
	$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
	if ( ! $gateway instanceof Chkm_Pay_Braintree || ! $row || 'braintree' !== $row->session_via || '' === $nonce || 'confirmed' !== $reg->status || chkm_pay_is_paid( $reg ) || chkm_pay_was_undone( $row ) || chkm_rate_attempt( 'checkout', 20, HOUR_IN_SECONDS ) ) {
		wp_safe_redirect( $back );
		exit;
	}
	$cents = chkm_pay_amount_due( $event, $reg );
	$paid  = $gateway->charge( $reg, (string) $row->session, $nonce, $cents );
	if ( is_wp_error( $paid ) ) {
		chkm_pay_log_failure( $reg, 'braintree', $paid );
		wp_safe_redirect( add_query_arg( 'chkm_pay', 'error', $back ) . '#chkm-payment' );
		exit;
	}
	chkm_pay_set_paid( $reg, true, 0, 'braintree', $paid['ref'], $paid['cents'] );
	wp_safe_redirect( add_query_arg( 'chkm_pay', 'back', $back ) . '#chkm-payment' );
	exit;
}

// ---------------------------------------------------------------------------
// Webhooks: /wp-json/checkmate-payments/v1/stripe and /mollie

add_action( 'rest_api_init', 'chkm_pay_register_webhooks' );
/** The webhook addresses. */
function chkm_pay_register_webhooks() {
	register_rest_route(
		'checkmate-payments/v1',
		'/stripe',
		array(
			'methods'             => 'POST',
			'callback'            => 'chkm_pay_stripe_webhook',
			'permission_callback' => '__return_true', // Checked by the signature.
		)
	);
	register_rest_route(
		'checkmate-payments/v1',
		'/mollie',
		array(
			'methods'             => 'POST',
			'callback'            => 'chkm_pay_mollie_webhook',
			'permission_callback' => '__return_true', // Only says "look this payment up"; we ask Mollie.
		)
	);
}

/**
 * Stripe: a finished checkout marks its registration paid, even when the
 * person never came back.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function chkm_pay_stripe_webhook( $request ) {
	$stripe  = chkm_pay_gateway( 'stripe' );
	$payload = (string) $request->get_body();
	if ( ! $stripe || ! Chkm_Pay_Stripe::signature_ok( $payload, (string) $request->get_header( 'stripe_signature' ), $stripe->setting( 'webhook' ), time() ) ) {
		return new WP_REST_Response( array( 'ok' => false ), 400 );
	}
	$data  = json_decode( $payload, true );
	$types = array( 'checkout.session.completed', 'checkout.session.async_payment_succeeded' );
	if ( is_array( $data ) && in_array( $data['type'] ?? '', $types, true ) ) {
		$session = (array) ( $data['data']['object'] ?? array() );
		$reg     = chkm_get_registration( absint( $session['client_reference_id'] ?? 0 ) );
		$event   = $reg ? chkm_get_event( $reg->event_id ) : null;
		$row     = $reg ? chkm_pay_row( $reg ) : null;
		if ( $reg && $event && $row && (string) ( $session['id'] ?? '' ) === (string) $row->session && empty( $row->paid_at ) ) {
			$paid = Chkm_Pay_Stripe::paid_from_session( $reg, $session );
			if ( $paid && $paid['cents'] >= chkm_pay_amount_due( $event, $reg ) ) {
				chkm_pay_set_paid( $reg, true, 0, 'stripe', $paid['ref'], $paid['cents'] );
			}
		}
	} elseif ( is_array( $data ) ) {
		/**
		 * Another Stripe webhook event, its signature checked (refunds and
		 * disputes are handled in includes/refunds.php).
		 *
		 * @param bool  $handled Whether the event was handled.
		 * @param array $data    The event.
		 */
		apply_filters( 'chkm_pay_stripe_event', false, $data );
	}
	return new WP_REST_Response( array( 'ok' => true ), 200 );
}

/**
 * Mollie: a payment changed; look it up and mark its registration paid, or,
 * for a payment already marked paid, look up its refunds and chargebacks.
 *
 * @param WP_REST_Request $request Request (form field id).
 * @return WP_REST_Response
 */
function chkm_pay_mollie_webhook( $request ) {
	global $wpdb;
	$id = sanitize_text_field( (string) $request->get_param( 'id' ) );
	if ( ! preg_match( '/^tr_[A-Za-z0-9]+$/', $id ) ) {
		return new WP_REST_Response( array( 'ok' => false ), 400 );
	}
	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- the add-on's own table.
	$reg_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT registration_id FROM ' . chkm_pay_table( 'registrations' ) . " WHERE session = %s AND session_via = 'mollie'", $id ) );
	$reg    = $reg_id ? chkm_get_registration( $reg_id ) : chkm_pay_registration_by_ref( 'mollie', $id );
	$event  = $reg ? chkm_get_event( $reg->event_id ) : null;
	$row    = $reg ? chkm_pay_row( $reg ) : null;
	if ( $row && ! empty( $row->paid_at ) && 'mollie' === $row->paid_via && $id === (string) $row->paid_ref ) {
		chkm_pay_recheck_refunds( $reg );
	} elseif ( $reg && $event && ! chkm_pay_is_paid( $reg ) ) {
		chkm_pay_check_session( $event, $reg );
	}
	return new WP_REST_Response( array( 'ok' => true ), 200 );
}
