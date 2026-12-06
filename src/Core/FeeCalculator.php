<?php
/**
 * Transfer shipping fee logic.
 *
 * @package FflSotCheckout
 */

namespace FflSotCheckout\Core;

defined( 'ABSPATH' ) || defined( 'FFL_SOT_TESTING' ) || exit;

/**
 * Computes the pickup and ship-to-dealer charge for a package of FFL items.
 */
final class FeeCalculator {

	public const MODE_HIGHEST_ONCE = 'highest_once';
	public const MODE_PER_ITEM     = 'per_item';

	/**
	 * @param string[]             $classes  One entry per unit in the package (quantity expanded).
	 * @param array<string,float>  $fees     Keys: handgun, long_gun, nfa, pickup.
	 * @param string               $mode     highest_once | per_item.
	 * @return array{pickup:float,dealer:float,buckets:string[]}
	 */
	public static function quote( array $classes, array $fees, string $mode = self::MODE_HIGHEST_ONCE ): array {
		$buckets = array();
		foreach ( $classes as $c ) {
			$b = ProductClass::fee_bucket( (string) $c );
			if ( '' !== $b ) {
				$buckets[] = $b;
			}
		}
		$amounts = array_map(
			static fn( $b ) => self::money( $fees[ $b ] ?? 0 ),
			$buckets
		);
		if ( ! $amounts ) {
			$dealer = 0.0;
		} elseif ( self::MODE_PER_ITEM === $mode ) {
			$dealer = array_sum( $amounts );
		} else {
			$dealer = max( $amounts );
		}
		return array(
			'pickup'  => self::money( $fees['pickup'] ?? 0 ),
			'dealer'  => round( (float) $dealer, 2 ),
			'buckets' => array_values( array_unique( $buckets ) ),
		);
	}

	/** Non-negative money value rounded to cents. */
	public static function money( $v ): float {
		$f = is_numeric( $v ) ? (float) $v : 0.0;
		return $f > 0 ? round( $f, 2 ) : 0.0;
	}
}
