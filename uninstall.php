<?php
/**
 * Delete CheckMate Payments' own data: its two tables and its options. The
 * registrations themselves belong to CheckMate and stay.
 *
 * @package CheckMatePayments
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// License: free it on the license server so it can be used on another site.
if ( file_exists( __DIR__ . '/cielo-license/cielo-license.php' ) ) {
	require_once __DIR__ . '/cielo-license/cielo-license.php';
	cielo_license_uninstall( 'checkmate-payments' );
}
delete_option( 'chkm_pay_license' );
wp_clear_scheduled_hook( 'chkm_pay_refund_check' );

global $wpdb;
foreach ( array( 'activities', 'registrations' ) as $chkm_pay_name ) {
	$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $wpdb->prefix . 'chkm_pay_' . $chkm_pay_name ) . '`' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
}
delete_option( 'chkm_pay_settings' );
delete_option( 'chkm_pay_db_version' );
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", '\_transient\_chkm\_pay\_%', '\_transient\_timeout\_chkm\_pay\_%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
