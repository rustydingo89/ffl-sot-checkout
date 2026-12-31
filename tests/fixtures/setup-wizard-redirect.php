<?php
/**
 * Isolated process for SetupWizardRedirectTest. Fake WordPress functions only.
 *
 * @package FflSotCheckout
 */

define( 'ABSPATH', __DIR__ . '/' );
$ffl_sot_mode   = $argv[1];
$ffl_sot_action = $argv[2];
if ( 'cli' === $ffl_sot_mode ) {
	define( 'WP_CLI', true );
} elseif ( 'cli-false' === $ffl_sot_mode ) {
	define( 'WP_CLI', false );
}

$GLOBALS['ffl_sot_test'] = array(
	'options'   => array(),
	'redirects' => array(),
	'checked'   => array(),
	'returned'  => false,
);

function current_user_can( $cap ): bool {
	return 'manage_woocommerce' === $cap;
}
function wp_die( $message ): void {
	throw new RuntimeException( (string) $message );
}
function __( $text, $domain = '' ) {
	return $text;
}
function esc_html__( $text, $domain = '' ) {
	return $text;
}
function _n( $single, $plural, $n, $domain = '' ) {
	return 1 === $n ? $single : $plural;
}
function sanitize_key( $v ): string {
	return strtolower( (string) preg_replace( '/[^a-z0-9_\-]/', '', (string) $v ) );
}
function wp_unslash( $v ) {
	return $v;
}
function map_deep( $v, $cb ) {
	return is_array( $v ) ? array_map( $cb, $v ) : call_user_func( $cb, $v );
}
function sanitize_text_field( $v ): string {
	return trim( (string) $v );
}
function check_admin_referer( $action ): void {
	if ( 'ffl_sot_setup_dismiss' !== $action && 'ffl_sot_setup_fulfillment' !== $action ) {
		throw new RuntimeException( 'Unexpected nonce action: ' . $action );
	}
	$GLOBALS['ffl_sot_test']['checked'][] = 'ffl_sot_setup_fulfillment' === $action ? 'fulfillment' : $action;
}
function get_option( $key, $default = false ) {
	return $GLOBALS['ffl_sot_test']['options'][ $key ] ?? $default;
}
function update_option( $key, $value, $autoload = null ): bool {
	$GLOBALS['ffl_sot_test']['options'][ $key ] = $value;
	return true;
}
function admin_url( $path = '' ): string {
	return 'http://example.test/wp-admin/' . $path;
}
function get_current_user_id(): int {
	return 1;
}
function set_transient( $key, $value, $expiration = 0 ): bool {
	return true;
}
function add_query_arg( $args, $url ): string {
	return $url . '?' . http_build_query( $args );
}
function wp_get_referer(): string {
	return admin_url( 'index.php' );
}
function wp_safe_redirect( $url ): bool {
	$GLOBALS['ffl_sot_test']['redirects'][] = $url;
	if ( ( defined( 'WP_CLI' ) && WP_CLI ) || headers_sent() ) {
		trigger_error( 'Cannot modify header information', E_USER_WARNING );
	}
	return true;
}

$root = dirname( __DIR__, 2 );
require $root . '/src/Admin/SetupWizard.php';
require $root . '/src/Settings.php';
require $root . '/src/Core/FeeCalculator.php';

register_shutdown_function(
	static function () {
		$t = $GLOBALS['ffl_sot_test'];
		echo "\n", json_encode(
			array(
				'settings'  => ( $t['options']['ffl_sot_settings'] ?? array() ),
				'state'     => ( $t['options']['ffl_sot_setup'] ?? array() ),
				'redirects' => $t['redirects'],
				'checked'   => $t['checked'],
				'returned'  => $t['returned'],
			)
		), "\n";
	}
);

$_POST = array(
	'step'    => 'fulfillment',
	'ffl_sot' => array( 'pickup_enabled' => 'yes' ),
);
if ( 'skip' === $ffl_sot_action ) {
	$_POST['skip'] = '1';
}
if ( 'headers-sent' === $ffl_sot_mode ) {
	echo "Headers already sent\n";
}

if ( 'dismiss' === $ffl_sot_action ) {
	\FflSotCheckout\Admin\SetupWizard::dismiss();
} else {
	\FflSotCheckout\Admin\SetupWizard::save();
}
$GLOBALS['ffl_sot_test']['returned'] = true;
