<?php
/**
 * Transfer fee logic.
 *
 * @package FflSotCheckout
 */

use FflSotCheckout\Core\FeeCalculator as F;
use FflSotCheckout\Core\ProductClass as C;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FeeCalculatorTest extends TestCase {

	private const FEES = array( 'pickup' => 10, 'handgun' => 25, 'long_gun' => 20, 'nfa' => 50 );

	public static function cases(): array {
		return array(
			'single handgun'            => array( array( C::HANDGUN ), 'highest_once', 25.0 ),
			'single rifle'              => array( array( C::LONG_GUN ), 'highest_once', 20.0 ),
			'receiver uses handgun fee' => array( array( C::RECEIVER ), 'highest_once', 25.0 ),
			'other firearm = handgun'   => array( array( C::OTHER_FIREARM ), 'highest_once', 25.0 ),
			'nfa'                       => array( array( C::SUPPRESSOR ), 'highest_once', 50.0 ),
			'mixed, highest once'       => array( array( C::LONG_GUN, C::HANDGUN, C::SBR ), 'highest_once', 50.0 ),
			'mixed, per item'           => array( array( C::LONG_GUN, C::HANDGUN, C::SBR ), 'per_item', 95.0 ),
			'quantity expanded'         => array( array( C::HANDGUN, C::HANDGUN ), 'per_item', 50.0 ),
			'accessories cost nothing'  => array( array( C::ACCESSORY, C::MAGAZINE, '' ), 'per_item', 0.0 ),
			'empty package'             => array( array(), 'highest_once', 0.0 ),
			'unknown mode = highest'    => array( array( C::HANDGUN, C::LONG_GUN ), 'bogus', 25.0 ),
		);
	}

	#[DataProvider( 'cases' )]
	public function test_dealer_fee( array $classes, string $mode, float $expected ): void {
		$q = F::quote( $classes, self::FEES, $mode );
		$this->assertSame( $expected, $q['dealer'] );
		$this->assertSame( 10.0, $q['pickup'] );
	}

	public function test_buckets_are_unique(): void {
		$q = F::quote( array( C::HANDGUN, C::RECEIVER, C::LONG_GUN ), self::FEES );
		$this->assertSame( array( 'handgun', 'long_gun' ), $q['buckets'] );
	}

	public function test_defaults_are_zero_when_unset(): void {
		$q = F::quote( array( C::HANDGUN, C::SUPPRESSOR ), array() );
		$this->assertSame( 0.0, $q['dealer'] );
		$this->assertSame( 0.0, $q['pickup'] );
	}

	public function test_money_clamps_and_rounds(): void {
		$this->assertSame( 0.0, F::money( -5 ) );
		$this->assertSame( 0.0, F::money( 'abc' ) );
		$this->assertSame( 12.35, F::money( '12.345' ) );
		$this->assertSame( 7.5, F::money( 7.5 ) );
		$q = F::quote( array( C::HANDGUN ), array( 'handgun' => -40, 'pickup' => '-1' ) );
		$this->assertSame( 0.0, $q['dealer'] );
		$this->assertSame( 0.0, $q['pickup'] );
	}
}
