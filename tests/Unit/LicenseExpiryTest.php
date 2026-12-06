<?php
/**
 * License expiration-code decoding.
 *
 * @package FflSotCheckout
 */

use FflSotCheckout\Core\License as L;
use PHPUnit\Framework\TestCase;

final class LicenseExpiryTest extends TestCase {

	private function at( string $ymd ): int {
		return (int) strtotime( $ymd . ' 12:00:00 UTC' );
	}

	public function test_month_letters_skip_i(): void {
		$now = $this->at( '2026-12-06' );
		$this->assertSame( 1, L::expiry( '9-00-001-01-7A-00001', $now )['month'] );
		$this->assertSame( 8, L::expiry( '9-00-001-01-7H-00001', $now )['month'] );
		$this->assertSame( 9, L::expiry( '9-00-001-01-7J-00001', $now )['month'], 'J is September because I is skipped' );
		$this->assertSame( 12, L::expiry( '9-00-001-01-7M-00001', $now )['month'] );
		$this->assertNull( L::expiry( '9-00-001-01-7I-00001', $now ), 'I is never used' );
		$this->assertNull( L::expiry( '9-00-001-01-7Z-00001', $now ) );
	}

	public function test_year_window(): void {
		$now = $this->at( '2026-12-06' );
		$this->assertSame( 2027, L::expiry( '900001017A00001', $now )['year'] );
		$this->assertSame( 2029, L::expiry( '900001019A00001', $now )['year'] );
		$this->assertSame( 2025, L::expiry( '900001015A00001', $now )['year'] );
		$this->assertSame( 2020, L::expiry( '900001010A00001', $now )['year'], 'more than 3 years ahead is impossible, so 0 is the past' );
	}

	public function test_expired_on_first_of_month(): void {
		$this->assertTrue( L::expiry( '9-00-001-01-6M-00001', $this->at( '2026-12-01' ) )['expired'] );
		$this->assertFalse( L::expiry( '9-00-001-01-6M-00001', $this->at( '2026-11-30' ) )['expired'] );
		$e = L::expiry( '9-00-001-01-7A-00001', $this->at( '2026-12-06' ) );
		$this->assertFalse( $e['expired'] );
		$this->assertGreaterThan( 0, $e['days_left'] );
		$this->assertLessThan( 60, $e['days_left'] );
	}

	public function test_not_decodable(): void {
		$this->assertNull( L::expiry( '900-00001' ), 'short form has no expiration code' );
		$this->assertNull( L::expiry( '' ) );
		$this->assertNull( L::expiry( 'not a license' ) );
	}
}
