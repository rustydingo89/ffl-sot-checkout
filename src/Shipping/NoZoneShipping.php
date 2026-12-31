<?php
/**
 * Keeps WooCommerce calculating shipping when the store has no shipping-zone
 * methods yet.
 *
 * WooCommerce treats a cart as "needs no shipping" when the store has no
 * enabled shipping method (WC_Cart::needs_shipping()). A brand-new store has
 * no shipping zones, so the transfer rates (in-store pickup / ship to dealer)
 * would never be offered and a firearm could be ordered with no transfer
 * choice at all.
 *
 * This legacy method (no shipping-zone support) is always enabled and adds no
 * rates of its own, so WooCommerce counts one enabled method and calculates
 * packages. TransferRates then supplies the pickup / ship-to-dealer rates for
 * the FFL package. When the store has no zone methods, a package of ordinary
 * (non-FFL) items gets one free "Shipping" rate, which is what the store did
 * before any shipping was set up (no shipping charged). Stores that have set
 * up zone methods are not changed.
 *
 * @package FflSotCheckout
 */

namespace FflSotCheckout\Shipping;

defined( 'ABSPATH' ) || exit;

/**
 * Hidden, always-on shipping method with no rates of its own.
 */
final class NoZoneShipping extends \WC_Shipping_Method {

	public const METHOD_ID = 'ffl_sot_no_zone';

	public function __construct( $instance_id = 0 ) {
		$this->id                 = self::METHOD_ID;
		$this->instance_id        = absint( $instance_id );
		$this->method_title       = __( 'FFL/SOT Checkout transfer rates', 'ffl-sot-checkout' );
		$this->method_description = __( 'Internal: lets the FFL transfer choices appear before any shipping zone is set up. Adds no rates of its own.', 'ffl-sot-checkout' );
		$this->supports           = array();
		$this->enabled            = 'yes';
	}

	/**
	 * Adds no rates. TransferRates fills in the FFL package.
	 *
	 * @param array $package Package.
	 */
	public function calculate_shipping( $package = array() ) {}
}
