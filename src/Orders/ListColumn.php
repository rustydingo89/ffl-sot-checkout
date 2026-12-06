<?php
/**
 * "Transfer" column and filter on the WooCommerce orders list (HPOS and legacy).
 *
 * @package FflSotCheckout
 */

namespace FflSotCheckout\Orders;

defined( 'ABSPATH' ) || exit;

/**
 * Orders list integration.
 */
final class ListColumn {

	public const FILTER = 'ffl_sot_transfer';

	public static function init(): void {
		// HPOS orders screen.
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( __CLASS__, 'columns' ), 20 );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( __CLASS__, 'render_hpos' ), 10, 2 );
		add_action( 'woocommerce_order_list_table_restrict_manage_orders', array( __CLASS__, 'filter_select' ), 20 );
		add_filter( 'woocommerce_order_list_table_prepare_items_query_args', array( __CLASS__, 'hpos_query' ) );
		// Legacy posts screen.
		add_filter( 'manage_edit-shop_order_columns', array( __CLASS__, 'columns' ), 20 );
		add_action( 'manage_shop_order_posts_custom_column', array( __CLASS__, 'render_legacy' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( __CLASS__, 'legacy_filter_select' ), 20 );
		add_action( 'pre_get_posts', array( __CLASS__, 'legacy_query' ) );
	}

	public static function columns( $cols ) {
		$cols = is_array( $cols ) ? $cols : array();
		$out  = array();
		foreach ( $cols as $k => $v ) {
			$out[ $k ] = $v;
			if ( 'order_status' === $k ) {
				$out['ffl_sot'] = __( 'Transfer', 'ffl-sot-checkout' );
			}
		}
		if ( ! isset( $out['ffl_sot'] ) ) {
			$out['ffl_sot'] = __( 'Transfer', 'ffl-sot-checkout' );
		}
		return $out;
	}

	/**
	 * @param string    $col   Column.
	 * @param \WC_Order $order Order.
	 */
	public static function render_hpos( $col, $order ): void {
		if ( 'ffl_sot' === $col && $order instanceof \WC_Order ) {
			self::cell( $order );
		}
	}

	/**
	 * @param string $col     Column.
	 * @param int    $post_id Order id.
	 */
	public static function render_legacy( $col, $post_id ): void {
		if ( 'ffl_sot' !== $col ) {
			return;
		}
		$order = wc_get_order( $post_id );
		if ( $order instanceof \WC_Order ) {
			self::cell( $order );
		}
	}

	/** Short summary for one order, or a dash. */
	public static function summary( \WC_Order $order ): array {
		if ( ! Meta::is_transfer( $order ) ) {
			return array();
		}
		$nfa   = 'yes' === $order->get_meta( Meta::HAS_NFA );
		$f     = (string) $order->get_meta( Meta::FULFILLMENT );
		$steps = Meta::steps( $nfa, $f );
		$st    = (string) $order->get_meta( Meta::STATUS );
		$need  = array();
		if ( 'dealer' === $f ) {
			if ( 'yes' !== $order->get_meta( Meta::FFL_COPY ) ) {
				$need[] = __( 'FFL copy', 'ffl-sot-checkout' );
			}
			if ( $nfa && 'yes' !== $order->get_meta( Meta::SOT_COPY ) ) {
				$need[] = __( 'SOT', 'ffl-sot-checkout' );
			}
		}
		return array(
			'nfa'    => $nfa,
			'kind'   => 'pickup' === $f ? __( 'Pickup', 'ffl-sot-checkout' ) : ( 'dealer' === $f ? __( 'Ship to dealer', 'ffl-sot-checkout' ) : '—' ),
			'status' => $steps[ $st ] ?? '',
			'need'   => $need,
		);
	}

	private static function cell( \WC_Order $order ): void {
		$s = self::summary( $order );
		if ( ! $s ) {
			echo '<span aria-hidden="true">—</span>';
			return;
		}
		echo $s['nfa'] ? '<mark class="ffl-sot-pill ffl-sot-pill--nfa">' . esc_html__( 'NFA', 'ffl-sot-checkout' ) . '</mark> ' : '<mark class="ffl-sot-pill ffl-sot-pill--ffl">' . esc_html__( 'FFL', 'ffl-sot-checkout' ) . '</mark> ';
		echo esc_html( $s['kind'] );
		if ( $s['status'] ) {
			echo '<br><span class="ffl-sot-small">' . esc_html( $s['status'] ) . '</span>';
		}
		if ( $s['need'] ) {
			/* translators: %s: list of missing documents. */
			echo '<br><span class="ffl-sot-small ffl-sot-warn">' . esc_html( sprintf( __( 'Needs: %s', 'ffl-sot-checkout' ), implode( ', ', $s['need'] ) ) ) . '</span>';
		}
	}

	/** Filter choices. */
	public static function choices(): array {
		return array(
			''         => __( 'All orders (transfer)', 'ffl-sot-checkout' ),
			'ffl'      => __( 'FFL transfer orders', 'ffl-sot-checkout' ),
			'nfa'      => __( 'NFA orders', 'ffl-sot-checkout' ),
			'need_ffl' => __( 'Ship to dealer, FFL copy needed', 'ffl-sot-checkout' ),
			'pickup'   => __( 'In-store pickup', 'ffl-sot-checkout' ),
		);
	}

	private static function current(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$v = isset( $_GET[ self::FILTER ] ) ? sanitize_key( wp_unslash( $_GET[ self::FILTER ] ) ) : '';
		return isset( self::choices()[ $v ] ) ? $v : '';
	}

	public static function filter_select(): void {
		echo '<select name="' . esc_attr( self::FILTER ) . '" id="ffl-sot-order-filter"><option value="">' . esc_html( self::choices()[''] ) . '</option>';
		foreach ( self::choices() as $k => $l ) {
			if ( '' !== $k ) {
				echo '<option value="' . esc_attr( $k ) . '"' . selected( self::current(), $k, false ) . '>' . esc_html( $l ) . '</option>';
			}
		}
		echo '</select>';
	}

	/** @param string $post_type Post type. */
	public static function legacy_filter_select( $post_type = '' ): void {
		if ( 'shop_order' === $post_type ) {
			self::filter_select();
		}
	}

	/** Meta query for a filter value. */
	public static function meta_query( string $v ): array {
		$ffl = array(
			'key'   => Meta::HAS_FFL,
			'value' => 'yes',
		);
		switch ( $v ) {
			case 'ffl':
				return array( $ffl );
			case 'nfa':
				return array(
					array(
						'key'   => Meta::HAS_NFA,
						'value' => 'yes',
					),
				);
			case 'pickup':
				return array(
					$ffl,
					array(
						'key'   => Meta::FULFILLMENT,
						'value' => 'pickup',
					),
				);
			case 'need_ffl':
				return array(
					$ffl,
					array(
						'key'   => Meta::FULFILLMENT,
						'value' => 'dealer',
					),
					array(
						'relation' => 'OR',
						array(
							'key'     => Meta::FFL_COPY,
							'compare' => 'NOT EXISTS',
						),
						array(
							'key'     => Meta::FFL_COPY,
							'value'   => 'yes',
							'compare' => '!=',
						),
					),
				);
		}
		return array();
	}

	public static function hpos_query( $args ) {
		$mq = self::meta_query( self::current() );
		if ( ! $mq || ! is_array( $args ) ) {
			return $args;
		}
		$existing           = isset( $args['meta_query'] ) && is_array( $args['meta_query'] ) ? $args['meta_query'] : array();
		$args['meta_query'] = array_merge( array( 'relation' => 'AND' ), $existing, $mq ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		return $args;
	}

	/** @param \WP_Query $q Query. */
	public static function legacy_query( $q ): void {
		if ( ! is_admin() || ! $q instanceof \WP_Query || ! $q->is_main_query() || 'shop_order' !== $q->get( 'post_type' ) ) {
			return;
		}
		$mq = self::meta_query( self::current() );
		if ( $mq ) {
			$existing = (array) $q->get( 'meta_query' );
			$q->set( 'meta_query', array_merge( array( 'relation' => 'AND' ), array_filter( $existing ), $mq ) );
		}
	}
}
