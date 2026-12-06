<?php
/**
 * In-store pickup eligibility by state of residence.
 *
 * Conservative defaults (dealers may loosen only the long-gun rule in settings):
 *  - Handguns, receivers, "other firearms" and every NFA item: home-state residents only.
 *    Everyone else must ship to a dealer in their own state.
 *  - Long guns: home-state residents only unless the dealer enables
 *    out-of-state long-gun pickup, which then shows a buyer-responsibility notice.
 *  - No home state configured: no pickup for regulated items at all.
 *
 * @package FflSotCheckout
 */

namespace FflSotCheckout\Core;

defined( 'ABSPATH' ) || defined( 'FFL_SOT_TESTING' ) || exit;

/**
 * Pure pickup policy.
 */
final class PickupPolicy {

	public const OK              = 'ok';
	public const OK_WITH_NOTICE  = 'ok_notice';
	public const NO_HOME_STATE   = 'no_home_state';
	public const NO_RESIDENCE    = 'no_residence';
	public const NONRESIDENT     = 'nonresident';
	public const PICKUP_DISABLED = 'pickup_disabled';

	/**
	 * @param string   $home_state       Dealer's home state (two letters).
	 * @param string   $residence_state  Buyer's state of residence.
	 * @param string[] $classes          Classes in the cart.
	 * @param array    $opts             pickup_enabled (bool), allow_nonresident_long_gun (bool).
	 * @return array{allowed:bool,code:string}
	 */
	public static function evaluate( string $home_state, string $residence_state, array $classes, array $opts = array() ): array {
		$home      = strtoupper( trim( $home_state ) );
		$res       = strtoupper( trim( $residence_state ) );
		$regulated = array_values( array_filter( $classes, array( ProductClass::class, 'requires_ffl' ) ) );

		if ( ! $regulated ) {
			return self::r( true, self::OK );
		}
		if ( empty( $opts['pickup_enabled'] ) ) {
			return self::r( false, self::PICKUP_DISABLED );
		}
		if ( ! preg_match( '/^[A-Z]{2}$/', $home ) ) {
			return self::r( false, self::NO_HOME_STATE );
		}
		if ( ! preg_match( '/^[A-Z]{2}$/', $res ) ) {
			return self::r( false, self::NO_RESIDENCE );
		}
		if ( $res === $home ) {
			return self::r( true, self::OK );
		}
		foreach ( $regulated as $c ) {
			if ( ProductClass::LONG_GUN !== $c ) {
				return self::r( false, self::NONRESIDENT );
			}
		}
		return ! empty( $opts['allow_nonresident_long_gun'] )
			? self::r( true, self::OK_WITH_NOTICE )
			: self::r( false, self::NONRESIDENT );
	}

	/** True when the cart holds any class that only residents may pick up. */
	public static function is_restricted_class( string $class ): bool {
		return ProductClass::requires_ffl( $class ) && ProductClass::LONG_GUN !== $class;
	}

	private static function r( bool $allowed, string $code ): array {
		return array(
			'allowed' => $allowed,
			'code'    => $code,
		);
	}
}
