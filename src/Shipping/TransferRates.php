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
		add_filter( 'woocommerce_cart_shipping_packages', array( __CLASS__, 'split_packages' ), 20 );
		add_filter( 'woocommerce_package_rates', array( __CLASS__, 'rates' ), 50, 2 );
		add_filter( 'woocommerce_shipping_package_name', array( __CLASS__, 'package_name' ), 10, 3 );
		add_filter( 'woocommerce_hidden_order_itemmeta', array( __CLASS__, 'hide_meta' ) );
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
		$classes = array();
		foreach ( (array) ( $package['contents'] ?? array() ) as $row ) {
			$c       = Products::info( $row['data'] ?? null )['class'];
			$classes = array_merge( $classes, array_fill( 0, max( 1, (int) ( $row['quantity'] ?? 1 ) ), $c ) );
		}
		$quote = FeeCalculator::quote( $classes, Settings::fees(), (string) Settings::get( 'fee_mode' ) );
		$out   = array();

		if ( self::pickup_offered( $classes, strtoupper( (string) ( $package['destination']['state'] ?? '' ) ) ) ) {
			$out[ self::METHOD_ID . ':pickup' ] = self::rate( 'pickup', (string) Settings::get( 'pickup_label' ), $quote['pickup'] );
		}
		$out[ self::METHOD_ID . ':dealer' ] = self::rate( 'dealer', (string) Settings::get( 'dealer_label' ), $quote['dealer'] );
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
