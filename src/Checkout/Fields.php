<?php
/**
 * Transfer checkout fields for block and classic checkout.
 *
 * Block checkout: WooCommerce additional checkout fields with conditional
 * visibility / required rules that read the `fflsot` Store API cart flags.
 * Classic checkout: the same fields printed after the order notes, only when
 * the cart holds an FFL item.
 *
 * @package FflSotCheckout
 */

namespace FflSotCheckout\Checkout;

use FflSotCheckout\Cart;
use FflSotCheckout\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Field registration and collection.
 */
final class Fields {

	public const RESIDENCE = 'ffl-sot/residence-state';
	public const ELIGIBLE  = 'ffl-sot/eligibility';
	public const NFA_ACK   = 'ffl-sot/nfa-ack';
	public const D_NAME    = 'ffl-sot/dealer-name';
	public const D_LICENSE = 'ffl-sot/dealer-license';
	public const D_CITY    = 'ffl-sot/dealer-city';
	public const D_PHONE   = 'ffl-sot/dealer-phone';

	/** Block field id => normalized key. */
	public const MAP = array(
		self::RESIDENCE => 'residence_state',
		self::ELIGIBLE  => 'eligibility',
		self::NFA_ACK   => 'nfa_ack',
		self::D_NAME    => 'dealer_name',
		self::D_LICENSE => 'dealer_license',
		self::D_CITY    => 'dealer_city',
		self::D_PHONE   => 'dealer_phone',
	);

	public static function init(): void {
		add_action( 'woocommerce_init', array( __CLASS__, 'register_block_fields' ), 20 );
		add_action( 'woocommerce_after_order_notes', array( __CLASS__, 'classic_fields' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/** Plugin field key => setting that turns it on. */
	public const TOGGLES = array(
		'residence_state' => 'field_residence',
		'eligibility'     => 'field_eligibility',
		'nfa_ack'         => 'field_nfa_ack',
	);

	/** Whether the plugin shows its own copy of a field. Dealer fields are always shown. */
	public static function enabled( string $key ): bool {
		if ( ! isset( self::TOGGLES[ $key ] ) ) {
			return true;
		}
		return 'no' !== Settings::get( self::TOGGLES[ $key ] );
	}

	/**
	 * Store's own fields to read when a plugin field is turned off.
	 *
	 * Filter ffl_sot_checkout_field_map returns, per plugin field key
	 * (residence_state, eligibility, nfa_ack):
	 *   'classic' => POST field name on classic checkout,
	 *   'block'   => additional checkout field id on block checkout,
	 *   'meta'    => order meta key (either checkout).
	 * A plain string is used for all three.
	 *
	 * @return array<string,array{classic:string,block:string,meta:string}>
	 */
	public static function field_map(): array {
		/**
		 * Filters the mapping from plugin checkout fields to the store's own fields.
		 *
		 * @param array<string,string|array<string,string>> $map Field map.
		 */
		$raw = apply_filters( 'ffl_sot_checkout_field_map', array() );
		$out = array();
		foreach ( is_array( $raw ) ? $raw : array() as $key => $m ) {
			if ( ! isset( self::TOGGLES[ $key ] ) ) {
				continue;
			}
			if ( is_string( $m ) ) {
				$m = array(
					'classic' => $m,
					'block'   => $m,
					'meta'    => $m,
				);
			}
			if ( is_array( $m ) ) {
				$out[ $key ] = array(
					'classic' => (string) ( $m['classic'] ?? '' ),
					'block'   => (string) ( $m['block'] ?? '' ),
					'meta'    => (string) ( $m['meta'] ?? '' ),
				);
			}
		}
		return $out;
	}

	/** True when a turned-off field is mapped to one of the store's own fields. */
	public static function mapped( string $key ): bool {
		$m = self::field_map()[ $key ] ?? null;
		return is_array( $m ) && ( '' !== $m['classic'] || '' !== $m['block'] || '' !== $m['meta'] );
	}

	/**
	 * Fields whose own validation is skipped: turned off and not mapped.
	 *
	 * @return array<string,bool>
	 */
	public static function skipped(): array {
		$skip = array();
		foreach ( array_keys( self::TOGGLES ) as $key ) {
			if ( ! self::enabled( $key ) && ! self::mapped( $key ) ) {
				$skip[ $key ] = true;
			}
		}
		return $skip;
	}

	/** Read a mapped value for a turned-off field, or null when not mapped. */
	private static function mapped_value( string $key, string $which, array $raw, ?\WC_Order $order ) {
		if ( self::enabled( $key ) || ! self::mapped( $key ) ) {
			return null;
		}
		$m   = self::field_map()[ $key ];
		$src = '' !== $m[ $which ] ? $m[ $which ] : $m['meta'];
		if ( '' !== $m[ $which ] && isset( $raw[ $m[ $which ] ] ) ) {
			return $raw[ $m[ $which ] ];
		}
		if ( $order ) {
			foreach ( array_filter( array( $m['meta'], '' !== $m['block'] ? '_wc_other/' . $m['block'] : '' ) ) as $meta_key ) {
				$v = $order->get_meta( $meta_key );
				if ( '' !== $v && null !== $v ) {
					return $v;
				}
			}
		}
		if ( 'residence_state' === $key && in_array( $src, array( 'billing_state', 'shipping_state' ), true ) ) {
			if ( $order ) {
				return 'shipping_state' === $src && $order->get_shipping_state() ? $order->get_shipping_state() : $order->get_billing_state();
			}
			$ship = ! empty( $raw['ship_to_different_address'] );
			if ( 'shipping_state' === $src && $ship && isset( $raw['shipping_state'] ) ) {
				return $raw['shipping_state'];
			}
			return $raw['billing_state'] ?? '';
		}
		return '';
	}

	/** JSON-schema rule: cart.extensions.fflsot.<prop> === $value. */

	public static function when( string $prop, $value ): array {
		return array(
			'cart' => array(
				'properties' => array(
					'extensions' => array(
						'properties' => array(
							Cart::NS => array(
								'properties' => array(
									$prop => array( 'const' => $value ),
								),
							),
						),
					),
				),
			),
		);
	}

	private static function state_options(): array {
		$opts = array();
		foreach ( Settings::states() as $code => $label ) {
			$opts[] = array(
				'value' => (string) $code,
				'label' => html_entity_decode( (string) $label ),
			);
		}
		return $opts;
	}

	public static function register_block_fields(): void {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}
		$no_ffl    = self::when( 'has_ffl', false );
		$ffl       = self::when( 'has_ffl', true );
		$no_dealer = self::when( 'show_dealer', false );

		if ( self::enabled( 'residence_state' ) ) {
			woocommerce_register_additional_checkout_field(
				array(
					'id'       => self::RESIDENCE,
					'label'    => __( 'State of residence', 'ffl-sot-checkout' ),
					'location' => 'order',
					'type'     => 'select',
					'options'  => self::state_options(),
					'required' => $ffl,
					'hidden'   => $no_ffl,
				)
			);
		}
		$dealer          = array(
			self::D_NAME    => __( 'Receiving dealer name', 'ffl-sot-checkout' ),
			self::D_LICENSE => __( 'Dealer FFL number', 'ffl-sot-checkout' ),
			self::D_CITY    => __( 'Dealer city, state', 'ffl-sot-checkout' ),
			self::D_PHONE   => __( 'Dealer phone', 'ffl-sot-checkout' ),
		);
		$dealer_required = self::when( 'show_dealer', true );
		foreach ( $dealer as $id => $label ) {
			woocommerce_register_additional_checkout_field(
				array(
					'id'       => $id,
					'label'    => $label,
					'location' => 'order',
					'type'     => 'text',
					'required' => self::D_PHONE === $id ? false : $dealer_required,
					'hidden'   => $no_dealer,
				)
			);
		}
		if ( self::enabled( 'eligibility' ) ) {
			woocommerce_register_additional_checkout_field(
				array(
					'id'       => self::ELIGIBLE,
					'label'    => (string) Settings::get( 'eligibility_text' ),
					'location' => 'order',
					'type'     => 'checkbox',
					'required' => $ffl,
					'hidden'   => $no_ffl,
				)
			);
		}
		if ( self::enabled( 'nfa_ack' ) ) {
			woocommerce_register_additional_checkout_field(
				array(
					'id'       => self::NFA_ACK,
					'label'    => (string) Settings::get( 'nfa_ack_text' ),
					'location' => 'order',
					'type'     => 'checkbox',
					'required' => self::when( 'has_nfa', true ),
					'hidden'   => self::when( 'has_nfa', false ),
				)
			);
		}
	}

	/** Classic checkout fields (only rendered for FFL carts). */
	public static function classic_fields( $checkout ): void {
		$s = Cart::summary();
		if ( ! $s['has_ffl'] ) {
			return;
		}
		$v = static fn( $k ) => $checkout instanceof \WC_Checkout ? $checkout->get_value( $k ) : '';
		echo '<div id="ffl-sot-classic" class="ffl-sot-classic"><h3>' . esc_html__( 'Firearm / NFA transfer', 'ffl-sot-checkout' ) . '</h3>';
		if ( self::enabled( 'residence_state' ) ) {
			woocommerce_form_field(
				'ffl_sot_residence_state',
				array(
					'type'     => 'select',
					'label'    => __( 'State of residence', 'ffl-sot-checkout' ),
					'required' => true,
					'options'  => array( '' => __( 'Select…', 'ffl-sot-checkout' ) ) + Settings::states(),
				),
				$v( 'ffl_sot_residence_state' )
			);
		}
		echo '<div class="ffl-sot-classic-dealer" data-ffl-sot-dealer-fields>';
		foreach ( array(
			'ffl_sot_dealer_name'    => __( 'Receiving dealer name', 'ffl-sot-checkout' ),
			'ffl_sot_dealer_license' => __( 'Dealer FFL number', 'ffl-sot-checkout' ),
			'ffl_sot_dealer_city'    => __( 'Dealer city, state', 'ffl-sot-checkout' ),
			'ffl_sot_dealer_phone'   => __( 'Dealer phone', 'ffl-sot-checkout' ),
		) as $k => $label ) {
			woocommerce_form_field(
				$k,
				array(
					'type'  => 'text',
					'label' => $label,
				),
				$v( $k )
			);
		}
		echo '</div>';
		if ( self::enabled( 'eligibility' ) ) {
			woocommerce_form_field(
				'ffl_sot_eligibility',
				array(
					'type'     => 'checkbox',
					'label'    => (string) Settings::get( 'eligibility_text' ),
					'required' => true,
				),
				$v( 'ffl_sot_eligibility' )
			);
		}
		if ( $s['has_nfa'] && self::enabled( 'nfa_ack' ) ) {
			woocommerce_form_field(
				'ffl_sot_nfa_ack',
				array(
					'type'     => 'checkbox',
					'label'    => (string) Settings::get( 'nfa_ack_text' ),
					'required' => true,
				),
				$v( 'ffl_sot_nfa_ack' )
			);
		}
		echo '</div>';
	}

	/**
	 * Normalized field values from a Store API request (falls back to order meta).
	 *
	 * @param mixed     $request WP_REST_Request.
	 * @param \WC_Order $order   Order.
	 */
	public static function from_request( $request, ?\WC_Order $order = null ): array {
		$raw = array();
		if ( is_object( $request ) && method_exists( $request, 'get_param' ) ) {
			$raw = (array) $request->get_param( 'additional_fields' );
		}
		$out = array();
		foreach ( self::MAP as $id => $key ) {
			$val = $raw[ $id ] ?? null;
			if ( null === $val && $order ) {
				$val = $order->get_meta( '_wc_other/' . $id );
			}
			$mapped = self::mapped_value( $key, 'block', $raw, $order );
			if ( null !== $mapped ) {
				$val = $mapped;
			}
			$out[ $key ] = self::clean( $key, $val );
		}
		return $out;
	}

	/** Normalized field values from the classic checkout POST. */
	public static function from_post(): array {
		$out = array();
		// Nonce verified by WooCommerce's checkout handler.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		foreach ( self::MAP as $key ) {
			$name   = 'ffl_sot_' . $key;
			$val    = isset( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$mapped = self::mapped_value( $key, 'classic', wp_unslash( $_POST ), null ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput, WordPress.Security.NonceVerification.Missing
			if ( null !== $mapped ) {
				$val = is_array( $mapped ) ? '' : sanitize_text_field( (string) $mapped );
			}
			$out[ $key ] = self::clean( $key, $val );
		}
		// phpcs:enable
		return $out;
	}

	private static function clean( string $key, $val ) {
		if ( in_array( $key, array( 'eligibility', 'nfa_ack' ), true ) ) {
			return ! empty( $val ) && 'false' !== $val && '0' !== $val;
		}
		$s = sanitize_text_field( (string) $val );
		return 'residence_state' === $key ? strtoupper( $s ) : $s;
	}

	public static function assets(): void {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_order_received_page() ) {
			return;
		}
		wp_enqueue_style( 'ffl-sot-checkout', FFL_SOT_URL . 'assets/css/checkout.css', array(), FFL_SOT_VERSION );
		wp_enqueue_script( 'ffl-sot-checkout', FFL_SOT_URL . 'assets/js/checkout.js', array(), FFL_SOT_VERSION, true );
		wp_localize_script(
			'ffl-sot-checkout',
			'FFL_SOT',
			array(
				'endpoint'  => esc_url_raw( rest_url( 'ffl-sot/v1/dealers' ) ),
				'ready'     => \FflSotCheckout\Dealers\Repository::ready(),
				'listMonth' => \FflSotCheckout\Dealers\Repository::list_month_label(),
				'homeState' => Settings::home_state(),
				'fields'    => array(
					'name'    => self::D_NAME,
					'license' => self::D_LICENSE,
					'city'    => self::D_CITY,
					'phone'   => self::D_PHONE,
				),
				'i18n'      => array(
					'title'      => __( 'Find your receiving dealer', 'ffl-sot-checkout' ),
					'zip'        => __( 'ZIP code', 'ffl-sot-checkout' ),
					'within'     => __( 'Within', 'ffl-sot-checkout' ),
					'search'     => __( 'Find dealers', 'ffl-sot-checkout' ),
					'searching'  => __( 'Searching…', 'ffl-sot-checkout' ),
					'select'     => __( 'Select', 'ffl-sot-checkout' ),
					'selected'   => __( 'Selected', 'ffl-sot-checkout' ),
					'change'     => __( 'Change dealer', 'ffl-sot-checkout' ),
					'manual'     => __( 'Can\'t find your dealer? Enter their details in the dealer fields.', 'ffl-sot-checkout' ),
					'badZip'     => __( 'Enter a 5-digit ZIP code.', 'ffl-sot-checkout' ),
					'failed'     => __( 'Search failed. You can still enter your dealer by hand.', 'ffl-sot-checkout' ),
					'notReady'   => __( 'The dealer finder is not available right now. Enter your dealer by hand.', 'ffl-sot-checkout' ),
					/* translators: 1: result count, 2: radius in miles. */
					'found'      => __( '%1$s dealers within %2$s miles, closest first.', 'ffl-sot-checkout' ),
					/* translators: %s: radius in miles. */
					'foundOne'   => __( '1 dealer within %s miles.', 'ffl-sot-checkout' ),
					/* translators: %s: radius in miles. */
					'none'       => __( 'No dealers found within %s miles. Try a wider radius.', 'ffl-sot-checkout' ),
					'sotNote'    => __( 'NFA item: your dealer must have Special Occupational Tax (SOT) status. SOT status is not on the ATF list, so it is confirmed with the dealer before we ship.', 'ffl-sot-checkout' ),
					'sotBadge'   => __( 'SOT status is not on the ATF list', 'ffl-sot-checkout' ),
					/* translators: %s: month and year. */
					'listSource' => __( 'Source: ATF Federal Firearms Licensee list, %s.', 'ffl-sot-checkout' ),
					'miles'      => __( 'mi', 'ffl-sot-checkout' ),
				),
			)
		);
	}
}
