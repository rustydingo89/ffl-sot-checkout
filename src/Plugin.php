<?php
/**
 * Bootstrap.
 *
 * @package FflSotCheckout
 */

namespace FflSotCheckout;

defined( 'ABSPATH' ) || exit;

/**
 * Wires every component.
 */
final class Plugin {

	private static ?Plugin $instance = null;

	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function boot(): void {
		load_plugin_textdomain( 'ffl-sot-checkout', false, dirname( plugin_basename( FFL_SOT_FILE ) ) . '/languages' );

		Dealers\Repository::maybe_upgrade();
		Products::init();
		Cart::init();
		Shipping\TransferRates::init();
		Checkout\Fields::init();
		Checkout\Validator::init();
		Restrictions\Service::init();
		Dealers\Rest::init();
		Orders\AdminBox::init();
		Orders\Customer::init();
		Admin\SettingsPage::init();
		Grok\FlagSuggestions::init();
		Grok\Explain::init();
		Grok\CopyDrafts::init();

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'ffl-sot', Dealers\Cli::class );
		}
	}
}
