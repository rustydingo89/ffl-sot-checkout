<?php
/**
 * Unit-test bootstrap. The src/Core classes are pure PHP and load without WordPress.
 *
 * @package FflSotCheckout
 */

define( 'FFL_SOT_TESTING', true );
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

spl_autoload_register(
	static function ( $class ) {
		$prefix = 'FflSotCheckout\\Core\\';
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}
		$file = dirname( __DIR__ ) . '/src/Core/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
		if ( is_file( $file ) ) {
			require $file;
		}
	}
);
