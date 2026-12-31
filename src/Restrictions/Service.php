<?php
/**
 * Restriction rules: storage, cart-level early warning, order-time check,
 * gateway-agnostic payment lock and an anonymous block log.
 *
 * @package FflSotCheckout
 */

namespace FflSotCheckout\Restrictions;

use FflSotCheckout\Cart;
use FflSotCheckout\Core\CheckoutRules;
use FflSotCheckout\Core\RestrictionEngine;
use FflSotCheckout\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Restriction service.
 */
final class Service {

	public const LOG_OPTION = 'ffl_sot_block_log';
	public const LOG_MAX    = 50;

	/** @var array|null */
	private static ?array $last_cart = null;

	public static function init(): void {
		add_action( 'woocommerce_check_cart_items', array( __CLASS__, 'classic_cart_notice' ) );
		add_action( 'woocommerce_store_api_cart_errors', array( __CLASS__, 'store_api_cart_errors' ), 10, 2 );
		add_filter( 'woocommerce_available_payment_gateways', array( __CLASS__, 'lock_gateways' ), 999 );
	}

	public static function enabled(): bool {
		return Settings::yes( 'restrictions_enabled' );
	}

	/** Normalized rules from the settings table (whether or not enforcement is on). */
	public static function stored_rules(): array {
		$raw = Settings::get( 'restriction_rules' );
		$raw = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		return RestrictionEngine::normalize( is_array( $raw ) ? $raw : array() )['rules'];
	}

	/** Active, normalized rules (settings table + `ffl_sot_restriction_rules` filter). */
	public static function rules(): array {
		if ( ! self::enabled() ) {
			return array();
		}
		$stored = self::stored_rules();
		/**
		 * Filter the restriction rules before evaluation. Add rules from code
		 * (a site plugin, a compliance service, ...) or remove stored ones.
		 * Returned rules are normalized again; invalid rules are dropped.
		 *
		 * @param array $rules Normalized rules.
		 */
		$rules = apply_filters( 'ffl_sot_restriction_rules', $stored );
		return RestrictionEngine::normalize( is_array( $rules ) ? $rules : array() )['rules'];
	}

	/**
	 * Evaluate a cart/order summary.
	 *
	 * FFL items are checked against where they actually go (dealer or shop)
	 * with the transfer fulfillment; everything else as a door shipment.
	 *
	 * @param array $summary Cart::summarize() output.
	 * @param array $ctx     fulfillment, ship_state, ship_zip, residence_state, dealer_state, dealer_zip.
	 */
	public static function check( array $summary, array $ctx ): array {
		$rules = self::rules();
		$none  = array(
			'blocked'    => false,
			'violations' => array(),
			'messages'   => array(),
			'groups'     => array(),
		);
		if ( ! $rules || ! $summary['items'] ) {
			return $none;
		}
		$ffl  = array_values( array_filter( $summary['items'], static fn( $i ) => ! empty( $i['ffl'] ) ) );
		$door = array_values( array_filter( $summary['items'], static fn( $i ) => empty( $i['ffl'] ) ) );
		$res  = strtoupper( (string) ( $ctx['residence_state'] ?? '' ) );
		$out  = $none;

		$groups = array();
		if ( $ffl ) {
			$f        = (string) ( $ctx['fulfillment'] ?? '' );
			$dest     = CheckoutRules::destination_state( $f, (string) ( $ctx['ship_state'] ?? '' ), (string) ( $ctx['dealer_state'] ?? '' ), Settings::home_state() );
			$zip      = 'dealer' === $f ? (string) ( $ctx['dealer_zip'] ?? '' ) : ( 'pickup' === $f ? (string) Settings::get( 'shop_zip' ) : (string) ( $ctx['ship_zip'] ?? '' ) );
			$groups[] = array(
				$ffl,
				array(
					'destination_state' => $dest,
					'destination_zip'   => $zip,
					'residence_state'   => $res,
					'fulfillment'       => $f,
				),
			);
		}
		if ( $door ) {
			$groups[] = array(
				$door,
				array(
					'destination_state' => (string) ( $ctx['ship_state'] ?? '' ),
					'destination_zip'   => (string) ( $ctx['ship_zip'] ?? '' ),
					'residence_state'   => $res,
					'fulfillment'       => 'door',
				),
			);
		}
		foreach ( $groups as [ $items, $c ] ) {
			$r                 = RestrictionEngine::evaluate( $rules, $items, $c );
			$out['violations'] = array_merge( $out['violations'], $r['violations'] );
			$out['messages']   = array_merge( $out['messages'], $r['messages'] );
			$out['groups'][]   = array(
				'context' => $c,
				'blocked' => $r['blocked'],
			);
		}
		$out['messages'] = array_values( array_unique( $out['messages'] ) );
		$out['blocked']  = (bool) $out['violations'];
		$out['holds']    = array();
		/**
		 * Whether rules marked action=hold should be held for review instead of blocking checkout.
		 * Default false, so every matching rule still blocks, as before.
		 *
		 * @param bool $enabled Whether compliance holds are enabled.
		 */
		if ( apply_filters( 'ffl_sot_compliance_holds_enabled', false ) ) {
			$keep      = array();
			$age_rules = array();
			foreach ( self::rules() as $rule ) {
				if ( null !== ( $rule['min_age'] ?? null ) ) {
					$age_rules[ $rule['id'] ] = true;
				}
			}
			foreach ( $out['violations'] as $v ) {
				if ( isset( $age_rules[ $v['rule_id'] ] ) ) {
					// Age is checked at checkout by the holds listener, not as a state match.
					continue;
				}
				if ( 'hold' === ( $v['action'] ?? 'block' ) ) {
					$out['holds'][] = $v;
				} else {
					$keep[] = $v;
				}
			}
			$out['violations'] = $keep;
			$messages          = array();
			foreach ( $keep as $v ) {
				$messages[] = ( '' !== $v['name'] ? $v['name'] . ': ' : '' ) . $v['message'];
			}
			$out['messages'] = array_values( array_unique( $messages ) );
			$out['blocked']  = (bool) $keep;
		}
		/**
		 * Filter the restriction check result. Does not run a second evaluation.
		 *
		 * @param array $out     Result.
		 * @param array $summary Cart summary.
		 * @param array $ctx     Check context.
		 */
		return (array) apply_filters( 'ffl_sot_restriction_check', $out, $summary, $ctx );
	}

	/** Cart-level check from the customer's current shipping address. */
	public static function cart_result(): array {
		if ( null !== self::$last_cart ) {
			return self::$last_cart;
		}
		$none = array(
			'blocked'    => false,
			'violations' => array(),
			'messages'   => array(),
			'groups'     => array(),
		);
		if ( ! self::enabled() || ! function_exists( 'WC' ) || ! WC()->cart || ! WC()->customer ) {
			return $none;
		}
		$c   = WC()->customer;
		$ctx = array(
			'fulfillment'     => Cart::chosen_fulfillment(),
			'ship_state'      => (string) ( $c->get_shipping_state() ? $c->get_shipping_state() : $c->get_billing_state() ),
			'ship_zip'        => (string) ( $c->get_shipping_postcode() ? $c->get_shipping_postcode() : $c->get_billing_postcode() ),
			'residence_state' => '',
			'dealer_state'    => '',
			'dealer_zip'      => '',
		);
		// At cart time the dealer is not known yet: treat a dealer shipment as
		// going to the shipping state. The order-time check uses the real dealer.
		if ( 'dealer' === $ctx['fulfillment'] ) {
			$ctx['dealer_state'] = ', ' . $ctx['ship_state'];
			$ctx['dealer_zip']   = $ctx['ship_zip'];
		}
		self::$last_cart = self::check( Cart::summary(), $ctx );
		if ( self::$last_cart['blocked'] ) {
			self::log( self::$last_cart, 'cart' );
		}
		return self::$last_cart;
	}

	public static function classic_cart_notice(): void {
		foreach ( self::cart_result()['messages'] as $m ) {
			wc_add_notice( esc_html( $m ), 'error' );
		}
	}

	/**
	 * @param \WP_Error $errors Errors.
	 * @param mixed     $cart   Cart.
	 */
	public static function store_api_cart_errors( $errors, $cart = null ): void {
		unset( $cart ); // Required hook argument; restrictions use the current cart.
		self::$last_cart = null;
		foreach ( self::cart_result()['messages'] as $i => $m ) {
			$errors->add( 'ffl_sot_restricted_' . $i, esc_html( $m ) );
		}
	}

	/** Gateway-agnostic: no payment method is offered for a blocked cart. */
	public static function lock_gateways( $gateways ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $gateways;
		}
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return $gateways;
		}
		return self::cart_result()['blocked'] ? array() : $gateways;
	}

	/**
	 * Record a block. No customer data: rule ids, product ids/names, classes,
	 * states, the first three ZIP digits and the fulfillment only.
	 *
	 * @param array  $result check() output.
	 * @param string $where  cart | checkout.
	 * @param int    $order  Order id (blocked orders are never created, so normally 0).
	 */
	public static function log( array $result, string $where, int $order = 0 ): void {
		if ( empty( $result['blocked'] ) ) {
			return;
		}
		$ctx = array();
		foreach ( (array) ( $result['groups'] ?? array() ) as $g ) {
			if ( ! empty( $g['blocked'] ) ) {
				$ctx = $g['context'];
				break;
			}
		}
		$entry = array(
			'rule_ids'        => array_values( array_unique( array_column( $result['violations'], 'rule_id' ) ) ),
			'product_ids'     => array_values( array_unique( array_map( 'intval', array_column( $result['violations'], 'product_id' ) ) ) ),
			'products'        => array_values( array_unique( array_column( $result['violations'], 'name' ) ) ),
			'classes'         => array_values( array_unique( array_column( $result['violations'], 'class' ) ) ),
			'destination'     => (string) ( $ctx['destination_state'] ?? '' ),
			'zip3'            => substr( preg_replace( '/\D/', '', (string) ( $ctx['destination_zip'] ?? '' ) ), 0, 3 ),
			'residence_state' => (string) ( $ctx['residence_state'] ?? '' ),
			'fulfillment'     => (string) ( $ctx['fulfillment'] ?? '' ),
			'messages'        => array_slice( $result['messages'], 0, 5 ),
			'where'           => $where,
			'order_id'        => $order,
		);
		$hash  = md5( wp_json_encode( $entry ) );
		$log   = get_option( self::LOG_OPTION, array() );
		$log   = is_array( $log ) ? $log : array();
		foreach ( $log as $row ) {
			if ( ( $row['hash'] ?? '' ) === $hash && ( time() - (int) ( $row['time'] ?? 0 ) ) < 10 * MINUTE_IN_SECONDS ) {
				return;
			}
		}
		$entry['hash'] = $hash;
		$entry['time'] = time();
		$entry['id']   = substr( $hash, 0, 8 ) . dechex( $entry['time'] );
		array_unshift( $log, $entry );
		update_option( self::LOG_OPTION, array_slice( $log, 0, self::LOG_MAX ), false );
	}

	public static function log_entries(): array {
		$log = get_option( self::LOG_OPTION, array() );
		return is_array( $log ) ? $log : array();
	}

	public static function log_entry( string $id ): ?array {
		foreach ( self::log_entries() as $row ) {
			if ( ( $row['id'] ?? '' ) === $id ) {
				return $row;
			}
		}
		return null;
	}
}
