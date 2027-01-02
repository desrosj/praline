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

	/**
	 * Puts someone else's file in place, and signs in.
	 */
	private function with_their_file( string $role ): void {
		wp_mkdir_p( dirname( $this->file() ) );
		file_put_contents( $this->file(), '{"urlSearch":"https://example.net/search"}' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
	}

	/**
	 * Presses the button, and answers with where it goes on to.
	 */
	private function press_the_button(): string {
		$_REQUEST['_wpnonce'] = wp_create_nonce( SiteHealth::OVERWRITE );
		add_filter(
			'wp_redirect',
			static function ( $location ) {
				throw new RuntimeException( $location );
			}
		);
		try {
			( new SiteHealth() )->overwrite_bonbon_json();
		} catch ( RuntimeException $redirect ) {
			return $redirect->getMessage();
		} finally {
			unset( $_REQUEST['_wpnonce'] );
		}
		return '';
	}

	private function notice( string $result ): string {
		$_GET[ SiteHealth::OVERWRITE ] = $result;
		ob_start();
		( new SiteHealth() )->show_overwrite_notice();
		unset( $_GET[ SiteHealth::OVERWRITE ] );
		return (string) ob_get_clean();
	}

	public function test_a_changed_file_has_a_button_to_overwrite_it() {
		$this->with_their_file( 'administrator' );

		$actions = $this->check()['actions'];

		$this->assertStringContainsString( 'action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"', $actions );
		$this->assertStringContainsString( 'value="' . SiteHealth::OVERWRITE . '"', $actions );
		$this->assertStringContainsString( wp_create_nonce( SiteHealth::OVERWRITE ), $actions );
		$this->assertStringContainsString( '<button', $actions );
	}

	public function test_no_button_when_there_is_nothing_to_overwrite() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( '', $this->check()['actions'] );

		( new BonbonJson() )->create();
		$this->assertSame( '', $this->check()['actions'] );
	}

	public function test_no_button_when_the_file_cannot_be_written() {
		$this->with_their_file( 'administrator' );
		$this->assertStringContainsString( 'button below', $this->check()['description'] );
		add_filter( 'file_mod_allowed', '__return_false' );

		$this->assertSame( '', $this->check()['actions'] );
		$this->assertStringNotContainsString( 'button below', $this->check()['description'] );
	}

	public function test_no_button_for_someone_who_cannot_manage_the_site() {
		$this->with_their_file( 'editor' );

		$this->assertSame( '', $this->check()['actions'] );
	}

	public function test_the_button_overwrites_the_file_and_goes_back_to_site_health() {
		$this->with_their_file( 'administrator' );

		$location = $this->press_the_button();

		$this->assertSame( BonbonJson::contents(), file_get_contents( $this->file() ) );
		$this->assertSame( admin_url( 'site-health.php?' . SiteHealth::OVERWRITE . '=done' ), $location );
		$this->assertSame( 'good', $this->check()['status'] );
	}

	public function test_the_button_says_when_the_file_could_not_be_written() {
		$this->with_their_file( 'administrator' );
		add_filter( 'file_mod_allowed', '__return_false' );

		$this->assertStringEndsWith( '=failed', $this->press_the_button() );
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
		$this->with_their_file( 'administrator' );

		$this->expectException( WPDieException::class );
		( new SiteHealth() )->overwrite_bonbon_json();
	}

	public function test_the_button_is_answered_and_its_result_shown() {
		$health = new SiteHealth();
		$health->register();

		$this->assertNotFalse( has_action( 'admin_post_' . SiteHealth::OVERWRITE, array( $health, 'overwrite_bonbon_json' ) ) );
		$this->assertFalse( has_action( 'admin_post_nopriv_' . SiteHealth::OVERWRITE ) );
		$this->assertFalse( has_action( 'admin_notices', array( $health, 'show_overwrite_notice' ) ), 'Not on every screen.' );
		do_action( 'load-site-health.php' );
		$this->assertNotFalse( has_action( 'admin_notices', array( $health, 'show_overwrite_notice' ) ) );
		$this->assertContains( SiteHealth::OVERWRITE, wp_removable_query_args() );
	}

	public function test_the_notice_says_how_it_went() {
		$this->assertStringContainsString( 'notice-success', $this->notice( 'done' ) );
		$this->assertStringContainsString( 'notice-error', $this->notice( 'failed' ) );
		$this->assertSame( '', $this->notice( 'anything else' ) );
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
