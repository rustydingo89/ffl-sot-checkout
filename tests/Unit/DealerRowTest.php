<?php
/**
 * Dealer file header detection and row parsing (ATF and simple CSV).
 *
 * @package FflSotCheckout
 */

use FflSotCheckout\Core\DealerRow as D;
use PHPUnit\Framework\TestCase;

final class DealerRowTest extends TestCase {

	private function fixture_rows(): array {
		$fh   = fopen( dirname( __DIR__ ) . '/fixtures/0000-ffl-list.demo.csv', 'rb' );
		$rows = array();
		while ( false !== ( $r = fgetcsv( $fh, 0, ',', '"', '\\' ) ) ) {
			$rows[] = $r;
		}
		fclose( $fh );
		return $rows;
	}

	public function test_atf_header_and_row(): void {
		$rows = $this->fixture_rows();
		$cols = D::columns( $rows[0] );
		$this->assertSame( D::FORMAT_ATF, $cols['format'] );
		$d = D::parse( $rows[1], $cols );
		$this->assertSame( '900001016A00001', $d['key'] );
		$this->assertSame( '01', $d['type'] );
		$this->assertSame( '6A', $d['expires'] );
		$this->assertSame( '00101', $d['zip5'] );
		$this->assertSame( 'YY', $d['state'] );
		$this->assertSame( 'Example Arms Transfer Co (DEMO)', $d['business_name'] );
	}

	public function test_simple_header_aliases_and_bom(): void {
		$cols = D::columns( array( "\xEF\xBB\xBFFFL Number", 'Dealer Name', 'Street', 'City', 'ST', 'Zip Code', 'Phone' ) );
		$this->assertSame( D::FORMAT_SIMPLE, $cols['format'] );
		$d = D::parse( array( '9-00-001-01-6a-00001', 'Example Arms (DEMO)', '1 Sample St', 'Demoville', 'yy', '00101-0000', '(555) 010-0001' ), $cols );
		$this->assertSame( '900001016A00001', $d['key'] );
		$this->assertSame( 'YY', $d['state'] );
		$this->assertSame( '001010000', $d['zip'] );
		$this->assertSame( '00101', $d['zip5'] );
		$this->assertSame( '5550100001', $d['phone'] );
		$this->assertSame( 'Example Arms (DEMO)', $d['license_name'], 'name doubles as license name' );
	}

	public function test_missing_columns_are_reported(): void {
		$cols = D::columns( array( 'license', 'name', 'city' ) );
		$this->assertSame( '', $cols['format'] );
		$this->assertSame( array( 'state', 'zip' ), $cols['missing'] );
		$atf = D::columns( array( 'LIC_REGN', 'LIC_DIST', 'LIC_CNTY' ) );
		$this->assertSame( '', $atf['format'] );
		$this->assertContains( 'VOICE_PHONE', $atf['missing'], 'a partial ATF header lists the ATF columns' );
	}

	public function test_bad_rows_return_null(): void {
		$cols = D::columns( array( 'license', 'name', 'city', 'state', 'zip' ) );
		$this->assertNull( D::parse( array( null ), $cols ), 'blank line' );
		$this->assertNull( D::parse( array( '' ), $cols ), 'empty line' );
		$this->assertNull( D::parse( array( '900-00001', 'Short (DEMO)', 'X', 'YY', '00101' ), $cols ), 'short form cannot be imported' );
		$this->assertNull( D::parse( array( '9-00-001-01-6A-00001', 'No state (DEMO)', 'X', '', '00101' ), $cols ) );
		$this->assertNull( D::parse( array( '9-00-001-01-6A-00001', 'No zip (DEMO)', 'X', 'YY', '' ), $cols ) );
		$this->assertNull( D::parse( array( 'a' ), array( 'format' => '' ) ) );
	}
}
