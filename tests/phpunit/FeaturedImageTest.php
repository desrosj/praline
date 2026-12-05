<?php
/**
 * The featured image, under the title in the Markdown.
 *
 * @package Praline
 */

use Praline\Vendor\MarkdownAlternate\Output\ContentRenderer;

class FeaturedImageTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		// Markdown Alternate needs pretty permalinks.
		$this->set_permalink_structure( '/%year%/%monthnum%/%day%/%postname%/' );
	}

	public function tear_down() {
		$this->remove_added_uploads();
		parent::tear_down();
	}

	/**
	 * The Markdown after the front matter.
	 */
	private function body( WP_Post $post ): string {
		$markdown = ( new ContentRenderer() )->render( $post );
		return ltrim( substr( $markdown, strpos( $markdown, "\n---", 4 ) + 4 ) );
	}

	/**
	 * A post with canola.jpg as its featured image.
	 *
	 * @param array  $args The post's fields.
	 * @param string $alt  The image's alt text.
	 * @return array{0: WP_Post, 1: int} The post and the image's ID.
	 */
	private function post_with_image( array $args = array(), string $alt = '' ): array {
		$post          = self::factory()->post->create_and_get(
			$args + array(
				'post_title'   => 'Canola',
				'post_content' => 'A field of it.',
			)
		);
		$attachment_id = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg', $post->ID );
		if ( '' !== $alt ) {
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', $alt );
		}
		set_post_thumbnail( $post, $attachment_id );
		return array( $post, $attachment_id );
	}

	public function test_the_image_is_between_the_title_and_the_text() {
		list( $post, $attachment_id ) = $this->post_with_image( array(), 'Yellow flowers' );

		$this->assertSame(
			"# Canola\n\n![Yellow flowers](" . wp_get_attachment_url( $attachment_id ) . ")\n\nA field of it.",
			trim( $this->body( $post ) )
		);
	}

	public function test_an_image_with_no_alt_text_has_none() {
		list( $post, $attachment_id ) = $this->post_with_image();

		$this->assertStringContainsString( "# Canola\n\n![](" . wp_get_attachment_url( $attachment_id ) . ")\n\n", $this->body( $post ) );
	}

	public function test_markdown_in_the_alt_text_is_escaped() {
		list( $post ) = $this->post_with_image( array(), 'A [field] *in bloom*' );

		// As character references, which a Markdown reader shows as the characters.
		$this->assertStringContainsString( '![A &#91;field&#93; &#42;in bloom&#42;](', $this->body( $post ) );
	}

	public function test_a_page_shows_its_image_too() {
		list( $page, $attachment_id ) = $this->post_with_image( array( 'post_type' => 'page' ) );

		$this->assertStringContainsString( "# Canola\n\n![](" . wp_get_attachment_url( $attachment_id ) . ')', $this->body( $page ) );
	}

	public function test_no_image_without_a_featured_image() {
		$post = self::factory()->post->create_and_get(
			array(
				'post_title'   => 'Canola',
				'post_content' => 'A field of it.',
			)
		);

		$this->assertSame( "# Canola\n\nA field of it.", trim( $this->body( $post ) ) );
	}

	public function test_no_image_when_the_featured_image_is_svg() {
		$post          = self::factory()->post->create_and_get( array( 'post_title' => 'Logo' ) );
		$attachment_id = self::factory()->attachment->create_object(
			array(
				'file'           => 'logo.svg',
				'post_parent'    => $post->ID,
				'post_mime_type' => 'image/svg+xml',
			)
		);
		update_post_meta( $post->ID, '_thumbnail_id', $attachment_id );

		$this->assertStringNotContainsString( '![', $this->body( $post ) );
	}

	public function test_not_twice_when_the_text_starts_with_the_image() {
		list( $post, $attachment_id ) = $this->post_with_image();
		$url                          = wp_get_attachment_url( $attachment_id );
		wp_update_post(
			array(
				'ID'           => $post->ID,
				'post_content' => '<figure class="wp-block-image"><img src="' . $url . '" alt=""></figure><p>A field of it.</p>',
			)
		);

		$this->assertSame( 1, substr_count( $this->body( get_post( $post->ID ) ), '![' ) );
	}

	public function test_not_twice_when_the_text_starts_with_a_smaller_size_of_it() {
		list( $post, $attachment_id ) = $this->post_with_image();
		$small                        = (string) preg_replace( '/(\.\w+)$/', '-300x200$1', wp_get_attachment_url( $attachment_id ) );
		wp_update_post(
			array(
				'ID'           => $post->ID,
				'post_content' => '<p><a href="' . wp_get_attachment_url( $attachment_id ) . '"><img src="' . $small . '" alt=""></a></p><p>A field of it.</p>',
			)
		);

		$this->assertSame( 1, substr_count( $this->body( get_post( $post->ID ) ), '![' ) );
	}

	public function test_shown_when_the_same_image_is_further_down() {
		list( $post, $attachment_id ) = $this->post_with_image();
		wp_update_post(
			array(
				'ID'           => $post->ID,
				'post_content' => '<p>A field of it.</p><p><img src="' . wp_get_attachment_url( $attachment_id ) . '" alt=""></p>',
			)
		);

		$this->assertSame( 2, substr_count( $this->body( get_post( $post->ID ) ), '![' ) );
	}

	public function test_a_different_image_at_the_top_does_not_count() {
		list( $post, $attachment_id ) = $this->post_with_image();
		wp_update_post(
			array(
				'ID'           => $post->ID,
				'post_content' => '<p><img src="https://example.org/other.jpg" alt=""></p><p>A field of it.</p>',
			)
		);

		$this->assertStringStartsWith( "# Canola\n\n![](" . wp_get_attachment_url( $attachment_id ) . ')', $this->body( get_post( $post->ID ) ) );
	}
}
