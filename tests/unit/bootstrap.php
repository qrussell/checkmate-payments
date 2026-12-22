<?php
/**
 * Unit tests: the add-on's own logic (prices, links, what each provider's
 * answer means), with the few WordPress functions it calls stubbed. The
 * browser tests in tests/e2e/ run it inside a real WordPress with CheckMate.
 *
 * @package CheckMatePayments
 */

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['chkm_test_options'] = array();

function get_option( $name, $fallback = false ) {
	return $GLOBALS['chkm_test_options'][ $name ] ?? $fallback;
}
function __( $text ) {
	return $text;
}
function esc_html__( $text ) {
	return $text;
}
function apply_filters( $hook, $value ) {
	return $value;
}
function add_action() {}
function add_filter() {}
function number_format_i18n( $number, $decimals = 0 ) {
	return number_format( $number, $decimals );
}
function esc_url_raw( $url, $protocols = null ) {
	$url = preg_replace( '|[^a-z0-9-~+_.?#=!&;,/:%@$\|*\'()\[\]\\x80-\\xff]|i', '', (string) $url );
	$scheme = strtolower( (string) parse_url( $url, PHP_URL_SCHEME ) );
	return in_array( $scheme, (array) $protocols, true ) ? $url : '';
}
function wp_parse_url( $url, $component = -1 ) {
	return parse_url( $url, $component );
}

$root = dirname( __DIR__, 2 );
require $root . '/includes/money.php';
require $root . '/includes/class-chkm-pay-gateway.php';
require $root . '/includes/gateways.php';
foreach ( glob( $root . '/includes/gateways/*.php' ) as $file ) {
	require $file;
}
require $root . '/includes/refunds.php';
