<?php
/**
 * License for updates, from Cielo Cloud's license server.
 *
 * CheckMate Payments works fully without a license and after one ends: a
 * license brings its updates. Sites without one see that a new version exists
 * (the store's product is set to "Sites without a license: See new versions").
 *
 * The work is done by CHKM_Pay_License_Client (class-chkm-pay-license-client.php),
 * a renamed copy of the Cielo License Server's drop-in client (GitLab
 * lab/cielo-license-server, examples/license-client/). It asks the license
 * server where updates come from (the GitHub releases of
 * qrussell/checkmate-payments), accepts only answers signed with the store's
 * key, checks the zip's SHA-256 before installing and asks at most every 12
 * hours. Loaded from the main plugin file, not on chkm_loaded, so updates keep
 * working while CheckMate itself is off. See CheckMate's docs/ADDON-API.md.
 *
 * @package CheckMatePayments
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-chkm-pay-license-client.php';

/** The license server's License API address. */
if ( ! defined( 'CHKM_PAY_LICENSE_SERVER' ) ) {
	define( 'CHKM_PAY_LICENSE_SERVER', 'https://cielocloud.org/wp-json/cielo-licenses/v1/' );
}
/** This add-on's product slug on the license server. It can't change later. */
define( 'CHKM_PAY_LICENSE_PRODUCT', 'checkmate-payments' );
/** Where people get a key. */
if ( ! defined( 'CHKM_PAY_LICENSE_GET_URL' ) ) {
	define( 'CHKM_PAY_LICENSE_GET_URL', 'https://checkmate.cielocloud.org/#payments' );
}
define( 'CHKM_PAY_ISSUES_URL', 'https://github.com/qrussell/checkmate-payments/issues' );

/**
 * The store's public signing keys (key id => base64 Ed25519 public key), from
 * Licenses > Setup on cielocloud.org. Built in, never fetched at run time.
 *
 * @return array
 */
function chkm_pay_license_public_keys() {
	$keys = array(
		'ad7c779d16052891' => 'kv+yfLcH4J87JrApT/Ste+F0Pm9VWXchmKSSoe7lWWM=',
	);
	/** Filter for tests only: the test site's pretend server signs with its own key. */
	return (array) apply_filters( 'chkm_pay_license_public_keys', $keys );
}

/**
 * The license client, made once. Making it registers the update hooks.
 *
 * @return CHKM_Pay_License_Client
 */
function chkm_pay_license_client() {
	static $client = null;
	if ( null === $client ) {
		$client = new CHKM_Pay_License_Client(
			array(
				'servers'     => array( CHKM_PAY_LICENSE_SERVER ),
				'public_keys' => chkm_pay_license_public_keys(),
				'product'     => CHKM_PAY_LICENSE_PRODUCT,
				'file'        => CHKM_PAY_FILE,
				'name'        => 'CheckMate Payments',
				'get_url'     => CHKM_PAY_LICENSE_GET_URL,
				'option'      => 'chkm_pay_license',
				// Paid licenses only. Buy a license needs the product's WooCommerce
				// row on cielocloud.org; until then "Get a key" links to the page above.
				'free_button' => false,
				'buy_button'  => false,
			)
		);
	}
	return $client;
}
chkm_pay_license_client();

/** Whether this site holds a valid license, from the last signed answer (no request). */
function chkm_pay_license_is_active() {
	return chkm_pay_license_client()->is_active();
}

/** The License box, at the end of the Payments section of CheckMate → Settings. */
function chkm_pay_render_license_box() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$links = array(
		'a' => array(
			'href'   => array(),
			'target' => array(),
			'rel'    => array(),
		),
	);
	?>
	<div id="chkm-pay-license" style="margin: 20px 0;">
		<?php chkm_pay_license_client()->render_box(); ?>
		<div style="max-width: 760px;">
			<p class="description"><?php esc_html_e( 'A license brings new versions of CheckMate Payments to this site. The add-on keeps working without one. One license works on one site at a time: moving to a new domain, deactivate here first, then activate on the new site.', 'checkmate-payments' ); ?></p>
			<p class="description"><?php esc_html_e( '"Lifetime updates" means updates for as long as Cielo Cloud offers them. Cielo Cloud may stop support or updates for CheckMate Payments at its sole discretion, after giving license holders at least one year\'s notice. The add-on keeps working on your site either way.', 'checkmate-payments' ); ?></p>
			<p>
				<?php
				/* translators: %s: link to the GitHub issues page */
				echo wp_kses( sprintf( __( 'Found a problem or have an idea? <a href="%s" target="_blank" rel="noopener">Report it on GitHub</a>. Anyone can, with or without a license.', 'checkmate-payments' ), esc_url( CHKM_PAY_ISSUES_URL ) ), $links );
				?>
			</p>
		</div>
	</div>
	<?php
}

add_filter( 'plugin_action_links_' . plugin_basename( CHKM_PAY_FILE ), 'chkm_pay_license_action_link' );

/**
 * "Add license for updates" on the Plugins row while the site has none.
 *
 * @param array $links The row's links.
 * @return array
 */
function chkm_pay_license_action_link( $links ) {
	if ( current_user_can( 'manage_options' ) && ! chkm_pay_license_is_active() ) {
		$links[] = '<a href="' . esc_url( admin_url( 'admin.php?page=chkm-settings#chkm-pay-license' ) ) . '">' . esc_html__( 'Add license for updates', 'checkmate-payments' ) . '</a>';
	}
	return $links;
}

/* ---------- Plugins screen: Check for updates ---------- */

add_filter( 'plugin_row_meta', 'chkm_pay_check_for_updates_link', 10, 2 );

/**
 * "Check for updates" on the add-on's Plugins row. WordPress asks the license
 * server only every 12 hours; this asks right away.
 *
 * @param array  $links The row's meta links.
 * @param string $file  The plugin file of the row.
 * @return array
 */
function chkm_pay_check_for_updates_link( $links, $file ) {
	if ( plugin_basename( CHKM_PAY_FILE ) !== $file || ! current_user_can( 'update_plugins' ) ) {
		return $links;
	}
	$url     = wp_nonce_url( self_admin_url( 'plugins.php?chkm_pay_check_for_updates=1' ), 'chkm_pay_check_for_updates' );
	$links[] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Check for updates', 'checkmate-payments' ) . '</a>';
	return $links;
}

add_action( 'admin_init', 'chkm_pay_handle_check_for_updates' );

/**
 * Runs the check: asks the license server (and GitHub, where it points) again,
 * refreshes WordPress's update list and comes back to Plugins with a notice.
 */
function chkm_pay_handle_check_for_updates() {
	if ( empty( $_GET['chkm_pay_check_for_updates'] ) ) {
		return;
	}
	if ( ! current_user_can( 'update_plugins' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to update plugins.', 'checkmate-payments' ), 403 );
	}
	check_admin_referer( 'chkm_pay_check_for_updates' );

	$basename = plugin_basename( CHKM_PAY_FILE );
	$release  = chkm_pay_license_client()->latest( true );
	delete_site_transient( 'update_plugins' );
	wp_update_plugins();
	$updates = get_site_transient( 'update_plugins' );
	if ( ! is_object( $updates ) || empty( $updates->checked[ $basename ] ) ) {
		// WordPress saves nothing when api.wordpress.org can't be reached. Save
		// this plugin's entry anyway; the license client adds the update to it.
		$header                = get_file_data( CHKM_PAY_FILE, array( 'Version' => 'Version' ) );
		$updates               = is_object( $updates ) ? $updates : new stdClass();
		$updates->last_checked = time();
		$updates->checked      = array_merge( isset( $updates->checked ) ? (array) $updates->checked : array(), array( $basename => $header['Version'] ) );
		set_site_transient( 'update_plugins', $updates );
		$updates = get_site_transient( 'update_plugins' );
	}
	if ( is_object( $updates ) && isset( $updates->response[ $basename ] ) ) {
		$result = empty( $updates->response[ $basename ]->package ) ? 'notactive' : 'update';
	} else {
		$result = null === $release ? 'error' : 'none';
	}
	wp_safe_redirect( add_query_arg( 'chkm_pay_update_check', $result, self_admin_url( 'plugins.php' ) ) );
	exit;
}

add_action( 'admin_notices', 'chkm_pay_check_for_updates_notice' );
add_action( 'network_admin_notices', 'chkm_pay_check_for_updates_notice' );

/** The notice after Check for updates. */
function chkm_pay_check_for_updates_notice() {
	if ( empty( $_GET['chkm_pay_update_check'] ) || ! current_user_can( 'update_plugins' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks which notice to show.
		return;
	}
	$result  = sanitize_key( wp_unslash( $_GET['chkm_pay_update_check'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$client  = chkm_pay_license_client();
	$updates = get_site_transient( 'update_plugins' );
	$base    = plugin_basename( CHKM_PAY_FILE );
	$version = isset( $updates->response[ $base ]->new_version ) ? (string) $updates->response[ $base ]->new_version : '';
	if ( 'update' === $result ) {
		/* translators: %s: new version number */
		$message = sprintf( __( 'CheckMate Payments %s is available. Use "update now" below.', 'checkmate-payments' ), $version );
		$class   = 'notice-warning';
	} elseif ( 'notactive' === $result ) {
		$status = $client->is_active() ? 'no_updates' : $client->get()['status'];
		/* translators: 1: new version number, 2: why it can't be installed */
		$message = sprintf( __( 'CheckMate Payments %1$s is available. %2$s', 'checkmate-payments' ), $version, $client->status_text( $status ) );
		$class   = 'notice-warning';
	} elseif ( 'error' === $result ) {
		$message = __( 'CheckMate Payments could not reach the update server. Please try again later.', 'checkmate-payments' );
		$class   = 'notice-error';
	} elseif ( 'none' === $result ) {
		$header = get_file_data( CHKM_PAY_FILE, array( 'Version' => 'Version' ) );
		/* translators: %s: installed version number */
		$message = sprintf( __( 'CheckMate Payments is up to date (version %s).', 'checkmate-payments' ), $header['Version'] );
		$class   = 'notice-success';
	} else {
		return;
	}
	echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
}
