<?php
/**
 * License for updates, from Cielo Cloud's license server.
 *
 * CheckMate Payments works fully without a license and after one ends: a
 * license brings its updates. Sites without one see that a new version exists
 * (the store's product is set to "Sites without a license: See new versions").
 *
 * The work is done by the Cielo License SDK in cielo-license/ (a copy of the
 * license server's sdk/ folder, never edited), registered in the main plugin
 * file with cielo_license_register() and set up by cielo-license.json (from
 * cielocloud.org > Licenses > Integrate). It asks the license server where
 * updates come from (the GitHub releases of qrussell/checkmate-payments),
 * accepts only answers signed with the store's key, checks the zip's SHA-256
 * before installing, and adds the Plugins row's Check for updates link. It is
 * registered from the main plugin file, not on chkm_loaded, so updates keep
 * working while CheckMate itself is off. See CheckMate's docs/ADDON-API.md.
 *
 * @package CheckMatePayments
 */

defined( 'ABSPATH' ) || exit;

/** This add-on's product slug on the license server (the "slug" in cielo-license.json). It can't change later. */
define( 'CHKM_PAY_LICENSE_PRODUCT', 'checkmate-payments' );
define( 'CHKM_PAY_ISSUES_URL', 'https://github.com/qrussell/checkmate-payments/issues' );

/**
 * The license SDK's client for this add-on, or null before plugins_loaded, when
 * the SDK is missing, or when cielo-license.json lacks the store's settings.
 *
 * @return Cielo_License_Client|null
 */
function chkm_pay_license_client() {
	return function_exists( 'cielo_license' ) ? cielo_license( CHKM_PAY_LICENSE_PRODUCT ) : null;
}

/** Whether this site holds a valid license, from the last signed answer (no request). */
function chkm_pay_license_is_active() {
	$client = chkm_pay_license_client();
	return $client && $client->is_active();
}

/** The License box, in the first row of the Payments section of CheckMate → Settings. */
function chkm_pay_render_license_box() {
	$client = chkm_pay_license_client();
	if ( ! $client || ! current_user_can( 'manage_options' ) ) {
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
		<?php $client->render_box(); ?>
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
 * "Add license for updates" on the Plugins row while the site has none. The
 * license SDK adds the row's Check for updates link itself.
 *
 * @param array $links The row's links.
 * @return array
 */
function chkm_pay_license_action_link( $links ) {
	if ( chkm_pay_license_client() && current_user_can( 'manage_options' ) && ! chkm_pay_license_is_active() ) {
		$links[] = '<a href="' . esc_url( admin_url( 'admin.php?page=chkm-settings#chkm-pay-license' ) ) . '">' . esc_html__( 'Add license for updates', 'checkmate-payments' ) . '</a>';
	}
	return $links;
}
