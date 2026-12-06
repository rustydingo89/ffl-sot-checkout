<?php
/**
 * Router for PHP's built-in server on the throwaway e2e site:
 *   php -S 127.0.0.1:8889 -t wordpress router.php   (run from the site folder)
 *
 * @package FflSotCheckout
 */

$root = __DIR__ . '/wordpress';
$path = (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );
if ( '/' !== $path && file_exists( $root . $path ) && ! is_dir( $root . $path ) ) {
	return false;
}
if ( is_dir( $root . $path ) && file_exists( $root . rtrim( $path, '/' ) . '/index.php' ) ) {
	$_SERVER['SCRIPT_NAME'] = rtrim( $path, '/' ) . '/index.php';
	chdir( $root . rtrim( $path, '/' ) );
	require $root . rtrim( $path, '/' ) . '/index.php';
	return true;
}
$_SERVER['SCRIPT_NAME'] = '/index.php';
chdir( $root );
require $root . '/index.php';
