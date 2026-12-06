<?php
/**
 * License number helpers and product class resolution.
 *
 * @package FflSotCheckout
 */

use FflSotCheckout\Core\Geo;
use FflSotCheckout\Core\License as L;
use FflSotCheckout\Core\ProductClass as C;
use PHPUnit\Framework\TestCase;

final class LicenseAndClassTest extends TestCase {

	public function test_normalize_and_format(): void {
		$this->assertSame( '900001016A00001', L::normalize( '9-00-001-01-6a-00001' ) );
		$this->assertSame( '9-00-001-01-6A-00001', L::format( '900001016a00001' ) );
		$this->assertSame( '12345', L::format( '12345' ) );
	}

	public function test_plausible(): void {
		$this->assertTrue( L::is_plausible( '9-00-001-01-6A-00001' ) );
		$this->assertTrue( L::is_plausible( '900-00001' ) );
		$this->assertFalse( L::is_plausible( '9-00-001-01-6A-0000' ) );
		$this->assertFalse( L::is_plausible( 'A-00-001-01-6A-00001' ) );
		$this->assertFalse( L::is_plausible( '' ) );
	}

	public function test_short_parts_and_type(): void {
		$this->assertSame( array( '9', '00', '00001' ), L::short_parts( '9-00-001-01-6A-00001' ) );
		$this->assertSame( array( '9', '00', '00001' ), L::short_parts( '900-00001' ) );
		$this->assertNull( L::short_parts( 'abc' ) );
		$this->assertSame( '01', L::type( '9-00-001-01-6A-00001' ) );
		$this->assertNotContains( '03', L::TRANSFER_TYPES );
		$this->assertNotContains( '06', L::TRANSFER_TYPES );
	}

	public function test_class_resolution(): void {
		$this->assertSame( C::HANDGUN, C::resolve( C::HANDGUN, C::ACCESSORY, false, false ), 'explicit wins' );
		$this->assertSame( C::LONG_GUN, C::resolve( '', C::LONG_GUN, false, false ), 'category fallback' );
		$this->assertSame( C::NFA_OTHER, C::resolve( C::ACCESSORY, '', false, true ), 'NFA flag beats non-NFA class' );
		$this->assertSame( C::OTHER_FIREARM, C::resolve( C::MAGAZINE, '', true, false ), 'FFL flag beats non-FFL class' );
		$this->assertSame( C::SUPPRESSOR, C::resolve( C::SUPPRESSOR, '', true, true ) );
		$this->assertSame( C::NFA_OTHER, C::resolve( '', '', true, true ) );
		$this->assertSame( C::OTHER_FIREARM, C::resolve( '', '', true, false ) );
		$this->assertSame( C::NONE, C::resolve( '', '', false, false ) );
		$this->assertSame( C::LONG_GUN, C::resolve( 'bogus', C::LONG_GUN, false, false ), 'invalid explicit ignored' );
	}

	public function test_class_sets(): void {
		foreach ( C::nfa() as $c ) {
			$this->assertTrue( C::requires_ffl( $c ) );
			$this->assertSame( 'nfa', C::fee_bucket( $c ) );
		}
		$this->assertFalse( C::requires_ffl( C::MAGAZINE ) );
		$this->assertFalse( C::requires_ffl( C::AMMO ) );
		$this->assertTrue( C::is_valid( '' ) );
		$this->assertFalse( C::is_valid( 'bazooka' ) );
	}

	public function test_geo(): void {
		$this->assertEqualsWithDelta( 0.0, Geo::miles( 38.9, -100, 38.9, -100 ), 0.0001 );
		$this->assertEqualsWithDelta( 69.1, Geo::miles( 38.0, -100, 39.0, -100 ), 0.3 );
		[ $a, $b, $c, $d ] = Geo::box( 38.9, -100, 25 );
		$this->assertLessThan( 38.9, $a );
		$this->assertGreaterThan( 38.9, $b );
		$this->assertLessThan( -100, $c );
		$this->assertGreaterThan( -100, $d );
		$this->assertGreaterThanOrEqual( 25, Geo::miles( 38.9, -100, 38.9, $d ) );
	}
}
