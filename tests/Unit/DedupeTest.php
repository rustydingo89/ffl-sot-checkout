<?php
/**
 * Checkout message de-duplication.
 *
 * @package FflSotCheckout
 */

use FflSotCheckout\Core\CheckoutRules as R;
use PHPUnit\Framework\TestCase;

final class DedupeTest extends TestCase {

	public function test_duplicate_messages_are_dropped(): void {
		$out = R::dedupe(
			array(
				'residence'    => 'Select your state of residence.',
				'restricted_0' => 'EXAMPLE RULE: no.',
				'restricted_1' => 'EXAMPLE RULE: no.',
			)
		);
		$this->assertSame( array( 'residence', 'restricted_0' ), array_keys( $out ) );
	}

	public function test_restriction_already_on_screen_is_dropped(): void {
		$out = R::dedupe(
			array(
				'eligibility'  => 'Confirm the age and eligibility statement.',
				'restricted_0' => 'Demo 30-Round Magazine (FAKE): EXAMPLE RULE: magazines over 10 rounds can&#039;t ship.',
			),
			array( 'Demo 30-Round Magazine (FAKE): EXAMPLE RULE: magazines over 10 rounds can\'t ship.' )
		);
		$this->assertSame( array( 'eligibility' ), array_keys( $out ) );
	}

	public function test_non_restriction_errors_are_kept_even_if_shown(): void {
		$out = R::dedupe( array( 'residence' => 'Select your state of residence.' ), array( 'Select your state of residence.' ) );
		$this->assertSame( array( 'residence' ), array_keys( $out ) );
	}
}
