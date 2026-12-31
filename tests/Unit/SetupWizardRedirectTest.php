<?php
/**
 * Setup wizard redirects in the browser, under WP-CLI and after headers were sent.
 *
 * @package FflSotCheckout
 */

use PHPUnit\Framework\TestCase;

final class SetupWizardRedirectTest extends TestCase {

	/** @return array<string,array{string,string}> */
	public static function cases(): array {
		$cases = array();
		foreach ( array( 'browser', 'cli', 'cli-false', 'headers-sent' ) as $mode ) {
			foreach ( array( 'save', 'skip', 'dismiss' ) as $action ) {
				$cases[ $mode . ' ' . $action ] = array( $mode, $action );
			}
		}
		return $cases;
	}

	#[\PHPUnit\Framework\Attributes\DataProvider( 'cases' )]
	public function test_wizard_saves_and_redirects_only_when_possible( string $mode, string $action ): void {
		$script = __DIR__ . '/../fixtures/setup-wizard-redirect.php';
		$proc   = proc_open(
			array( PHP_BINARY, '-d', 'display_errors=1', '-d', 'error_reporting=-1', '-d', 'output_buffering=0', $script, $mode, $action ),
			array( 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ),
			$pipes
		);
		$this->assertIsResource( $proc );
		$out = (string) stream_get_contents( $pipes[1] );
		$err = (string) stream_get_contents( $pipes[2] );
		fclose( $pipes[1] );
		fclose( $pipes[2] );
		$code = proc_close( $proc );

		$this->assertSame( 0, $code, $out . $err );
		$this->assertSame( '', $err );

		$lines = explode( "\n", trim( $out ) );
		$result = json_decode( (string) array_pop( $lines ), true );
		$this->assertIsArray( $result, $out );

		if ( 'save' === $action ) {
			$this->assertSame( 'fulfillment', $result['checked'][0] );
			$this->assertSame( 'yes', $result['settings']['pickup_enabled'] );
			$this->assertSame( 'categories', $result['state']['step'] );
			$expected = 'http://example.test/wp-admin/admin.php?page=ffl-sot-setup&step=categories';
		} elseif ( 'skip' === $action ) {
			$this->assertSame( 'fulfillment', $result['checked'][0] );
			$this->assertSame( array(), $result['settings'] );
			$this->assertSame( 'categories', $result['state']['step'] );
			$expected = 'http://example.test/wp-admin/admin.php?page=ffl-sot-setup&step=categories';
		} else {
			$this->assertSame( 'ffl_sot_setup_dismiss', $result['checked'][0] );
			$this->assertTrue( $result['state']['dismissed'] );
			$expected = 'http://example.test/wp-admin/index.php';
		}

		if ( 'cli' === $mode || 'headers-sent' === $mode ) {
			$this->assertSame( array(), $result['redirects'] );
			$this->assertTrue( $result['returned'] );
		} else {
			$this->assertSame( array( $expected ), $result['redirects'] );
			$this->assertFalse( $result['returned'] );
		}
	}
}
