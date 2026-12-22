<?php
/**
 * Loads a CheckMate Payments folder's includes/license.php with stand-ins for
 * WordPress, runs the Plugins row's meta filter for the add-on's row and prints
 * the links as JSON. Run by tests/unit/ReleaseLinksTest.php in its own PHP process
 * (the unit tests' bootstrap has its own stand-ins).
 *
 *   php tests/release/check-for-updates-link.php [plugin folder]
 *
 * @package CheckMatePayments
 */

if ( PHP_SAPI !== 'cli' ) {
	exit;
}

$dir = rtrim( isset( $argv[1] ) ? $argv[1] : dirname( __DIR__, 2 ), '/' );

define( 'ABSPATH', $dir . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WEEK_IN_SECONDS', 604800 );
define( 'CHKM_PAY_FILE', $dir . '/checkmate-payments.php' );

$GLOBALS['hooks'] = array();

function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['hooks'][ $hook ][] = $callback;
	return true;
}
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	return add_filter( $hook, $callback, $priority, $args );
}
function apply_filters( $hook, $value ) {
	return $value;
}
function plugin_basename( $file ) {
	return basename( dirname( $file ) ) . '/' . basename( $file );
}
function wp_parse_args( $args, $defaults ) {
	return array_merge( $defaults, $args );
}
function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}
function current_user_can( $cap ) {
	return true;
}
function self_admin_url( $path = '' ) {
	return 'https://example.org/wp-admin/' . $path;
}
function admin_url( $path = '' ) {
	return self_admin_url( $path );
}
function wp_nonce_url( $url, $action ) {
	return $url . '&_wpnonce=' . $action;
}
function esc_url( $url ) {
	return htmlspecialchars( (string) $url, ENT_QUOTES, 'UTF-8' );
}
function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}
function __( $text, $domain = null ) {
	return $text;
}
function esc_html__( $text, $domain = null ) {
	return esc_html( $text );
}
function get_option( $name, $default = false ) {
	return $default;
}
function get_transient( $name ) {
	return false;
}

if ( ! file_exists( $dir . '/includes/license.php' ) ) {
	fwrite( STDERR, "No includes/license.php in $dir\n" );
	exit( 1 );
}
require $dir . '/includes/license.php';

$links = array();
foreach ( isset( $GLOBALS['hooks']['plugin_row_meta'] ) ? $GLOBALS['hooks']['plugin_row_meta'] : array() as $callback ) {
	$links = call_user_func( $callback, $links, plugin_basename( CHKM_PAY_FILE ) );
}
echo json_encode(
	array(
		'links'   => array_values( $links ),
		'handler' => isset( $GLOBALS['hooks']['admin_init'] ) ? array_values( array_filter( $GLOBALS['hooks']['admin_init'], 'is_string' ) ) : array(),
		'notice'  => isset( $GLOBALS['hooks']['admin_notices'] ) ? array_values( array_filter( $GLOBALS['hooks']['admin_notices'], 'is_string' ) ) : array(),
	)
);
