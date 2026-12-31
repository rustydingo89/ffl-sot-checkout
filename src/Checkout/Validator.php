<?php
/**
 * Server-side guards. These are the source of truth for every order.
 *
 * Block checkout: validated in `woocommerce_store_api_checkout_update_order_from_request`
 * and checked again from the saved order in `woocommerce_store_api_checkout_order_processed`
 * (right before payment). Classic checkout: `woocommerce_after_checkout_validation`.
 *
 * @package FflSotCheckout
 */

namespace FflSotCheckout\Checkout;

use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;
use FflSotCheckout\Cart;
use FflSotCheckout\Core\CheckoutRules;
use FflSotCheckout\Core\License;
use FflSotCheckout\Dealers\Repository;
use FflSotCheckout\Orders\Meta;
use FflSotCheckout\Restrictions\Service as Restrictions;
use FflSotCheckout\Settings;
use FflSotCheckout\Shipping\TransferRates;

defined( 'ABSPATH' ) || exit;

/**
 * Checkout validator.
 */
final class Validator {

	public static function init(): void {
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'store_api_validate' ), 20, 2 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'store_api_recheck' ), 5 );
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'classic_validate' ), 20, 2 );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'classic_save' ), 20, 2 );
	}

	/** Translated message for a CheckoutRules error code. */
	public static function message( string $code, string $fallback ): string {
		$map = array(
			'residence'      => __( 'Select your state of residence.', 'ffl-sot-checkout' ),
			'eligibility'    => __( 'Confirm the age and eligibility statement.', 'ffl-sot-checkout' ),
			'nfa_ack'        => __( 'Confirm that you understand the NFA transfer requirements.', 'ffl-sot-checkout' ),
			'fulfillment'    => __( 'Choose in-store pickup or shipping to your dealer for the FFL items in your cart.', 'ffl-sot-checkout' ),
			'dealer'         => __( 'Choose your receiving dealer, or enter their name, FFL number and city/state.', 'ffl-sot-checkout' ),
			'dealer_license' => __( 'Enter the dealer\'s full FFL number (for example 1-23-456-01-2A-12345).', 'ffl-sot-checkout' ),
		);
		return $map[ $code ] ?? $fallback;
	}

	/**
	 * Full evaluation of a checkout.
	 *
	 * @param array  $summary     Cart::summarize().
	 * @param array  $fields      Normalized fields.
	 * @param string $fulfillment pickup | dealer | ''.
	 * @param string $ship_state  Shipping (or billing) state.
	 * @param string $ship_zip    Shipping (or billing) postcode.
	 * @return array{errors:array<string,string>,restriction:array,dealer:array}
	 */
	public static function evaluate( array $summary, array $fields, string $fulfillment, string $ship_state, string $ship_zip ): array {
		$errors = array();
		foreach ( CheckoutRules::validate( $summary, $fields, $fulfillment, Settings::pickup_opts(), Settings::home_state(), Fields::skipped() ) as $code => $msg ) {
			$errors[ $code ] = 'pickup' === $code ? self::pickup_message( $msg ) : self::message( $code, $msg );
		}
		// A turned-off residence field with no mapping: use the shipping (or billing) state
		// so residence rules and the pickup residency check still have a state to read.
		if ( ! empty( $summary['has_ffl'] ) && ! Fields::enabled( 'residence_state' ) && '' === (string) ( $fields['residence_state'] ?? '' ) ) {
			$fields['residence_state'] = strtoupper( $ship_state );
		}
		$dealer = self::dealer( $summary, $fields, $fulfillment );
		if ( 'dealer' === $fulfillment && $dealer['own_license'] ) {
			$errors['dealer_own'] = __( 'That is our own license. To collect at our shop, choose in-store pickup instead.', 'ffl-sot-checkout' );
		}
		$restriction = Restrictions::check(
			$summary,
			array(
				'fulfillment'     => $summary['has_ffl'] ? $fulfillment : '',
				'ship_state'      => $ship_state,
				'ship_zip'        => $ship_zip,
				'residence_state' => (string) ( $fields['residence_state'] ?? '' ),
				'dealer_state'    => $dealer['state'] ? ', ' . $dealer['state'] : (string) ( $fields['dealer_city'] ?? '' ),
				'dealer_zip'      => $dealer['zip'],
			)
		);
		foreach ( $restriction['messages'] as $i => $m ) {
			$errors[ 'restricted_' . $i ] = $m;
		}
		return array(
			'errors'      => $errors,
			'restriction' => $restriction,
			'dealer'      => $dealer,
		);
	}

	private static function pickup_message( string $msg ): string {
		$home = Settings::home_state();
		if ( false !== strpos( $msg, 'only available to residents' ) ) {
			$states = Settings::states();
			$name   = isset( $states[ $home ] ) ? html_entity_decode( (string) $states[ $home ] ) : $home;
			/* translators: %s: state name. */
			return sprintf( __( 'In-store pickup of these items is only available to %s residents. Choose shipping to a licensed dealer in your state instead.', 'ffl-sot-checkout' ), $name );
		}
		return '' !== $msg ? __( 'In-store pickup is not available for these items. Choose shipping to your dealer.', 'ffl-sot-checkout' ) : $msg;
	}

	/** Match the typed dealer to the imported ATF list (never required). */
	public static function dealer( array $summary, array $fields, string $fulfillment ): array {
		$typed = array(
			'name'    => (string) ( $fields['dealer_name'] ?? '' ),
			'license' => (string) ( $fields['dealer_license'] ?? '' ),
			'city'    => (string) ( $fields['dealer_city'] ?? '' ),
			'phone'   => (string) ( $fields['dealer_phone'] ?? '' ),
		);
		$out   = array(
			'typed'       => $typed,
			'record'      => null,
			'matched'     => false,
			'list_month'  => '',
			'state'       => '',
			'zip'         => '',
			'own_license' => false,
			'nfa'         => (bool) $summary['has_nfa'],
		);
		if ( 'dealer' !== $fulfillment || ! $summary['has_ffl'] ) {
			return $out;
		}
		$key = License::normalize( $typed['license'] );
		$own = License::normalize( (string) Settings::get( 'own_license' ) );
		if ( '' !== $own && '' !== $key && ( $own === $key || ( strlen( $key ) < 15 && License::short_parts( $key ) === License::short_parts( $own ) ) ) ) {
			$out['own_license'] = true;
		}
		$rec = Repository::find_by_license( $key );
		if ( $rec ) {
			$out['record']     = $rec;
			$out['matched']    = true;
			$out['list_month'] = Repository::list_month_label();
			$out['state']      = (string) $rec['premise_state'];
			$out['zip']        = (string) $rec['premise_zip'];
		} elseif ( preg_match( '/\b(\d{5})(?:-\d{4})?\s*$/', $typed['city'], $m ) ) {
			$out['zip'] = $m[1];
		}
		return $out;
	}

	/** Shipping state/zip of an order, falling back to billing. */
	private static function order_address( \WC_Order $order ): array {
		$state = $order->get_shipping_state() ? $order->get_shipping_state() : $order->get_billing_state();
		$zip   = $order->get_shipping_postcode() ? $order->get_shipping_postcode() : $order->get_billing_postcode();
		return array( (string) $state, (string) $zip );
	}

	/**
	 * Block checkout, while the order is built from the request.
	 *
	 * @param \WC_Order $order   Order.
	 * @param mixed     $request Request.
	 * @throws RouteException When the checkout must not proceed.
	 */
	public static function store_api_validate( $order, $request ): void {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$summary = Cart::order_summary( $order );
		if ( ! $summary['has_ffl'] && ! Restrictions::enabled() ) {
			return;
		}
		$fields          = Fields::from_request( $request, $order );
		$fulfillment     = TransferRates::order_fulfillment( $order );
		$fulfillment     = '' !== $fulfillment ? $fulfillment : Cart::chosen_fulfillment();
		[ $state, $zip ] = self::order_address( $order );
		$r               = self::evaluate( $summary, $fields, $summary['has_ffl'] ? $fulfillment : '', $state, $zip );
		if ( $r['errors'] ) {
			Restrictions::log( $r['restriction'], 'checkout' );
			throw new RouteException( 'ffl_sot_checkout_invalid', esc_html( implode( ' ', array_values( CheckoutRules::dedupe( $r['errors'] ) ) ) ), 400 );
		}
		Meta::record( $order, $summary, $fields, $fulfillment, $r['dealer'], $r['restriction'] );
		$order->save();
		/** This action is documented in src/Checkout/Validator.php, classic_save(). */
		do_action( 'ffl_sot_order_recorded', $order, $summary );
	}

	/**
	 * Block checkout, second guard from what was saved on the order.
	 *
	 * @param \WC_Order $order Order.
	 * @throws RouteException When the saved order fails validation.
	 */
	public static function store_api_recheck( $order ): void {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$summary = Cart::order_summary( $order );
		if ( ! $summary['has_ffl'] && ! Restrictions::enabled() ) {
			return;
		}
		$fields = Fields::from_request( null, $order );
		$saved  = (string) $order->get_meta( Meta::RESIDENCE );
		if ( '' === $fields['residence_state'] && '' !== $saved ) {
			$fields['residence_state'] = $saved;
		}
		[ $state, $zip ] = self::order_address( $order );
		$fulfillment     = TransferRates::order_fulfillment( $order );
		$r               = self::evaluate( $summary, $fields, $summary['has_ffl'] ? $fulfillment : '', $state, $zip );
		if ( $r['errors'] ) {
			Restrictions::log( $r['restriction'], 'checkout', $order->get_id() );
			$order->update_status( 'failed', __( 'FFL/SOT Checkout: order failed the server-side transfer check.', 'ffl-sot-checkout' ) );
			throw new RouteException( 'ffl_sot_checkout_invalid', esc_html( implode( ' ', array_values( CheckoutRules::dedupe( $r['errors'] ) ) ) ), 400 );
		}
		// The NFA box is hidden for carts without NFA items, but WooCommerce
		// still saves it as unchecked and prints "...: No" in the emails.
		if ( $summary['has_ffl'] && empty( $summary['has_nfa'] ) && '' !== (string) $order->get_meta( '_wc_other/' . Fields::NFA_ACK ) ) {
			$order->delete_meta_data( '_wc_other/' . Fields::NFA_ACK );
			$order->save();
		}
	}

	/**
	 * Classic checkout.
	 *
	 * @param array     $data   Posted data.
	 * @param \WP_Error $errors Errors.
	 */
	public static function classic_validate( $data, $errors ): void {
		$summary = Cart::summary();
		if ( ! $summary['has_ffl'] && ! Restrictions::enabled() ) {
			return;
		}
		$r = self::classic_eval( (array) $data, $summary );
		// The cart check (woocommerce_check_cart_items) already printed the
		// cart-level restriction notices; do not list the same message twice.
		$shown = array();
		if ( function_exists( 'wc_get_notices' ) ) {
			foreach ( (array) wc_get_notices( 'error' ) as $n ) {
				$shown[] = is_array( $n ) ? (string) ( $n['notice'] ?? '' ) : (string) $n;
			}
		}
		foreach ( CheckoutRules::dedupe( $r['errors'], $shown ) as $code => $msg ) {
			$errors->add( 'ffl_sot_' . $code, esc_html( $msg ) );
		}
		if ( ! empty( $r['restriction']['blocked'] ) && is_object( $errors ) && method_exists( $errors, 'remove' ) ) {
			// Payment methods are hidden on purpose while a rule blocks the cart,
			// so WooCommerce's "Invalid payment method" is noise here.
			$errors->remove( 'payment' );
		}
		if ( $r['errors'] ) {
			Restrictions::log( $r['restriction'], 'checkout' );
		}
	}

	private static function classic_eval( array $data, array $summary ): array {
		$fulfillment = '';
		foreach ( (array) ( $data['shipping_method'] ?? array() ) as $id ) {
			$k = TransferRates::kind_of_rate_id( (string) $id );
			if ( '' !== $k ) {
				$fulfillment = $k;
			}
		}
		$fulfillment      = '' !== $fulfillment ? $fulfillment : Cart::chosen_fulfillment();
		$ship             = ! empty( $data['ship_to_different_address'] );
		$state            = (string) ( $ship ? ( $data['shipping_state'] ?? '' ) : ( $data['billing_state'] ?? '' ) );
		$zip              = (string) ( $ship ? ( $data['shipping_postcode'] ?? '' ) : ( $data['billing_postcode'] ?? '' ) );
		$r                = self::evaluate( $summary, Fields::from_post(), $summary['has_ffl'] ? $fulfillment : '', $state, $zip );
		$r['fulfillment'] = $fulfillment;
		return $r;
	}

	/**
	 * Classic checkout: save the transfer record on the new order.
	 *
	 * @param \WC_Order $order Order.
	 * @param array     $data  Posted data.
	 */
	public static function classic_save( $order, $data ): void {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$summary = Cart::summary();
		if ( ! $summary['has_ffl'] && ! Restrictions::enabled() ) {
			return;
		}
		$r = self::classic_eval( (array) $data, $summary );
		Meta::record( $order, $summary, Fields::from_post(), $r['fulfillment'], $r['dealer'], $r['restriction'] );
		/**
		 * Fires after checkout saved the transfer record on a new order (block and classic checkout).
		 *
		 * The order is saved by WooCommerce after this hook on classic checkout, so
		 * write meta with update_meta_data() and call $order->save() yourself if needed.
		 *
		 * @since 0.2.2
		 *
		 * @param \WC_Order             $order   The new order.
		 * @param array<string,mixed> $summary Cart summary (has_ffl, has_nfa, ...).
		 */
		do_action( 'ffl_sot_order_recorded', $order, $summary );
	}
}
