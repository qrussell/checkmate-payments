<?php
/**
 * Refunds and chargebacks: what each provider's answer says, and which state
 * a payment ends up in. The shapes follow each provider's API documentation.
 *
 * @package CheckMatePayments
 */

use PHPUnit\Framework\TestCase;

class RefundsTest extends TestCase {

	public function test_full_and_part_refunds() {
		$this->assertSame( array( 'state' => 'refunded', 'refunded' => 2000 ), chkm_pay_refund_state( '', 0, 2000, array( 'refunded' => 2000 ) ) );
		$this->assertSame( array( 'state' => 'partial', 'refunded' => 500 ), chkm_pay_refund_state( '', 0, 2000, array( 'refunded' => 500 ) ) );
		$this->assertSame( array( 'state' => '', 'refunded' => 0 ), chkm_pay_refund_state( '', 0, 2000, array( 'refunded' => 0 ) ) );
		// Amount paid not known: any refund counts as a full one.
		$this->assertSame( 'refunded', chkm_pay_refund_state( '', 0, 0, array( 'refunded' => 1 ) )['state'] );
		// PayPal says "partly" without an amount.
		$this->assertSame( array( 'state' => 'partial', 'refunded' => 0 ), chkm_pay_refund_state( '', 0, 2000, array( 'partial' => true ) ) );
	}

	public function test_disputes() {
		$this->assertSame( 'disputed', chkm_pay_refund_state( '', 0, 2000, array( 'disputed' => true ) )['state'] );
		$this->assertSame( 'dispute_lost', chkm_pay_refund_state( 'disputed', 0, 2000, array( 'disputed' => false, 'lost' => true ) )['state'] );
		$this->assertSame( '', chkm_pay_refund_state( 'disputed', 0, 2000, array( 'disputed' => false, 'lost' => false ) )['state'] );
		// A refund event leaves an open dispute open.
		$this->assertSame( 'disputed', chkm_pay_refund_state( 'disputed', 0, 2000, array( 'refunded' => 0 ) )['state'] );
		// A dispute event keeps the refunded amount known before.
		$this->assertSame( array( 'state' => 'disputed', 'refunded' => 500 ), chkm_pay_refund_state( 'partial', 500, 2000, array( 'disputed' => true, 'lost' => false ) ) );
	}

	public function test_stripe() {
		$charge = array( 'amount_refunded' => 700, 'disputed' => false, 'dispute' => null );
		$this->assertSame( array( 'refunded' => 700, 'disputed' => false, 'lost' => false ), Chkm_Pay_Stripe::refunds_from_charge( $charge ) );
		$charge = array( 'amount_refunded' => 0, 'disputed' => true, 'dispute' => array( 'status' => 'needs_response' ) );
		$this->assertSame( array( 'refunded' => 0, 'disputed' => true, 'lost' => false ), Chkm_Pay_Stripe::refunds_from_charge( $charge ) );
		$this->assertSame( array( 'disputed' => false, 'lost' => true ), Chkm_Pay_Stripe::state_of_dispute( array( 'status' => 'lost' ) ) );
		$this->assertSame( array( 'disputed' => false, 'lost' => false ), Chkm_Pay_Stripe::state_of_dispute( array( 'status' => 'won' ) ) );
		$this->assertSame( array( 'disputed' => true, 'lost' => false ), Chkm_Pay_Stripe::state_of_dispute( array( 'status' => 'under_review' ) ) );
	}

	public function test_mollie() {
		$payment = array(
			'amountRefunded'    => array( 'value' => '5.00', 'currency' => 'EUR' ),
			'amountChargedBack' => array( 'value' => '0.00', 'currency' => 'EUR' ),
		);
		$this->assertSame( array( 'refunded' => 500, 'disputed' => false, 'lost' => false ), Chkm_Pay_Mollie::refunds_from_payment( $payment ) );
		$payment['amountChargedBack']['value'] = '20.00';
		$this->assertTrue( Chkm_Pay_Mollie::refunds_from_payment( $payment )['lost'] );
		$this->assertSame( 0, Chkm_Pay_Mollie::refunds_from_payment( array() )['refunded'] );
	}

	public function test_paypal() {
		$this->assertSame( array( 'refunded' => 1500 ), Chkm_Pay_PayPal::refunds_from_capture( array( 'status' => 'REFUNDED', 'amount' => array( 'value' => '15.00' ) ) ) );
		$this->assertSame( array( 'partial' => true ), Chkm_Pay_PayPal::refunds_from_capture( array( 'status' => 'PARTIALLY_REFUNDED' ) ) );
		$this->assertSame( array( 'refunded' => 0 ), Chkm_Pay_PayPal::refunds_from_capture( array( 'status' => 'COMPLETED' ) ) );
	}

	public function test_square_and_razorpay() {
		$this->assertSame( array( 'refunded' => 300 ), Chkm_Pay_Square::refunds_from_payment( array( 'refunded_money' => array( 'amount' => 300, 'currency' => 'USD' ) ) ) );
		$this->assertSame( array( 'refunded' => 0 ), Chkm_Pay_Square::refunds_from_payment( array() ) );
		$this->assertSame( array( 'refunded' => 1250 ), Chkm_Pay_Razorpay::refunds_from_payment( array( 'amount_refunded' => 1250, 'status' => 'refunded' ) ) );
	}

	public function test_providers_without_a_lookup_say_so() {
		foreach ( array( 'Chkm_Pay_AuthorizeNet', 'Chkm_Pay_Braintree' ) as $class ) {
			$this->assertSame( 'Chkm_Pay_Gateway', ( new ReflectionMethod( $class, 'refunds' ) )->getDeclaringClass()->getName(), $class );
		}
	}
}
