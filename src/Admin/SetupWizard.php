<?php
/**
 * First-run setup wizard and setup checklist.
 *
 * WooCommerce → FFL/SOT Checkout → "Run setup" walks a new dealer through
 * shop details, fulfillment and fees, category classes and the dealer list.
 * The checklist on the Setup tab re-checks the store at any time.
 *
 * @package FflSotCheckout
 */

namespace FflSotCheckout\Admin;

use FflSotCheckout\Core\License;
use FflSotCheckout\Core\ProductClass;
use FflSotCheckout\Core\SetupStatus;
use FflSotCheckout\Dealers\Repository;
use FflSotCheckout\Products;
use FflSotCheckout\Restrictions\Service as Restrictions;
use FflSotCheckout\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Setup wizard.
 */
final class SetupWizard {

	public const PAGE   = 'ffl-sot-setup';
	public const OPTION = 'ffl_sot_setup';
	public const STEPS  = array( 'shop', 'fulfillment', 'categories', 'dealers', 'done' );

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 56 );
		add_action( 'admin_head', array( __CLASS__, 'hide_menu' ) );
		add_action( 'admin_post_ffl_sot_setup', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_ffl_sot_setup_dismiss', array( __CLASS__, 'dismiss' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
	}

	public static function menu(): void {
		add_submenu_page( 'woocommerce', __( 'FFL/SOT Checkout setup', 'ffl-sot-checkout' ), __( 'FFL/SOT setup', 'ffl-sot-checkout' ), 'manage_woocommerce', self::PAGE, array( __CLASS__, 'render' ) );
	}

	/** Reachable by URL, the notice and the settings page; hidden from the menu (after the access check ran). */
	public static function hide_menu(): void {
		remove_submenu_page( 'woocommerce', self::PAGE );
	}

	public static function url( string $step = 'shop' ): string {
		return add_query_arg(
			array(
				'page' => self::PAGE,
				'step' => $step,
			),
			admin_url( 'admin.php' )
		);
	}

	/** @return array{done:bool,dismissed:bool,step:string} */
	public static function state(): array {
		$s = get_option( self::OPTION, array() );
		$s = is_array( $s ) ? $s : array();
		return array(
			'done'      => ! empty( $s['done'] ),
			'dismissed' => ! empty( $s['dismissed'] ),
			'step'      => (string) ( $s['step'] ?? 'shop' ),
		);
	}

	private static function set_state( array $v ): void {
		update_option( self::OPTION, array_merge( self::state(), $v ), false );
	}

	/** "Finish setup" notice on the dashboard, plugins and WooCommerce screens. */
	public static function notice(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$st = self::state();
		if ( $st['done'] || $st['dismissed'] ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$id     = $screen ? (string) $screen->id : '';
		if ( false !== strpos( $id, self::PAGE ) ) {
			return;
		}
		if ( ! in_array( $id, array( 'dashboard', 'plugins', 'edit-product', 'woocommerce_page_wc-settings', 'woocommerce_page_' . SettingsPage::SLUG ), true ) ) {
			return;
		}
		$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=ffl_sot_setup_dismiss' ), 'ffl_sot_setup_dismiss' );
		echo '<div class="notice notice-info ffl-sot-setup-notice"><p><strong>' . esc_html__( 'FFL/SOT Checkout is active.', 'ffl-sot-checkout' ) . '</strong> ' . esc_html__( 'Set your home state, transfer fees and product classes before you take firearm orders. It takes about five minutes.', 'ffl-sot-checkout' ) . '</p><p><a class="button button-primary" href="' . esc_url( self::url( $st['step'] ) ) . '">' . esc_html__( 'Run setup', 'ffl-sot-checkout' ) . '</a> <a class="button-link" href="' . esc_url( $dismiss ) . '">' . esc_html__( 'Dismiss', 'ffl-sot-checkout' ) . '</a></p></div>';
	}

	public static function dismiss(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'ffl-sot-checkout' ) );
		}
		check_admin_referer( 'ffl_sot_setup_dismiss' );
		self::set_state( array( 'dismissed' => true ) );
		self::redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
	}

	/* ----- Facts and checklist ----- */

	/** Product ids that are FFL/NFA regulated (explicit flags or a classed category). */
	public static function regulated_product_ids( int $cap = 2000 ): array {
		$ids = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => array( 'publish', 'private', 'draft', 'pending' ),
				'posts_per_page' => $cap,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'meta_query'     => array(
					'relation' => 'OR',
					array(
						'key'     => Products::META_CLASS,
						'value'   => array_merge( ProductClass::gca_firearms(), ProductClass::nfa() ),
						'compare' => 'IN',
					),
					array(
						'key'   => Products::META_FFL,
						'value' => 'yes',
					),
					array(
						'key'   => Products::META_NFA,
						'value' => 'yes',
					),
				),
			)
		);
		$terms = array();
		foreach ( (array) get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'fields'     => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_key'   => Products::TERM_CLASS,
			)
		) as $t ) {
			if ( ProductClass::requires_ffl( (string) get_term_meta( (int) $t, Products::TERM_CLASS, true ) ) ) {
				$terms[] = (int) $t;
			}
		}
		if ( $terms ) {
			$ids = array_merge(
				$ids,
				get_posts(
					array(
						'post_type'      => 'product',
						'post_status'    => array( 'publish', 'private', 'draft', 'pending' ),
						'posts_per_page' => $cap,
						'fields'         => 'ids',
						'no_found_rows'  => true,
						// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
						'tax_query'      => array(
							array(
								'taxonomy'         => 'product_cat',
								'terms'            => $terms,
								'include_children' => true,
							),
						),
					)
				)
			);
		}
		$out = array();
		foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
			if ( Products::info( $id )['ffl'] ) {
				$out[] = $id;
			}
		}
		return $out;
	}

	public static function facts(): array {
		$ids     = self::regulated_product_ids();
		$virtual = 0;
		foreach ( array_slice( $ids, 0, 500 ) as $id ) {
			$p = wc_get_product( $id );
			if ( $p && ( $p->is_virtual() || $p->is_downloadable() ) ) {
				++$virtual;
			}
		}
		$gateways = 0;
		if ( function_exists( 'WC' ) && WC()->payment_gateways() ) {
			foreach ( WC()->payment_gateways()->payment_gateways() as $g ) {
				$gateways += ( isset( $g->enabled ) && 'yes' === $g->enabled ) ? 1 : 0;
			}
		}
		$example = false;
		foreach ( Restrictions::stored_rules() as $r ) {
			$example = $example || 0 === strpos( (string) ( $r['id'] ?? '' ), 'example-' );
		}
		return array(
			'home_state'           => Settings::home_state(),
			'pickup_enabled'       => Settings::yes( 'pickup_enabled' ),
			'fees'                 => Settings::fees(),
			'documents_email'      => (string) Settings::get( 'documents_email' ),
			'own_license'          => (string) Settings::get( 'own_license' ),
			'flagged_products'     => count( $ids ),
			'virtual_ffl_products' => $virtual,
			'shipping_enabled'     => function_exists( 'wc_shipping_enabled' ) ? wc_shipping_enabled() : true,
			'dealer_rows'          => (int) ( Repository::state()['rows'] ?? 0 ),
			'restrictions_enabled' => Restrictions::enabled(),
			'rule_count'           => count( Restrictions::rules() ),
			'example_rules_active' => $example,
			'reviewed_on'          => (string) Settings::get( 'restrictions_reviewed_on' ),
			'gateways'             => $gateways,
			'checkout'             => self::checkout_type(),
		);
	}

	/** 'block' | 'classic' | 'none'. */
	public static function checkout_type(): string {
		$id = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'checkout' ) : 0;
		$p  = $id > 0 ? get_post( $id ) : null;
		if ( ! $p ) {
			return 'none';
		}
		if ( has_block( 'woocommerce/checkout', $p ) ) {
			return 'block';
		}
		return has_shortcode( (string) $p->post_content, 'woocommerce_checkout' ) ? 'classic' : 'none';
	}

	/** Translated message and fix link for a check. */
	private static function message( string $code, array $facts ): array {
		$g = SettingsPage::url( 'general' );
		$m = array(
			'home_state_ok'           => array( __( 'Home state is set. In-store pickup can be offered to residents.', 'ffl-sot-checkout' ), '' ),
			'home_state_todo'         => array( __( 'Set your home state. Pickup is never offered until it is set.', 'ffl-sot-checkout' ), self::url( 'shop' ) ),
			'own_license_ok'          => array( __( 'Your own FFL number is set and hidden from the dealer finder.', 'ffl-sot-checkout' ), '' ),
			'own_license_info'        => array( __( 'Optional: add your own FFL number so customers cannot pick your shop as a ship-to dealer.', 'ffl-sot-checkout' ), self::url( 'shop' ) ),
			'own_license_warn'        => array( __( 'Your FFL number does not look like a 15-character license (X-XX-XXX-XX-XX-XXXXX).', 'ffl-sot-checkout' ), self::url( 'shop' ) ),
			'documents_email_ok'      => array( __( 'Dealer documents email is set.', 'ffl-sot-checkout' ), '' ),
			'documents_email_todo'    => array( __( 'Add the email address where receiving dealers send their FFL copies.', 'ffl-sot-checkout' ), self::url( 'shop' ) ),
			'pickup_ok'               => array( __( 'In-store pickup is on.', 'ffl-sot-checkout' ), '' ),
			'pickup_off'              => array( __( 'In-store pickup is off. Firearms can only ship to a dealer.', 'ffl-sot-checkout' ), self::url( 'fulfillment' ) ),
			'pickup_no_home'          => array( __( 'Pickup is switched on but stays hidden until you set your home state.', 'ffl-sot-checkout' ), self::url( 'shop' ) ),
			'fees_ok'                 => array( __( 'Transfer fees are set.', 'ffl-sot-checkout' ), '' ),
			'fees_zero'               => array( __( 'All transfer fees are $0. That is fine if transfers are free; otherwise set them.', 'ffl-sot-checkout' ), self::url( 'fulfillment' ) ),
			/* translators: %d: number of products. */
			'products_ok'             => array( sprintf( _n( '%d product needs an FFL transfer.', '%d products need an FFL transfer.', (int) $facts['flagged_products'], 'ffl-sot-checkout' ), (int) $facts['flagged_products'] ), admin_url( 'edit.php?post_type=product' ) ),
			'products_todo'           => array( __( 'No product is flagged as a firearm or NFA item yet. Give your categories a class, or use the FFL / NFA tab on each product.', 'ffl-sot-checkout' ), self::url( 'categories' ) ),
			/* translators: %d: number of products. */
			'virtual_warn'            => array( sprintf( __( '%d firearm or NFA products are marked virtual or downloadable, so WooCommerce skips shipping and the transfer choice. Untick Virtual on them.', 'ffl-sot-checkout' ), (int) $facts['virtual_ffl_products'] ), admin_url( 'edit.php?post_type=product' ) ),
			'shipping_warn'           => array( __( 'WooCommerce shipping is disabled. FFL items need shipping enabled to show the pickup and ship-to-dealer choices (WooCommerce → Settings → General → Shipping location(s)).', 'ffl-sot-checkout' ), admin_url( 'admin.php?page=wc-settings&tab=general' ) ),
			/* translators: %s: number of dealers. */
			'dealers_ok'              => array( sprintf( __( 'Dealer finder is ready (%s dealers).', 'ffl-sot-checkout' ), number_format_i18n( (int) $facts['dealer_rows'] ) ), SettingsPage::url( 'dealers' ) ),
			'dealers_info'            => array( __( 'Optional: import a dealer list so customers can search by ZIP. Until then they type their dealer in by hand.', 'ffl-sot-checkout' ), SettingsPage::url( 'dealers' ) ),
			'restrictions_ok'         => array( __( 'Restriction rules are on and have a review date.', 'ffl-sot-checkout' ), SettingsPage::url( 'restrictions' ) ),
			'restrictions_off'        => array( __( 'Restriction rules are off. Add your own rules if you need them.', 'ffl-sot-checkout' ), SettingsPage::url( 'restrictions' ) ),
			'restrictions_example'    => array( __( 'The labeled EXAMPLE rules are being enforced. Replace them with your own rules (they use the fake state ZZ).', 'ffl-sot-checkout' ), SettingsPage::url( 'restrictions' ) ),
			'restrictions_empty'      => array( __( 'Restriction enforcement is on, but the table is empty.', 'ffl-sot-checkout' ), SettingsPage::url( 'restrictions' ) ),
			'restrictions_unreviewed' => array( __( 'Restriction rules are on, but no counsel review date is recorded.', 'ffl-sot-checkout' ), SettingsPage::url( 'restrictions' ) ),
			'gateways_ok'             => array( __( 'A payment method is enabled.', 'ffl-sot-checkout' ), '' ),
			'gateways_todo'           => array( __( 'No payment method is enabled. Turn one on to take orders (Cash on delivery works for a test).', 'ffl-sot-checkout' ), admin_url( 'admin.php?page=wc-settings&tab=checkout' ) ),
			'checkout_missing'        => array( __( 'The WooCommerce checkout page has neither the Checkout block nor the [woocommerce_checkout] shortcode.', 'ffl-sot-checkout' ), admin_url( 'admin.php?page=wc-settings&tab=advanced' ) ),
		);
		return $m[ $code ] ?? array( $code, $g );
	}

	public static function render_checklist(): void {
		$facts  = self::facts();
		$checks = SetupStatus::checks( $facts );
		$n      = SetupStatus::counts( $checks );
		$icons  = array(
			SetupStatus::OK   => '✔',
			SetupStatus::TODO => '○',
			SetupStatus::WARN => '!',
			SetupStatus::INFO => 'i',
		);
		echo '<div class="ffl-sot-card"><h2>' . esc_html__( 'Setup checklist', 'ffl-sot-checkout' ) . '</h2>';
		echo '<p>' . esc_html(
			sprintf(
				/* translators: 1: done count, 2: to-do count, 3: warning count. */
				__( '%1$d done · %2$d to do · %3$d to review', 'ffl-sot-checkout' ),
				$n[ SetupStatus::OK ],
				$n[ SetupStatus::TODO ],
				$n[ SetupStatus::WARN ]
			)
		) . ' · ' . esc_html(
			sprintf(
				/* translators: %s: block or classic. */
				__( 'Checkout type: %s', 'ffl-sot-checkout' ),
				'block' === $facts['checkout'] ? __( 'block', 'ffl-sot-checkout' ) : ( 'classic' === $facts['checkout'] ? __( 'classic shortcode', 'ffl-sot-checkout' ) : __( 'not found', 'ffl-sot-checkout' ) )
			)
		) . '</p><ul class="ffl-sot-checklist">';
		foreach ( $checks as $c ) {
			[ $text, $link ] = self::message( $c['code'], $facts );
			echo '<li class="is-' . esc_attr( $c['status'] ) . '"><span class="ffl-sot-checklist__icon" aria-hidden="true">' . esc_html( $icons[ $c['status'] ] ) . '</span> ' . esc_html( $text );
			if ( $link && SetupStatus::OK !== $c['status'] ) {
				echo ' <a href="' . esc_url( $link ) . '">' . esc_html__( 'Fix', 'ffl-sot-checkout' ) . '</a>';
			}
			echo '</li>';
		}
		echo '</ul><p><a class="button" href="' . esc_url( self::url( 'shop' ) ) . '">' . esc_html__( 'Run the setup wizard', 'ffl-sot-checkout' ) . '</a></p>';
		echo '<p class="description">' . esc_html__( 'Before going live, place one test order of each kind (accessory only, in-store pickup, ship to dealer, NFA) with a test payment method such as Cash on delivery.', 'ffl-sot-checkout' ) . '</p></div>';
	}

	/* ----- Wizard ----- */

	private static function current_step(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$s = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : 'shop';
		return in_array( $s, self::STEPS, true ) ? $s : 'shop';
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$step   = self::current_step();
		$labels = array(
			'shop'        => __( 'Your shop', 'ffl-sot-checkout' ),
			'fulfillment' => __( 'Pickup and fees', 'ffl-sot-checkout' ),
			'categories'  => __( 'Product classes', 'ffl-sot-checkout' ),
			'dealers'     => __( 'Dealer list', 'ffl-sot-checkout' ),
			'done'        => __( 'Done', 'ffl-sot-checkout' ),
		);
		echo '<div class="wrap ffl-sot-admin ffl-sot-wizard"><h1>' . esc_html__( 'FFL/SOT Checkout setup', 'ffl-sot-checkout' ) . '</h1>';
		echo '<p class="ffl-sot-legal"><strong>' . esc_html__( 'Not legal advice.', 'ffl-sot-checkout' ) . '</strong> ' . esc_html__( 'This plugin applies the settings and rules you configure. You, the licensed dealer, are responsible for compliance with federal, state and local law.', 'ffl-sot-checkout' ) . '</p>';
		echo '<ol class="ffl-sot-steps">';
		$i = array_search( $step, self::STEPS, true );
		foreach ( self::STEPS as $n => $k ) {
			$cls = $n < $i ? 'is-done' : ( $n === $i ? 'is-current' : '' );
			echo '<li class="' . esc_attr( $cls ) . '">' . ( $n < $i ? '<a href="' . esc_url( self::url( $k ) ) . '">' . esc_html( $labels[ $k ] ) . '</a>' : esc_html( $labels[ $k ] ) ) . '</li>';
		}
		echo '</ol>';
		$n = get_transient( 'ffl_sot_setup_notice_' . get_current_user_id() );
		if ( is_array( $n ) ) {
			delete_transient( 'ffl_sot_setup_notice_' . get_current_user_id() );
			echo '<div class="notice notice-' . esc_attr( $n['type'] ) . ' inline"><p>' . esc_html( $n['text'] ) . '</p>';
			foreach ( (array) ( $n['list'] ?? array() ) as $l ) {
				echo '<p>• ' . esc_html( $l ) . '</p>';
			}
			echo '</div>';
		}
		if ( 'done' === $step ) {
			self::step_done();
		} else {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ffl-sot-card">';
			wp_nonce_field( 'ffl_sot_setup_' . $step );
			echo '<input type="hidden" name="action" value="ffl_sot_setup"><input type="hidden" name="step" value="' . esc_attr( $step ) . '">';
			call_user_func( array( __CLASS__, 'step_' . $step ) );
			echo '<p class="submit"><button type="submit" class="button button-primary">' . esc_html__( 'Save and continue', 'ffl-sot-checkout' ) . '</button> ';
			echo '<button type="submit" class="button" name="skip" value="1" formnovalidate>' . esc_html__( 'Skip this step', 'ffl-sot-checkout' ) . '</button></p></form>';
		}
		echo '<p><a href="' . esc_url( SettingsPage::url( 'general' ) ) . '">' . esc_html__( 'Exit to all settings', 'ffl-sot-checkout' ) . '</a></p></div>';
	}

	/** Store address from WooCommerce, used to prefill empty fields. */
	private static function store_defaults(): array {
		$country = (string) get_option( 'woocommerce_default_country', '' );
		$state   = 0 === strpos( $country, 'US:' ) ? substr( $country, 3 ) : '';
		return array(
			'shop_name'       => get_bloginfo( 'name' ),
			'home_state'      => $state,
			'shop_city'       => (string) get_option( 'woocommerce_store_city', '' ),
			'shop_zip'        => (string) get_option( 'woocommerce_store_postcode', '' ),
			'documents_email' => (string) get_option( 'admin_email', '' ),
		);
	}

	private static function val( string $key ): string {
		$v = (string) Settings::get( $key );
		if ( '' === $v ) {
			$d = self::store_defaults();
			$v = (string) ( $d[ $key ] ?? '' );
		}
		return $v;
	}

	private static function row( string $label, string $html, string $help = '', string $for = '' ): void {
		echo '<tr><th scope="row">' . ( $for ? '<label for="' . esc_attr( $for ) . '">' . esc_html( $label ) . '</label>' : esc_html( $label ) ) . '</th><td>';
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts by the caller.
		if ( $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	}

	private static function step_shop(): void {
		echo '<h2>' . esc_html__( 'Your shop', 'ffl-sot-checkout' ) . '</h2><p>' . esc_html__( 'Empty fields are filled in from your WooCommerce store address. Check them.', 'ffl-sot-checkout' ) . '</p><table class="form-table" role="presentation">';
		$states = array( '' => __( '— Select —', 'ffl-sot-checkout' ) ) + Settings::states();
		$sel    = '<select id="ffl_sot_w_home_state" name="ffl_sot[home_state]" required>';
		foreach ( $states as $k => $l ) {
			$sel .= '<option value="' . esc_attr( (string) $k ) . '"' . selected( self::val( 'home_state' ), (string) $k, false ) . '>' . esc_html( html_entity_decode( (string) $l ) ) . '</option>';
		}
		$sel .= '</select>';
		self::row( __( 'Shop name', 'ffl-sot-checkout' ), '<input type="text" class="regular-text" id="ffl_sot_w_shop_name" name="ffl_sot[shop_name]" value="' . esc_attr( self::val( 'shop_name' ) ) . '">', __( 'Used in customer transfer notes.', 'ffl-sot-checkout' ), 'ffl_sot_w_shop_name' );
		self::row( __( 'Home state', 'ffl-sot-checkout' ), $sel, __( 'The state your licensed premises is in. Pickup is offered only to residents of this state for handguns, receivers and NFA items.', 'ffl-sot-checkout' ), 'ffl_sot_w_home_state' );
		self::row( __( 'City', 'ffl-sot-checkout' ), '<input type="text" id="ffl_sot_w_shop_city" name="ffl_sot[shop_city]" value="' . esc_attr( self::val( 'shop_city' ) ) . '">', '', 'ffl_sot_w_shop_city' );
		self::row( __( 'ZIP', 'ffl-sot-checkout' ), '<input type="text" inputmode="numeric" pattern="[0-9]{5}(-[0-9]{4})?" id="ffl_sot_w_shop_zip" name="ffl_sot[shop_zip]" value="' . esc_attr( self::val( 'shop_zip' ) ) . '" class="small-text" style="width:7em">', __( 'Used by ZIP-prefix restriction rules on pickup orders.', 'ffl-sot-checkout' ), 'ffl_sot_w_shop_zip' );
		self::row( __( 'Your FFL number', 'ffl-sot-checkout' ), '<input type="text" class="regular-text code" id="ffl_sot_w_own_license" name="ffl_sot[own_license]" value="' . esc_attr( self::val( 'own_license' ) ) . '" placeholder="X-XX-XXX-XX-XX-XXXXX">', __( 'Optional. Hidden from the dealer finder and refused as a ship-to dealer.', 'ffl-sot-checkout' ), 'ffl_sot_w_own_license' );
		self::row( __( 'Dealer documents email', 'ffl-sot-checkout' ), '<input type="email" class="regular-text" id="ffl_sot_w_documents_email" name="ffl_sot[documents_email]" value="' . esc_attr( self::val( 'documents_email' ) ) . '">', __( 'Receiving dealers send their FFL (and SOT) copies here. Shown to customers on ship-to-dealer orders.', 'ffl-sot-checkout' ), 'ffl_sot_w_documents_email' );
		echo '</table>';
	}

	private static function money( string $key, string $label ): void {
		self::row( $label, '<input type="number" min="0" step="0.01" class="small-text" style="width:7em" id="ffl_sot_w_' . esc_attr( $key ) . '" name="ffl_sot[' . esc_attr( $key ) . ']" value="' . esc_attr( (string) Settings::get( $key ) ) . '"> ' . esc_html( get_woocommerce_currency_symbol() ), '', 'ffl_sot_w_' . $key );
	}

	private static function step_fulfillment(): void {
		$pickup = Settings::yes( 'pickup_enabled' ) || ! get_option( self::OPTION );
		echo '<h2>' . esc_html__( 'Pickup and transfer fees', 'ffl-sot-checkout' ) . '</h2><p>' . esc_html__( 'Firearms and NFA items get their own shipment with two choices: in-store pickup and ship to the customer\'s dealer. Other items keep your normal shipping rates.', 'ffl-sot-checkout' ) . '</p><table class="form-table" role="presentation">';
		self::row( __( 'In-store pickup', 'ffl-sot-checkout' ), '<label><input type="checkbox" name="ffl_sot[pickup_enabled]" value="yes"' . checked( $pickup, true, false ) . '> ' . esc_html__( 'Offer in-store pickup / transfer at my shop', 'ffl-sot-checkout' ) . '</label>' );
		self::row( __( 'Out-of-state long guns', 'ffl-sot-checkout' ), '<label><input type="checkbox" name="ffl_sot[allow_nonresident_long_gun]" value="yes"' . checked( Settings::yes( 'allow_nonresident_long_gun' ), true, false ) . '> ' . esc_html__( 'Let out-of-state buyers pick up rifles and shotguns', 'ffl-sot-checkout' ) . '</label>', __( 'Off by default. Handguns, receivers and NFA items are always home-state residents only for pickup.', 'ffl-sot-checkout' ) );
		self::money( 'fee_pickup', __( 'Pickup fee', 'ffl-sot-checkout' ) );
		self::money( 'fee_handgun', __( 'Ship to dealer: handgun / receiver', 'ffl-sot-checkout' ) );
		self::money( 'fee_long_gun', __( 'Ship to dealer: rifle / shotgun', 'ffl-sot-checkout' ) );
		self::money( 'fee_nfa', __( 'Ship to dealer: NFA item', 'ffl-sot-checkout' ) );
		$mode = (string) Settings::get( 'fee_mode' );
		self::row(
			__( 'Several FFL items', 'ffl-sot-checkout' ),
			'<label><input type="radio" name="ffl_sot[fee_mode]" value="highest_once"' . checked( 'highest_once', $mode, false ) . '> ' . esc_html__( 'Charge the highest fee once', 'ffl-sot-checkout' ) . '</label><br><label><input type="radio" name="ffl_sot[fee_mode]" value="per_item"' . checked( 'per_item', $mode, false ) . '> ' . esc_html__( 'Charge per item', 'ffl-sot-checkout' ) . '</label>'
		);
		$disp = (string) Settings::get( 'fee_display' );
		self::row(
			__( 'Show the fee as', 'ffl-sot-checkout' ),
			'<label><input type="radio" name="ffl_sot[fee_display]" value="shipping"' . checked( 'shipping', $disp, false ) . '> ' . esc_html__( 'The price of the pickup / ship-to-dealer choice (default)', 'ffl-sot-checkout' ) . '</label><br><label><input type="radio" name="ffl_sot[fee_display]" value="fee"' . checked( 'fee', $disp, false ) . '> ' . esc_html__( 'A separate "FFL transfer fee" line in the totals', 'ffl-sot-checkout' ) . '</label>',
			__( 'Fees are only what you charge. The customer\'s receiving dealer may charge their own transfer fee.', 'ffl-sot-checkout' )
		);
		echo '</table>';
	}

	private static function step_categories(): void {
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
			)
		);
		echo '<div class="notice notice-info inline"><p><strong>' . esc_html__( 'Checkout fields this plugin adds', 'ffl-sot-checkout' ) . '</strong> ' . esc_html__( 'Once a category or product is a firearm or NFA item, checkout shows:', 'ffl-sot-checkout' ) . '</p><ul class="ul-disc">';
		echo '<li>' . esc_html__( 'State of residence (required for firearm and NFA items)', 'ffl-sot-checkout' ) . '</li>';
		echo '<li>' . esc_html__( 'Eligibility checkbox (required for firearm and NFA items)', 'ffl-sot-checkout' ) . '</li>';
		echo '<li>' . esc_html__( 'NFA acknowledgement checkbox (required when the cart has an NFA item)', 'ffl-sot-checkout' ) . '</li>';
		echo '</ul><p>' . esc_html__( 'If your theme or another plugin already asks for any of these, turn off the duplicate here so customers do not see it twice.', 'ffl-sot-checkout' ) . '</p>';
		foreach ( array(
			'field_residence'   => __( 'Show "State of residence"', 'ffl-sot-checkout' ),
			'field_eligibility' => __( 'Show the eligibility checkbox', 'ffl-sot-checkout' ),
			'field_nfa_ack'     => __( 'Show the NFA acknowledgement', 'ffl-sot-checkout' ),
		) as $k => $label ) {
			echo '<label style="display:block"><input type="checkbox" name="' . esc_attr( $k ) . '" value="yes"' . checked( 'no' !== Settings::get( $k ), true ) . '> ' . esc_html( $label ) . '</label>';
		}
		echo '</div>';
		echo '<h2>' . esc_html__( 'Product classes', 'ffl-sot-checkout' ) . '</h2><p>' . esc_html__( 'The class decides which checkout fields, pickup rules, fees and restriction rules apply. Give each category a class; products inherit it unless the product sets its own on its FFL / NFA tab.', 'ffl-sot-checkout' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'The suggestions come only from the category name. Check every one before you save.', 'ffl-sot-checkout' ) . ' <button type="button" class="button button-small ffl-sot-apply-suggestions">' . esc_html__( 'Use the suggestions for empty rows', 'ffl-sot-checkout' ) . '</button></p>';
		if ( ! is_array( $terms ) || ! $terms ) {
			echo '<p>' . esc_html__( 'No product categories yet. You can set a class on each product instead.', 'ffl-sot-checkout' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped ffl-sot-cat-table"><thead><tr><th>' . esc_html__( 'Category', 'ffl-sot-checkout' ) . '</th><th>' . esc_html__( 'Products', 'ffl-sot-checkout' ) . '</th><th>' . esc_html__( 'Class', 'ffl-sot-checkout' ) . '</th><th>' . esc_html__( 'Suggestion', 'ffl-sot-checkout' ) . '</th></tr></thead><tbody>';
		$opts = Products::class_options();
		foreach ( $terms as $t ) {
			$cur  = (string) get_term_meta( $t->term_id, Products::TERM_CLASS, true );
			$hint = SetupStatus::guess_class( $t->name );
			echo '<tr><td>' . esc_html( $t->parent ? '— ' . $t->name : $t->name ) . '</td><td>' . esc_html( number_format_i18n( (int) $t->count ) ) . '</td><td><select name="cat[' . esc_attr( (string) $t->term_id ) . ']" data-suggest="' . esc_attr( $hint ) . '" aria-label="' . esc_attr( $t->name ) . '">';
			foreach ( $opts as $k => $l ) {
				echo '<option value="' . esc_attr( $k ) . '"' . selected( $cur, $k, false ) . '>' . esc_html( '' === $k ? __( '— None —', 'ffl-sot-checkout' ) : $l ) . '</option>';
			}
			echo '</select></td><td>' . esc_html( '' !== $hint ? ( $opts[ $hint ] ?? $hint ) : '—' ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	private static function step_dealers(): void {
		$s = Repository::state();
		echo '<h2>' . esc_html__( 'Dealer list (optional)', 'ffl-sot-checkout' ) . '</h2>';
		if ( ! empty( $s['rows'] ) ) {
			/* translators: %s: dealer count. */
			echo '<p class="ffl-sot-ok">✔ ' . esc_html( sprintf( __( 'A dealer list is imported (%s dealers).', 'ffl-sot-checkout' ), number_format_i18n( (int) $s['rows'] ) ) ) . '</p>';
		}
		echo '<p>' . esc_html__( 'The dealer finder lets customers search for their receiving dealer by ZIP. Without a list they type the dealer in by hand, which always works.', 'ffl-sot-checkout' ) . '</p><ul class="ul-disc">';
		echo '<li>' . esc_html__( 'Full list: the public ATF "complete list of FFLs" (monthly) plus the Census ZCTA gazetteer for ZIP locations.', 'ffl-sot-checkout' ) . '</li>';
		echo '<li>' . esc_html__( 'Short list: a CSV you make yourself with the columns license, name, city, state, zip (street and phone optional), for example the dealers you work with most.', 'ffl-sot-checkout' ) . '</li></ul>';
		echo '<p><a class="button" href="' . esc_url( SettingsPage::url( 'dealers' ) ) . '">' . esc_html__( 'Open the dealer list import', 'ffl-sot-checkout' ) . '</a></p>';
		echo '<p class="description"><code>wp ffl-sot import --ffl=1226-ffl-list.csv --zcta=2024_Gaz_zcta_national.txt</code></p>';
	}

	private static function step_done(): void {
		self::set_state(
			array(
				'done' => true,
				'step' => 'done',
			)
		);
		echo '<div class="ffl-sot-card"><h2>' . esc_html__( 'You are set up', 'ffl-sot-checkout' ) . '</h2><p>' . esc_html__( 'Here is what is left. You can come back to this checklist any time from the Setup tab.', 'ffl-sot-checkout' ) . '</p></div>';
		self::render_checklist();
	}

	/* ----- Save ----- */

	private static function flash( string $type, string $text, array $list = array() ): void {
		set_transient(
			'ffl_sot_setup_notice_' . get_current_user_id(),
			array(
				'type' => $type,
				'text' => $text,
				'list' => $list,
			),
			60
		);
	}

	public static function save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'ffl-sot-checkout' ) );
		}
		$step = isset( $_POST['step'] ) ? sanitize_key( wp_unslash( $_POST['step'] ) ) : '';
		$step = in_array( $step, self::STEPS, true ) ? $step : 'shop';
		check_admin_referer( 'ffl_sot_setup_' . $step );
		$next = self::STEPS[ min( count( self::STEPS ) - 1, (int) array_search( $step, self::STEPS, true ) + 1 ) ];
		if ( ! empty( $_POST['skip'] ) ) {
			self::set_state( array( 'step' => $next ) );
			self::redirect( self::url( $next ) );
			return;
		}
		$in   = isset( $_POST['ffl_sot'] ) && is_array( $_POST['ffl_sot'] ) ? map_deep( wp_unslash( $_POST['ffl_sot'] ), 'sanitize_text_field' ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$warn = array();
		if ( 'shop' === $step ) {
			$v = SettingsPage::validate_shop( $in );
			Settings::update( $v['values'] );
			$warn = $v['warnings'];
			if ( '' === $v['values']['home_state'] ) {
				$warn[] = __( 'No home state yet: in-store pickup stays off until you set it.', 'ffl-sot-checkout' );
			}
		} elseif ( 'fulfillment' === $step ) {
			$up = array(
				'pickup_enabled'             => 'yes' === ( $in['pickup_enabled'] ?? '' ) ? 'yes' : 'no',
				'allow_nonresident_long_gun' => 'yes' === ( $in['allow_nonresident_long_gun'] ?? '' ) ? 'yes' : 'no',
				'fee_mode'                   => 'per_item' === ( $in['fee_mode'] ?? '' ) ? 'per_item' : 'highest_once',
				'fee_display'                => 'fee' === ( $in['fee_display'] ?? '' ) ? 'fee' : 'shipping',
			);
			foreach ( array( 'fee_pickup', 'fee_handgun', 'fee_long_gun', 'fee_nfa' ) as $k ) {
				$raw = (string) ( $in[ $k ] ?? '0' );
				if ( '' !== $raw && ( ! is_numeric( $raw ) || (float) $raw < 0 ) ) {
					/* translators: %s: the value typed. */
					$warn[] = sprintf( __( 'A fee of "%s" is not a positive amount and was saved as 0.', 'ffl-sot-checkout' ), $raw );
				}
				$up[ $k ] = (string) \FflSotCheckout\Core\FeeCalculator::money( $raw );
			}
			Settings::update( $up );
		} elseif ( 'categories' === $step ) {
			Settings::update(
				array(
					'field_residence'   => empty( $_POST['field_residence'] ) ? 'no' : 'yes',
					'field_eligibility' => empty( $_POST['field_eligibility'] ) ? 'no' : 'yes',
					'field_nfa_ack'     => empty( $_POST['field_nfa_ack'] ) ? 'no' : 'yes',
				)
			);
			$cats = isset( $_POST['cat'] ) && is_array( $_POST['cat'] ) ? map_deep( wp_unslash( $_POST['cat'] ), 'sanitize_key' ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$n    = 0;
			foreach ( $cats as $term_id => $class ) {
				$term_id = absint( $term_id );
				if ( ! $term_id || ! term_exists( $term_id, 'product_cat' ) || ! ProductClass::is_valid( (string) $class ) ) {
					continue;
				}
				if ( (string) get_term_meta( $term_id, Products::TERM_CLASS, true ) !== (string) $class ) {
					update_term_meta( $term_id, Products::TERM_CLASS, (string) $class );
					++$n;
				}
			}
			Products::flush_cache();
			/* translators: %d: number of categories. */
			self::flash( 'success', sprintf( _n( 'Updated %d category.', 'Updated %d categories.', $n, 'ffl-sot-checkout' ), $n ) );
		}
		if ( $warn ) {
			self::flash( 'warning', __( 'Saved, with notes:', 'ffl-sot-checkout' ), $warn );
		}
		self::set_state( array( 'step' => $next ) );
		self::redirect( self::url( $next ) );
	}

	/**
	 * Redirect after a wizard action. Keep going quietly under WP-CLI or if
	 * headers were already sent; the browser still redirects and stops.
	 *
	 * @param string $url Destination URL.
	 */
	private static function redirect( string $url ): void {
		if ( ( defined( 'WP_CLI' ) && WP_CLI ) || headers_sent() ) {
			return;
		}
		wp_safe_redirect( $url );
		exit;
	}

	/** True for a 15-character license or the 8-digit short form. */
	public static function license_ok( string $s ): bool {
		return '' === trim( $s ) || License::is_plausible( $s );
	}
}
