<?php
/**
 * What each provider's answer means: paid or not, for which registration.
 * The shapes follow each provider's API documentation.
 *
 * @package CheckMatePayments
 */

use PHPUnit\Framework\TestCase;

class GatewayAnswersTest extends TestCase {

	private function reg( $id = 7 ) {
		return (object) array( 'id' => $id );
	}

	public function test_stripe() {
		$paid = array( 'payment_status' => 'paid', 'client_reference_id' => '7', 'payment_intent' => 'pi_1', 'amount_total' => 2000 );
		$this->assertSame( array( 'ref' => 'pi_1', 'cents' => 2000 ), Chkm_Pay_Stripe::paid_from_session( $this->reg(), $paid ) );
		$this->assertNull( Chkm_Pay_Stripe::paid_from_session( $this->reg( 8 ), $paid ) );
		$this->assertNull( Chkm_Pay_Stripe::paid_from_session( $this->reg(), array( 'payment_status' => 'unpaid' ) + $paid ) );
	}

	public function test_stripe_signature() {
		$now    = 1700000000;
		$sig    = hash_hmac( 'sha256', $now . '.{"a":1}', 'whsec_x' );
		$header = 't=' . $now . ',v1=' . $sig;
		$this->assertTrue( Chkm_Pay_Stripe::signature_ok( '{"a":1}', $header, 'whsec_x', $now ) );
		$this->assertFalse( Chkm_Pay_Stripe::signature_ok( '{"a":2}', $header, 'whsec_x', $now ) );
		$this->assertFalse( Chkm_Pay_Stripe::signature_ok( '{"a":1}', $header, 'whsec_x', $now + 1000 ) );
		$this->assertFalse( Chkm_Pay_Stripe::signature_ok( '{"a":1}', $header, '', $now ) );
	}

	public function test_paypal() {
		$order = array(
			'status'         => 'COMPLETED',
			'purchase_units' => array(
				array( 'payments' => array( 'captures' => array( array( 'id' => 'CAP1', 'status' => 'COMPLETED', 'custom_id' => '7', 'amount' => array( 'value' => '15.00' ) ) ) ) ),
			),
		);
		$this->assertSame( array( 'ref' => 'CAP1', 'cents' => 1500 ), Chkm_Pay_PayPal::paid_from_order( $this->reg(), $order ) );
		$this->assertNull( Chkm_Pay_PayPal::paid_from_order( $this->reg( 9 ), $order ) );
		$this->assertNull( Chkm_Pay_PayPal::paid_from_order( $this->reg(), array( 'status' => 'APPROVED' ) + $order ) );
	}

	public function test_square() {
		$order = array(
			'id'                    => 'O1',
			'reference_id'          => 'chkm-7-ABC',
			'state'                 => 'OPEN',
			'tenders'               => array( array( 'payment_id' => 'P1', 'amount_money' => array( 'amount' => 1200 ) ) ),
			'net_amount_due_money'  => array( 'amount' => 0 ),
		);
		$this->assertSame( array( 'ref' => 'P1', 'cents' => 1200 ), Chkm_Pay_Square::paid_from_order( $this->reg(), $order ) );
		$this->assertNull( Chkm_Pay_Square::paid_from_order( $this->reg( 70 ), $order ) );
		$this->assertNull( Chkm_Pay_Square::paid_from_order( $this->reg(), array( 'tenders' => array() ) + $order ) );
	}

	public function test_authorizenet() {
		$list = array(
			array( 'invoiceNumber' => 'R7-aaa', 'transactionStatus' => 'declined', 'transId' => '1', 'settleAmount' => 5 ),
			array( 'invoiceNumber' => 'R7-aaa', 'transactionStatus' => 'capturedPendingSettlement', 'transId' => '2', 'settleAmount' => 5 ),
		);
		$this->assertSame( array( 'ref' => '2', 'cents' => 500 ), Chkm_Pay_AuthorizeNet::paid_from_list( 'R7-aaa', $list ) );
		$this->assertNull( Chkm_Pay_AuthorizeNet::paid_from_list( 'R7-bbb', $list ) );
	}

	public function test_braintree_mollie_razorpay() {
		$this->assertSame( array( 'ref' => 'tx', 'cents' => 900 ), Chkm_Pay_Braintree::paid_from_transaction( array( 'id' => 'tx', 'status' => 'SUBMITTED_FOR_SETTLEMENT', 'amount' => array( 'value' => '9.00' ) ) ) );
		$this->assertNull( Chkm_Pay_Braintree::paid_from_transaction( array( 'id' => 'tx', 'status' => 'FAILED' ) ) );

		$payment = array( 'id' => 'tr_1', 'status' => 'paid', 'metadata' => array( 'chkm_registration' => '7' ), 'amount' => array( 'value' => '3.50' ) );
		$this->assertSame( array( 'ref' => 'tr_1', 'cents' => 350 ), Chkm_Pay_Mollie::paid_from_payment( $this->reg(), $payment ) );
		$this->assertNull( Chkm_Pay_Mollie::paid_from_payment( $this->reg( 8 ), $payment ) );

		$link = array( 'id' => 'plink_1', 'status' => 'paid', 'amount_paid' => 50000, 'notes' => array( 'chkm_registration' => '7' ), 'payments' => array( array( 'status' => 'captured', 'payment_id' => 'pay_1' ) ) );
		$this->assertSame( array( 'ref' => 'pay_1', 'cents' => 50000 ), Chkm_Pay_Razorpay::paid_from_link( $this->reg(), $link ) );
		$this->assertNull( Chkm_Pay_Razorpay::paid_from_link( $this->reg(), array( 'status' => 'created' ) + $link ) );
	}
}
