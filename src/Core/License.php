<?php
/**
 * FFL number helpers.
 *
 * ATF FFL numbers are 15 characters: region (1), district (2), county (3),
 * license type (2), expiration code (2), sequence (5). Shown as X-XX-XXX-XX-XX-XXXXX.
 *
 * @package FflSotCheckout
 */

namespace FflSotCheckout\Core;

defined( 'ABSPATH' ) || defined( 'FFL_SOT_TESTING' ) || exit;

/**
 * License number parsing and display.
 */
final class License {

	/** License types that may receive a firearm transfer. 03 (C&R) is excluded for modern firearms; 06 is ammo only. */
	public const TRANSFER_TYPES = array( '01', '02', '07', '08', '09', '10', '11' );

	public static function normalize( string $s ): string {
		return strtoupper( preg_replace( '/[^0-9A-Za-z]/', '', $s ) );
	}

	public static function format( string $key ): string {
		$k = self::normalize( $key );
		if ( strlen( $k ) !== 15 ) {
			return $k;
		}
		return substr( $k, 0, 1 ) . '-' . substr( $k, 1, 2 ) . '-' . substr( $k, 3, 3 ) . '-' . substr( $k, 6, 2 ) . '-' . substr( $k, 8, 2 ) . '-' . substr( $k, 10, 5 );
	}

	/** Full 15-character number, or the 8-character "first 3 + last 5" short form. */
	public static function is_plausible( string $s ): bool {
		$k = self::normalize( $s );
		return (bool) preg_match( '/^\d{3}\d{3}\d{2}[0-9A-Z]{2}\d{5}$/', $k ) || (bool) preg_match( '/^\d{8}$/', $k );
	}

	/** Region + district + sequence, the part that survives renewals. */
	public static function short_parts( string $s ): ?array {
		$k = self::normalize( $s );
		if ( strlen( $k ) === 15 ) {
			return array( substr( $k, 0, 1 ), substr( $k, 1, 2 ), substr( $k, 10, 5 ) );
		}
		if ( preg_match( '/^(\d)(\d{2})(\d{5})$/', $k, $m ) ) {
			return array( $m[1], $m[2], $m[3] );
		}
		return null;
	}

	/** License type (2 digits) from a full number. */
	public static function type( string $s ): string {
		$k = self::normalize( $s );
		return strlen( $k ) === 15 ? substr( $k, 6, 2 ) : '';
	}
}
