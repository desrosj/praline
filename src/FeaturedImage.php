<?php
/**
 * The featured image, shown under the title.
 *
 * @package Praline
 */

namespace Praline;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Praline\Vendor\MarkdownAlternate\Converter\MarkdownConverter;
use WP_Post;

/**
 * Puts the featured image in the Markdown, between the title and the text.
 * BonBon doesn't draw a picture named in the front matter, but it shows an
 * image alone in its paragraph as a picture, centered, with its alt text
 * as the caption.
 */
class FeaturedImage {

	/**
	 * Before the text (100), after the title (0).
	 */
	const PRIORITY = 10;

	/**
	 * Hooks into Markdown Alternate.
	 */
	public function register(): void {
		add_filter( 'markdown_alternate_content_sections', array( $this, 'add_section' ), 10, 2 );
	}

	/**
	 * Adds the featured image as a section under the title, unless the text
	 * already starts with it.
	 *
	 * @param mixed $sections The body's sections, keyed by name.
	 * @param mixed $post     The post being rendered.
	 * @return mixed The sections, or what was passed when it isn't sections and a post.
	 */
	public function add_section( mixed $sections, mixed $post ): mixed {
		if ( ! is_array( $sections ) || ! $post instanceof WP_Post ) {
			return $sections;
		}

		$url = self::url( $post );
		if ( '' === $url ) {
			return $sections;
		}

		$content = $sections['content']['markdown'] ?? '';
		if ( is_string( $content ) && self::starts_with_image( $content, $url ) ) {
			return $sections;
		}

		$attachment_id = (int) get_post_thumbnail_id( $post );
		$alt           = trim( wp_strip_all_tags( (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) ) );
		$html          = '<p><img src="' . esc_url( $url ) . '" alt="' . esc_attr( $alt ) . '"></p>';
		$markdown      = trim( ( new MarkdownConverter() )->convert( $html ) );
		if ( '' === $markdown ) {
			return $sections;
		}

		$sections['praline_featured_image'] = array(
			'priority' => self::PRIORITY,
			'markdown' => $markdown,
		);
		return $sections;
	}

	/**
	 * The featured image's address, when it's a format a picture of the page
	 * can be shown in: PNG, JPEG, GIF or WebP, never SVG.
	 *
	 * @param WP_Post $post The post.
	 * @return string The address, or '' when there's none that can be shown.
	 */
	public static function url( WP_Post $post ): string {
		$attachment_id = (int) get_post_thumbnail_id( $post );
		if ( ! $attachment_id ) {
			return '';
		}

		$showable = array( 'image/png', 'image/jpeg', 'image/gif', 'image/webp' );
		if ( ! in_array( get_post_mime_type( $attachment_id ), $showable, true ) ) {
			return '';
		}

		$url = wp_get_attachment_url( $attachment_id );
		return is_string( $url ) ? $url : '';
	}

	/**
	 * Whether the Markdown's first block is the image, at any of its sizes,
	 * alone or as a link.
	 *
	 * @param string $markdown The text, as Markdown.
	 * @param string $url      The image's address.
	 */
	private static function starts_with_image( string $markdown, string $url ): bool {
		if ( ! preg_match( '/^\[?!\[(?:[^\]\\\\]|\\\\.)*\]\(<?([^\s)>]+)/', ltrim( $markdown ), $match ) ) {
			return false;
		}
		return self::same_file( $match[1] ) === self::same_file( $url );
	}

	/**
	 * An image's address, the same for each of its sizes: no scheme, query
	 * or fragment, and no -300x200 or -scaled before the extension.
	 *
	 * @param string $url The address.
	 */
	private static function same_file( string $url ): string {
		$url = (string) preg_replace( '/[?#].*$/', '', $url );
		$url = (string) preg_replace( '#^(?:https?:)?//#i', '', $url );
		return (string) preg_replace( '/(?:-\d+x\d+|-scaled)(?=\.\w+$)/i', '', $url );
	}
}
