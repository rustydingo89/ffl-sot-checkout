<?php
/**
 * Setup checklist and category hints.
 *
 * @package FflSotCheckout
 */

use FflSotCheckout\Core\ProductClass as C;
use FflSotCheckout\Core\SetupStatus as S;
use PHPUnit\Framework\TestCase;

final class SetupStatusTest extends TestCase {

	public function test_fresh_install_has_todos(): void {
		$c = S::checks( array() );
		$this->assertSame( S::TODO, $c['home_state']['status'] );
		$this->assertSame( S::TODO, $c['documents_email']['status'] );
		$this->assertSame( S::TODO, $c['products']['status'] );
		$this->assertSame( S::INFO, $c['fees']['status'] );
		$this->assertSame( 'fees_zero', $c['fees']['code'] );
		$this->assertSame( 'restrictions_off', $c['restrictions']['code'] );
		$this->assertFalse( S::complete( $c ) );
	}

	public function test_configured_store_is_complete(): void {
		$c = S::checks(
			array(
				'home_state'           => 'yy',
				'pickup_enabled'       => true,
				'fees'                 => array(
					'pickup'  => 0,
					'handgun' => 25,
				),
				'documents_email'      => 'transfers@example.test',
				'own_license'          => '9-00-001-01-6A-00099',
				'flagged_products'     => 3,
				'shipping_enabled'     => true,
				'dealer_rows'          => 12,
				'restrictions_enabled' => true,
				'rule_count'           => 2,
				'reviewed_on'          => '2026-12-01',
				'gateways'             => 1,
				'checkout'             => 'block',
			)
		);
		$this->assertTrue( S::complete( $c ), (string) json_encode( $c ) );
		$this->assertSame( 'pickup_ok', $c['pickup']['code'] );
	}

	public function test_warnings(): void {
		$c = S::checks(
			array(
				'pickup_enabled'       => true,
				'own_license'          => '12345',
				'virtual_ffl_products' => 2,
				'shipping_enabled'     => false,
				'restrictions_enabled' => true,
				'example_rules_active' => true,
				'rule_count'           => 4,
				'gateways'             => 0,
				'checkout'             => 'none',
			)
		);
		$this->assertSame( 'pickup_no_home', $c['pickup']['code'] );
		$this->assertSame( S::WARN, $c['own_license']['status'] );
		$this->assertSame( S::WARN, $c['virtual']['status'] );
		$this->assertSame( S::WARN, $c['shipping']['status'] );
		$this->assertSame( 'restrictions_example', $c['restrictions']['code'] );
		$this->assertSame( S::TODO, $c['gateways']['status'] );
		$this->assertSame( 'checkout_missing', $c['checkout']['code'] );
		$n = S::counts( $c );
		$this->assertGreaterThanOrEqual( 5, $n[ S::WARN ] );
	}

	public function test_restriction_states(): void {
		$base = array( 'restrictions_enabled' => true );
		$this->assertSame( 'restrictions_empty', S::checks( $base )['restrictions']['code'] );
		$this->assertSame( 'restrictions_unreviewed', S::checks( $base + array( 'rule_count' => 1 ) )['restrictions']['code'] );
	}

	public function test_guess_class(): void {
		$this->assertSame( C::HANDGUN, S::guess_class( 'Handguns' ) );
		$this->assertSame( C::HANDGUN, S::guess_class( 'Used Pistols & Revolvers' ) );
		$this->assertSame( C::LONG_GUN, S::guess_class( 'Rifles & Shotguns' ) );
		$this->assertSame( C::SUPPRESSOR, S::guess_class( 'Suppressors' ) );
		$this->assertSame( C::MAGAZINE, S::guess_class( 'Pistol Magazines' ), 'magazines before handguns' );
		$this->assertSame( C::ACCESSORY, S::guess_class( 'Rifle Scopes' ), 'accessories before long guns' );
		$this->assertSame( C::ACCESSORY, S::guess_class( 'Holsters' ) );
		$this->assertSame( C::AMMO, S::guess_class( 'Ammunition' ) );
		$this->assertSame( C::RECEIVER, S::guess_class( 'Stripped Lowers' ) );
		$this->assertSame( C::SBR, S::guess_class( 'SBRs' ) );
		$this->assertSame( '', S::guess_class( 'New arrivals' ) );
		$this->assertSame( '', S::guess_class( 'Canned goods' ), 'no false match on "can"' );
	}
}
