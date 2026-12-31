<?php
/**
 * Turning off the plugin's own checkout fields skips their required checks.
 *
 * @package FflSotCheckout
 */

use FflSotCheckout\Core\CheckoutRules as R;
use FflSotCheckout\Core\ProductClass as C;
use PHPUnit\Framework\TestCase;

final class FieldToggleTest extends TestCase {

	private const ON = array( 'pickup_enabled' => true, 'allow_nonresident_long_gun' => false );

	private static function cart(): array {
		return array( 'has_ffl' => true, 'has_nfa' => true, 'classes' => array( C::SUPPRESSOR ) );
	}

	private static function empty_fields(): array {
		return array(
			'residence_state' => '',
			'eligibility'     => false,
			'nfa_ack'         => false,
			'dealer_name'     => 'Demo Guns',
			'dealer_license'  => '9-99-999-01-9A-00001',
			'dealer_city'     => 'Demoville, YY 00101',
		);
	}

	public function test_defaults_still_require_all_three(): void {
		$e = R::validate( self::cart(), self::empty_fields(), R::DEALER, self::ON, 'YY' );
		$this->assertArrayHasKey( 'residence', $e );
		$this->assertArrayHasKey( 'eligibility', $e );
		$this->assertArrayHasKey( 'nfa_ack', $e );
	}

	public function test_each_field_can_be_skipped_alone(): void {
		$e = R::validate( self::cart(), self::empty_fields(), R::DEALER, self::ON, 'YY', array( 'residence_state' => true ) );
		$this->assertArrayNotHasKey( 'residence', $e );
		$this->assertArrayHasKey( 'eligibility', $e );
		$this->assertArrayHasKey( 'nfa_ack', $e );

		$e = R::validate( self::cart(), self::empty_fields(), R::DEALER, self::ON, 'YY', array( 'eligibility' => true ) );
		$this->assertArrayHasKey( 'residence', $e );
		$this->assertArrayNotHasKey( 'eligibility', $e );
		$this->assertArrayHasKey( 'nfa_ack', $e );

		$e = R::validate( self::cart(), self::empty_fields(), R::DEALER, self::ON, 'YY', array( 'nfa_ack' => true ) );
		$this->assertArrayHasKey( 'residence', $e );
		$this->assertArrayHasKey( 'eligibility', $e );
		$this->assertArrayNotHasKey( 'nfa_ack', $e );
	}

	public function test_all_three_skipped(): void {
		$e = R::validate( self::cart(), self::empty_fields(), R::DEALER, self::ON, 'YY', array( 'residence_state' => true, 'eligibility' => true, 'nfa_ack' => true ) );
		$this->assertSame( array(), $e );
	}

	public function test_skipped_residence_still_checks_pickup_when_a_state_is_known(): void {
		$f                    = self::empty_fields();
		$f['residence_state'] = 'ZZ';
		$e                    = R::validate( self::cart(), $f, R::PICKUP, self::ON, 'YY', array( 'residence_state' => true, 'eligibility' => true, 'nfa_ack' => true ) );
		$this->assertArrayHasKey( 'pickup', $e );
	}

	public function test_skipped_residence_without_state_does_not_block_pickup(): void {
		$e = R::validate( self::cart(), self::empty_fields(), R::PICKUP, self::ON, 'YY', array( 'residence_state' => true, 'eligibility' => true, 'nfa_ack' => true ) );
		$this->assertArrayNotHasKey( 'residence', $e );
		$this->assertArrayNotHasKey( 'pickup', $e );
	}

	public function test_skipping_does_not_relax_dealer_checks(): void {
		$f                = self::empty_fields();
		$f['dealer_name'] = '';
		$e                = R::validate( self::cart(), $f, R::DEALER, self::ON, 'YY', array( 'residence_state' => true, 'eligibility' => true, 'nfa_ack' => true ) );
		$this->assertArrayHasKey( 'dealer', $e );
	}
}
