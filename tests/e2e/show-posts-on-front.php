<?php
/**
 * Switches the end-to-end site's front page from the static page to the
 * latest posts, one to a page, so the list of posts has pages after the
 * first.
 *
 * @package Praline
 */

// From the command line only, never over the web.
if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$_SERVER['HTTP_HOST']   = 'localhost';
$_SERVER['REQUEST_URI'] = getenv( 'E2E_SUBDIRECTORY' ) . '/';
require __DIR__ . '/config.php';
require ABSPATH . 'wp-settings.php';

update_option( 'show_on_front', 'posts' );
update_option( 'posts_per_page', 1 );
