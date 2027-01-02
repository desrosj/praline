<?php
/**
 * The BonBon section on Settings > Reading, and what it puts in bonbon.json.
 *
 * @package Praline
 */

use Praline\BonbonJson;
use Praline\ReadingSettings;

class ReadingSettingsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		require_once ABSPATH . 'wp-admin/includes/template.php';
		( new ReadingSettings() )->add();
	}

	public function tear_down() {
		global $wp_settings_sections, $wp_settings_fields, $wp_settings_errors;
		foreach ( array_keys( ReadingSettings::FIELDS ) as $option ) {
			unregister_setting( 'reading', $option );
		}
		unset( $wp_settings_sections['reading'], $wp_settings_fields['reading'] );
		$wp_settings_errors = array();
		parent::tear_down();
	}

	private function screen(): string {
		ob_start();
		do_settings_sections( 'reading' );
		return (string) ob_get_clean();
	}

	public function data_fields(): array {
		return array(
			'update socket' => array( 'praline_url_update_socket', 'urlUpdateSocket', 'wss://example.org/socket' ),
			'mirror of'     => array( 'praline_url_mirror_of', 'urlMirrorOf', 'https://example.net/' ),
		);
	}

	public function test_is_added_in_the_admin() {
		$settings = new ReadingSettings();
		$settings->register();

		$this->assertNotFalse( has_action( 'admin_init', array( $settings, 'add' ) ) );
	}

	/**
	 * @dataProvider data_fields
	 */
	public function test_the_reading_screen_may_save_it( string $option ) {
		$this->assertContains( $option, apply_filters( 'allowed_options', array( 'reading' => array() ) )['reading'] );
	}

	/**
	 * @dataProvider data_fields
	 */
	public function test_shows_a_labelled_field_with_the_saved_address( string $option, string $name, string $url ) {
		update_option( $option, $url );

		$screen = $this->screen();

		$this->assertStringContainsString( '<label for="' . $option . '">', $screen );
		$this->assertMatchesRegularExpression( '#<input[^>]* id="' . $option . '"[^>]* value="' . preg_quote( $url, '#' ) . '"#', $screen );
	}

	/**
	 * @dataProvider data_fields
	 */
	public function test_a_saved_address_is_in_bonbon_json( string $option, string $name, string $url ) {
		update_option( $option, $url );

		$this->assertSame( $url, BonbonJson::settings()[ $name ] );
	}

	/**
	 * @dataProvider data_fields
	 */
	public function test_emptying_the_field_leaves_it_out_of_bonbon_json( string $option, string $name, string $url ) {
		update_option( $option, $url );
		update_option( $option, '' );

		$this->assertArrayNotHasKey( $name, BonbonJson::settings() );
		$this->assertSame( array(), get_settings_errors( $option ) );
	}

	/**
	 * @dataProvider data_fields
	 */
	public function test_a_filter_is_given_the_saved_address_and_has_the_last_word( string $option, string $name, string $url ) {
		update_option( $option, $url );
		add_filter( $option, static fn( $saved ) => $saved . '?filtered' );

		$this->assertSame( $url . '?filtered', BonbonJson::settings()[ $name ] );
	}

	/**
	 * @dataProvider data_bad_addresses
	 */
	public function test_an_address_bonbon_cannot_use_is_refused_and_the_saved_one_kept( string $option, string $saved, string $bad ) {
		update_option( $option, $saved );

		update_option( $option, $bad );

		$this->assertSame( $saved, get_option( $option ) );
		$this->assertCount( 1, get_settings_errors( $option ) );
	}

	public function data_bad_addresses(): array {
		return array(
			'a web page as the socket'       => array( 'praline_url_update_socket', 'wss://example.org/socket', 'https://example.org/' ),
			'a socket without a scheme'      => array( 'praline_url_update_socket', 'wss://example.org/socket', 'example.org/socket' ),
			'a socket without a host'        => array( 'praline_url_update_socket', 'wss://example.org/socket', 'wss://' ),
			'a socket as the mirrored site'  => array( 'praline_url_mirror_of', 'https://example.net/', 'wss://example.org/' ),
			'a script as the mirrored site'  => array( 'praline_url_mirror_of', 'https://example.net/', 'javascript:alert(1)' ),
		);
	}

	public function test_spaces_around_an_address_are_dropped() {
		update_option( 'praline_url_update_socket', "  wss://example.org/socket \n" );

		$this->assertSame( 'wss://example.org/socket', get_option( 'praline_url_update_socket' ) );
	}

	public function test_saving_updates_the_file_on_the_next_admin_page() {
		$file = new BonbonJson();
		$file->create();
		update_option( 'praline_url_mirror_of', 'https://example.net/' );

		$file->sync();

		$this->assertSame( 'https://example.net/', json_decode( file_get_contents( $file->path() ), true )['urlMirrorOf'] );
		$file->remove();
	}
}
