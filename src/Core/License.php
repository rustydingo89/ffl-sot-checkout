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

defined( 'ABSPATH' ) || exit;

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

	/** Expiration month letters: A–M, skipping I (A = January … M = December). */
	private const MONTHS = 'ABCDEFGHJKLM';

	/**
	 * Decode the expiration code (characters 9–10) of a full license number.
	 *
	 * The digit is the last digit of the expiration year and the letter is the
	 * month. A license expires on the first day of that month. Licenses run for
	 * three years, so the year is resolved inside the window
	 * [current year - 6, current year + 3].
	 *
	 * @param string   $s   License number in any format.
	 * @param int|null $now Unix time used as "today" (tests).
	 * @return array{year:int,month:int,expired:bool,days_left:int}|null Null when the number or code is not decodable.
	 */
	public static function expiry( string $s, ?int $now = null ): ?array {
		$k = self::normalize( $s );
		if ( 15 !== strlen( $k ) || ! preg_match( '/^\d{8}(\d)([A-Z])\d{5}$/', $k, $m ) ) {
			return null;
		}
		$month = strpos( self::MONTHS, $m[2] );
		if ( false === $month ) {
			return null;
		}
		$now   = $now ?? time();
		$cur   = (int) gmdate( 'Y', $now );
		$digit = (int) $m[1];
		$year  = $cur - 6;
		while ( $year % 10 !== $digit ) {
			++$year;
		}
		++$month;
		$expires = gmmktime( 0, 0, 0, $month, 1, $year );
		return array(
			'year'      => $year,
			'month'     => $month,
			'expired'   => $now >= $expires,
			'days_left' => (int) floor( ( $expires - $now ) / 86400 ),
		);
	}
}
