<?php
/**
 * Loads a CheckMate Payments plugin folder's license SDK client
 * (cielo-license/class-cielo-license-client.php) with stand-ins for WordPress,
 * starts it with the folder's cielo-license.json the way the main file does,
 * runs the Plugins row's meta filter for the add-on's row and prints the links
 * and the link's admin-post handler as JSON. Run by tests/ReleaseLinksTest.php in its own PHP process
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
define( 'CHKM_FILE', $dir . '/checkmate-payments.php' );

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
function wp_doing_cron() {
	return false;
}

$client_file = $dir . '/cielo-license/class-cielo-license-client.php';
$config_file = $dir . '/cielo-license.json';
if ( ! file_exists( $client_file ) || ! file_exists( $config_file ) ) {
	fwrite( STDERR, "No cielo-license/class-cielo-license-client.php or cielo-license.json in $dir\n" );
	exit( 1 );
}
$main = (string) file_get_contents( CHKM_FILE );
if ( ! preg_match( "/'option'\s*=>\s*'([a-z_]+)'/", $main, $option ) || false === strpos( $main, 'cielo_license_register(' ) ) {
	fwrite( STDERR, "The main file does not register with the license SDK\n" );
	exit( 1 );
}
require $client_file;
$config = json_decode( (string) file_get_contents( $config_file ), true );
$client = new Cielo_License_Client(
	array_merge(
		$config['client'],
		array(
			'product' => $config['slug'],
			'name'    => $config['name'],
			'file'    => CHKM_FILE,
			'option'  => $option[1],
		)
	)
);

$links = array();
foreach ( isset( $GLOBALS['hooks']['plugin_row_meta'] ) ? $GLOBALS['hooks']['plugin_row_meta'] : array() as $callback ) {
	$links = call_user_func( $callback, $links, plugin_basename( CHKM_FILE ) );
}
echo json_encode(
	array(
		'links'   => array_values( $links ),
		'handler' => array_keys( array_intersect_key( $GLOBALS['hooks'], array( 'admin_post_' . $option[1] . '_updates' => true ) ) ),
		'notice'  => isset( $GLOBALS['hooks']['admin_notices'] ) ? count( $GLOBALS['hooks']['admin_notices'] ) : 0,
	)
);
