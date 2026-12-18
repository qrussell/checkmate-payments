<?php
/**
 * Prices, amounts and payment-button links.
 *
 * @package CheckMatePayments
 */

use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['chkm_test_options'] = array();
	}

	public function test_prices_people_type() {
		$this->assertSame( 2500, chkm_pay_parse_price( '25' ) );
		$this->assertSame( 2550, chkm_pay_parse_price( '$25.50' ) );
		$this->assertSame( 2550, chkm_pay_parse_price( '25,50' ) );
		$this->assertSame( 125000, chkm_pay_parse_price( '1,250' ) );
		$this->assertSame( 0, chkm_pay_parse_price( 'free' ) );
	}

	public function test_amounts_and_currency() {
		$this->assertSame( '10.00', chkm_pay_decimal( 1000 ) );
		$this->assertSame( 1999, chkm_pay_cents( '19.99' ) );
		$this->assertSame( '$10.00', chkm_pay_money( 1000 ) );
		$this->assertSame( '€10.00', chkm_pay_money( 1000, 'eur' ) );
		$this->assertSame( '10.00 CHF', chkm_pay_money( 1000, 'CHF' ) );
		$GLOBALS['chkm_test_options']['chkm_pay_settings'] = array( 'currency' => 'XYZ' );
		$this->assertSame( 'USD', chkm_pay_settings()['currency'] );
	}

	public function test_links_keep_amount_and_code() {
		$url = chkm_pay_clean_url( 'give.example/church?amount={amount}&memo={code}' );
		$this->assertSame( 'https://give.example/church?amount={amount}&memo={code}', $url );
		$this->assertSame( 'https://give.example/church?amount=12.00&memo=AB%20CD', chkm_pay_fill_link( $url, 1200, 'AB CD' ) );
		$this->assertSame( 'https://give.example/church?amount=&memo=X', chkm_pay_fill_link( $url, 0, 'X' ) );
		$this->assertSame( '', chkm_pay_clean_url( 'javascript:alert(1)' ) );
		$this->assertSame( '', chkm_pay_clean_url( 'localhost' ) );
		$this->assertSame( '', chkm_pay_clean_url( '' ) );
	}
}
