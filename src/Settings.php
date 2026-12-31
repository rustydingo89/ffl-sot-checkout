<?php
/**
 * Settings storage.
 *
 * @package FflSotCheckout
 */

namespace FflSotCheckout;

defined( 'ABSPATH' ) || exit;

/**
 * One option array, plus a separate non-autoloaded option for the API key.
 */
final class Settings {

	public const OPTION     = 'ffl_sot_settings';
	public const KEY_OPTION = 'ffl_sot_grok_api_key';

	/** @return array<string,mixed> */
	public static function defaults(): array {
		return array(
			// Shop / pickup.
			'shop_name'                  => '',
			'home_state'                 => '',
			'shop_city'                  => '',
			'shop_zip'                   => '',
			'pickup_enabled'             => 'no',
			'allow_nonresident_long_gun' => 'no',
			'own_license'                => '',
			'documents_email'            => '',
			'show_badges'                => 'yes',
			// Checkout fields the plugin adds (each can be turned off if the store already has one).
			'field_residence'            => 'yes',
			'field_eligibility'          => 'yes',
			'field_nfa_ack'              => 'yes',
			// Fees (no defaults: each dealer sets their own).
			'fee_pickup'                 => '0',
			'fee_handgun'                => '0',
			'fee_long_gun'               => '0',
			'fee_nfa'                    => '0',
			'fee_mode'                   => 'highest_once',
			'fee_display'                => 'shipping',
			'fee_line_label'             => __( 'FFL transfer fee', 'ffl-sot-checkout' ),
			'pickup_label'               => __( 'In-store pickup (transfer at our shop)', 'ffl-sot-checkout' ),
			'dealer_label'               => __( 'Ship to my FFL / SOT dealer', 'ffl-sot-checkout' ),
			// Copy.
			'eligibility_text'           => __( 'I am at least 21 (or at least 18 if my order contains only rifles or shotguns), I am not prohibited from receiving firearms, and these items are legal for me where I live.', 'ffl-sot-checkout' ),
			'nfa_ack_text'               => __( 'I understand NFA items cannot be released until an approved ATF transfer application is on file, and that the receiving dealer handles the final transfer.', 'ffl-sot-checkout' ),
			'nfa_checklist'              => '',
			// Restrictions.
			'restrictions_enabled'       => 'no',
			'restriction_rules'          => '[]',
			'restrictions_reviewed_on'   => '',
			// Dealer list.
			'dealer_min_rows'            => '50000',
			// Grok (off by default).
			'grok_enabled'               => 'no',
			'grok_model'                 => 'grok-4.7',
			'grok_daily_limit'           => '50',
			// Uninstall.
			'delete_data_on_uninstall'   => 'no',
		);
	}

	/** @return array<string,mixed> */
	public static function all(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/** @return mixed */
	public static function get( string $key ) {
		$all = self::all();
		return $all[ $key ] ?? null;
	}

	public static function yes( string $key ): bool {
		return 'yes' === self::get( $key );
	}

	public static function home_state(): string {
		return strtoupper( (string) self::get( 'home_state' ) );
	}

	/** @return array<string,float> */
	public static function fees(): array {
		return array(
			'pickup'   => (float) self::get( 'fee_pickup' ),
			'handgun'  => (float) self::get( 'fee_handgun' ),
			'long_gun' => (float) self::get( 'fee_long_gun' ),
			'nfa'      => (float) self::get( 'fee_nfa' ),
		);
	}

	/** @return array{pickup_enabled:bool,allow_nonresident_long_gun:bool} */
	public static function pickup_opts(): array {
		return array(
			'pickup_enabled'             => self::yes( 'pickup_enabled' ) && '' !== self::home_state(),
			'allow_nonresident_long_gun' => self::yes( 'allow_nonresident_long_gun' ),
		);
	}

	public static function update( array $values ): void {
		update_option( self::OPTION, array_merge( self::all(), $values ), true );
	}

	public static function api_key(): string {
		return (string) get_option( self::KEY_OPTION, '' );
	}

	/** US states + DC from WooCommerce, with a static fallback. */
	public static function states(): array {
		$s = function_exists( 'WC' ) && WC()->countries ? WC()->countries->get_states( 'US' ) : array();
		return is_array( $s ) && $s ? $s : array();
	}
}
