<?php
/**
 * Every release keeps the Plugins row's "Check for updates" link (Quentin,
 * 2026-12-22). The license SDK draws it; bin/build-zip.sh runs the same
 * check on the built zip.
 */

use PHPUnit\Framework\TestCase;

class ReleaseLinksTest extends TestCase {

	public function test_plugins_row_has_check_for_updates() {
		$script = dirname( __DIR__, 2 ) . '/tests/release/check-for-updates-link.php';
		exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $script ) . ' ' . escapeshellarg( dirname( __DIR__, 2 ) ) . ' 2>&1', $out, $code );
		$this->assertSame( 0, $code, implode( "\n", $out ) );
		$found = json_decode( implode( "\n", $out ), true );
		$this->assertIsArray( $found, implode( "\n", $out ) );

		$links = array_values( array_filter( $found['links'], function ( $link ) {
			return false !== strpos( $link, '>Check for updates</a>' );
		} ) );
		$this->assertCount( 1, $links, 'The add-on\'s Plugins row must have one Check for updates link.' );
		$this->assertStringContainsString( 'admin-post.php?action=chkm_pay_license_updates', $links[0] );
		$this->assertStringContainsString( '_wpnonce=chkm_pay_license_updates', $links[0] );
		$this->assertContains( 'admin_post_chkm_pay_license_updates', $found['handler'], 'The link needs its admin-post handler.' );
		$this->assertGreaterThan( 0, $found['notice'], 'The link needs its result notice.' );
	}
}
