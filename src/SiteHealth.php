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
 * again (see BonbonJson); a button puts them there.
 */
class SiteHealth {

	/**
	 * The button's action, its nonce's, and the query variable that says
	 * how it went: done or failed.
	 */
	const OVERWRITE = 'praline_overwrite_bonbon_json';

	/**
	 * Hooks in.
	 */
	public function register(): void {
		add_filter( 'site_status_tests', array( $this, 'add_tests' ) );
		add_action( 'admin_post_' . self::OVERWRITE, array( $this, 'overwrite_bonbon_json' ) );
		add_action( 'load-site-health.php', fn() => add_action( 'admin_notices', array( $this, 'show_overwrite_notice' ) ) );
		add_filter( 'removable_query_args', static fn( $args ) => array_merge( (array) $args, array( self::OVERWRITE ) ) );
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
		$file     = new BonbonJson();
		$settings = sprintf(
			/* translators: 1: the start of a link, 2: its end. */
			esc_html__( 'While Praline manages the file, every setting BonBon supports can be managed in the %1$sPraline section of Settings → Reading%2$s. Your site’s search is filled in for you.', 'praline' ),
			'<a href="' . esc_url( ReadingSettings::url() ) . '">',
			'</a>'
		);
		$result = array(
			'label'       => __( 'Praline manages your bonbon.json file', 'praline' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'Praline', 'praline' ),
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html__( 'BonBon reads this file to find your site’s search. Praline keeps it up to date.', 'praline' ) . '</p><p>' . $settings . '</p>',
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

			$result['actions'] = $this->overwrite_button( $file );

			$fix = '' === $result['actions']
				? __( 'If you changed it on purpose, there’s nothing to do. To have Praline manage it, replace what’s in the file with this:', 'praline' )
				: __( 'If you changed it on purpose, there’s nothing to do. To have Praline manage it, use the button below. It replaces everything in the file with this:', 'praline' );
		} else {
			$result['label'] = __( 'Your site has no bonbon.json file', 'praline' );
			$problem         = __( 'BonBon reads this file to find your site’s search. Praline couldn’t write it, or it was deleted. On some hosts, search won’t work in BonBon without it.', 'praline' );
			$fix             = __( 'To add it, make a file there that says this. Praline manages it from then on, if it can write to it:', 'praline' );
		}

		$result['description'] = sprintf(
			'<p>%1$s</p><p>%2$s <code>%3$s</code></p><p>%4$s</p><p>%5$s</p><pre><code>%6$s</code></pre>',
			esc_html( $problem ),
			esc_html__( 'The file:', 'praline' ),
			esc_html( (string) $file->path() ),
			$settings,
			esc_html( $fix ),
			esc_html( BonbonJson::contents() )
		);
		return $result;
	}

	/**
	 * The button that overwrites the file, or '' for someone who may not, or
	 * when Praline can't write to it.
	 *
	 * @param BonbonJson $file The file.
	 */
	private function overwrite_button( BonbonJson $file ): string {
		if ( ! current_user_can( 'manage_options' ) || ! $file->can_write() ) {
			return '';
		}
		return sprintf(
			'<form method="post" action="%1$s"><input type="hidden" name="action" value="%2$s" />%3$s<button type="submit" class="button">%4$s</button></form>',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr( self::OVERWRITE ),
			wp_nonce_field( self::OVERWRITE, '_wpnonce', false, false ),
			esc_html__( 'Overwrite the file and let Praline manage it', 'praline' )
		);
	}

	/**
	 * Answers the button: overwrites the file and goes back to Site Health.
	 */
	public function overwrite_bonbon_json(): void {
		check_admin_referer( self::OVERWRITE );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to overwrite this file.', 'praline' ), 403 );
		}

		$result = ( new BonbonJson() )->overwrite() ? 'done' : 'failed';
		wp_safe_redirect( admin_url( 'site-health.php?' . self::OVERWRITE . '=' . $result ) );
		exit;
	}

	/**
	 * Says how overwriting went, back on Site Health.
	 */
	public function show_overwrite_notice(): void {
		$result = isset( $_GET[ self::OVERWRITE ] ) ? sanitize_key( $_GET[ self::OVERWRITE ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks a message.
		if ( 'done' === $result ) {
			wp_admin_notice(
				__( 'Praline now manages your bonbon.json file.', 'praline' ),
				array(
					'type'        => 'success',
					'dismissible' => true,
				)
			);
		} elseif ( 'failed' === $result ) {
			wp_admin_notice(
				__( 'Praline couldn’t write your bonbon.json file.', 'praline' ),
				array(
					'type'        => 'error',
					'dismissible' => true,
				)
			);
		}
	}
}
