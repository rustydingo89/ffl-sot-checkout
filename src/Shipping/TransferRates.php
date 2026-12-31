<?php
/**
 * Transfer shipping: FFL items get their own package with exactly two
 * possible rates, in-store pickup and ship-to-dealer.
 *
 * No shipping-zone setup is needed. Door-ship rates (flat rate, carrier
 * plugins, ...) are removed from the FFL package so a firearm can never be
 * quoted to a home address.
 *
 * @package FflSotCheckout
 */

namespace FflSotCheckout\Shipping;

use FflSotCheckout\Cart;
use FflSotCheckout\Core\FeeCalculator;
use FflSotCheckout\Core\PickupPolicy;
use FflSotCheckout\Products;
use FflSotCheckout\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Package split + rate generation.
 */
final class TransferRates {

	public const METHOD_ID = 'ffl_sot_transfer';
	public const PKG_FLAG  = 'ffl_sot_transfer';

	public static function init(): void {
		add_action( 'woocommerce_init', array( __CLASS__, 'refresh_method_count_once' ) );
		add_filter( 'woocommerce_cart_shipping_packages', array( __CLASS__, 'split_packages' ), 20 );
		add_filter( 'woocommerce_package_rates', array( __CLASS__, 'rates' ), 50, 2 );
		add_filter( 'woocommerce_shipping_methods', array( __CLASS__, 'register_no_zone_method' ) );
		add_filter( 'woocommerce_package_rates', array( __CLASS__, 'no_zone_fallback' ), 60, 2 );
		add_filter( 'woocommerce_shipping_package_name', array( __CLASS__, 'package_name' ), 10, 3 );
		add_filter( 'woocommerce_hidden_order_itemmeta', array( __CLASS__, 'hide_meta' ) );
		add_action( 'woocommerce_cart_calculate_fees', array( __CLASS__, 'fee_line' ) );
	}

	/** True when the transfer fee is charged as its own fee line instead of the rate price. */
	public static function fee_as_line(): bool {
		return 'fee' === Settings::get( 'fee_display' );
	}

	/**
	 * Classes of the FFL items in a list of cart rows, one entry per unit.
	 *
	 * @param array $rows Cart rows ('data', 'quantity').
	 * @return string[]
	 */
	public static function classes_of( array $rows ): array {
		$classes = array();
		foreach ( $rows as $row ) {
			$info = Products::info( $row['data'] ?? null );
			if ( ! $info['ffl'] ) {
				continue;
			}
			$classes = array_merge( $classes, array_fill( 0, max( 1, (int) ( $row['quantity'] ?? 1 ) ), $info['class'] ) );
		}
		return $classes;
	}

	/**
	 * "FFL transfer fee" line when the fee is shown separately.
	 *
	 * @param \WC_Cart $cart Cart.
	 */
	public static function fee_line( $cart ): void {
		if ( ! self::fee_as_line() || ! $cart instanceof \WC_Cart ) {
			return;
		}
		$classes = self::classes_of( $cart->get_cart() );
		if ( ! $classes ) {
			return;
		}
		$quote  = FeeCalculator::quote( $classes, Settings::fees(), (string) Settings::get( 'fee_mode' ) );
		$kind   = Cart::chosen_fulfillment();
		$amount = 'pickup' === $kind ? $quote['pickup'] : ( 'dealer' === $kind ? $quote['dealer'] : 0.0 );
		if ( $amount <= 0 ) {
			return;
		}
		$label = (string) Settings::get( 'fee_line_label' );
		$cart->add_fee( '' !== trim( $label ) ? $label : __( 'FFL transfer fee', 'ffl-sot-checkout' ), $amount, wc_tax_enabled() );
	}

	public static function hide_meta( $keys ) {
		$keys   = is_array( $keys ) ? $keys : array();
		$keys[] = 'ffl_sot_kind';
		return $keys;
	}

	/** 'pickup' | 'dealer' | ''. */
	public static function kind_of_rate_id( string $id ): string {
		if ( self::METHOD_ID . ':pickup' === $id ) {
			return 'pickup';
		}
		if ( self::METHOD_ID . ':dealer' === $id ) {
			return 'dealer';
		}
		return '';
	}

	/** Fulfillment recorded on an order's shipping lines. */
	public static function order_fulfillment( \WC_Order $order ): string {
		foreach ( $order->get_shipping_methods() as $item ) {
			if ( self::METHOD_ID !== $item->get_method_id() ) {
				continue;
			}
			$k = (string) $item->get_meta( 'ffl_sot_kind' );
			if ( in_array( $k, array( 'pickup', 'dealer' ), true ) ) {
				return $k;
			}
			$k = self::kind_of_rate_id( self::METHOD_ID . ':' . (string) $item->get_instance_id() );
			if ( '' !== $k ) {
				return $k;
			}
		}
		return '';
	}

	/**
	 * After a plugin update or a fresh install, WooCommerce may still have
	 * cached "0 shipping methods" from before. Clear that count once per version.
	 */
	public static function refresh_method_count_once(): void {
		if ( get_option( 'ffl_sot_ship_count_cleared' ) !== FFL_SOT_VERSION ) {
			delete_transient( 'wc_shipping_method_count' );
			update_option( 'ffl_sot_ship_count_cleared', FFL_SOT_VERSION, false );
		}
	}

	/**
	 * Register the hidden always-on method that keeps shipping calculated when
	 * the store has no shipping-zone methods (see NoZoneShipping).
	 *
	 * @param array $methods Shipping methods.
	 */
	public static function register_no_zone_method( $methods ) {
		if ( is_array( $methods ) && class_exists( __NAMESPACE__ . '\\NoZoneShipping' ) ) {
			$methods[ NoZoneShipping::METHOD_ID ] = NoZoneShipping::class;
		}
		return $methods;
	}

	/**
	 * True when the store has no enabled shipping method in any zone.
	 */
	public static function store_has_no_zone_methods(): bool {
		return function_exists( 'wc_get_shipping_method_count' ) && 0 === (int) wc_get_shipping_method_count( false, true );
	}

	/**
	 * Ordinary (non-FFL) packages on a store with no zone methods: offer one free
	 * rate so those orders still go through, as they did with no shipping at all.
	 *
	 * @param array $rates   Rates.
	 * @param array $package Package.
	 */
	public static function no_zone_fallback( $rates, $package ) {
		if ( ! is_array( $rates ) || ! empty( $rates ) || ! empty( $package[ self::PKG_FLAG ] ) ) {
			return $rates;
		}
		if ( ! self::store_has_no_zone_methods() ) {
			return $rates;
		}
		$rates['free_shipping:ffl_sot_no_zone'] = new \WC_Shipping_Rate( 'free_shipping:ffl_sot_no_zone', __( 'Shipping', 'ffl-sot-checkout' ), 0, array(), 'free_shipping', 0 );
		return $rates;
	}

	/**
	 * Move FFL items into their own package.
	 *
	 * @param array $packages Packages.
	 */
	public static function split_packages( $packages ) {
		if ( ! is_array( $packages ) ) {
			return $packages;
		}
		$out = array();
		$ffl = null;
		foreach ( $packages as $pkg ) {
			$keep = array();
			$move = array();
			foreach ( (array) ( $pkg['contents'] ?? array() ) as $key => $row ) {
				$info = Products::info( $row['data'] ?? null );
				if ( $info['ffl'] ) {
					$move[ $key ] = $row;
				} else {
					$keep[ $key ] = $row;
				}
			}
			if ( $move ) {
				if ( null === $ffl ) {
					$ffl                   = $pkg;
					$ffl['contents']       = array();
					$ffl['contents_cost']  = 0;
					$ffl[ self::PKG_FLAG ] = true;
				}
				foreach ( $move as $key => $row ) {
					$ffl['contents'][ $key ] = $row;
					$ffl['contents_cost']   += (float) ( $row['line_total'] ?? 0 );
				}
			}
			if ( $keep ) {
				$pkg['contents']      = $keep;
				$pkg['contents_cost'] = array_sum( array_map( static fn( $r ) => (float) ( $r['line_total'] ?? 0 ), $keep ) );
				$out[]                = $pkg;
			}
		}
		if ( null !== $ffl ) {
			$out[] = $ffl;
		}
		return $out;
	}

	public static function package_name( $name, $index, $package ) {
		if ( ! empty( $package[ self::PKG_FLAG ] ) ) {
			return __( 'Firearms / NFA transfer', 'ffl-sot-checkout' );
		}
		return $name;
	}

	/**
	 * Replace the FFL package's rates with pickup and ship-to-dealer.
	 *
	 * @param array $rates   Rates.
	 * @param array $package Package.
	 */
	public static function rates( $rates, $package ) {
		if ( empty( $package[ self::PKG_FLAG ] ) ) {
			return $rates;
		}
		$classes = self::classes_of( (array) ( $package['contents'] ?? array() ) );
		$quote   = FeeCalculator::quote( $classes, Settings::fees(), (string) Settings::get( 'fee_mode' ) );
		$out     = array();
		$line    = self::fee_as_line();

		if ( self::pickup_offered( $classes, strtoupper( (string) ( $package['destination']['state'] ?? '' ) ) ) ) {
			$out[ self::METHOD_ID . ':pickup' ] = self::rate( 'pickup', self::label( (string) Settings::get( 'pickup_label' ), $line, $quote['pickup'] ), $line ? 0.0 : $quote['pickup'] );
		}
		$out[ self::METHOD_ID . ':dealer' ] = self::rate( 'dealer', self::label( (string) Settings::get( 'dealer_label' ), $line, $quote['dealer'] ), $line ? 0.0 : $quote['dealer'] );
		/**
		 * Filter the transfer rates for the FFL package.
		 *
		 * @param array $out     Rates keyed by id.
		 * @param array $package Package.
		 * @param array $quote   Fee quote.
		 */
		return apply_filters( 'ffl_sot_transfer_rates', $out, $package, $quote );
	}

	/**
	 * Offer pickup unless it is disabled, or the shipping state already shows
	 * the buyer is out of state for a resident-only item. The server re-checks
	 * the real state of residence at order time.
	 */
	private static function pickup_offered( array $classes, string $ship_state ): bool {
		$opts = Settings::pickup_opts();
		if ( ! $opts['pickup_enabled'] ) {
			return false;
		}
		if ( '' === $ship_state ) {
			return true;
		}
		return PickupPolicy::evaluate( Settings::home_state(), $ship_state, $classes, $opts )['allowed'];
	}

	/**
	 * In fee-line mode the rate itself is free, so name the fee in the label
	 * instead of letting the checkout say "FREE".
	 */
	private static function label( string $label, bool $line, float $fee ): string {
		if ( ! $line || $fee <= 0 ) {
			return $label;
		}
		$price = html_entity_decode( wp_strip_all_tags( wc_price( $fee ) ), ENT_QUOTES, 'UTF-8' );
		/* translators: 1: rate label, 2: transfer fee amount */
		return sprintf( __( '%1$s (+ %2$s transfer fee)', 'ffl-sot-checkout' ), $label, $price );
	}

	private static function rate( string $kind, string $label, float $cost ): \WC_Shipping_Rate {
		$taxes = array();
		if ( $cost > 0 && function_exists( 'wc_tax_enabled' ) && wc_tax_enabled() ) {
			$taxes = \WC_Tax::calc_shipping_tax( $cost, \WC_Tax::get_shipping_tax_rates() );
		}
		$rate = new \WC_Shipping_Rate( self::METHOD_ID . ':' . $kind, $label, $cost, $taxes, self::METHOD_ID, 0 );
		$rate->add_meta_data( 'ffl_sot_kind', $kind );
		return $rate;
	}
}
