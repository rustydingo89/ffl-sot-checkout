<?php
/**
 * Product flags: product-data tab, category fallback, catalog badges.
 *
 * Meta keys (product or parent product):
 *   _ffl_sot_ffl_required  yes|no
 *   _ffl_sot_nfa           yes|no
 *   _ffl_sot_class         ProductClass key
 *   _ffl_sot_capacity      int (magazines / capacity rules)
 *   _ffl_sot_exempt_rules  comma-separated restriction rule ids this product is exempt from
 * Term meta (product_cat): ffl_sot_class
 *
 * @package FflSotCheckout
 */

namespace FflSotCheckout;

use FflSotCheckout\Core\ProductClass;

defined( 'ABSPATH' ) || exit;

/**
 * Product flag UI and lookups.
 */
final class Products {

	public const META_FFL      = '_ffl_sot_ffl_required';
	public const META_NFA      = '_ffl_sot_nfa';
	public const META_CLASS    = '_ffl_sot_class';
	public const META_CAPACITY = '_ffl_sot_capacity';
	public const META_EXEMPT   = '_ffl_sot_exempt_rules';
	public const TERM_CLASS    = 'ffl_sot_class';

	/** @var array<int,array> */
	private static array $cache = array();

	public static function init(): void {
		add_filter( 'woocommerce_product_data_tabs', array( __CLASS__, 'tab' ) );
		add_action( 'woocommerce_product_data_panels', array( __CLASS__, 'panel' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save' ) );
		add_action( 'product_cat_add_form_fields', array( __CLASS__, 'term_add_field' ) );
		add_action( 'product_cat_edit_form_fields', array( __CLASS__, 'term_edit_field' ) );
		add_action( 'created_product_cat', array( __CLASS__, 'term_save' ) );
		add_action( 'edited_product_cat', array( __CLASS__, 'term_save' ) );
		add_filter( 'manage_edit-product_columns', array( __CLASS__, 'column' ), 20 );
		add_action( 'woocommerce_product_bulk_edit_end', array( __CLASS__, 'bulk_edit_field' ) );
		add_action( 'woocommerce_product_bulk_edit_save', array( __CLASS__, 'bulk_edit_save' ) );
		add_filter( 'manage_edit-product_cat_columns', array( __CLASS__, 'term_column' ) );
		add_filter( 'manage_product_cat_custom_column', array( __CLASS__, 'term_column_value' ), 10, 3 );
		add_action( 'manage_product_posts_custom_column', array( __CLASS__, 'column_value' ), 10, 2 );
		add_action( 'woocommerce_before_shop_loop_item_title', array( __CLASS__, 'loop_badge' ), 9 );
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'single_notice' ), 25 );
	}

	/** Labels translated for UI. */
	public static function class_options(): array {
		$out = array( '' => __( '— Not set (use category) —', 'ffl-sot-checkout' ) );
		foreach ( ProductClass::labels() as $k => $label ) {
			$out[ $k ] = self::class_label( $k, $label );
		}
		return $out;
	}

	/** Translated label for a class key (the pure core keeps English labels). */
	public static function class_label( string $k, string $fallback = '' ): string {
		$t = array(
			ProductClass::HANDGUN       => __( 'Handgun', 'ffl-sot-checkout' ),
			ProductClass::LONG_GUN      => __( 'Long gun (rifle or shotgun)', 'ffl-sot-checkout' ),
			ProductClass::OTHER_FIREARM => __( 'Other firearm (GCA "firearm", not a handgun or long gun)', 'ffl-sot-checkout' ),
			ProductClass::RECEIVER      => __( 'Frame or receiver', 'ffl-sot-checkout' ),
			ProductClass::SUPPRESSOR    => __( 'Suppressor (NFA)', 'ffl-sot-checkout' ),
			ProductClass::SBR           => __( 'Short-barreled rifle (NFA)', 'ffl-sot-checkout' ),
			ProductClass::SBS           => __( 'Short-barreled shotgun (NFA)', 'ffl-sot-checkout' ),
			ProductClass::AOW           => __( 'Any other weapon (NFA)', 'ffl-sot-checkout' ),
			ProductClass::MACHINE_GUN   => __( 'Machine gun (NFA)', 'ffl-sot-checkout' ),
			ProductClass::DD            => __( 'Destructive device (NFA)', 'ffl-sot-checkout' ),
			ProductClass::NFA_OTHER     => __( 'Other / unspecified NFA item', 'ffl-sot-checkout' ),
			ProductClass::MAGAZINE      => __( 'Magazine', 'ffl-sot-checkout' ),
			ProductClass::AMMO          => __( 'Ammunition', 'ffl-sot-checkout' ),
			ProductClass::ACCESSORY     => __( 'Accessory / non-regulated', 'ffl-sot-checkout' ),
		);
		return $t[ $k ] ?? ( '' !== $fallback ? $fallback : $k );
	}

	/**
	 * Effective compliance data for a product (variations read the parent).
	 *
	 * @param \WC_Product|int|null $product Product.
	 * @return array{id:int,class:string,ffl:bool,nfa:bool,capacity:?int,exempt:string[]}
	 */
	public static function info( $product ): array {
		$p = is_numeric( $product ) ? wc_get_product( (int) $product ) : $product;
		if ( ! $p instanceof \WC_Product ) {
			return array(
				'id'       => 0,
				'class'    => '',
				'ffl'      => false,
				'nfa'      => false,
				'capacity' => null,
				'exempt'   => array(),
			);
		}
		$root = $p->get_parent_id() ? wc_get_product( $p->get_parent_id() ) : $p;
		$root = $root instanceof \WC_Product ? $root : $p;
		$id   = $root->get_id();
		if ( isset( self::$cache[ $id ] ) ) {
			return self::$cache[ $id ];
		}
		$explicit = (string) $root->get_meta( self::META_CLASS );
		$ffl      = 'yes' === $root->get_meta( self::META_FFL );
		$nfa      = 'yes' === $root->get_meta( self::META_NFA );
		$class    = ProductClass::resolve( $explicit, self::category_class( $root ), $ffl, $nfa );
		$cap      = $root->get_meta( self::META_CAPACITY );
		$exempt   = array_filter( array_map( 'trim', explode( ',', (string) $root->get_meta( self::META_EXEMPT ) ) ) );

		$info = array(
			'id'       => $id,
			'class'    => $class,
			'ffl'      => ProductClass::requires_ffl( $class ),
			'nfa'      => ProductClass::is_nfa( $class ),
			'capacity' => is_numeric( $cap ) ? (int) $cap : null,
			'exempt'   => array_values( $exempt ),
		);
		/**
		 * Filter the resolved compliance info for a product.
		 *
		 * @param array       $info    Resolved info.
		 * @param \WC_Product $product Root product.
		 */
		$info               = apply_filters( 'ffl_sot_product_info', $info, $root );
		self::$cache[ $id ] = $info;
		return $info;
	}

	public static function flush_cache(): void {
		self::$cache = array();
	}

	/** First class found on the product's categories, walking up to parents. */
	public static function category_class( \WC_Product $p ): string {
		foreach ( $p->get_category_ids() as $term_id ) {
			$tid   = (int) $term_id;
			$guard = 0;
			while ( $tid && $guard++ < 10 ) {
				$c = (string) get_term_meta( $tid, self::TERM_CLASS, true );
				if ( '' !== $c && ProductClass::is_valid( $c ) ) {
					return $c;
				}
				$t   = get_term( $tid, 'product_cat' );
				$tid = ( $t && ! is_wp_error( $t ) ) ? (int) $t->parent : 0;
			}
		}
		return '';
	}

	/** Apply flags (used by the admin form and approved Grok suggestions). */
	public static function apply_flags( \WC_Product $p, string $class, bool $ffl, bool $nfa ): void {
		$class = ProductClass::is_valid( $class ) ? $class : '';
		$p->update_meta_data( self::META_CLASS, $class );
		$p->update_meta_data( self::META_FFL, ( $ffl || ProductClass::requires_ffl( $class ) ) ? 'yes' : 'no' );
		$p->update_meta_data( self::META_NFA, ( $nfa || ProductClass::is_nfa( $class ) ) ? 'yes' : 'no' );
		$p->save();
		unset( self::$cache[ $p->get_id() ] );
	}

	/* ----- Product data tab ----- */

	public static function tab( array $tabs ): array {
		$tabs['ffl_sot'] = array(
			'label'    => __( 'FFL / NFA', 'ffl-sot-checkout' ),
			'target'   => 'ffl_sot_product_data',
			'class'    => array(),
			'priority' => 65,
		);
		return $tabs;
	}

	public static function panel(): void {
		global $product_object;
		$p = $product_object instanceof \WC_Product ? $product_object : null;
		echo '<div id="ffl_sot_product_data" class="panel woocommerce_options_panel hidden">';
		echo '<div class="options_group">';
		woocommerce_wp_select(
			array(
				'id'          => 'ffl_sot_class',
				'label'       => __( 'Compliance class', 'ffl-sot-checkout' ),
				'options'     => self::class_options(),
				'value'       => $p ? (string) $p->get_meta( self::META_CLASS ) : '',
				'desc_tip'    => true,
				'description' => __( 'Drives checkout fields, pickup rules, restriction rules and transfer fees. Leave unset to inherit from the product category.', 'ffl-sot-checkout' ),
			)
		);
		woocommerce_wp_checkbox(
			array(
				'id'          => 'ffl_sot_ffl_required',
				'label'       => __( 'FFL transfer required', 'ffl-sot-checkout' ),
				'value'       => $p ? $p->get_meta( self::META_FFL ) : '',
				'cbvalue'     => 'yes',
				'description' => __( 'Must ship to a licensed dealer or be picked up in store. Implied by firearm and NFA classes.', 'ffl-sot-checkout' ),
			)
		);
		woocommerce_wp_checkbox(
			array(
				'id'          => 'ffl_sot_nfa',
				'label'       => __( 'NFA item', 'ffl-sot-checkout' ),
				'value'       => $p ? $p->get_meta( self::META_NFA ) : '',
				'cbvalue'     => 'yes',
				'description' => __( 'Suppressor, SBR, SBS, AOW, machine gun or destructive device.', 'ffl-sot-checkout' ),
			)
		);
		woocommerce_wp_text_input(
			array(
				'id'                => 'ffl_sot_capacity',
				'label'             => __( 'Capacity (rounds)', 'ffl-sot-checkout' ),
				'type'              => 'number',
				'value'             => $p ? (string) $p->get_meta( self::META_CAPACITY ) : '',
				'custom_attributes' => array(
					'min'  => '0',
					'step' => '1',
				),
				'desc_tip'          => true,
				'description'       => __( 'Optional. Used only by restriction rules that set capacity_over.', 'ffl-sot-checkout' ),
			)
		);
		woocommerce_wp_text_input(
			array(
				'id'          => 'ffl_sot_exempt_rules',
				'label'       => __( 'Exempt from rule ids', 'ffl-sot-checkout' ),
				'value'       => $p ? (string) $p->get_meta( self::META_EXEMPT ) : '',
				'desc_tip'    => true,
				'description' => __( 'Optional, comma separated. Use only after you have confirmed this exact product is exempt.', 'ffl-sot-checkout' ),
			)
		);
		if ( $p && $p->get_id() ) {
			$i = self::info( $p );
			echo '<p class="form-field"><label>' . esc_html__( 'Effective class', 'ffl-sot-checkout' ) . '</label><strong>' . esc_html( $i['class'] ? self::class_label( $i['class'] ) : __( 'Not regulated', 'ffl-sot-checkout' ) ) . '</strong></p>';
		}
		echo '</div></div>';
	}

	public static function save( \WC_Product $p ): void {
		// Nonce is checked by WooCommerce for the product save request.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$class = isset( $_POST['ffl_sot_class'] ) ? sanitize_key( wp_unslash( $_POST['ffl_sot_class'] ) ) : '';
		$p->update_meta_data( self::META_CLASS, ProductClass::is_valid( $class ) ? $class : '' );
		$p->update_meta_data( self::META_FFL, isset( $_POST['ffl_sot_ffl_required'] ) ? 'yes' : 'no' );
		$p->update_meta_data( self::META_NFA, isset( $_POST['ffl_sot_nfa'] ) ? 'yes' : 'no' );
		$cap = isset( $_POST['ffl_sot_capacity'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['ffl_sot_capacity'] ) ) ) : '';
		$p->update_meta_data( self::META_CAPACITY, ( '' !== $cap && is_numeric( $cap ) ) ? (string) max( 0, (int) $cap ) : '' );
		$ex = isset( $_POST['ffl_sot_exempt_rules'] ) ? sanitize_text_field( wp_unslash( $_POST['ffl_sot_exempt_rules'] ) ) : '';
		$p->update_meta_data( self::META_EXEMPT, implode( ',', array_filter( array_map( 'sanitize_key', explode( ',', $ex ) ) ) ) );
		// phpcs:enable
		unset( self::$cache[ $p->get_id() ] );
	}

	/* ----- Category fallback ----- */

	public static function term_add_field(): void {
		echo '<div class="form-field"><label for="ffl_sot_term_class">' . esc_html__( 'FFL/SOT compliance class', 'ffl-sot-checkout' ) . '</label>';
		self::term_select( '' );
		echo '<p>' . esc_html__( 'Products in this category (and its children) inherit this class unless the product sets its own.', 'ffl-sot-checkout' ) . '</p></div>';
		wp_nonce_field( 'ffl_sot_term', 'ffl_sot_term_nonce' );
	}

	public static function term_edit_field( $term ): void {
		$v = (string) get_term_meta( $term->term_id, self::TERM_CLASS, true );
		echo '<tr class="form-field"><th scope="row"><label for="ffl_sot_term_class">' . esc_html__( 'FFL/SOT compliance class', 'ffl-sot-checkout' ) . '</label></th><td>';
		self::term_select( $v );
		wp_nonce_field( 'ffl_sot_term', 'ffl_sot_term_nonce' );
		echo '<p class="description">' . esc_html__( 'Products in this category (and its children) inherit this class unless the product sets its own.', 'ffl-sot-checkout' ) . '</p></td></tr>';
	}

	private static function term_select( string $value ): void {
		echo '<select name="ffl_sot_term_class" id="ffl_sot_term_class">';
		foreach ( self::class_options() as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $value, $k, false ) . '>' . esc_html( '' === $k ? __( '— None —', 'ffl-sot-checkout' ) : $label ) . '</option>';
		}
		echo '</select>';
	}

	public static function term_save( int $term_id ): void {
		if ( ! isset( $_POST['ffl_sot_term_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ffl_sot_term_nonce'] ) ), 'ffl_sot_term' ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_product_terms' ) ) {
			return;
		}
		$c = isset( $_POST['ffl_sot_term_class'] ) ? sanitize_key( wp_unslash( $_POST['ffl_sot_term_class'] ) ) : '';
		update_term_meta( $term_id, self::TERM_CLASS, ProductClass::is_valid( $c ) ? $c : '' );
		self::flush_cache();
	}

	/* ----- List column + storefront ----- */

	public static function column( array $cols ): array {
		$out = array();
		foreach ( $cols as $k => $v ) {
			$out[ $k ] = $v;
			if ( 'price' === $k ) {
				$out['ffl_sot'] = __( 'FFL / NFA', 'ffl-sot-checkout' );
			}
		}
		if ( ! isset( $out['ffl_sot'] ) ) {
			$out['ffl_sot'] = __( 'FFL / NFA', 'ffl-sot-checkout' );
		}
		return $out;
	}

	public static function column_value( string $col, int $post_id ): void {
		if ( 'ffl_sot' !== $col ) {
			return;
		}
		$i = self::info( $post_id );
		if ( $i['nfa'] ) {
			echo '<mark class="ffl-sot-pill ffl-sot-pill--nfa">' . esc_html__( 'NFA', 'ffl-sot-checkout' ) . '</mark> ';
		} elseif ( $i['ffl'] ) {
			echo '<mark class="ffl-sot-pill ffl-sot-pill--ffl">' . esc_html__( 'FFL', 'ffl-sot-checkout' ) . '</mark> ';
		}
		$labels = self::class_options();
		echo '<span class="ffl-sot-class">' . esc_html( '' !== $i['class'] ? ( $labels[ $i['class'] ] ?? $i['class'] ) : '—' ) . '</span>';
	}

	/** Bulk edit: set or clear the compliance class on many products at once. */
	public static function bulk_edit_field(): void {
		echo '<label class="ffl-sot-bulk alignleft"><span class="title">' . esc_html__( 'FFL / NFA class', 'ffl-sot-checkout' ) . '</span><span class="input-text-wrap"><select name="ffl_sot_bulk_class">';
		echo '<option value="">' . esc_html__( '— No change —', 'ffl-sot-checkout' ) . '</option>';
		echo '<option value="__clear">' . esc_html__( '— Clear (use category) —', 'ffl-sot-checkout' ) . '</option>';
		foreach ( ProductClass::labels() as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '">' . esc_html( self::class_options()[ $k ] ?? $label ) . '</option>';
		}
		echo '</select></span></label>';
	}

	/**
	 * @param \WC_Product $p Product being bulk-saved.
	 */
	public static function bulk_edit_save( $p ): void {
		// WooCommerce verifies the bulk-edit nonce before this hook runs.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing
		$v = isset( $_REQUEST['ffl_sot_bulk_class'] ) ? sanitize_key( wp_unslash( $_REQUEST['ffl_sot_bulk_class'] ) ) : '';
		if ( '' === $v || ! $p instanceof \WC_Product || ! current_user_can( 'edit_post', $p->get_id() ) ) {
			return;
		}
		if ( '__clear' === $v ) {
			$p->update_meta_data( self::META_CLASS, '' );
			$p->update_meta_data( self::META_FFL, 'no' );
			$p->update_meta_data( self::META_NFA, 'no' );
			$p->save();
			unset( self::$cache[ $p->get_id() ] );
			return;
		}
		if ( ProductClass::is_valid( $v ) ) {
			self::apply_flags( $p, $v, false, false );
		}
	}

	public static function term_column( array $cols ): array {
		$cols['ffl_sot'] = __( 'FFL / NFA class', 'ffl-sot-checkout' );
		return $cols;
	}

	/**
	 * @param string $out     Column output.
	 * @param string $col     Column.
	 * @param int    $term_id Term id.
	 */
	public static function term_column_value( $out, $col, $term_id ) {
		if ( 'ffl_sot' !== $col ) {
			return $out;
		}
		$c = (string) get_term_meta( (int) $term_id, self::TERM_CLASS, true );
		return '' !== $c && ProductClass::is_valid( $c ) ? esc_html( self::class_options()[ $c ] ?? $c ) : '—';
	}

	public static function loop_badge(): void {
		global $product;
		if ( ! Settings::yes( 'show_badges' ) || ! $product instanceof \WC_Product ) {
			return;
		}
		$i = self::info( $product );
		if ( $i['nfa'] ) {
			echo '<span class="ffl-sot-badge ffl-sot-badge--nfa">' . esc_html__( 'NFA', 'ffl-sot-checkout' ) . '</span>';
		} elseif ( $i['ffl'] ) {
			echo '<span class="ffl-sot-badge ffl-sot-badge--ffl">' . esc_html__( 'FFL required', 'ffl-sot-checkout' ) . '</span>';
		}
	}

	public static function single_notice(): void {
		global $product;
		if ( ! $product instanceof \WC_Product ) {
			return;
		}
		$i = self::info( $product );
		if ( ! $i['ffl'] ) {
			return;
		}
		$home = Settings::home_state();
		$pick = Settings::pickup_opts()['pickup_enabled'];
		if ( $i['nfa'] ) {
			$msg = __( 'NFA item: ships only to a licensed dealer with Special Occupational Tax (SOT) status, or is held for in-store transfer. It cannot be released until ATF approves the transfer.', 'ffl-sot-checkout' );
		} else {
			$msg = __( 'FFL transfer required: ships to the licensed dealer of your choice.', 'ffl-sot-checkout' );
		}
		if ( $pick ) {
			if ( \FflSotCheckout\Core\PickupPolicy::is_restricted_class( $i['class'] ) || ! Settings::yes( 'allow_nonresident_long_gun' ) ) {
				/* translators: %s: two-letter state code. */
				$msg .= ' ' . sprintf( __( 'In-store pickup is available to %s residents.', 'ffl-sot-checkout' ), $home );
			} else {
				$msg .= ' ' . __( 'In-store pickup is available; if you live in another state, you are responsible for making sure the purchase is legal where you live.', 'ffl-sot-checkout' );
			}
		}
		echo '<div class="ffl-sot-product-note" role="note"><p>' . esc_html( $msg ) . '</p></div>';
	}
}
