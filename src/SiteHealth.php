<?php
/**
 * The check on Tools > Site Health that says whether Praline manages
 * bonbon.json.
 *
 * @package Praline
 */

namespace Praline;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Praline leaves a bonbon.json that someone has changed alone, so it can
 * fall behind the site without anyone noticing. This says so, and shows the
 * settings the file should have. A file with those settings is Praline's
 * again (see BonbonJson).
 */
class SiteHealth {

	/**
	 * Hooks in.
	 */
	public function register(): void {
		add_filter( 'site_status_tests', array( $this, 'add_tests' ) );
	}

	/**
	 * Adds the check, on sites where Praline writes the file.
	 *
	 * @param mixed $tests Site Health's checks so far.
	 * @return mixed
	 */
	public function add_tests( mixed $tests ): mixed {
		if ( is_array( $tests ) && null !== ( new BonbonJson() )->path() ) {
			$tests['direct']['praline_bonbon_json'] = array(
				'label' => __( 'bonbon.json', 'praline' ),
				'test'  => array( $this, 'check_bonbon_json' ),
			);
		}
		return $tests;
	}

	/**
	 * The check's result.
	 *
	 * @return array<string, mixed>
	 */
	public function check_bonbon_json(): array {
		$file   = new BonbonJson();
		$result = array(
			'label'       => __( 'Praline manages your bonbon.json file', 'praline' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'Praline', 'praline' ),
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html__( 'BonBon reads this file to find your site’s search. Praline keeps it up to date.', 'praline' ) . '</p>',
			'actions'     => '',
			'test'        => 'praline_bonbon_json',
		);
		if ( $file->is_managed() ) {
			return $result;
		}

		$result['status'] = 'recommended';
		if ( file_exists( (string) $file->path() ) ) {
			$result['label'] = __( 'Praline is not managing your bonbon.json file', 'praline' );
			$problem         = __( 'BonBon reads this file to find your site’s search. It was changed, or was there before Praline, so Praline leaves it alone and won’t update it when your site’s address or settings change.', 'praline' );
			$fix             = __( 'If you changed it on purpose, there’s nothing to do. To have Praline manage it again, replace what’s in the file with this:', 'praline' );
		} else {
			$result['label'] = __( 'Your site has no bonbon.json file', 'praline' );
			$problem         = __( 'BonBon reads this file to find your site’s search. Praline couldn’t write it, or it was deleted. On some hosts, search won’t work in BonBon without it.', 'praline' );
			$fix             = __( 'To add it, make a file there that says this. Praline manages it from then on, if it can write to it:', 'praline' );
		}

		$result['description'] = sprintf(
			'<p>%1$s</p><p>%2$s <code>%3$s</code></p><p>%4$s</p><pre><code>%5$s</code></pre>',
			esc_html( $problem ),
			esc_html__( 'The file:', 'praline' ),
			esc_html( (string) $file->path() ),
			esc_html( $fix ),
			esc_html( BonbonJson::contents() )
		);
		return $result;
	}
}
