<?php
/**
 * Activate CheckMate Payments on the e2e site: php activate.php (run in the site folder).
 *
 * @package CheckMatePayments
 */

if ( PHP_SAPI !== 'cli' ) {
	exit;
}
$_SERVER['HTTP_HOST']   = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
require getcwd() . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$chkm_pay_result = activate_plugin( 'checkmate-payments/checkmate-payments.php' );
if ( is_wp_error( $chkm_pay_result ) ) {
	fwrite( STDERR, $chkm_pay_result->get_error_message() . "\n" );
	exit( 1 );
}
echo "CheckMate Payments active\n";
