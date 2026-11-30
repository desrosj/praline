<?php
/**
 * A token that changes whenever the set of published content changes.
 *
 * @package Praline
 */

namespace Praline;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_Post;

/**
 * Markdown Alternate caches each post's Markdown until that post changes. A
 * post's urlPrev and urlNext, and the table of contents, change when another
 * post is published or unpublished, or when a published one's title, date,
 * address, password, place among the pages or noindex setting changes, so
 * caches built from them key on this. An edit to anything else, such as the
 * text, changes only that post's Markdown, which Markdown Alternate rebuilds
 * by itself from the post's modified time.
 */
class SiteVersion {

	const OPTION = 'praline_site_version';

	/**
	 * The fields of a published post that the outline or the arrows use.
	 */
	const OUTLINE_FIELDS = array( 'post_title', 'post_date', 'post_name', 'post_password', 'post_parent', 'menu_order' );

	/**
	 * Yoast SEO's per-post noindex setting, which decides whether a post is
	 * listed (see NoindexPolicy).
	 */
	const NOINDEX_META = '_yoast_wpseo_meta-robots-noindex';

	/**
	 * Watches for changes to what the outline and the arrows are built from.
	 */
	public function register(): void {
		add_action( 'transition_post_status', array( $this, 'maybe_bump' ), 10, 3 );
		add_action( 'post_updated', array( $this, 'maybe_bump_on_edit' ), 10, 3 );

		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( $this, 'maybe_bump_on_meta' ), 10, 3 );
		}

		// Settings the outline and the Markdown addresses are built from.
		foreach ( array( 'show_on_front', 'page_on_front', 'page_for_posts', 'blogname', 'permalink_structure' ) as $option ) {
			add_action( "update_option_{$option}", array( self::class, 'bump' ) );
		}
	}

	/**
	 * Changes the token.
	 */
	public static function bump(): void {
		update_option( self::OPTION, uniqid( '', true ), false );
	}

	/**
	 * The current token.
	 */
	public static function get(): string {
		return (string) get_option( self::OPTION, '' );
	}

	/**
	 * Changes the token when a post or page is published or unpublished.
	 *
	 * @param string  $new_status The post's new status.
	 * @param string  $old_status The post's old status.
	 * @param WP_Post $post       The post.
	 */
	public function maybe_bump( $new_status, $old_status, $post ): void {
		// Saving a published post again is an edit; maybe_bump_on_edit() decides.
		if ( $new_status === $old_status ) {
			return;
		}
		if ( 'publish' !== $new_status && 'publish' !== $old_status ) {
			return;
		}
		if ( ! self::is_listed_type( $post ) ) {
			return;
		}
		self::bump();
	}

	/**
	 * Changes the token when a published post or page is edited in a way the
	 * outline or the arrows show.
	 *
	 * @param int     $post_id     The post's ID.
	 * @param WP_Post $post_after  The post as saved.
	 * @param WP_Post $post_before The post before.
	 */
	public function maybe_bump_on_edit( $post_id, $post_after, $post_before ): void {
		if ( ! self::is_listed_type( $post_after ) || ! $post_before instanceof WP_Post ) {
			return;
		}
		if ( 'publish' !== $post_after->post_status || 'publish' !== $post_before->post_status ) {
			// Publishing or unpublishing: maybe_bump() sees it.
			return;
		}
		foreach ( self::OUTLINE_FIELDS as $field ) {
			if ( (string) $post_after->$field !== (string) $post_before->$field ) {
				self::bump();
				return;
			}
		}
	}

	/**
	 * Changes the token when a published post's noindex setting changes.
	 *
	 * @param mixed  $meta_ids  The meta row's ID, or IDs when deleting.
	 * @param int    $object_id The post's ID.
	 * @param string $meta_key  The meta key.
	 */
	public function maybe_bump_on_meta( $meta_ids, $object_id, $meta_key ): void {
		if ( self::NOINDEX_META !== $meta_key ) {
			return;
		}
		$post = get_post( (int) $object_id );
		if ( self::is_listed_type( $post ) && 'publish' === $post->post_status ) {
			self::bump();
		}
	}

	/**
	 * Whether this is a post or a page, the types the outline and arrows list.
	 *
	 * @param mixed $post The post.
	 * @phpstan-assert-if-true WP_Post $post
	 */
	private static function is_listed_type( mixed $post ): bool {
		return $post instanceof WP_Post && in_array( $post->post_type, array( 'post', 'page' ), true );
	}
}
