<?php
/**
 * The bundled translations (languages/) cover every string in the template,
 * keep each placeholder, and have a compiled .mo file.
 */

use PHPUnit\Framework\TestCase;

final class TranslationsTest extends TestCase {

	/**
	 * Read a .po or .pot file: msgid (with context) => entry.
	 *
	 * @param string $file Path.
	 * @return array<string, array{msgid: string, plural: string, strs: string[], fuzzy: bool}>
	 */
	private static function read_po( $file ) {
		$out   = [];
		$lines = file( $file, FILE_IGNORE_NEW_LINES );
		$lines[] = '';
		$entry = null;
		$field = null;
		foreach ( $lines as $line ) {
			if ( '' === trim( $line ) ) {
				if ( $entry && '' !== $entry['msgid'] ) {
					$out[ $entry['ctx'] . "\4" . $entry['msgid'] ] = $entry;
				}
				$entry = null;
				continue;
			}
			if ( null === $entry ) {
				$entry = [ 'ctx' => '', 'msgid' => '', 'plural' => '', 'strs' => [], 'fuzzy' => false ];
			}
			if ( 0 === strpos( $line, '#,' ) && false !== strpos( $line, 'fuzzy' ) ) {
				$entry['fuzzy'] = true;
				continue;
			}
			if ( '#' === $line[0] ) {
				continue;
			}
			if ( preg_match( '/^(msgctxt|msgid_plural|msgid|msgstr(?:\[(\d+)\])?) "(.*)"$/', $line, $m ) ) {
				$field = 'msgctxt' === $m[1] ? 'ctx' : ( 'msgid_plural' === $m[1] ? 'plural' : ( 'msgid' === $m[1] ? 'msgid' : 'str' . ( isset( $m[2] ) && '' !== $m[2] ? $m[2] : '0' ) ) );
				$line  = '"' . $m[3] . '"';
			}
			$text = stripcslashes( substr( $line, 1, -1 ) );
			if ( 0 === strpos( (string) $field, 'str' ) ) {
				$n                   = (int) substr( $field, 3 );
				$entry['strs'][ $n ] = ( $entry['strs'][ $n ] ?? '' ) . $text;
			} else {
				$entry[ $field ] .= $text;
			}
		}
		return $out;
	}

	/** Placeholders in a string, sorted: %s, %d, %1$s... (not %%). */
	private static function placeholders( $text ) {
		preg_match_all( '/%(?:\d+\$)?[sdf]/', str_replace( '%%', '', $text ), $m );
		$found = $m[0];
		sort( $found );
		return $found;
	}

	/** @return array<string, array{string}> */
	public function locales() {
		$out = [];
		foreach ( glob( dirname( __DIR__, 2 ) . '/languages/checkmate-payments-*.po' ) as $file ) {
			$out[ basename( $file ) ] = [ $file ];
		}
		return $out;
	}

	public function test_there_is_a_spanish_translation() {
		$this->assertFileExists( dirname( __DIR__, 2 ) . '/languages/checkmate-payments-es_ES.po' );
		$this->assertFileExists( dirname( __DIR__, 2 ) . '/languages/checkmate-payments.pot' );
	}

	/**
	 * @dataProvider locales
	 * @param string $file The .po file.
	 */
	public function test_translation_covers_the_template_and_keeps_placeholders( $file ) {
		$pot = self::read_po( dirname( __DIR__, 2 ) . '/languages/checkmate-payments.pot' );
		$po  = self::read_po( $file );
		$this->assertGreaterThan( 80, count( $pot ) );
		$this->assertFileExists( substr( $file, 0, -3 ) . '.mo', 'Compile it with bin/update-translations.sh.' );
		foreach ( $pot as $key => $entry ) {
			$this->assertArrayHasKey( $key, $po, basename( $file ) . ' is missing: ' . $entry['msgid'] );
			$tr = $po[ $key ];
			$this->assertFalse( $tr['fuzzy'], basename( $file ) . ' has a fuzzy translation of: ' . $entry['msgid'] );
			$this->assertNotEmpty( array_filter( $tr['strs'], 'strlen' ), basename( $file ) . ' has no translation of: ' . $entry['msgid'] );
			$want = self::placeholders( '' !== $entry['plural'] ? $entry['plural'] : $entry['msgid'] );
			foreach ( $tr['strs'] as $str ) {
				$this->assertSame( $want, self::placeholders( $str ), basename( $file ) . ': placeholders differ in ' . $entry['msgid'] );
			}
		}
	}
}
