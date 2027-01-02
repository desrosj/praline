<?php
/**
 * The check on Tools > Site Health that says whether bonbon.json matches
 * Praline's settings.
 *
 * @package Praline
 */

namespace Praline;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Praline leaves a bonbon.json that someone has changed alone, so it can
 * fall behind the site without anyone noticing. This says so, and links to
 * the Praline section on Settings > Reading, which can reset it.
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
		$reads  = __( 'BonBon reads this file to find your site’s search.', 'praline' );
		$fix    = $this->settings_link( __( 'This can be fixed on Praline’s settings.', 'praline' ) );
		$result = array(
			'label'       => __( 'Praline manages your bonbon.json file', 'praline' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'Praline', 'praline' ),
				'color' => 'blue',
			),
			'description' => $this->paragraph( $reads . ' ' . __( 'Praline keeps it up to date.', 'praline' ) ) . $this->settings_link( __( 'Every setting BonBon supports can be managed in Praline’s settings.', 'praline' ) ),
			'actions'     => '',
			'test'        => 'praline_bonbon_json',
		);

		if ( $file->differs() ) {
			$result['status']      = 'recommended';
			$result['label']       = __( 'Your bonbon.json file doesn’t match Praline’s settings', 'praline' );
			$result['description'] = $this->paragraph( $reads . ' ' . __( 'Praline manages this file for you, but the contents of the file do not match how the plugin is currently configured.', 'praline' ) ) . $fix;
		} elseif ( ! file_exists( (string) $file->path() ) ) {
			$result['status']      = 'recommended';
			$result['label']       = __( 'Your site has no bonbon.json file', 'praline' );
			$result['description'] = $this->paragraph( $reads . ' ' . __( 'Praline couldn’t write it, or it was deleted. On some hosts, search won’t work in BonBon without it.', 'praline' ) ) . $fix;
		}
		return $result;
	}

	/**
	 * A paragraph of text.
	 *
	 * @param string $text The text.
	 */
	private function paragraph( string $text ): string {
		return '<p>' . esc_html( $text ) . '</p>';
	}

	/**
	 * A paragraph that links to the Praline section on Settings > Reading.
	 *
	 * @param string $text The text.
	 */
	private function settings_link( string $text ): string {
		return sprintf( '<p><a href="%1$s">%2$s</a></p>', esc_url( ReadingSettings::url() ), esc_html( $text ) );
	}
}
