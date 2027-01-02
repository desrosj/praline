<?php
/**
 * Runs the plugin's activation or deactivation hook on the end-to-end site,
 * which install.php makes with the plugin already active. Without an
 * upload of its own, the site then has a real bonbon.json, or none.
 *
 * Usage: php activation.php activate|deactivate
 *
 * @package Praline
 */

// Changes the test site: from the command line only, never over the web.
if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$_SERVER['HTTP_HOST']   = 'localhost';
$_SERVER['REQUEST_URI'] = getenv( 'E2E_SUBDIRECTORY' ) . '/';
require __DIR__ . '/config.php';
require ABSPATH . 'wp-settings.php';

do_action( ( 'deactivate' === $argv[1] ? 'deactivate' : 'activate' ) . '_praline/praline.php', false );
