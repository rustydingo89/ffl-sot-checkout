<?php
/**
 * WP-CLI: wp ffl-sot import|status
 *
 * @package FflSotCheckout
 */

namespace FflSotCheckout\Dealers;

defined( 'ABSPATH' ) || exit;

/**
 * Manage the FFL dealer list.
 */
final class Cli {

	/**
	 * Import the ATF FFL list (and optionally Census ZCTA centroids).
	 *
	 * ## OPTIONS
	 *
	 * --ffl=<path>
	 * : ATF "complete list of FFLs" file (CSV or tab-delimited).
	 *
	 * [--zcta=<path>]
	 * : Census ZCTA gazetteer file. Needed on the first import.
	 *
	 * [--month=<MMYY>]
	 * : List month. Guessed from a MMYY-ffl-list file name when omitted.
	 *
	 * [--min-rows=<n>]
	 * : Keep the current list unless the new one has at least this many dealers. Default: the plugin setting.
	 *
	 * ## EXAMPLES
	 *
	 *     wp ffl-sot import --ffl=/data/1226-ffl-list.csv --zcta=/data/2024_Gaz_zcta_national.txt
	 *
	 * @param array $args  Positional.
	 * @param array $assoc Assoc.
	 */
	public function import( $args, $assoc ): void {
		$min = isset( $assoc['min-rows'] ) ? (int) $assoc['min-rows'] : (int) \FflSotCheckout\Settings::get( 'dealer_min_rows' );
		$r   = Importer::run( (string) ( $assoc['ffl'] ?? '' ), isset( $assoc['zcta'] ) ? (string) $assoc['zcta'] : null, (string) ( $assoc['month'] ?? '' ), max( 1, $min ) );
		if ( $r['ok'] ) {
			\WP_CLI::success( $r['message'] );
		} else {
			\WP_CLI::error( $r['message'] );
		}
	}

	/**
	 * Show the imported list's month and row counts.
	 */
	public function status(): void {
		$s = Repository::state();
		if ( ! $s ) {
			\WP_CLI::log( 'No dealer list imported.' );
			return;
		}
		\WP_CLI::log( sprintf( 'Month: %s | dealers: %d | geocoded: %d | ZIPs: %d | imported: %s', ! empty( $s['month'] ) ? $s['month'] : ( 'simple' === ( $s['format'] ?? '' ) ? 'custom list' : '?' ), $s['rows'] ?? 0, $s['geocoded'] ?? 0, $s['zips'] ?? 0, isset( $s['imported_at'] ) ? wp_date( 'Y-m-d H:i', (int) $s['imported_at'] ) : '?' ) );
	}
}
