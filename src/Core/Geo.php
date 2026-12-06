<?php
/**
 * Distance helpers (no external services).
 *
 * @package FflSotCheckout
 */

namespace FflSotCheckout\Core;

defined( 'ABSPATH' ) || defined( 'FFL_SOT_TESTING' ) || exit;

/**
 * Haversine distance and bounding boxes.
 */
final class Geo {

	public const EARTH_MILES = 3958.8;

	public static function miles( float $lat1, float $lng1, float $lat2, float $lng2 ): float {
		$dlat = deg2rad( $lat2 - $lat1 );
		$dlng = deg2rad( $lng2 - $lng1 );
		$a    = sin( $dlat / 2 ) ** 2 + cos( deg2rad( $lat1 ) ) * cos( deg2rad( $lat2 ) ) * sin( $dlng / 2 ) ** 2;
		return self::EARTH_MILES * 2 * asin( min( 1.0, sqrt( $a ) ) );
	}

	/**
	 * @return array{0:float,1:float,2:float,3:float} min lat, max lat, min lng, max lng.
	 */
	public static function box( float $lat, float $lng, float $radius ): array {
		// Slightly generous (68 mi/degree) so the box always contains the circle; PHP filters exactly.
		$dlat = $radius / 68.0;
		$dlng = $radius / max( 1.0, 68.0 * cos( deg2rad( $lat ) ) );
		return array( $lat - $dlat, $lat + $dlat, $lng - $dlng, $lng + $dlng );
	}
}
