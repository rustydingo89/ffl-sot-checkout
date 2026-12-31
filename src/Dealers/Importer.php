<?php
/**
 * Import the ATF FFL list and Census ZCTA centroids.
 *
 * Both files are fetched by the site owner (see tools/), never bundled.
 * Rows load into `<table>_new`; the live table is replaced only when the
 * new copy has at least `min_rows` dealers, so a truncated or failed
 * download never wipes the last good list.
 *
 * @package FflSotCheckout
 */

namespace FflSotCheckout\Dealers;

use FflSotCheckout\Core\DealerRow;

defined( 'ABSPATH' ) || exit;

/**
 * Importer.
 */
final class Importer {

	public const FFL_COLUMNS = DealerRow::ATF_COLUMNS;
	private const BATCH      = 400;

	/**
	 * @param string      $ffl_path  ATF list (CSV or tab-delimited, with header row).
	 * @param string|null $zcta_path Census ZCTA gazetteer (tab-delimited). Null keeps current centroids.
	 * @param string      $month     MMYY of the list; guessed from the file name when empty.
	 * @param int         $min_rows  Minimum dealer rows required before swapping.
	 * @return array{ok:bool,message:string,rows?:int,zips?:int,geocoded?:int}
	 */
	public static function run( string $ffl_path, ?string $zcta_path, string $month = '', int $min_rows = 50000 ): array {
		global $wpdb;
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
		}
		Repository::install();
		$dt = esc_sql( Repository::dealers_table() );
		$zt = esc_sql( Repository::zips_table() );

		// 1) ZIP centroids.
		$zips = (int) ( Repository::state()['zips'] ?? 0 );
		if ( $zcta_path ) {
			$z = self::load_zcta( $zcta_path, $zt . '_new' );
			if ( ! $z['ok'] ) {
				return $z;
			}
			if ( $z['rows'] < min( 1000, $min_rows ) ) {
				self::drop( $zt . '_new' );
				return array(
					'ok'      => false,
					'message' => sprintf( 'ZCTA file had only %1$d rows (minimum %2$d); kept the current centroids. For a small demo file, set the minimum rows to 1 (WP-CLI: --min-rows=1).', $z['rows'], min( 1000, $min_rows ) ),
				);
			}
			self::swap( $zt . '_new', $zt );
			$zips = $z['rows'];
		}
		if ( $zips < 1 ) {
			return array(
				'ok'      => false,
				'message' => 'No ZIP centroids loaded yet. Pass a ZCTA gazetteer file.',
			);
		}

		// 2) Dealers, geocoded in PHP by ZIP centroid (portable; no UPDATE ... JOIN).
		$points = array();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		foreach ( (array) $wpdb->get_results( "SELECT zip5, lat, lng FROM {$zt}", ARRAY_N ) as $z ) {
			$points[ $z[0] ] = array( (float) $z[1], (float) $z[2] );
		}
		$d = self::load_ffl( $ffl_path, $dt . '_new', $points );
		unset( $points );
		if ( ! $d['ok'] ) {
			return $d;
		}
		if ( $d['rows'] < $min_rows ) {
			self::drop( $dt . '_new' );
			return array(
				'ok'      => false,
				'message' => sprintf( 'Dealer file had only %1$d valid rows (minimum %2$d); kept the last good list. For your own short dealer list, tick "This is my own short list" on the Dealer list tab (WP-CLI: --min-rows=1).', $d['rows'], $min_rows ),
			);
		}
		$geo = $d['geocoded'];
		self::swap( $dt . '_new', $dt );

		if ( '' === $month && preg_match( '/(\d{4})-ffl-list/i', basename( $ffl_path ), $m ) ) {
			$month = $m[1];
		}
		update_option(
			Repository::STATE_OPTION,
			array(
				'month'       => preg_match( '/^\d{4}$/', $month ) ? $month : '',
				'format'      => $d['format'],
				'rows'        => $d['rows'],
				'zips'        => $zips,
				'geocoded'    => $geo,
				'imported_at' => time(),
			),
			false
		);
		$result = array(
			'ok'       => true,
			'message'  => sprintf( 'Imported %1$d dealers (%2$d geocoded) and %3$d ZIP centroids.', $d['rows'], $geo, $zips ) . ( $d['skipped'] ? ' ' . sprintf( 1 === (int) $d['skipped'] ? 'Skipped %d row without a valid 15-character license number, state or ZIP.' : 'Skipped %d rows without a valid 15-character license number, state or ZIP.', $d['skipped'] ) : '' ),
			'rows'     => $d['rows'],
			'zips'     => $zips,
			'geocoded' => $geo,
		);
		/**
		 * Fires after a dealer list import finished and the new tables are live.
		 *
		 * @since 0.2.2
		 *
		 * @param array<string,mixed> $result Import result (ok, message, rows, zips, geocoded).
		 */
		do_action( 'ffl_sot_dealers_imported', $result );
		return $result;
	}

	private static function drop( string $table ): void {
		global $wpdb;
		$table = esc_sql( $table );
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	private static function exists( string $table ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * Replace $live with $new.
	 *
	 * MySQL/MariaDB: one atomic RENAME TABLE. Where that is not supported (for
	 * example the SQLite Database Integration), copy rows inside a transaction.
	 */
	private static function swap( string $staging, string $live ): void {
		global $wpdb;
		$staging = esc_sql( $staging );
		$live    = esc_sql( $live );
		$old     = esc_sql( $live . '_old' );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		self::drop( $old );
		$quiet = $wpdb->suppress_errors( true );
		$wpdb->query( "RENAME TABLE {$live} TO {$old}, {$staging} TO {$live}" );
		$wpdb->suppress_errors( $quiet );
		if ( ! self::exists( $staging ) && self::exists( $live ) ) {
			self::drop( $live . '_old' );
			return;
		}
		$wpdb->query( 'START TRANSACTION' );
		$wpdb->query( "DELETE FROM {$live}" );
		$wpdb->query( "INSERT INTO {$live} SELECT * FROM {$staging}" );
		$wpdb->query( 'COMMIT' );
		self::drop( $staging );
		// phpcs:enable
	}

	/** Open a file and detect the delimiter from its header line. */
	private static function open( string $path ): array {
		if ( ! is_readable( $path ) ) {
			return array( null, '', array() );
		}
		$fh   = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$line = (string) fgets( $fh );
		$line = preg_replace( '/^\xEF\xBB\xBF/', '', $line );
		$tabs = substr_count( $line, "\t" );
		$pipe = substr_count( $line, '|' );
		$com  = substr_count( $line, ',' );
		$del  = $tabs >= max( $pipe, $com ) && $tabs > 0 ? "\t" : ( $pipe > $com ? '|' : ',' );
		$head = array_map( static fn( $h ) => strtoupper( trim( (string) $h ) ), str_getcsv( rtrim( $line, "\r\n" ), $del, '"', '\\' ) );
		return array( $fh, $del, $head );
	}

	private static function load_ffl( string $path, string $table, array $points ): array {
		global $wpdb;
		[ $fh, $del, $head ] = self::open( $path );
		if ( ! $fh ) {
			return array(
				'ok'      => false,
				'message' => 'Cannot read the FFL list file.',
			);
		}
		$cols = DealerRow::columns( $head );
		if ( '' === $cols['format'] ) {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return array(
				'ok'      => false,
				'message' => 'The dealer file header is not recognized. Missing: ' . implode( ', ', $cols['missing'] ) . '. Use the ATF "complete list of FFLs" file, or a CSV with columns license, name, city, state, zip (street and phone optional).',
			);
		}
		self::drop( $table );
		$dealers_ddl = Repository::dealers_ddl( esc_sql( $table ) );
		$wpdb->query( $dealers_ddl ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows    = 0;
		$geo     = 0;
		$skipped = 0;
		$batch   = array();
		$seen    = array();
		// Every iteration reads the next line first, so a blank, invalid or
		// duplicate row can never stall the loop.
		while ( false !== ( $r = fgetcsv( $fh, 0, $del, '"', '\\' ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition, WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			$d = DealerRow::parse( (array) $r, $cols );
			if ( null === $d ) {
				$skipped += ( array( null ) === $r || array( '' ) === $r ) ? 0 : 1;
				continue;
			}
			if ( isset( $seen[ $d['key'] ] ) ) {
				continue;
			}
			$seen[ $d['key'] ] = true;
			$pt                = $points[ $d['zip5'] ] ?? null;
			$geo              += $pt ? 1 : 0;
			$values            = array( $d['key'], $d['regn'], $d['dist'], $d['type'], $d['expires'], $d['seqn'], $d['license_name'], $d['business_name'], $d['street'], $d['city'], $d['state'], $d['zip'], $d['zip5'], $d['phone'] );
			$batch[]           = $pt
				? $wpdb->prepare( '(%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%f,%f)', ...array_merge( $values, array( $pt[0], $pt[1] ) ) ) // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- 16 values spread from the array.
				: $wpdb->prepare( '(%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,NULL,NULL)', ...$values ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- 14 values spread from the array.
			if ( count( $batch ) >= self::BATCH ) {
				$rows += self::flush_dealers( $table, $batch );
				$batch = array();
			}
		}
		$rows += self::flush_dealers( $table, $batch );
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return array(
			'ok'       => true,
			'rows'     => $rows,
			'geocoded' => $geo,
			'skipped'  => $skipped,
			'format'   => $cols['format'],
			'message'  => '',
		);
	}

	private static function flush_dealers( string $table, array $batch ): int {
		global $wpdb;
		if ( ! $batch ) {
			return 0;
		}
		$table = esc_sql( $table );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $batch values come from $wpdb->prepare().
		$ok = $wpdb->query( "INSERT INTO {$table} (license_key,lic_regn,lic_dist,lic_type,expires,lic_seqn,license_name,business_name,premise_street,premise_city,premise_state,premise_zip,zip5,phone,lat,lng) VALUES " . implode( ',', $batch ) );
		return false === $ok ? 0 : count( $batch );
	}

	private static function load_zcta( string $path, string $table ): array {
		global $wpdb;
		[ $fh, $del, $head ] = self::open( $path );
		if ( ! $fh ) {
			return array(
				'ok'      => false,
				'message' => 'Cannot read the ZCTA file.',
			);
		}
		$idx = array_flip( $head );
		foreach ( array( 'GEOID', 'INTPTLAT', 'INTPTLONG' ) as $c ) {
			if ( ! isset( $idx[ $c ] ) ) {
				fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
				return array(
					'ok'      => false,
					'message' => 'ZCTA file is missing column ' . $c . '.',
				);
			}
		}
		self::drop( $table );
		$zips_ddl = Repository::zips_ddl( esc_sql( $table ) );
		$wpdb->query( $zips_ddl ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows  = 0;
		$batch = array();
		$seen  = array();
		while ( false !== ( $r = fgetcsv( $fh, 0, $del, '"', '\\' ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition, WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			$zip = trim( (string) ( $r[ $idx['GEOID'] ] ?? '' ) );
			$lat = trim( (string) ( $r[ $idx['INTPTLAT'] ] ?? '' ) );
			$lng = trim( (string) ( $r[ $idx['INTPTLONG'] ] ?? '' ) );
			if ( isset( $seen[ $zip ] ) || ! preg_match( '/^\d{5}$/', $zip ) || ! is_numeric( $lat ) || ! is_numeric( $lng ) ) {
				continue;
			}
			$seen[ $zip ]  = true;
			$batch[ $zip ] = $wpdb->prepare( '(%s,%f,%f)', $zip, (float) $lat, (float) $lng );
			if ( count( $batch ) >= self::BATCH ) {
				$rows += self::flush_zips( $table, $batch );
				$batch = array();
			}
		}
		$rows += self::flush_zips( $table, $batch );
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return array(
			'ok'      => true,
			'rows'    => $rows,
			'message' => '',
		);
	}

	private static function flush_zips( string $table, array $batch ): int {
		global $wpdb;
		if ( ! $batch ) {
			return 0;
		}
		$table = esc_sql( $table );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $batch values come from $wpdb->prepare().
		$ok = $wpdb->query( "INSERT INTO {$table} (zip5,lat,lng) VALUES " . implode( ',', $batch ) );
		return false === $ok ? 0 : count( $batch );
	}
}
