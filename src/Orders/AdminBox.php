<?php
/**
 * "FFL / SOT transfer" box on the order edit screen (HPOS and legacy).
 *
 * @package FflSotCheckout
 */

namespace FflSotCheckout\Orders;

use FflSotCheckout\Core\License;
use FflSotCheckout\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Admin order box.
 */
final class AdminBox {

	public const EZCHECK = 'https://fflezcheck.atf.gov/FFLEzCheck/';

	public static function init(): void {
		add_action( 'add_meta_boxes', array( __CLASS__, 'register' ) );
		add_action( 'woocommerce_process_shop_order_meta', array( __CLASS__, 'save' ), 50 );
	}

	public static function register(): void {
		$screens = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}
		foreach ( array_unique( $screens ) as $screen ) {
			add_meta_box( 'ffl-sot-transfer', __( 'FFL / SOT transfer', 'ffl-sot-checkout' ), array( __CLASS__, 'render' ), $screen, 'normal', 'high' );
		}
	}

	/** @param \WP_Post|\WC_Order $obj Post or order. */
	public static function render( $obj ): void {
		$order = $obj instanceof \WC_Order ? $obj : wc_get_order( $obj->ID ?? 0 );
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		if ( ! Meta::is_transfer( $order ) ) {
			echo '<p>' . esc_html__( 'No FFL items on this order.', 'ffl-sot-checkout' ) . '</p>';
			self::check_line( $order );
			return;
		}
		$nfa    = 'yes' === $order->get_meta( Meta::HAS_NFA );
		$f      = (string) $order->get_meta( Meta::FULFILLMENT );
		$dealer = Meta::dealer( $order );
		$res    = (string) $order->get_meta( Meta::RESIDENCE );
		wp_nonce_field( 'ffl_sot_order_box', 'ffl_sot_order_nonce' );

		echo '<div class="ffl-sot-admin-box">';
		echo '<p><strong>' . esc_html__( 'Fulfillment:', 'ffl-sot-checkout' ) . '</strong> ' . esc_html( 'pickup' === $f ? __( 'In-store pickup / transfer', 'ffl-sot-checkout' ) : __( 'Ship to receiving dealer', 'ffl-sot-checkout' ) );
		echo $nfa ? ' <mark class="ffl-sot-pill ffl-sot-pill--nfa">NFA</mark>' : '';
		echo '<br><strong>' . esc_html__( 'State of residence:', 'ffl-sot-checkout' ) . '</strong> ' . esc_html( $res ? ( Settings::states()[ $res ] ?? $res ) . ' (' . $res . ')' : '—' ) . '</p>';

		if ( 'dealer' === $f && $dealer ) {
			$t = $dealer['typed'];
			echo '<h4>' . esc_html__( 'Receiving dealer (as entered)', 'ffl-sot-checkout' ) . '</h4><p>' . esc_html( $t['name'] ) . '<br>' . esc_html( $t['license'] ) . '<br>' . esc_html( $t['city'] ) . ( $t['phone'] ? '<br>' . esc_html( $t['phone'] ) : '' ) . '</p>';
			if ( ! empty( $dealer['matched'] ) && is_array( $dealer['record'] ) ) {
				$r = $dealer['record'];
				/* translators: 1: list month, 2: license type. */
				$atf_text = __( 'Matched on the ATF list (%1$s), type %2$s:', 'ffl-sot-checkout' );
				/* translators: %s: license type. */
				$own_text = __( 'Matched on your imported dealer list, type %s:', 'ffl-sot-checkout' );
				$head     = $dealer['list_month'] ? sprintf( $atf_text, $dealer['list_month'], $r['type'] ) : sprintf( $own_text, $r['type'] );
				echo '<p class="ffl-sot-ok">✔ ' . esc_html( $head ) . '<br>' . esc_html( $r['name'] . ' — ' . $r['street'] . ', ' . $r['city'] . ', ' . $r['state'] . ' ' . $r['zip'] ) . '</p>';
			} else {
				echo '<p class="ffl-sot-warn">' . esc_html__( 'Not matched on the imported ATF list. Verify the license before shipping.', 'ffl-sot-checkout' ) . '</p>';
			}
			self::expiry_line( (string) $t['license'] );
			$on_file = Meta::on_file( (string) $t['license'] );
			if ( $on_file && 'yes' !== $order->get_meta( Meta::FFL_COPY ) && (int) $on_file['order'] !== $order->get_id() ) {
				$prev = wc_get_order( (int) $on_file['order'] );
				echo '<p class="ffl-sot-ok">✔ ' . esc_html(
					sprintf(
						/* translators: 1: order number, 2: date. */
						__( 'You already have this dealer\'s FFL copy on file (marked on order #%1$s, %2$s). Tick the box below if it is still current.', 'ffl-sot-checkout' ),
						$prev ? $prev->get_order_number() : (string) $on_file['order'],
						wp_date( get_option( 'date_format' ), (int) $on_file['time'] )
					)
				) . '</p>';
			}
			echo '<p><a class="button" target="_blank" rel="noopener noreferrer" href="' . esc_url( self::EZCHECK ) . '">' . esc_html__( 'Verify with ATF FFL eZ Check', 'ffl-sot-checkout' ) . '</a></p>';
			if ( $nfa ) {
				echo '<p class="ffl-sot-warn">' . esc_html__( 'SOT status is not on the ATF list. Confirm the dealer\'s SOT before shipping an NFA item.', 'ffl-sot-checkout' ) . '</p>';
			}
			self::checkbox( Meta::FFL_COPY, __( 'Copy of dealer FFL on file', 'ffl-sot-checkout' ), $order );
			if ( $nfa ) {
				self::checkbox( Meta::SOT_COPY, __( 'Dealer SOT confirmed / on file', 'ffl-sot-checkout' ), $order );
			}
		}

		$cur = (string) $order->get_meta( Meta::STATUS );
		echo '<p><label for="ffl_sot_status"><strong>' . esc_html__( 'Transfer status (shown to the customer)', 'ffl-sot-checkout' ) . '</strong></label><br><select id="ffl_sot_status" name="ffl_sot_status">';
		foreach ( Meta::steps( $nfa, $f ) as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $cur, $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select><br><label><input type="checkbox" name="ffl_sot_notify" value="yes"> ' . esc_html__( 'Email the customer when the transfer status changes', 'ffl-sot-checkout' ) . '</label></p>';
		self::check_line( $order );
		echo '</div>';
	}

	/** Decoded expiration from the license number, with a warning when expired or close. */
	public static function expiry_line( string $license ): void {
		$e = License::expiry( $license );
		if ( ! $e ) {
			if ( 15 === strlen( License::normalize( $license ) ) ) {
				echo '<p class="ffl-sot-warn">' . esc_html__( 'The expiration code in this license number is not valid (expected a digit and a letter A–M without I). Check the number.', 'ffl-sot-checkout' ) . '</p>';
			}
			return;
		}
		$when = wp_date( 'F Y', gmmktime( 12, 0, 0, $e['month'], 1, $e['year'] ) );
		if ( $e['expired'] ) {
			/* translators: %s: month and year. */
			echo '<p class="ffl-sot-warn">' . esc_html( sprintf( __( 'License number says it expired on the 1st of %s. Ask the dealer for a current license or a renewal letter before you ship.', 'ffl-sot-checkout' ), $when ) ) . '</p>';
		} elseif ( $e['days_left'] <= 60 ) {
			/* translators: 1: month and year, 2: days. */
			echo '<p class="ffl-sot-warn">' . esc_html( sprintf( __( 'License number says it expires on the 1st of %1$s (in %2$d days).', 'ffl-sot-checkout' ), $when, $e['days_left'] ) ) . '</p>';
		} else {
			/* translators: %s: month and year. */
			echo '<p class="description">' . esc_html( sprintf( __( 'License number says it expires on the 1st of %s.', 'ffl-sot-checkout' ), $when ) ) . '</p>';
		}
	}

	private static function check_line( \WC_Order $order ): void {
		$c = $order->get_meta( Meta::CHECK );
		if ( is_array( $c ) && ! empty( $c['time'] ) ) {
			echo '<p class="description">' . esc_html(
				sprintf(
					/* translators: 1: date/time, 2: rule count. */
					__( 'Server-side checks passed at checkout on %1$s (%2$d restriction rules active).', 'ffl-sot-checkout' ),
					wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $c['time'] ),
					(int) $c['rules']
				)
			) . '</p>';
		}
		if ( Settings::yes( 'grok_enabled' ) && Settings::api_key() && Meta::is_transfer( $order ) ) {
			$url = wp_nonce_url( admin_url( 'admin-post.php?action=ffl_sot_explain_order&order_id=' . $order->get_id() ), 'ffl_sot_explain_order_' . $order->get_id() );
			echo '<p><a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Explain transfer checks with Grok (private note)', 'ffl-sot-checkout' ) . '</a></p>';
		}
	}

	private static function checkbox( string $key, string $label, \WC_Order $order ): void {
		$name = 'ffl_sot_' . trim( $key, '_' );
		echo '<p><label><input type="checkbox" name="' . esc_attr( $name ) . '" value="yes"' . checked( 'yes', $order->get_meta( $key ), false ) . '> ' . esc_html( $label ) . '</label></p>';
	}

	public static function save( $order_id ): void {
		if ( ! isset( $_POST['ffl_sot_order_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ffl_sot_order_nonce'] ) ), 'ffl_sot_order_box' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order || ! Meta::is_transfer( $order ) ) {
			return;
		}
		$dealer = Meta::dealer( $order );
		foreach ( array( Meta::FFL_COPY, Meta::SOT_COPY ) as $key ) {
			$name = 'ffl_sot_' . trim( $key, '_' );
			$on   = isset( $_POST[ $name ] );
			if ( Meta::FFL_COPY === $key && $dealer && ( 'yes' === $order->get_meta( $key ) ) !== $on ) {
				Meta::set_on_file( (string) ( $dealer['typed']['license'] ?? '' ), $order->get_id(), $on );
			}
			$order->update_meta_data( $key, $on ? 'yes' : 'no' );
		}
		$steps = Meta::steps( 'yes' === $order->get_meta( Meta::HAS_NFA ), (string) $order->get_meta( Meta::FULFILLMENT ) );
		$new   = isset( $_POST['ffl_sot_status'] ) ? sanitize_key( wp_unslash( $_POST['ffl_sot_status'] ) ) : '';
		$old   = (string) $order->get_meta( Meta::STATUS );
		if ( isset( $steps[ $new ] ) && $new !== $old ) {
			$order->update_meta_data( Meta::STATUS, $new );
			$status_change = array( $new, $old );
			$notify        = isset( $_POST['ffl_sot_notify'] );
			/* translators: %s: status label. */
			$order->add_order_note( sprintf( __( 'Transfer status: %s', 'ffl-sot-checkout' ), $steps[ $new ] ), $notify ? 1 : 0, true );
		}
		$order->save();
		if ( isset( $status_change ) ) {
			/**
			 * Fires after staff changed the transfer status of an order in the transfer box.
			 *
			 * @since 0.2.2
			 *
			 * @param \WC_Order $order The order (saved).
			 * @param string   $new   New status key.
			 * @param string   $old   Previous status key.
			 */
			do_action( 'ffl_sot_transfer_status_changed', $order, $status_change[0], $status_change[1] );
		}
	}

	/** For templates/tests. */
	public static function format_license( string $l ): string {
		$k = License::normalize( $l );
		return 15 === strlen( $k ) ? License::format( $k ) : $l;
	}
}
