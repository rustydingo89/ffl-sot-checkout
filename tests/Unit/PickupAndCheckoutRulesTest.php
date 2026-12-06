<?php
/**
 * Home-state pickup policy and server-side checkout validation.
 *
 * @package FflSotCheckout
 */

use FflSotCheckout\Core\CheckoutRules as R;
use FflSotCheckout\Core\PickupPolicy as P;
use FflSotCheckout\Core\ProductClass as C;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PickupAndCheckoutRulesTest extends TestCase {

	private const ON  = array( 'pickup_enabled' => true, 'allow_nonresident_long_gun' => false );
	private const LG  = array( 'pickup_enabled' => true, 'allow_nonresident_long_gun' => true );
	private const OFF = array( 'pickup_enabled' => false, 'allow_nonresident_long_gun' => true );

	public static function pickup(): array {
		return array(
			'resident handgun'                 => array( 'YY', 'YY', array( C::HANDGUN ), self::ON, true, P::OK ),
			'resident nfa'                     => array( 'YY', 'yy', array( C::SUPPRESSOR ), self::ON, true, P::OK ),
			'nonresident handgun'              => array( 'YY', 'ZZ', array( C::HANDGUN ), self::LG, false, P::NONRESIDENT ),
			'nonresident receiver'             => array( 'YY', 'ZZ', array( C::RECEIVER ), self::LG, false, P::NONRESIDENT ),
			'nonresident nfa'                  => array( 'YY', 'ZZ', array( C::SBR ), self::LG, false, P::NONRESIDENT ),
			'nonresident long gun, default'    => array( 'YY', 'ZZ', array( C::LONG_GUN ), self::ON, false, P::NONRESIDENT ),
			'nonresident long gun, allowed'    => array( 'YY', 'ZZ', array( C::LONG_GUN ), self::LG, true, P::OK_WITH_NOTICE ),
			'nonresident long gun + handgun'   => array( 'YY', 'ZZ', array( C::LONG_GUN, C::HANDGUN ), self::LG, false, P::NONRESIDENT ),
			'pickup disabled'                  => array( 'YY', 'YY', array( C::HANDGUN ), self::OFF, false, P::PICKUP_DISABLED ),
			'no home state'                    => array( '', 'YY', array( C::HANDGUN ), self::ON, false, P::NO_HOME_STATE ),
			'no residence'                     => array( 'YY', '', array( C::HANDGUN ), self::ON, false, P::NO_RESIDENCE ),
			'nothing regulated'                => array( 'YY', 'ZZ', array( C::ACCESSORY, C::AMMO ), self::OFF, true, P::OK ),
		);
	}

	#[DataProvider( 'pickup' )]
	public function test_pickup_policy( string $home, string $res, array $classes, array $opts, bool $allowed, string $code ): void {
		$r = P::evaluate( $home, $res, $classes, $opts );
		$this->assertSame( $allowed, $r['allowed'] );
		$this->assertSame( $code, $r['code'] );
	}

	private static function cart( array $classes ): array {
		return array(
			'has_ffl' => (bool) array_filter( $classes, array( C::class, 'requires_ffl' ) ),
			'has_nfa' => (bool) array_filter( $classes, array( C::class, 'is_nfa' ) ),
			'classes' => $classes,
		);
	}

	private static function fields( array $over = array() ): array {
		return array_merge(
			array(
				'residence_state' => 'YY',
				'eligibility'     => true,
				'nfa_ack'         => true,
				'dealer_name'     => 'Example Arms Transfer Co (DEMO)',
				'dealer_license'  => '9-00-001-01-6A-00001',
				'dealer_city'     => 'Demoville, YY 00101',
			),
			$over
		);
	}

	public function test_non_ffl_cart_needs_nothing(): void {
		$this->assertSame( array(), R::validate( self::cart( array( C::ACCESSORY ) ), array(), '', self::ON, 'YY' ) );
	}

	public function test_valid_dealer_and_pickup_orders(): void {
		$this->assertSame( array(), R::validate( self::cart( array( C::HANDGUN ) ), self::fields(), R::DEALER, self::ON, 'YY' ) );
		$this->assertSame( array(), R::validate( self::cart( array( C::SUPPRESSOR ) ), self::fields(), R::PICKUP, self::ON, 'YY' ) );
	}

	public static function invalid(): array {
		return array(
			'no residence'       => array( array( C::HANDGUN ), array( 'residence_state' => '' ), R::DEALER, 'residence' ),
			'bad residence'      => array( array( C::HANDGUN ), array( 'residence_state' => 'Somewhere' ), R::DEALER, 'residence' ),
			'no eligibility'     => array( array( C::HANDGUN ), array( 'eligibility' => false ), R::DEALER, 'eligibility' ),
			'nfa without ack'    => array( array( C::SUPPRESSOR ), array( 'nfa_ack' => false ), R::DEALER, 'nfa_ack' ),
			'no transfer rate'   => array( array( C::HANDGUN ), array(), '', 'fulfillment' ),
			'door rate'          => array( array( C::HANDGUN ), array(), 'flat_rate', 'fulfillment' ),
			'dealer missing'     => array( array( C::HANDGUN ), array( 'dealer_name' => '' ), R::DEALER, 'dealer' ),
			'dealer bad license' => array( array( C::HANDGUN ), array( 'dealer_license' => '12345' ), R::DEALER, 'dealer_license' ),
			'nonresident pickup' => array( array( C::HANDGUN ), array( 'residence_state' => 'ZZ' ), R::PICKUP, 'pickup' ),
		);
	}

	#[DataProvider( 'invalid' )]
	public function test_invalid( array $classes, array $over, string $ful, string $code ): void {
		$e = R::validate( self::cart( $classes ), self::fields( $over ), $ful, self::ON, 'YY' );
		$this->assertArrayHasKey( $code, $e );
		$this->assertNotSame( '', $e[ $code ] );
	}

	public function test_nfa_ack_not_needed_without_nfa(): void {
		$e = R::validate( self::cart( array( C::LONG_GUN ) ), self::fields( array( 'nfa_ack' => false ) ), R::DEALER, self::ON, 'YY' );
		$this->assertSame( array(), $e );
	}

	public function test_short_license_form_is_accepted(): void {
		$e = R::validate( self::cart( array( C::HANDGUN ) ), self::fields( array( 'dealer_license' => '900-00001' ) ), R::DEALER, self::ON, 'YY' );
		$this->assertSame( array(), $e );
	}

	public function test_destination_state(): void {
		$this->assertSame( 'ZZ', R::destination_state( R::DEALER, 'YY', 'Elsewhere, ZZ 99901', 'YY' ) );
		$this->assertSame( 'ZZ', R::destination_state( R::DEALER, 'YY', ', zz', 'YY' ) );
		$this->assertSame( 'YY', R::destination_state( R::DEALER, 'yy', 'no state here', 'XX' ), 'falls back to shipping state' );
		$this->assertSame( 'XX', R::destination_state( R::PICKUP, 'YY', '', 'XX' ) );
		$this->assertSame( 'YY', R::destination_state( 'door', 'yy', 'Elsewhere, ZZ', 'XX' ) );
	}
}
