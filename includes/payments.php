<?php
/**
 * How each activity takes payment, whether each registration is paid, and
 * everything CheckMate shows about it (through its add-on hooks).
 *
 * An activity's payment method is one of:
 * - link:    a link to any payment or giving page; staff tick Paid.
 * - tithely, pushpay: the site's Tithe.ly or Pushpay giving link (Settings);
 *            staff tick Paid.
 * - an online provider (stripe, paypal, square, authorizenet, braintree,
 *   mollie, razorpay) with a price per person, marked paid automatically.
 *
 * @package CheckMatePayments
 */

defined( 'ABSPATH' ) || exit;

// ---------------------------------------------------------------------------
// Activities

/**
 * How an activity takes payment.
 *
 * @param object|int $event Event row or id.
 * @return object method, price_cents, payment_url, payment_note
 */
function chkm_pay_activity( $event ) {
	global $wpdb;
	$id  = is_object( $event ) ? (int) $event->id : (int) $event;
	$row = $id ? $wpdb->get_row( $wpdb->prepare( 'SELECT method, price_cents, payment_url, payment_note FROM ' . chkm_pay_table( 'activities' ) . ' WHERE event_id = %d', $id ) ) : null; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- the add-on's own table.
	return (object) array(
		'method'       => $row ? (string) $row->method : 'link',
		'price_cents'  => $row ? (int) $row->price_cents : 0,
		'payment_url'  => $row ? (string) $row->payment_url : '',
		'payment_note' => $row ? (string) $row->payment_note : '',
	);
}

/**
 * Save how an activity takes payment.
 *
 * @param int   $event_id Activity id.
 * @param array $data     method, price (typed), payment_url, payment_note.
 */
function chkm_pay_save_activity( $event_id, array $data ) {
	global $wpdb;
	$method = sanitize_key( (string) ( $data['method'] ?? 'link' ) );
	$row    = array(
		'event_id'     => (int) $event_id,
		'method'       => isset( chkm_pay_methods( true )[ $method ] ) ? $method : 'link',
		'price_cents'  => chkm_pay_parse_price( $data['price'] ?? '' ),
		'payment_url'  => chkm_pay_clean_url( $data['payment_url'] ?? '' ),
		'payment_note' => mb_substr( trim( sanitize_text_field( (string) ( $data['payment_note'] ?? '' ) ) ), 0, 200 ),
		'updated_at'   => current_time( 'mysql', true ),
	);
	$table  = chkm_pay_table( 'activities' );
	$have   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . $table . ' WHERE event_id = %d', (int) $event_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- the add-on's own table.
	if ( $have ) {
		$wpdb->update( $table, $row, array( 'id' => $have ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	} else {
		$wpdb->insert( $table, $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
}

/**
 * The giving buttons set up in Settings (Tithe.ly, Pushpay).
 *
 * @return array<string, array{name: string, url: string, label: string}>
 */
function chkm_pay_giving() {
	$s   = chkm_pay_settings();
	$out = array();
	foreach ( array(
		'tithely' => 'Tithe.ly',
		'pushpay' => 'Pushpay',
	) as $key => $name ) {
		if ( '' !== (string) $s[ $key . '_url' ] ) {
			$out[ $key ] = array(
				'name'  => $name,
				'url'   => (string) $s[ $key . '_url' ],
				/* translators: %s: Tithe.ly or Pushpay */
				'label' => '' !== (string) $s[ $key . '_label' ] ? (string) $s[ $key . '_label' ] : sprintf( __( 'Give with %s', 'checkmate-payments' ), $name ),
			);
		}
	}
	return $out;
}

/**
 * Ways an activity can take payment: a link always, the giving buttons that
 * are set up, and the online providers that are connected.
 *
 * @param bool $all Every way, set up or not.
 * @return array<string, string> Key => label.
 */
function chkm_pay_methods( $all = false ) {
	$out    = array( 'link' => __( 'Link to a payment page (staff tick Paid)', 'checkmate-payments' ) );
	$giving = chkm_pay_giving();
	foreach ( array(
		'tithely' => 'Tithe.ly',
		'pushpay' => 'Pushpay',
	) as $key => $name ) {
		if ( $all || isset( $giving[ $key ] ) ) {
			/* translators: %s: Tithe.ly or Pushpay */
			$out[ $key ] = sprintf( __( '%s giving page from Settings (staff tick Paid)', 'checkmate-payments' ), $name );
		}
	}
	foreach ( chkm_pay_gateways() as $key => $gateway ) {
		if ( $all || $gateway->connected() ) {
			$out[ $key ] = $gateway->choice();
		}
	}
	return $out;
}

/**
 * An activity's method, falling back to the link when the chosen one is no
 * longer set up.
 *
 * @param object $event Event row.
 * @return string
 */
function chkm_pay_event_method( $event ) {
	$method = chkm_pay_activity( $event )->method;
	return isset( chkm_pay_methods()[ $method ] ) ? $method : 'link';
}

/**
 * The online provider an activity takes payment with, if any (needs a price).
 *
 * @param object $event Event row.
 * @return Chkm_Pay_Gateway|null
 */
function chkm_pay_event_gateway( $event ) {
	$gateway = chkm_pay_gateway( chkm_pay_event_method( $event ) );
	return $gateway && chkm_pay_activity( $event )->price_cents > 0 ? $gateway : null;
}

/**
 * The payment page link of an activity that doesn't take payment online.
 *
 * @param object $event Event row.
 * @return string Link (placeholders not filled), or ''.
 */
function chkm_pay_event_link( $event ) {
	$method = chkm_pay_event_method( $event );
	$giving = chkm_pay_giving();
	if ( isset( $giving[ $method ] ) ) {
		return $giving[ $method ]['url'];
	}
	return 'link' === $method ? chkm_pay_activity( $event )->payment_url : '';
}

/**
 * Whether an activity asks people to pay.
 *
 * @param object $event Event row.
 * @return bool
 */
function chkm_pay_event_takes_payment( $event ) {
	return null !== chkm_pay_event_gateway( $event ) || '' !== chkm_pay_event_link( $event );
}

// ---------------------------------------------------------------------------
// Registrations

/**
 * How many people a registration is for (at least 1).
 *
 * @param object $reg Registration row.
 * @return int
 */
function chkm_pay_people_count( $reg ) {
	return max( 1, count( chkm_get_registration_people( $reg->id ) ) );
}

/**
 * What a registration owes: the price per person times its people.
 *
 * @param object $event Event row.
 * @param object $reg   Registration row.
 * @return int Cents (0 when the activity has no price).
 */
function chkm_pay_amount_due( $event, $reg ) {
	return chkm_pay_activity( $event )->price_cents * chkm_pay_people_count( $reg );
}

/**
 * A registration's payment row.
 *
 * @param object|int $reg Registration row or id.
 * @return object|null
 */
function chkm_pay_row( $reg ) {
	global $wpdb;
	$id = is_object( $reg ) ? (int) $reg->id : (int) $reg;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . chkm_pay_table( 'registrations' ) . ' WHERE registration_id = %d', $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- the add-on's own table.
}

/**
 * Refund states that undo a payment: refunded in full, a chargeback still
 * open (the money is held), or a chargeback lost.
 *
 * @return string[]
 */
function chkm_pay_unpaid_states() {
	return array( 'refunded', 'disputed', 'dispute_lost' );
}

/**
 * Whether a registration is paid: marked paid, and not refunded in full or
 * held by a chargeback since. A part refund leaves it paid.
 *
 * @param object|int $reg Registration row or id.
 * @return bool
 */
function chkm_pay_is_paid( $reg ) {
	$row = chkm_pay_row( $reg );
	return $row && ! empty( $row->paid_at ) && ! in_array( (string) ( $row->refund_state ?? '' ), chkm_pay_unpaid_states(), true );
}

/**
 * Whether a registration was paid and then refunded or charged back, so it
 * shows that instead of a Pay button and is never marked paid again by a
 * provider's answer (staff can still tick Paid).
 *
 * @param object|null $row Payment row.
 * @return bool
 */
function chkm_pay_was_undone( $row ) {
	return $row && ! empty( $row->paid_at ) && in_array( (string) ( $row->refund_state ?? '' ), chkm_pay_unpaid_states(), true );
}

/**
 * Write a registration's payment row.
 *
 * @param object $reg    Registration row.
 * @param array  $fields Columns to set.
 */
function chkm_pay_write_row( $reg, array $fields ) {
	global $wpdb;
	$table                = chkm_pay_table( 'registrations' );
	$fields['updated_at'] = current_time( 'mysql', true );
	$row                  = chkm_pay_row( $reg );
	if ( $row ) {
		$wpdb->update( $table, $fields, array( 'id' => (int) $row->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return;
	}
	$fields['registration_id'] = (int) $reg->id;
	$fields['event_id']        = (int) $reg->event_id;
	$wpdb->insert( $table, $fields ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

/**
 * Remember the checkout a registration is paying with.
 *
 * @param object $reg     Registration row.
 * @param string $via     Provider key.
 * @param string $session The provider's checkout id.
 */
function chkm_pay_set_session( $reg, $via, $session ) {
	chkm_pay_write_row(
		$reg,
		array(
			'session'     => mb_substr( (string) $session, 0, 191 ),
			'session_via' => (string) $via,
		)
	);
}

/**
 * Mark a registration paid or not paid, and log it in the workspace Log.
 *
 * @param object   $reg    Registration row.
 * @param bool     $paid   True for paid.
 * @param int      $by     User who ticked it (0 for an online payment).
 * @param string   $via    staff, or the provider's key.
 * @param string   $ref    The payment's id at the provider.
 * @param int|null $amount Cents paid online.
 * @return bool Whether it changed.
 */
function chkm_pay_set_paid( $reg, $paid, $by, $via = 'staff', $ref = '', $amount = null ) {
	if ( chkm_pay_is_paid( $reg ) === (bool) $paid ) {
		return false;
	}
	chkm_pay_write_row(
		$reg,
		array(
			'paid_at'         => $paid ? current_time( 'mysql', true ) : null,
			'paid_by'         => $paid ? (int) $by : 0,
			'paid_via'        => $paid ? (string) $via : '',
			'paid_ref'        => $paid ? mb_substr( (string) $ref, 0, 191 ) : '',
			'paid_amount'     => $paid && null !== $amount ? (int) $amount : 0,
			'refund_state'    => '',
			'refunded_amount' => 0,
			'refund_at'       => null,
		)
	);
	chkm_log(
		$paid ? 'registration_paid' : 'registration_unpaid',
		(int) $reg->workspace_id,
		'registration',
		(int) $reg->id,
		array(
			'event_id' => (int) $reg->event_id,
			'code'     => (string) $reg->confirmation_code,
			'via'      => $paid ? (string) $via : '',
			'amount'   => $paid && null !== $amount ? (int) $amount : 0,
		)
	);
	return true;
}

/**
 * A provider's name for a key, or '' for staff.
 *
 * @param string $via Provider key.
 * @return string
 */
function chkm_pay_via_name( $via ) {
	$gateway = chkm_pay_gateway( (string) $via );
	return $gateway ? $gateway->name() : '';
}

/**
 * The link to pay a registration, for its messages: the payment page (with
 * its placeholders filled), or the registration page with its Pay button.
 * Only for confirmed registrations not paid yet.
 *
 * @param object $event Event row.
 * @param object $reg   Registration row.
 * @return string Link, or ''.
 */
function chkm_pay_link_for( $event, $reg ) {
	if ( ! chkm_pay_event_takes_payment( $event ) || 'confirmed' !== (string) $reg->status || chkm_pay_is_paid( $reg ) || chkm_pay_was_undone( chkm_pay_row( $reg ) ) ) {
		return '';
	}
	if ( chkm_pay_event_gateway( $event ) ) {
		return chkm_registration_manage_url( $event, $reg );
	}
	return chkm_pay_fill_link( chkm_pay_event_link( $event ), chkm_pay_amount_due( $event, $reg ), (string) $reg->confirmation_code );
}

// ---------------------------------------------------------------------------
// The activity form

add_action( 'chkm_activity_registration_fields', 'chkm_pay_activity_fields', 10, 1 );
/**
 * Payment rows of the activity form.
 *
 * @param object|null $event Event row, or null for a new activity.
 */
function chkm_pay_activity_fields( $event ) {
	$pay     = $event ? chkm_pay_activity( $event ) : chkm_pay_activity( 0 );
	$methods = chkm_pay_methods();
	$current = isset( $methods[ $pay->method ] ) ? $pay->method : 'link';
	$online  = array_intersect_key( $methods, chkm_pay_gateways() );
	$price   = $pay->price_cents > 0 ? chkm_pay_decimal( $pay->price_cents ) : '';
	?>
	<tr>
		<th scope="row"><?php esc_html_e( 'Payment', 'checkmate-payments' ); ?></th>
		<td>
			<fieldset class="chkm-payment-method">
				<?php foreach ( $methods as $key => $label ) : ?>
					<label><input type="radio" name="chkm_pay_method" value="<?php echo esc_attr( $key ); ?>" <?php checked( $current, $key ); ?>> <?php echo esc_html( $label ); ?></label><br>
				<?php endforeach; ?>
			</fieldset>
			<?php if ( current_user_can( CHKM_CAP_MANAGE_SETTINGS ) ) : ?>
				<p class="description"><a href="<?php echo esc_url( admin_url( 'admin.php?page=chkm-settings#chkm-payments' ) ); ?>"><?php esc_html_e( 'Connect payment providers or set up giving buttons in Settings', 'checkmate-payments' ); ?></a></p>
			<?php endif; ?>
			<p><label for="chkm-price"><?php esc_html_e( 'Price per person', 'checkmate-payments' ); ?></label><br>
			<input type="text" inputmode="decimal" id="chkm-price" name="chkm_pay_price" style="width: 9em;" value="<?php echo esc_attr( $price ); ?>" placeholder="25.00"> <?php echo esc_html( chkm_pay_settings()['currency'] ); ?></p>
			<p class="description">
				<?php
				echo esc_html(
					$online
						? __( 'Needed for online payment: each registration pays the price times its people. With a link or giving page it is shown and fills in {amount}. Leave empty for a free activity.', 'checkmate-payments' )
						: __( 'Optional: shown to people who register, and fills in {amount} in a payment link.', 'checkmate-payments' )
				);
				?>
			</p>
		</td>
	</tr>
	<tr>
		<th scope="row"><label for="chkm-payment-url"><?php esc_html_e( 'Payment page', 'checkmate-payments' ); ?></label></th>
		<td>
			<input type="text" inputmode="url" autocomplete="url" id="chkm-payment-url" name="chkm_pay_url" class="large-text" placeholder="https://" value="<?php echo esc_attr( $pay->payment_url ); ?>">
			<p class="description"><?php esc_html_e( 'For the first choice above: a link to your payment or giving page (Kindrid, Square, PayPal or any other). {amount} and {code} in the link are replaced with the amount due and the confirmation code. People who register get a Pay now button, and staff tick Paid on each registration once the payment comes in.', 'checkmate-payments' ); ?></p>
			<label for="chkm-payment-note" class="screen-reader-text"><?php esc_html_e( 'Payment note', 'checkmate-payments' ); ?></label>
			<input type="text" id="chkm-payment-note" name="chkm_pay_note" class="large-text" maxlength="200" placeholder="<?php esc_attr_e( 'e.g. $25 per child. Choose the Camp fund.', 'checkmate-payments' ); ?>" value="<?php echo esc_attr( $pay->payment_note ); ?>">
			<p class="description"><?php esc_html_e( 'Optional. Shown above the Pay button: the amount, or which fund to choose.', 'checkmate-payments' ); ?></p>
		</td>
	</tr>
	<?php
}

add_action( 'chkm_activity_registration_hidden_fields', 'chkm_pay_activity_hidden_fields' );
/**
 * The payment fields as hidden inputs, when registration is off.
 *
 * @param object|null $event Event row, or null for a new activity.
 */
function chkm_pay_activity_hidden_fields( $event ) {
	$pay = $event ? chkm_pay_activity( $event ) : chkm_pay_activity( 0 );
	foreach ( array(
		'chkm_pay_method' => $pay->method,
		'chkm_pay_price'  => $pay->price_cents > 0 ? chkm_pay_decimal( $pay->price_cents ) : '',
		'chkm_pay_url'    => $pay->payment_url,
		'chkm_pay_note'   => $pay->payment_note,
	) as $name => $value ) {
		printf( '<input type="hidden" name="%1$s" value="%2$s">', esc_attr( $name ), esc_attr( $value ) );
	}
}

add_action( 'chkm_activity_saved', 'chkm_pay_activity_saved', 10, 2 );
/**
 * Save the payment fields with the activity (CheckMate checked the nonce and
 * the permission to manage activities).
 *
 * @param int   $event_id Activity id.
 * @param array $post     Submitted form.
 */
function chkm_pay_activity_saved( $event_id, $post ) {
	if ( ! isset( $post['chkm_pay_method'] ) ) {
		return;
	}
	chkm_pay_save_activity(
		$event_id,
		array(
			'method'       => $post['chkm_pay_method'],
			'price'        => $post['chkm_pay_price'] ?? '',
			'payment_url'  => $post['chkm_pay_url'] ?? '',
			'payment_note' => $post['chkm_pay_note'] ?? '',
		)
	);
}

// ---------------------------------------------------------------------------
// The Registrations table

add_filter( 'chkm_events_notices', 'chkm_pay_notices' );
/**
 * Notices after ticking Paid.
 *
 * @param array $messages Flag => type, text.
 * @return array
 */
function chkm_pay_notices( $messages ) {
	$messages['reg_paid']      = array( 'success', __( 'Marked paid.', 'checkmate-payments' ) );
	$messages['reg_unpaid']    = array( 'success', __( 'Marked not paid.', 'checkmate-payments' ) );
	$messages['reg_paid_same'] = array( 'info', __( 'Nothing changed.', 'checkmate-payments' ) );
	return $messages;
}

add_action( 'chkm_registrations_summary', 'chkm_pay_registrations_summary', 10, 2 );
/**
 * "Not paid yet: N registrations." after the counts.
 *
 * @param object   $event Event row.
 * @param object[] $regs  Registrations.
 */
function chkm_pay_registrations_summary( $event, $regs ) {
	if ( ! chkm_pay_event_takes_payment( $event ) ) {
		return;
	}
	$unpaid = 0;
	foreach ( $regs as $reg ) {
		if ( 'confirmed' === $reg->status && ! chkm_pay_is_paid( $reg ) ) {
			++$unpaid;
		}
	}
	echo ' ' . esc_html(
		sprintf(
			/* translators: %d: confirmed registrations not marked paid */
			_n( 'Not paid yet: %d registration.', 'Not paid yet: %d registrations.', $unpaid, 'checkmate-payments' ),
			$unpaid
		)
	);
}

add_filter( 'chkm_registration_columns', 'chkm_pay_registration_columns', 10, 2 );
/**
 * The Paid column, for activities that take payment.
 *
 * @param array  $columns Key => heading.
 * @param object $event   Event row.
 * @return array
 */
function chkm_pay_registration_columns( $columns, $event ) {
	if ( chkm_pay_event_takes_payment( $event ) ) {
		$columns['paid'] = __( 'Paid', 'checkmate-payments' );
	}
	return $columns;
}

/**
 * When and how a registration was paid, for staff.
 *
 * @param object $row Payment row.
 * @return string
 */
function chkm_pay_paid_text( $row ) {
	$when = wp_date( get_option( 'date_format' ), strtotime( $row->paid_at . ' UTC' ) );
	$name = chkm_pay_via_name( (string) $row->paid_via );
	if ( '' === $name ) {
		return (string) $when;
	}
	/* translators: 1: date, 2: Stripe, PayPal or another provider, 3: amount */
	$text = sprintf( __( '%1$s, %2$s %3$s', 'checkmate-payments' ), $when, $name, (int) $row->paid_amount > 0 ? chkm_pay_money( (int) $row->paid_amount ) : '' );
	if ( 'partial' === ( $row->refund_state ?? '' ) && (int) $row->refunded_amount > 0 ) {
		/* translators: 1: when and how it was paid, 2: amount refunded */
		$text = sprintf( __( '%1$s (refunded %2$s)', 'checkmate-payments' ), $text, chkm_pay_money( (int) $row->refunded_amount ) );
	}
	return $text;
}

/**
 * What happened to a payment that was refunded or charged back.
 *
 * @param object $row Payment row.
 * @return string
 */
function chkm_pay_undone_text( $row ) {
	switch ( (string) $row->refund_state ) {
		case 'disputed':
			return __( 'This payment is disputed: the card holder asked their bank to take it back.', 'checkmate-payments' );
		case 'dispute_lost':
			return __( 'This payment was charged back by the card holder\'s bank.', 'checkmate-payments' );
	}
	if ( (int) $row->refunded_amount > 0 ) {
		/* translators: %s: amount refunded */
		return sprintf( __( 'This payment was refunded: %s.', 'checkmate-payments' ), chkm_pay_money( (int) $row->refunded_amount ) );
	}
	return __( 'This payment was refunded.', 'checkmate-payments' );
}

add_action( 'chkm_registration_cell_paid', 'chkm_pay_registration_cell', 10, 3 );
/**
 * The Paid cell: a tick for staff who manage registrations, text for others.
 *
 * @param object $event  Event row.
 * @param object $reg    Registration row.
 * @param bool   $manage Whether the viewer manages registrations.
 */
function chkm_pay_registration_cell( $event, $reg, $manage ) {
	$row  = chkm_pay_row( $reg );
	$paid = chkm_pay_is_paid( $reg );
	$when = $paid ? chkm_pay_paid_text( $row ) : ( chkm_pay_was_undone( $row ) ? chkm_pay_undone_text( $row ) : '' );
	if ( ! $manage || 'cancelled' === $reg->status ) {
		echo esc_html( $when );
		return;
	}
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chkm-paid-form">
		<input type="hidden" name="action" value="chkm_pay_mark_paid">
		<input type="hidden" name="registration_id" value="<?php echo esc_attr( (string) $reg->id ); ?>">
		<input type="hidden" name="paid" value="<?php echo $paid ? '0' : '1'; ?>">
		<?php wp_nonce_field( 'chkm_pay_mark_paid' ); ?>
		<?php
		if ( function_exists( 'chkm_in_app_field' ) ) {
			chkm_in_app_field();
		}
		?>
		<label>
			<input type="checkbox" <?php checked( $paid ); ?> onchange="this.form.submit()">
			<?php echo esc_html( $paid ? $when : __( 'Paid', 'checkmate-payments' ) ); ?>
		</label>
		<?php if ( ! $paid && '' !== $when ) : ?>
			<br><span class="chkm-pay-refunded"><?php echo esc_html( $when ); ?></span>
		<?php endif; ?>
		<noscript><button type="submit" class="button button-small"><?php echo $paid ? esc_html__( 'Not paid', 'checkmate-payments' ) : esc_html__( 'Mark paid', 'checkmate-payments' ); ?></button></noscript>
	</form>
	<?php
}

add_action( 'admin_post_chkm_pay_mark_paid', 'chkm_pay_handle_mark_paid' );
/** Form handler: staff tick or untick Paid on a registration. */
function chkm_pay_handle_mark_paid() {
	check_admin_referer( 'chkm_pay_mark_paid' );
	$reg   = chkm_get_registration( isset( $_POST['registration_id'] ) ? absint( $_POST['registration_id'] ) : 0 );
	$event = $reg ? chkm_get_event( $reg->event_id ) : null;
	chkm_require_event_permission( 'manage_registrations', $event );
	$paid    = ! empty( $_POST['paid'] );
	$changed = $reg && 'cancelled' !== $reg->status && chkm_pay_set_paid( $reg, $paid, get_current_user_id() );
	wp_safe_redirect(
		chkm_events_admin_url(
			array(
				'action'      => 'edit',
				'event'       => $event ? $event->id : 0,
				'chkm_notice' => $changed ? ( $paid ? 'reg_paid' : 'reg_unpaid' ) : 'reg_paid_same',
			)
		) . '#chkm-registrations'
	);
	exit;
}

// ---------------------------------------------------------------------------
// Messages, CSV, Log and site transfer

add_filter( 'chkm_registration_message_vars', 'chkm_pay_message_vars', 10, 4 );
/**
 * The payment link in confirmation and reminder messages.
 *
 * @param array  $vars  Message parts.
 * @param object $event Event row.
 * @param object $reg   Registration row.
 * @param string $kind  confirmed, waitlisted, promoted, cancelled or reminder.
 * @return array
 */
function chkm_pay_message_vars( $vars, $event, $reg, $kind ) {
	if ( 'cancelled' === $kind || 'waitlisted' === $kind ) {
		return $vars;
	}
	$url = chkm_pay_link_for( $event, $reg );
	if ( '' === $url ) {
		return $vars;
	}
	$note  = chkm_pay_activity( $event )->payment_note;
	$lines = array();
	if ( '' !== $note ) {
		$lines[] = $note;
	}
	if ( chkm_pay_event_gateway( $event ) ) {
		/* translators: 1: amount, 2: link to the registration page */
		$lines[] = sprintf( __( 'Pay %1$s online: %2$s', 'checkmate-payments' ), chkm_pay_money( chkm_pay_amount_due( $event, $reg ) ), $url );
	} else {
		/* translators: 1: payment page link, 2: confirmation code */
		$lines[] = sprintf( __( 'Pay here: %1$s (if it asks for a note, add your code %2$s)', 'checkmate-payments' ), $url, $reg->confirmation_code );
	}
	$vars['more']   = (array) ( $vars['more'] ?? array() );
	$vars['more'][] = implode( "\n", $lines );
	return $vars;
}

add_filter( 'chkm_registration_csv_columns', 'chkm_pay_csv_columns' );
/**
 * Paid and Amount paid columns in the registrations CSV.
 *
 * @param array $columns Key => heading.
 * @return array
 */
function chkm_pay_csv_columns( $columns ) {
	$columns['paid']        = __( 'Paid', 'checkmate-payments' );
	$columns['paid_amount'] = __( 'Amount paid', 'checkmate-payments' );
	$columns['refunded']    = __( 'Refunded', 'checkmate-payments' );
	return $columns;
}

add_filter( 'chkm_registration_csv_value', 'chkm_pay_csv_value', 10, 4 );
/**
 * A cell of the payment columns.
 *
 * @param string        $value Default.
 * @param string        $key   Column.
 * @param object        $reg   Registration row.
 * @param \DateTimeZone $tz    Site time zone.
 * @return string
 */
function chkm_pay_csv_value( $value, $key, $reg, $tz ) {
	if ( 'paid' !== $key && 'paid_amount' !== $key && 'refunded' !== $key ) {
		return $value;
	}
	$row = chkm_pay_row( $reg );
	if ( ! $row || empty( $row->paid_at ) ) {
		return '';
	}
	if ( 'refunded' === $key ) {
		$state = (string) $row->refund_state;
		if ( 'disputed' === $state || 'dispute_lost' === $state ) {
			return 'disputed' === $state ? __( 'Disputed', 'checkmate-payments' ) : __( 'Charged back', 'checkmate-payments' );
		}
		return (int) $row->refunded_amount > 0 ? chkm_pay_decimal( (int) $row->refunded_amount ) : '';
	}
	if ( 'paid' === $key ) {
		return chkm_format_utc( $row->paid_at, $tz );
	}
	return (int) $row->paid_amount > 0 ? chkm_pay_decimal( (int) $row->paid_amount ) : '';
}

add_filter( 'chkm_log_entry_text', 'chkm_pay_log_text', 10, 3 );
/**
 * Sentences for the add-on's Log entries.
 *
 * @param string $text Default.
 * @param object $row  Log row.
 * @param array  $d    Details.
 * @return string
 */
function chkm_pay_log_text( $text, $row, $d ) {
	$name = chkm_pay_via_name( (string) ( $d['via'] ?? '' ) );
	switch ( $row->action ) {
		case 'registration_paid':
			if ( '' !== $name ) {
				/* translators: 1: confirmation code, 2: payment provider, 3: amount */
				return sprintf( __( 'Registration %1$s was paid online with %2$s: %3$s.', 'checkmate-payments' ), $d['code'] ?? '', $name, chkm_pay_money( (int) ( $d['amount'] ?? 0 ) ) );
			}
			/* translators: %s: confirmation code */
			return sprintf( __( 'Marked registration %s paid.', 'checkmate-payments' ), $d['code'] ?? '' );
		case 'registration_unpaid':
			/* translators: %s: confirmation code */
			return sprintf( __( 'Marked registration %s not paid.', 'checkmate-payments' ), $d['code'] ?? '' );
		case 'registration_refunded':
			$amount = chkm_pay_money( (int) ( $d['amount'] ?? 0 ) );
			if ( ! empty( $d['full'] ) ) {
				/* translators: 1: confirmation code, 2: payment provider, 3: amount */
				return sprintf( __( 'Registration %1$s was refunded in full at %2$s (%3$s); it is not paid any more.', 'checkmate-payments' ), $d['code'] ?? '', $name, $amount );
			}
			/* translators: 1: confirmation code, 2: payment provider, 3: amount */
			return sprintf( __( 'Registration %1$s was refunded in part at %2$s: %3$s.', 'checkmate-payments' ), $d['code'] ?? '', $name, $amount );
		case 'registration_disputed':
			/* translators: 1: confirmation code, 2: payment provider */
			return sprintf( __( 'The payment for registration %1$s is disputed at %2$s; it is not paid until the dispute is won.', 'checkmate-payments' ), $d['code'] ?? '', $name );
		case 'registration_dispute_lost':
			/* translators: 1: confirmation code, 2: payment provider */
			return sprintf( __( 'The payment for registration %1$s was charged back at %2$s; it is not paid any more.', 'checkmate-payments' ), $d['code'] ?? '', $name );
		case 'registration_dispute_won':
			/* translators: 1: confirmation code, 2: payment provider */
			return sprintf( __( 'The dispute on registration %1$s was won at %2$s; it is paid again.', 'checkmate-payments' ), $d['code'] ?? '', $name );
		case 'registration_refund_cleared':
			/* translators: 1: confirmation code, 2: payment provider */
			return sprintf( __( '%2$s no longer shows a refund for registration %1$s.', 'checkmate-payments' ), $d['code'] ?? '', $name );
		case 'payment_failed':
			/* translators: 1: payment provider, 2: confirmation code, 3: the provider's error */
			return sprintf( __( '%1$s checkout for registration %2$s could not start: %3$s', 'checkmate-payments' ), $name, $d['code'] ?? '', $d['error'] ?? '' );
		case 'payment_settings_saved':
			return __( 'Changed the payment settings.', 'checkmate-payments' );
	}
	return $text;
}

add_filter( 'chkm_transfer_tables', 'chkm_pay_transfer_tables' );
/**
 * Each activity's payment choice goes with a site transfer.
 *
 * @param array $tables Add-on tables.
 * @return array
 */
function chkm_pay_transfer_tables( $tables ) {
	$tables['pay_activities'] = array(
		'group' => 'setup',
		'refs'  => array( 'event_id' => 'events' ),
	);
	return $tables;
}

add_filter( 'chkm_transfer_option_rules', 'chkm_pay_transfer_options' );
/**
 * The currency and giving links go with a site transfer; provider keys never.
 *
 * @param array $rules Option => keys to drop.
 * @return array
 */
function chkm_pay_transfer_options( $rules ) {
	$drop = array();
	foreach ( chkm_pay_gateways() as $key => $gateway ) {
		foreach ( array_keys( $gateway->fields() ) as $field ) {
			$drop[] = $key . '_' . $field;
		}
	}
	$rules[ CHKM_PAY_OPTION ] = $drop;
	return $rules;
}
