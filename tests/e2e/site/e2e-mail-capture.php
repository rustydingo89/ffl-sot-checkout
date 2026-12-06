<?php
/**
 * Plugin Name: FFL/SOT e2e mail capture (THROWAWAY SITE ONLY)
 * Description: Writes every outgoing email to ../mail as a file instead of sending it.
 *
 * @package FflSotCheckout
 */

defined( 'ABSPATH' ) || exit;

if ( 'local' !== wp_get_environment_type() ) {
	return;
}

add_filter(
	'pre_wp_mail',
	static function ( $null, $atts ) {
		$dir = dirname( ABSPATH ) . '/mail';
		$to  = is_array( $atts['to'] ) ? implode( ',', $atts['to'] ) : (string) $atts['to'];
		$n   = sprintf( '%s/%s-%s.html', $dir, gmdate( 'His' ) . substr( (string) microtime(), 2, 4 ), sanitize_title( $to ) );
		file_put_contents( $n, '<!-- TO: ' . $to . ' SUBJECT: ' . $atts['subject'] . " -->\n" . $atts['message'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return true;
	},
	10,
	2
);
