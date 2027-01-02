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

	private function check_writable(): array {
		return ( new SiteHealth() )->check_writable();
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

	public function test_the_writable_check_is_one_of_the_direct_checks() {
		( new SiteHealth() )->register();

		$tests = apply_filters( 'site_status_tests', array( 'direct' => array(), 'async' => array() ) );

		$this->assertIsCallable( $tests['direct']['praline_bonbon_json_writable']['test'] );
		$this->assertNotSame( $tests['direct']['praline_bonbon_json']['label'], $tests['direct']['praline_bonbon_json_writable']['label'] );
	}

	public function test_the_writable_check_is_good_when_the_file_can_be_written() {
		$this->assertSame( 'good', $this->check_writable()['status'], 'No file.' );

		( new BonbonJson() )->create();
		$this->assertSame( 'good', $this->check_writable()['status'], 'A file.' );
		$this->assertSame( 'praline_bonbon_json_writable', $this->check_writable()['test'] );
	}

	public function test_a_file_that_is_not_writable_can_be_deleted_or_have_its_permissions_changed() {
		( new BonbonJson() )->create();
		$this->make_read_only( $this->file() );

		$result = $this->check_writable();

		$this->assertSame( 'recommended', $result['status'] );
		$this->assertStringContainsString( '<code>' . $this->file() . '</code>', $result['description'] );
		$this->assertStringContainsString( '<code>644</code>', $result['description'] );
		$this->assertStringContainsString( 'delete the file', $result['description'] );
		$this->assertStringContainsString( 'href="' . esc_url( ReadingSettings::url() ) . '"', $result['description'], 'Reset writes a new one.' );
	}

	public function test_deleting_is_not_suggested_when_the_folder_is_not_writable_either() {
		( new BonbonJson() )->create();
		$this->make_read_only( $this->file() );
		$this->make_read_only( dirname( $this->file() ) );

		$description = $this->check_writable()['description'];

		$this->assertStringContainsString( '<code>644</code>', $description );
		$this->assertStringNotContainsString( 'delete the file', $description );
	}

	public function test_a_folder_that_is_not_writable_can_have_its_permissions_changed() {
		wp_mkdir_p( dirname( $this->file() ) );
		$this->make_read_only( dirname( $this->file() ) );

		$result = $this->check_writable();

		$this->assertSame( 'recommended', $result['status'] );
		$this->assertStringContainsString( '<code>' . dirname( $this->file() ) . '</code>', $result['description'] );
		$this->assertStringContainsString( '<code>755</code>', $result['description'] );
		$this->assertStringNotContainsString( 'delete the file', $result['description'] );
	}

	public function test_permissions_are_not_blamed_when_file_changes_are_turned_off() {
		( new BonbonJson() )->create();
		add_filter( 'file_mod_allowed', '__return_false' );

		$result = $this->check_writable();

		$this->assertSame( 'recommended', $result['status'] );
		$this->assertStringContainsString( '<code>DISALLOW_FILE_MODS</code>', $result['description'] );
		$this->assertStringNotContainsString( '<code>644</code>', $result['description'] );
	}
}
