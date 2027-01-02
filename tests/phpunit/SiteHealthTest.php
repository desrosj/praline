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

	public function test_says_praline_is_not_managing_a_file_that_was_changed() {
		( new BonbonJson() )->create();
		file_put_contents( $this->file(), '{"urlSearch":"https://example.net/search"}' );

		$result = $this->check();

		$this->assertSame( 'recommended', $result['status'] );
		$this->assertSame( 'Praline is not managing your bonbon.json file', $result['label'] );
		$this->assertStringContainsString( 'changed', $result['description'] );
	}

	public function test_says_so_for_a_file_that_was_there_first() {
		wp_mkdir_p( dirname( $this->file() ) );
		file_put_contents( $this->file(), '{}' );
		( new BonbonJson() )->create();

		$this->assertSame( 'Praline is not managing your bonbon.json file', $this->check()['label'] );
	}

	public function test_says_when_there_is_no_file() {
		$result = $this->check();

		$this->assertSame( 'recommended', $result['status'] );
		$this->assertSame( 'Your site has no bonbon.json file', $result['label'] );
	}

	public function test_shows_the_file_and_the_settings_it_should_have() {
		add_filter( 'praline_url_mirror_of', static fn() => 'https://example.net/?a=<b>' );

		$description = $this->check()['description'];

		$this->assertStringContainsString( esc_html( $this->file() ), $description );
		$this->assertStringContainsString( esc_html( BonbonJson::contents() ), $description );
		$this->assertStringNotContainsString( '<b>', $description );
	}

	public function test_putting_those_settings_in_the_file_passes_the_check() {
		wp_mkdir_p( dirname( $this->file() ) );
		file_put_contents( $this->file(), '{}' );
		$this->assertSame( 'recommended', $this->check()['status'] );

		preg_match( '#<pre>(.*)</pre>#s', $this->check()['description'], $shown );
		file_put_contents( $this->file(), html_entity_decode( wp_strip_all_tags( $shown[1] ), ENT_QUOTES ) );

		$this->assertSame( 'good', $this->check()['status'] );
	}

	public function test_a_changed_file_has_a_link_to_where_it_can_be_overwritten() {
		wp_mkdir_p( dirname( $this->file() ) );
		file_put_contents( $this->file(), '{}' );

		$result = $this->check();
		$this->assertStringContainsString( 'href="' . esc_url( ReadingSettings::url() ) . '"', $result['actions'] );
		$this->assertStringContainsString( 'overwrite it there', $result['description'] );
		$this->assertStringNotContainsString( '<form', $result['actions'] );
	}

	public function test_no_such_link_when_it_cannot_be_overwritten() {
		wp_mkdir_p( dirname( $this->file() ) );
		file_put_contents( $this->file(), '{}' );
		add_filter( 'file_mod_allowed', '__return_false' );

		$result = $this->check();
		$this->assertSame( '', $result['actions'] );
		$this->assertStringNotContainsString( 'overwrite', $result['description'] );
	}

	public function test_no_such_link_when_there_is_nothing_to_overwrite() {
		$this->assertSame( '', $this->check()['actions'] );

		( new BonbonJson() )->create();
		$this->assertSame( '', $this->check()['actions'] );
	}

	public function test_every_result_links_to_the_settings() {
		$link = 'href="' . esc_url( ReadingSettings::url() ) . '"';
		$this->assertStringContainsString( $link, $this->check()['description'], 'No file.' );

		( new BonbonJson() )->create();
		$this->assertStringContainsString( $link, $this->check()['description'], 'Managed.' );

		file_put_contents( $this->file(), '{}' );
		$this->assertStringContainsString( $link, $this->check()['description'], 'Changed.' );
	}
}
