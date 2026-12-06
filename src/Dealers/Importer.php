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

defined( 'ABSPATH' ) || exit;

/**
 * Importer.
 */
final class Importer {

	public const FFL_COLUMNS = array( 'LIC_REGN', 'LIC_DIST', 'LIC_CNTY', 'LIC_TYPE', 'LIC_XPRDTE', 'LIC_SEQN', 'LICENSE_NAME', 'BUSINESS_NAME', 'PREMISE_STREET', 'PREMISE_CITY', 'PREMISE_STATE', 'PREMISE_ZIP_CODE', 'VOICE_PHONE' );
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
					'message' => sprintf( 'ZCTA file had only %d rows; kept the current centroids.', $z['rows'] ),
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
				'message' => sprintf( 'FFL list had only %1$d rows (minimum %2$d); kept the last good list.', $d['rows'], $min_rows ),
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
				'rows'        => $d['rows'],
				'zips'        => $zips,
				'geocoded'    => $geo,
				'imported_at' => time(),
			),
			false
		);
		return array(
			'ok'       => true,
			'message'  => sprintf( 'Imported %1$d dealers (%2$d geocoded) and %3$d ZIP centroids.', $d['rows'], $geo, $zips ),
			'rows'     => $d['rows'],
			'zips'     => $zips,
			'geocoded' => $geo,
		);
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
		$idx = array_flip( $head );
		foreach ( self::FFL_COLUMNS as $c ) {
			if ( ! isset( $idx[ $c ] ) ) {
				fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
				return array(
					'ok'      => false,
					'message' => 'FFL list is missing column ' . $c . '.',
				);
			}
		}
		self::drop( $table );
		$dealers_ddl = Repository::dealers_ddl( esc_sql( $table ) );
		$wpdb->query( $dealers_ddl ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows  = 0;
		$geo   = 0;
		$batch = array();
		$seen  = array();
		$r     = fgetcsv( $fh, 0, $del, '"', '\\' );
		while ( false !== $r ) {
			$g    = static fn( $c ) => trim( (string) ( $r[ $idx[ $c ] ] ?? '' ) );
			$regn = $g( 'LIC_REGN' );
			$dist = str_pad( $g( 'LIC_DIST' ), 2, '0', STR_PAD_LEFT );
			$cnty = str_pad( $g( 'LIC_CNTY' ), 3, '0', STR_PAD_LEFT );
			$type = str_pad( $g( 'LIC_TYPE' ), 2, '0', STR_PAD_LEFT );
			$xpr  = strtoupper( $g( 'LIC_XPRDTE' ) );
			$seqn = str_pad( $g( 'LIC_SEQN' ), 5, '0', STR_PAD_LEFT );
			$key  = strtoupper( $regn . $dist . $cnty . $type . $xpr . $seqn );
			if ( 15 !== strlen( $key ) || isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$zip          = preg_replace( '/\D/', '', $g( 'PREMISE_ZIP_CODE' ) );
			$zip5         = str_pad( substr( $zip, 0, 5 ), 5, '0', STR_PAD_LEFT );
			$pt           = $points[ $zip5 ] ?? null;
			$geo         += $pt ? 1 : 0;
			$values       = array(
				$key,
				$regn,
				$dist,
				$type,
				$xpr,
				$seqn,
				mb_substr( $g( 'LICENSE_NAME' ), 0, 191 ),
				mb_substr( $g( 'BUSINESS_NAME' ), 0, 191 ),
				mb_substr( $g( 'PREMISE_STREET' ), 0, 191 ),
				mb_substr( $g( 'PREMISE_CITY' ), 0, 100 ),
				strtoupper( substr( $g( 'PREMISE_STATE' ), 0, 2 ) ),
				substr( $zip, 0, 10 ),
				$zip5,
				substr( preg_replace( '/\D/', '', $g( 'VOICE_PHONE' ) ), 0, 20 ),
			);
			$batch[]      = $pt
				? $wpdb->prepare(
					'(%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%f,%f)',
					$values[0],
					$values[1],
					$values[2],
					$values[3],
					$values[4],
					$values[5],
					$values[6],
					$values[7],
					$values[8],
					$values[9],
					$values[10],
					$values[11],
					$values[12],
					$values[13],
					$pt[0],
					$pt[1]
				)
				: $wpdb->prepare(
					'(%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,NULL,NULL)',
					$values[0],
					$values[1],
					$values[2],
					$values[3],
					$values[4],
					$values[5],
					$values[6],
					$values[7],
					$values[8],
					$values[9],
					$values[10],
					$values[11],
					$values[12],
					$values[13]
				);
			if ( count( $batch ) >= self::BATCH ) {
				$rows += self::flush_dealers( $table, $batch );
				$batch = array();
			}
			$r = fgetcsv( $fh, 0, $del, '"', '\\' );
		}
		$rows += self::flush_dealers( $table, $batch );
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return array(
			'ok'       => true,
			'rows'     => $rows,
			'geocoded' => $geo,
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
		$r     = fgetcsv( $fh, 0, $del, '"', '\\' );
		while ( false !== $r ) {
			$zip = trim( (string) ( $r[ $idx['GEOID'] ] ?? '' ) );
			$lat = trim( (string) ( $r[ $idx['INTPTLAT'] ] ?? '' ) );
			$lng = trim( (string) ( $r[ $idx['INTPTLONG'] ] ?? '' ) );
			if ( ! preg_match( '/^\d{5}$/', $zip ) || ! is_numeric( $lat ) || ! is_numeric( $lng ) ) {
				continue;
			}
			$batch[ $zip ] = $wpdb->prepare( '(%s,%f,%f)', $zip, (float) $lat, (float) $lng );
			if ( count( $batch ) >= self::BATCH ) {
				$rows += self::flush_zips( $table, $batch );
				$batch = array();
			}
			$r = fgetcsv( $fh, 0, $del, '"', '\\' );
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
