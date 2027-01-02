<?php
/**
 * The Site Health check that says whether Praline manages bonbon.json.
 *
 * @package Praline
 */

use Praline\BonbonJson;
use Praline\ReadingSettings;
use Praline\SiteHealth;

class SiteHealthTest extends WP_UnitTestCase {

	public function tear_down() {
		foreach ( array( dirname( $this->file() ), $this->file() ) as $path ) {
			if ( file_exists( $path ) ) {
				chmod( $path, 0755 );
			}
		}
		if ( file_exists( $this->file() ) ) {
			unlink( $this->file() );
		}
		parent::tear_down();
	}

	private function file(): string {
		return ABSPATH . '.well-known/bonbon.json';
	}

	private function check(): array {
		return ( new SiteHealth() )->check_bonbon_json();
	}

	public function test_is_one_of_the_direct_checks() {
		( new SiteHealth() )->register();

		$tests = apply_filters( 'site_status_tests', array( 'direct' => array(), 'async' => array() ) );

		$this->assertIsCallable( $tests['direct']['praline_bonbon_json']['test'] );
		$this->assertNotEmpty( $tests['direct']['praline_bonbon_json']['label'] );
	}

	public function test_is_left_out_where_praline_writes_no_file() {
		update_option( 'siteurl', 'http://example.org/somewhere-else' );
		( new SiteHealth() )->register();

		$tests = apply_filters( 'site_status_tests', array( 'direct' => array(), 'async' => array() ) );

		$this->assertArrayNotHasKey( 'praline_bonbon_json', $tests['direct'] );
	}

	public function test_is_good_while_praline_manages_the_file() {
		( new BonbonJson() )->create();

		$this->assertSame( 'good', $this->check()['status'] );
	}

	public function test_says_when_the_file_does_not_match_the_settings() {
		( new BonbonJson() )->create();
		file_put_contents( $this->file(), '{"urlSearch":"https://example.net/search"}' );

		$result = $this->check();

		$this->assertSame( 'recommended', $result['status'] );
		$this->assertSame( 'Your bonbon.json file doesn’t match Praline’s settings', $result['label'] );
		$this->assertStringContainsString( 'the contents of the file do not match how the plugin is currently configured', $result['description'] );
	}

	public function test_says_so_for_a_file_that_was_there_first() {
		wp_mkdir_p( dirname( $this->file() ) );
		file_put_contents( $this->file(), '{}' );
		( new BonbonJson() )->create();

		$this->assertSame( 'Your bonbon.json file doesn’t match Praline’s settings', $this->check()['label'] );
	}

	public function test_says_when_there_is_no_file() {
		$result = $this->check();

		$this->assertSame( 'recommended', $result['status'] );
		$this->assertSame( 'Your site has no bonbon.json file', $result['label'] );
	}

	public function test_every_result_links_to_the_settings() {
		$link = 'href="' . esc_url( ReadingSettings::url() ) . '"';
		$this->assertStringContainsString( $link . '>This can be fixed on Praline’s settings.</a>', $this->check()['description'], 'No file.' );

		( new BonbonJson() )->create();
		$this->assertStringContainsString( $link, $this->check()['description'], 'Managed.' );

		file_put_contents( $this->file(), '{}' );
		$this->assertStringContainsString( $link . '>This can be fixed on Praline’s settings.</a>', $this->check()['description'], 'Changed.' );
	}

	private function check_file(): array {
		return ( new SiteHealth() )->check_file_writable();
	}

	private function check_folder(): array {
		return ( new SiteHealth() )->check_folder_writable();
	}

	/**
	 * The names of Praline's checks.
	 */
	private function checks(): array {
		$tests = ( new SiteHealth() )->add_tests( array( 'direct' => array() ) );
		foreach ( $tests['direct'] as $name => $test ) {
			$this->assertSame( $name, call_user_func( $test['test'] )['test'] );
		}
		$this->assertSame( array_unique( wp_list_pluck( $tests['direct'], 'label' ) ), wp_list_pluck( $tests['direct'], 'label' ) );
		return array_keys( $tests['direct'] );
	}

	/**
	 * Takes away the permission to write, until the test is over.
	 */
	private function make_read_only( string $path ): void {
		chmod( $path, is_dir( $path ) ? 0555 : 0444 );
		clearstatcache();
		if ( is_writable( $path ) ) {
			$this->markTestSkipped( 'Permissions don\'t stop this user (root).' );
		}
	}

	public function test_the_file_and_its_folder_each_have_a_check() {
		( new BonbonJson() )->create();

		$this->assertSame( array( 'praline_bonbon_json', 'praline_bonbon_json_file', 'praline_bonbon_json_folder' ), $this->checks() );
	}

	public function test_a_file_that_is_not_there_is_not_checked_for_being_writable() {
		$this->assertSame( array( 'praline_bonbon_json', 'praline_bonbon_json_folder' ), $this->checks() );
	}

	public function test_only_one_check_says_that_file_changes_are_turned_off() {
		add_filter( 'file_mod_allowed', '__return_false' );

		$this->assertSame( array( 'praline_bonbon_json', 'praline_bonbon_json_file' ), $this->checks() );
	}

	public function test_both_are_good_when_they_can_be_written() {
		$this->assertSame( 'good', $this->check_folder()['status'], 'No file yet.' );

		( new BonbonJson() )->create();
		$this->assertSame( 'good', $this->check_file()['status'] );
		$this->assertSame( 'good', $this->check_folder()['status'] );
	}

	public function test_a_file_that_is_not_writable_can_be_deleted_or_have_its_permissions_changed() {
		( new BonbonJson() )->create();
		$this->make_read_only( $this->file() );

		$result = $this->check_file();

		$this->assertSame( 'recommended', $result['status'] );
		$this->assertStringContainsString( '<code>' . $this->file() . '</code>', $result['description'] );
		$this->assertStringContainsString( '<code>644</code>', $result['description'] );
		$this->assertStringContainsString( 'delete the file', $result['description'] );
		$this->assertStringContainsString( 'href="' . esc_url( ReadingSettings::url() ) . '"', $result['description'], 'Reset writes a new one.' );
		$this->assertSame( 'good', $this->check_folder()['status'] );
	}

	public function test_deleting_is_not_suggested_when_the_folder_is_not_writable_either() {
		( new BonbonJson() )->create();
		$this->make_read_only( $this->file() );
		$this->make_read_only( dirname( $this->file() ) );

		$this->assertStringContainsString( '<code>644</code>', $this->check_file()['description'] );
		$this->assertStringNotContainsString( 'delete the file', $this->check_file()['description'] );
		$this->assertSame( 'recommended', $this->check_folder()['status'] );
	}

	public function test_a_folder_that_is_not_writable_is_reported_even_when_the_file_is() {
		( new BonbonJson() )->create();
		$this->make_read_only( dirname( $this->file() ) );

		$result = $this->check_folder();

		$this->assertSame( 'good', $this->check_file()['status'] );
		$this->assertSame( 'recommended', $result['status'] );
		$this->assertStringContainsString( '<code>' . dirname( $this->file() ) . '</code>', $result['description'] );
		$this->assertStringContainsString( '<code>755</code>', $result['description'] );
		$this->assertStringContainsString( 'read-only on purpose', $result['description'] );
		$this->assertStringContainsString( 'can still update the file', $result['description'] );
	}

	public function test_a_folder_that_is_not_writable_matters_more_without_a_file() {
		wp_mkdir_p( dirname( $this->file() ) );
		$this->make_read_only( dirname( $this->file() ) );

		$this->assertSame( 'recommended', $this->check_folder()['status'] );
		$this->assertStringNotContainsString( 'can still update the file', $this->check_folder()['description'] );
	}

	public function test_permissions_are_not_blamed_when_file_changes_are_turned_off() {
		( new BonbonJson() )->create();
		add_filter( 'file_mod_allowed', '__return_false' );

		$result = $this->check_file();

		$this->assertSame( 'recommended', $result['status'] );
		$this->assertStringContainsString( '<code>DISALLOW_FILE_MODS</code>', $result['description'] );
		$this->assertStringNotContainsString( '<code>644</code>', $result['description'] );
	}
}
