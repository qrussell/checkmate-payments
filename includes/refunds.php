<?php
/**
 * Refunds and chargebacks of online payments.
 *
 * A registration paid online is marked not paid again when the payment is
 * refunded in full, while a chargeback (dispute) is open, or when one is
 * lost; a part refund leaves it paid and shows the amount. How each provider
 * tells us:
 * - Stripe: its webhook (charge.refunded, charge.dispute.*), and the daily check.
 * - Mollie: its webhook, which Mollie calls on refunds and chargebacks too.
 * - PayPal, Square, Razorpay: the daily check asks them.
 * - Authorize.net, Braintree, payment links and giving buttons: staff untick Paid.
 *
 * Every change is written to the workspace Log, and the registration's page
 * says the payment was refunded instead of offering to pay again.
 *
 * @package CheckMatePayments
 */

defined( 'ABSPATH' ) || exit;

/** Daily check of recent online payments with providers that have no webhook here. */
const CHKM_PAY_REFUND_CRON = 'chkm_pay_refund_check';

/** How far back the daily check looks (days since the payment). */
const CHKM_PAY_REFUND_DAYS = 120;

/** Payments the daily check asks about at most, per run. */
const CHKM_PAY_REFUND_BATCH = 40;

/**
 * The refund state a payment is in, from what a provider said and what was
 * known before. Keys missing from $found keep the earlier value.
 *
 * @param string $before      Earlier state: '', partial, refunded, disputed or dispute_lost.
 * @param int    $before_cents Earlier refunded amount.
 * @param int    $paid_cents  Amount paid (0 when unknown).
 * @param array  $found       refunded (cents), partial, disputed, lost.
 * @return array{state: string, refunded: int}
 */
function chkm_pay_refund_state( $before, $before_cents, $paid_cents, array $found ) {
	$refunded = isset( $found['refunded'] ) ? max( 0, (int) $found['refunded'] ) : (int) $before_cents;
	$disputed = isset( $found['disputed'] ) ? (bool) $found['disputed'] : 'disputed' === $before;
	$lost     = isset( $found['lost'] ) ? (bool) $found['lost'] : 'dispute_lost' === $before;
	$partial  = ! empty( $found['partial'] ) || ( ! isset( $found['refunded'] ) && 'partial' === $before );
	if ( $lost ) {
		$state = 'dispute_lost';
	} elseif ( $disputed ) {
		$state = 'disputed';
	} elseif ( $refunded > 0 && ( $paid_cents <= 0 || $refunded >= $paid_cents ) ) {
		$state = 'refunded';
	} elseif ( $refunded > 0 || $partial ) {
		$state = 'partial';
	} else {
		$state = '';
	}
	return array(
		'state'    => $state,
		'refunded' => $refunded,
	);
}

/**
 * Apply what a provider said about refunds and chargebacks to a registration
 * paid online, and log any change.
 *
 * @param object $reg   Registration row.
 * @param array  $found From Chkm_Pay_Gateway::refunds() or a webhook.
 * @return bool Whether anything changed.
 */
function chkm_pay_apply_refund( $reg, array $found ) {
	$row = chkm_pay_row( $reg );
	if ( ! $row || empty( $row->paid_at ) ) {
		return false;
	}
	$before = (string) $row->refund_state;
	$next   = chkm_pay_refund_state( $before, (int) $row->refunded_amount, (int) $row->paid_amount, $found );
	$now    = current_time( 'mysql', true );
	if ( $next['state'] === $before && $next['refunded'] === (int) $row->refunded_amount ) {
		chkm_pay_write_row( $reg, array( 'refund_checked_at' => $now ) );
		return false;
	}
	chkm_pay_write_row(
		$reg,
		array(
			'refund_state'      => $next['state'],
			'refunded_amount'   => $next['refunded'],
			'refund_at'         => $now,
			'refund_checked_at' => $now,
		)
	);
	if ( 'disputed' === $before && in_array( $next['state'], array( '', 'partial' ), true ) ) {
		$action = 'registration_dispute_won'; // Paid again, with any part refund kept.
	} else {
		$action = array(
			'refunded'     => 'registration_refunded',
			'partial'      => 'registration_refunded',
			'disputed'     => 'registration_disputed',
			'dispute_lost' => 'registration_dispute_lost',
		)[ $next['state'] ] ?? 'registration_refund_cleared';
	}
	chkm_log(
		$action,
		(int) $reg->workspace_id,
		'registration',
		(int) $reg->id,
		array(
			'event_id' => (int) $reg->event_id,
			'code'     => (string) $reg->confirmation_code,
			'via'      => (string) $row->paid_via,
			'amount'   => (int) $next['refunded'],
			'full'     => 'refunded' === $next['state'],
		)
	);
	/**
	 * Fires when a registration's payment was refunded or charged back, or
	 * that changed.
	 *
	 * @param object $reg    Registration row.
	 * @param string $state  '', partial, refunded, disputed or dispute_lost.
	 * @param string $before The state before.
	 */
	do_action( 'chkm_pay_refund_changed', $reg, $next['state'], $before );
	return true;
}

/**
 * The registration an online payment belongs to.
 *
 * @param string $via Provider key.
 * @param string $ref The payment's id at the provider.
 * @return object|null Registration row.
 */
function chkm_pay_registration_by_ref( $via, $ref ) {
	global $wpdb;
	if ( '' === (string) $ref ) {
		return null;
	}
	$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT registration_id FROM ' . chkm_pay_table( 'registrations' ) . ' WHERE paid_via = %s AND paid_ref = %s AND paid_at IS NOT NULL ORDER BY id DESC LIMIT 1', (string) $via, (string) $ref ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- the add-on's own table.
	return $id ? chkm_get_registration( $id ) : null;
}

/**
 * Ask the provider about one paid registration and apply the answer.
 *
 * @param object $reg Registration row.
 * @return bool|null Whether it changed; null when the provider can't be asked.
 */
function chkm_pay_recheck_refunds( $reg ) {
	$row     = chkm_pay_row( $reg );
	$gateway = $row && ! empty( $row->paid_at ) ? chkm_pay_gateway( (string) $row->paid_via ) : null;
	if ( ! $gateway || ! $gateway->connected() ) {
		return null;
	}
	$found = $gateway->refunds( (string) $row->paid_ref );
	if ( ! is_array( $found ) ) {
		chkm_pay_write_row( $reg, array( 'refund_checked_at' => current_time( 'mysql', true ) ) );
		return null;
	}
	return chkm_pay_apply_refund( $reg, $found );
}

// ---------------------------------------------------------------------------
// The daily check

add_action( 'init', 'chkm_pay_schedule_refund_check' );
/** Keep the daily check scheduled. */
function chkm_pay_schedule_refund_check() {
	if ( ! wp_next_scheduled( CHKM_PAY_REFUND_CRON ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', CHKM_PAY_REFUND_CRON );
	}
}

add_action( CHKM_PAY_REFUND_CRON, 'chkm_pay_run_refund_check' );
/**
 * Ask the providers about online payments from the last few months that
 * weren't asked about today, a batch at a time.
 *
 * @return int How many registrations changed.
 */
function chkm_pay_run_refund_check() {
	global $wpdb;
	$askable = array();
	foreach ( chkm_pay_gateways() as $key => $gateway ) {
		if ( $gateway->connected() ) {
			$askable[] = $key;
		}
	}
	if ( ! $askable ) {
		return 0;
	}
	$table = chkm_pay_table( 'registrations' );
	$in    = implode( ',', array_fill( 0, count( $askable ), '%s' ) );
	$since = gmdate( 'Y-m-d H:i:s', time() - CHKM_PAY_REFUND_DAYS * DAY_IN_SECONDS );
	$fresh = gmdate( 'Y-m-d H:i:s', time() - 20 * HOUR_IN_SECONDS );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the add-on's own table; $in is placeholders, values passed as one array.
	$ids     = (array) $wpdb->get_col( $wpdb->prepare( "SELECT registration_id FROM {$table} WHERE paid_at IS NOT NULL AND paid_at >= %s AND paid_by = 0 AND paid_ref <> '' AND refund_state NOT IN ('refunded', 'dispute_lost') AND (refund_checked_at IS NULL OR refund_checked_at < %s) AND paid_via IN ({$in}) ORDER BY refund_checked_at ASC, id ASC LIMIT %d", array_merge( array( $since, $fresh ), $askable, array( CHKM_PAY_REFUND_BATCH ) ) ) );
	$changed = 0;
	foreach ( $ids as $id ) {
		$reg = chkm_get_registration( (int) $id );
		if ( $reg && chkm_pay_recheck_refunds( $reg ) ) {
			++$changed;
		}
	}
	return $changed;
}

// ---------------------------------------------------------------------------
// Stripe's webhook events

add_filter( 'chkm_pay_stripe_event', 'chkm_pay_stripe_refund_event', 10, 2 );
/**
 * A refund or dispute event from Stripe's webhook (signature already checked).
 *
 * @param bool  $handled Whether the event was handled.
 * @param array $data    The event.
 * @return bool
 */
function chkm_pay_stripe_refund_event( $handled, array $data ) {
	$type   = (string) ( $data['type'] ?? '' );
	$object = (array) ( $data['data']['object'] ?? array() );
	$intent = is_string( $object['payment_intent'] ?? null ) ? $object['payment_intent'] : '';
	if ( 'charge.refunded' === $type || 'charge.refund.updated' === $type ) {
		$found = array( 'refunded' => (int) ( $object['amount_refunded'] ?? 0 ) );
	} elseif ( 0 === strpos( $type, 'charge.dispute.' ) ) {
		$found = Chkm_Pay_Stripe::state_of_dispute( $object );
	} else {
		return $handled;
	}
	$reg = chkm_pay_registration_by_ref( 'stripe', $intent );
	if ( $reg ) {
		chkm_pay_apply_refund( $reg, $found );
	}
	return true;
}
