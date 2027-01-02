<?php
/**
 * The real /.well-known/bonbon.json: written once, kept current while it's
 * as Praline left it, and never touched once someone else has changed it.
 *
 * @package Praline
 */

use Praline\BonbonJson;
use Praline\Router;

class BonbonJsonTest extends WP_UnitTestCase {

	/**
	 * A folder standing in for the site's root.
	 *
	 * @var string
	 */
	private string $root;

	/**
	 * What make_read_only() took the permission to write from.
	 *
	 * @var string[]
	 */
	private array $read_only = array();

	public function set_up() {
		parent::set_up();
		$this->root = trailingslashit( get_temp_dir() ) . uniqid( 'praline-root-' ) . '/';
		mkdir( $this->root );
	}

	public function tear_down() {
		foreach ( $this->read_only as $path ) {
			chmod( $path, 0755 );
		}
		$well_known = $this->root . '.well-known';
		if ( is_dir( $well_known ) ) {
			array_map( 'unlink', glob( $well_known . '/*' ) );
			rmdir( $well_known );
		} elseif ( is_file( $well_known ) ) {
			unlink( $well_known );
		}
		rmdir( $this->root );
		parent::tear_down();
	}

	private function file(): string {
		return $this->root . '.well-known/bonbon.json';
	}

	/**
	 * Puts someone else's file in place.
	 */
	private function upload( string $contents ): void {
		if ( ! is_dir( dirname( $this->file() ) ) ) {
			mkdir( dirname( $this->file() ) );
		}
		file_put_contents( $this->file(), $contents );
	}

	private function settings_in_file(): array {
		return json_decode( file_get_contents( $this->file() ), true );
	}

	public function test_names_the_search() {
		$this->assertSame( array( 'urlSearch' => home_url( Router::SEARCH_PATH ) ), json_decode( BonbonJson::contents(), true ) );
	}

	/**
	 * @dataProvider data_filters
	 */
	public function test_a_filter_adds_a_setting( string $filter, string $name ) {
		add_filter( $filter, static fn() => 'wss://example.org/there' );

		$this->assertSame( 'wss://example.org/there', BonbonJson::settings()[ $name ] );
	}

	/**
	 * @dataProvider data_filters
	 */
	public function test_a_filter_that_answers_no_address_adds_nothing( string $filter, string $name ) {
		foreach ( array( '', null, false, array( 'x' ) ) as $nothing ) {
			remove_all_filters( $filter );
			add_filter( $filter, static fn() => $nothing );

			$this->assertArrayNotHasKey( $name, BonbonJson::settings() );
		}
	}

	public function data_filters(): array {
		return array(
			'update socket' => array( 'praline_url_update_socket', 'urlUpdateSocket' ),
			'mirror of'     => array( 'praline_url_mirror_of', 'urlMirrorOf' ),
			'search'        => array( 'praline_url_search', 'urlSearch' ),
		);
	}

	public function test_create_writes_the_file_and_stores_its_hash() {
		( new BonbonJson( $this->root ) )->create();

		$this->assertSame( BonbonJson::contents(), file_get_contents( $this->file() ) );
		$this->assertSame( BonbonJson::hash( BonbonJson::contents() ), get_option( BonbonJson::HASH_OPTION ) );
	}

	public function test_create_works_in_a_well_known_folder_that_is_already_there() {
		mkdir( $this->root . '.well-known' );
		file_put_contents( $this->root . '.well-known/security.txt', 'kept' );

		( new BonbonJson( $this->root ) )->create();

		$this->assertFileExists( $this->file() );
		$this->assertSame( 'kept', file_get_contents( $this->root . '.well-known/security.txt' ) );
	}

	public function test_create_leaves_a_file_that_is_already_there_and_stores_the_expected_hash() {
		$this->upload( '{"urlSearch":"https://example.net/search"}' );

		$file = new BonbonJson( $this->root );
		$file->create();

		$this->assertSame( '{"urlSearch":"https://example.net/search"}', file_get_contents( $this->file() ) );
		$this->assertSame( BonbonJson::hash( BonbonJson::contents() ), get_option( BonbonJson::HASH_OPTION ) );
		$this->assertFalse( $file->is_managed() );
	}

	public function test_create_again_updates_a_file_praline_wrote() {
		$file = new BonbonJson( $this->root );
		$file->create();
		update_option( 'home', 'http://moved.example.org' );

		$file->create();

		$this->assertSame( 'http://moved.example.org' . Router::SEARCH_PATH, $this->settings_in_file()['urlSearch'] );
		$this->assertTrue( $file->is_managed() );
	}

	public function test_create_writes_nothing_when_file_changes_are_not_allowed() {
		add_filter( 'file_mod_allowed', '__return_false' );

		( new BonbonJson( $this->root ) )->create();

		$this->assertFileDoesNotExist( $this->file() );
	}

	public function test_create_survives_a_folder_it_cannot_make() {
		// A file where the folder would go: no one, root included, can make it.
		file_put_contents( $this->root . '.well-known', '' );

		( new BonbonJson( $this->root ) )->create();

		$this->assertFileDoesNotExist( $this->file() );
		$this->assertSame( BonbonJson::hash( BonbonJson::contents() ), get_option( BonbonJson::HASH_OPTION ) );
	}

	public function test_sync_updates_the_file_when_the_sites_address_changes() {
		$file = new BonbonJson( $this->root );
		$file->create();
		update_option( 'home', 'http://moved.example.org' );

		$file->sync();

		$this->assertSame( 'http://moved.example.org' . Router::SEARCH_PATH, $this->settings_in_file()['urlSearch'] );
		$this->assertTrue( $file->is_managed() );
	}

	public function test_sync_updates_the_file_when_a_filter_adds_a_setting() {
		$file = new BonbonJson( $this->root );
		$file->create();
		add_filter( 'praline_url_mirror_of', static fn() => 'https://example.net/' );

		$file->sync();

		$this->assertSame( 'https://example.net/', $this->settings_in_file()['urlMirrorOf'] );
	}

	public function test_sync_leaves_a_file_someone_changed() {
		$file = new BonbonJson( $this->root );
		$file->create();
		$this->upload( '{"urlSearch":"https://example.net/search"}' );
		update_option( 'home', 'http://moved.example.org' );

		$file->sync();

		$this->assertSame( '{"urlSearch":"https://example.net/search"}', file_get_contents( $this->file() ) );
		$this->assertFalse( $file->is_managed() );
	}

	public function test_sync_does_not_bring_back_a_file_someone_deleted() {
		$file = new BonbonJson( $this->root );
		$file->create();
		unlink( $this->file() );

		$file->sync();

		$this->assertFileDoesNotExist( $this->file() );
	}

	public function test_a_file_with_the_expected_settings_is_managed_however_it_is_laid_out() {
		add_filter( 'praline_url_mirror_of', static fn() => 'https://example.net/' );
		$this->upload( '{"urlMirrorOf":"https:\/\/example.net\/","urlSearch":"' . home_url( Router::SEARCH_PATH ) . '"}' );
		$file = new BonbonJson( $this->root );

		$file->create();
		$this->assertTrue( $file->is_managed() );

		remove_all_filters( 'praline_url_mirror_of' );
		$file->sync();
		$this->assertArrayNotHasKey( 'urlMirrorOf', $this->settings_in_file() );
	}

	public function test_a_changed_file_is_managed_again_once_it_has_the_expected_settings() {
		$this->upload( 'not json' );
		$file = new BonbonJson( $this->root );
		$file->create();
		add_filter( 'praline_url_mirror_of', static fn() => 'https://example.net/' );
		$this->assertFalse( $file->is_managed() );

		$this->upload( BonbonJson::contents() );
		$file->sync();
		remove_all_filters( 'praline_url_mirror_of' );

		$this->assertTrue( $file->is_managed(), 'sync() remembers the file as its own.' );
	}

	public function test_differs_when_the_file_does_not_have_the_settings() {
		$file = new BonbonJson( $this->root );
		$this->assertFalse( $file->differs(), 'There is no file.' );

		$file->create();
		$this->assertFalse( $file->differs(), 'Just written.' );

		$this->upload( '{}' );
		$this->assertTrue( $file->differs(), 'Changed by someone else.' );
	}

	public function test_differs_when_praline_could_not_update_its_own_file() {
		$file = new BonbonJson( $this->root );
		$file->create();
		add_filter( 'file_mod_allowed', '__return_false' );
		update_option( 'home', 'http://moved.example.org' );

		$file->sync();

		$this->assertTrue( $file->differs() );
	}

	public function test_an_empty_file_is_not_managed() {
		$this->upload( '' );

		$this->assertFalse( ( new BonbonJson( $this->root ) )->is_managed() );
	}

	public function test_reset_replaces_a_file_someone_changed_and_manages_it() {
		$this->upload( '{"urlSearch":"https://example.net/search"}' );
		$file = new BonbonJson( $this->root );
		$file->create();

		$this->assertTrue( $file->reset() );

		$this->assertSame( BonbonJson::contents(), file_get_contents( $this->file() ) );
		update_option( 'home', 'http://moved.example.org' );
		$this->assertTrue( $file->is_managed(), 'The stored hash is the new file\'s.' );
	}

	public function test_reset_says_when_it_could_not() {
		$this->upload( 'theirs' );
		add_filter( 'file_mod_allowed', '__return_false' );

		$this->assertFalse( ( new BonbonJson( $this->root ) )->reset() );
		$this->assertSame( 'theirs', file_get_contents( $this->file() ) );
	}

	public function test_the_folder_is_writable_when_praline_can_make_it() {
		$file = new BonbonJson( $this->root );
		$this->assertNull( $file->unwritable_folder(), 'No folder yet.' );
		$this->assertDirectoryDoesNotExist( dirname( $this->file() ), 'Asking makes nothing.' );

		$file->create();
		$this->assertNull( $file->unwritable_folder(), 'The folder.' );
	}

	public function test_a_read_only_file_is_not_replaced() {
		$this->upload( 'theirs' );
		$this->make_read_only( $this->file() );
		$file = new BonbonJson( $this->root );

		$this->assertFalse( $file->reset() );
		$this->assertSame( 'theirs', file_get_contents( $this->file() ) );
		$this->assertNull( $file->unwritable_folder(), 'The folder is another matter.' );
	}

	public function test_a_writable_file_in_a_read_only_folder_is_still_updated() {
		$this->upload( 'theirs' );
		$this->make_read_only( dirname( $this->file() ) );
		$file = new BonbonJson( $this->root );

		$this->assertSame( dirname( $this->file() ), $file->unwritable_folder() );
		$this->assertTrue( $file->reset() );
		$this->assertSame( BonbonJson::contents(), file_get_contents( $this->file() ) );
	}

	public function test_no_file_is_written_in_a_read_only_folder() {
		mkdir( dirname( $this->file() ) );
		$this->make_read_only( dirname( $this->file() ) );

		$this->assertFalse( ( new BonbonJson( $this->root ) )->reset() );
	}

	public function test_the_sites_folder_is_named_when_well_known_cannot_be_made() {
		$this->make_read_only( $this->root );

		$this->assertSame( untrailingslashit( $this->root ), ( new BonbonJson( $this->root ) )->unwritable_folder() );
	}

	public function test_a_file_in_the_folders_place_is_named() {
		file_put_contents( dirname( $this->file() ), '' );

		$this->assertSame( dirname( $this->file() ), ( new BonbonJson( $this->root ) )->unwritable_folder() );
	}

	/**
	 * Takes away the permission to write, until the test is over.
	 */
	private function make_read_only( string $path ): void {
		$this->read_only[] = $path;
		chmod( $path, is_dir( $path ) ? 0555 : 0444 );
		clearstatcache();
		if ( is_writable( $path ) ) {
			$this->markTestSkipped( 'Permissions don\'t stop this user (root).' );
		}
	}

	public function test_remove_deletes_the_file_praline_wrote() {
		$file = new BonbonJson( $this->root );
		$file->create();

		$file->remove();

		$this->assertFileDoesNotExist( $this->file() );
	}

	public function test_remove_leaves_a_file_someone_changed() {
		$file = new BonbonJson( $this->root );
		$file->create();
		$this->upload( '{}' );

		$file->remove();

		$this->assertFileExists( $this->file() );
	}

	public function test_the_file_is_in_the_sites_root() {
		$this->assertSame( ABSPATH . '.well-known/bonbon.json', ( new BonbonJson() )->path() );
	}

	public function test_the_file_is_above_wordpress_in_its_own_folder() {
		update_option( 'siteurl', 'https://example.org/' . basename( ABSPATH ) );
		update_option( 'home', 'http://example.org' );

		$this->assertSame( dirname( ABSPATH ) . '/.well-known/bonbon.json', ( new BonbonJson() )->path() );
	}

	public function test_there_is_no_file_when_the_sites_root_cannot_be_told() {
		update_option( 'siteurl', 'http://example.org/somewhere-else' );
		update_option( 'home', 'http://example.org' );
		$file = new BonbonJson();

		$this->assertNull( $file->path() );
		$file->create();
		$file->sync();
		$file->remove();
		$this->assertFalse( $file->is_managed() );
	}

	public function test_is_kept_current_in_the_admin() {
		$file = new BonbonJson( $this->root );
		$file->register();

		$this->assertNotFalse( has_action( 'admin_init', array( $file, 'sync' ) ) );
	}
}
