<?php
/**
 * What an update does once, for sites where the plugin is already active:
 * updating a plugin doesn't run its activation hook.
 *
 * @package Praline
 */

use Praline\BonbonJson;
use Praline\Plugin;
use Praline\Upgrade;

class UpgradeTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( Upgrade::OPTION );
		$this->assertFileDoesNotExist( $this->file() );
	}

	public function tear_down() {
		if ( file_exists( $this->file() ) ) {
			unlink( $this->file() );
		}
		parent::tear_down();
	}

	private function file(): string {
		return ( new BonbonJson() )->path();
	}

	public function test_the_first_run_writes_bonbon_json() {
		( new Upgrade() )->maybe_run();

		$this->assertSame( BonbonJson::contents(), file_get_contents( $this->file() ) );
		$this->assertSame( BonbonJson::hash( BonbonJson::contents() ), get_option( BonbonJson::HASH_OPTION ) );
	}

	public function test_a_file_that_is_already_there_is_skipped_and_the_expected_hash_stored() {
		wp_mkdir_p( dirname( $this->file() ) );
		file_put_contents( $this->file(), '{"urlSearch":"https://example.net/search"}' );

		( new Upgrade() )->maybe_run();

		$this->assertSame( '{"urlSearch":"https://example.net/search"}', file_get_contents( $this->file() ) );
		$this->assertSame( BonbonJson::hash( BonbonJson::contents() ), get_option( BonbonJson::HASH_OPTION ) );
		$this->assertFalse( ( new BonbonJson() )->is_managed() );
	}

	public function test_runs_only_once() {
		( new Upgrade() )->maybe_run();
		unlink( $this->file() );

		( new Upgrade() )->maybe_run();

		$this->assertFileDoesNotExist( $this->file() );
	}

	public function test_does_not_run_after_activation() {
		Plugin::activate();
		unlink( $this->file() );

		( new Upgrade() )->maybe_run();

		$this->assertFileDoesNotExist( $this->file() );
	}

	public function test_runs_in_the_admin_before_bonbon_json_is_synced() {
		$upgrade = new Upgrade();
		$upgrade->register();
		$file = new BonbonJson();
		$file->register();

		$this->assertLessThan(
			has_action( 'admin_init', array( $file, 'sync' ) ),
			has_action( 'admin_init', array( $upgrade, 'maybe_run' ) )
		);
	}
}
