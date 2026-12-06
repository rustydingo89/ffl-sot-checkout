<?php
/**
 * Setup checklist and category-name class hints.
 *
 * Pure: the WordPress layer gathers the facts and renders the result.
 *
 * @package FflSotCheckout
 */

namespace FflSotCheckout\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Setup checks.
 */
final class SetupStatus {

	public const OK   = 'ok';
	public const TODO = 'todo';
	public const WARN = 'warn';
	public const INFO = 'info';

	/**
	 * Evaluate the store setup.
	 *
	 * Facts (all optional): home_state, pickup_enabled, fees (array), documents_email,
	 * own_license, flagged_products (int), virtual_ffl_products (int),
	 * shipping_enabled (bool), dealer_rows (int), restrictions_enabled (bool),
	 * rule_count (int), example_rules_active (bool), reviewed_on (Y-m-d),
	 * gateways (int), checkout ('block'|'classic'|'none').
	 *
	 * @param array $f Facts.
	 * @return array<string,array{status:string,code:string}> Check id => status and a message code.
	 */
	public static function checks( array $f ): array {
		$out  = array();
		$home = strtoupper( (string) ( $f['home_state'] ?? '' ) );
		$set  = static function ( string $id, string $status, string $code = '' ) use ( &$out ) {
			$out[ $id ] = array(
				'status' => $status,
				'code'   => '' !== $code ? $code : $id . '_' . $status,
			);
		};

		$set( 'home_state', preg_match( '/^[A-Z]{2}$/', $home ) ? self::OK : self::TODO );

		$lic = (string) ( $f['own_license'] ?? '' );
		if ( '' === trim( $lic ) ) {
			$set( 'own_license', self::INFO );
		} else {
			$set( 'own_license', License::is_plausible( $lic ) ? self::OK : self::WARN );
		}

		$email = (string) ( $f['documents_email'] ?? '' );
		$set( 'documents_email', '' !== $email && false !== strpos( $email, '@' ) ? self::OK : self::TODO );

		if ( empty( $f['pickup_enabled'] ) ) {
			$set( 'pickup', self::INFO, 'pickup_off' );
		} else {
			$set( 'pickup', preg_match( '/^[A-Z]{2}$/', $home ) ? self::OK : self::WARN, preg_match( '/^[A-Z]{2}$/', $home ) ? 'pickup_ok' : 'pickup_no_home' );
		}

		$fees = array_map( 'floatval', (array) ( $f['fees'] ?? array() ) );
		$set( 'fees', $fees && max( $fees ) > 0 ? self::OK : self::INFO, $fees && max( $fees ) > 0 ? 'fees_ok' : 'fees_zero' );

		$flagged = (int) ( $f['flagged_products'] ?? 0 );
		$set( 'products', $flagged > 0 ? self::OK : self::TODO );
		if ( (int) ( $f['virtual_ffl_products'] ?? 0 ) > 0 ) {
			$set( 'virtual', self::WARN );
		}
		if ( array_key_exists( 'shipping_enabled', $f ) && ! $f['shipping_enabled'] ) {
			$set( 'shipping', self::WARN );
		}

		$set( 'dealers', (int) ( $f['dealer_rows'] ?? 0 ) > 0 ? self::OK : self::INFO );

		if ( ! empty( $f['restrictions_enabled'] ) ) {
			if ( ! empty( $f['example_rules_active'] ) ) {
				$set( 'restrictions', self::WARN, 'restrictions_example' );
			} elseif ( (int) ( $f['rule_count'] ?? 0 ) < 1 ) {
				$set( 'restrictions', self::WARN, 'restrictions_empty' );
			} elseif ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $f['reviewed_on'] ?? '' ) ) ) {
				$set( 'restrictions', self::WARN, 'restrictions_unreviewed' );
			} else {
				$set( 'restrictions', self::OK );
			}
		} else {
			$set( 'restrictions', self::INFO, 'restrictions_off' );
		}

		if ( array_key_exists( 'gateways', $f ) ) {
			$set( 'gateways', (int) $f['gateways'] > 0 ? self::OK : self::TODO );
		}
		if ( isset( $f['checkout'] ) && 'none' === $f['checkout'] ) {
			$set( 'checkout', self::WARN, 'checkout_missing' );
		}
		return $out;
	}

	/** True when nothing is left to do (warnings and to-dos both count). */
	public static function complete( array $checks ): bool {
		foreach ( $checks as $c ) {
			if ( in_array( $c['status'], array( self::TODO, self::WARN ), true ) ) {
				return false;
			}
		}
		return true;
	}

	/** Counts by status. */
	public static function counts( array $checks ): array {
		$n = array(
			self::OK   => 0,
			self::TODO => 0,
			self::WARN => 0,
			self::INFO => 0,
		);
		foreach ( $checks as $c ) {
			++$n[ $c['status'] ];
		}
		return $n;
	}

	/**
	 * Suggest a class from a category name. Only a hint: the dealer confirms
	 * every category before it is saved.
	 */
	public static function guess_class( string $name ): string {
		$n     = strtolower( $name );
		$rules = array(
			ProductClass::ACCESSORY  => '/\b(accessor(?:y|ies)|optics?|scopes?|sights?|holsters?|gear|apparel|cases?|bags?|cleaning)\b/',
			ProductClass::SUPPRESSOR => '/\b(suppressors?|silencers?)\b/',
			ProductClass::SBR        => '/\b(sbrs?|short[\s\-]barrel(?:l?ed)?[\s\-]rifles?)\b/',
			ProductClass::SBS        => '/\b(sbs|short[\s\-]barrel(?:l?ed)?[\s\-]shotguns?)\b/',
			ProductClass::RECEIVER   => '/\b(receivers?|lowers?|frames?)\b/',
			ProductClass::MAGAZINE   => '/\b(magazines?|mags?)\b/',
			ProductClass::AMMO       => '/\b(ammo|ammunition|cartridges?|shotshells?)\b/',
			ProductClass::HANDGUN    => '/\b(handguns?|pistols?|revolvers?)\b/',
			ProductClass::LONG_GUN   => '/\b(rifles?|shotguns?|long[\s\-]?guns?|carbines?)\b/',
		);
		foreach ( $rules as $class => $re ) {
			if ( preg_match( $re, $n ) ) {
				return $class;
			}
		}
		return '';
	}
}
