<?php
/**
 * Test site only (a must-use plugin): answers the payment providers' APIs
 * instead of the real ones, and sends people straight back instead of to the
 * provider's page, so the browser tests can pay with every provider.
 * Never on a real site.
 *
 * @package CheckMatePayments
 */

add_filter(
	'pre_http_request',
	function ( $pre, $args, $url ) {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$body = $args['body'] ?? '';
		$json = is_string( $body ) ? json_decode( $body, true ) : null;
		$keep = function ( $key, $value ) {
			$all         = (array) get_option( 'chkm_fake_pay', array() );
			$all[ $key ] = $value;
			update_option( 'chkm_fake_pay', $all, false );
		};
		$seen = function ( $key ) {
			$all = (array) get_option( 'chkm_fake_pay', array() );
			return $all[ $key ] ?? null;
		};
		$answer = function ( $data, $code = 200 ) {
			return array(
				'headers'  => array(),
				'body'     => wp_json_encode( $data ),
				'response' => array(
					'code'    => $code,
					'message' => 'OK',
				),
				'cookies'  => array(),
			);
		};
		$tail = basename( $path );
		// Cents refunded, as the browser tests set it (option chkm_fake_refund).
		$refunded = (int) get_option( 'chkm_fake_refund', 0 );

		if ( 'api.stripe.com' === $host ) {
			if ( 0 === strpos( $path, '/v1/payment_intents/' ) ) {
				return $answer(
					array(
						'id'            => $tail,
						'latest_charge' => array(
							'id'              => 'ch_test_1',
							'amount_refunded' => $refunded,
							'disputed'        => false,
							'dispute'         => null,
						),
					)
				);
			}
			if ( 'POST' === $args['method'] ) {
				$id = 'cs_test_' . $body['client_reference_id'];
				$keep( $id, $body );
				return $answer(
					array(
						'id'  => $id,
						'url' => str_replace( '{CHECKOUT_SESSION_ID}', $id, $body['success_url'] ),
					)
				);
			}
			$s = $seen( $tail );
			return $answer(
				array(
					'id'                  => $tail,
					'payment_status'      => 'paid',
					'client_reference_id' => $s['client_reference_id'],
					'amount_total'        => $s['line_items'][0]['price_data']['unit_amount'] * $s['line_items'][0]['quantity'],
					'payment_intent'      => 'pi_test_1',
				)
			);
		}
		if ( false !== strpos( $host, 'paypal.com' ) ) {
			if ( false !== strpos( $path, 'oauth2' ) ) {
				return $answer(
					array(
						'access_token' => 'fake',
						'expires_in'   => 3600,
					)
				);
			}
			if ( '/v2/checkout/orders' === $path ) {
				$keep( 'ORDER-' . $json['purchase_units'][0]['custom_id'], $json );
				$back = $json['payment_source']['paypal']['experience_context']['return_url'];
				return $answer(
					array(
						'id'    => 'ORDER-' . $json['purchase_units'][0]['custom_id'],
						'links' => array(
							array(
								'rel'  => 'payer-action',
								'href' => add_query_arg( 'token', 'ORDER-' . $json['purchase_units'][0]['custom_id'], $back ),
							),
						),
					),
					201
				);
			}
			if ( 0 === strpos( $path, '/v2/payments/captures/' ) ) {
				return $answer(
					array(
						'id'     => $tail,
						'status' => $refunded > 0 ? 'REFUNDED' : 'COMPLETED',
						'amount' => array( 'value' => '12.50' ),
					)
				);
			}
			$id   = 'capture' === $tail ? basename( dirname( $path ) ) : $tail;
			$o    = $seen( $id );
			$unit = $o['purchase_units'][0];
			if ( 'capture' !== $tail ) {
				return $answer(
					array(
						'id'     => $id,
						'status' => 'APPROVED',
					)
				);
			}
			return $answer(
				array(
					'id'             => $id,
					'status'         => 'COMPLETED',
					'purchase_units' => array(
						array(
							'custom_id' => $unit['custom_id'],
							'payments'  => array(
								'captures' => array(
									array(
										'id'     => 'CAP-1',
										'status' => 'COMPLETED',
										'amount' => $unit['amount'],
									),
								),
							),
						),
					),
				),
				201
			);
		}
		if ( false !== strpos( $host, 'squareup' ) ) {
			if ( 'POST' === $args['method'] ) {
				$id = 'ord_' . md5( $json['order']['reference_id'] );
				$keep( $id, $json );
				return $answer(
					array(
						'payment_link' => array(
							'id'       => 'pl_1',
							'url'      => $json['checkout_options']['redirect_url'],
							'order_id' => $id,
						),
					)
				);
			}
			if ( 0 === strpos( $path, '/v2/payments/' ) ) {
				return $answer(
					array(
						'payment' => array(
							'id'             => $tail,
							'status'         => 'COMPLETED',
							'refunded_money' => array( 'amount' => $refunded ),
						),
					)
				);
			}
			$o    = $seen( $tail );
			$line = $o['order']['line_items'][0];
			return $answer(
				array(
					'order' => array(
						'id'                   => $tail,
						'reference_id'         => $o['order']['reference_id'],
						'state'                => 'OPEN',
						'tenders'              => array(
							array(
								'id'           => 'tender_1',
								'payment_id'   => 'sqpay_1',
								'amount_money' => array( 'amount' => $line['base_price_money']['amount'] * (int) $line['quantity'] ),
							),
						),
						'net_amount_due_money' => array( 'amount' => 0 ),
					),
				)
			);
		}
		if ( false !== strpos( $host, 'authorize.net' ) ) {
			if ( isset( $json['getHostedPaymentPageRequest'] ) ) {
				$r      = $json['getHostedPaymentPageRequest'];
				$return = json_decode( $r['hostedPaymentSettings']['setting'][0]['settingValue'], true );
				$keep(
					'anet',
					array(
						'invoice' => $r['transactionRequest']['order']['invoiceNumber'],
						'amount'  => $r['transactionRequest']['amount'],
						'back'    => $return['url'],
					)
				);
				return $answer(
					array(
						'token'    => 'anet-token',
						'messages' => array( 'resultCode' => 'Ok' ),
					)
				);
			}
			$a = $seen( 'anet' );
			return $answer(
				array(
					'transactions' => array(
						array(
							'transId'           => '60000001',
							'invoiceNumber'     => $a['invoice'],
							'transactionStatus' => 'capturedPendingSettlement',
							'settleAmount'      => (float) $a['amount'],
						),
					),
					'messages'     => array( 'resultCode' => 'Ok' ),
				)
			);
		}
		if ( false !== strpos( $host, 'braintree-api.com' ) ) {
			if ( false !== strpos( $json['query'], 'createClientToken' ) ) {
				return $answer( array( 'data' => array( 'createClientToken' => array( 'clientToken' => 'fake-client-token' ) ) ) );
			}
			$amount = $json['variables']['input']['transaction']['amount'];
			return $answer(
				array(
					'data' => array(
						'chargePaymentMethod' => array(
							'transaction' => array(
								'id'     => 'bt_tx_1',
								'status' => 'fake-valid-nonce' === $json['variables']['input']['paymentMethodId'] ? 'SUBMITTED_FOR_SETTLEMENT' : 'PROCESSOR_DECLINED',
								'amount' => array( 'value' => $amount ),
							),
						),
					),
				)
			);
		}
		if ( 'api.mollie.com' === $host ) {
			if ( 'POST' === $args['method'] ) {
				$id = 'tr_fake' . $json['metadata']['chkm_registration'];
				$keep( $id, $json );
				return $answer(
					array(
						'id'     => $id,
						'_links' => array( 'checkout' => array( 'href' => $json['redirectUrl'] ) ),
					),
					201
				);
			}
			$p = $seen( $tail );
			return $answer(
				array(
					'id'             => $tail,
					'status'         => 'paid',
					'amount'         => $p['amount'],
					'metadata'       => $p['metadata'],
					'amountRefunded' => array(
						'value'    => number_format( $refunded / 100, 2, '.', '' ),
						'currency' => $p['amount']['currency'],
					),
				)
			);
		}
		if ( 'api.razorpay.com' === $host ) {
			if ( 'POST' === $args['method'] ) {
				$id = 'plink_' . $json['notes']['chkm_registration'];
				$keep( $id, $json );
				return $answer(
					array(
						'id'        => $id,
						'short_url' => add_query_arg( 'razorpay_payment_link_id', $id, $json['callback_url'] ),
					)
				);
			}
			if ( 0 === strpos( $path, '/v1/payments/' ) ) {
				return $answer(
					array(
						'id'              => $tail,
						'status'          => $refunded > 0 ? 'refunded' : 'captured',
						'amount_refunded' => $refunded,
					)
				);
			}
			$l = $seen( $tail );
			return $answer(
				array(
					'id'          => $tail,
					'status'      => 'paid',
					'amount_paid' => $l['amount'],
					'notes'       => $l['notes'],
					'payments'    => array(
						array(
							'payment_id' => 'pay_rzp_1',
							'status'     => 'captured',
						),
					),
				)
			);
		}
		return $pre;
	},
	10,
	3
);

// Browser tests run the daily refund check at once: /?chkm_fake_refund_check=1.
add_action(
	'init',
	function () {
		if ( isset( $_GET['chkm_fake_refund_check'] ) && function_exists( 'chkm_pay_run_refund_check' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- test site only.
			wp_send_json( array( 'changed' => chkm_pay_run_refund_check() ) );
		}
	},
	99
);
