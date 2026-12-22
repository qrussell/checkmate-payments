<?php
/**
 * Razorpay payment links.
 *
 * @package CheckMatePayments
 */

defined( 'ABSPATH' ) || exit;

/**
 * Razorpay: UPI, cards, netbanking and wallets on a Razorpay payment link.
 * Checked when the person comes back (or opens their registration again).
 */
class Chkm_Pay_Razorpay extends Chkm_Pay_Gateway {

	/** @inheritDoc */
	public function key() {
		return 'razorpay';
	}

	/** @inheritDoc */
	public function name() {
		return 'Razorpay';
	}

	/** @inheritDoc */
	public function choice() {
		return __( 'Razorpay: UPI, card, netbanking and wallets, marked paid automatically', 'checkmate-payments' );
	}

	/** @inheritDoc */
	public function button() {
		return __( 'Pay now', 'checkmate-payments' );
	}

	/** @inheritDoc */
	public function fields() {
		return array(
			'key_id' => array(
				'label'    => __( 'Key ID', 'checkmate-payments' ),
				'type'     => 'text',
				'required' => true,
			),
			'secret' => array(
				'label'    => __( 'Key secret', 'checkmate-payments' ),
				'type'     => 'secret',
				'help'     => __( 'In the Razorpay Dashboard: Account & Settings → API keys. Test mode keys (rzp_test_…) take test payments only.', 'checkmate-payments' ),
				'required' => true,
			),
		);
	}

	/**
	 * Headers for an API call.
	 *
	 * @return array
	 */
	private function headers() {
		return array(
			'Authorization' => 'Basic ' . base64_encode( $this->setting( 'key_id' ) . ':' . $this->setting( 'secret' ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic auth.
			'Content-Type'  => 'application/json',
		);
	}

	/** @inheritDoc */
	public function start( $event, $reg, $cents, $back ) {
		$body   = array(
			'amount'          => (int) $cents,
			'currency'        => chkm_pay_settings()['currency'],
			'accept_partial'  => false,
			'reference_id'    => chkm_pay_attempt_id( $reg ),
			'description'     => mb_substr( $event->title . ' (' . $reg->confirmation_code . ')', 0, 2048 ),
			'customer'        => array_filter(
				array(
					'name'  => (string) $reg->contact_name,
					'email' => is_email( $reg->email ) ? (string) $reg->email : '',
				)
			),
			'notify'          => array(
				'sms'   => false,
				'email' => false,
			),
			'reminder_enable' => false,
			'notes'           => array( 'chkm_registration' => (string) $reg->id ),
			'callback_url'    => $back,
			'callback_method' => 'get',
		);
		$answer = chkm_pay_request( 'POST', 'https://api.razorpay.com/v1/payment_links', $this->headers(), wp_json_encode( $body ) );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		if ( 200 !== $answer['code'] || empty( $answer['data']['id'] ) || empty( $answer['data']['short_url'] ) ) {
			return new WP_Error( 'chkm_pay_razorpay', chkm_pay_error_text( $answer ) );
		}
		return array(
			'session'  => (string) $answer['data']['id'],
			'redirect' => (string) $answer['data']['short_url'],
		);
	}

	/** @inheritDoc */
	public function check( $event, $reg, $session, array $query ) {
		$answer = chkm_pay_request( 'GET', 'https://api.razorpay.com/v1/payment_links/' . rawurlencode( $session ), $this->headers() );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		if ( 200 !== $answer['code'] ) {
			return new WP_Error( 'chkm_pay_razorpay', chkm_pay_error_text( $answer ) );
		}
		return self::paid_from_link( $reg, $answer['data'] );
	}

	/** @inheritDoc */
	public function refunds( $ref ) {
		if ( 0 !== strpos( (string) $ref, 'pay_' ) ) {
			return null;
		}
		$answer = chkm_pay_request( 'GET', 'https://api.razorpay.com/v1/payments/' . rawurlencode( $ref ), $this->headers() );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		if ( 200 !== $answer['code'] ) {
			return new WP_Error( 'chkm_pay_razorpay', chkm_pay_error_text( $answer ) );
		}
		return self::refunds_from_payment( $answer['data'] );
	}

	/**
	 * Refunds in a Razorpay payment.
	 *
	 * @param array $payment Razorpay payment.
	 * @return array{refunded: int}
	 */
	public static function refunds_from_payment( array $payment ) {
		return array( 'refunded' => (int) ( $payment['amount_refunded'] ?? 0 ) );
	}

	/**
	 * What a Razorpay payment link says was paid for a registration.
	 *
	 * @param object $reg  Registration row.
	 * @param array  $link Razorpay payment link.
	 * @return array{ref: string, cents: int}|null
	 */
	public static function paid_from_link( $reg, array $link ) {
		if ( 'paid' !== ( $link['status'] ?? '' ) || (string) ( $link['notes']['chkm_registration'] ?? '' ) !== (string) $reg->id ) {
			return null;
		}
		$ref = (string) ( $link['id'] ?? '' );
		foreach ( (array) ( $link['payments'] ?? array() ) as $payment ) {
			if ( 'captured' === ( $payment['status'] ?? '' ) && ! empty( $payment['payment_id'] ) ) {
				$ref = (string) $payment['payment_id'];
			}
		}
		return array(
			'ref'   => $ref,
			'cents' => (int) ( $link['amount_paid'] ?? 0 ),
		);
	}
}
