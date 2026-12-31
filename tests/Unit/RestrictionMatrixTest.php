<?php
/**
 * Restriction matrix: scope x fulfillment x ZIP prefix x capacity x exemptions.
 *
 * @package FflSotCheckout
 */

use FflSotCheckout\Core\ExampleRules;
use FflSotCheckout\Core\ProductClass as C;
use FflSotCheckout\Core\RestrictionEngine as E;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RestrictionMatrixTest extends TestCase {

	private static function rules(): array {
		$n = E::normalize( ExampleRules::rules() );
		self::assertSame( array(), $n['errors'] );
		return $n['rules'];
	}

	private static function item( string $class, ?int $cap = null, array $exempt = array() ): array {
		return array( 'product_id' => 7, 'name' => 'Item', 'class' => $class, 'capacity' => $cap, 'exempt' => $exempt );
	}

	/**
	 * [class, capacity, dest state, dest zip, residence, fulfillment, expected rule ids]
	 */
	public static function matrix(): array {
		return array(
			// NFA rule, scope "either".
			'nfa to ZZ dealer'               => array( C::SUPPRESSOR, null, 'ZZ', '98001', 'YY', 'dealer', array( 'example-nfa-state-a' ) ),
			'nfa ZZ resident, YY dealer'     => array( C::SUPPRESSOR, null, 'YY', '00101', 'ZZ', 'dealer', array( 'example-nfa-state-a' ) ),
			'nfa ZZ resident, pickup'        => array( C::SBR, null, 'YY', '00101', 'ZZ', 'pickup', array( 'example-nfa-state-a' ) ),
			'nfa YY resident, YY dealer'     => array( C::SUPPRESSOR, null, 'YY', '00101', 'YY', 'dealer', array() ),
			'nfa_other also covered'         => array( C::NFA_OTHER, null, 'ZZ', '98001', '', 'dealer', array( 'example-nfa-state-a' ) ),
			'handgun not an nfa class'       => array( C::HANDGUN, null, 'ZZ', '98001', 'ZZ', 'dealer', array() ),
			// Capacity rule, destination only.
			'mag 30 to ZZ'                   => array( C::MAGAZINE, 30, 'ZZ', '98001', 'YY', 'door', array( 'example-magazine-capacity' ) ),
			'mag 10 to ZZ (not over)'        => array( C::MAGAZINE, 10, 'ZZ', '98001', 'YY', 'door', array() ),
			'mag unknown capacity'           => array( C::MAGAZINE, null, 'ZZ', '98001', 'YY', 'door', array() ),
			'mag 30 ZZ resident, YY ship'    => array( C::MAGAZINE, 30, 'YY', '00101', 'ZZ', 'door', array() ),
			// Locality rule: ZIP prefix in ZZ.
			'rifle to ZZ 999xx dealer'       => array( C::LONG_GUN, null, 'ZZ', '99901', 'YY', 'dealer', array( 'example-locality' ) ),
			'rifle to ZZ 980xx dealer'       => array( C::LONG_GUN, null, 'ZZ', '98001', 'YY', 'dealer', array() ),
			'rifle to ZZ unknown ZIP blocks' => array( C::LONG_GUN, null, 'ZZ', '', 'YY', 'dealer', array( 'example-locality' ) ),
			'zip rules ignore residence'     => array( C::HANDGUN, null, 'YY', '00101', 'ZZ', 'dealer', array() ),
			'999 prefix in other state'      => array( C::HANDGUN, null, 'YY', '99901', 'YY', 'dealer', array() ),
			// Fulfillment-limited rule.
			'ammo door to ZZ'                => array( C::AMMO, null, 'ZZ', '98001', 'YY', 'door', array( 'example-ammo-door' ) ),
			'ammo via dealer in ZZ'          => array( C::AMMO, null, 'ZZ', '98001', 'YY', 'dealer', array() ),
			'ammo pickup'                    => array( C::AMMO, null, 'YY', '00101', 'ZZ', 'pickup', array() ),
			// Unregulated.
			'accessory anywhere'             => array( C::ACCESSORY, null, 'ZZ', '99901', 'ZZ', 'door', array() ),
			'lowercase state normalized'     => array( C::SUPPRESSOR, null, 'zz', '98001', '', 'dealer', array( 'example-nfa-state-a' ) ),
		);
	}

	#[DataProvider( 'matrix' )]
	public function test_matrix( string $class, ?int $cap, string $dest, string $zip, string $res, string $ful, array $expected ): void {
		$r = E::evaluate(
			self::rules(),
			array( self::item( $class, $cap ) ),
			array( 'destination_state' => $dest, 'destination_zip' => $zip, 'residence_state' => $res, 'fulfillment' => $ful )
		);
		$this->assertSame( $expected, array_column( $r['violations'], 'rule_id' ) );
		$this->assertSame( (bool) $expected, $r['blocked'] );
		$this->assertCount( count( $expected ), $r['messages'] );
	}

	public function test_exemption_skips_rule(): void {
		$r = E::evaluate( self::rules(), array( self::item( C::MAGAZINE, 30, array( 'example-magazine-capacity' ) ) ), array( 'destination_state' => 'ZZ', 'fulfillment' => 'door' ) );
		$this->assertFalse( $r['blocked'] );
	}

	public function test_wildcard_and_residence_scope(): void {
		$rules = E::normalize(
			array(
				array( 'id' => 'any', 'classes' => array( '*' ), 'states' => array( 'XX' ), 'scope' => 'residence', 'message' => 'No.' ),
			)
		)['rules'];
		$ctx = array( 'destination_state' => 'XX', 'residence_state' => 'YY', 'fulfillment' => 'door' );
		$this->assertFalse( E::evaluate( $rules, array( self::item( C::ACCESSORY ) ), $ctx )['blocked'], 'residence scope ignores destination' );
		$ctx['residence_state'] = 'XX';
		$this->assertTrue( E::evaluate( $rules, array( self::item( C::ACCESSORY ), self::item( '' ) ), $ctx )['blocked'] );
	}

	public function test_multiple_items_and_dedup_messages(): void {
		$items = array( self::item( C::SUPPRESSOR ), self::item( C::SBS ) );
		$r     = E::evaluate( self::rules(), $items, array( 'destination_state' => 'ZZ', 'fulfillment' => 'dealer' ) );
		$this->assertCount( 2, $r['violations'] );
		$this->assertCount( 1, $r['messages'], 'same product name + message collapse to one line' );
	}

	public function test_empty_fulfillment_matches_limited_rules(): void {
		$r = E::evaluate( self::rules(), array( self::item( C::AMMO ) ), array( 'destination_state' => 'ZZ', 'fulfillment' => '' ) );
		$this->assertTrue( $r['blocked'], 'unknown fulfillment is treated conservatively' );
	}

	public static function bad_rules(): array {
		return array(
			'not array'      => array( 'nope', 'JSON array' ),
			'missing id'     => array( array( array( 'classes' => array( '*' ), 'states' => array( 'ZZ' ), 'message' => 'x' ) ), 'id is required' ),
			'bad class'      => array( array( array( 'id' => 'a', 'classes' => array( 'bazooka' ), 'states' => array( 'ZZ' ), 'message' => 'x' ) ), 'unknown class' ),
			'empty classes'  => array( array( array( 'id' => 'a', 'states' => array( 'ZZ' ), 'message' => 'x' ) ), 'classes is empty' ),
			'bad state'      => array( array( array( 'id' => 'a', 'classes' => array( '*' ), 'states' => array( 'ZZZ' ), 'message' => 'x' ) ), 'bad state' ),
			'no states'      => array( array( array( 'id' => 'a', 'classes' => array( '*' ), 'message' => 'x' ) ), 'states is empty' ),
			'bad zip'        => array( array( array( 'id' => 'a', 'classes' => array( '*' ), 'states' => array( 'ZZ' ), 'zip_prefixes' => array( '1234567' ), 'message' => 'x' ) ), 'ZIP' ),
			'bad scope'      => array( array( array( 'id' => 'a', 'classes' => array( '*' ), 'states' => array( 'ZZ' ), 'scope' => 'moon', 'message' => 'x' ) ), 'scope' ),
			'no message'     => array( array( array( 'id' => 'a', 'classes' => array( '*' ), 'states' => array( 'ZZ' ) ) ), 'message is required' ),
			'duplicate id'   => array( array( array( 'id' => 'a', 'classes' => array( '*' ), 'states' => array( 'ZZ' ), 'message' => 'x' ), array( 'id' => 'a', 'classes' => array( '*' ), 'states' => array( 'ZZ' ), 'message' => 'x' ) ), 'duplicate' ),
		);
	}

	#[DataProvider( 'bad_rules' )]
	public function test_normalize_rejects( $raw, string $needle ): void {
		$n = E::normalize( $raw );
		$this->assertNotEmpty( $n['errors'] );
		$this->assertStringContainsString( $needle, implode( ' ', $n['errors'] ) );
	}

	public function test_normalize_keeps_valid_rows_and_cleans_values(): void {
		$n = E::normalize(
			array(
				array( 'id' => ' Good-Rule ', 'classes' => array( 'handgun', 'handgun' ), 'states' => array( 'zz', 'ZZ' ), 'zip_prefixes' => array( '9-9' ), 'fulfillment' => array( 'door', 'teleport' ), 'capacity_over' => '-3', 'message' => ' Blocked ' ),
				array( 'id' => 'bad' ),
			)
		);
		$this->assertCount( 1, $n['rules'] );
		$r = $n['rules'][0];
		$this->assertSame( 'good-rule', $r['id'] );
		$this->assertSame( array( 'handgun' ), $r['classes'] );
		$this->assertSame( array( 'ZZ' ), $r['states'] );
		$this->assertSame( array( '99' ), $r['zip_prefixes'] );
		$this->assertSame( array( 'door' ), $r['fulfillment'] );
		$this->assertSame( 0, $r['capacity_over'] );
		$this->assertSame( 'Blocked', $r['message'] );
		$this->assertSame( 'destination', $r['scope'] );
	}

	public function test_example_rules_only_use_fake_state(): void {
		foreach ( ExampleRules::rules() as $r ) {
			$this->assertSame( array( 'ZZ' ), $r['states'], 'example rules must never name a real state' );
			$this->assertStringStartsWith( 'example-', $r['id'] );
			$this->assertStringContainsString( 'EXAMPLE', $r['message'] );
		}
	}

	public function test_action_defaults_to_block_and_hold_is_kept(): void {
		$base = array( 'id' => 'fake-yy-hold', 'classes' => array( 'magazine' ), 'states' => array( 'YY' ), 'message' => 'EXAMPLE. Not legal advice.' );
		$n = E::normalize( array( $base ) );
		$this->assertSame( 'block', $n['rules'][0]['action'] );
		$this->assertNull( $n['rules'][0]['min_age'] );
		$base['action'] = 'hold';
		$base['min_age'] = 21;
		$n = E::normalize( array( $base ) );
		$this->assertSame( 'hold', $n['rules'][0]['action'] );
		$this->assertSame( 21, $n['rules'][0]['min_age'] );
		$base['action'] = 'drop';
		$n = E::normalize( array( $base ) );
		$this->assertSame( 'block', $n['rules'][0]['action'] );
	}
}
