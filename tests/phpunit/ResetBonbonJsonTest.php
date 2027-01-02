<?php
/**
 * The Reset button's request, which writes bonbon.json without reloading
 * the Reading screen.
 *
 * @package Praline
 */

use Praline\BonbonJson;
use Praline\ReadingSettings;

class ResetBonbonJsonTest extends WP_Ajax_UnitTestCase {

	const THEIRS = '{"urlSearch":"https://example.net/search"}';

	public function set_up() {
		parent::set_up();
		wp_mkdir_p( dirname( $this->file() ) );
		file_put_contents( $this->file(), self::THEIRS );
	}

	public function tear_down() {
		if ( file_exists( $this->file() ) ) {
			unlink( $this->file() );
		}
		parent::tear_down();
	}

	private function file(): string {
		return ABSPATH . '.well-known/bonbon.json';
	}

	/**
	 * Sends the request, and answers with what comes back.
	 */
	private function reset_as( string $role ): array {
		$this->_setRole( $role );
		$_POST['_ajax_nonce'] = wp_create_nonce( ReadingSettings::RESET );
		try {
			$this->_handleAjax( ReadingSettings::RESET );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}
		return json_decode( $this->_last_response, true );
	}

	public function test_replaces_the_file_with_the_saved_settings() {
		update_option( 'praline_url_mirror_of', 'https://example.net/' );

		$response = $this->reset_as( 'administrator' );

		$this->assertTrue( $response['success'] );
		$this->assertNotEmpty( $response['data']['message'] );
		$this->assertSame( BonbonJson::contents(), file_get_contents( $this->file() ) );
		$this->assertStringContainsString( 'https://example.net/', file_get_contents( $this->file() ) );
		$this->assertTrue( ( new BonbonJson() )->is_managed() );
	}

	public function test_writes_a_file_that_is_missing() {
		unlink( $this->file() );

		$this->assertTrue( $this->reset_as( 'administrator' )['success'] );
		$this->assertFileExists( $this->file() );
	}

	public function test_says_which_file_it_could_not_write() {
		add_filter( 'file_mod_allowed', '__return_false' );

		$response = $this->reset_as( 'administrator' );

		$this->assertFalse( $response['success'] );
		$this->assertStringContainsString( $this->file(), $response['data']['message'] );
		$this->assertSame( self::THEIRS, file_get_contents( $this->file() ) );
	}

	public function test_says_when_the_site_cannot_have_a_file() {
		update_option( 'siteurl', 'http://example.org/somewhere-else' );

		$response = $this->reset_as( 'administrator' );

		$this->assertFalse( $response['success'] );
		$this->assertNotEmpty( $response['data']['message'] );
	}

	public function test_is_only_for_someone_who_manages_the_site() {
		$this->assertFalse( $this->reset_as( 'editor' )['success'] );
		$this->assertSame( self::THEIRS, file_get_contents( $this->file() ) );
		$this->assertFalse( has_action( 'wp_ajax_nopriv_' . ReadingSettings::RESET ) );
	}

	public function test_needs_the_buttons_nonce() {
		$this->_setRole( 'administrator' );

		$this->expectException( WPAjaxDieStopException::class );
		try {
			$this->_handleAjax( ReadingSettings::RESET );
		} finally {
			$this->assertSame( self::THEIRS, file_get_contents( $this->file() ) );
		}
	}
}
