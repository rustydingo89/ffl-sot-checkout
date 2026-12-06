<?php
/**
 * Public dealer search endpoint: GET /wp-json/ffl-sot/v1/dealers?zip=&radius=
 *
 * Returns ATF-listed public business data only. Rate limited per hashed IP.
 *
 * @package FflSotCheckout
 */

namespace FflSotCheckout\Dealers;

defined( 'ABSPATH' ) || exit;

/**
 * REST route.
 */
final class Rest {

	public const LIMIT  = 60;
	public const WINDOW = 600;

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes(): void {
		register_rest_route(
			'ffl-sot/v1',
			'/dealers',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'search' ),
				'args'                => array(
					'zip'    => array(
						'required'          => true,
						'type'              => 'string',
						'validate_callback' => static fn( $v ) => (bool) preg_match( '/^\d{5}$/', (string) $v ),
					),
					'radius' => array(
						'type'    => 'integer',
						'default' => 25,
						'enum'    => Repository::RADII,
					),
				),
			)
		);
	}

	private static function limited(): bool {
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key = 'ffl_sot_rl_' . substr( hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) ), 0, 20 );
		$n   = (int) get_transient( $key );
		if ( $n >= self::LIMIT ) {
			return true;
		}
		set_transient( $key, $n + 1, self::WINDOW );
		return false;
	}

	public static function search( \WP_REST_Request $req ) {
		if ( ! Repository::ready() ) {
			return new \WP_Error( 'ffl_sot_not_ready', __( 'The dealer list has not been imported yet.', 'ffl-sot-checkout' ), array( 'status' => 503 ) );
		}
		if ( self::limited() ) {
			return new \WP_Error( 'ffl_sot_rate_limited', __( 'Too many searches. Try again in a few minutes.', 'ffl-sot-checkout' ), array( 'status' => 429 ) );
		}
		$r = Repository::search( (string) $req['zip'], (int) $req['radius'] );
		if ( ! $r['ok'] ) {
			return new \WP_Error( 'ffl_sot_unknown_zip', __( 'We could not find that ZIP code.', 'ffl-sot-checkout' ), array( 'status' => 404 ) );
		}
		$res = rest_ensure_response(
			array(
				'radius'  => (int) $req['radius'],
				'month'   => Repository::list_month_label(),
				'results' => $r['results'],
			)
		);
		$res->header( 'Cache-Control', 'private, max-age=300' );
		return $res;
	}
}
