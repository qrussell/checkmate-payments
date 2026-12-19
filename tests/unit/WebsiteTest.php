<?php
/**
 * The website (docs/index.html) shows one version everywhere, never one
 * ahead of the plugin (the page moves up in its own MR after each release
 * is tagged), and the plugin's own requirements.
 *
 * @package CheckMatePayments
 */

use PHPUnit\Framework\TestCase;

class WebsiteTest extends TestCase {

	private function file( $path ) {
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/' . $path );
	}

	public function test_version_is_consistent() {
		$page = $this->file( 'docs/index.html' );
		$main = $this->file( 'checkmate-payments.php' );
		$this->assertSame( 1, preg_match( "/define\( 'CHKM_PAY_VERSION', '([^']+)' \)/", $main, $v ) );
		$this->assertSame( 1, preg_match( '/<html[^>]* data-version="([^"]+)"/', $page, $site ) );
		$this->assertTrue( version_compare( $site[1], $v[1], '<=' ), 'The website shows a version that is not released yet.' );
		preg_match_all( '/<span class="js-version">([^<]*)<\/span>/', $page, $shown );
		$this->assertNotEmpty( $shown[1] );
		foreach ( $shown[1] as $text ) {
			$this->assertSame( $site[1], $text );
		}
	}

	public function test_requirements_match_plugin() {
		$page = $this->file( 'docs/index.html' );
		$main = $this->file( 'checkmate-payments.php' );
		$this->assertSame( 1, preg_match( '/Requires at least:\s*(\S+)/', $main, $wp ) );
		$this->assertSame( 1, preg_match( '/Requires PHP:\s*(\S+)/', $main, $php ) );
		$this->assertStringContainsString( "wp: '" . $wp[1] . "'", $page );
		$this->assertStringContainsString( "php: '" . $php[1] . "'", $page );
		$this->assertSame( 1, preg_match( '/CheckMate (\S+) or later/', $this->file( 'readme.txt' ), $core ) );
		$this->assertStringContainsString( "core: '" . $core[1] . "'", $page );
	}
}
