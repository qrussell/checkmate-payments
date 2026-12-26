<?php
/**
 * Plugin Name: CheckMate Payments
 * Plugin URI:  https://checkmate.cielocloud.org/
 * Description: Take payment when people register for a CheckMate activity: Stripe, PayPal, Square, Authorize.net, Braintree, Mollie or Razorpay, or a Pay button for Tithe.ly, Pushpay or any giving page, with a staff Paid tick. An add-on for CheckMate.
 * Version:     0.1.0-beta.3
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: checkmate-checkin
 * Author:      Cielo Cloud Plugins
 * Author URI:  https://cielocloud.org/
 * License:     GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Update URI:  https://checkmate.cielocloud.org/checkmate-payments/
 * Text Domain: checkmate-payments
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CHKM_PAY_VERSION', '0.1.0-beta.3' );
define( 'CHKM_PAY_FILE', __FILE__ );
define( 'CHKM_PAY_DIR', plugin_dir_path( __FILE__ ) );
define( 'CHKM_PAY_URL', plugin_dir_url( __FILE__ ) );
// The oldest CheckMate version this add-on needs, beyond add-on API 1 (any
// CheckMate that fires chkm_loaded has it). Empty: none.
define( 'CHKM_PAY_REQUIRES', '0.1.0-beta.22' );

add_action( 'chkm_loaded', 'chkm_pay_start' );
/**
 * Start once CheckMate is loaded, if it is new enough. Without CheckMate (or
 * with one that is too old) nothing below loads, and CheckMate says why.
 */
function chkm_pay_start() {
	$ok = chkm_register_addon(
		'checkmate-payments',
		array(
			'name'     => 'CheckMate Payments',
			'version'  => CHKM_PAY_VERSION,
			'requires' => CHKM_PAY_REQUIRES,
			'api'      => 1,
			'file'     => CHKM_PAY_FILE,
		)
	);
	if ( ! $ok ) {
		return;
	}
	require_once CHKM_PAY_DIR . 'includes/db.php';
	require_once CHKM_PAY_DIR . 'includes/money.php';
	require_once CHKM_PAY_DIR . 'includes/class-chkm-pay-gateway.php';
	require_once CHKM_PAY_DIR . 'includes/gateways.php';
	require_once CHKM_PAY_DIR . 'includes/payments.php';
	require_once CHKM_PAY_DIR . 'includes/checkout.php';
	require_once CHKM_PAY_DIR . 'includes/refunds.php';
	require_once CHKM_PAY_DIR . 'includes/settings.php';
	chkm_pay_maybe_upgrade();
}

register_activation_hook( __FILE__, 'chkm_pay_activate' );
/** Make the tables right away when CheckMate is already running. */
function chkm_pay_activate() {
	if ( did_action( 'chkm_loaded' ) ) {
		chkm_pay_start();
	}
}

register_deactivation_hook( __FILE__, 'chkm_pay_deactivate' );
/** Stop the daily refund check while the add-on is off. */
function chkm_pay_deactivate() {
	wp_clear_scheduled_hook( 'chkm_pay_refund_check' );
}

add_action( 'init', 'chkm_pay_load_textdomain', 0 );
/** Translations. */
function chkm_pay_load_textdomain() {
	load_plugin_textdomain( 'checkmate-payments', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}

add_action( 'admin_notices', 'chkm_pay_needs_checkmate' );
/** A notice when CheckMate itself isn't active (older WordPress has no Requires Plugins). */
function chkm_pay_needs_checkmate() {
	if ( did_action( 'chkm_loaded' ) || ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-warning"><p>' . esc_html__( 'CheckMate Payments needs the CheckMate plugin. Install and activate CheckMate to use it.', 'checkmate-payments' ) . '</p></div>';
}

// License and updates: through Cielo Cloud's license server, by the Cielo
// License SDK in cielo-license/ with the store's settings in cielo-license.json.
// The server points at the GitHub releases of qrussell/checkmate-payments.
// Registered here, not on chkm_loaded, so updates work while CheckMate is off.
// The option keeps the name the add-on's own client used, so a saved license
// stays. includes/license.php adds the add-on's text to the License box.
// Guarded so a build without the license files still loads.
if ( file_exists( CHKM_PAY_DIR . 'cielo-license/cielo-license.php' ) ) {
	require_once CHKM_PAY_DIR . 'cielo-license/cielo-license.php';
	cielo_license_register(
		__FILE__,
		array(
			'option'       => 'chkm_pay_license',
			'license_page' => false, // The License box is in the Payments section of CheckMate → Settings.
		)
	);
	require_once CHKM_PAY_DIR . 'includes/license.php';
}
