<?php
/**
 * Grok tool (a): bulk product flag suggestions.
 *
 * The admin picks a batch, Grok proposes a compliance class per product with
 * a confidence score and a reason, and nothing changes until the admin
 * approves rows. Only product title, categories, SKU and a short excerpt of
 * the description are sent.
 *
 * @package FflSotCheckout
 */

namespace FflSotCheckout\Grok;

use FflSotCheckout\Core\GrokParser;
use FflSotCheckout\Core\ProductClass;
use FflSotCheckout\Products;

defined( 'ABSPATH' ) || exit;

/**
 * Flag suggestions screen.
 */
final class FlagSuggestions {

	public const OPTION   = 'ffl_sot_grok_suggestions';
	public const PAGE     = 'ffl-sot-flag-suggestions';
	public const BATCH    = 20;
	public const PRECHECK = 0.6;

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_post_ffl_sot_grok_suggest', array( __CLASS__, 'handle_suggest' ) );
		add_action( 'admin_post_ffl_sot_grok_apply', array( __CLASS__, 'handle_apply' ) );
	}

	public static function menu(): void {
		add_submenu_page( 'edit.php?post_type=product', __( 'FFL flag suggestions', 'ffl-sot-checkout' ), __( 'FFL flag suggestions', 'ffl-sot-checkout' ), 'manage_woocommerce', self::PAGE, array( __CLASS__, 'render' ) );
	}

	public static function url( array $args = array() ): string {
		return add_query_arg(
			array_merge(
				array(
					'post_type' => 'product',
					'page'      => self::PAGE,
				),
				$args
			),
			admin_url( 'edit.php' )
		);
	}

	public static function stored(): array {
		$s = get_option( self::OPTION, array() );
		return is_array( $s ) ? $s : array();
	}

	public static function instructions(): string {
		$classes = array();
		foreach ( ProductClass::labels() as $k => $label ) {
			$classes[] = $k . ' = ' . $label;
		}
		return "You help a US firearms dealer tag WooCommerce products for checkout compliance.\n"
			. "For each product decide the single best class from this list (use \"\" when the product is not a firearm, NFA item, magazine, ammunition or accessory):\n"
			. implode( "\n", $classes ) . "\n\n"
			. "Rules:\n"
			. "- Use only the text given. Do not guess from brand names alone.\n"
			. "- A complete firearm or a frame/receiver needs an FFL transfer. Suppressors, short-barreled rifles/shotguns, AOWs, machine guns and destructive devices are NFA items.\n"
			. "- Parts kits, barrels, uppers without a receiver, optics, holsters and cases are accessories unless the text says they are a receiver.\n"
			. "- Muzzleloaders and antique replicas: use accessory or \"\" and say why; the dealer decides.\n"
			. "- If unsure, lower the confidence and say what is ambiguous.\n"
			. 'Return only JSON: {"suggestions":[{"product_id":123,"class":"handgun","ffl_required":true,"nfa":false,"confidence":0.93,"reason":"one short sentence"}]}';
	}

	/** Compact, redacted product description for the prompt. */
	public static function product_line( \WC_Product $p ): array {
		$cats = wp_get_post_terms( $p->get_id(), 'product_cat', array( 'fields' => 'names' ) );
		$desc = $p->get_short_description() ? $p->get_short_description() : $p->get_description();
		return array(
			'product_id' => $p->get_id(),
			'title'      => GrokParser::clip( $p->get_name(), 200 ),
			'sku'        => GrokParser::clip( (string) $p->get_sku(), 40 ),
			'categories' => is_array( $cats ) ? array_slice( $cats, 0, 6 ) : array(),
			'text'       => GrokParser::redact( GrokParser::clip( (string) $desc, 400 ) ),
		);
	}

	public static function handle_suggest(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'ffl-sot-checkout' ) );
		}
		check_admin_referer( 'ffl_sot_grok_suggest' );
		$scope  = isset( $_POST['scope'] ) ? sanitize_key( wp_unslash( $_POST['scope'] ) ) : 'unset';
		$cat    = isset( $_POST['cat'] ) ? absint( $_POST['cat'] ) : 0;
		$stored = self::stored();
		$args   = array(
			'status'  => array( 'publish', 'draft', 'private', 'pending' ),
			'limit'   => 200,
			'orderby' => 'ID',
			'order'   => 'ASC',
			'return'  => 'objects',
		);
		if ( $cat ) {
			$term = get_term( $cat, 'product_cat' );
			if ( $term && ! is_wp_error( $term ) ) {
				$args['category'] = array( $term->slug );
			}
		}
		$batch = array();
		foreach ( wc_get_products( $args ) as $p ) {
			if ( isset( $stored[ $p->get_id() ] ) ) {
				continue;
			}
			if ( 'unset' === $scope && '' !== Products::info( $p )['class'] ) {
				continue;
			}
			$batch[ $p->get_id() ] = self::product_line( $p );
			if ( count( $batch ) >= self::BATCH ) {
				break;
			}
		}
		if ( ! $batch ) {
			wp_safe_redirect( self::url( array( 'msg' => 'none' ) ) );
			exit;
		}
		$r = Client::respond( self::instructions(), wp_json_encode( array( 'products' => array_values( $batch ) ) ), 3000 );
		if ( ! $r['ok'] ) {
			set_transient( 'ffl_sot_grok_error_' . get_current_user_id(), $r['error'], 120 );
			wp_safe_redirect( self::url( array( 'msg' => 'error' ) ) );
			exit;
		}
		$found = GrokParser::suggestions( GrokParser::json_from_text( $r['text'] ), array_keys( $batch ) );
		foreach ( $found as $s ) {
			$s['model']                 = $r['model'];
			$s['time']                  = time();
			$stored[ $s['product_id'] ] = $s;
		}
		update_option( self::OPTION, $stored, false );
		wp_safe_redirect(
			self::url(
				array(
					'msg' => 'done',
					'n'   => count( $found ),
					'of'  => count( $batch ),
				)
			)
		);
		exit;
	}

	public static function handle_apply(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'ffl-sot-checkout' ) );
		}
		check_admin_referer( 'ffl_sot_grok_apply' );
		$stored  = self::stored();
		$ids     = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array();
		$classes = isset( $_POST['class'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['class'] ) ) : array();
		$action  = isset( $_POST['do'] ) && 'dismiss' === $_POST['do'] ? 'dismiss' : 'approve';
		$n       = 0;
		foreach ( $ids as $id ) {
			if ( ! isset( $stored[ $id ] ) ) {
				continue;
			}
			if ( 'approve' === $action ) {
				$p = wc_get_product( $id );
				if ( ! $p ) {
					continue;
				}
				$class = $classes[ $id ] ?? $stored[ $id ]['class'];
				$class = ProductClass::is_valid( $class ) ? $class : '';
				Products::apply_flags( $p, $class, ProductClass::requires_ffl( $class ), ProductClass::is_nfa( $class ) );
			}
			unset( $stored[ $id ] );
			++$n;
		}
		update_option( self::OPTION, $stored, false );
		wp_safe_redirect(
			self::url(
				array(
					'msg' => $action,
					'n'   => $n,
				)
			)
		);
		exit;
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$labels = array_slice( \FflSotCheckout\Products::class_options(), 1, null, true );
		echo '<div class="wrap ffl-sot-admin"><h1>' . esc_html__( 'FFL flag suggestions', 'ffl-sot-checkout' ) . ' <span class="ffl-sot-grok-tag">Grok</span></h1>';
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$msg = isset( $_GET['msg'] ) ? sanitize_key( wp_unslash( $_GET['msg'] ) ) : '';
		$n   = isset( $_GET['n'] ) ? absint( $_GET['n'] ) : 0;
		$of  = isset( $_GET['of'] ) ? absint( $_GET['of'] ) : 0;
		// phpcs:enable
		if ( 'done' === $msg ) {
			/* translators: 1: suggestions, 2: products sent. */
			echo '<div class="notice notice-success"><p>' . esc_html( sprintf( __( 'Grok returned %1$d suggestions for %2$d products. Nothing has changed yet: review and approve below.', 'ffl-sot-checkout' ), $n, $of ) ) . '</p></div>';
		} elseif ( 'approve' === $msg ) {
			/* translators: %d: count. */
			echo '<div class="notice notice-success"><p>' . esc_html( sprintf( __( 'Applied %d approved suggestions.', 'ffl-sot-checkout' ), $n ) ) . '</p></div>';
		} elseif ( 'dismiss' === $msg ) {
			/* translators: %d: count. */
			echo '<div class="notice notice-info"><p>' . esc_html( sprintf( __( 'Dismissed %d suggestions.', 'ffl-sot-checkout' ), $n ) ) . '</p></div>';
		} elseif ( 'none' === $msg ) {
			echo '<div class="notice notice-info"><p>' . esc_html__( 'No products left to analyze for that selection.', 'ffl-sot-checkout' ) . '</p></div>';
		} elseif ( 'error' === $msg ) {
			$e = (string) get_transient( 'ffl_sot_grok_error_' . get_current_user_id() );
			echo '<div class="notice notice-error"><p>' . esc_html( $e ? $e : __( 'The request failed.', 'ffl-sot-checkout' ) ) . '</p></div>';
		}
		echo '<p class="ffl-sot-disclosure">' . esc_html( Client::disclosure() ) . '</p>';

		if ( ! Client::available() ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Grok tools are off. Turn them on and add your own xAI API key under WooCommerce → FFL/SOT Checkout → Grok.', 'ffl-sot-checkout' ) . '</p></div>';
		} else {
			$u = Client::usage();
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ffl-sot-card">';
			wp_nonce_field( 'ffl_sot_grok_suggest' );
			echo '<input type="hidden" name="action" value="ffl_sot_grok_suggest">';
			/* translators: %d: batch size. */
			echo '<p>' . esc_html( sprintf( __( 'Send the next %d products to Grok for a suggested compliance class.', 'ffl-sot-checkout' ), self::BATCH ) ) . '</p>';
			echo '<p><label><input type="radio" name="scope" value="unset" checked> ' . esc_html__( 'Only products with no class (on the product or its category)', 'ffl-sot-checkout' ) . '</label> &nbsp; <label><input type="radio" name="scope" value="all"> ' . esc_html__( 'All products (second opinion)', 'ffl-sot-checkout' ) . '</label></p>';
			echo '<p>';
			wp_dropdown_categories(
				array(
					'taxonomy'        => 'product_cat',
					'name'            => 'cat',
					'show_option_all' => __( 'Any category', 'ffl-sot-checkout' ),
					'hide_empty'      => false,
					'hierarchical'    => true,
				)
			);
			echo ' <button class="button button-primary">' . esc_html__( 'Suggest flags', 'ffl-sot-checkout' ) . '</button>';
			/* translators: 1: used, 2: limit. */
			echo ' <span class="description">' . esc_html( sprintf( __( '%1$d of %2$d requests used today.', 'ffl-sot-checkout' ), $u['count'], $u['limit'] ) ) . '</span></p></form>';
		}

		$rows = self::stored();
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'No pending suggestions.', 'ffl-sot-checkout' ) . '</p></div>';
			return;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'ffl_sot_grok_apply' );
		echo '<input type="hidden" name="action" value="ffl_sot_grok_apply">';
		/* translators: %d: percent. */
		echo '<p class="description">' . esc_html( sprintf( __( 'Rows under %d%% confidence start unchecked. You can change the class before approving.', 'ffl-sot-checkout' ), (int) ( self::PRECHECK * 100 ) ) ) . '</p>';
		echo '<table class="widefat striped ffl-sot-suggest"><thead><tr><td class="check-column"><input type="checkbox" class="ffl-sot-check-all"></td><th>' . esc_html__( 'Product', 'ffl-sot-checkout' ) . '</th><th>' . esc_html__( 'Current', 'ffl-sot-checkout' ) . '</th><th>' . esc_html__( 'Suggested class', 'ffl-sot-checkout' ) . '</th><th>' . esc_html__( 'Confidence', 'ffl-sot-checkout' ) . '</th><th>' . esc_html__( 'Reason', 'ffl-sot-checkout' ) . '</th></tr></thead><tbody>';
		uasort( $rows, static fn( $a, $b ) => $a['confidence'] <=> $b['confidence'] );
		foreach ( $rows as $id => $s ) {
			$p = wc_get_product( $id );
			if ( ! $p ) {
				continue;
			}
			$cur  = Products::info( $p )['class'];
			$pct  = (int) round( $s['confidence'] * 100 );
			$band = $pct >= 85 ? 'high' : ( $pct >= 60 ? 'mid' : 'low' );
			echo '<tr><th class="check-column"><input type="checkbox" name="ids[]" value="' . esc_attr( (string) $id ) . '"' . checked( $s['confidence'] >= self::PRECHECK, true, false ) . '></th>';
			echo '<td><a href="' . esc_url( get_edit_post_link( $id ) ) . '">' . esc_html( $p->get_name() ) . '</a></td>';
			echo '<td>' . esc_html( $cur ? $labels[ $cur ] : '—' ) . '</td><td><select name="class[' . esc_attr( (string) $id ) . ']">';
			foreach ( Products::class_options() as $k => $label ) {
				echo '<option value="' . esc_attr( $k ) . '"' . selected( $s['class'], $k, false ) . '>' . esc_html( '' === $k ? __( 'Not regulated', 'ffl-sot-checkout' ) : $label ) . '</option>';
			}
			echo '</select>' . ( $s['nfa'] ? ' <mark class="ffl-sot-pill ffl-sot-pill--nfa">NFA</mark>' : ( $s['ffl_required'] ? ' <mark class="ffl-sot-pill ffl-sot-pill--ffl">FFL</mark>' : '' ) ) . '</td>';
			echo '<td><span class="ffl-sot-conf ffl-sot-conf--' . esc_attr( $band ) . '"><span style="width:' . esc_attr( (string) $pct ) . '%"></span></span> ' . esc_html( $pct . '%' ) . '</td>';
			echo '<td>' . esc_html( $s['reason'] ) . '</td></tr>';
		}
		echo '</tbody></table><p><button class="button button-primary" name="do" value="approve">' . esc_html__( 'Approve selected', 'ffl-sot-checkout' ) . '</button> <button class="button" name="do" value="dismiss">' . esc_html__( 'Dismiss selected', 'ffl-sot-checkout' ) . '</button></p></form></div>';
	}
}
