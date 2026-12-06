<?php
/**
 * Dealer list rows: header detection and row parsing for the importer.
 *
 * Two formats are accepted:
 *  - the ATF "complete list of FFLs" (LIC_REGN, LIC_DIST, … VOICE_PHONE), and
 *  - a simple CSV a dealer can build in a spreadsheet, with a full license
 *    number column plus name, city, state, ZIP and (optionally) street and phone.
 *
 * @package FflSotCheckout
 */

namespace FflSotCheckout\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Pure parsing helpers (no WordPress).
 */
final class DealerRow {

	public const FORMAT_ATF    = 'atf';
	public const FORMAT_SIMPLE = 'simple';

	public const ATF_COLUMNS = array( 'LIC_REGN', 'LIC_DIST', 'LIC_CNTY', 'LIC_TYPE', 'LIC_XPRDTE', 'LIC_SEQN', 'LICENSE_NAME', 'BUSINESS_NAME', 'PREMISE_STREET', 'PREMISE_CITY', 'PREMISE_STATE', 'PREMISE_ZIP_CODE', 'VOICE_PHONE' );

	/** Simple-format field => accepted header names (normalized). */
	public const SIMPLE_ALIASES = array(
		'license'       => array( 'LICENSE', 'LICENSE_NUMBER', 'LICENSE_NO', 'FFL', 'FFL_NUMBER', 'FFL_NO', 'FFL_LICENSE', 'LIC_NUMBER' ),
		'business_name' => array( 'BUSINESS_NAME', 'NAME', 'DEALER', 'DEALER_NAME', 'TRADE_NAME', 'COMPANY' ),
		'license_name'  => array( 'LICENSE_NAME', 'LEGAL_NAME', 'LICENSEE' ),
		'street'        => array( 'STREET', 'ADDRESS', 'ADDRESS_1', 'ADDRESS1', 'PREMISE_STREET' ),
		'city'          => array( 'CITY', 'PREMISE_CITY', 'TOWN' ),
		'state'         => array( 'STATE', 'ST', 'PREMISE_STATE' ),
		'zip'           => array( 'ZIP', 'ZIP_CODE', 'ZIPCODE', 'POSTCODE', 'POSTAL_CODE', 'PREMISE_ZIP_CODE' ),
		'phone'         => array( 'PHONE', 'VOICE_PHONE', 'TELEPHONE', 'PHONE_NUMBER' ),
	);

	/** Normalize a header cell: upper case, BOM and quotes stripped, spaces/dashes to underscores. */
	public static function header( string $h ): string {
		$h = preg_replace( '/^\xEF\xBB\xBF/', '', $h );
		$h = strtoupper( trim( (string) $h, " \t\n\r\0\x0B\"'" ) );
		return (string) preg_replace( '/[\s\-\.]+/', '_', $h );
	}

	/**
	 * Detect the format from a header row.
	 *
	 * @param string[] $head Raw header cells.
	 * @return array{format:string,map:array<string,int>,missing:string[]} Format is '' when the header is not usable.
	 */
	public static function columns( array $head ): array {
		$idx = array();
		foreach ( array_values( $head ) as $i => $h ) {
			$n = self::header( (string) $h );
			if ( '' !== $n && ! isset( $idx[ $n ] ) ) {
				$idx[ $n ] = $i;
			}
		}
		$missing = array_values( array_diff( self::ATF_COLUMNS, array_keys( $idx ) ) );
		if ( ! $missing ) {
			$map = array();
			foreach ( self::ATF_COLUMNS as $c ) {
				$map[ $c ] = $idx[ $c ];
			}
			return array(
				'format'  => self::FORMAT_ATF,
				'map'     => $map,
				'missing' => array(),
			);
		}
		$map = array();
		foreach ( self::SIMPLE_ALIASES as $field => $names ) {
			foreach ( $names as $n ) {
				if ( isset( $idx[ $n ] ) ) {
					$map[ $field ] = $idx[ $n ];
					break;
				}
			}
		}
		$need = array();
		foreach ( array( 'license', 'city', 'state', 'zip' ) as $f ) {
			if ( ! isset( $map[ $f ] ) ) {
				$need[] = $f;
			}
		}
		if ( ! isset( $map['business_name'] ) && ! isset( $map['license_name'] ) ) {
			$need[] = 'name';
		}
		// A header that looks like a partial ATF file reports the ATF columns.
		$atf_like = count( $missing ) < count( self::ATF_COLUMNS ) && isset( $idx['LIC_REGN'] );
		if ( $need ) {
			return array(
				'format'  => '',
				'map'     => array(),
				'missing' => $atf_like ? $missing : $need,
			);
		}
		return array(
			'format'  => self::FORMAT_SIMPLE,
			'map'     => $map,
			'missing' => array(),
		);
	}

	/**
	 * Parse one data row into a dealer record.
	 *
	 * @param array $row  Cells from fgetcsv (a blank line is [null]).
	 * @param array $cols Output of columns().
	 * @return array{key:string,regn:string,dist:string,type:string,expires:string,seqn:string,license_name:string,business_name:string,street:string,city:string,state:string,zip:string,zip5:string,phone:string}|null
	 */
	public static function parse( array $row, array $cols ): ?array {
		$map = $cols['map'] ?? array();
		$g   = static fn( $c ) => isset( $map[ $c ] ) ? trim( (string) ( $row[ $map[ $c ] ] ?? '' ) ) : '';
		if ( self::FORMAT_ATF === ( $cols['format'] ?? '' ) ) {
			$key = strtoupper(
				$g( 'LIC_REGN' )
				. str_pad( $g( 'LIC_DIST' ), 2, '0', STR_PAD_LEFT )
				. str_pad( $g( 'LIC_CNTY' ), 3, '0', STR_PAD_LEFT )
				. str_pad( $g( 'LIC_TYPE' ), 2, '0', STR_PAD_LEFT )
				. $g( 'LIC_XPRDTE' )
				. str_pad( $g( 'LIC_SEQN' ), 5, '0', STR_PAD_LEFT )
			);
			$f   = array(
				'license_name'  => $g( 'LICENSE_NAME' ),
				'business_name' => $g( 'BUSINESS_NAME' ),
				'street'        => $g( 'PREMISE_STREET' ),
				'city'          => $g( 'PREMISE_CITY' ),
				'state'         => $g( 'PREMISE_STATE' ),
				'zip'           => $g( 'PREMISE_ZIP_CODE' ),
				'phone'         => $g( 'VOICE_PHONE' ),
			);
		} elseif ( self::FORMAT_SIMPLE === ( $cols['format'] ?? '' ) ) {
			$key = License::normalize( $g( 'license' ) );
			$f   = array(
				'license_name'  => $g( 'license_name' ),
				'business_name' => $g( 'business_name' ),
				'street'        => $g( 'street' ),
				'city'          => $g( 'city' ),
				'state'         => $g( 'state' ),
				'zip'           => $g( 'zip' ),
				'phone'         => $g( 'phone' ),
			);
		} else {
			return null;
		}
		if ( ! preg_match( '/^\d{8}[0-9A-Z]{2}\d{5}$/', $key ) ) {
			return null;
		}
		$zip   = (string) preg_replace( '/\D/', '', $f['zip'] );
		$state = strtoupper( substr( $f['state'], 0, 2 ) );
		if ( self::FORMAT_SIMPLE === $cols['format'] && ( '' === $zip || ! preg_match( '/^[A-Z]{2}$/', $state ) ) ) {
			return null;
		}
		$name = '' !== $f['business_name'] ? $f['business_name'] : $f['license_name'];
		return array(
			'key'           => $key,
			'regn'          => substr( $key, 0, 1 ),
			'dist'          => substr( $key, 1, 2 ),
			'type'          => substr( $key, 6, 2 ),
			'expires'       => substr( $key, 8, 2 ),
			'seqn'          => substr( $key, 10, 5 ),
			'license_name'  => self::cut( '' !== $f['license_name'] ? $f['license_name'] : $name, 191 ),
			'business_name' => self::cut( $name, 191 ),
			'street'        => self::cut( $f['street'], 191 ),
			'city'          => self::cut( $f['city'], 100 ),
			'state'         => $state,
			'zip'           => substr( $zip, 0, 10 ),
			'zip5'          => str_pad( substr( $zip, 0, 5 ), 5, '0', STR_PAD_LEFT ),
			'phone'         => substr( (string) preg_replace( '/\D/', '', $f['phone'] ), 0, 20 ),
		);
	}

	private static function cut( string $s, int $n ): string {
		return function_exists( 'mb_substr' ) ? mb_substr( $s, 0, $n ) : substr( $s, 0, $n );
	}
}
