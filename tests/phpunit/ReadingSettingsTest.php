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
		if ( file_exists( $this->file() ) ) {
			unlink( $this->file() );
		}
		unset( $_GET[ ReadingSettings::OVERWRITE ], $_REQUEST['_wpnonce'] );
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

	public function test_the_section_is_headed_praline_and_can_be_linked_to() {
		$screen = $this->screen();

		$this->assertMatchesRegularExpression( '#<h2[^>]*>Praline</h2>#', $screen );
		$this->assertStringContainsString( 'id="' . wp_parse_url( ReadingSettings::url(), PHP_URL_FRAGMENT ) . '"', $screen );
		$this->assertStringStartsWith( admin_url( 'options-reading.php#' ), ReadingSettings::url() );
	}

	/**
	 * @dataProvider data_fields
	 */
	public function test_a_field_is_empty_until_something_is_saved( string $option ) {
		$this->assertMatchesRegularExpression( '#<input[^>]* id="' . $option . '"[^>]* value=""#', $this->screen() );
	}

	/**
	 * @dataProvider data_placeholders
	 */
	public function test_a_placeholder_shows_an_address_on_this_site( string $home, string $socket, string $mirror ) {
		update_option( 'home', $home );
		unset( $GLOBALS['wp_settings_sections']['reading'], $GLOBALS['wp_settings_fields']['reading'] );
		( new ReadingSettings() )->add();

		$screen = $this->screen();

		$this->assertStringContainsString( 'placeholder="' . $socket . '"', $screen );
		$this->assertStringContainsString( 'placeholder="' . $mirror . '"', $screen );
	}

	public function data_placeholders(): array {
		return array(
			'https'          => array( 'https://my.example.org', 'wss://my.example.org/socket', 'https://my.example.org/' ),
			'http'           => array( 'http://my.example.org', 'ws://my.example.org/socket', 'http://my.example.org/' ),
			'a subdirectory' => array( 'https://my.example.org/blog', 'wss://my.example.org/blog/socket', 'https://my.example.org/blog/' ),
		);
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

	private function file(): string {
		return ABSPATH . '.well-known/bonbon.json';
	}

	/**
	 * Puts someone else's file in place, and signs in.
	 */
	private function with_their_file( string $role = 'administrator' ): void {
		wp_mkdir_p( dirname( $this->file() ) );
		file_put_contents( $this->file(), '{"urlSearch":"https://example.net/search"}' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
	}

	/**
	 * What the form outside the settings form, and its script, print.
	 */
	private function footer(): string {
		ob_start();
		( new ReadingSettings() )->show_overwrite_form();
		return (string) ob_get_clean();
	}

	/**
	 * Presses the button, and answers with where it goes on to.
	 */
	private function press_the_button(): string {
		$_REQUEST['_wpnonce'] = wp_create_nonce( ReadingSettings::OVERWRITE );
		add_filter(
			'wp_redirect',
			static function ( $location ) {
				throw new RuntimeException( $location );
			}
		);
		try {
			( new ReadingSettings() )->overwrite_bonbon_json();
		} catch ( RuntimeException $redirect ) {
			return $redirect->getMessage();
		}
		return '';
	}

	public function test_says_when_the_settings_are_not_in_the_file_with_a_button_to_overwrite_it() {
		$this->with_their_file();

		$screen = $this->screen();

		$this->assertStringContainsString( 'not managing your bonbon.json file', $screen );
		$this->assertStringContainsString( '<button type="submit" form="praline-overwrite"', $screen );
		$this->assertStringNotContainsString( '<form', $screen, 'The section is inside the settings form already.' );
	}

	public function test_the_button_has_a_form_of_its_own_that_asks_first() {
		$this->with_their_file();

		$footer = $this->footer();

		$this->assertStringContainsString( '<form id="praline-overwrite" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"', $footer );
		$this->assertStringContainsString( 'value="' . ReadingSettings::OVERWRITE . '"', $footer );
		$this->assertStringContainsString( wp_create_nonce( ReadingSettings::OVERWRITE ), $footer );
		$this->assertStringContainsString( 'confirm(', $footer );
	}

	public function test_says_nothing_about_the_file_when_there_is_nothing_to_overwrite() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertStringNotContainsString( 'not managing', $this->screen() );
		$this->assertSame( '', $this->footer() );

		( new BonbonJson() )->create();
		$this->assertStringNotContainsString( 'not managing', $this->screen() );
		$this->assertSame( '', $this->footer() );
	}

	public function test_without_a_button_when_the_file_cannot_be_written_it_points_to_site_health() {
		$this->with_their_file();
		add_filter( 'file_mod_allowed', '__return_false' );

		$screen = $this->screen();

		$this->assertStringContainsString( 'not managing your bonbon.json file', $screen );
		$this->assertStringContainsString( esc_url( admin_url( 'site-health.php' ) ), $screen );
		$this->assertStringNotContainsString( '<button', $screen );
		$this->assertSame( '', $this->footer() );
	}

	public function test_the_button_overwrites_the_file_and_goes_back_to_the_section() {
		$this->with_their_file();

		$location = $this->press_the_button();

		$this->assertSame( BonbonJson::contents(), file_get_contents( $this->file() ) );
		$this->assertTrue( ( new BonbonJson() )->is_managed() );
		$this->assertSame( admin_url( 'options-reading.php?' . ReadingSettings::OVERWRITE . '=done#praline' ), $location );
	}

	public function test_the_button_says_when_the_file_could_not_be_written() {
		$this->with_their_file();
		add_filter( 'file_mod_allowed', '__return_false' );

		$this->assertStringContainsString( '=failed#', $this->press_the_button() );
		$this->assertSame( '{"urlSearch":"https://example.net/search"}', file_get_contents( $this->file() ) );
	}

	public function test_only_someone_who_manages_the_site_can_overwrite() {
		$this->with_their_file( 'editor' );

		try {
			$this->press_the_button();
			$this->fail( 'An editor was let in.' );
		} catch ( WPDieException $e ) {
			$this->assertSame( '{"urlSearch":"https://example.net/search"}', file_get_contents( $this->file() ) );
		}
	}

	public function test_overwriting_needs_the_buttons_nonce() {
		$this->with_their_file();

		$this->expectException( WPDieException::class );
		( new ReadingSettings() )->overwrite_bonbon_json();
	}

	public function test_the_section_says_how_overwriting_went() {
		$_GET[ ReadingSettings::OVERWRITE ] = 'done';
		$this->assertStringContainsString( 'notice-success', $this->screen() );

		$_GET[ ReadingSettings::OVERWRITE ] = 'failed';
		$this->assertStringContainsString( 'notice-error', $this->screen() );

		$_GET[ ReadingSettings::OVERWRITE ] = 'anything else';
		$this->assertStringNotContainsString( 'notice-', $this->screen() );
	}

	public function test_the_button_is_answered() {
		$settings = new ReadingSettings();
		$settings->register();

		$this->assertNotFalse( has_action( 'admin_post_' . ReadingSettings::OVERWRITE, array( $settings, 'overwrite_bonbon_json' ) ) );
		$this->assertFalse( has_action( 'admin_post_nopriv_' . ReadingSettings::OVERWRITE ) );
		$this->assertNotFalse( has_action( 'admin_footer-options-reading.php', array( $settings, 'show_overwrite_form' ) ) );
		$this->assertContains( ReadingSettings::OVERWRITE, wp_removable_query_args() );
	}
}
