<?php
/**
 * Router for PHP's built-in server: real files as they are, everything
 * else through WordPress, the way a .htaccess with pretty permalinks does.
 *
 * Usage: php -S localhost:8765 -t <checkout>/src tests/e2e/router.php
 *
 * With E2E_SUBDIRECTORY=/blog, the document root holds the checkout's src/
 * at /blog, and WordPress's index.php is found there.
 *
 * @package Praline
 */

// For PHP's built-in server only, never a real web server.
if ( 'cli-server' !== PHP_SAPI ) {
	exit( 1 );
}

$e2e_path = (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ); // phpcs:ignore
if ( '/' !== $e2e_path && is_file( $_SERVER['DOCUMENT_ROOT'] . $e2e_path ) && ! str_ends_with( $e2e_path, '.php' ) ) {
	return false;
}

$e2e_index                  = getenv( 'E2E_SUBDIRECTORY' ) . '/index.php';
$_SERVER['SCRIPT_NAME']     = $e2e_index;
$_SERVER['SCRIPT_FILENAME'] = $_SERVER['DOCUMENT_ROOT'] . $e2e_index;
$_SERVER['PHP_SELF']        = $e2e_index;

require __DIR__ . '/config.php';
define( 'WP_USE_THEMES', true );
require ABSPATH . 'wp-settings.php';

// A stand-in for a plugin that requires logging in, the way Force Login
// does: on template_redirect at the default priority 10. Only for requests
// that ask for it, so the other checks see a public site.
if ( isset( $_SERVER['HTTP_X_E2E_LOGIN_REQUIRED'] ) ) {
	add_action(
		'template_redirect',
		static function () {
			if ( ! is_user_logged_in() ) {
				wp_safe_redirect( wp_login_url(), 302 );
				exit;
			}
		}
	);
}

// A stand-in for Batcache, WordPress.com's page cache: the function it gives
// plugins to keep an answer from being saved, which says here that it was called.
if ( isset( $_SERVER['HTTP_X_E2E_BATCACHE'] ) ) {
	function batcache_cancel() { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		header( 'X-E2E-Batcache-Canceled: 1' );
	}
}

wp();
require ABSPATH . WPINC . '/template-loader.php';
