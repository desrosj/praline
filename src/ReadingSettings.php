<?php
/**
 * The Praline section on Settings > Reading.
 *
 * @package Praline
 */

namespace Praline;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fields for the settings in bonbon.json. Saving goes back to the Reading
 * screen, where BonbonJson::sync() updates the file.
 *
 * When someone else has changed the file, the settings don't reach it. The
 * section says so. Its Import button fills in the fields from the file, and
 * its Reset button puts the saved settings there.
 */
class ReadingSettings {

	/**
	 * Each field's option, and the kinds of address it takes.
	 */
	const FIELDS = array(
		'praline_url_search'        => array( 'http', 'https' ),
		'praline_url_update_socket' => array( 'ws', 'wss' ),
		'praline_url_mirror_of'     => array( 'http', 'https' ),
	);

	/**
	 * Each field's name in the file.
	 */
	const NAMES = array(
		'praline_url_search'        => 'urlSearch',
		'praline_url_update_socket' => 'urlUpdateSocket',
		'praline_url_mirror_of'     => 'urlMirrorOf',
	);

	/**
	 * The Reset button's Ajax action, and its nonce's.
	 */
	const RESET = 'praline_reset_bonbon_json';

	/**
	 * Hooks in.
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'add' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'wp_ajax_' . self::RESET, array( $this, 'reset' ) );
	}

	/**
	 * The section's address in wp-admin.
	 */
	public static function url(): string {
		return admin_url( 'options-reading.php#praline' );
	}

	/**
	 * Adds the section and its fields.
	 */
	public function add(): void {
		add_settings_section(
			'praline',
			__( 'Praline', 'praline' ),
			array( $this, 'show_section' ),
			'reading',
			array(
				'before_section' => '<div id="praline">',
				'after_section'  => '</div>',
			)
		);

		$this->add_field(
			'praline_url_search',
			__( 'Search', 'praline' ),
			__( 'Where BonBon sends a search of this site. Leave it empty to use Praline’s search.', 'praline' ),
			home_url( Router::SEARCH_PATH )
		);
		$this->add_field(
			'praline_url_update_socket',
			__( 'Update socket', 'praline' ),
			__( 'The address of a WebSocket server that says when a page has changed, so BonBon can reload it. It starts with wss:// or ws://. Praline doesn’t include a server.', 'praline' ),
			(string) preg_replace( '/^http/', 'ws', home_url( '/socket' ) ) // https becomes wss.
		);
		$this->add_field(
			'praline_url_mirror_of',
			__( 'Mirror of', 'praline' ),
			__( 'If this site is the Markdown version of another site, that site’s address. In BonBon, links to its pages then open the copies here. Most sites should leave this empty.', 'praline' ),
			'https://myothersite.com/'
		);

		// Last, under every field.
		add_settings_field( 'praline_reset', __( 'bonbon.json file', 'praline' ), array( $this, 'show_reset' ), 'reading', 'praline' );
	}

	/**
	 * Registers a field's option and adds the field.
	 *
	 * @param string $option      The option.
	 * @param string $label       The field's label.
	 * @param string $description What it's for.
	 * @param string $placeholder An example.
	 */
	private function add_field( string $option, string $label, string $description, string $placeholder ): void {
		register_setting(
			'reading',
			$option,
			array(
				'type'              => 'string',
				'label'             => $label,
				'description'       => $description,
				'sanitize_callback' => fn( $url ) => $this->sanitize( $option, $label, $url ),
				'default'           => '',
			)
		);
		add_settings_field(
			$option,
			$label,
			array( $this, 'show_field' ),
			'reading',
			'praline',
			array(
				'label_for'   => $option,
				'description' => $description,
				'placeholder' => $placeholder,
			)
		);
	}

	/**
	 * Shows what the section is for, and whether the file differs from it.
	 */
	public function show_section(): void {
		echo '<p>' . esc_html__( 'What your site tells BonBon, the browser for the Markdown web, in its bonbon.json file. All of these are optional.', 'praline' ) . '</p>';

		$file = new BonbonJson();
		if ( $file->differs() ) {
			printf(
				'<div id="praline-file-differs" class="notice notice-warning inline"><p>%s</p>',
				sprintf(
					/* translators: %s: the file's name. */
					esc_html__( 'The contents of the %s file differ from the settings below.', 'praline' ),
					'<code>.well-known/bonbon.json</code>'
				)
			);
			$this->show_import( $file->read_settings() );
			echo '</div>';
		}
	}

	/**
	 * Shows the Import button, when the file has anything to import. The
	 * script fills in the fields; nothing is saved until the person does.
	 *
	 * @param array<array-key, mixed> $settings What the file says.
	 */
	private function show_import( array $settings ): void {
		$values = array();
		foreach ( self::NAMES as $option => $name ) {
			$url = $this->usable( $option, $settings[ $name ] ?? null );
			if ( '' !== $url ) {
				// Praline's own search is the empty field.
				$values[ $option ] = home_url( Router::SEARCH_PATH ) === $url ? '' : $url;
				unset( $settings[ $name ] );
			}
		}
		if ( ! $values ) {
			return;
		}

		$done = __( 'Imported. Save your changes to keep them.', 'praline' );
		if ( $settings ) {
			/* translators: %s: the names of settings in the file, separated by commas. */
			$done .= ' ' . sprintf( __( 'Not imported: %s.', 'praline' ), implode( ', ', array_keys( $settings ) ) );
		}
		printf(
			'<p><button type="button" class="button" id="praline-import" data-values="%1$s" data-done="%2$s">%3$s</button> <span id="praline-import-result" role="status"></span></p>',
			esc_attr( (string) wp_json_encode( $values ) ),
			esc_attr( $done ),
			esc_html__( 'Import', 'praline' )
		);
	}

	/**
	 * Shows the Reset button.
	 */
	public function show_reset(): void {
		printf(
			'<button type="button" class="button" id="praline-reset" aria-describedby="praline-reset-description">%1$s</button> <span id="praline-reset-result" role="status"></span><p class="description" id="praline-reset-description">%2$s</p>',
			esc_html__( 'Reset', 'praline' ),
			esc_html__( 'Replaces everything in the file with your saved settings.', 'praline' )
		);
	}

	/**
	 * Adds the button's script to the Reading screen.
	 *
	 * @param string $screen The admin page's file name.
	 */
	public function enqueue( $screen ): void {
		if ( 'options-reading.php' !== $screen ) {
			return;
		}

		$plugin = dirname( __DIR__ );
		wp_enqueue_script( 'praline-reading-settings', plugins_url( 'js/reading-settings.js', $plugin . '/praline.php' ), array(), (string) filemtime( $plugin . '/js/reading-settings.js' ), true );
		wp_add_inline_script(
			'praline-reading-settings',
			'window.pralineReadingSettings = ' . wp_json_encode(
				array(
					'url'      => admin_url( 'admin-ajax.php' ),
					'action'   => self::RESET,
					'nonce'    => wp_create_nonce( self::RESET ),
					'question' => __( 'Reset your bonbon.json file? Everything in it will be replaced with your saved settings. This can’t be undone.', 'praline' ),
					'working'  => __( 'Resetting…', 'praline' ),
					'failed'   => __( 'The file couldn’t be reset. Reload this screen and try again.', 'praline' ),
				),
				JSON_HEX_TAG
			) . ';',
			'before'
		);
	}

	/**
	 * Answers the Reset button.
	 */
	public function reset(): void {
		check_ajax_referer( self::RESET );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Sorry, you are not allowed to reset this file.', 'praline' ) ), 403 );
		}

		$file = new BonbonJson();
		if ( $file->reset() ) {
			wp_send_json_success( array( 'message' => __( 'The file now has your saved settings.', 'praline' ) ) );
		}

		wp_send_json_error(
			array(
				'message' => null === $file->path()
					? __( 'Praline can’t write this file on a multisite network, or when it can’t tell where your site’s root folder is.', 'praline' )
					/* translators: %s: the file's path. */
					: sprintf( __( 'Praline couldn’t write %s. Tools → Site Health says what to do.', 'praline' ), $file->path() ),
			)
		);
	}

	/**
	 * Shows a field.
	 *
	 * @param array<string, string> $args The option, description and example, from add_field().
	 */
	public function show_field( array $args ): void {
		printf(
			'<input type="url" class="regular-text code" id="%1$s" name="%1$s" value="%2$s" placeholder="%3$s" aria-describedby="%1$s-description" /><p class="description" id="%1$s-description">%4$s</p>',
			esc_attr( $args['label_for'] ),
			esc_attr( (string) get_option( $args['label_for'] ) ),
			esc_attr( $args['placeholder'] ),
			esc_html( $args['description'] )
		);
	}

	/**
	 * The address to save: what was typed, or the one saved before, with an
	 * error, when BonBon couldn't use it.
	 *
	 * @param string $option The option.
	 * @param string $label  The field's label.
	 * @param mixed  $url    What was typed.
	 */
	private function sanitize( string $option, string $label, mixed $url ): string {
		$url = is_string( $url ) ? trim( $url ) : '';
		if ( '' === $url ) {
			return '';
		}

		$clean = $this->usable( $option, $url );
		if ( '' !== $clean ) {
			return $clean;
		}

		add_settings_error(
			$option,
			$option,
			sprintf(
				/* translators: 1: the field's label, 2: what an address can start with, such as "wss:// or ws://". */
				__( '%1$s must be a full address starting with %2$s.', 'praline' ),
				$label,
				implode( __( ':// or ', 'praline' ), array_reverse( self::FIELDS[ $option ] ) ) . '://'
			)
		);
		return (string) get_option( $option );
	}

	/**
	 * An address cleaned up, or '' when BonBon couldn't use it.
	 *
	 * @param string $option The option it's for.
	 * @param mixed  $url    The address.
	 */
	private function usable( string $option, mixed $url ): string {
		$clean = is_string( $url ) ? sanitize_url( $url, self::FIELDS[ $option ] ) : '';
		return wp_parse_url( $clean, PHP_URL_HOST ) ? $clean : '';
	}
}
