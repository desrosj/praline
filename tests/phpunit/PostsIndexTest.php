<?php
/**
 * The list of posts WordPress shows on the front page or the posts page,
 * as Markdown: the same posts, in the same order, a page at a time, shown
 * whole or as excerpts the way the theme shows them (issue #27).
 *
 * @package Praline
 */

use Praline\PostsIndex;
use Praline\Servable;

class PostsIndexTest extends WP_UnitTestCase {

	/**
	 * The posts, oldest first.
	 *
	 * @var int[]
	 */
	private array $posts = array();

	public function set_up() {
		parent::set_up();
		$this->set_permalink_structure( '/%year%/%monthnum%/%day%/%postname%/' );
		update_option( 'show_on_front', 'posts' );
		update_option( 'posts_per_page', 2 );
		update_option( 'rss_use_excerpt', 0 );

		foreach ( array( 'one', 'two', 'three' ) as $i => $name ) {
			$this->posts[] = self::factory()->post->create(
				array(
					'post_title'   => ucfirst( $name ) . ' rhubarb',
					'post_name'    => $name . '-rhubarb',
					'post_excerpt' => '',
					'post_content' => '<p>The whole ' . $name . ' text, word for word for word for word.</p>',
					'post_date'    => '2026-11-0' . ( $i + 1 ) . ' 09:00:00',
				)
			);
		}
		$_SERVER['HTTP_ACCEPT'] = 'text/markdown, text/x-opml';
	}

	public function tear_down() {
		unset( $_SERVER['HTTP_ACCEPT'] );
		parent::tear_down();
	}

	private function markdown_at( string $url ): string {
		$this->go_to( $url );
		$this->assertFalse( is_404(), $url . ' is a 404' );
		$this->assertTrue( is_home(), $url . ' is not the posts index' );
		$this->assertEmpty( get_query_var( 'markdown_request' ) );
		return ( new PostsIndex() )->get_markdown();
	}

	private function redirect_from( string $url ): ?string {
		$this->go_to( $url );
		return ( new PostsIndex() )->get_redirect_url();
	}

	/**
	 * The Markdown addresses the page's head links to, for a browser.
	 *
	 * @param string $url The page's HTML address.
	 * @return string[]
	 */
	private function alternate_links_on( string $url ): array {
		$_SERVER['HTTP_ACCEPT'] = 'text/html';
		$this->go_to( $url );
		$head = get_echo( 'wp_head' );
		preg_match_all( '#<link rel="alternate" type="text/markdown" href="([^"]*)" />#', $head, $matches );
		return $matches[1];
	}

	private function make_posts_page(): int {
		$front = self::factory()->post->create(
			array(
				'post_type' => 'page',
				'post_name' => 'home',
			)
		);
		$blog  = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_name'  => 'blog',
				'post_title' => 'The blog',
			)
		);
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $front );
		update_option( 'page_for_posts', $blog );
		return $blog;
	}

	private function use_block_template( string $content ): void {
		register_theme_directory( DIR_TESTDATA . '/themedir1' );
		search_theme_directories( true );
		switch_theme( 'block-theme' );
		$template = self::factory()->post->create(
			array(
				'post_type'    => 'wp_template',
				'post_name'    => 'home',
				'post_status'  => 'publish',
				'post_content' => $content,
			)
		);
		wp_set_post_terms( $template, 'block-theme', 'wp_theme' );
	}

	/*
	 * Where BonBon is sent.
	 */

	public function test_the_latest_posts_front_page_is_sent_to_index_md() {
		$this->assertSame( home_url( '/index.md' ), $this->redirect_from( home_url( '/' ) ) );
	}

	public function test_its_second_page_is_sent_to_page_2_md() {
		$this->assertSame( home_url( '/page/2.md' ), $this->redirect_from( home_url( '/page/2/' ) ) );
	}

	public function test_the_posts_page_is_sent_to_its_md() {
		$this->make_posts_page();

		$this->assertSame( home_url( '/blog.md' ), $this->redirect_from( home_url( '/blog/' ) ) );
		$this->assertSame( home_url( '/blog/page/2.md' ), $this->redirect_from( home_url( '/blog/page/2/' ) ) );
	}

	public function test_a_static_front_page_is_left_to_the_markdown_router() {
		$this->make_posts_page();

		$this->assertNull( $this->redirect_from( home_url( '/' ) ) );
	}

	public function test_not_without_text_markdown_in_accept() {
		$_SERVER['HTTP_ACCEPT'] = 'text/html';

		$this->assertNull( $this->redirect_from( home_url( '/' ) ) );
	}

	public function test_other_lists_of_posts_are_not() {
		$this->assertNull( $this->redirect_from( get_month_link( 2026, 11 ) ) );
		$this->assertNull( $this->redirect_from( home_url( '/?s=rhubarb' ) ) );
	}

	/*
	 * What the HTML links to, for when a cache answers BonBon with it (issue #45).
	 */

	public function test_the_latest_posts_front_page_links_to_index_md() {
		$this->assertSame( array( home_url( '/index.md' ) ), $this->alternate_links_on( home_url( '/' ) ) );
	}

	public function test_its_second_page_links_to_page_2_md() {
		$this->assertSame( array( home_url( '/page/2.md' ) ), $this->alternate_links_on( home_url( '/page/2/' ) ) );
	}

	public function test_the_posts_page_links_to_its_md() {
		$this->make_posts_page();

		$this->assertSame( array( home_url( '/blog.md' ) ), $this->alternate_links_on( home_url( '/blog/' ) ) );
		$this->assertSame( array( home_url( '/blog/page/2.md' ) ), $this->alternate_links_on( home_url( '/blog/page/2/' ) ) );
	}

	public function test_a_static_front_page_has_only_its_own_link() {
		$this->make_posts_page();

		$this->assertSame( array( home_url( '/index.md' ) ), $this->alternate_links_on( home_url( '/' ) ) );
	}

	public function test_a_password_protected_posts_page_has_no_link() {
		wp_update_post(
			array(
				'ID'            => $this->make_posts_page(),
				'post_password' => 'secret',
			)
		);

		$this->assertSame( array(), $this->alternate_links_on( home_url( '/blog/' ) ) );
	}

	public function test_a_page_past_the_last_has_no_link() {
		$this->assertSame( array(), $this->alternate_links_on( home_url( '/page/9/' ) ) );
	}

	public function test_other_lists_of_posts_have_no_link() {
		$this->assertSame( array(), $this->alternate_links_on( get_month_link( 2026, 11 ) ) );
		$this->assertSame( array(), $this->alternate_links_on( home_url( '/?s=rhubarb' ) ) );
	}

	/*
	 * What the .md addresses answer.
	 */

	public function test_index_md_lists_the_posts_the_front_page_shows() {
		$markdown = $this->markdown_at( home_url( '/index.md' ) );

		$three = strpos( $markdown, '## [Three rhubarb](' . Servable::markdown_url( get_post( $this->posts[2] ) ) . ')' );
		$two   = strpos( $markdown, '## [Two rhubarb](' . Servable::markdown_url( get_post( $this->posts[1] ) ) . ')' );
		$this->assertNotFalse( $three, $markdown );
		$this->assertNotFalse( $two, $markdown );
		$this->assertLessThan( $two, $three, 'Newest first, as the front page shows them.' );
		$this->assertStringNotContainsString( 'One rhubarb', $markdown, 'Only posts_per_page of them.' );
	}

	public function test_each_post_shows_its_date_in_italics() {
		update_option( 'date_format', 'F j, Y' );
		$markdown = $this->markdown_at( home_url( '/index.md' ) );

		$this->assertStringContainsString( ")\n\n*Published on: November 3, 2026*\n", $markdown );
	}

	public function test_markdown_in_the_date_format_is_escaped() {
		update_option( 'date_format', '*j*_Y' );
		$markdown = $this->markdown_at( home_url( '/index.md' ) );

		$this->assertStringContainsString( '*Published on: \\*3\\*\\_2026*', $markdown );
	}

	public function test_page_2_md_lists_the_next_page() {
		$markdown = $this->markdown_at( home_url( '/page/2.md' ) );

		$this->assertStringContainsString( 'One rhubarb', $markdown );
		$this->assertStringNotContainsString( 'Three rhubarb', $markdown );
	}

	public function test_a_page_past_the_last_is_a_404() {
		$this->go_to( home_url( '/page/9.md' ) );

		$this->assertTrue( is_404() );
	}

	public function test_the_posts_page_md_lists_the_posts() {
		$this->make_posts_page();

		$markdown = $this->markdown_at( home_url( '/blog.md' ) );

		$this->assertStringContainsString( "\n# The blog\n", $markdown );
		$this->assertStringContainsString( 'Three rhubarb', $markdown );
		$this->assertStringContainsString( 'One rhubarb', $this->markdown_at( home_url( '/blog/page/2.md' ) ) );
	}

	public function test_sticky_posts_come_first_as_on_the_front_page() {
		stick_post( $this->posts[0] );

		$markdown = $this->markdown_at( home_url( '/index.md' ) );

		$this->assertLessThan( strpos( $markdown, 'Three rhubarb' ), strpos( $markdown, 'One rhubarb' ) );
	}

	public function test_front_matter_names_the_page_and_its_neighbors() {
		update_option( 'blogname', 'Rhubarb Weekly' );

		$markdown = $this->markdown_at( home_url( '/index.md' ) );

		$this->assertStringStartsWith( "---\ntitle: \"Rhubarb Weekly\"\nlink: \"" . home_url( '/' ) . "\"\nurlPrev: \"" . home_url( '/page/2.md' ) . "\"\n---\n", $markdown );
		$this->assertStringContainsString( '[' . __( 'Older posts', 'praline' ) . '](' . home_url( '/page/2.md' ) . ')', $markdown );

		$second = $this->markdown_at( home_url( '/page/2.md' ) );
		$this->assertStringContainsString( 'urlNext: "' . home_url( '/index.md' ) . "\"\n", $second );
		$this->assertStringNotContainsString( 'urlPrev', $second );
	}

	public function test_a_password_protected_post_is_linked_to_its_html_without_its_text() {
		wp_update_post(
			array(
				'ID'            => $this->posts[2],
				'post_password' => 'secret',
			)
		);

		$markdown = $this->markdown_at( home_url( '/index.md' ) );

		$this->assertStringContainsString( '](' . get_permalink( $this->posts[2] ) . ')', $markdown );
		$this->assertStringNotContainsString( 'The whole three text', $markdown );
	}

	/*
	 * Whole posts or excerpts.
	 */

	public function test_a_classic_theme_shows_whole_posts_when_feeds_do() {
		$markdown = $this->markdown_at( home_url( '/index.md' ) );

		$this->assertStringContainsString( 'The whole three text, word for word for word for word.', $markdown );
	}

	public function test_a_classic_theme_shows_excerpts_when_feeds_do() {
		update_option( 'rss_use_excerpt', 1 );
		wp_update_post(
			array(
				'ID'           => $this->posts[2],
				'post_excerpt' => 'A short three.',
			)
		);

		$markdown = $this->markdown_at( home_url( '/index.md' ) );

		$this->assertStringContainsString( 'A short three.', $markdown );
		$this->assertStringNotContainsString( 'The whole three text', $markdown );
	}

	public function test_the_more_tag_cuts_a_whole_post_as_on_the_front_page() {
		wp_update_post(
			array(
				'ID'           => $this->posts[2],
				'post_content' => '<p>Before the fold.</p><!--more--><p>After the fold.</p>',
			)
		);

		$markdown = $this->markdown_at( home_url( '/index.md' ) );

		$this->assertStringContainsString( 'Before the fold.', $markdown );
		$this->assertStringNotContainsString( 'After the fold.', $markdown );
	}

	/*
	 * Block themes: the template's main part, with its list of posts.
	 */

	const BLOCK_TEMPLATE = <<<'HTML'
<!-- wp:paragraph -->
<p>Outside the main part.</p>
<!-- /wp:paragraph -->

<!-- wp:template-part {"slug":"header"} /-->

<!-- wp:group {"tagName":"main"} -->
<main class="wp-block-group"><!-- wp:heading -->
<h2 class="wp-block-heading">Notes from the garden</h2>
<!-- /wp:heading -->

<!-- wp:query {"queryId":1,"query":{"inherit":true}} -->
<div class="wp-block-query"><!-- wp:post-template -->
<!-- wp:post-title {"isLink":true} /-->
%s
<!-- /wp:post-template -->

<!-- wp:query-pagination -->
<!-- wp:query-pagination-next /-->
<!-- /wp:query-pagination --></div>
<!-- /wp:query -->

<!-- wp:paragraph -->
<p>Thanks for reading.</p>
<!-- /wp:paragraph --></main>
<!-- /wp:group -->
HTML;

	public function test_a_block_themes_main_part_is_kept_around_the_posts() {
		$this->use_block_template( sprintf( self::BLOCK_TEMPLATE, '<!-- wp:post-content /-->' ) );

		$markdown = $this->markdown_at( home_url( '/index.md' ) );

		$intro = strpos( $markdown, 'Notes from the garden' );
		$first = strpos( $markdown, '## [Three rhubarb]' );
		$outro = strpos( $markdown, 'Thanks for reading.' );
		$this->assertNotFalse( $intro, $markdown );
		$this->assertNotFalse( $outro, $markdown );
		$this->assertLessThan( $first, $intro );
		$this->assertGreaterThan( $first, $outro );
		$this->assertStringNotContainsString( 'Outside the main part', $markdown );
		$this->assertStringContainsString( 'The whole three text, word for word for word for word.', $markdown );
	}

	public function test_a_block_theme_with_excerpts_shows_excerpts_of_its_length() {
		$this->use_block_template( sprintf( self::BLOCK_TEMPLATE, '<!-- wp:post-excerpt {"excerptLength":3} /-->' ) );

		$markdown = $this->markdown_at( home_url( '/index.md' ) );

		$this->assertStringContainsString( 'The whole three', $markdown );
		$this->assertStringNotContainsString( 'The whole three text', $markdown );
	}

	public function test_a_block_theme_with_titles_only_lists_titles() {
		$this->use_block_template( sprintf( self::BLOCK_TEMPLATE, '' ) );

		$markdown = $this->markdown_at( home_url( '/index.md' ) );

		$this->assertStringContainsString( 'Three rhubarb', $markdown );
		$this->assertStringNotContainsString( 'The whole three', $markdown );
	}

	public function test_without_a_main_part_everything_but_template_parts_is_kept() {
		$template = str_replace(
			array( '<!-- wp:group {"tagName":"main"} -->' . "\n" . '<main class="wp-block-group">', '</main>' . "\n" . '<!-- /wp:group -->' ),
			'',
			sprintf( self::BLOCK_TEMPLATE, '' )
		);
		$this->use_block_template( $template );

		$markdown = $this->markdown_at( home_url( '/index.md' ) );

		$this->assertStringContainsString( 'Outside the main part', $markdown );
		$this->assertStringContainsString( 'Notes from the garden', $markdown );
		$this->assertStringContainsString( 'Three rhubarb', $markdown );
	}

	/**
	 * Twenty Twenty-Five's home template, for one, puts its heading and its
	 * Query Loop in patterns.
	 */
	public function test_patterns_in_the_template_are_read_too() {
		if ( ! function_exists( 'resolve_pattern_blocks' ) ) {
			$this->markTestSkipped( 'Patterns in templates are resolved from WordPress 6.6.' );
		}
		preg_match( '#<!-- wp:group {"tagName":"main"} -->\n<main class="wp-block-group">(.*)</main>#s', sprintf( self::BLOCK_TEMPLATE, '<!-- wp:post-excerpt {"excerptLength":3} /-->' ), $main );
		register_block_pattern(
			'praline-test/blog',
			array(
				'title'   => 'Blog',
				'content' => $main[1],
			)
		);
		$this->use_block_template( '<!-- wp:group {"tagName":"main"} --><main class="wp-block-group"><!-- wp:pattern {"slug":"praline-test/blog"} /--></main><!-- /wp:group -->' );

		$markdown = $this->markdown_at( home_url( '/index.md' ) );
		unregister_block_pattern( 'praline-test/blog' );

		$this->assertStringContainsString( 'Notes from the garden', $markdown );
		$this->assertStringContainsString( 'The whole three', $markdown );
		$this->assertStringNotContainsString( 'The whole three text', $markdown, 'Excerpts, as the pattern\'s Query Loop shows.' );
	}
}
