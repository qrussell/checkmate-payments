<?php
/**
 * Authorize.net Accept Hosted.
 *
 * @package CheckMatePayments
 */

defined( 'ABSPATH' ) || exit;

/**
 * Authorize.net: card or eCheck on Authorize.net's hosted payment form. Each
 * attempt gets its own invoice number; on return CheckMate looks for that
 * invoice among the account's unsettled transactions.
 */
class Chkm_Pay_AuthorizeNet extends Chkm_Pay_Gateway {

	/** @inheritDoc */
	public function key() {
		return 'authorizenet';
	}

	/** @inheritDoc */
	public function name() {
		return 'Authorize.net';
	}

	/** @inheritDoc */
	public function choice() {
		return __( 'Authorize.net: card or eCheck, marked paid automatically', 'checkmate-payments' );
	}

	/** @inheritDoc */
	public function button() {
		return __( 'Pay by card', 'checkmate-payments' );
	}

	/** @inheritDoc */
	public function fields() {
		return array(
			'login'   => array(
				'label'    => __( 'API Login ID', 'checkmate-payments' ),
				'type'     => 'text',
				'required' => true,
			),
			'key'     => array(
				'label'    => __( 'Transaction key', 'checkmate-payments' ),
				'type'     => 'secret',
				'help'     => __( 'In the Merchant Interface: Account → Settings → API Credentials & Keys. Transaction Details API must be on (Account → Settings → Transaction Details API) so payments can be checked.', 'checkmate-payments' ),
				'required' => true,
			),
			'sandbox' => array(
				'label' => __( 'Sandbox (test payments only)', 'checkmate-payments' ),
				'type'  => 'check',
			),
		);
	}

	/**
	 * Authorize.net's API address.
	 *
	 * @return string
	 */
	private function api() {
		return $this->sandbox() ? 'https://apitest.authorize.net/xml/v1/request.api' : 'https://api.authorize.net/xml/v1/request.api';
	}

	/**
	 * The hosted payment form's address.
	 *
	 * @return string
	 */
	public function form_url() {
		return $this->sandbox() ? 'https://test.authorize.net/payment/payment' : 'https://accept.authorize.net/payment/payment';
	}

	/**
	 * Call the API with the merchant's credentials.
	 *
	 * @param string $request Request name, e.g. getHostedPaymentPageRequest.
	 * @param array  $fields  The request's other fields, in the API's order.
	 * @return array{code: int, data: array}|WP_Error
	 */
	private function call( $request, array $fields ) {
		$body = array(
			$request => array_merge(
				array(
					'merchantAuthentication' => array(
						'name'           => $this->setting( 'login' ),
						'transactionKey' => $this->setting( 'key' ),
					),
				),
				$fields
			),
		);
		return chkm_pay_request( 'POST', $this->api(), array( 'Content-Type' => 'application/json' ), wp_json_encode( $body ) );
	}

	/**
	 * Whether the API said Ok.
	 *
	 * @param array $answer From chkm_pay_request().
	 * @return bool
	 */
	private static function ok( array $answer ) {
		return 200 === $answer['code'] && 'Ok' === ( $answer['data']['messages']['resultCode'] ?? '' );
	}

	/** @inheritDoc */
	public function start( $event, $reg, $cents, $back ) {
		$invoice = chkm_pay_attempt_id( $reg );
		$return  = wp_json_encode(
			array(
				'showReceipt'   => false,
				'url'           => $back,
				'urlText'       => __( 'Continue', 'checkmate-payments' ),
				'cancelUrl'     => add_query_arg( 'chkm_pay', 'cancel', $back ),
				'cancelUrlText' => __( 'Cancel', 'checkmate-payments' ),
			)
		);
		$tx      = array(
			'transactionType' => 'authCaptureTransaction',
			'amount'          => chkm_pay_decimal( $cents ),
			'order'           => array(
				'invoiceNumber' => $invoice,
				'description'   => mb_substr( $event->title . ' (' . $reg->confirmation_code . ')', 0, 255 ),
			),
		);
		if ( is_email( $reg->email ) ) {
			$tx['customer'] = array( 'email' => (string) $reg->email );
		}
		$answer = $this->call(
			'getHostedPaymentPageRequest',
			array(
				'transactionRequest'    => $tx,
				'hostedPaymentSettings' => array(
					'setting' => array(
						array(
							'settingName'  => 'hostedPaymentReturnOptions',
							'settingValue' => $return,
						),
						array(
							'settingName'  => 'hostedPaymentButtonOptions',
							'settingValue' => wp_json_encode( array( 'text' => __( 'Pay', 'checkmate-payments' ) ) ),
						),
						array(
							'settingName'  => 'hostedPaymentOrderOptions',
							'settingValue' => wp_json_encode(
								array(
									'show'         => true,
									'merchantName' => mb_substr( chkm_organization_name(), 0, 100 ),
								)
							),
						),
					),
				),
			)
		);
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		if ( ! self::ok( $answer ) || empty( $answer['data']['token'] ) ) {
			return new WP_Error( 'chkm_pay_authorizenet', chkm_pay_error_text( $answer ) );
		}
		return array(
			'session' => $invoice,
			'html'    => chkm_pay_autopost_page( $this->form_url(), array( 'token' => (string) $answer['data']['token'] ), $this->name() ),
		);
	}

	/** @inheritDoc */
	public function check( $event, $reg, $session, array $query ) {
		$answer = $this->call(
			'getUnsettledTransactionListRequest',
			array(
				'sorting' => array(
					'orderBy'         => 'submitTimeUTC',
					'orderDescending' => true,
				),
				'paging'  => array(
					'limit'  => 1000,
					'offset' => 1,
				),
			)
		);
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		if ( ! self::ok( $answer ) ) {
			return new WP_Error( 'chkm_pay_authorizenet', chkm_pay_error_text( $answer ) );
		}
		return self::paid_from_list( $session, (array) ( $answer['data']['transactions'] ?? array() ) );
	}

	/**
	 * The paid transaction with an invoice number in a transaction list.
	 *
	 * @param string $invoice      Invoice number of the attempt.
	 * @param array  $transactions Transactions from the API.
	 * @return array{ref: string, cents: int}|null
	 */
	public static function paid_from_list( $invoice, array $transactions ) {
		$good = array( 'capturedPendingSettlement', 'settledSuccessfully', 'authorizedPendingCapture', 'FDSPendingReview' );
		foreach ( $transactions as $tx ) {
			if ( (string) ( $tx['invoiceNumber'] ?? '' ) === (string) $invoice && in_array( (string) ( $tx['transactionStatus'] ?? '' ), $good, true ) ) {
				return array(
					'ref'   => (string) ( $tx['transId'] ?? '' ),
					'cents' => chkm_pay_cents( $tx['settleAmount'] ?? 0 ),
				);
			}
		}
		return null;
	}
}
