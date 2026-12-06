<?php
/**
 * Parsing and validation for Grok API responses.
 *
 * Nothing here trusts the model: every suggestion is validated against the
 * known product ids and classes, and confidence is clamped. Suggestions are
 * only ever shown to an admin for approval.
 *
 * @package FflSotCheckout
 */

namespace FflSotCheckout\Core;

defined( 'ABSPATH' ) || defined( 'FFL_SOT_TESTING' ) || exit;

/**
 * Pure helpers for the Grok tools.
 */
final class GrokParser {

	/** Pull the assistant text out of a Responses API payload. */
	public static function output_text( array $payload ): string {
		if ( isset( $payload['output_text'] ) && is_string( $payload['output_text'] ) ) {
			return $payload['output_text'];
		}
		$out = '';
		foreach ( (array) ( $payload['output'] ?? array() ) as $msg ) {
			if ( ! is_array( $msg ) || ( $msg['type'] ?? '' ) !== 'message' ) {
				continue;
			}
			foreach ( (array) ( $msg['content'] ?? array() ) as $part ) {
				if ( is_array( $part ) && ( $part['type'] ?? '' ) === 'output_text' ) {
					$out .= (string) ( $part['text'] ?? '' );
				}
			}
		}
		return $out;
	}

	/** Decode the first JSON object or array found in $text (tolerates ```json fences). */
	public static function json_from_text( string $text ) {
		$t = trim( $text );
		if ( preg_match( '/```(?:json)?\s*(.+?)```/s', $t, $m ) ) {
			$t = trim( $m[1] );
		}
		$d = json_decode( $t, true );
		if ( null !== $d ) {
			return $d;
		}
		$start = strcspn( $t, '[{' );
		if ( $start < strlen( $t ) ) {
			$d = json_decode( substr( $t, $start ), true );
		}
		return $d;
	}

	/**
	 * Validate flag suggestions.
	 *
	 * @param mixed $data       Decoded JSON: {"suggestions":[...]} or [...].
	 * @param int[] $known_ids  Product ids that were sent.
	 * @return array<int,array{product_id:int,class:string,ffl_required:bool,nfa:bool,confidence:float,reason:string}>
	 */
	public static function suggestions( $data, array $known_ids ): array {
		if ( is_array( $data ) && isset( $data['suggestions'] ) ) {
			$data = $data['suggestions'];
		}
		if ( ! is_array( $data ) ) {
			return array();
		}
		$known = array_flip( array_map( 'intval', $known_ids ) );
		$out   = array();
		foreach ( $data as $s ) {
			if ( ! is_array( $s ) ) {
				continue;
			}
			$id = (int) ( $s['product_id'] ?? $s['id'] ?? 0 );
			if ( ! isset( $known[ $id ] ) || isset( $out[ $id ] ) ) {
				continue;
			}
			$class = (string) ( $s['class'] ?? '' );
			if ( ! ProductClass::is_valid( $class ) ) {
				$class = '';
			}
			$nfa = ProductClass::is_nfa( $class ) || ! empty( $s['nfa'] );
			$ffl = ProductClass::requires_ffl( $class ) || ! empty( $s['ffl_required'] ) || $nfa;
			$c   = is_numeric( $s['confidence'] ?? null ) ? (float) $s['confidence'] : 0.0;
			if ( $c > 1.0 && $c <= 100.0 ) {
				$c = $c / 100.0;
			}
			$out[ $id ] = array(
				'product_id'   => $id,
				'class'        => $class,
				'ffl_required' => $ffl,
				'nfa'          => $nfa,
				'confidence'   => max( 0.0, min( 1.0, round( $c, 2 ) ) ),
				'reason'       => self::clip( (string) ( $s['reason'] ?? '' ), 300 ),
			);
		}
		return array_values( $out );
	}

	/** Plain text, single spaced, length-limited. */
	public static function clip( string $s, int $max ): string {
		$s = trim( preg_replace( '/\s+/', ' ', preg_replace( '/<[^>]*>/', ' ', $s ) ) );
		return mb_strlen( $s ) > $max ? rtrim( mb_substr( $s, 0, $max - 1 ) ) . '…' : $s;
	}

	/**
	 * Redact anything that looks like personal data before text leaves the site.
	 * Product copy should never contain it, but dealers paste things.
	 */
	public static function redact( string $s ): string {
		$s = preg_replace( '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[email]', $s );
		$s = preg_replace( '/(?<!\d)(?:\+?1[\s.-]?)?\(?\d{3}\)?[\s.-]?\d{3}[\s.-]?\d{4}(?!\d)/', '[phone]', $s );
		$s = preg_replace( '/\b\d-?\d{2}-?\d{3}-?\d{2}-?[0-9A-Z]{2}-?\d{5}\b/i', '[ffl]', $s );
		return $s;
	}
}
