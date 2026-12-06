<?php
/**
 * EXAMPLE restriction rules.
 *
 * These exist only to show the rule format and to exercise the engine in tests
 * and the demo. They are NOT a statement of any law, they are NOT complete, and
 * they are NOT loaded automatically. A dealer must review every rule with
 * counsel before enabling it. The dealer is responsible for compliance.
 *
 * @package FflSotCheckout
 */

namespace FflSotCheckout\Core;

defined( 'ABSPATH' ) || defined( 'FFL_SOT_TESTING' ) || exit;

/**
 * Example table. Date-stamped so it is obvious when it was written.
 */
final class ExampleRules {

	public const WRITTEN_ON = '2026-12-05';

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function rules(): array {
		return array(
			array(
				'id'      => 'example-nfa-state-a',
				'label'   => 'EXAMPLE: no NFA items to/for residents of state "ZZ"',
				'classes' => ProductClass::nfa(),
				'states'  => array( 'ZZ' ),
				'scope'   => 'either',
				'message' => 'EXAMPLE RULE: we cannot sell this NFA item for delivery to, or to a resident of, this state.',
				'source'  => 'Example only. Replace "ZZ" with real states after review with counsel.',
			),
			array(
				'id'            => 'example-magazine-capacity',
				'label'         => 'EXAMPLE: magazines over 10 rounds to state "ZZ"',
				'classes'       => array( ProductClass::MAGAZINE ),
				'states'        => array( 'ZZ' ),
				'scope'         => 'destination',
				'capacity_over' => 10,
				'message'       => 'EXAMPLE RULE: magazines over 10 rounds cannot ship to this state.',
				'source'        => 'Example only. Capacity rules vary and have exemptions.',
			),
			array(
				'id'           => 'example-locality',
				'label'        => 'EXAMPLE: no firearms to ZIP prefix 999 in state "ZZ"',
				'classes'      => array( ProductClass::HANDGUN, ProductClass::LONG_GUN, ProductClass::OTHER_FIREARM ),
				'states'       => array( 'ZZ' ),
				'zip_prefixes' => array( '999' ),
				'scope'        => 'destination',
				'message'      => 'EXAMPLE RULE: we cannot ship firearms to this locality.',
				'source'       => 'Example only. Locality rules change; confirm current ordinances.',
			),
			array(
				'id'          => 'example-ammo-door',
				'label'       => 'EXAMPLE: no door-shipped ammunition to state "ZZ"',
				'classes'     => array( ProductClass::AMMO ),
				'states'      => array( 'ZZ' ),
				'scope'       => 'destination',
				'fulfillment' => array( 'door' ),
				'message'     => 'EXAMPLE RULE: ammunition cannot be shipped to a home address in this state.',
				'source'      => 'Example only.',
			),
		);
	}
}
