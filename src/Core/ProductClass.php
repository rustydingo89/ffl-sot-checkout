<?php
/**
 * Product compliance classes and the rules that hang off them.
 *
 * Pure PHP (no WordPress calls) so it can be unit tested.
 *
 * @package FflSotCheckout
 */

namespace FflSotCheckout\Core;

defined( 'ABSPATH' ) || defined( 'FFL_SOT_TESTING' ) || exit;

/**
 * Product classes used by checkout, shipping, residency and restrictions.
 */
final class ProductClass {

	public const NONE          = '';
	public const HANDGUN       = 'handgun';
	public const LONG_GUN      = 'long_gun';
	public const OTHER_FIREARM = 'other_firearm';
	public const RECEIVER      = 'receiver';
	public const SUPPRESSOR    = 'suppressor';
	public const SBR           = 'sbr';
	public const SBS           = 'sbs';
	public const AOW           = 'aow';
	public const MACHINE_GUN   = 'machine_gun';
	public const DD            = 'destructive_device';
	public const NFA_OTHER     = 'nfa_other';
	public const MAGAZINE      = 'magazine';
	public const AMMO          = 'ammo';
	public const ACCESSORY     = 'accessory';

	/**
	 * All classes with an English label (translated by the WordPress layer).
	 *
	 * @return array<string,string>
	 */
	public static function labels(): array {
		return array(
			self::HANDGUN       => 'Handgun',
			self::LONG_GUN      => 'Long gun (rifle or shotgun)',
			self::OTHER_FIREARM => 'Other firearm (GCA "firearm", not a handgun or long gun)',
			self::RECEIVER      => 'Frame or receiver',
			self::SUPPRESSOR    => 'Suppressor (NFA)',
			self::SBR           => 'Short-barreled rifle (NFA)',
			self::SBS           => 'Short-barreled shotgun (NFA)',
			self::AOW           => 'Any other weapon (NFA)',
			self::MACHINE_GUN   => 'Machine gun (NFA)',
			self::DD            => 'Destructive device (NFA)',
			self::NFA_OTHER     => 'Other / unspecified NFA item',
			self::MAGAZINE      => 'Magazine',
			self::AMMO          => 'Ammunition',
			self::ACCESSORY     => 'Accessory / non-regulated',
		);
	}

	/** True when $class is a known class key (empty string is "unclassified"). */
	public static function is_valid( string $class ): bool {
		return self::NONE === $class || isset( self::labels()[ $class ] );
	}

	/** NFA classes. */
	public static function nfa(): array {
		return array( self::SUPPRESSOR, self::SBR, self::SBS, self::AOW, self::MACHINE_GUN, self::DD, self::NFA_OTHER );
	}

	/** Non-NFA classes that still transfer through an FFL. */
	public static function gca_firearms(): array {
		return array( self::HANDGUN, self::LONG_GUN, self::OTHER_FIREARM, self::RECEIVER );
	}

	public static function is_nfa( string $class ): bool {
		return in_array( $class, self::nfa(), true );
	}

	/** True when the item must go through an FFL (GCA firearm or NFA item). */
	public static function requires_ffl( string $class ): bool {
		return self::is_nfa( $class ) || in_array( $class, self::gca_firearms(), true );
	}

	/**
	 * Fee bucket used by the transfer shipping method.
	 *
	 * Handguns, receivers and "other firearms" ship like handguns (federal rules
	 * on carrier and residence treat them the same way); NFA items share one bucket.
	 */
	public static function fee_bucket( string $class ): string {
		if ( self::is_nfa( $class ) ) {
			return 'nfa';
		}
		if ( self::LONG_GUN === $class ) {
			return 'long_gun';
		}
		if ( in_array( $class, array( self::HANDGUN, self::OTHER_FIREARM, self::RECEIVER ), true ) ) {
			return 'handgun';
		}
		return '';
	}

	/**
	 * Resolve the effective class of a product from its flags.
	 *
	 * Order: explicit class, then category class, then the NFA / FFL flags.
	 * An item flagged "FFL required" with no class is treated as OTHER_FIREARM,
	 * which is pickup-restricted, never as a door-ship accessory.
	 *
	 * @param string $explicit     Class stored on the product.
	 * @param string $category     Class inherited from a product category.
	 * @param bool   $ffl_flag     "FFL required" flag.
	 * @param bool   $nfa_flag     "NFA item" flag.
	 */
	public static function resolve( string $explicit, string $category, bool $ffl_flag, bool $nfa_flag ): string {
		foreach ( array( $explicit, $category ) as $c ) {
			if ( '' !== $c && self::is_valid( $c ) ) {
				// The NFA flag wins over a non-NFA class: a mislabeled can must not ship to a door.
				if ( $nfa_flag && ! self::is_nfa( $c ) ) {
					return self::NFA_OTHER;
				}
				if ( $ffl_flag && ! self::requires_ffl( $c ) ) {
					return self::OTHER_FIREARM;
				}
				return $c;
			}
		}
		if ( $nfa_flag ) {
			return self::NFA_OTHER;
		}
		if ( $ffl_flag ) {
			return self::OTHER_FIREARM;
		}
		return self::NONE;
	}
}
