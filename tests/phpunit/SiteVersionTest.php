<?php
/**
 * The site version: changed by what the outline and the arrows show, and
 * left alone by edits that change only one post's own Markdown.
 *
 * @package Praline
 */

use Praline\SiteVersion;

class SiteVersionTest extends WP_UnitTestCase {

	/**
	 * Whether running the callback changes the site version.
	 */
	private function changes_the_version( callable $change ): bool {
		$before = SiteVersion::get();
		$change();
		return SiteVersion::get() !== $before;
	}

	public function test_publishing_a_post_changes_it() {
		$this->assertTrue(
			$this->changes_the_version(
				function () {
					self::factory()->post->create();
				}
			)
		);
	}

	public function test_unpublishing_a_post_changes_it() {
		$post = self::factory()->post->create();

		$this->assertTrue(
			$this->changes_the_version(
				function () use ( $post ) {
					wp_update_post(
						array(
							'ID'          => $post,
							'post_status' => 'draft',
						)
					);
				}
			)
		);
	}

	public function test_trashing_a_page_changes_it() {
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );

		$this->assertTrue(
			$this->changes_the_version(
				function () use ( $page ) {
					wp_trash_post( $page );
				}
			)
		);
	}

	public function test_editing_a_published_posts_text_leaves_it() {
		$post = self::factory()->post->create();

		$this->assertFalse(
			$this->changes_the_version(
				function () use ( $post ) {
					wp_update_post(
						array(
							'ID'           => $post,
							'post_content' => 'New words.',
							'post_excerpt' => 'A new excerpt.',
						)
					);
				}
			)
		);
	}

	/**
	 * Each field the outline or the arrows use, with a new value for it.
	 */
	public function data_outline_fields(): array {
		return array(
			'title'    => array( 'post_title', 'A new title' ),
			'date'     => array( 'post_date', '2020-01-02 03:04:05' ),
			'address'  => array( 'post_name', 'a-new-slug' ),
			'password' => array( 'post_password', 'secret' ),
			'order'    => array( 'menu_order', 7 ),
		);
	}

	/**
	 * @dataProvider data_outline_fields
	 */
	public function test_editing_what_the_outline_shows_changes_it( string $field, mixed $value ) {
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );

		$this->assertTrue(
			$this->changes_the_version(
				function () use ( $page, $field, $value ) {
					wp_update_post(
						array(
							'ID'   => $page,
							$field => $value,
						)
					);
				}
			)
		);
	}

	public function test_moving_a_page_under_another_changes_it() {
		$parent = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$page   = self::factory()->post->create( array( 'post_type' => 'page' ) );

		$this->assertTrue(
			$this->changes_the_version(
				function () use ( $page, $parent ) {
					wp_update_post(
						array(
							'ID'          => $page,
							'post_parent' => $parent,
						)
					);
				}
			)
		);
	}

	public function test_editing_a_draft_leaves_it() {
		$draft = self::factory()->post->create( array( 'post_status' => 'draft' ) );

		$this->assertFalse(
			$this->changes_the_version(
				function () use ( $draft ) {
					wp_update_post(
						array(
							'ID'         => $draft,
							'post_title' => 'A new title',
						)
					);
				}
			)
		);
	}

	public function test_another_post_type_leaves_it() {
		register_post_type( 'praline_other', array( 'public' => true ) );

		$this->assertFalse(
			$this->changes_the_version(
				function () {
					self::factory()->post->create( array( 'post_type' => 'praline_other' ) );
				}
			)
		);

		_unregister_post_type( 'praline_other' );
	}

	public function test_changing_a_published_posts_noindex_setting_changes_it() {
		$post = self::factory()->post->create();

		$this->assertTrue(
			$this->changes_the_version(
				function () use ( $post ) {
					update_post_meta( $post, SiteVersion::NOINDEX_META, '1' );
				}
			),
			'Set.'
		);
		$this->assertTrue(
			$this->changes_the_version(
				function () use ( $post ) {
					delete_post_meta( $post, SiteVersion::NOINDEX_META );
				}
			),
			'Removed.'
		);
	}

	public function test_other_post_meta_leaves_it() {
		$post = self::factory()->post->create();

		$this->assertFalse(
			$this->changes_the_version(
				function () use ( $post ) {
					update_post_meta( $post, 'something_else', '1' );
				}
			)
		);
	}

	public function test_choosing_a_posts_page_changes_it() {
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );

		$this->assertTrue(
			$this->changes_the_version(
				function () use ( $page ) {
					update_option( 'page_for_posts', $page );
				}
			)
		);
	}
}
