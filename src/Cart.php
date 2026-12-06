<?php
/**
 * Cart summary and Store API cart flags.
 *
 * The flags drive the block-checkout UI only (field visibility, dealer picker).
 * Every rule is re-checked on the server when the order is placed.
 *
 * @package FflSotCheckout
 */

namespace FflSotCheckout;

use FflSotCheckout\Core\PickupPolicy;
use FflSotCheckout\Core\ProductClass;

defined( 'ABSPATH' ) || exit;

/**
 * Cart helpers.
 */
final class Cart {

	public const NS = 'fflsot';

	public static function init(): void {
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			self::register_store_api();
		} else {
			add_action( 'woocommerce_blocks_loaded', array( __CLASS__, 'register_store_api' ) );
		}
	}

	/**
	 * Summarize a list of cart-like rows.
	 *
	 * @param array $rows Rows with 'data' (WC_Product) and 'quantity'.
	 * @return array{has_ffl:bool,has_nfa:bool,pickup_restricted:bool,classes:string[],items:array<int,array>}
	 */
	public static function summarize( array $rows ): array {
		$out = array(
			'has_ffl'           => false,
			'has_nfa'           => false,
			'pickup_restricted' => false,
			'classes'           => array(),
			'items'             => array(),
		);
		foreach ( $rows as $row ) {
			$p = $row['data'] ?? null;
			if ( ! $p instanceof \WC_Product ) {
				continue;
			}
			$i              = Products::info( $p );
			$out['items'][] = array(
				'product_id' => $i['id'],
				'name'       => $p->get_name(),
				'class'      => $i['class'],
				'capacity'   => $i['capacity'],
				'exempt'     => $i['exempt'],
				'ffl'        => $i['ffl'],
				'quantity'   => max( 1, (int) ( $row['quantity'] ?? 1 ) ),
			);
			if ( '' !== $i['class'] ) {
				$out['classes'][] = $i['class'];
			}
			$out['has_ffl']           = $out['has_ffl'] || $i['ffl'];
			$out['has_nfa']           = $out['has_nfa'] || $i['nfa'];
			$out['pickup_restricted'] = $out['pickup_restricted'] || PickupPolicy::is_restricted_class( $i['class'] );
		}
		$out['classes'] = array_values( array_unique( $out['classes'] ) );
		return $out;
	}

	public static function summary(): array {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return self::summarize( array() );
		}
		return self::summarize( WC()->cart->get_cart() );
	}

	/** Order version of summarize(). */
	public static function order_summary( \WC_Order $order ): array {
		$rows = array();
		foreach ( $order->get_items() as $item ) {
			if ( $item instanceof \WC_Order_Item_Product && $item->get_product() ) {
				$rows[] = array(
					'data'     => $item->get_product(),
					'quantity' => $item->get_quantity(),
				);
			}
		}
		return self::summarize( $rows );
	}

	/** 'pickup' | 'dealer' | '' from the session's chosen rates. */
	public static function chosen_fulfillment(): string {
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return '';
		}
		foreach ( (array) WC()->session->get( 'chosen_shipping_methods', array() ) as $id ) {
			$k = Shipping\TransferRates::kind_of_rate_id( (string) $id );
			if ( '' !== $k ) {
				return $k;
			}
		}
		return '';
	}

	public static function register_store_api(): void {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			return;
		}
		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema::IDENTIFIER,
				'namespace'       => self::NS,
				'data_callback'   => static function () {
					$s = self::summary();
					$f = self::chosen_fulfillment();
					return array(
						'has_ffl'           => $s['has_ffl'],
						'has_nfa'           => $s['has_nfa'],
						'pickup_restricted' => $s['pickup_restricted'],
						'fulfillment'       => $f,
						'show_dealer'       => $s['has_ffl'] && 'dealer' === $f,
					);
				},
				'schema_callback' => static function () {
					$b = static fn( $d ) => array(
						'description' => $d,
						'type'        => 'boolean',
						'readonly'    => true,
					);
					return array(
						'has_ffl'           => $b( 'Cart has an item that transfers through an FFL.' ),
						'has_nfa'           => $b( 'Cart has an NFA item.' ),
						'pickup_restricted' => $b( 'Cart has an item only home-state residents may pick up.' ),
						'fulfillment'       => array(
							'description' => 'Chosen transfer rate: pickup, dealer or empty.',
							'type'        => 'string',
							'readonly'    => true,
						),
						'show_dealer'       => $b( 'Ship-to-dealer is the chosen transfer rate.' ),
					);
				},
				'schema_type'     => ARRAY_A,
			)
		);
	}

	/** True if any class in the list is NFA. */
	public static function any_nfa( array $classes ): bool {
		foreach ( $classes as $c ) {
			if ( ProductClass::is_nfa( (string) $c ) ) {
				return true;
			}
		}
		return false;
	}
}
