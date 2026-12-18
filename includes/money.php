<?php
/**
 * Currency, prices and the add-on's settings.
 *
 * @package CheckMatePayments
 */

defined( 'ABSPATH' ) || exit;

const CHKM_PAY_OPTION = 'chkm_pay_settings';

/**
 * Currencies offered: two-decimal currencies. Not every provider takes every
 * currency (Razorpay is mostly INR; Mollie mostly EUR and GBP); a provider that
 * refuses one says so, and the failed start is logged.
 *
 * @return array<string, string> Code => label.
 */
function chkm_pay_currencies() {
	return array(
		'USD' => 'US dollar (USD)',
		'CAD' => 'Canadian dollar (CAD)',
		'MXN' => 'Mexican peso (MXN)',
		'EUR' => 'Euro (EUR)',
		'GBP' => 'British pound (GBP)',
		'AUD' => 'Australian dollar (AUD)',
		'NZD' => 'New Zealand dollar (NZD)',
		'INR' => 'Indian rupee (INR)',
		'ZAR' => 'South African rand (ZAR)',
		'CHF' => 'Swiss franc (CHF)',
	);
}

/**
 * The saved settings, with defaults: currency, giving links and each
 * provider's keys ("<provider>_<field>").
 *
 * @return array
 */
function chkm_pay_settings() {
	$saved = get_option( CHKM_PAY_OPTION, array() );
	$out   = array_merge(
		array(
			'currency'      => 'USD',
			'tithely_url'   => '',
			'tithely_label' => '',
			'pushpay_url'   => '',
			'pushpay_label' => '',
		),
		is_array( $saved ) ? $saved : array()
	);
	if ( ! isset( chkm_pay_currencies()[ $out['currency'] ] ) ) {
		$out['currency'] = 'USD';
	}
	return $out;
}

/**
 * A typed price ("25", "25.00", "$25,50") in cents.
 *
 * @param mixed $value Typed price.
 * @return int Cents, 0 for none.
 */
function chkm_pay_parse_price( $value ) {
	$value = preg_replace( '/[^0-9.,]/', '', (string) $value );
	if ( '' === $value ) {
		return 0;
	}
	// A comma with two digits after it is a decimal comma.
	if ( preg_match( '/,\d{2}$/', $value ) && false === strpos( $value, '.' ) ) {
		$value = str_replace( ',', '.', $value );
	}
	$value = str_replace( ',', '', $value );
	$cents = (int) round( (float) $value * 100 );
	return max( 0, min( 100000000, $cents ) );
}

/**
 * Cents as a plain decimal for an API: 1250 => "12.50".
 *
 * @param int $cents Amount in cents.
 * @return string
 */
function chkm_pay_decimal( $cents ) {
	return number_format( (int) $cents / 100, 2, '.', '' );
}

/**
 * A decimal from an API in cents: "12.50" => 1250.
 *
 * @param mixed $value Decimal amount.
 * @return int
 */
function chkm_pay_cents( $value ) {
	return (int) round( (float) $value * 100 );
}

/**
 * Money as people read it, e.g. "$25.00" or "25.00 CHF".
 *
 * @param int    $cents    Amount in cents.
 * @param string $currency Currency code ('' for the site's).
 * @return string
 */
function chkm_pay_money( $cents, $currency = '' ) {
	$currency = '' !== $currency ? strtoupper( $currency ) : chkm_pay_settings()['currency'];
	$amount   = number_format_i18n( $cents / 100, 2 );
	$symbols  = array(
		'USD' => '$',
		'CAD' => '$',
		'MXN' => '$',
		'AUD' => '$',
		'NZD' => '$',
		'GBP' => '£',
		'EUR' => '€',
		'INR' => '₹',
		'ZAR' => 'R',
	);
	return isset( $symbols[ $currency ] ) ? $symbols[ $currency ] . $amount : $amount . ' ' . $currency;
}

/**
 * A payment page link as typed: http(s) only, at most 255 characters. Keeps
 * {amount} and {code} placeholders.
 *
 * @param mixed $url Typed link.
 * @return string Clean link, or '' when it isn't a web address.
 */
function chkm_pay_clean_url( $url ) {
	$url = trim( (string) $url );
	if ( '' === $url ) {
		return '';
	}
	if ( ! preg_match( '#^https?://#i', $url ) ) {
		$url = 'https://' . $url;
	}
	// esc_url_raw() would encode the braces of {amount} and {code}.
	$marked = str_replace( array( '{amount}', '{code}' ), array( 'CHKMAMOUNT', 'CHKMCODE' ), $url );
	$clean  = esc_url_raw( $marked, array( 'https', 'http' ) );
	$host   = (string) wp_parse_url( $clean, PHP_URL_HOST );
	if ( '' === $clean || strlen( $clean ) > 255 || false === strpos( $host, '.' ) ) {
		return '';
	}
	return str_replace( array( 'CHKMAMOUNT', 'CHKMCODE' ), array( '{amount}', '{code}' ), $clean );
}

/**
 * A payment link with its placeholders filled: {amount} (e.g. 25.00, empty
 * when the activity has no price) and {code} (the confirmation code).
 *
 * @param string $url   Link, maybe with placeholders.
 * @param int    $cents Amount due.
 * @param string $code  Confirmation code.
 * @return string
 */
function chkm_pay_fill_link( $url, $cents, $code ) {
	return str_replace(
		array( '{amount}', '{code}' ),
		array( $cents > 0 ? chkm_pay_decimal( $cents ) : '', rawurlencode( (string) $code ) ),
		(string) $url
	);
}
