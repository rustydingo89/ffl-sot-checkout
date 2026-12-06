<?php
/**
 * Order transfer record. HPOS-safe: only WC_Order meta APIs are used.
 *
 * @package FflSotCheckout
 */

namespace FflSotCheckout\Orders;

use FflSotCheckout\Core\License;

defined( 'ABSPATH' ) || exit;

/**
 * Order meta keys and helpers.
 */
final class Meta {

	public const HAS_FFL     = '_ffl_sot_has_ffl';
	public const HAS_NFA     = '_ffl_sot_has_nfa';
	public const RESIDENCE   = '_ffl_sot_residence_state';
	public const FULFILLMENT = '_ffl_sot_fulfillment';
	public const DEALER      = '_ffl_sot_dealer';
	public const FFL_COPY    = '_ffl_sot_ffl_copy_received';
	public const SOT_COPY    = '_ffl_sot_sot_copy_received';
	public const STATUS      = '_ffl_sot_transfer_status';
	public const CHECK       = '_ffl_sot_restriction_check';

	/** Transfer status steps shown to the customer (status only, no paperwork details). */
	public static function steps( bool $nfa, string $fulfillment ): array {
		$steps = array(
			'received' => __( 'Order received', 'ffl-sot-checkout' ),
		);
		if ( 'dealer' === $fulfillment ) {
			$steps['dealer_confirmed'] = __( 'Receiving dealer confirmed', 'ffl-sot-checkout' );
		}
		if ( $nfa ) {
			$steps['nfa_submitted'] = __( 'Transfer application submitted', 'ffl-sot-checkout' );
			$steps['nfa_approved']  = __( 'Transfer approved', 'ffl-sot-checkout' );
		}
		if ( 'dealer' === $fulfillment ) {
			$steps['shipped']   = __( 'Shipped to your dealer', 'ffl-sot-checkout' );
			$steps['completed'] = __( 'Delivered to your dealer', 'ffl-sot-checkout' );
		} else {
			$steps['ready']     = __( 'Ready for in-store transfer', 'ffl-sot-checkout' );
			$steps['completed'] = __( 'Transferred', 'ffl-sot-checkout' );
		}
		return $steps;
	}

	public static function is_transfer( \WC_Order $order ): bool {
		return 'yes' === $order->get_meta( self::HAS_FFL );
	}

	/**
	 * Save the checkout's transfer record on the order (caller saves the order).
	 */
	public static function record( \WC_Order $order, array $summary, array $fields, string $fulfillment, array $dealer, array $restriction ): void {
		$order->update_meta_data( self::HAS_FFL, $summary['has_ffl'] ? 'yes' : 'no' );
		$order->update_meta_data( self::HAS_NFA, $summary['has_nfa'] ? 'yes' : 'no' );
		$order->update_meta_data(
			self::CHECK,
			array(
				'time'    => time(),
				'blocked' => (bool) $restriction['blocked'],
				'rules'   => count( \FflSotCheckout\Restrictions\Service::rules() ),
				'version' => FFL_SOT_VERSION,
			)
		);
		if ( ! $summary['has_ffl'] ) {
			return;
		}
		$order->update_meta_data( self::RESIDENCE, (string) ( $fields['residence_state'] ?? '' ) );
		$order->update_meta_data( self::FULFILLMENT, $fulfillment );
		if ( 'dealer' === $fulfillment ) {
			$dealer['typed']['license'] = License::is_plausible( $dealer['typed']['license'] ) && 15 === strlen( License::normalize( $dealer['typed']['license'] ) )
				? License::format( License::normalize( $dealer['typed']['license'] ) )
				: $dealer['typed']['license'];
			unset( $dealer['own_license'] );
			$order->update_meta_data( self::DEALER, $dealer );
		}
		if ( '' === (string) $order->get_meta( self::STATUS ) ) {
			$order->update_meta_data( self::STATUS, 'received' );
		}
	}

	/** Dealer record on an order, or null. */
	public static function dealer( \WC_Order $order ): ?array {
		$d = $order->get_meta( self::DEALER );
		return is_array( $d ) ? $d : null;
	}

	/* ----- Dealer FFL copies on file ----- */

	public const ON_FILE_OPTION = 'ffl_sot_ffl_on_file';

	/** Library key: the full normalized license number (a renewed license needs a new copy). */
	public static function on_file_key( string $license ): string {
		return License::normalize( $license );
	}

	/** @return array<string,array{order:int,time:int}> */
	public static function on_file_all(): array {
		$v = get_option( self::ON_FILE_OPTION, array() );
		return is_array( $v ) ? $v : array();
	}

	/** On-file record for a license, or null (an expired license never counts). */
	public static function on_file( string $license ): ?array {
		$k = self::on_file_key( $license );
		if ( 15 !== strlen( $k ) ) {
			return null;
		}
		$all = self::on_file_all();
		if ( ! isset( $all[ $k ] ) ) {
			return null;
		}
		$exp = License::expiry( $k );
		if ( $exp && $exp['expired'] ) {
			return null;
		}
		return $all[ $k ];
	}

	/** Remember (or forget) that the shop holds a copy of this dealer's FFL. */
	public static function set_on_file( string $license, int $order_id, bool $on ): void {
		$k = self::on_file_key( $license );
		if ( 15 !== strlen( $k ) ) {
			return;
		}
		$all = self::on_file_all();
		if ( $on ) {
			$all[ $k ] = array(
				'order' => $order_id,
				'time'  => time(),
			);
		} elseif ( isset( $all[ $k ] ) && (int) $all[ $k ]['order'] === $order_id ) {
			unset( $all[ $k ] );
		}
		update_option( self::ON_FILE_OPTION, $all, false );
	}
}
