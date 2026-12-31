<?php
/**
 * State / ZIP restriction engine.
 *
 * Pure PHP. The WordPress layer loads rules (option + `ffl_sot_restriction_rules`
 * filter), builds the item list and context, and acts on the result.
 *
 * NOT LEGAL ADVICE. The engine applies whatever rules the dealer configures.
 *
 * @package FflSotCheckout
 */

namespace FflSotCheckout\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Evaluates a cart against a list of rules.
 *
 * Rule shape (array):
 *   id             string   Unique id, [a-z0-9_-].
 *   label          string   Human label for the admin screen.
 *   classes        string[] Product classes, or ["*"] for any regulated or unregulated item.
 *   states         string[] Two-letter state codes the rule covers.
 *   zip_prefixes   string[] Optional. Destination ZIP prefixes (locality rules).
 *   scope          string   destination | residence | either.
 *   fulfillment    string[] Optional. door | dealer | pickup. Empty = all.
 *   capacity_over  int      Optional. Only items whose capacity is greater than this.
 *   message        string   Shown to the buyer when the rule blocks.
 *   source         string   Optional citation / note for the dealer.
 *   action         string   Optional. block (default) or hold. Hold is treated as a block unless
 *                           a listener enables compliance holds through ffl_sot_compliance_holds_enabled.
 *   min_age        int      Optional. Used only by compliance holds. The engine itself does not block on age.
 */
final class RestrictionEngine {

	public const SCOPES       = array( 'destination', 'residence', 'either' );
	public const FULFILLMENTS = array( 'door', 'dealer', 'pickup' );

	/**
	 * Validate and normalize a raw rule list (for example, decoded admin JSON).
	 *
	 * @param mixed $raw Raw rules.
	 * @return array{rules:array<int,array<string,mixed>>,errors:string[]}
	 */
	public static function normalize( $raw ): array {
		$rules  = array();
		$errors = array();
		if ( ! is_array( $raw ) ) {
			return array(
				'rules'  => array(),
				'errors' => array( 'Rules must be a JSON array of rule objects.' ),
			);
		}
		$seen = array();
		foreach ( array_values( $raw ) as $i => $r ) {
			$n = $i + 1;
			if ( ! is_array( $r ) ) {
				$errors[] = "Rule {$n}: not an object.";
				continue;
			}
			$id = strtolower( trim( (string) ( $r['id'] ?? '' ) ) );
			if ( ! preg_match( '/^[a-z0-9_-]{1,64}$/', $id ) ) {
				$errors[] = "Rule {$n}: id is required (a-z, 0-9, _ or -).";
				continue;
			}
			if ( isset( $seen[ $id ] ) ) {
				$errors[] = "Rule {$n}: duplicate id \"{$id}\".";
				continue;
			}
			$classes = array_values( array_unique( array_map( 'strval', (array) ( $r['classes'] ?? array() ) ) ) );
			if ( ! $classes ) {
				$errors[] = "Rule \"{$id}\": classes is empty.";
				continue;
			}
			foreach ( $classes as $c ) {
				if ( '*' !== $c && ( '' === $c || ! ProductClass::is_valid( $c ) ) ) {
					$errors[] = "Rule \"{$id}\": unknown class \"{$c}\".";
					continue 2;
				}
			}
			$states = array();
			foreach ( (array) ( $r['states'] ?? array() ) as $s ) {
				$s = strtoupper( trim( (string) $s ) );
				if ( ! preg_match( '/^[A-Z]{2}$/', $s ) ) {
					$errors[] = "Rule \"{$id}\": bad state code \"{$s}\".";
					continue 2;
				}
				$states[] = $s;
			}
			if ( ! $states ) {
				$errors[] = "Rule \"{$id}\": states is empty.";
				continue;
			}
			$zips = array();
			foreach ( (array) ( $r['zip_prefixes'] ?? array() ) as $z ) {
				$z = preg_replace( '/\D/', '', (string) $z );
				if ( '' === $z || strlen( $z ) > 5 ) {
					$errors[] = "Rule \"{$id}\": bad ZIP prefix.";
					continue 2;
				}
				$zips[] = $z;
			}
			$scope = (string) ( $r['scope'] ?? 'destination' );
			if ( ! in_array( $scope, self::SCOPES, true ) ) {
				$errors[] = "Rule \"{$id}\": scope must be destination, residence or either.";
				continue;
			}
			$ful = array_values( array_intersect( array_map( 'strval', (array) ( $r['fulfillment'] ?? array() ) ), self::FULFILLMENTS ) );
			$cap = isset( $r['capacity_over'] ) && '' !== $r['capacity_over'] ? max( 0, (int) $r['capacity_over'] ) : null;
			$msg = trim( (string) ( $r['message'] ?? '' ) );
			if ( '' === $msg ) {
				$errors[] = "Rule \"{$id}\": message is required.";
				continue;
			}
			$action = strtolower( trim( (string) ( $r['action'] ?? 'block' ) ) );
			if ( ! in_array( $action, array( 'block', 'hold' ), true ) ) {
				$action = 'block';
			}
			$min_age     = isset( $r['min_age'] ) && '' !== $r['min_age'] ? max( 0, (int) $r['min_age'] ) : null;
			$seen[ $id ] = true;
			$rules[]     = array(
				'action'        => $action,
				'min_age'       => $min_age,
				'id'            => $id,
				'label'         => trim( (string) ( $r['label'] ?? $id ) ),
				'classes'       => $classes,
				'states'        => array_values( array_unique( $states ) ),
				'zip_prefixes'  => array_values( array_unique( $zips ) ),
				'scope'         => $scope,
				'fulfillment'   => $ful,
				'capacity_over' => $cap,
				'message'       => $msg,
				'source'        => trim( (string) ( $r['source'] ?? '' ) ),
			);
		}
		return array(
			'rules'  => $rules,
			'errors' => $errors,
		);
	}

	/**
	 * Evaluate items against rules.
	 *
	 * @param array<int,array<string,mixed>> $rules   Normalized rules.
	 * @param array<int,array<string,mixed>> $items   Each: product_id, name, class, capacity (?int), exempt (string[] rule ids).
	 * @param array<string,string>           $context destination_state, destination_zip, residence_state, fulfillment.
	 * @return array{blocked:bool,violations:array<int,array<string,mixed>>,messages:string[]}
	 */
	public static function evaluate( array $rules, array $items, array $context ): array {
		$dest_state = strtoupper( (string) ( $context['destination_state'] ?? '' ) );
		$dest_zip   = preg_replace( '/\D/', '', (string) ( $context['destination_zip'] ?? '' ) );
		$res_state  = strtoupper( (string) ( $context['residence_state'] ?? '' ) );
		$fulfil     = (string) ( $context['fulfillment'] ?? '' );

		$violations = array();
		foreach ( $rules as $rule ) {
			if ( $rule['fulfillment'] && '' !== $fulfil && ! in_array( $fulfil, $rule['fulfillment'], true ) ) {
				continue;
			}
			$hit_dest = self::destination_matches( $rule, $dest_state, $dest_zip );
			// ZIP-prefix rules are destination-only: residence ZIP is never collected.
			$hit_res = ! $rule['zip_prefixes'] && '' !== $res_state && in_array( $res_state, $rule['states'], true );
			$applies = ( 'destination' === $rule['scope'] && $hit_dest )
				|| ( 'residence' === $rule['scope'] && $hit_res )
				|| ( 'either' === $rule['scope'] && ( $hit_dest || $hit_res ) );
			if ( ! $applies ) {
				continue;
			}
			foreach ( $items as $item ) {
				$class = (string) ( $item['class'] ?? '' );
				if ( ! in_array( '*', $rule['classes'], true ) && ! in_array( $class, $rule['classes'], true ) ) {
					continue;
				}
				if ( in_array( $rule['id'], (array) ( $item['exempt'] ?? array() ), true ) ) {
					continue;
				}
				if ( null !== $rule['capacity_over'] ) {
					$cap = $item['capacity'] ?? null;
					if ( null === $cap || (int) $cap <= $rule['capacity_over'] ) {
						continue;
					}
				}
				$violations[] = array(
					'action'     => (string) ( $rule['action'] ?? 'block' ),
					'rule_id'    => $rule['id'],
					'product_id' => (int) ( $item['product_id'] ?? 0 ),
					'name'       => (string) ( $item['name'] ?? '' ),
					'class'      => $class,
					'message'    => $rule['message'],
				);
			}
		}
		$messages = array();
		foreach ( $violations as $v ) {
			$messages[] = ( '' !== $v['name'] ? $v['name'] . ': ' : '' ) . $v['message'];
		}
		return array(
			'blocked'    => (bool) $violations,
			'violations' => $violations,
			'messages'   => array_values( array_unique( $messages ) ),
		);
	}

	/** Destination state + optional ZIP-prefix match. */
	private static function destination_matches( array $rule, string $state, string $zip ): bool {
		if ( '' === $state || ! in_array( $state, $rule['states'], true ) ) {
			return false;
		}
		if ( ! $rule['zip_prefixes'] ) {
			return true;
		}
		if ( '' === $zip ) {
			// Unknown ZIP inside a state with a locality rule: block conservatively.
			return true;
		}
		foreach ( $rule['zip_prefixes'] as $p ) {
			if ( 0 === strpos( $zip, $p ) ) {
				return true;
			}
		}
		return false;
	}
}
