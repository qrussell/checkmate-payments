<?php
/**
 * Mollie payments.
 *
 * @package CheckMatePayments
 */

defined( 'ABSPATH' ) || exit;

/**
 * Mollie: iDEAL, Bancontact, cards, SEPA and more on Mollie's hosted page.
 * Checked on return and by Mollie's webhook.
 */
class Chkm_Pay_Mollie extends Chkm_Pay_Gateway {

	/** @inheritDoc */
	public function key() {
		return 'mollie';
	}

	/** @inheritDoc */
	public function name() {
		return 'Mollie';
	}

	/** @inheritDoc */
	public function choice() {
		return __( 'Mollie: iDEAL, Bancontact, card and other European methods, marked paid automatically', 'checkmate-payments' );
	}

	/** @inheritDoc */
	public function button() {
		return __( 'Pay now', 'checkmate-payments' );
	}

	/** @inheritDoc */
	public function fields() {
		return array(
			'key' => array(
				'label'    => __( 'API key', 'checkmate-payments' ),
				'type'     => 'secret',
				'help'     => __( 'In the Mollie Dashboard: Developers → API keys. A test key (test_…) takes test payments only.', 'checkmate-payments' ),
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
			'Authorization' => 'Bearer ' . $this->setting( 'key' ),
			'Content-Type'  => 'application/json',
		);
	}

	/** @inheritDoc */
	public function start( $event, $reg, $cents, $back ) {
		$body    = array(
			'amount'      => array(
				'currency' => chkm_pay_settings()['currency'],
				'value'    => chkm_pay_decimal( $cents ),
			),
			'description' => mb_substr( $event->title . ' (' . $reg->confirmation_code . ')', 0, 255 ),
			'redirectUrl' => $back,
			'cancelUrl'   => add_query_arg( 'chkm_pay', 'cancel', $back ),
			'metadata'    => array(
				'chkm_registration' => (string) $reg->id,
				'chkm_code'         => (string) $reg->confirmation_code,
			),
		);
		$webhook = rest_url( 'checkmate-payments/v1/mollie' );
		// Mollie refuses a webhook it can't reach, such as a local test site.
		if ( 0 === strpos( $webhook, 'https://' ) && ! preg_match( '#^https://(localhost|127\.|[^/]*\.(local|test))#', $webhook ) ) {
			$body['webhookUrl'] = $webhook;
		}
		$answer = chkm_pay_request( 'POST', 'https://api.mollie.com/v2/payments', $this->headers(), wp_json_encode( $body ) );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		if ( 201 !== $answer['code'] || empty( $answer['data']['id'] ) || empty( $answer['data']['_links']['checkout']['href'] ) ) {
			return new WP_Error( 'chkm_pay_mollie', chkm_pay_error_text( $answer ) );
		}
		return array(
			'session'  => (string) $answer['data']['id'],
			'redirect' => (string) $answer['data']['_links']['checkout']['href'],
		);
	}

	/** @inheritDoc */
	public function check( $event, $reg, $session, array $query ) {
		$answer = chkm_pay_request( 'GET', 'https://api.mollie.com/v2/payments/' . rawurlencode( $session ), $this->headers() );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		if ( 200 !== $answer['code'] ) {
			return new WP_Error( 'chkm_pay_mollie', chkm_pay_error_text( $answer ) );
		}
		return self::paid_from_payment( $reg, $answer['data'] );
	}

	/** @inheritDoc */
	public function refunds( $ref ) {
		if ( 0 !== strpos( (string) $ref, 'tr_' ) ) {
			return null;
		}
		$answer = chkm_pay_request( 'GET', 'https://api.mollie.com/v2/payments/' . rawurlencode( $ref ), $this->headers() );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		if ( 200 !== $answer['code'] ) {
			return new WP_Error( 'chkm_pay_mollie', chkm_pay_error_text( $answer ) );
		}
		return self::refunds_from_payment( $answer['data'] );
	}

	/**
	 * Refunds and chargebacks in a Mollie payment. A chargeback at Mollie is
	 * money already taken back, so it counts as lost.
	 *
	 * @param array $payment Mollie payment.
	 * @return array{refunded: int, disputed: bool, lost: bool}
	 */
	public static function refunds_from_payment( array $payment ) {
		return array(
			'refunded' => chkm_pay_cents( $payment['amountRefunded']['value'] ?? 0 ),
			'disputed' => false,
			'lost'     => chkm_pay_cents( $payment['amountChargedBack']['value'] ?? 0 ) > 0,
		);
	}

	/**
	 * What a Mollie payment says was paid for a registration.
	 *
	 * @param object $reg     Registration row.
	 * @param array  $payment Mollie payment.
	 * @return array{ref: string, cents: int}|null
	 */
	public static function paid_from_payment( $reg, array $payment ) {
		if ( 'paid' !== ( $payment['status'] ?? '' ) || (string) ( $payment['metadata']['chkm_registration'] ?? '' ) !== (string) $reg->id ) {
			return null;
		}
		return array(
			'ref'   => (string) ( $payment['id'] ?? '' ),
			'cents' => chkm_pay_cents( $payment['amount']['value'] ?? 0 ),
		);
	}
}
