<?php
/**
 * Customer-facing transfer notes: thank-you / view-order box, order emails,
 * and the My Account "Transfer status" page (status steps only).
 *
 * Pickup and dealer copy are never mixed.
 *
 * @package FflSotCheckout
 */

namespace FflSotCheckout\Orders;

use FflSotCheckout\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Customer views.
 */
final class Customer {

	public const ENDPOINT = 'transfer-status';

	public static function init(): void {
		add_action( 'woocommerce_thankyou', array( __CLASS__, 'thankyou' ), 5 );
		add_action( 'woocommerce_view_order', array( __CLASS__, 'thankyou' ), 5 );
		add_action( 'woocommerce_email_before_order_table', array( __CLASS__, 'email' ), 10, 4 );
		add_action( 'init', array( __CLASS__, 'endpoint' ) );
		add_filter( 'woocommerce_get_query_vars', array( __CLASS__, 'query_vars' ) );
		add_filter( 'woocommerce_account_menu_items', array( __CLASS__, 'menu' ) );
		add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', array( __CLASS__, 'account_page' ) );
	}

	/**
	 * Paragraphs for an order.
	 *
	 * @return string[]
	 */
	public static function lines( \WC_Order $order ): array {
		if ( ! Meta::is_transfer( $order ) ) {
			return array();
		}
		$nfa   = 'yes' === $order->get_meta( Meta::HAS_NFA );
		$f     = (string) $order->get_meta( Meta::FULFILLMENT );
		$email = sanitize_email( (string) Settings::get( 'documents_email' ) );
		$shop  = (string) Settings::get( 'shop_name' );
		$shop  = '' !== $shop ? $shop : get_bloginfo( 'name' );
		$out   = array();
		if ( 'dealer' === $f ) {
			$d    = Meta::dealer( $order );
			$name = $d ? $d['typed']['name'] : '';
			/* translators: %s: dealer name. */
			$out[] = $name ? sprintf( __( 'Your firearm items will ship to %s, your receiving dealer. You will complete the transfer paperwork and any background check with them.', 'ffl-sot-checkout' ), $name ) : __( 'Your firearm items will ship to your receiving dealer. You will complete the transfer paperwork and any background check with them.', 'ffl-sot-checkout' );
			if ( $email ) {
				/* translators: %s: email address. */
				$nfa_text = __( 'Please ask your dealer to email a copy of their FFL and proof of SOT status to %s. We ship once both are on file.', 'ffl-sot-checkout' );
				/* translators: %s: email address. */
				$ffl_text = __( 'Please ask your dealer to email a copy of their FFL to %s. We ship once it is on file.', 'ffl-sot-checkout' );
				$out[]    = sprintf( $nfa ? $nfa_text : $ffl_text, $email );
			} else {
				$out[] = __( 'We will contact your dealer for a copy of their license before shipping.', 'ffl-sot-checkout' );
			}
			if ( $nfa ) {
				$out[] = __( 'NFA items stay with the dealer until ATF approves the transfer. We will keep you updated.', 'ffl-sot-checkout' );
			}
		} else {
			/* translators: %s: shop name. */
			$out[] = sprintf( __( 'Your firearm items will be held at %s for in-store transfer. We will contact you when they are ready. Bring a valid government-issued photo ID.', 'ffl-sot-checkout' ), $shop );
			if ( $nfa ) {
				$out[] = __( 'NFA items cannot be released until ATF approves the transfer. We will walk you through each step.', 'ffl-sot-checkout' );
			}
		}
		/**
		 * Filter the customer transfer notes.
		 *
		 * @param string[]  $out   Paragraphs.
		 * @param \WC_Order $order Order.
		 */
		return (array) apply_filters( 'ffl_sot_customer_lines', $out, $order );
	}

	/** Dealer-written NFA checklist (pickup + NFA only). */
	private static function checklist( \WC_Order $order ): string {
		if ( 'yes' !== $order->get_meta( Meta::HAS_NFA ) || 'pickup' !== $order->get_meta( Meta::FULFILLMENT ) ) {
			return '';
		}
		return trim( (string) Settings::get( 'nfa_checklist' ) );
	}

	public static function thankyou( $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$lines = self::lines( $order );
		if ( ! $lines ) {
			return;
		}
		echo '<section class="ffl-sot-customer-box"><h2>' . esc_html__( 'About your transfer', 'ffl-sot-checkout' ) . '</h2>';
		foreach ( $lines as $l ) {
			echo '<p>' . esc_html( $l ) . '</p>';
		}
		$c = self::checklist( $order );
		if ( '' !== $c ) {
			echo '<h3>' . esc_html__( 'Your NFA checklist', 'ffl-sot-checkout' ) . '</h3>' . wp_kses_post( wpautop( $c ) );
		}
		echo '</section>';
	}

	public static function email( $order, $sent_to_admin, $plain_text, $email = null ): void {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		if ( $sent_to_admin ) {
			self::admin_email( $order, (bool) $plain_text, $email );
			return;
		}
		$id = is_object( $email ) && isset( $email->id ) ? (string) $email->id : '';
		if ( $id && ! in_array( $id, array( 'customer_processing_order', 'customer_on_hold_order', 'customer_completed_order', 'customer_invoice' ), true ) ) {
			return;
		}
		$lines = self::lines( $order );
		if ( ! $lines ) {
			return;
		}
		if ( $plain_text ) {
			echo "\n" . esc_html( strtoupper( __( 'About your transfer', 'ffl-sot-checkout' ) ) ) . "\n\n" . esc_html( implode( "\n\n", $lines ) ) . "\n\n";
			return;
		}
		echo '<h2>' . esc_html__( 'About your transfer', 'ffl-sot-checkout' ) . '</h2>';
		foreach ( $lines as $l ) {
			echo '<p>' . esc_html( $l ) . '</p>';
		}
	}

	/**
	 * Staff summary lines for an order (new-order email to the shop).
	 *
	 * @return string[]
	 */
	public static function staff_lines( \WC_Order $order ): array {
		if ( ! Meta::is_transfer( $order ) ) {
			return array();
		}
		$nfa   = 'yes' === $order->get_meta( Meta::HAS_NFA );
		$f     = (string) $order->get_meta( Meta::FULFILLMENT );
		$res   = (string) $order->get_meta( Meta::RESIDENCE );
		$out   = array();
		$out[] = ( 'pickup' === $f ? __( 'Fulfillment: in-store pickup / transfer', 'ffl-sot-checkout' ) : __( 'Fulfillment: ship to receiving dealer', 'ffl-sot-checkout' ) ) . ( $nfa ? ' · ' . __( 'NFA item', 'ffl-sot-checkout' ) : '' );
		$names = \FflSotCheckout\Settings::states();
		/* translators: %s: state name. */
		$out[] = sprintf( __( 'State of residence: %s', 'ffl-sot-checkout' ), '' !== $res ? ( $names[ $res ] ?? $res ) : '—' );
		$d     = Meta::dealer( $order );
		if ( 'dealer' === $f && $d ) {
			$t = $d['typed'];
			/* translators: 1: dealer name, 2: license, 3: city. */
			$out[] = sprintf( __( 'Receiving dealer: %1$s, FFL %2$s, %3$s', 'ffl-sot-checkout' ), $t['name'], $t['license'], $t['city'] );
			$out[] = ! empty( $d['matched'] ) ? __( 'Matched on the imported ATF list.', 'ffl-sot-checkout' ) : __( 'Not matched on the imported ATF list: verify the license before shipping.', 'ffl-sot-checkout' );
			$exp   = \FflSotCheckout\Core\License::expiry( (string) $t['license'] );
			if ( $exp && $exp['expired'] ) {
				$out[] = __( 'The license number shows an expired license.', 'ffl-sot-checkout' );
			}
			$out[] = Meta::on_file( (string) $t['license'] ) ? __( 'You already have this dealer\'s FFL copy on file.', 'ffl-sot-checkout' ) : __( 'FFL copy needed before shipping.', 'ffl-sot-checkout' );
			if ( $nfa ) {
				$out[] = __( 'SOT status is not on the ATF list: confirm it with the dealer.', 'ffl-sot-checkout' );
			}
		}
		return $out;
	}

	/**
	 * Transfer summary in the shop's new-order email.
	 *
	 * @param \WC_Order $order      Order.
	 * @param bool      $plain_text Plain-text email.
	 * @param mixed     $email      WC_Email.
	 */
	private static function admin_email( \WC_Order $order, bool $plain_text, $email ): void {
		$id = is_object( $email ) && isset( $email->id ) ? (string) $email->id : '';
		if ( $id && 'new_order' !== $id ) {
			return;
		}
		$lines = self::staff_lines( $order );
		if ( ! $lines ) {
			return;
		}
		if ( $plain_text ) {
			echo "\n" . esc_html( strtoupper( __( 'FFL / SOT transfer', 'ffl-sot-checkout' ) ) ) . "\n\n" . esc_html( implode( "\n", $lines ) ) . "\n\n";
			return;
		}
		echo '<h2>' . esc_html__( 'FFL / SOT transfer', 'ffl-sot-checkout' ) . '</h2><ul>';
		foreach ( $lines as $l ) {
			echo '<li>' . esc_html( $l ) . '</li>';
		}
		echo '</ul>';
	}

	public static function endpoint(): void {
		add_rewrite_endpoint( self::ENDPOINT, EP_ROOT | EP_PAGES );
		if ( get_option( 'ffl_sot_flush_rewrite' ) ) {
			delete_option( 'ffl_sot_flush_rewrite' );
			flush_rewrite_rules( false );
		}
	}

	public static function query_vars( array $vars ): array {
		$vars[ self::ENDPOINT ] = self::ENDPOINT;
		return $vars;
	}

	public static function menu( array $items ): array {
		$out = array();
		foreach ( $items as $k => $v ) {
			$out[ $k ] = $v;
			if ( 'orders' === $k ) {
				$out[ self::ENDPOINT ] = __( 'Transfer status', 'ffl-sot-checkout' );
			}
		}
		return isset( $out[ self::ENDPOINT ] ) ? $out : $out + array( self::ENDPOINT => __( 'Transfer status', 'ffl-sot-checkout' ) );
	}

	public static function account_page(): void {
		$orders = wc_get_orders(
			array(
				'customer_id' => get_current_user_id(),
				'limit'       => 20,
				'meta_key'    => Meta::HAS_FFL, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'  => 'yes', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		if ( ! $orders ) {
			echo '<p>' . esc_html__( 'You have no firearm transfers in progress.', 'ffl-sot-checkout' ) . '</p>';
			return;
		}
		foreach ( $orders as $order ) {
			$steps = Meta::steps( 'yes' === $order->get_meta( Meta::HAS_NFA ), (string) $order->get_meta( Meta::FULFILLMENT ) );
			$cur   = (string) $order->get_meta( Meta::STATUS );
			$pos   = array_search( $cur, array_keys( $steps ), true );
			$pos   = false === $pos ? 0 : $pos;
			/* translators: %s: order number. */
			echo '<section class="ffl-sot-tracker"><h3>' . esc_html( sprintf( __( 'Order #%s', 'ffl-sot-checkout' ), $order->get_order_number() ) ) . '</h3><ol>';
			$i = 0;
			foreach ( $steps as $label ) {
				$cls = $i < $pos ? 'done' : ( $i === $pos ? 'current' : 'todo' );
				echo '<li class="ffl-sot-step ffl-sot-step--' . esc_attr( $cls ) . '">' . esc_html( $label ) . '</li>';
				++$i;
			}
			echo '</ol></section>';
		}
	}
}
