<?php
/**
 * Square payment links (Checkout API).
 *
 * @package CheckMatePayments
 */

defined( 'ABSPATH' ) || exit;

/**
 * Square: card, Apple Pay, Google Pay and Cash App Pay on Square's checkout
 * page. CheckMate makes a payment link for the order, and checks the order
 * when the person comes back (or opens their registration again).
 */
class Chkm_Pay_Square extends Chkm_Pay_Gateway {

	const API_VERSION = '2024-10-17';

	/** @inheritDoc */
	public function key() {
		return 'square';
	}

	/** @inheritDoc */
	public function name() {
		return 'Square';
	}

	/** @inheritDoc */
	public function choice() {
		return __( 'Square: card, Apple Pay, Google Pay and Cash App Pay, marked paid automatically', 'checkmate-payments' );
	}

	/** @inheritDoc */
	public function button() {
		return __( 'Pay by card', 'checkmate-payments' );
	}

	/** @inheritDoc */
	public function fields() {
		return array(
			'token'    => array(
				'label'    => __( 'Access token', 'checkmate-payments' ),
				'type'     => 'secret',
				'help'     => __( 'In the Square Developer Console: your application → Credentials. Use the Sandbox access token with Sandbox ticked to try it first.', 'checkmate-payments' ),
				'required' => true,
			),
			'location' => array(
				'label'    => __( 'Location ID', 'checkmate-payments' ),
				'type'     => 'text',
				'help'     => __( 'In the Square Developer Console: Locations. Payments go to this location.', 'checkmate-payments' ),
				'required' => true,
			),
			'sandbox'  => array(
				'label' => __( 'Sandbox (test payments only)', 'checkmate-payments' ),
				'type'  => 'check',
			),
		);
	}

	/**
	 * Square's API address.
	 *
	 * @return string
	 */
	private function base() {
		return $this->sandbox() ? 'https://connect.squareupsandbox.com' : 'https://connect.squareup.com';
	}

	/**
	 * Headers for an API call.
	 *
	 * @return array
	 */
	private function headers() {
		return array(
			'Authorization'  => 'Bearer ' . $this->setting( 'token' ),
			'Square-Version' => self::API_VERSION,
			'Content-Type'   => 'application/json',
		);
	}

	/** @inheritDoc */
	public function start( $event, $reg, $cents, $back ) {
		$pay  = chkm_pay_activity( $event );
		$body = array(
			'idempotency_key'  => wp_generate_uuid4(),
			'order'            => array(
				'location_id'  => $this->setting( 'location' ),
				'reference_id' => 'chkm-' . (int) $reg->id . '-' . $reg->confirmation_code,
				'line_items'   => array(
					array(
						'name'             => mb_substr( (string) $event->title, 0, 255 ),
						'quantity'         => (string) chkm_pay_people_count( $reg ),
						'base_price_money' => array(
							'amount'   => (int) $pay->price_cents,
							'currency' => chkm_pay_settings()['currency'],
						),
					),
				),
			),
			'checkout_options' => array( 'redirect_url' => $back ),
			'payment_note'     => mb_substr( (string) $reg->confirmation_code . ' ' . $event->title, 0, 500 ),
		);
		if ( is_email( $reg->email ) ) {
			$body['pre_populated_data'] = array( 'buyer_email' => (string) $reg->email );
		}
		$answer = chkm_pay_request( 'POST', $this->base() . '/v2/online-checkout/payment-links', $this->headers(), wp_json_encode( $body ) );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		$link = (array) ( $answer['data']['payment_link'] ?? array() );
		if ( 200 !== $answer['code'] || empty( $link['url'] ) || empty( $link['order_id'] ) ) {
			return new WP_Error( 'chkm_pay_square', chkm_pay_error_text( $answer ) );
		}
		return array(
			'session'  => (string) $link['order_id'],
			'redirect' => (string) $link['url'],
		);
	}

	/** @inheritDoc */
	public function check( $event, $reg, $session, array $query ) {
		$answer = chkm_pay_request( 'GET', $this->base() . '/v2/orders/' . rawurlencode( $session ), $this->headers() );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		if ( 200 !== $answer['code'] ) {
			return new WP_Error( 'chkm_pay_square', chkm_pay_error_text( $answer ) );
		}
		return self::paid_from_order( $reg, (array) ( $answer['data']['order'] ?? array() ) );
	}

	/** @inheritDoc */
	public function refunds( $ref ) {
		if ( '' === (string) $ref ) {
			return null;
		}
		$answer = chkm_pay_request( 'GET', $this->base() . '/v2/payments/' . rawurlencode( $ref ), $this->headers() );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		if ( 404 === $answer['code'] ) {
			return null; // An order id from an older payment: nothing to look up.
		}
		if ( 200 !== $answer['code'] ) {
			return new WP_Error( 'chkm_pay_square', chkm_pay_error_text( $answer ) );
		}
		return self::refunds_from_payment( (array) ( $answer['data']['payment'] ?? array() ) );
	}

	/**
	 * Refunds in a Square payment.
	 *
	 * @param array $payment Square payment.
	 * @return array{refunded: int}
	 */
	public static function refunds_from_payment( array $payment ) {
		return array( 'refunded' => (int) ( $payment['refunded_money']['amount'] ?? 0 ) );
	}

	/**
	 * What a Square order says was paid: the sum of its tenders, once nothing
	 * is left to pay.
	 *
	 * @param object $reg   Registration row.
	 * @param array  $order Square order.
	 * @return array{ref: string, cents: int}|null
	 */
	public static function paid_from_order( $reg, array $order ) {
		if ( 0 !== strpos( (string) ( $order['reference_id'] ?? '' ), 'chkm-' . (int) $reg->id . '-' ) || 'CANCELED' === ( $order['state'] ?? '' ) ) {
			return null;
		}
		$paid = 0;
		$ref  = '';
		foreach ( (array) ( $order['tenders'] ?? array() ) as $tender ) {
			$paid += (int) ( $tender['amount_money']['amount'] ?? 0 );
			$ref   = '' !== $ref ? $ref : (string) ( $tender['payment_id'] ?? $tender['id'] ?? '' );
		}
		$due = $order['net_amount_due_money']['amount'] ?? null;
		if ( $paid <= 0 || ( null !== $due && (int) $due > 0 ) ) {
			return null;
		}
		return array(
			'ref'   => '' !== $ref ? $ref : (string) ( $order['id'] ?? '' ),
			'cents' => $paid,
		);
	}
}
