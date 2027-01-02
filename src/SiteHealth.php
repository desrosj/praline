<?php
/**
 * The checks on Tools > Site Health that say whether bonbon.json matches
 * Praline's settings, and whether Praline can write it.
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
 *
 * It can also fall behind because Praline isn't able to write it. Two more
 * checks, for the file and for its folder, say why and what to do.
 */
class SiteHealth {

	/**
	 * Hooks in.
	 */
	public function register(): void {
		add_filter( 'site_status_tests', array( $this, 'add_tests' ) );
	}

	/**
	 * Adds the checks, on sites where Praline writes the file.
	 *
	 * @param mixed $tests Site Health's checks so far.
	 * @return mixed
	 */
	public function add_tests( mixed $tests ): mixed {
		$file = new BonbonJson();
		if ( is_array( $tests ) && null !== $file->path() ) {
			$tests['direct']['praline_bonbon_json'] = array(
				'label' => __( 'bonbon.json', 'praline' ),
				'test'  => array( $this, 'check_bonbon_json' ),
			);

			// Without permission to change files, whether they're writable doesn't matter.
			$is_allowed = BonbonJson::is_allowed();
			if ( ! $is_allowed || file_exists( (string) $file->path() ) ) {
				$tests['direct']['praline_bonbon_json_file'] = array(
					'label' => __( 'bonbon.json is writable', 'praline' ),
					'test'  => array( $this, 'check_file_writable' ),
				);
			}
			if ( $is_allowed ) {
				$tests['direct']['praline_bonbon_json_folder'] = array(
					'label' => __( 'The bonbon.json file’s folder is writable', 'praline' ),
					'test'  => array( $this, 'check_folder_writable' ),
				);
			}
		}
		return $tests;
	}

	/**
	 * Whether the file matches the settings.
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
	 * Whether Praline can write to the file, and what to do when it can't.
	 *
	 * @return array<string, mixed>
	 */
	public function check_file_writable(): array {
		$file   = new BonbonJson();
		$result = array(
			'label'       => __( 'Praline can’t write to your bonbon.json file', 'praline' ),
			'status'      => 'recommended',
			'badge'       => array(
				'label' => __( 'Praline', 'praline' ),
				'color' => 'blue',
			),
			'description' => $this->paragraph( __( 'Praline keeps this file up to date when your site’s address or settings change, so it needs to be able to write to it.', 'praline' ) ),
			'actions'     => '',
			'test'        => 'praline_bonbon_json_file',
		);

		if ( ! BonbonJson::is_allowed() ) {
			$result['description'] .= '<p>' . sprintf(
				/* translators: 1: DISALLOW_FILE_MODS, 2: wp-config.php. */
				esc_html__( 'Your site doesn’t let plugins change files. This is usually the %1$s setting in %2$s. If that’s on purpose, nothing here will change the file, and you’ll need to update it yourself.', 'praline' ),
				'<code>DISALLOW_FILE_MODS</code>',
				'<code>wp-config.php</code>'
			) . '</p>';
		} elseif ( $file->is_writable() ) {
			$result['status'] = 'good';
			$result['label']  = __( 'Praline can write to your bonbon.json file', 'praline' );
		} else {
			$result['description'] .= $this->permissions( __( 'Your web server isn’t allowed to write to this file:', 'praline' ), (string) $file->path(), '644' );

			// Without the folder, Praline couldn't write a new one.
			if ( null === $file->unwritable_folder() ) {
				$result['description'] .= $this->paragraph( __( 'Or delete the file, then press Reset in Praline’s settings to write a new one. If it has settings of your own, import them there first.', 'praline' ) );
				$result['description'] .= $this->settings_link( __( 'Go to Praline’s settings', 'praline' ) );
			}
		}
		return $result;
	}

	/**
	 * Whether Praline can make and delete the file, and what to do when it
	 * can't.
	 *
	 * Hosts have no permissions of their own for .well-known. It's usually
	 * read-only because something else made it, such as a certificate tool
	 * running as root, or because the host keeps all of the site's code
	 * read-only, where permissions can't be changed.
	 *
	 * @return array<string, mixed>
	 */
	public function check_folder_writable(): array {
		$file   = new BonbonJson();
		$folder = $file->unwritable_folder();
		$result = array(
			'label'       => __( 'Praline can add a bonbon.json file to its folder', 'praline' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'Praline', 'praline' ),
				'color' => 'blue',
			),
			'description' => $this->paragraph( __( 'Praline adds the file when it’s missing and you reset it, and deletes it when you deactivate Praline, so it needs to be able to change the folder it’s in.', 'praline' ) ),
			'actions'     => '',
			'test'        => 'praline_bonbon_json_folder',
		);

		if ( null !== $folder ) {
			$result['status']       = 'recommended';
			$result['label']        = __( 'Praline can’t change the folder for your bonbon.json file', 'praline' );
			$result['description'] .= $this->permissions( __( 'Your web server isn’t allowed to add or delete files in this folder:', 'praline' ), $folder, '755' );
			$result['description'] .= $this->paragraph( __( 'Some hosts keep it read-only on purpose. If yours does, ask them how to add the file.', 'praline' ) );
			if ( file_exists( (string) $file->path() ) && $file->is_writable() ) {
				$result['description'] .= $this->paragraph( __( 'Until then, Praline can still update the file that’s there.', 'praline' ) );
			}
		}
		return $result;
	}

	/**
	 * What to do about permissions.
	 *
	 * @param string $problem What's wrong with the file or folder.
	 * @param string $path    The file or folder.
	 * @param string $mode    The permissions it usually has.
	 */
	private function permissions( string $problem, string $path, string $mode ): string {
		return '<p>' . esc_html( $problem ) . ' <code>' . esc_html( $path ) . '</code></p><p>' . sprintf(
			/* translators: %s: file permissions, such as 644. */
			esc_html__( 'Use your host’s file manager or SFTP to give it the permissions your host normally uses, usually %s. If it has those already, it probably belongs to a different user than your web server runs as, and your host can change that for you.', 'praline' ),
			'<code>' . esc_html( $mode ) . '</code>'
		) . '</p>';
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
