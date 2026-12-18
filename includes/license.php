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
