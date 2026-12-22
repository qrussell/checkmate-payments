<?php
/**
 * CheckMate Payments' own tables.
 *
 * - chkm_pay_activities: how one activity takes payment (method, price per
 *   person, payment page link and note).
 * - chkm_pay_registrations: one registration's payment: paid or not, how,
 *   the checkout being paid with, and refunds or chargebacks since (DB 2).
 *
 * @package CheckMatePayments
 */

defined( 'ABSPATH' ) || exit;

define( 'CHKM_PAY_DB_VERSION', '2' );

/**
 * Full name of one of the add-on's tables.
 *
 * @param string $name activities or registrations.
 * @return string
 */
function chkm_pay_table( $name ) {
	global $wpdb;
	return $wpdb->prefix . 'chkm_pay_' . $name;
}

/** Create or update the tables when the add-on's database version changed. */
function chkm_pay_maybe_upgrade() {
	if ( CHKM_PAY_DB_VERSION === get_option( 'chkm_pay_db_version' ) ) {
		return;
	}
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$collate = $wpdb->get_charset_collate();
	$act     = chkm_pay_table( 'activities' );
	$reg     = chkm_pay_table( 'registrations' );
	dbDelta(
		array(
			"CREATE TABLE {$act} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  event_id bigint(20) unsigned NOT NULL,
  method varchar(20) NOT NULL DEFAULT 'link',
  price_cents int(10) unsigned NOT NULL DEFAULT 0,
  payment_url varchar(255) NOT NULL DEFAULT '',
  payment_note varchar(255) NOT NULL DEFAULT '',
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY event_id (event_id)
) {$collate};",
			"CREATE TABLE {$reg} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  registration_id bigint(20) unsigned NOT NULL,
  event_id bigint(20) unsigned NOT NULL DEFAULT 0,
  paid_at datetime NULL,
  paid_by bigint(20) unsigned NOT NULL DEFAULT 0,
  paid_via varchar(20) NOT NULL DEFAULT '',
  paid_ref varchar(191) NOT NULL DEFAULT '',
  paid_amount int(10) unsigned NOT NULL DEFAULT 0,
  session varchar(191) NOT NULL DEFAULT '',
  session_via varchar(20) NOT NULL DEFAULT '',
  refund_state varchar(20) NOT NULL DEFAULT '',
  refunded_amount int(10) unsigned NOT NULL DEFAULT 0,
  refund_at datetime NULL,
  refund_checked_at datetime NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY registration_id (registration_id),
  KEY event_id (event_id),
  KEY session (session),
  KEY paid_ref (paid_ref)
) {$collate};",
		)
	);
	update_option( 'chkm_pay_db_version', CHKM_PAY_DB_VERSION, false );
}

/**
 * Remove payment rows whose activity or registration is gone.
 */
function chkm_pay_delete_orphans() {
	global $wpdb;
	$act    = chkm_pay_table( 'activities' );
	$reg    = chkm_pay_table( 'registrations' );
	$events = chkm_table( 'events' );
	$regs   = chkm_table( 'registrations' );
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- table names only.
	$wpdb->query( "DELETE a FROM {$act} a LEFT JOIN {$events} e ON e.id = a.event_id WHERE e.id IS NULL" );
	$wpdb->query( "DELETE p FROM {$reg} p LEFT JOIN {$regs} r ON r.id = p.registration_id WHERE r.id IS NULL" );
	// phpcs:enable
}
add_action( 'chkm_event_deleted', 'chkm_pay_delete_orphans' );
add_action( 'chkm_practice_cleared', 'chkm_pay_delete_orphans' );
add_action( 'wp_privacy_personal_data_erased', 'chkm_pay_delete_orphans' );
