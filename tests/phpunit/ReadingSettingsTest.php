<?php
/**
 * The BonBon section on Settings > Reading, and what it puts in bonbon.json.
 *
 * @package Praline
 */

use Praline\BonbonJson;
use Praline\ReadingSettings;
use Praline\Router;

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
		parent::tear_down();
	}

	private function screen(): string {
		ob_start();
		do_settings_sections( 'reading' );
		return (string) ob_get_clean();
	}

	public function data_fields(): array {
		return array(
			'search'        => array( 'praline_url_search', 'urlSearch', 'https://example.net/search' ),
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
	public function test_placeholders_are_addresses_on_this_site( string $home, string $search, string $socket ) {
		update_option( 'home', $home );
		unset( $GLOBALS['wp_settings_sections']['reading'], $GLOBALS['wp_settings_fields']['reading'] );
		( new ReadingSettings() )->add();

		$screen = $this->screen();

		$this->assertStringContainsString( 'placeholder="' . $search . '"', $screen );
		$this->assertStringContainsString( 'placeholder="' . $socket . '"', $screen );
	}

	public function data_placeholders(): array {
		return array(
			'https'          => array( 'https://my.example.org', 'https://my.example.org/.well-known/bonbon-search', 'wss://my.example.org/socket' ),
			'http'           => array( 'http://my.example.org', 'http://my.example.org/.well-known/bonbon-search', 'ws://my.example.org/socket' ),
			'a subdirectory' => array( 'https://my.example.org/blog', 'https://my.example.org/blog/.well-known/bonbon-search', 'wss://my.example.org/blog/socket' ),
		);
	}

	public function test_the_mirrored_sites_placeholder_is_another_site() {
		$this->assertStringContainsString( 'placeholder="https://myothersite.com/"', $this->screen() );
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
	public function test_emptying_the_field_puts_back_what_was_there_without_it( string $option, string $name, string $url ) {
		$before = BonbonJson::settings();
		update_option( $option, $url );
		update_option( $option, '' );

		$this->assertSame( $before, BonbonJson::settings() );
		$this->assertSame( array(), get_settings_errors( $option ) );
	}

	public function test_without_a_search_of_its_own_the_site_uses_pralines() {
		$this->assertSame( home_url( Router::SEARCH_PATH ), BonbonJson::settings()['urlSearch'] );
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
			'a socket as the search'         => array( 'praline_url_search', 'https://example.net/search', 'wss://example.org/' ),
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
	 * Puts a file with other settings in place.
	 */
	private function with_a_changed_file(): void {
		wp_mkdir_p( dirname( $this->file() ) );
		file_put_contents( $this->file(), '{"urlSearch":"https://example.net/search"}' );
	}

	public function test_says_when_the_file_differs() {
		$this->with_a_changed_file();

		$this->assertStringContainsString( 'The contents of the <code>.well-known/bonbon.json</code> file differ from the settings below.', $this->screen() );
	}

	public function test_says_nothing_when_the_file_does_not_differ() {
		$this->assertStringNotContainsString( 'differ from', $this->screen(), 'No file.' );

		( new BonbonJson() )->create();
		$this->assertStringNotContainsString( 'differ from', $this->screen(), 'Praline\'s file.' );
	}

	public function test_the_reset_button_is_always_there_after_every_field() {
		$button = '#<button type="button"[^>]* id="praline-reset"[^>]*>Reset</button>#';
		$this->assertMatchesRegularExpression( $button, $this->screen(), 'No file.' );

		$this->with_a_changed_file();
		$this->assertMatchesRegularExpression( $button, $this->screen(), 'A changed file.' );

		( new BonbonJson() )->reset();
		add_filter( 'file_mod_allowed', '__return_false' );
		$screen = $this->screen();
		$this->assertMatchesRegularExpression( $button, $screen, 'A file that can\'t be written.' );
		$this->assertGreaterThan( strrpos( $screen, '<input' ), strpos( $screen, 'id="praline-reset"' ) );
	}

	public function test_the_script_is_only_on_the_reading_screen() {
		$settings = new ReadingSettings();
		$settings->register();
		$this->assertNotFalse( has_action( 'admin_enqueue_scripts', array( $settings, 'enqueue' ) ) );

		$settings->enqueue( 'options-general.php' );
		$this->assertFalse( wp_script_is( 'praline-reading-settings' ) );

		$settings->enqueue( 'options-reading.php' );
		$this->assertTrue( wp_script_is( 'praline-reading-settings' ) );
		$this->assertFileExists( str_replace( plugins_url( '', dirname( __DIR__, 2 ) . '/praline.php' ), dirname( __DIR__, 2 ), wp_scripts()->registered['praline-reading-settings']->src ) );
		$this->assertStringContainsString( wp_create_nonce( ReadingSettings::RESET ), implode( wp_scripts()->get_data( 'praline-reading-settings', 'before' ) ) );
		wp_dequeue_script( 'praline-reading-settings' );
	}

	/**
	 * What the Import button fills in, field => value, or null without one.
	 *
	 * @param string $contents What the file says.
	 */
	private function import( string $contents ): ?array {
		wp_mkdir_p( dirname( $this->file() ) );
		file_put_contents( $this->file(), $contents );
		if ( ! preg_match( '#<button type="button"[^>]* id="praline-import"[^>]* data-values="([^"]*)"#', $this->screen(), $button ) ) {
			return null;
		}
		return json_decode( html_entity_decode( $button[1], ENT_QUOTES ), true );
	}

	public function test_import_fills_in_each_setting_in_the_file() {
		$this->assertSame(
			array(
				'praline_url_search'        => 'https://example.net/search',
				'praline_url_update_socket' => 'wss://example.net/socket',
				'praline_url_mirror_of'     => 'https://example.net/?a=1&b="2"',
			),
			array_map( 'urldecode', $this->import( '{"urlMirrorOf":"https://example.net/?a=1&b=%222%22","urlUpdateSocket":"wss://example.net/socket","urlSearch":"https://example.net/search"}' ) )
		);
	}

	public function test_import_leaves_fields_the_file_does_not_mention() {
		$this->assertSame( array( 'praline_url_mirror_of' => 'https://example.net/' ), $this->import( '{"urlMirrorOf":"https://example.net/"}' ) );
	}

	public function test_import_empties_the_search_field_for_pralines_own_search() {
		$this->assertSame(
			array(
				'praline_url_search'    => '',
				'praline_url_mirror_of' => 'https://example.net/',
			),
			$this->import( wp_json_encode( array( 'urlSearch' => home_url( Router::SEARCH_PATH ), 'urlMirrorOf' => 'https://example.net/' ) ) )
		);
	}

	public function test_import_says_what_it_leaves_out() {
		$values = $this->import( '{"urlMirrorOf":"https://example.net/","urlUpdateSocket":"https://not.a.socket/","cname":"a.example.org","<b>":1}' );

		$this->assertSame( array( 'praline_url_mirror_of' => 'https://example.net/' ), $values );
		$this->assertMatchesRegularExpression( '#data-done="[^"]*Not imported: urlUpdateSocket, cname, &lt;b&gt;\.#', $this->screen() );
	}

	public function test_import_says_nothing_is_left_out_when_nothing_is() {
		$this->import( '{"urlMirrorOf":"https://example.net/"}' );

		$this->assertStringNotContainsString( 'Not imported', $this->screen() );
	}

	/**
	 * @dataProvider data_nothing_to_import
	 */
	public function test_no_import_button_when_there_is_nothing_to_import( string $contents ) {
		$this->assertNull( $this->import( $contents ) );
		$this->assertStringContainsString( 'differ from', $this->screen() );
	}

	public function data_nothing_to_import(): array {
		return array(
			'not json'         => array( 'not json' ),
			'not an object'    => array( '"https://example.net/"' ),
			'nothing'          => array( '{}' ),
			'nothing it knows' => array( '{"cname":"a.example.org"}' ),
			'bad values'       => array( '{"urlMirrorOf":["https://example.net/"],"urlSearch":"javascript:alert(1)"}' ),
		);
	}

	public function test_importing_and_saving_hands_an_unchanged_file_to_praline() {
		$this->with_a_changed_file();
		$file = new BonbonJson();
		$this->assertFalse( $file->is_managed() );

		foreach ( $this->import( file_get_contents( $this->file() ) ) as $option => $url ) {
			update_option( $option, $url );
		}

		$this->assertFalse( $file->differs() );
		$this->assertTrue( $file->is_managed() );
	}
}
