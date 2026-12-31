<?php
/**
 * WooCommerce → FFL/SOT Checkout settings.
 *
 * Tabs: General (shop, pickup, fees, copy), Restrictions (rules table,
 * block log), Dealer list (import), Grok (optional AI tools).
 *
 * @package FflSotCheckout
 */

namespace FflSotCheckout\Admin;

use FflSotCheckout\Core\ExampleRules;
use FflSotCheckout\Core\License;
use FflSotCheckout\Core\ProductClass;
use FflSotCheckout\Core\RestrictionEngine;
use FflSotCheckout\Dealers\Importer;
use FflSotCheckout\Dealers\Repository;
use FflSotCheckout\Grok\Client;
use FflSotCheckout\Grok\CopyDrafts;
use FflSotCheckout\Grok\Explain;
use FflSotCheckout\Grok\FlagSuggestions;
use FflSotCheckout\Restrictions\Service as Restrictions;
use FflSotCheckout\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Settings page.
 */
final class SettingsPage {

	public const SLUG = 'ffl-sot';

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 55 );
		add_action( 'admin_post_ffl_sot_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_ffl_sot_import', array( __CLASS__, 'import' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( FFL_SOT_FILE ), array( __CLASS__, 'links' ) );
	}

	public static function menu(): void {
		add_submenu_page( 'woocommerce', __( 'FFL/SOT Checkout', 'ffl-sot-checkout' ), __( 'FFL/SOT Checkout', 'ffl-sot-checkout' ), 'manage_woocommerce', self::SLUG, array( __CLASS__, 'render' ) );
	}

	public static function links( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'ffl-sot-checkout' ) . '</a>' );
		return $links;
	}

	public static function url( string $tab = 'general', array $args = array() ): string {
		return add_query_arg(
			array_merge(
				array(
					'page' => self::SLUG,
					'tab'  => $tab,
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	public static function assets( $hook ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page     = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$is_order = function_exists( 'wc_get_page_screen_id' ) && in_array( $hook, array( 'post.php', wc_get_page_screen_id( 'shop-order' ) ), true );
		if ( in_array( $page, array( self::SLUG, FlagSuggestions::PAGE, SetupWizard::PAGE, 'wc-orders' ), true ) || $is_order || in_array( $hook, array( 'edit.php', 'edit-tags.php' ), true ) ) {
			wp_enqueue_style( 'ffl-sot-admin', FFL_SOT_URL . 'assets/css/admin.css', array(), FFL_SOT_VERSION );
			wp_enqueue_script( 'ffl-sot-admin', FFL_SOT_URL . 'assets/js/admin.js', array(), FFL_SOT_VERSION, true );
		}
	}

	private static function tabs(): array {
		return array(
			'setup'        => __( 'Setup', 'ffl-sot-checkout' ),
			'general'      => __( 'General', 'ffl-sot-checkout' ),
			'restrictions' => __( 'Restrictions', 'ffl-sot-checkout' ),
			'dealers'      => __( 'Dealer list', 'ffl-sot-checkout' ),
			'grok'         => __( 'Grok (optional)', 'ffl-sot-checkout' ),
		);
	}

	/** General-tab field definitions: key => [type, label, help, extra]. */
	/** Lists the checkout fields this plugin adds, so stores can turn off duplicates. */
	public static function duplicate_fields_notice(): void {
		echo '<div class="notice notice-info inline"><p><strong>' . esc_html__( 'Checkout fields this plugin adds', 'ffl-sot-checkout' ) . '</strong> ' . esc_html__( 'When the cart has a firearm or NFA item, checkout shows:', 'ffl-sot-checkout' ) . '</p><ul style="list-style:disc;margin-left:2em">';
		echo '<li>' . esc_html__( 'State of residence (required for firearm and NFA items)', 'ffl-sot-checkout' ) . '</li>';
		echo '<li>' . esc_html__( 'Eligibility checkbox (required for firearm and NFA items)', 'ffl-sot-checkout' ) . '</li>';
		echo '<li>' . esc_html__( 'NFA acknowledgement checkbox (required when the cart has an NFA item)', 'ffl-sot-checkout' ) . '</li>';
		echo '</ul><p>' . esc_html__( 'If your theme or another plugin already asks for any of these, turn off the duplicate under Checkout fields below, or remove your own field. A turned-off field can read your existing field through the ffl_sot_checkout_field_map filter.', 'ffl-sot-checkout' ) . '</p></div>';
	}

	private static function general_fields(): array {
		$states = array( '' => __( '— Select —', 'ffl-sot-checkout' ) ) + Settings::states();
		return array(
			__( 'Your shop', 'ffl-sot-checkout' )     => array(
				'shop_name'       => array( 'text', __( 'Shop name', 'ffl-sot-checkout' ), __( 'Used in customer notes. Defaults to the site title.', 'ffl-sot-checkout' ) ),
				'home_state'      => array( 'select', __( 'Home state', 'ffl-sot-checkout' ), __( 'The state your licensed premises is in. In-store pickup is offered only when this is set.', 'ffl-sot-checkout' ), $states ),
				'shop_city'       => array( 'text', __( 'City', 'ffl-sot-checkout' ), '' ),
				'shop_zip'        => array( 'text', __( 'ZIP', 'ffl-sot-checkout' ), __( 'Used for ZIP-prefix restriction rules on pickup orders.', 'ffl-sot-checkout' ) ),
				'own_license'     => array( 'text', __( 'Your FFL number', 'ffl-sot-checkout' ), __( 'Optional. Hidden from dealer search and refused as a ship-to dealer (customers choose pickup instead).', 'ffl-sot-checkout' ) ),
				'documents_email' => array( 'email', __( 'Dealer documents email', 'ffl-sot-checkout' ), __( 'Where receiving dealers send their FFL / SOT copies. Shown to customers on dealer orders.', 'ffl-sot-checkout' ) ),
			),
			__( 'Pickup and residency', 'ffl-sot-checkout' ) => array(
				'pickup_enabled'             => array( 'checkbox', __( 'Offer in-store pickup / transfer', 'ffl-sot-checkout' ), '' ),
				'allow_nonresident_long_gun' => array( 'checkbox', __( 'Allow out-of-state buyers to pick up rifles and shotguns', 'ffl-sot-checkout' ), __( 'Off by default. Handguns, receivers, other firearms and NFA items are always home-state residents only for pickup; out-of-state buyers must ship to a dealer.', 'ffl-sot-checkout' ) ),
			),
			__( 'Transfer fees', 'ffl-sot-checkout' ) => array(
				'fee_pickup'     => array( 'money', __( 'In-store pickup', 'ffl-sot-checkout' ), '' ),
				'fee_handgun'    => array( 'money', __( 'Ship to dealer: handgun / receiver / other firearm', 'ffl-sot-checkout' ), '' ),
				'fee_long_gun'   => array( 'money', __( 'Ship to dealer: rifle / shotgun', 'ffl-sot-checkout' ), '' ),
				'fee_nfa'        => array( 'money', __( 'Ship to dealer: NFA item', 'ffl-sot-checkout' ), '' ),
				'fee_mode'       => array(
					'select',
					__( 'Multiple items', 'ffl-sot-checkout' ),
					'',
					array(
						'highest_once' => __( 'Charge the highest fee once', 'ffl-sot-checkout' ),
						'per_item'     => __( 'Charge per item', 'ffl-sot-checkout' ),
					),
				),
				'fee_display'    => array(
					'select',
					__( 'Show the fee as', 'ffl-sot-checkout' ),
					__( 'A separate fee line keeps the transfer fee apart from shipping in totals, emails and reports. The pickup / ship-to-dealer choice then shows as free.', 'ffl-sot-checkout' ),
					array(
						'shipping' => __( 'The price of the pickup / ship-to-dealer choice', 'ffl-sot-checkout' ),
						'fee'      => __( 'A separate fee line in the totals', 'ffl-sot-checkout' ),
					),
				),
				'fee_line_label' => array( 'text', __( 'Fee line label', 'ffl-sot-checkout' ), __( 'Used when the fee is a separate line.', 'ffl-sot-checkout' ) ),
				'pickup_label'   => array( 'text', __( 'Pickup rate label', 'ffl-sot-checkout' ), '' ),
				'dealer_label'   => array( 'text', __( 'Ship-to-dealer rate label', 'ffl-sot-checkout' ), '' ),
			),
			__( 'Checkout fields', 'ffl-sot-checkout' )   => array(
				'field_residence'   => array( 'checkbox', __( 'Show "State of residence"', 'ffl-sot-checkout' ), __( 'Turn off if your theme or another plugin already asks for it. Map your field with the ffl_sot_checkout_field_map filter; otherwise the shipping (or billing) state is used for residence rules.', 'ffl-sot-checkout' ) ),
				'field_eligibility' => array( 'checkbox', __( 'Show the eligibility checkbox', 'ffl-sot-checkout' ), __( 'Turn off if your store already has an age or eligibility checkbox. Its required check is skipped unless it is mapped.', 'ffl-sot-checkout' ) ),
				'field_nfa_ack'     => array( 'checkbox', __( 'Show the NFA acknowledgement', 'ffl-sot-checkout' ), __( 'Turn off if your store already has an NFA acknowledgement. Its required check is skipped unless it is mapped.', 'ffl-sot-checkout' ) ),
			),
			__( 'Checkout copy', 'ffl-sot-checkout' ) => array(
				'eligibility_text' => array( 'textarea', __( 'Eligibility statement', 'ffl-sot-checkout' ), __( 'Required checkbox on every FFL order. Write it for your shop.', 'ffl-sot-checkout' ) ),
				'nfa_ack_text'     => array( 'textarea', __( 'NFA acknowledgement', 'ffl-sot-checkout' ), __( 'Required checkbox when the cart has an NFA item.', 'ffl-sot-checkout' ) ),
				'nfa_checklist'    => array( 'textarea', __( 'NFA pickup checklist', 'ffl-sot-checkout' ), __( 'Your own checklist, shown on NFA in-store pickup orders. Draft one on the Grok tab if you like.', 'ffl-sot-checkout' ) ),
				'show_badges'      => array( 'checkbox', __( 'Show FFL / NFA badges in the catalog', 'ffl-sot-checkout' ), '' ),
			),
			__( 'Data', 'ffl-sot-checkout' )          => array(
				'delete_data_on_uninstall' => array( 'checkbox', __( 'Delete product and order transfer data when the plugin is deleted', 'ffl-sot-checkout' ), __( 'Settings and dealer tables are always removed. Leave this off to keep order records.', 'ffl-sot-checkout' ) ),
			),
		);
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general';
		$tab = isset( self::tabs()[ $tab ] ) ? $tab : 'general';
		// phpcs:enable
		echo '<div class="wrap ffl-sot-admin"><h1 class="wp-heading-inline">' . esc_html__( 'FFL/SOT Checkout', 'ffl-sot-checkout' ) . '</h1> <a class="page-title-action" href="' . esc_url( SetupWizard::url() ) . '">' . esc_html__( 'Run setup wizard', 'ffl-sot-checkout' ) . '</a><hr class="wp-header-end">';
		echo '<p class="ffl-sot-legal"><strong>' . esc_html__( 'Not legal advice.', 'ffl-sot-checkout' ) . '</strong> ' . esc_html__( 'This plugin applies the settings and rules you configure. You, the licensed dealer, are responsible for compliance with federal, state and local law.', 'ffl-sot-checkout' ) . '</p>';
		echo '<nav class="nav-tab-wrapper">';
		foreach ( self::tabs() as $k => $label ) {
			echo '<a class="nav-tab' . ( $k === $tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( self::url( $k ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';
		self::notices();
		call_user_func( array( __CLASS__, 'tab_' . $tab ) );
		echo '</div>';
	}

	private static function notices(): void {
		$n = get_transient( 'ffl_sot_notice_' . get_current_user_id() );
		if ( ! is_array( $n ) ) {
			return;
		}
		delete_transient( 'ffl_sot_notice_' . get_current_user_id() );
		echo '<div class="notice notice-' . esc_attr( $n['type'] ) . ' is-dismissible"><p>' . esc_html( $n['text'] ) . '</p>';
		foreach ( (array) ( $n['list'] ?? array() ) as $l ) {
			echo '<p>• ' . esc_html( $l ) . '</p>';
		}
		echo '</div>';
	}

	private static function notice( string $type, string $text, array $list = array() ): void {
		set_transient(
			'ffl_sot_notice_' . get_current_user_id(),
			array(
				'type' => $type,
				'text' => $text,
				'list' => $list,
			),
			60
		);
	}

	private static function form_open( string $tab ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" enctype="multipart/form-data">';
		wp_nonce_field( 'ffl_sot_save_' . $tab );
		echo '<input type="hidden" name="action" value="ffl_sot_save"><input type="hidden" name="tab" value="' . esc_attr( $tab ) . '">';
	}

	private static function field( string $key, array $def ): void {
		[ $type, $label, $help ] = $def;
		$val                     = Settings::get( $key );
		$name                    = 'ffl_sot[' . $key . ']';
		$id                      = 'ffl_sot_' . $key;
		echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>';
		switch ( $type ) {
			case 'checkbox':
				echo '<label><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="yes"' . checked( 'yes', $val, false ) . '> ' . esc_html__( 'Enabled', 'ffl-sot-checkout' ) . '</label>';
				break;
			case 'select':
				echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
				foreach ( $def[3] as $k => $l ) {
					echo '<option value="' . esc_attr( (string) $k ) . '"' . selected( (string) $val, (string) $k, false ) . '>' . esc_html( html_entity_decode( (string) $l ) ) . '</option>';
				}
				echo '</select>';
				break;
			case 'textarea':
				echo '<textarea id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" rows="4" class="large-text">' . esc_textarea( (string) $val ) . '</textarea>';
				break;
			case 'money':
				echo '<input type="number" min="0" step="0.01" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $val ) . '" class="small-text"> ' . esc_html( get_woocommerce_currency_symbol() );
				break;
			default:
				echo '<input type="' . esc_attr( 'email' === $type ? 'email' : 'text' ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $val ) . '" class="regular-text">';
		}
		if ( $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	}

	private static function tab_setup(): void {
		SetupWizard::render_checklist();
	}

	private static function tab_general(): void {
		self::duplicate_fields_notice();
		self::form_open( 'general' );
		foreach ( self::general_fields() as $section => $fields ) {
			echo '<h2>' . esc_html( $section ) . '</h2><table class="form-table" role="presentation">';
			foreach ( $fields as $k => $def ) {
				self::field( $k, $def );
			}
			echo '</table>';
		}
		submit_button();
		echo '</form>';
	}

	/* ----- Restrictions ----- */

	private static function tab_restrictions(): void {
		$rules    = Restrictions::stored_rules();
		$reviewed = (string) Settings::get( 'restrictions_reviewed_on' );
		echo '<div class="ffl-sot-counsel notice notice-warning inline"><p><strong>' . esc_html__( 'Verify with counsel. You, the dealer, are responsible.', 'ffl-sot-checkout' ) . '</strong> ' . esc_html(
			sprintf(
				/* translators: %s: date. */
				__( 'This plugin ships no legal rules. The optional example table (written %s) uses a fake state code "ZZ" and shows the format only. State and local laws change; review every rule you add with your compliance counsel and record the review date below.', 'ffl-sot-checkout' ),
				ExampleRules::WRITTEN_ON
			)
		) . '</p></div>';
		self::form_open( 'restrictions' );
		echo '<table class="form-table" role="presentation">';
		self::field( 'restrictions_enabled', array( 'checkbox', __( 'Enforce restriction rules', 'ffl-sot-checkout' ), __( 'Blocks the cart and checkout (server side) and hides payment methods while a rule matches.', 'ffl-sot-checkout' ) ) );
		echo '<tr><th scope="row"><label for="ffl_sot_reviewed">' . esc_html__( 'Rules last reviewed with counsel', 'ffl-sot-checkout' ) . '</label></th><td><input type="date" id="ffl_sot_reviewed" name="ffl_sot[restrictions_reviewed_on]" value="' . esc_attr( $reviewed ) . '"></td></tr></table>';

		$classes = array( '*' => __( 'Any item', 'ffl-sot-checkout' ) ) + array_slice( \FflSotCheckout\Products::class_options(), 1, null, true );
		echo '<h2>' . esc_html__( 'Rules', 'ffl-sot-checkout' ) . '</h2><p class="description">' . esc_html__( 'A rule blocks the listed product classes when the destination (where the item is delivered: the address, the receiving dealer, or your shop for pickup) and/or the buyer\'s state of residence matches. ZIP prefixes narrow a rule to localities (destination only). Add rules from code with the ffl_sot_restriction_rules filter.', 'ffl-sot-checkout' ) . '</p>';
		echo '<table class="widefat ffl-sot-rules"><thead><tr><th>' . esc_html__( 'ID', 'ffl-sot-checkout' ) . '</th><th>' . esc_html__( 'Classes', 'ffl-sot-checkout' ) . '</th><th>' . esc_html__( 'States / ZIP prefixes', 'ffl-sot-checkout' ) . '</th><th>' . esc_html__( 'Applies to', 'ffl-sot-checkout' ) . '</th><th>' . esc_html__( 'Message and source', 'ffl-sot-checkout' ) . '</th><th></th></tr></thead><tbody>';
		$i = 0;
		foreach ( $rules as $r ) {
			self::rule_row( (string) $i++, $r, $classes );
		}
		echo '</tbody><tfoot><tr><td colspan="6"><button type="button" class="button ffl-sot-add-rule">' . esc_html__( '+ Add rule', 'ffl-sot-checkout' ) . '</button></td></tr></tfoot></table>';
		echo '<template id="ffl-sot-rule-template">';
		self::rule_row( '__i__', array(), $classes );
		echo '</template>';
		echo '<details class="ffl-sot-json"><summary>' . esc_html__( 'Import / export JSON', 'ffl-sot-checkout' ) . '</summary><p class="description">' . esc_html__( 'Paste a JSON array to replace the table, or copy the current rules.', 'ffl-sot-checkout' ) . '</p><textarea name="rules_json" rows="8" class="large-text code" placeholder="' . esc_attr( wp_json_encode( $rules ) ) . '"></textarea></details>';
		echo '<p class="submit"><button class="button button-primary">' . esc_html__( 'Save rules', 'ffl-sot-checkout' ) . '</button> <button class="button" name="load_example" value="1" onclick="return confirm(\'' . esc_js( __( 'Replace the table with the labeled EXAMPLE rules (fake state ZZ)?', 'ffl-sot-checkout' ) ) . '\')">' . esc_html__( 'Load EXAMPLE rules', 'ffl-sot-checkout' ) . '</button></p></form>';

		self::block_log();
	}

	private static function rule_row( string $i, array $r, array $classes ): void {
		$n   = static fn( $f ) => 'rules[' . $i . '][' . $f . ']';
		$sel = (array) ( $r['classes'] ?? array() );
		$ful = (array) ( $r['fulfillment'] ?? array() );
		echo '<tr class="ffl-sot-rule"><td><input type="text" name="' . esc_attr( $n( 'id' ) ) . '" value="' . esc_attr( (string) ( $r['id'] ?? '' ) ) . '" class="regular-text code" placeholder="my-rule-id" style="width:11em">';
		echo '<br><label class="ffl-sot-small">' . esc_html__( 'Capacity over', 'ffl-sot-checkout' ) . ' <input type="number" min="0" name="' . esc_attr( $n( 'capacity_over' ) ) . '" value="' . esc_attr( isset( $r['capacity_over'] ) ? (string) $r['capacity_over'] : '' ) . '" class="small-text"></label></td>';
		echo '<td><select multiple size="5" name="' . esc_attr( $n( 'classes' ) ) . '[]">';
		foreach ( $classes as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '"' . ( in_array( $k, $sel, true ) ? ' selected' : '' ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></td>';
		echo '<td><input type="text" name="' . esc_attr( $n( 'states' ) ) . '" value="' . esc_attr( implode( ', ', (array) ( $r['states'] ?? array() ) ) ) . '" placeholder="ZZ, YY" style="width:9em"><br><input type="text" name="' . esc_attr( $n( 'zip_prefixes' ) ) . '" value="' . esc_attr( implode( ', ', (array) ( $r['zip_prefixes'] ?? array() ) ) ) . '" placeholder="' . esc_attr__( 'ZIP prefixes', 'ffl-sot-checkout' ) . '" style="width:9em"></td>';
		echo '<td><select name="' . esc_attr( $n( 'scope' ) ) . '">';
		foreach ( array(
			'destination' => __( 'Destination', 'ffl-sot-checkout' ),
			'residence'   => __( 'Residence', 'ffl-sot-checkout' ),
			'either'      => __( 'Either', 'ffl-sot-checkout' ),
		) as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( (string) ( $r['scope'] ?? 'destination' ), $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select><br>';
		foreach ( RestrictionEngine::FULFILLMENTS as $f ) {
			echo '<label class="ffl-sot-small"><input type="checkbox" name="' . esc_attr( $n( 'fulfillment' ) ) . '[]" value="' . esc_attr( $f ) . '"' . ( in_array( $f, $ful, true ) ? ' checked' : '' ) . '> ' . esc_html( $f ) . '</label> ';
		}
		echo '<br><span class="ffl-sot-small description">' . esc_html__( 'none checked = all', 'ffl-sot-checkout' ) . '</span></td>';
		echo '<td><textarea name="' . esc_attr( $n( 'message' ) ) . '" rows="2" class="large-text" placeholder="' . esc_attr__( 'Shown to the buyer', 'ffl-sot-checkout' ) . '">' . esc_textarea( (string) ( $r['message'] ?? '' ) ) . '</textarea><input type="text" name="' . esc_attr( $n( 'source' ) ) . '" value="' . esc_attr( (string) ( $r['source'] ?? '' ) ) . '" class="large-text" placeholder="' . esc_attr__( 'Source / note for staff', 'ffl-sot-checkout' ) . '"></td>';
		echo '<td><button type="button" class="button-link-delete ffl-sot-remove-rule" aria-label="' . esc_attr__( 'Remove rule', 'ffl-sot-checkout' ) . '">✕</button></td></tr>';
	}

	private static function block_log(): void {
		$log  = Restrictions::log_entries();
		$expl = Explain::explanations();
		$grok = Client::available();
		echo '<div class="ffl-sot-log-wrap"><h2 id="ffl-sot-log">' . esc_html__( 'Recent blocked checkouts', 'ffl-sot-checkout' ) . '</h2><p class="description">' . esc_html__( 'Anonymous: rule ids, products, states, first three ZIP digits and fulfillment only. Last 50.', 'ffl-sot-checkout' ) . '</p>';
		if ( ! $log ) {
			echo '<p>' . esc_html__( 'Nothing blocked yet.', 'ffl-sot-checkout' ) . '</p></div>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'When', 'ffl-sot-checkout' ) . '</th><th>' . esc_html__( 'Rules', 'ffl-sot-checkout' ) . '</th><th>' . esc_html__( 'Products', 'ffl-sot-checkout' ) . '</th><th>' . esc_html__( 'Context', 'ffl-sot-checkout' ) . '</th><th>' . esc_html__( 'Explanation', 'ffl-sot-checkout' ) . '</th></tr></thead><tbody>';
		foreach ( array_slice( $log, 0, 20 ) as $e ) {
			$id = (string) $e['id'];
			echo '<tr><td>' . esc_html( wp_date( 'M j, g:i a', (int) $e['time'] ) ) . '<br><span class="description">' . esc_html( $e['where'] ) . '</span></td>';
			echo '<td><code>' . esc_html( implode( ', ', $e['rule_ids'] ) ) . '</code></td><td>' . esc_html( implode( ', ', $e['products'] ) ) . '</td>';
			echo '<td>' . esc_html(
				sprintf(
					/* translators: 1: destination, 2: zip3, 3: residence, 4: fulfillment. */
					__( 'to %1$s %2$s · resides %3$s · %4$s', 'ffl-sot-checkout' ),
					$e['destination'] ? $e['destination'] : '?',
					$e['zip3'] ? $e['zip3'] . '…' : '',
					$e['residence_state'] ? $e['residence_state'] : '?',
					$e['fulfillment'] ? $e['fulfillment'] : '—'
				)
			) . '</td><td>';
			if ( isset( $expl[ $id ] ) ) {
				echo '<div class="ffl-sot-explanation' . ( empty( $expl[ $id ]['ok'] ) ? ' is-error' : '' ) . '">' . esc_html( $expl[ $id ]['text'] ) . '</div>';
			} else {
				echo '<span class="description">' . esc_html( implode( ' ', $e['messages'] ) ) . '</span>';
			}
			if ( $grok ) {
				$url = wp_nonce_url( admin_url( 'admin-post.php?action=ffl_sot_explain_block&entry=' . rawurlencode( $id ) ), 'ffl_sot_explain_block_' . $id );
				echo '<p><a class="button button-small" href="' . esc_url( $url ) . '">' . esc_html( isset( $expl[ $id ] ) ? __( 'Explain again', 'ffl-sot-checkout' ) : __( 'Explain with Grok', 'ffl-sot-checkout' ) ) . '</a></p>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/* ----- Dealers ----- */

	private static function tab_dealers(): void {
		$s = Repository::state();
		echo '<h2>' . esc_html__( 'ATF FFL list', 'ffl-sot-checkout' ) . '</h2>';
		if ( $s ) {
			echo '<p>' . esc_html(
				sprintf(
					/* translators: 1: month, 2: rows, 3: geocoded, 4: zips, 5: date. */
					__( 'List month: %1$s · %2$s dealers (%3$s geocoded) · %4$s ZIP centroids · imported %5$s', 'ffl-sot-checkout' ),
					Repository::list_month_label() ? Repository::list_month_label() : '?',
					number_format_i18n( (int) ( $s['rows'] ?? 0 ) ),
					number_format_i18n( (int) ( $s['geocoded'] ?? 0 ) ),
					number_format_i18n( (int) ( $s['zips'] ?? 0 ) ),
					isset( $s['imported_at'] ) ? wp_date( get_option( 'date_format' ), (int) $s['imported_at'] ) : '?'
				)
			) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'No list imported. Until you import one, customers enter their dealer by hand.', 'ffl-sot-checkout' ) . '</p>';
		}
		echo '<p class="description">' . esc_html__( 'Importing a dealer list is optional and off until you upload the public files yourself. The plugin does not contact ATF or the Census Bureau automatically. Download the monthly "complete list of FFLs" from ATF and the Census ZCTA gazetteer, then import them here or with WP-CLI: wp ffl-sot import --ffl=<file> --zcta=<file>. The current list is only replaced when the new one has at least the minimum number of rows. See the plugin readme for terms and privacy links.', 'ffl-sot-checkout' ) . '</p>';
		echo '<p class="description">' . wp_kses(
			sprintf(
				/* translators: 1: ATF listings URL, 2: DOJ privacy URL, 3: DOJ terms URL, 4: Census gazetteer URL, 5: Census privacy URL, 6: Census policies URL. */
				__( 'ATF listings: %1$s. DOJ privacy policy: %2$s. DOJ website policies: %3$s. Census gazetteer: %4$s. Census privacy policy: %5$s. Census website policies: %6$s.', 'ffl-sot-checkout' ),
				'<a href="https://www.atf.gov/firearms/tools-and-services-firearms-industry/federal-firearms-listings" target="_blank" rel="noopener noreferrer">atf.gov</a>',
				'<a href="https://www.justice.gov/doj/privacy-policy" target="_blank" rel="noopener noreferrer">justice.gov/doj/privacy-policy</a>',
				'<a href="https://www.justice.gov/legalpolicies" target="_blank" rel="noopener noreferrer">justice.gov/legalpolicies</a>',
				'<a href="https://www.census.gov/geographies/reference-files/time-series/geo/gazetteer-files.html" target="_blank" rel="noopener noreferrer">census.gov gazetteer</a>',
				'<a href="https://www.census.gov/about/policies/privacy/privacy-policy.html" target="_blank" rel="noopener noreferrer">census.gov privacy</a>',
				'<a href="https://www.census.gov/about/policies.html" target="_blank" rel="noopener noreferrer">census.gov policies</a>'
			),
			array(
				'a' => array(
					'href'   => array(),
					'target' => array(),
					'rel'    => array(),
				),
			)
		) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" enctype="multipart/form-data" class="ffl-sot-card">';
		wp_nonce_field( 'ffl_sot_import' );
		echo '<input type="hidden" name="action" value="ffl_sot_import"><table class="form-table" role="presentation">';
		echo '<tr><th><label for="ffl_sot_ffl_file">' . esc_html__( 'Dealer list (.csv / .txt)', 'ffl-sot-checkout' ) . '</label></th><td><input type="file" id="ffl_sot_ffl_file" name="ffl_file" accept=".csv,.txt"><p class="description">' . esc_html__( 'The ATF "complete list of FFLs" file, or your own CSV with a header row: license, name, city, state, zip (street and phone optional). The license column needs the full 15-character FFL number.', 'ffl-sot-checkout' ) . '</p><pre class="ffl-sot-sample">license,name,street,city,state,zip,phone' . "\n" . '9-00-001-01-6A-00001,Example Arms (DEMO),100 Sample St,Demoville,YY,00101,555-010-0001</pre></td></tr>';
		echo '<tr><th><label for="ffl_sot_zcta_file">' . esc_html__( 'Census ZCTA gazetteer (.txt)', 'ffl-sot-checkout' ) . '</label></th><td><input type="file" id="ffl_sot_zcta_file" name="zcta_file" accept=".txt,.csv"><p class="description">' . esc_html__( 'Needed on the first import; optional afterwards.', 'ffl-sot-checkout' ) . '</p></td></tr>';
		echo '<tr><th><label for="ffl_sot_min_rows">' . esc_html__( 'Minimum rows', 'ffl-sot-checkout' ) . '</label></th><td><input type="number" min="1" id="ffl_sot_min_rows" name="min_rows" value="' . esc_attr( (string) Settings::get( 'dealer_min_rows' ) ) . '" class="small-text" style="width:8em"><p class="description">' . esc_html__( 'Safety check for the monthly ATF list: a file with fewer valid rows never replaces the current list.', 'ffl-sot-checkout' ) . '</p><label><input type="checkbox" name="short_list" value="1"> ' . esc_html__( 'This is my own short list: skip the minimum-row check for this import', 'ffl-sot-checkout' ) . '</label></td></tr>';
		/* translators: %s: max upload size. */
		echo '</table><p class="description">' . esc_html( sprintf( __( 'Max upload size on this server: %s. The full ATF list is large; use WP-CLI if the upload is refused.', 'ffl-sot-checkout' ), size_format( wp_max_upload_size() ) ) ) . '</p>';
		submit_button( __( 'Import', 'ffl-sot-checkout' ) );
		echo '</form>';
	}

	public static function import(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'ffl-sot-checkout' ) );
		}
		check_admin_referer( 'ffl_sot_import' );
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$ffl  = isset( $_FILES['ffl_file']['tmp_name'] ) && is_uploaded_file( $_FILES['ffl_file']['tmp_name'] ) ? $_FILES['ffl_file']['tmp_name'] : '';
		$zcta = isset( $_FILES['zcta_file']['tmp_name'] ) && is_uploaded_file( $_FILES['zcta_file']['tmp_name'] ) ? $_FILES['zcta_file']['tmp_name'] : null;
		$name = isset( $_FILES['ffl_file']['name'] ) ? sanitize_file_name( wp_unslash( $_FILES['ffl_file']['name'] ) ) : '';
		// phpcs:enable
		$min   = isset( $_POST['min_rows'] ) ? max( 1, absint( $_POST['min_rows'] ) ) : (int) Settings::get( 'dealer_min_rows' );
		$short = ! empty( $_POST['short_list'] );
		if ( ! $ffl ) {
			self::notice( 'error', __( 'Choose the ATF FFL list file.', 'ffl-sot-checkout' ) );
		} else {
			$month = preg_match( '/(\d{4})-ffl-list/i', $name, $m ) ? $m[1] : '';
			$r     = Importer::run( $ffl, $zcta, $month, $short ? 1 : $min );
			self::notice( $r['ok'] ? 'success' : 'error', $r['message'] );
			Settings::update( array( 'dealer_min_rows' => (string) $min ) );
		}
		wp_safe_redirect( self::url( 'dealers' ) );
		exit;
	}

	/* ----- Grok ----- */

	private static function tab_grok(): void {
		$has_key = '' !== Settings::api_key();
		echo '<p>' . esc_html__( 'Optional tools that call the xAI Grok API with your own API key. Off by default. They only run when an admin clicks a button, never at checkout, and every result is a draft or suggestion you approve.', 'ffl-sot-checkout' ) . '</p>';
		echo '<p class="ffl-sot-disclosure">' . esc_html( Client::disclosure() ) . ' ' . esc_html__( 'Requests ask xAI not to store responses (store: false).', 'ffl-sot-checkout' ) . '</p>';
		echo '<p class="description">' . wp_kses(
			sprintf(
				/* translators: 1: terms URL, 2: privacy URL. */
				__( 'xAI Terms of Service: %1$s. Privacy Policy: %2$s.', 'ffl-sot-checkout' ),
				'<a href="https://x.ai/legal/terms-of-service" target="_blank" rel="noopener noreferrer">x.ai/legal/terms-of-service</a>',
				'<a href="https://x.ai/legal/privacy-policy" target="_blank" rel="noopener noreferrer">x.ai/legal/privacy-policy</a>'
			),
			array(
				'a' => array(
					'href'   => array(),
					'target' => array(),
					'rel'    => array(),
				),
			)
		) . '</p>';
		self::form_open( 'grok' );
		echo '<table class="form-table" role="presentation">';
		self::field( 'grok_enabled', array( 'checkbox', __( 'Enable Grok tools', 'ffl-sot-checkout' ), '' ) );
		echo '<tr><th scope="row"><label for="ffl_sot_api_key">' . esc_html__( 'xAI API key', 'ffl-sot-checkout' ) . '</label></th><td><input type="password" id="ffl_sot_api_key" name="api_key" value="" class="regular-text" autocomplete="new-password" placeholder="' . esc_attr( $has_key ? __( 'Saved — leave blank to keep', 'ffl-sot-checkout' ) : 'xai-…' ) . '">';
		if ( $has_key ) {
			echo ' <label><input type="checkbox" name="clear_key" value="1"> ' . esc_html__( 'Remove saved key', 'ffl-sot-checkout' ) . '</label>';
		}
		echo '<p class="description">' . esc_html__( 'Stored in the database (not autoloaded) and never shown again. Create one at console.x.ai.', 'ffl-sot-checkout' ) . '</p></td></tr>';
		self::field( 'grok_model', array( 'text', __( 'Model', 'ffl-sot-checkout' ), __( 'Default grok-4.7.', 'ffl-sot-checkout' ) ) );
		self::field( 'grok_daily_limit', array( 'text', __( 'Daily request limit', 'ffl-sot-checkout' ), __( 'Hard cap on API calls per day from this site.', 'ffl-sot-checkout' ) ) );
		echo '</table>';
		submit_button();
		echo '</form>';
		$u = Client::usage();
		/* translators: 1: used, 2: limit. */
		echo '<p class="description">' . esc_html( sprintf( __( '%1$d of %2$d requests used today.', 'ffl-sot-checkout' ), $u['count'], $u['limit'] ) ) . '</p>';
		echo '<h2>' . esc_html__( 'Tools', 'ffl-sot-checkout' ) . '</h2><ul class="ul-disc">';
		echo '<li><a href="' . esc_url( FlagSuggestions::url() ) . '">' . esc_html__( 'Bulk product flag suggestions', 'ffl-sot-checkout' ) . '</a> — ' . esc_html__( 'proposed class, confidence and reason per product; approve or dismiss.', 'ffl-sot-checkout' ) . '</li>';
		echo '<li><a href="' . esc_url( self::url( 'restrictions' ) . '#ffl-sot-log' ) . '">' . esc_html__( 'Explain a blocked checkout', 'ffl-sot-checkout' ) . '</a> — ' . esc_html__( 'and "Explain transfer checks" on each FFL order (private order note).', 'ffl-sot-checkout' ) . '</li>';
		echo '</ul>';
		CopyDrafts::render();
	}

	/* ----- Save ----- */

	/**
	 * Clean and check the shop fields (General tab and setup wizard).
	 *
	 * @param array $in Raw values keyed by setting name.
	 * @return array{values:array<string,string>,warnings:string[]}
	 */
	public static function validate_shop( array $in ): array {
		$warn   = array();
		$states = Settings::states();
		$home   = strtoupper( sanitize_text_field( (string) ( $in['home_state'] ?? '' ) ) );
		if ( '' !== $home && ! isset( $states[ $home ] ) ) {
			/* translators: %s: state code. */
			$warn[] = sprintf( __( '"%s" is not a US state code. Home state was not set.', 'ffl-sot-checkout' ), $home );
			$home   = '';
		}
		$zip = trim( sanitize_text_field( (string) ( $in['shop_zip'] ?? '' ) ) );
		if ( '' !== $zip && ! preg_match( '/^\d{5}(-\d{4})?$/', $zip ) ) {
			/* translators: %s: ZIP typed. */
			$warn[] = sprintf( __( '"%s" is not a 5-digit ZIP code. It was saved as typed; ZIP-prefix rules may not match pickup orders.', 'ffl-sot-checkout' ), $zip );
		}
		$lic_raw = trim( sanitize_text_field( (string) ( $in['own_license'] ?? '' ) ) );
		$lic     = License::normalize( $lic_raw );
		if ( '' !== $lic_raw && 15 !== strlen( $lic ) ) {
			$warn[] = __( 'Your FFL number should be the full 15 characters (X-XX-XXX-XX-XX-XXXXX). It was saved as typed, and it is matched on the first 3 and last 5 characters only.', 'ffl-sot-checkout' );
		} elseif ( '' !== $lic_raw && ! License::is_plausible( $lic ) ) {
			$warn[] = __( 'Your FFL number does not look like an ATF license number. Check it.', 'ffl-sot-checkout' );
		}
		$email_raw = trim( (string) ( $in['documents_email'] ?? '' ) );
		$email     = sanitize_email( $email_raw );
		if ( '' !== $email_raw && ! is_email( $email ) ) {
			/* translators: %s: email typed. */
			$warn[] = sprintf( __( '"%s" is not a valid email address, so the dealer documents email was left empty.', 'ffl-sot-checkout' ), $email_raw );
			$email  = '';
		}
		return array(
			'values'   => array(
				'shop_name'       => sanitize_text_field( (string) ( $in['shop_name'] ?? '' ) ),
				'home_state'      => $home,
				'shop_city'       => sanitize_text_field( (string) ( $in['shop_city'] ?? '' ) ),
				'shop_zip'        => $zip,
				'own_license'     => 15 === strlen( $lic ) ? License::format( $lic ) : $lic_raw,
				'documents_email' => $email,
			),
			'warnings' => $warn,
		);
	}

	public static function save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'ffl-sot-checkout' ) );
		}
		$tab = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : '';
		check_admin_referer( 'ffl_sot_save_' . $tab );
		$in = isset( $_POST['ffl_sot'] ) && is_array( $_POST['ffl_sot'] ) ? wp_unslash( $_POST['ffl_sot'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$up = array();

		if ( 'general' === $tab ) {
			foreach ( self::general_fields() as $fields ) {
				foreach ( $fields as $k => $def ) {
					$up[ $k ] = self::clean( $def[0], $in[ $k ] ?? null, $def[3] ?? array() );
				}
			}
			$v    = self::validate_shop( array_intersect_key( $in, array_flip( array( 'shop_name', 'home_state', 'shop_city', 'shop_zip', 'own_license', 'documents_email' ) ) ) + array_fill_keys( array( 'shop_name', 'home_state', 'shop_city', 'shop_zip', 'own_license', 'documents_email' ), '' ) );
			$up   = array_merge( $up, $v['values'] );
			$warn = $v['warnings'];
			foreach ( array( 'fee_pickup', 'fee_handgun', 'fee_long_gun', 'fee_nfa' ) as $k ) {
				$raw = trim( (string) ( $in[ $k ] ?? '' ) );
				if ( '' !== $raw && ( ! is_numeric( $raw ) || (float) $raw < 0 ) ) {
					/* translators: %s: the value typed. */
					$warn[] = sprintf( __( 'A fee of "%s" is not a positive amount and was saved as 0.', 'ffl-sot-checkout' ), $raw );
				}
			}
			if ( 'yes' === $up['pickup_enabled'] && '' === $up['home_state'] ) {
				$warn[] = __( 'Pickup stays off until you set your home state.', 'ffl-sot-checkout' );
			}
			if ( '' === trim( (string) $up['eligibility_text'] ) ) {
				$up['eligibility_text'] = Settings::defaults()['eligibility_text'];
				$warn[]                 = __( 'The eligibility statement cannot be empty, so the default text was restored.', 'ffl-sot-checkout' );
			}
			if ( '' === trim( (string) $up['nfa_ack_text'] ) ) {
				$up['nfa_ack_text'] = Settings::defaults()['nfa_ack_text'];
				$warn[]             = __( 'The NFA acknowledgement cannot be empty, so the default text was restored.', 'ffl-sot-checkout' );
			}
			foreach ( array( 'pickup_label', 'dealer_label', 'fee_line_label' ) as $k ) {
				if ( '' === trim( (string) $up[ $k ] ) ) {
					$up[ $k ] = Settings::defaults()[ $k ];
				}
			}
			if ( $warn ) {
				self::notice( 'warning', __( 'Settings saved, with notes:', 'ffl-sot-checkout' ), $warn );
			} else {
				self::notice( 'success', __( 'Settings saved.', 'ffl-sot-checkout' ) );
			}
		} elseif ( 'restrictions' === $tab ) {
			$up['restrictions_enabled']     = self::clean( 'checkbox', $in['restrictions_enabled'] ?? null );
			$reviewed                       = sanitize_text_field( (string) ( $in['restrictions_reviewed_on'] ?? '' ) );
			$up['restrictions_reviewed_on'] = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $reviewed ) ? $reviewed : '';
			$json                           = isset( $_POST['rules_json'] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST['rules_json'] ) ) ) : '';
			if ( ! empty( $_POST['load_example'] ) ) {
				$raw = ExampleRules::rules();
			} elseif ( '' !== $json ) {
				$raw = json_decode( $json, true );
			} else {
				$raw = self::rules_from_post();
			}
			$norm                    = RestrictionEngine::normalize( $raw );
			$up['restriction_rules'] = wp_json_encode( $norm['rules'] );
			if ( $norm['errors'] ) {
				self::notice( 'error', __( 'Saved the valid rules. These rows were skipped:', 'ffl-sot-checkout' ), $norm['errors'] );
			} else {
				/* translators: %d: count. */
				self::notice( 'success', sprintf( __( 'Saved %d rules.', 'ffl-sot-checkout' ), count( $norm['rules'] ) ) );
			}
		} elseif ( 'grok' === $tab ) {
			$up['grok_enabled']     = self::clean( 'checkbox', $in['grok_enabled'] ?? null );
			$model                  = sanitize_text_field( (string) ( $in['grok_model'] ?? '' ) );
			$up['grok_model']       = preg_match( '/^[a-z0-9.\-]{2,64}$/i', $model ) ? $model : 'grok-4.7';
			$up['grok_daily_limit'] = (string) max( 1, min( 1000, absint( $in['grok_daily_limit'] ?? 50 ) ) );
			$key                    = isset( $_POST['api_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) ) : '';
			if ( ! empty( $_POST['clear_key'] ) ) {
				delete_option( Settings::KEY_OPTION );
			} elseif ( '' !== $key ) {
				update_option( Settings::KEY_OPTION, $key, false );
			}
			self::notice( 'success', __( 'Settings saved.', 'ffl-sot-checkout' ) );
		}
		Settings::update( $up );
		/**
		 * Fires after the settings screen saved the plugin settings.
		 *
		 * @since 0.2.2
		 *
		 * @param array<string,mixed> $settings Saved settings.
		 * @param string              $tab      Settings tab that was saved.
		 */
		do_action( 'ffl_sot_settings_saved', Settings::all(), (string) $tab );
		\FflSotCheckout\Products::flush_cache();
		wp_safe_redirect( self::url( $tab ) );
		exit;
	}

	/** Rules table rows from POST, blank rows dropped. */
	private static function rules_from_post(): array {
		// Nonce checked in save().
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$rows = isset( $_POST['rules'] ) && is_array( $_POST['rules'] ) ? wp_unslash( $_POST['rules'] ) : array();
		// phpcs:enable
		$out  = array();
		$list = static fn( $v ) => array_values( array_filter( array_map( 'trim', explode( ',', sanitize_text_field( (string) $v ) ) ), 'strlen' ) );
		foreach ( $rows as $key => $r ) {
			if ( '__i__' === $key || ! is_array( $r ) ) {
				continue;
			}
			if ( '' === trim( (string) ( $r['id'] ?? '' ) ) && '' === trim( (string) ( $r['message'] ?? '' ) ) ) {
				continue;
			}
			$out[] = array(
				'id'            => sanitize_key( (string) ( $r['id'] ?? '' ) ),
				'classes'       => array_map( static fn( $c ) => '*' === $c ? '*' : sanitize_key( $c ), (array) ( $r['classes'] ?? array() ) ),
				'states'        => $list( $r['states'] ?? '' ),
				'zip_prefixes'  => $list( $r['zip_prefixes'] ?? '' ),
				'scope'         => sanitize_key( (string) ( $r['scope'] ?? 'destination' ) ),
				'fulfillment'   => array_map( 'sanitize_key', (array) ( $r['fulfillment'] ?? array() ) ),
				'capacity_over' => sanitize_text_field( (string) ( $r['capacity_over'] ?? '' ) ),
				'message'       => sanitize_textarea_field( (string) ( $r['message'] ?? '' ) ),
				'source'        => sanitize_text_field( (string) ( $r['source'] ?? '' ) ),
			);
		}
		return $out;
	}

	/** @param mixed $v Raw value. */
	private static function clean( string $type, $v, array $choices = array() ) {
		switch ( $type ) {
			case 'checkbox':
				return 'yes' === $v ? 'yes' : 'no';
			case 'money':
				return (string) \FflSotCheckout\Core\FeeCalculator::money( $v );
			case 'select':
				$v = sanitize_text_field( (string) $v );
				return array_key_exists( $v, $choices ) ? $v : (string) array_key_first( $choices );
			case 'textarea':
				return sanitize_textarea_field( (string) $v );
			case 'email':
				return sanitize_email( (string) $v );
			default:
				return sanitize_text_field( (string) $v );
		}
	}
}
