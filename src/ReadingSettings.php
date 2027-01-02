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
 * Fields for the bonbon.json settings Praline can't work out itself. Saving
 * goes back to the Reading screen, where BonbonJson::sync() updates the file.
 */
class ReadingSettings {

	/**
	 * Each field's option, and the kinds of address it takes.
	 */
	const FIELDS = array(
		'praline_url_update_socket' => array( 'ws', 'wss' ),
		'praline_url_mirror_of'     => array( 'http', 'https' ),
	);

	/**
	 * Hooks in.
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'add' ) );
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
			'praline_url_update_socket',
			__( 'Update socket', 'praline' ),
			__( 'The address of a WebSocket server that says when a page has changed, so BonBon can reload it. It starts with wss:// or ws://. Praline doesn’t include a server.', 'praline' ),
			(string) preg_replace( '/^http/', 'ws', home_url( '/socket' ) ) // https becomes wss.
		);
		$this->add_field(
			'praline_url_mirror_of',
			__( 'Mirror of', 'praline' ),
			__( 'If this site is the Markdown version of another site, that site’s address. In BonBon, links to its pages then open the copies here. Most sites should leave this empty.', 'praline' ),
			home_url( '/' )
		);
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
	 * Shows what the section is for.
	 */
	public function show_section(): void {
		echo '<p>' . esc_html__( 'What your site tells BonBon, the browser for the Markdown web, in its bonbon.json file. Both are optional.', 'praline' ) . '</p>';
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

		$clean = sanitize_url( $url, self::FIELDS[ $option ] );
		if ( '' !== $clean && wp_parse_url( $clean, PHP_URL_HOST ) ) {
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
}
