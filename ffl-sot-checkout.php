<?php
/**
 * Plugin Name:          FFL/SOT Checkout for WooCommerce
 * Plugin URI:           https://github.com/rustydingo89/ffl-sot-checkout
 * Description:          Free checkout toolkit for small FFL/SOT dealers: product FFL/NFA flags, conditional transfer fields, a self-hosted FFL dealer finder, home-state pickup rules, a dealer-maintained state restriction table, transfer shipping fees, and optional Grok-assisted admin tools.
 * Version:              0.3.1
 * Requires at least:    6.5
 * Requires PHP:         8.1
 * Requires Plugins:     woocommerce
 * WC requires at least: 9.9
 * WC tested up to:      11.3
 * Author:               Rusty Dingo Arms
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          ffl-sot-checkout
 * Domain Path:          /languages
 *
 * @package FflSotCheckout
 */

defined( 'ABSPATH' ) || exit;

define( 'FFL_SOT_VERSION', '0.3.1' );
define( 'FFL_SOT_FILE', __FILE__ );
define( 'FFL_SOT_DIR', plugin_dir_path( __FILE__ ) );
define( 'FFL_SOT_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register(
	static function ( $class ) {
		$prefix = 'FflSotCheckout\\';
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}
		$rel  = str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) );
		$file = FFL_SOT_DIR . 'src/' . $rel . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

// Optional, opt-in Freemius integration. A failure here must not stop the free plugin.
try {
	require_once __DIR__ . '/freemius-init.php';
	ffl_sot_checkout_fs();
	do_action( 'ffl_sot_checkout_fs_loaded' );
} catch ( \Throwable $ffl_sot_fs_error ) {
	unset( $ffl_sot_fs_error );
}

// Declare HPOS and cart/checkout block compatibility.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

register_activation_hook(
	__FILE__,
	static function () {
		\FflSotCheckout\Dealers\Repository::install();
		update_option( 'ffl_sot_flush_rewrite', 1, false );
		// Recount shipping methods so the transfer choices show on a store with no shipping zones.
		delete_transient( 'wc_shipping_method_count' );
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				static function () {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'FFL/SOT Checkout needs WooCommerce to be active.', 'ffl-sot-checkout' ) . '</p></div>';
				}
			);
			return;
		}
		\FflSotCheckout\Plugin::instance()->boot();
	},
	20
);
