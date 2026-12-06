<?php
/**
 * Grok tool (b): plain-English explanation of a blocked cart or of an
 * order's transfer checks, for the admin.
 *
 * Input is the anonymous block-log entry (rule ids, classes, states, ZIP3,
 * fulfillment, product names) plus the definitions of the matched rules, or
 * the order's non-personal transfer facts. Never names, addresses, emails,
 * phone numbers or license numbers.
 *
 * @package FflSotCheckout
 */

namespace FflSotCheckout\Grok;

use FflSotCheckout\Core\GrokParser;
use FflSotCheckout\Orders\Meta;
use FflSotCheckout\Restrictions\Service as Restrictions;
use FflSotCheckout\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Explain tool.
 */
final class Explain {

	public const OPTION = 'ffl_sot_grok_explanations';

	public static function init(): void {
		add_action( 'admin_post_ffl_sot_explain_block', array( __CLASS__, 'handle_block' ) );
		add_action( 'admin_post_ffl_sot_explain_order', array( __CLASS__, 'handle_order' ) );
	}

	public static function instructions(): string {
		return "You explain a WooCommerce firearms store's own checkout rules to the store admin.\n"
			. "You get a JSON record of one checkout check: which store-defined rules matched, the product classes involved, destination and residence states, and how the items were to be fulfilled (door, dealer or pickup).\n"
			. "Write 3-6 short sentences: what was blocked or flagged, which rule matched and why (state vs residence vs ZIP prefix, fulfillment, capacity), and what the customer could do instead (for example choose a dealer in another state only if the rule allows it). Then one line starting 'Check:' naming anything in the rule itself that looks inconsistent or worth verifying with counsel.\n"
			. "Describe only the store's rules as given. Do not state what any law requires and do not give legal advice. Plain text, no markdown headings.";
	}

	/** Definitions of the given rule ids from the active table. */
	private static function rule_defs( array $ids ): array {
		$out = array();
		foreach ( Restrictions::rules() as $r ) {
			if ( in_array( $r['id'], $ids, true ) ) {
				$out[] = $r;
			}
		}
		return $out;
	}

	public static function explanations(): array {
		$e = get_option( self::OPTION, array() );
		return is_array( $e ) ? $e : array();
	}

	/** Payload for a block-log entry (already anonymous). */
	public static function block_payload( array $entry ): array {
		return array(
			'where'           => $entry['where'] ?? '',
			'blocked'         => true,
			'matched_rules'   => self::rule_defs( (array) ( $entry['rule_ids'] ?? array() ) ),
			'products'        => array_map( static fn( $n ) => GrokParser::clip( (string) $n, 120 ), (array) ( $entry['products'] ?? array() ) ),
			'classes'         => $entry['classes'] ?? array(),
			'destination'     => $entry['destination'] ?? '',
			'zip3'            => $entry['zip3'] ?? '',
			'residence_state' => $entry['residence_state'] ?? '',
			'fulfillment'     => $entry['fulfillment'] ?? '',
			'messages_shown'  => $entry['messages'] ?? array(),
			'shop_home_state' => Settings::home_state(),
		);
	}

	public static function handle_block(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'ffl-sot-checkout' ) );
		}
		$id = isset( $_GET['entry'] ) ? sanitize_key( wp_unslash( $_GET['entry'] ) ) : '';
		check_admin_referer( 'ffl_sot_explain_block_' . $id );
		$entry = Restrictions::log_entry( $id );
		$back  = admin_url( 'admin.php?page=ffl-sot&tab=restrictions' );
		if ( ! $entry ) {
			wp_safe_redirect( add_query_arg( 'msg', 'missing', $back ) );
			exit;
		}
		$r          = Client::respond( self::instructions(), wp_json_encode( self::block_payload( $entry ) ), 700 );
		$all        = self::explanations();
		$all[ $id ] = array(
			'ok'    => $r['ok'],
			'text'  => $r['ok'] ? GrokParser::clip( $r['text'], 2500 ) : $r['error'],
			'model' => $r['model'],
			'time'  => time(),
		);
		update_option( self::OPTION, array_slice( $all, -50, null, true ), false );
		wp_safe_redirect( add_query_arg( 'explained', $id, $back ) . '#ffl-sot-log' );
		exit;
	}

	/** Non-personal transfer facts for an order. */
	public static function order_payload( \WC_Order $order ): array {
		$items = array();
		foreach ( \FflSotCheckout\Cart::order_summary( $order )['items'] as $i ) {
			$items[] = array(
				'product' => GrokParser::clip( $i['name'], 120 ),
				'class'   => $i['class'],
			);
		}
		$d     = Meta::dealer( $order );
		$check = $order->get_meta( Meta::CHECK );
		$res   = (string) $order->get_meta( Meta::RESIDENCE );
		$dest  = $d && ! empty( $d['state'] ) ? $d['state'] : '';
		$ids   = array();
		foreach ( Restrictions::rules() as $r ) {
			if ( array_intersect( array( $res, $dest, Settings::home_state() ), $r['states'] ) ) {
				$ids[] = $r['id'];
			}
		}
		return array(
			'items'                                => $items,
			'fulfillment'                          => (string) $order->get_meta( Meta::FULFILLMENT ),
			'residence_state'                      => $res,
			'dealer_state'                         => $dest,
			'dealer_on_atf_list'                   => $d ? (bool) $d['matched'] : null,
			'ffl_copy_on_file'                     => 'yes' === $order->get_meta( Meta::FFL_COPY ),
			'sot_confirmed'                        => 'yes' === $order->get_meta( Meta::SOT_COPY ),
			'transfer_status'                      => (string) $order->get_meta( Meta::STATUS ),
			'server_check'                         => is_array( $check ) ? array(
				'passed'       => empty( $check['blocked'] ),
				'rules_active' => (int) $check['rules'],
			) : null,
			'rules_for_these_states'               => self::rule_defs( $ids ),
			'shop_home_state'                      => Settings::home_state(),
			'pickup_nonresident_long_guns_allowed' => Settings::yes( 'allow_nonresident_long_gun' ),
		);
	}

	public static function handle_order(): void {
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'ffl-sot-checkout' ) );
		}
		$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0;
		check_admin_referer( 'ffl_sot_explain_order_' . $order_id );
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order ) {
			wp_die( esc_html__( 'Order not found.', 'ffl-sot-checkout' ) );
		}
		$ins  = self::instructions() . "\nFor an order that was accepted, explain why it passed, what is still open before it can ship or be released (copies on file, SOT, status), and any rule that would have blocked a different fulfillment choice.";
		$r    = Client::respond( $ins, wp_json_encode( self::order_payload( $order ) ), 700 );
		if ( $r['ok'] ) {
			/* translators: 1: model, 2: text. */
			$note = sprintf( __( "Grok explanation (%1\$s, draft for staff review, not legal advice):\n%2\$s", 'ffl-sot-checkout' ), $r['model'], GrokParser::clip( $r['text'], 2500 ) );
		} else {
			/* translators: %s: error. */
			$note = sprintf( __( 'Grok explanation failed: %s', 'ffl-sot-checkout' ), $r['error'] );
		}
		$order->add_order_note( $note, 0, true );
		wp_safe_redirect( $order->get_edit_order_url() );
		exit;
	}
}
