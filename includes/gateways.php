<?php
/**
 * Online payment providers.
 *
 * Each provider is a Chkm_Pay_Gateway: its settings fields, how to start a
 * checkout for a registration and how to check whether it was paid. People
 * always pay on the provider's own page or in its own secure fields, so card
 * numbers never reach the site. Add another provider with the
 * chkm_pay_gateways filter.
 *
 * @package CheckMatePayments
 */

defined( 'ABSPATH' ) || exit;

/**
 * Every provider, by key.
 *
 * @return array<string, Chkm_Pay_Gateway>
 */
function chkm_pay_gateways() {
	static $gateways = null;
	if ( null === $gateways ) {
		foreach ( array( 'stripe', 'paypal', 'square', 'authorizenet', 'braintree', 'mollie', 'razorpay' ) as $file ) {
			require_once CHKM_PAY_DIR . 'includes/gateways/class-chkm-pay-' . $file . '.php';
		}
		$list = array(
			new Chkm_Pay_Stripe(),
			new Chkm_Pay_PayPal(),
			new Chkm_Pay_Square(),
			new Chkm_Pay_AuthorizeNet(),
			new Chkm_Pay_Braintree(),
			new Chkm_Pay_Mollie(),
			new Chkm_Pay_Razorpay(),
		);
		/**
		 * Online payment providers. Add an instance of a Chkm_Pay_Gateway
		 * subclass to offer another one.
		 *
		 * @param Chkm_Pay_Gateway[] $list Providers.
		 */
		$list     = (array) apply_filters( 'chkm_pay_gateways', $list );
		$gateways = array();
		foreach ( $list as $gateway ) {
			if ( $gateway instanceof Chkm_Pay_Gateway ) {
				$gateways[ $gateway->key() ] = $gateway;
			}
		}
	}
	return $gateways;
}

/**
 * One provider.
 *
 * @param string $key Provider key.
 * @return Chkm_Pay_Gateway|null
 */
function chkm_pay_gateway( $key ) {
	$all = chkm_pay_gateways();
	return $all[ $key ] ?? null;
}

/**
 * Call a provider's API.
 *
 * @param string $method  GET or POST.
 * @param string $url     URL.
 * @param array  $headers Headers.
 * @param mixed  $body    Body: an array (form fields) or a string.
 * @return array{code: int, data: array}|WP_Error
 */
function chkm_pay_request( $method, $url, array $headers, $body = null ) {
	$args = array(
		'method'  => $method,
		'timeout' => 30,
		'headers' => $headers,
	);
	if ( null !== $body ) {
		$args['body'] = $body;
	}
	$response = wp_remote_request( $url, $args );
	if ( is_wp_error( $response ) ) {
		return $response;
	}
	// Authorize.net starts its JSON with a byte order mark.
	$text = preg_replace( '/^\xEF\xBB\xBF/', '', (string) wp_remote_retrieve_body( $response ) );
	$data = json_decode( (string) $text, true );
	return array(
		'code' => (int) wp_remote_retrieve_response_code( $response ),
		'data' => is_array( $data ) ? $data : array(),
	);
}

/**
 * The error a provider gave, for the log.
 *
 * @param array $answer From chkm_pay_request().
 * @return string
 */
function chkm_pay_error_text( array $answer ) {
	$d    = $answer['data'];
	$text = $d['error']['message'] ?? $d['error']['description'] ?? $d['errors'][0]['detail'] ?? $d['errors'][0]['message'] ?? $d['detail'] ?? $d['message'] ?? $d['error_description'] ?? $d['messages']['message'][0]['text'] ?? '';
	if ( '' === (string) $text ) {
		/* translators: %d: HTTP status code */
		$text = sprintf( __( 'The provider answered with status %d.', 'checkmate-payments' ), (int) $answer['code'] );
	}
	return mb_substr( (string) $text, 0, 300 );
}

/**
 * A short id for one checkout attempt of a registration, unique enough for
 * the providers that need our own reference (at most 20 characters).
 *
 * @param object $reg Registration row.
 * @return string e.g. R123-k3x9q2
 */
function chkm_pay_attempt_id( $reg ) {
	return mb_substr( 'R' . (int) $reg->id . '-' . strtolower( wp_generate_password( 6, false ) ), 0, 20 );
}
