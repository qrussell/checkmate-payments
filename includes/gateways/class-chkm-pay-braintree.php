<?php
/**
 * Braintree Drop-in (GraphQL API).
 *
 * @package CheckMatePayments
 */

defined( 'ABSPATH' ) || exit;

/**
 * Braintree: card, PayPal and Venmo in Braintree's Drop-in UI. Braintree has
 * no hosted page, so CheckMate shows a small payment page with Braintree's
 * secure fields; card numbers go straight to Braintree and the site only gets
 * a one-time token, which it charges.
 */
class Chkm_Pay_Braintree extends Chkm_Pay_Gateway {

	const DROPIN = 'https://js.braintreegateway.com/web/dropin/1.43.0/js/dropin.min.js';

	/** @inheritDoc */
	public function key() {
		return 'braintree';
	}

	/** @inheritDoc */
	public function name() {
		return 'Braintree';
	}

	/** @inheritDoc */
	public function choice() {
		return __( 'Braintree: card, PayPal or Venmo, marked paid automatically', 'checkmate-payments' );
	}

	/** @inheritDoc */
	public function button() {
		return __( 'Pay by card', 'checkmate-payments' );
	}

	/** @inheritDoc */
	public function note() {
		return __( 'Your card details go straight to Braintree, our secure payment provider.', 'checkmate-payments' );
	}

	/** @inheritDoc */
	public function fields() {
		return array(
			'public'   => array(
				'label'    => __( 'Public key', 'checkmate-payments' ),
				'type'     => 'text',
				'required' => true,
			),
			'private'  => array(
				'label'    => __( 'Private key', 'checkmate-payments' ),
				'type'     => 'secret',
				'help'     => __( 'In the Braintree Control Panel: Settings → API → API Keys.', 'checkmate-payments' ),
				'required' => true,
			),
			'merchant' => array(
				'label' => __( 'Merchant account ID (optional)', 'checkmate-payments' ),
				'type'  => 'text',
				'help'  => __( 'Only when your account has several, e.g. one per currency. Empty uses the default one, which sets the currency.', 'checkmate-payments' ),
			),
			'sandbox'  => array(
				'label' => __( 'Sandbox (test payments only)', 'checkmate-payments' ),
				'type'  => 'check',
			),
		);
	}

	/**
	 * Run a GraphQL query.
	 *
	 * @param string $query     Query.
	 * @param array  $variables Variables.
	 * @return array{code: int, data: array}|WP_Error
	 */
	private function graphql( $query, array $variables = array() ) {
		$url = $this->sandbox() ? 'https://payments.sandbox.braintree-api.com/graphql' : 'https://payments.braintree-api.com/graphql';
		return chkm_pay_request(
			'POST',
			$url,
			array(
				'Authorization'     => 'Basic ' . base64_encode( $this->setting( 'public' ) . ':' . $this->setting( 'private' ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic auth.
				'Braintree-Version' => '2019-01-01',
				'Content-Type'      => 'application/json',
			),
			wp_json_encode(
				array(
					'query'     => $query,
					'variables' => $variables ? $variables : new stdClass(),
				)
			)
		);
	}

	/**
	 * The first GraphQL error, if any.
	 *
	 * @param array $answer From chkm_pay_request().
	 * @return string
	 */
	private static function graphql_error( array $answer ) {
		if ( ! empty( $answer['data']['errors'][0]['message'] ) ) {
			return mb_substr( (string) $answer['data']['errors'][0]['message'], 0, 300 );
		}
		return 200 === $answer['code'] ? '' : chkm_pay_error_text( $answer );
	}

	/** @inheritDoc */
	public function start( $event, $reg, $cents, $back ) {
		$input = new stdClass();
		if ( '' !== $this->setting( 'merchant' ) ) {
			$input = array( 'clientToken' => array( 'merchantAccountId' => $this->setting( 'merchant' ) ) );
		}
		$answer = $this->graphql( 'mutation Token($input: CreateClientTokenInput) { createClientToken(input: $input) { clientToken } }', array( 'input' => $input ) );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		$error = self::graphql_error( $answer );
		$token = (string) ( $answer['data']['data']['createClientToken']['clientToken'] ?? '' );
		if ( '' !== $error || '' === $token ) {
			return new WP_Error( 'chkm_pay_braintree', '' !== $error ? $error : __( 'Braintree did not answer.', 'checkmate-payments' ) );
		}
		return array(
			'session' => chkm_pay_attempt_id( $reg ),
			'html'    => chkm_pay_braintree_page( $event, $reg, $cents, $token, $back ),
		);
	}

	/**
	 * Charge the one-time token the Drop-in gave for a registration.
	 *
	 * @param object $reg     Registration row.
	 * @param string $session Attempt id (Braintree order id).
	 * @param string $nonce   Payment method nonce from the Drop-in.
	 * @param int    $cents   Amount due.
	 * @return array{ref: string, cents: int}|WP_Error
	 */
	public function charge( $reg, $session, $nonce, $cents ) {
		$transaction = array(
			'amount'  => chkm_pay_decimal( $cents ),
			'orderId' => (string) $session,
		);
		if ( '' !== $this->setting( 'merchant' ) ) {
			$transaction['merchantAccountId'] = $this->setting( 'merchant' );
		}
		$answer = $this->graphql(
			'mutation Charge($input: ChargePaymentMethodInput!) { chargePaymentMethod(input: $input) { transaction { id status amount { value } } } }',
			array(
				'input' => array(
					'paymentMethodId' => (string) $nonce,
					'transaction'     => $transaction,
				),
			)
		);
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		$error = self::graphql_error( $answer );
		$tx    = (array) ( $answer['data']['data']['chargePaymentMethod']['transaction'] ?? array() );
		$paid  = self::paid_from_transaction( $tx );
		if ( '' !== $error || ! $paid ) {
			return new WP_Error( 'chkm_pay_braintree', '' !== $error ? $error : __( 'The payment was declined.', 'checkmate-payments' ) );
		}
		return $paid;
	}

	/**
	 * What a Braintree transaction says was paid.
	 *
	 * @param array $tx Transaction (id, status, amount.value).
	 * @return array{ref: string, cents: int}|null
	 */
	public static function paid_from_transaction( array $tx ) {
		$good = array( 'SUBMITTED_FOR_SETTLEMENT', 'SETTLING', 'SETTLED', 'SETTLEMENT_PENDING' );
		if ( empty( $tx['id'] ) || ! in_array( (string) ( $tx['status'] ?? '' ), $good, true ) ) {
			return null;
		}
		return array(
			'ref'   => (string) $tx['id'],
			'cents' => chkm_pay_cents( $tx['amount']['value'] ?? 0 ),
		);
	}

	/** @inheritDoc */
	public function check( $event, $reg, $session, array $query ) {
		return null; // Charged on this site at once (see charge()): nothing to look up later.
	}
}
