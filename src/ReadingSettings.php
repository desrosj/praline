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
 *
 * When someone else has changed the file, the settings don't reach it. The
 * section says so, and has a button that overwrites it.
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
	 * The button's action, its nonce's, and the query variable that says
	 * how it went: done or failed.
	 */
	const OVERWRITE = 'praline_overwrite_bonbon_json';

	/**
	 * Hooks in.
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'add' ) );
		add_action( 'admin_footer-options-reading.php', array( $this, 'show_overwrite_form' ) );
		add_action( 'admin_post_' . self::OVERWRITE, array( $this, 'overwrite_bonbon_json' ) );
		add_filter( 'removable_query_args', static fn( $args ) => array_merge( (array) $args, array( self::OVERWRITE ) ) );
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

		$result = isset( $_GET[ self::OVERWRITE ] ) ? sanitize_key( $_GET[ self::OVERWRITE ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks a message.
		if ( 'done' === $result ) {
			$this->show_notice( 'success', esc_html__( 'Praline now manages your bonbon.json file.', 'praline' ) );
		} elseif ( 'failed' === $result ) {
			$this->show_notice( 'error', esc_html__( 'Praline couldn’t write your bonbon.json file.', 'praline' ) );
		}

		$file = new BonbonJson();
		if ( ! $file->is_changed() ) {
			return;
		}

		$problem = esc_html__( 'Praline is not managing your bonbon.json file, because it was changed or was there before Praline. These settings aren’t in it.', 'praline' );
		if ( $file->can_write() ) {
			// The form is show_overwrite_form()'s: this is inside the settings form.
			$fix = sprintf(
				'<button type="submit" form="praline-overwrite" class="button hide-if-no-js">%s</button>',
				esc_html__( 'Overwrite the file and let Praline manage it', 'praline' )
			);
		} else {
			$fix = sprintf(
				/* translators: 1: the start of a link, 2: its end. */
				esc_html__( 'Praline can’t write to it. %1$sSite Health%2$s shows what to put in it.', 'praline' ),
				'<a href="' . esc_url( admin_url( 'site-health.php' ) ) . '">',
				'</a>'
			);
		}
		$this->show_notice( 'warning', $problem . '</p><p>' . $fix );
	}

	/**
	 * Shows a notice in the section.
	 *
	 * @param string $type    The kind: success, warning or error.
	 * @param string $message What it says, as escaped HTML.
	 */
	private function show_notice( string $type, string $message ): void {
		printf( '<div class="notice notice-%1$s inline"><p>%2$s</p></div>', esc_attr( $type ), $message ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by show_section().
	}

	/**
	 * Prints the button's form, after the settings form since one can't be
	 * inside the other, and the script that asks before it's sent.
	 */
	public function show_overwrite_form(): void {
		$file = new BonbonJson();
		if ( ! $file->is_changed() || ! $file->can_write() ) {
			return;
		}

		printf(
			'<form id="praline-overwrite" method="post" action="%1$s"><input type="hidden" name="action" value="%2$s" />',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr( self::OVERWRITE )
		);
		wp_nonce_field( self::OVERWRITE, '_wpnonce', false );
		echo '</form>';

		$question = __( 'Overwrite your bonbon.json file? Everything in it will be replaced, and this can’t be undone. Changes on this screen that you haven’t saved will be lost.', 'praline' );
		wp_print_inline_script_tag(
			sprintf(
				'document.getElementById( "praline-overwrite" ).addEventListener( "submit", function ( event ) { if ( ! window.confirm( %s ) ) { event.preventDefault(); } } );',
				wp_json_encode( $question, JSON_HEX_TAG )
			)
		);
	}

	/**
	 * Answers the button: overwrites the file and goes back to the section.
	 */
	public function overwrite_bonbon_json(): void {
		check_admin_referer( self::OVERWRITE );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to overwrite this file.', 'praline' ), 403 );
		}

		$result = ( new BonbonJson() )->overwrite() ? 'done' : 'failed';
		wp_safe_redirect( admin_url( 'options-reading.php?' . self::OVERWRITE . '=' . $result . '#praline' ) );
		exit;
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
