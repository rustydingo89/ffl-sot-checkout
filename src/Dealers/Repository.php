<?php
/**
 * Dealer + ZIP centroid tables and lookups.
 *
 * SQL is kept portable (MySQL/MariaDB and the SQLite Database Integration):
 * a bounding box narrows rows in SQL, distance is computed in PHP.
 *
 * @package FflSotCheckout
 */

namespace FflSotCheckout\Dealers;

use FflSotCheckout\Core\Geo;
use FflSotCheckout\Core\License;
use FflSotCheckout\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Dealer repository.
 */
final class Repository {

	public const DB_VERSION   = '1';
	public const VER_OPTION   = 'ffl_sot_db_version';
	public const STATE_OPTION = 'ffl_sot_dealer_list';
	public const RADII        = array( 10, 25, 50, 100 );
	public const MAX_RESULTS  = 40;

	public static function dealers_table(): string {
		global $wpdb;
		return esc_sql( $wpdb->prefix . 'ffl_sot_dealers' );
	}

	public static function zips_table(): string {
		global $wpdb;
		return esc_sql( $wpdb->prefix . 'ffl_sot_zips' );
	}

	public static function dealers_ddl( string $table ): string {
		global $wpdb;
		$table = esc_sql( $table );
		$c     = $wpdb->get_charset_collate();
		return "CREATE TABLE IF NOT EXISTS {$table} (
			license_key varchar(15) NOT NULL,
			lic_regn char(1) NOT NULL DEFAULT '',
			lic_dist char(2) NOT NULL DEFAULT '',
			lic_type char(2) NOT NULL DEFAULT '',
			lic_seqn char(5) NOT NULL DEFAULT '',
			expires char(2) NOT NULL DEFAULT '',
			license_name varchar(191) NOT NULL DEFAULT '',
			business_name varchar(191) NOT NULL DEFAULT '',
			premise_street varchar(191) NOT NULL DEFAULT '',
			premise_city varchar(100) NOT NULL DEFAULT '',
			premise_state char(2) NOT NULL DEFAULT '',
			premise_zip varchar(10) NOT NULL DEFAULT '',
			zip5 char(5) NOT NULL DEFAULT '',
			phone varchar(20) NOT NULL DEFAULT '',
			lat double DEFAULT NULL,
			lng double DEFAULT NULL,
			PRIMARY KEY  (license_key),
			KEY zip5 (zip5),
			KEY lat (lat),
			KEY short_key (lic_regn,lic_dist,lic_seqn)
		) {$c}";
	}

	public static function zips_ddl( string $table ): string {
		global $wpdb;
		$table = esc_sql( $table );
		$c     = $wpdb->get_charset_collate();
		return "CREATE TABLE IF NOT EXISTS {$table} (
			zip5 char(5) NOT NULL,
			lat double NOT NULL,
			lng double NOT NULL,
			PRIMARY KEY  (zip5)
		) {$c}";
	}

	public static function install(): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
		$dealers_ddl = self::dealers_ddl( self::dealers_table() );
		$zips_ddl    = self::zips_ddl( self::zips_table() );
		$wpdb->query( $dealers_ddl ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- DDL uses esc_sql() table names.
		$wpdb->query( $zips_ddl ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- DDL uses esc_sql() table names.
		// phpcs:enable
		update_option( self::VER_OPTION, self::DB_VERSION, false );
	}

	public static function maybe_upgrade(): void {
		if ( self::DB_VERSION !== get_option( self::VER_OPTION ) ) {
			self::install();
		}
	}

	/** Import state: month, rows, zips, imported_at. */
	public static function state(): array {
		$s = get_option( self::STATE_OPTION, array() );
		return is_array( $s ) ? $s : array();
	}

	public static function ready(): bool {
		$s = self::state();
		return ! empty( $s['rows'] ) && ! empty( $s['zips'] );
	}

	public static function list_month(): string {
		return (string) ( self::state()['month'] ?? '' );
	}

	/** "MMYY" => "Month YYYY" for display. */
	public static function list_month_label(): string {
		$m = self::list_month();
		if ( ! preg_match( '/^(\d{2})(\d{2})$/', $m, $x ) || (int) $x[1] < 1 || (int) $x[1] > 12 ) {
			return '';
		}
		return date_i18n( 'F Y', gmmktime( 12, 0, 0, (int) $x[1], 1, 2000 + (int) $x[2] ) );
	}

	/** @return array{0:float,1:float}|null */
	public static function zip_point( string $zip ): ?array {
		global $wpdb;
		$zip = substr( preg_replace( '/\D/', '', $zip ), 0, 5 );
		if ( 5 !== strlen( $zip ) ) {
			return null;
		}
		$t = esc_sql( self::zips_table() );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT lat, lng FROM {$t} WHERE zip5 = %s", $zip ), ARRAY_A );
		return $row ? array( (float) $row['lat'], (float) $row['lng'] ) : null;
	}

	/** Public fields for a dealer row (no internal columns). */
	public static function present( array $r, ?float $miles = null ): array {
		$out = array(
			'license'  => License::format( (string) $r['license_key'] ),
			'type'     => (string) $r['lic_type'],
			'name'     => '' !== trim( (string) $r['business_name'] ) ? (string) $r['business_name'] : (string) $r['license_name'],
			'licensee' => (string) $r['license_name'],
			'street'   => (string) $r['premise_street'],
			'city'     => (string) $r['premise_city'],
			'state'    => (string) $r['premise_state'],
			'zip'      => (string) $r['zip5'],
			'phone'    => (string) $r['phone'],
		);
		if ( null !== $miles ) {
			$out['miles'] = round( $miles, 1 );
		}
		return $out;
	}

	/**
	 * Dealers within $radius miles of a ZIP centroid, closest first.
	 *
	 * @return array{ok:bool,error?:string,results:array}
	 */
	public static function search( string $zip, int $radius ): array {
		global $wpdb;
		if ( ! in_array( $radius, self::RADII, true ) ) {
			$radius = 25;
		}
		$pt = self::zip_point( $zip );
		if ( ! $pt ) {
			return array(
				'ok'      => false,
				'error'   => 'unknown_zip',
				'results' => array(),
			);
		}
		$b     = Geo::box( $pt[0], $pt[1], (float) $radius );
		$t     = esc_sql( self::dealers_table() );
		$types = \FflSotCheckout\Core\License::TRANSFER_TYPES;
		$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$t} WHERE lat BETWEEN %f AND %f AND lng BETWEEN %f AND %f AND lic_type IN ({$in}) LIMIT 2000",
				array_merge( array( $b[0], $b[1], $b[2], $b[3] ), $types )
			),
			ARRAY_A
		);
		// phpcs:enable
		$own = License::normalize( (string) Settings::get( 'own_license' ) );
		$out = array();
		foreach ( (array) $rows as $r ) {
			if ( '' !== $own && $own === $r['license_key'] ) {
				continue;
			}
			$d = Geo::miles( $pt[0], $pt[1], (float) $r['lat'], (float) $r['lng'] );
			if ( $d <= $radius ) {
				$out[] = self::present( $r, $d );
			}
		}
		usort( $out, static fn( $a, $b ) => $a['miles'] <=> $b['miles'] );
		return array(
			'ok'      => true,
			'results' => array_slice( $out, 0, self::MAX_RESULTS ),
		);
	}

	/**
	 * Exact (15-char) or short (first 3 + last 5) license lookup.
	 *
	 * @return array|null Presented dealer, or null if not found / ambiguous.
	 */
	public static function find_by_license( string $license ): ?array {
		global $wpdb;
		$key = License::normalize( $license );
		if ( '' === $key || ! self::ready() ) {
			return null;
		}
		$t = esc_sql( self::dealers_table() );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		if ( 15 === strlen( $key ) ) {
			$r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE license_key = %s", $key ), ARRAY_A );
			return $r ? self::present_with_state( $r ) : null;
		}
		$p = License::short_parts( $key );
		if ( ! $p ) {
			return null;
		}
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE lic_regn = %s AND lic_dist = %s AND lic_seqn = %s LIMIT 2", $p[0], $p[1], $p[2] ), ARRAY_A );
		// phpcs:enable
		return ( is_array( $rows ) && 1 === count( $rows ) ) ? self::present_with_state( $rows[0] ) : null;
	}

	private static function present_with_state( array $r ): array {
		$p                  = self::present( $r );
		$p['premise_state'] = $p['state'];
		$p['premise_zip']   = $p['zip'];
		return $p;
	}

	public static function drop_tables(): void {
		global $wpdb;
		foreach ( array( self::dealers_table(), self::zips_table() ) as $t ) {
			foreach ( array( $t, $t . '_new', $t . '_old' ) as $x ) {
				$x = esc_sql( $x );
				$wpdb->query( "DROP TABLE IF EXISTS {$x}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			}
		}
	}
}
