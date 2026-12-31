<?php
/**
 * Grok client for the optional admin tools.
 *
 * On WordPress 7.0+ requests go through the WordPress AI Client
 * (wp_ai_client_prompt(), see AiClient\AiBridge). On WordPress 6.5-6.9,
 * which have no AI Client, the same request is sent to the xAI Responses
 * API directly.
 *
 * Off by default. Uses the site owner's own API key (stored as a
 * non-autoloaded option, never in code). Only admin-triggered requests are
 * made, never at checkout, and no customer data is sent.
 *
 * @package FflSotCheckout
 */

namespace FflSotCheckout\Grok;

use FflSotCheckout\Core\GrokParser;
use FflSotCheckout\Grok\AiClient\AiBridge;
use FflSotCheckout\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * xAI client.
 */
final class Client {

	public const USAGE_OPTION = 'ffl_sot_grok_usage';

	public static function available(): bool {
		return Settings::yes( 'grok_enabled' ) && '' !== Settings::api_key();
	}

	/**
	 * Legacy endpoint for WordPress before 7.0: the base URL from
	 * src/Grok/provider.json plus the Responses API path.
	 */
	public static function legacy_endpoint(): string {
		$raw  = is_readable( __DIR__ . '/provider.json' ) ? file_get_contents( __DIR__ . '/provider.json' ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local plugin file.
		$cfg  = is_string( $raw ) ? json_decode( $raw, true ) : null;
		$base = is_array( $cfg ) && isset( $cfg['base_url'] ) && is_string( $cfg['base_url'] ) ? $cfg['base_url'] : '';
		/** This filter is documented in src/Grok/AiClient/XaiProvider.php */
		$base = (string) apply_filters( 'ffl_sot_grok_api_base', $base );
		return '' === $base ? '' : untrailingslashit( $base ) . '/responses';
	}

	/** Requests made today (site time) and the daily cap. */
	public static function usage(): array {
		$u     = get_option( self::USAGE_OPTION, array() );
		$today = wp_date( 'Y-m-d' );
		$count = ( is_array( $u ) && ( $u['day'] ?? '' ) === $today ) ? (int) $u['count'] : 0;
		return array(
			'count' => $count,
			'limit' => max( 1, (int) Settings::get( 'grok_daily_limit' ) ),
		);
	}

	private static function bump(): void {
		$u = self::usage();
		update_option(
			self::USAGE_OPTION,
			array(
				'day'   => wp_date( 'Y-m-d' ),
				'count' => $u['count'] + 1,
			),
			false
		);
	}

	/**
	 * Send one request. Caller must have checked capability and nonce.
	 *
	 * @param string $instructions System instructions.
	 * @param string $input        User input (already redacted, no customer data).
	 * @param int    $max_tokens   Output cap.
	 * @return array{ok:bool,text:string,error:string,model:string}
	 */
	public static function respond( string $instructions, string $input, int $max_tokens = 2000 ): array {
		$fail = static fn( $e ) => array(
			'ok'    => false,
			'text'  => '',
			'error' => $e,
			'model' => '',
		);
		if ( ! self::available() ) {
			return $fail( __( 'Grok tools are turned off or no API key is set.', 'ffl-sot-checkout' ) );
		}
		$u = self::usage();
		if ( $u['count'] >= $u['limit'] ) {
			return $fail( __( 'Daily Grok request limit reached. Raise it in settings or try tomorrow.', 'ffl-sot-checkout' ) );
		}
		$model = sanitize_text_field( (string) Settings::get( 'grok_model' ) );
		$model = '' !== $model ? $model : 'grok-4.7';
		if ( AiBridge::supported() ) {
			self::bump();
			$out = AiBridge::respond( $instructions, GrokParser::redact( $input ), $model, $max_tokens );
			if ( ! $out['ok'] ) {
				$out['error'] = GrokParser::clip( $out['error'], 300 );
			}
			return $out;
		}
		$endpoint = self::legacy_endpoint();
		if ( '' === $endpoint ) {
			return $fail( __( 'The Grok API endpoint is not configured.', 'ffl-sot-checkout' ) );
		}
		self::bump();
		$res = wp_remote_post(
			$endpoint,
			array(
				'timeout' => 60,
				'headers' => array(
					'Authorization' => 'Bearer ' . Settings::api_key(),
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'model'             => $model,
						'instructions'      => $instructions,
						'input'             => GrokParser::redact( $input ),
						'max_output_tokens' => $max_tokens,
						'store'             => false,
					)
				),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $fail( $res->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( $code < 200 || $code >= 300 || ! is_array( $body ) ) {
			$msg = is_array( $body ) ? (string) ( $body['error']['message'] ?? $body['error'] ?? '' ) : '';
			/* translators: 1: HTTP status, 2: error message. */
			return $fail( sprintf( __( 'xAI API error %1$d. %2$s', 'ffl-sot-checkout' ), $code, GrokParser::clip( $msg, 200 ) ) );
		}
		$text = GrokParser::output_text( $body );
		if ( '' === trim( $text ) ) {
			return $fail( __( 'The model returned no text.', 'ffl-sot-checkout' ) );
		}
		return array(
			'ok'    => true,
			'text'  => $text,
			'error' => '',
			'model' => (string) ( $body['model'] ?? $model ),
		);
	}

	/** Standard admin notice shown on every Grok screen. */
	public static function disclosure(): string {
		return __( 'Grok output is a draft for you to review. It is not legal advice and can be wrong. Only product text and rule data are sent to xAI; customer names, addresses, emails and license numbers are never sent.', 'ffl-sot-checkout' );
	}
}
