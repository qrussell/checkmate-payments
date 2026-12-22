<?php
/**
 * PayPal Checkout (Orders v2).
 *
 * @package CheckMatePayments
 */

defined( 'ABSPATH' ) || exit;

/**
 * PayPal: PayPal, Venmo or card on PayPal's page. The payment is captured
 * when the person comes back.
 */
class Chkm_Pay_PayPal extends Chkm_Pay_Gateway {

	/** @inheritDoc */
	public function key() {
		return 'paypal';
	}

	/** @inheritDoc */
	public function name() {
		return 'PayPal';
	}

	/** @inheritDoc */
	public function choice() {
		return __( 'PayPal: PayPal, Venmo or card, marked paid automatically', 'checkmate-payments' );
	}

	/** @inheritDoc */
	public function fields() {
		return array(
			'id'      => array(
				'label'    => __( 'Client ID', 'checkmate-payments' ),
				'type'     => 'text',
				'required' => true,
			),
			'secret'  => array(
				'label'    => __( 'Secret', 'checkmate-payments' ),
				'type'     => 'secret',
				'help'     => __( 'In the PayPal Developer Dashboard: Apps & Credentials → Create App (a Business account), then copy its Client ID and Secret.', 'checkmate-payments' ),
				'required' => true,
			),
			'sandbox' => array(
				'label' => __( 'Sandbox (test payments only)', 'checkmate-payments' ),
				'type'  => 'check',
			),
		);
	}

	/**
	 * PayPal's API address.
	 *
	 * @return string
	 */
	private function base() {
		return $this->sandbox() ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com';
	}

	/**
	 * An access token, kept until shortly before it runs out.
	 *
	 * @return string|WP_Error
	 */
	private function token() {
		$cache = 'chkm_pay_paypal_' . md5( $this->setting( 'id' ) . $this->setting( 'secret' ) . (int) $this->sandbox() );
		$have  = get_transient( $cache );
		if ( is_string( $have ) && '' !== $have ) {
			return $have;
		}
		$answer = chkm_pay_request(
			'POST',
			$this->base() . '/v1/oauth2/token',
			array( 'Authorization' => 'Basic ' . base64_encode( $this->setting( 'id' ) . ':' . $this->setting( 'secret' ) ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic auth.
			array( 'grant_type' => 'client_credentials' )
		);
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		if ( 200 !== $answer['code'] || empty( $answer['data']['access_token'] ) ) {
			return new WP_Error( 'chkm_pay_paypal', chkm_pay_error_text( $answer ) );
		}
		set_transient( $cache, (string) $answer['data']['access_token'], max( 60, (int) ( $answer['data']['expires_in'] ?? 3600 ) - 120 ) );
		return (string) $answer['data']['access_token'];
	}

	/**
	 * Headers for an API call.
	 *
	 * @param string $token Access token.
	 * @return array
	 */
	private function headers( $token ) {
		return array(
			'Authorization' => 'Bearer ' . $token,
			'Content-Type'  => 'application/json',
		);
	}

	/** @inheritDoc */
	public function start( $event, $reg, $cents, $back ) {
		$token = $this->token();
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		$order                        = array(
			'intent'         => 'CAPTURE',
			'purchase_units' => array(
				array(
					'reference_id' => 'chkm-reg-' . (int) $reg->id,
					'custom_id'    => (string) $reg->id,
					'invoice_id'   => 'chkm-' . (int) $reg->id . '-' . $reg->confirmation_code . '-' . wp_generate_password( 4, false ),
					'description'  => mb_substr( (string) $event->title, 0, 120 ),
					'amount'       => array(
						'currency_code' => chkm_pay_settings()['currency'],
						'value'         => chkm_pay_decimal( $cents ),
					),
				),
			),
			'payment_source' => array(
				'paypal' => array(
					'experience_context' => array(
						'brand_name'          => mb_substr( chkm_organization_name(), 0, 120 ),
						'shipping_preference' => 'NO_SHIPPING',
						'user_action'         => 'PAY_NOW',
						'return_url'          => $back,
						'cancel_url'          => add_query_arg( 'chkm_pay', 'cancel', $back ),
					),
				),
			),
		);
		$headers                      = $this->headers( $token );
		$headers['PayPal-Request-Id'] = 'chkm-' . (int) $reg->id . '-' . wp_generate_password( 12, false );
		$answer                       = chkm_pay_request( 'POST', $this->base() . '/v2/checkout/orders', $headers, wp_json_encode( $order ) );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		$link = '';
		foreach ( (array) ( $answer['data']['links'] ?? array() ) as $item ) {
			if ( in_array( $item['rel'] ?? '', array( 'payer-action', 'approve' ), true ) && ! empty( $item['href'] ) ) {
				$link = (string) $item['href'];
				break;
			}
		}
		if ( ! in_array( $answer['code'], array( 200, 201 ), true ) || '' === $link || empty( $answer['data']['id'] ) ) {
			return new WP_Error( 'chkm_pay_paypal', chkm_pay_error_text( $answer ) );
		}
		return array(
			'session'  => (string) $answer['data']['id'],
			'redirect' => $link,
		);
	}

	/** @inheritDoc */
	public function check( $event, $reg, $session, array $query ) {
		$token = $this->token();
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		$url    = $this->base() . '/v2/checkout/orders/' . rawurlencode( $session );
		$answer = chkm_pay_request( 'GET', $url, $this->headers( $token ) );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		// Approved but not taken yet: take it now (only once the person came back).
		if ( 200 === $answer['code'] && 'APPROVED' === ( $answer['data']['status'] ?? '' ) ) {
			$answer = chkm_pay_request( 'POST', $url . '/capture', $this->headers( $token ), '{}' );
			if ( is_wp_error( $answer ) ) {
				return $answer;
			}
		}
		if ( ! in_array( $answer['code'], array( 200, 201 ), true ) ) {
			return null;
		}
		return self::paid_from_order( $reg, $answer['data'] );
	}

	/** @inheritDoc */
	public function refunds( $ref ) {
		if ( '' === (string) $ref ) {
			return null;
		}
		$token = $this->token();
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		$answer = chkm_pay_request( 'GET', $this->base() . '/v2/payments/captures/' . rawurlencode( $ref ), $this->headers( $token ) );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		if ( 200 !== $answer['code'] ) {
			return new WP_Error( 'chkm_pay_paypal', chkm_pay_error_text( $answer ) );
		}
		return self::refunds_from_capture( $answer['data'] );
	}

	/**
	 * Refunds in a PayPal capture. PayPal says a capture was refunded in part
	 * without the amount, so a part refund comes back as partial.
	 *
	 * @param array $capture PayPal capture.
	 * @return array{refunded?: int, partial?: bool}
	 */
	public static function refunds_from_capture( array $capture ) {
		$status = (string) ( $capture['status'] ?? '' );
		if ( 'REFUNDED' === $status ) {
			return array( 'refunded' => chkm_pay_cents( $capture['amount']['value'] ?? 0 ) );
		}
		if ( 'PARTIALLY_REFUNDED' === $status ) {
			return array( 'partial' => true );
		}
		return array( 'refunded' => 0 );
	}

	/**
	 * The completed capture in a PayPal order for a registration.
	 *
	 * @param object $reg   Registration row.
	 * @param array  $order PayPal order.
	 * @return array{ref: string, cents: int}|null
	 */
	public static function paid_from_order( $reg, array $order ) {
		if ( 'COMPLETED' !== ( $order['status'] ?? '' ) ) {
			return null;
		}
		foreach ( (array) ( $order['purchase_units'] ?? array() ) as $unit ) {
			foreach ( (array) ( $unit['payments']['captures'] ?? array() ) as $capture ) {
				if ( 'COMPLETED' !== ( $capture['status'] ?? '' ) ) {
					continue;
				}
				$custom = (string) ( $capture['custom_id'] ?? $unit['custom_id'] ?? '' );
				if ( '' !== $custom && (string) $reg->id !== $custom ) {
					return null;
				}
				return array(
					'ref'   => (string) ( $capture['id'] ?? '' ),
					'cents' => chkm_pay_cents( $capture['amount']['value'] ?? 0 ),
				);
			}
		}
		return null;
	}
}
