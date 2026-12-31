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
		Dealers\Repository::maybe_upgrade();
		Products::init();
		Cart::init();
		Shipping\TransferRates::init();
		Checkout\Fields::init();
		Checkout\Validator::init();
		Restrictions\Service::init();
		Dealers\Rest::init();
		Orders\AdminBox::init();
		Orders\ListColumn::init();
		Orders\Customer::init();
		Admin\SettingsPage::init();
		Admin\SetupWizard::init();
		add_action( 'admin_init', array( $this, 'privacy_policy' ) );
		Grok\AiClient\AiBridge::init();
		Grok\FlagSuggestions::init();
		Grok\Explain::init();
		Grok\CopyDrafts::init();

		/**
		 * Fires once the plugin has registered all of its features.
		 *
		 * Add-ons can hook here to know the free core is active.
		 *
		 * @since 0.2.2
		 *
		 * @param string $version Core plugin version.
		 */
		do_action( 'ffl_sot_loaded', FFL_SOT_VERSION );

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'ffl-sot', Dealers\Cli::class );
		}
	}

	/**
	 * Suggested privacy-policy text for Settings → Privacy.
	 */
	public function privacy_policy(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$content  = '<p>' . esc_html__( 'FFL/SOT Checkout stores transfer details you and your customers enter (state of residence, eligibility acknowledgements, and receiving-dealer name, license number, city and phone) on the WooCommerce order. Product compliance flags and your restriction rules are stored in your WordPress database. An optional anonymous block log records rule IDs, product IDs and classes, states, the first three ZIP digits and fulfillment type — not customer names, emails or full addresses.', 'ffl-sot-checkout' ) . '</p>';
		$content .= '<p>' . esc_html__( 'Optional Grok tools are off by default. If a shop administrator enables them, enters their own xAI API key and clicks a tool, the plugin sends product names, categories, blocked-cart summaries or shop settings (after redaction) to the xAI API. Customer names, addresses, emails, phone numbers and license numbers are never sent. Nothing is sent at checkout or on a schedule.', 'ffl-sot-checkout' ) . '</p>';
		$content .= '<p>' . esc_html__( 'The dealer finder does not contact ATF or the Census Bureau by itself. A shop administrator may optionally download the public ATF Federal Firearms Listings file and the Census ZCTA gazetteer and import them. Those downloads send only a request for the public files; they do not send customer or order data.', 'ffl-sot-checkout' ) . '</p>';
		wp_add_privacy_policy_content( __( 'FFL/SOT Checkout', 'ffl-sot-checkout' ), wp_kses_post( $content ) );
	}
}
