<?php
/**
 * What a new version does once on a site that already runs Praline.
 *
 * @package Praline
 */

namespace Praline;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Updating a plugin doesn't run its activation hook, so anything activation
 * sets up that an older version didn't is set up here, on the first visit
 * to wp-admin after the update.
 *
 * To add a step: raise VERSION, and run the step in maybe_run() when the
 * stored version is lower.
 */
class Upgrade {

	/**
	 * The option holding the version the site has been upgraded to.
	 */
	const OPTION = 'praline_upgrade_version';

	/**
	 * The current upgrade version. Not the plugin's version: it changes only
	 * when there's something to do.
	 */
	const VERSION = 1;

	/**
	 * Hooks in, before BonbonJson::sync() at the default 10.
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'maybe_run' ), 5 );
	}

	/**
	 * Runs the steps this site hasn't had.
	 */
	public function maybe_run(): void {
		$version = (int) get_option( self::OPTION, 0 );
		if ( $version >= self::VERSION ) {
			return;
		}

		if ( $version < 1 ) {
			( new BonbonJson() )->create();
		}

		self::mark_done();
	}

	/**
	 * Notes that the site has had every step: after running them, and on
	 * activation, which sets everything up itself.
	 */
	public static function mark_done(): void {
		update_option( self::OPTION, self::VERSION );
	}
}
