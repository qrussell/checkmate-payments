<?php
/**
 * Stripe Checkout.
 *
 * @package CheckMatePayments
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stripe: card, Apple Pay and Google Pay on Stripe's hosted Checkout page.
 * Marked paid on return and by the checkout.session.completed webhook.
 */
class Chkm_Pay_Stripe extends Chkm_Pay_Gateway {

	/** @inheritDoc */
	public function key() {
		return 'stripe';
	}

	/** @inheritDoc */
	public function name() {
		return 'Stripe';
	}

	/** @inheritDoc */
	public function choice() {
		return __( 'Stripe: card, Apple Pay and Google Pay, marked paid automatically', 'checkmate-payments' );
	}

	/** @inheritDoc */
	public function button() {
		return __( 'Pay by card', 'checkmate-payments' );
	}

	/** @inheritDoc */
	public function fields() {
		return array(
			'secret'  => array(
				'label'    => __( 'Secret key', 'checkmate-payments' ),
				'type'     => 'secret',
				'help'     => __( 'In Stripe: Developers → API keys. A restricted key needs write access to Checkout Sessions. Use a test key (sk_test_…) to try it first.', 'checkmate-payments' ),
				'required' => true,
			),
			'webhook' => array(
				'label' => __( 'Webhook signing secret (recommended)', 'checkmate-payments' ),
				'type'  => 'secret',
				'help'  => sprintf(
					/* translators: %s: webhook address */
					__( 'So a payment is marked even when someone closes the page before coming back: in Stripe, Developers → Webhooks → Add endpoint, address %s, event checkout.session.completed. Then paste its signing secret here.', 'checkmate-payments' ),
					rest_url( 'checkmate-payments/v1/stripe' )
				),
			),
		);
	}

	/**
	 * Stripe's API headers.
	 *
	 * @return array
	 */
	private function headers() {
		return array( 'Authorization' => 'Bearer ' . $this->setting( 'secret' ) );
	}

	/** @inheritDoc */
	public function start( $event, $reg, $cents, $back ) {
		$pay    = chkm_pay_activity( $event );
		$people = chkm_pay_people_count( $reg );
		$body   = array(
			'mode'                => 'payment',
			'client_reference_id' => (string) $reg->id,
			'success_url'         => $back . '&chkm_session={CHECKOUT_SESSION_ID}',
			'cancel_url'          => add_query_arg( 'chkm_pay', 'cancel', $back ),
			'line_items'          => array(
				array(
					'quantity'   => $people,
					'price_data' => array(
						'currency'     => strtolower( chkm_pay_settings()['currency'] ),
						'unit_amount'  => (int) $pay->price_cents,
						'product_data' => array( 'name' => mb_substr( (string) $event->title, 0, 200 ) ),
					),
				),
			),
			'metadata'            => array(
				'chkm_registration' => (string) $reg->id,
				'chkm_code'         => (string) $reg->confirmation_code,
			),
		);
		if ( is_email( $reg->email ) ) {
			$body['customer_email'] = (string) $reg->email;
		}
		$answer = chkm_pay_request( 'POST', 'https://api.stripe.com/v1/checkout/sessions', $this->headers(), $body );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		if ( 200 !== $answer['code'] || empty( $answer['data']['url'] ) || empty( $answer['data']['id'] ) ) {
			return new WP_Error( 'chkm_pay_stripe', chkm_pay_error_text( $answer ) );
		}
		return array(
			'session'  => (string) $answer['data']['id'],
			'redirect' => (string) $answer['data']['url'],
		);
	}

	/** @inheritDoc */
	public function check( $event, $reg, $session, array $query ) {
		$answer = chkm_pay_request( 'GET', 'https://api.stripe.com/v1/checkout/sessions/' . rawurlencode( $session ), $this->headers() );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		if ( 200 !== $answer['code'] ) {
			return new WP_Error( 'chkm_pay_stripe', chkm_pay_error_text( $answer ) );
		}
		return self::paid_from_session( $reg, $answer['data'] );
	}

	/**
	 * What a Checkout session says was paid for a registration.
	 *
	 * @param object $reg     Registration row.
	 * @param array  $session Stripe Checkout session.
	 * @return array{ref: string, cents: int}|null
	 */
	public static function paid_from_session( $reg, array $session ) {
		if ( 'paid' !== ( $session['payment_status'] ?? '' ) || (string) ( $session['client_reference_id'] ?? '' ) !== (string) $reg->id ) {
			return null;
		}
		return array(
			'ref'   => is_string( $session['payment_intent'] ?? null ) ? $session['payment_intent'] : (string) ( $session['id'] ?? '' ),
			'cents' => (int) ( $session['amount_total'] ?? 0 ),
		);
	}

	/**
	 * Check a Stripe webhook's signature (Stripe-Signature: t=...,v1=...).
	 *
	 * @param string $payload   Raw body.
	 * @param string $header    Stripe-Signature header.
	 * @param string $secret    Webhook signing secret (whsec_...).
	 * @param int    $now       Unix time.
	 * @param int    $tolerance Seconds allowed between signing and now.
	 * @return bool
	 */
	public static function signature_ok( $payload, $header, $secret, $now, $tolerance = 300 ) {
		if ( '' === $secret || '' === $header ) {
			return false;
		}
		$time       = 0;
		$signatures = array();
		foreach ( explode( ',', $header ) as $part ) {
			$pair = explode( '=', trim( $part ), 2 );
			if ( 2 !== count( $pair ) ) {
				continue;
			}
			if ( 't' === $pair[0] ) {
				$time = (int) $pair[1];
			} elseif ( 'v1' === $pair[0] ) {
				$signatures[] = $pair[1];
			}
		}
		if ( ! $time || abs( $now - $time ) > $tolerance ) {
			return false;
		}
		$expected = hash_hmac( 'sha256', $time . '.' . $payload, $secret );
		foreach ( $signatures as $signature ) {
			if ( hash_equals( $expected, $signature ) ) {
				return true;
			}
		}
		return false;
	}
}
