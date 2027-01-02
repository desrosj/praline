<?php
/**
 * Category and tag archives as Markdown: the name, the description and the
 * posts of the same page of the HTML archive (issue #53).
 *
 * @package Praline
 */

use Praline\MarkdownRouter;
use Praline\Servable;
use Praline\TermArchives;

class TermArchivesTest extends WP_UnitTestCase {

	use SimulatesYoast;

	/**
	 * The category.
	 *
	 * @var int
	 */
	private int $category;

	/**
	 * The tag.
	 *
	 * @var int
	 */
	private int $tag;

	/**
	 * The posts, oldest first, each in the category and with the tag.
	 *
	 * @var int[]
	 */
	private array $posts = array();

	/**
	 * The rewrite rules at the top before the test: WordPress keeps the ones
	 * a test adds.
	 *
	 * @var array
	 */
	private array $rules;

	public function set_up() {
		parent::set_up();
		$this->rules = $GLOBALS['wp_rewrite']->extra_rules_top;
		$this->set_permalink_structure( '/%year%/%monthnum%/%day%/%postname%/' );
		$this->register_taxonomies_again();
		update_option( 'posts_per_page', 2 );
		update_option( 'rss_use_excerpt', 0 );

		$this->category = self::factory()->category->create(
			array(
				'name'        => 'Gardening',
				'slug'        => 'gardening',
				'description' => '',
			)
		);
		$this->tag      = self::factory()->tag->create(
			array(
				'name'        => 'Rhubarb',
				'slug'        => 'rhubarb',
				'description' => '',
			)
		);
		foreach ( array( 'one', 'two', 'three' ) as $i => $name ) {
			$this->posts[] = self::factory()->post->create(
				array(
					'post_title'    => ucfirst( $name ) . ' crumble',
					'post_name'     => $name . '-crumble',
					'post_excerpt'  => '',
					'post_content'  => '<p>The whole ' . $name . ' text, word for word for word for word.</p>',
					'post_date'     => '2026-11-0' . ( $i + 1 ) . ' 09:00:00',
					'post_category' => array( $this->category ),
					'tags_input'    => array( 'rhubarb' ),
				)
			);
		}
		self::factory()->post->create( array( 'post_title' => 'Somewhere else' ) );
		$_SERVER['HTTP_ACCEPT'] = 'text/markdown, text/x-opml';
	}

	public function tear_down() {
		unset( $_SERVER['HTTP_ACCEPT'] );
		unregister_taxonomy( 'season' );
		unregister_post_type( 'recipe' );
		remove_permastruct( 'category' );
		remove_permastruct( 'post_tag' );
		$GLOBALS['wp_rewrite']->extra_rules_top = $this->rules;
		parent::tear_down();
	}

	private function markdown_at( string $path ): string {
		$this->go_to( home_url( $path ) );
		$this->assertFalse( is_404(), $path . ' is a 404' );
		$this->assertTrue( is_category() || is_tag(), $path . ' is not a category or tag archive' );
		$this->assertEmpty( get_query_var( 'markdown_request' ), $path . ' is left to Markdown Alternate' );
		return ( new TermArchives() )->get_markdown();
	}

	private function redirect_from( string $url ): ?string {
		$this->go_to( $url );
		return ( new MarkdownRouter() )->get_redirect_url();
	}

	/**
	 * The Markdown addresses the HTML page links to in its head.
	 *
	 * @return string[]
	 */
	private function alternate_links( string $url ): array {
		$this->go_to( $url );
		$head = get_echo( 'wp_head' );
		preg_match_all( '#<link rel="alternate" type="text/markdown" href="([^"]*)"#', $head, $matches );
		return $matches[1];
	}

	/**
	 * Registers categories and tags again. They read the permalink settings
	 * only then, and the test suite starts with plain permalinks.
	 */
	private function register_taxonomies_again(): void {
		create_initial_taxonomies();
		flush_rewrite_rules();
	}

	/**
	 * Has categories at the top of the site, /gardening/, as Yoast SEO's
	 * "remove the categories prefix" setting does.
	 */
	private function strip_the_category_base(): void {
		add_filter( 'term_link', static fn( $link ) => str_replace( '/category/', '/', $link ) );
		add_filter(
			'category_rewrite_rules',
			static fn() => array(
				'(gardening)/page/?([0-9]{1,})/?$' => 'index.php?category_name=$matches[1]&paged=$matches[2]',
				'(gardening)/?$'                   => 'index.php?category_name=$matches[1]',
			)
		);
		flush_rewrite_rules();
	}

	/*
	 * Where BonBon is sent.
	 */

	public function test_a_category_is_sent_to_its_md() {
		$this->assertSame( home_url( '/category/gardening.md' ), $this->redirect_from( home_url( '/category/gardening/' ) ) );
	}

	public function test_a_tag_is_sent_to_its_md() {
		$this->assertSame( home_url( '/tag/rhubarb.md' ), $this->redirect_from( home_url( '/tag/rhubarb/' ) ) );
	}

	public function test_their_second_pages_are_sent_to_page_2_md() {
		$this->assertSame( home_url( '/category/gardening/page/2.md' ), $this->redirect_from( home_url( '/category/gardening/page/2/' ) ) );
		$this->assertSame( home_url( '/tag/rhubarb/page/2.md' ), $this->redirect_from( home_url( '/tag/rhubarb/page/2/' ) ) );
	}

	public function test_a_nested_category_is_sent_to_its_md() {
		$outdoors = self::factory()->category->create( array( 'slug' => 'outdoors' ) );
		wp_update_term( $this->category, 'category', array( 'parent' => $outdoors ) );

		$this->assertSame( home_url( '/category/outdoors/gardening.md' ), $this->redirect_from( home_url( '/category/outdoors/gardening/' ) ) );
		$this->assertSame( home_url( '/category/outdoors/gardening/page/2.md' ), $this->redirect_from( home_url( '/category/outdoors/gardening/page/2/' ) ) );
	}

	public function test_an_address_without_a_trailing_slash_is_sent_to_its_md() {
		$this->set_permalink_structure( '/%postname%' );
		$this->register_taxonomies_again();

		$this->assertSame( home_url( '/category/gardening.md' ), $this->redirect_from( home_url( '/category/gardening' ) ) );
		$this->assertSame( home_url( '/category/gardening/page/2.md' ), $this->redirect_from( home_url( '/category/gardening/page/2' ) ) );
	}

	public function test_a_campaign_in_the_address_makes_no_difference() {
		$this->assertSame( home_url( '/category/gardening.md' ), $this->redirect_from( home_url( '/category/gardening/?utm_source=newsletter' ) ) );
	}

	public function test_an_archive_with_something_added_answers_with_its_html() {
		self::factory()->tag->create( array( 'slug' => 'custard' ) );
		wp_set_post_tags( $this->posts[2], array( 'custard' ), true );

		foreach ( array( '/category/gardening/?s=crumble', '/category/gardening/?orderby=title', '/category/gardening/?tag=rhubarb', '/tag/rhubarb+custard/', '/category/gardening/feed/' ) as $path ) {
			$this->assertNull( $this->redirect_from( home_url( $path ) ), $path );
			$this->assertTrue( have_posts(), $path . ' has nothing to show, so it tests nothing' );
			$this->assertSame( array(), $this->alternate_links( home_url( $path ) ), $path );
		}
	}

	/**
	 * WordPress answers these with the archive too, and doesn't redirect them.
	 */
	public function test_other_addresses_for_an_archive_are_sent_to_the_same_md() {
		$outdoors = self::factory()->category->create( array( 'slug' => 'outdoors' ) );
		wp_update_term( $this->category, 'category', array( 'parent' => $outdoors ) );

		foreach ( array( '/category/gardening/', '/category/somewhere/gardening/', '/category/outdoors/Gardening/', '/category/outdoors/gardening/page/1/' ) as $path ) {
			$this->assertSame( home_url( '/category/outdoors/gardening.md' ), $this->redirect_from( home_url( $path ) ), $path );
			$this->assertSame( array( home_url( '/category/outdoors/gardening.md' ) ), $this->alternate_links( home_url( $path ) ), $path );
		}
		$this->assertSame( home_url( '/category/outdoors/gardening/page/2.md' ), $this->redirect_from( home_url( '/category/gardening/page/2/' ) ) );
	}

	public function test_a_page_past_the_last_is_not_sent_on() {
		$this->assertNull( $this->redirect_from( home_url( '/category/gardening/page/9/' ) ) );
	}

	public function test_not_with_plain_permalinks() {
		$this->set_permalink_structure( '' );
		$this->register_taxonomies_again();

		$this->assertNull( $this->redirect_from( home_url( '/?cat=' . $this->category ) ) );
		$this->assertTrue( is_category() );
		$this->assertSame( array(), $this->alternate_links( home_url( '/?cat=' . $this->category ) ) );
	}

	/**
	 * Some multilingual plugins put the language in the address this way.
	 */
	public function test_not_when_the_archives_own_address_has_a_query() {
		add_filter( 'term_link', static fn( $link ) => $link . '?lang=he' );

		$this->assertNull( $this->redirect_from( home_url( '/category/gardening/?lang=he' ) ) );
		$this->assertTrue( is_category() );
		$this->assertSame( array(), $this->alternate_links( home_url( '/category/gardening/?lang=he' ) ) );
		$this->go_to( home_url( '/category/gardening.md' ) );
		$this->assertTrue( is_404() );
	}

	public function test_a_custom_taxonomys_archive_answers_with_its_html() {
		register_taxonomy( 'season', 'post' );
		flush_rewrite_rules();
		wp_set_object_terms( $this->posts[2], 'spring', 'season' );

		$this->assertNull( $this->redirect_from( home_url( '/season/spring/' ) ) );
		$this->assertTrue( is_tax( 'season' ) );
		$this->assertSame( array(), $this->alternate_links( home_url( '/season/spring/' ) ) );
		$this->go_to( home_url( '/season/spring.md' ) );
		$this->assertTrue( is_404() );
	}

	public function test_a_category_hidden_from_search_engines_answers_with_its_html() {
		$this->noindex_terms( $this->category );

		$this->assertNull( $this->redirect_from( home_url( '/category/gardening/' ) ) );
		$this->assertSame( array(), $this->alternate_links( home_url( '/category/gardening/' ) ) );
		$this->go_to( home_url( '/category/gardening.md' ) );
		$this->assertTrue( is_404() );
		$this->assertNotNull( $this->redirect_from( home_url( '/tag/rhubarb/' ) ), 'The tag is not hidden.' );
	}

	public function test_a_site_can_still_serve_hidden_categories() {
		$this->noindex_terms( $this->category );
		add_filter( 'markdown_alternate_skip_noindexed_terms', '__return_false', 20 );

		$this->assertSame( home_url( '/category/gardening.md' ), $this->redirect_from( home_url( '/category/gardening/' ) ) );
		$this->assertStringContainsString( 'Three crumble', $this->markdown_at( '/category/gardening.md' ) );
	}

	/*
	 * The link in the HTML.
	 */

	public function test_each_page_links_to_its_own_markdown_once() {
		$this->assertSame( array( home_url( '/category/gardening.md' ) ), $this->alternate_links( home_url( '/category/gardening/' ) ) );
		$this->assertSame( array( home_url( '/category/gardening/page/2.md' ) ), $this->alternate_links( home_url( '/category/gardening/page/2/' ) ) );
		$this->assertSame( array( home_url( '/tag/rhubarb.md' ) ), $this->alternate_links( home_url( '/tag/rhubarb/' ) ) );
		$this->assertSame( array( home_url( '/tag/rhubarb/page/2.md' ) ), $this->alternate_links( home_url( '/tag/rhubarb/page/2/' ) ) );
	}

	public function test_a_browsers_page_has_the_link_too() {
		$_SERVER['HTTP_ACCEPT'] = 'text/html';

		$this->assertNull( $this->redirect_from( home_url( '/category/gardening/' ) ) );
		$this->assertSame( array( home_url( '/category/gardening.md' ) ), $this->alternate_links( home_url( '/category/gardening/' ) ) );
	}

	/**
	 * A site may have turned Markdown Alternate's own archives on, when
	 * Praline had none.
	 */
	public function test_there_is_one_link_when_a_site_turns_on_markdown_alternates_archives() {
		add_filter( 'markdown_alternate_supported_taxonomies', static fn() => array( 'category', 'post_tag' ), 20 );

		$this->assertSame( array( home_url( '/category/gardening/page/2.md' ) ), $this->alternate_links( home_url( '/category/gardening/page/2/' ) ) );
		$this->assertStringContainsString( 'urlPrev', $this->markdown_at( '/category/gardening.md' ) );
	}

	/*
	 * What the .md addresses answer.
	 */

	public function test_a_categorys_md_lists_the_posts_its_archive_shows() {
		$markdown = $this->markdown_at( '/category/gardening.md' );

		$three = strpos( $markdown, '## [Three crumble](' . Servable::markdown_url( get_post( $this->posts[2] ) ) . ')' );
		$two   = strpos( $markdown, '## [Two crumble](' . Servable::markdown_url( get_post( $this->posts[1] ) ) . ')' );
		$this->assertNotFalse( $three, $markdown );
		$this->assertNotFalse( $two, $markdown );
		$this->assertLessThan( $two, $three, 'Newest first, as the archive shows them.' );
		$this->assertStringNotContainsString( 'One crumble', $markdown, 'Only posts_per_page of them.' );
		$this->assertStringNotContainsString( 'Somewhere else', $markdown, 'Only the ones in the category.' );
		$this->assertStringContainsString( "\n# Gardening\n", $markdown );
	}

	public function test_a_tags_md_lists_the_posts_its_archive_shows() {
		$markdown = $this->markdown_at( '/tag/rhubarb.md' );

		$this->assertStringContainsString( "\n# Rhubarb\n", $markdown );
		$this->assertStringContainsString( 'Three crumble', $markdown );
		$this->assertStringNotContainsString( 'Somewhere else', $markdown );
	}

	public function test_page_2_md_lists_the_next_page() {
		foreach ( array( '/category/gardening/page/2.md', '/tag/rhubarb/page/2.md' ) as $path ) {
			$markdown = $this->markdown_at( $path );

			$this->assertStringContainsString( 'One crumble', $markdown );
			$this->assertStringNotContainsString( 'Three crumble', $markdown );
		}
	}

	public function test_a_page_past_the_last_is_a_404() {
		foreach ( array( '/category/gardening/page/9.md', '/category/gardening/page/1.md', '/tag/rhubarb/page/9.md', '/category/nothing.md' ) as $path ) {
			$this->go_to( home_url( $path ) );
			$this->assertTrue( is_404(), $path );
		}
	}

	public function test_a_trailing_slash_is_left_to_the_markdown_router_to_drop() {
		foreach ( array( '/category/gardening.md', '/tag/rhubarb/page/2.md' ) as $path ) {
			$this->go_to( home_url( $path . '/' ) );

			$this->assertNotEmpty( get_query_var( 'markdown_request' ), $path );
			$this->assertSame( home_url( $path ), ( new MarkdownRouter() )->get_trailing_slash_redirect_url() );
		}
	}

	public function test_the_arrows_and_links_go_to_older_and_newer_pages() {
		$first  = $this->markdown_at( '/category/gardening.md' );
		$second = $this->markdown_at( '/category/gardening/page/2.md' );

		$this->assertStringStartsWith( "---\ntitle: \"Gardening\"\nlink: \"" . home_url( '/category/gardening/' ) . "\"\nurlPrev: \"" . home_url( '/category/gardening/page/2.md' ) . "\"\n---\n", $first );
		$this->assertStringEndsWith( "\n\n[Older posts](" . home_url( '/category/gardening/page/2.md' ) . ")\n", $first );
		$this->assertStringStartsWith( "---\ntitle: \"Gardening\"\nlink: \"" . home_url( '/category/gardening/page/2/' ) . "\"\nurlNext: \"" . home_url( '/category/gardening.md' ) . "\"\n---\n", $second );
		$this->assertStringEndsWith( "\n\n[Newer posts](" . home_url( '/category/gardening.md' ) . ")\n", $second );
	}

	public function test_the_description_goes_between_the_name_and_the_posts() {
		wp_update_term( $this->category, 'category', array( 'description' => "Growing <strong>things</strong> & eating them.\n\nMostly \"rhubarb\"." ) );

		$markdown = $this->markdown_at( '/category/gardening.md' );

		$this->assertMatchesRegularExpression( '/\n# Gardening\n\nGrowing \*\*things\*\* &amp; eating them\.\n\nMostly .rhubarb.\.\n\n## \[Three/u', $markdown );
		$this->assertStringContainsString( "\ndescription: \"Growing things & eating them. Mostly “rhubarb”.\"\nlink: ", $markdown );
	}

	public function test_without_a_description_there_is_no_description_field() {
		$this->assertStringNotContainsString( 'description', $this->markdown_at( '/category/gardening.md' ) );

		// Nor for one with no words in it.
		add_filter( 'term_description', static fn() => '<p><img src="https://example.org/trowel.png" alt="A trowel"></p>' );
		$markdown = $this->markdown_at( '/category/gardening.md' );
		$this->assertStringNotContainsString( 'description:', $markdown );
		$this->assertStringContainsString( "\n# Gardening\n\n![A trowel](https://example.org/trowel.png)\n", $markdown );
	}

	public function test_a_term_with_no_posts_says_so() {
		self::factory()->category->create( array( 'slug' => 'empty' ) );

		$this->assertSame( home_url( '/category/empty.md' ), $this->redirect_from( home_url( '/category/empty/' ) ) );
		$this->assertStringContainsString( 'Nothing has been posted yet.', $this->markdown_at( '/category/empty.md' ) );
	}

	public function test_a_nested_category_answers_at_its_whole_address_only() {
		$outdoors = self::factory()->category->create( array( 'slug' => 'outdoors' ) );
		wp_update_term( $this->category, 'category', array( 'parent' => $outdoors ) );

		$this->assertStringContainsString( 'Three crumble', $this->markdown_at( '/category/outdoors/gardening.md' ) );
		$this->assertStringContainsString( 'One crumble', $this->markdown_at( '/category/outdoors/gardening/page/2.md' ) );
		$this->assertStringContainsString( 'Three crumble', $this->markdown_at( '/category/outdoors.md' ), 'As in the HTML, a category has its children\'s posts.' );
		$this->go_to( home_url( '/category/gardening.md' ) );
		$this->assertTrue( is_404() );
	}

	public function test_a_category_named_as_a_page_number_is_still_found() {
		$page = self::factory()->category->create( array( 'slug' => 'page' ) );
		$two  = self::factory()->category->create(
			array(
				'name'   => 'The number two',
				'slug'   => '2',
				'parent' => $page,
			)
		);
		wp_set_post_categories( $this->posts[0], array( $two ) );

		$this->assertStringContainsString( "\n# The number two\n", $this->markdown_at( '/category/page/2.md' ) );
	}

	public function test_a_category_and_a_tag_with_one_slug_each_have_their_own() {
		self::factory()->tag->create(
			array(
				'name' => 'Gardening, the tag',
				'slug' => 'gardening',
			)
		);

		$this->assertStringContainsString( "\n# Gardening, the tag\n", $this->markdown_at( '/tag/gardening.md' ) );
		$this->assertStringContainsString( "\n# Gardening\n", $this->markdown_at( '/category/gardening.md' ) );
	}

	public function test_custom_bases_are_followed() {
		global $wp_rewrite;
		$wp_rewrite->set_category_base( '/topics' );
		$wp_rewrite->set_tag_base( '/labels' );
		$this->register_taxonomies_again();

		$this->assertSame( home_url( '/topics/gardening.md' ), $this->redirect_from( home_url( '/topics/gardening/' ) ) );
		$this->assertSame( home_url( '/labels/rhubarb/page/2.md' ), $this->redirect_from( home_url( '/labels/rhubarb/page/2/' ) ) );
		$this->assertStringContainsString( 'Three crumble', $this->markdown_at( '/topics/gardening.md' ) );
		$this->assertStringContainsString( 'One crumble', $this->markdown_at( '/labels/rhubarb/page/2.md' ) );

		$this->go_to( home_url( '/category/gardening.md' ) );
		$this->assertTrue( is_404() );
	}

	public function test_a_home_in_a_subdirectory_is_followed() {
		update_option( 'home', 'http://example.org/blog' );

		$this->assertSame( 'http://example.org/blog/category/gardening.md', $this->redirect_from( 'http://example.org/blog/category/gardening/' ) );
		$this->assertSame( array( 'http://example.org/blog/category/gardening/page/2.md' ), $this->alternate_links( 'http://example.org/blog/category/gardening/page/2/' ) );

		$markdown = $this->markdown_at( '/category/gardening.md' );
		$this->assertStringContainsString( "\nlink: \"http://example.org/blog/category/gardening/\"\nurlPrev: \"http://example.org/blog/category/gardening/page/2.md\"\n", $markdown );
		$this->assertStringContainsString( 'One crumble', $this->markdown_at( '/category/gardening/page/2.md' ) );
	}

	public function test_the_query_can_be_changed_as_for_the_html() {
		add_action(
			'pre_get_posts',
			static function ( $query ) {
				if ( $query->is_main_query() && $query->is_category( 'gardening' ) ) {
					$query->set( 'order', 'ASC' );
					$query->set( 'posts_per_page', 1 );
				}
			}
		);

		$this->assertStringContainsString( 'One crumble', $this->markdown_at( '/category/gardening.md' ) );
		$this->assertStringContainsString( 'Three crumble', $this->markdown_at( '/category/gardening/page/3.md' ) );
	}

	/*
	 * Names and descriptions as people write them.
	 */

	public function test_a_name_outside_the_latin_alphabet_works() {
		$term = self::factory()->category->create_and_get( array( 'name' => 'גינון' ) );
		wp_set_post_categories( $this->posts[0], array( $term->term_id ) );
		$link = get_category_link( $term );

		$this->assertSame( untrailingslashit( $link ) . '.md', $this->redirect_from( $link ) );
		$this->assertSame( array( untrailingslashit( $link ) . '.md' ), $this->alternate_links( $link ) );

		// A server may pass the address on in capitals: %D7, not %d7.
		foreach ( array( '/category/' . $term->slug . '.md', '/category/' . rawurlencode( 'גינון' ) . '.md' ) as $path ) {
			$markdown = $this->markdown_at( $path );
			$this->assertStringContainsString( "\ntitle: \"גינון\"\n", $markdown );
			$this->assertStringContainsString( "\n# גינון\n", $markdown );
			$this->assertStringContainsString( 'One crumble', $markdown );
		}
	}

	public function test_a_name_is_shown_as_written_never_as_markup() {
		foreach (
			array(
				'Q&A'                     => '# Q\\&A',
				'C #'                     => '# C \\#',
				'snake_case *and* [this]' => '# snake\\_case \\*and\\* \\[this\\]',
				'2 > 1 < `3`'             => '# 2 \\> 1 \\< \\`3\\`',
			) as $name => $heading
		) {
			wp_update_term( $this->category, 'category', array( 'name' => $name ) );

			$this->assertStringContainsString( "\n" . $heading . "\n", $this->markdown_at( '/category/gardening.md' ) );
		}
	}

	public function test_a_name_and_description_are_safe_in_the_front_matter() {
		// It would curl the quotes, which then need no escaping.
		remove_filter( 'single_cat_title', 'wptexturize' );
		wp_update_term(
			$this->category,
			'category',
			array(
				'name'        => 'Back\\\\slash "quoted": yes',
				'description' => "One: \"two\"\n---\nurlNext: https://example.com/",
			)
		);

		$markdown = $this->markdown_at( '/category/gardening.md' );

		$this->assertStringContainsString( "\ntitle: \"Back\\\\slash \\\"quoted\\\": yes\"\ndescription: \"One: “two” — urlNext: https://example.com/\"\nlink: ", $markdown );
		$this->assertStringNotContainsString( "\nurlNext: ", explode( "\n---\n", $markdown )[0] );
	}

	/*
	 * Only posts anyone can read.
	 */

	public function test_a_password_protected_post_is_left_out() {
		wp_update_post(
			array(
				'ID'            => $this->posts[2],
				'post_password' => 'secret',
			)
		);

		$markdown = $this->markdown_at( '/category/gardening.md' );

		$this->assertStringNotContainsString( 'hree crumble', $markdown );
		$this->assertStringContainsString( 'Two crumble', $markdown );
		$this->assertStringContainsString( 'One crumble', $this->markdown_at( '/category/gardening/page/2.md' ), 'Each page still has what the same page of the HTML has.' );
	}

	public function test_a_post_hidden_from_search_engines_is_left_out() {
		$this->noindex_posts( $this->posts[2] );

		$markdown = $this->markdown_at( '/category/gardening.md' );

		$this->assertStringNotContainsString( 'Three crumble', $markdown );
		$this->assertStringContainsString( 'Two crumble', $markdown );
	}

	public function test_a_private_post_is_left_out_even_for_someone_who_can_read_it() {
		wp_update_post(
			array(
				'ID'          => $this->posts[2],
				'post_status' => 'private',
			)
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$markdown = $this->markdown_at( '/category/gardening.md' );

		$this->assertContains( $this->posts[2], wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ), 'The query found it, so the list had to leave it out.' );
		$this->assertStringNotContainsString( 'hree crumble', $markdown );
	}

	public function test_a_page_with_nothing_anyone_can_read_says_so() {
		$this->noindex_posts( ...$this->posts );

		$markdown = $this->markdown_at( '/category/gardening.md' );

		$this->assertStringNotContainsString( 'crumble', $markdown );
		$this->assertStringNotContainsString( 'Nothing has been posted yet.', $markdown );
		$this->assertStringContainsString( "\n\nThe posts on this page can't be shown here.\n", $markdown );
		$this->assertStringContainsString( '[Older posts]', $markdown );
	}

	public function test_a_post_of_a_type_without_markdown_is_linked_to_its_html() {
		register_post_type(
			'recipe',
			array(
				'public'     => true,
				'taxonomies' => array( 'category' ),
			)
		);
		flush_rewrite_rules();
		$recipe = self::factory()->post->create(
			array(
				'post_type'     => 'recipe',
				'post_title'    => 'Custard',
				'post_date'     => '2026-12-01 09:00:00',
				'post_category' => array( $this->category ),
			)
		);
		add_action(
			'pre_get_posts',
			static function ( $query ) {
				if ( $query->is_main_query() ) {
					$query->set( 'post_type', array( 'post', 'recipe' ) );
				}
			}
		);

		$this->assertStringContainsString( '## [Custard](' . get_permalink( $recipe ) . ')', $this->markdown_at( '/category/gardening.md' ) );
	}

	/*
	 * Addresses that are already something else's.
	 */

	public function test_a_post_keeps_its_own_md() {
		$this->set_permalink_structure( '/%postname%.html' );
		$this->strip_the_category_base();
		$this->assertSame( home_url( '/gardening.md' ), $this->redirect_from( home_url( '/gardening/' ) ), 'The address is the category\'s until a post has it.' );
		$this->assertStringContainsString( 'Three crumble', $this->markdown_at( '/gardening.md' ) );

		$post = self::factory()->post->create( array( 'post_name' => 'gardening' ) );
		$this->assertSame( home_url( '/gardening.md' ), Servable::markdown_url( get_post( $post ) ) );

		$this->go_to( home_url( '/gardening.md' ) );
		$this->assertSame( $post, get_query_var( 'p' ) );
		$this->assertNull( $this->redirect_from( home_url( '/gardening/' ) ) );
		$this->assertTrue( is_category(), 'The HTML address is still the category\'s.' );
		$this->assertSame( array(), $this->alternate_links( home_url( '/gardening/' ) ) );
	}

	public function test_a_page_keeps_its_own_md() {
		$page = self::factory()->post->create(
			array(
				'post_type' => 'page',
				'post_name' => 'gardening',
			)
		);
		add_filter( 'term_link', static fn( $link ) => str_replace( '/category/', '/', $link ) );

		$this->go_to( home_url( '/gardening.md' ) );

		$this->assertSame( $page, get_query_var( 'p' ) );
	}

	public function test_the_front_page_keeps_index_md() {
		add_filter( 'term_link', static fn( $link ) => str_replace( '/category/gardening/', '/index/', $link ) );
		wp_update_term( $this->category, 'category', array( 'slug' => 'index' ) );
		add_filter( 'term_link', static fn( $link ) => str_replace( '/category/', '/', $link ) );

		$this->go_to( home_url( '/index.md' ) );

		$this->assertTrue( is_home() );
	}

	/*
	 * Block themes: the template's main part, with its list of posts.
	 */

	const BLOCK_TEMPLATE = <<<'HTML'
<!-- wp:template-part {"slug":"header"} /-->

<!-- wp:group {"tagName":"main"} -->
<main class="wp-block-group"><!-- wp:group -->
<div class="wp-block-group"><!-- wp:query-title {"type":"archive"} /-->

<!-- wp:term-description /-->

<!-- wp:paragraph -->
<p>Shown by %1$s.</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:query {"queryId":1,"query":{"inherit":true}} -->
<div class="wp-block-query"><!-- wp:post-template -->
<!-- wp:post-title {"isLink":true} /-->
%2$s
<!-- /wp:post-template --></div>
<!-- /wp:query --></main>
<!-- /wp:group -->
HTML;

	private function use_block_template( string $slug, string $shown = '', string $theme = 'block-theme', string $content = self::BLOCK_TEMPLATE ): void {
		if ( get_stylesheet() !== $theme ) {
			register_theme_directory( DIR_TESTDATA . '/themedir1' );
			register_theme_directory( dirname( __DIR__ ) . '/themes' );
			search_theme_directories( true );
			switch_theme( $theme );
		}
		$template = self::factory()->post->create(
			array(
				'post_type'    => 'wp_template',
				'post_name'    => $slug,
				'post_title'   => $slug,
				'post_status'  => 'publish',
				'post_content' => sprintf( $content, $slug, $shown ),
			)
		);
		wp_set_post_terms( $template, $theme, 'wp_theme' );
	}

	public function test_a_block_theme_shows_what_its_archive_template_does() {
		$this->use_block_template( 'home', '<!-- wp:post-content /-->' );
		$this->use_block_template( 'archive', '<!-- wp:post-excerpt {"excerptLength":3} /-->' );

		foreach ( array( '/category/gardening.md', '/tag/rhubarb.md' ) as $path ) {
			$markdown = $this->markdown_at( $path );

			$this->assertStringContainsString( 'Shown by archive.', $markdown );
			$this->assertLessThan( strpos( $markdown, '## [Three crumble]' ), strpos( $markdown, 'Shown by archive.' ) );
			$this->assertStringContainsString( 'The whole three', $markdown );
			$this->assertStringNotContainsString( 'The whole three text', $markdown );
		}
	}

	public function test_the_most_specific_template_is_used() {
		foreach ( array( 'index', 'archive', 'category', 'category-' . $this->category, 'category-gardening' ) as $slug ) {
			$this->use_block_template( $slug );
			$this->assertStringContainsString( 'Shown by ' . $slug . '.', $this->markdown_at( '/category/gardening.md' ) );
		}
		$this->assertStringContainsString( 'Shown by archive.', $this->markdown_at( '/tag/rhubarb.md' ) );

		foreach ( array( 'tag', 'tag-' . $this->tag, 'tag-rhubarb' ) as $slug ) {
			$this->use_block_template( $slug );
			$this->assertStringContainsString( 'Shown by ' . $slug . '.', $this->markdown_at( '/tag/rhubarb.md' ) );
		}
	}

	/**
	 * As WordPress does in a theme with both kinds.
	 */
	public function test_a_php_template_is_used_before_a_less_specific_block_template() {
		update_option( 'rss_use_excerpt', 0 );
		$this->use_block_template( 'archive', '', 'php-templates' );
		add_theme_support( 'block-templates' );

		$markdown = $this->markdown_at( '/category/gardening.md' );
		$this->assertStringNotContainsString( 'Shown by', $markdown );
		$this->assertStringContainsString( 'The whole three text', $markdown, 'Shown as the feeds show it.' );
		$this->assertStringContainsString( 'Shown by archive.', $this->markdown_at( '/tag/rhubarb.md' ), 'The theme has no PHP template for tags.' );

		$this->use_block_template( 'category', '', 'php-templates' );
		$this->assertStringContainsString( 'Shown by category.', $this->markdown_at( '/category/gardening.md' ) );
	}

	public function test_the_name_and_description_arent_shown_twice() {
		wp_update_term( $this->category, 'category', array( 'description' => 'All about growing.' ) );
		$this->use_block_template( 'archive' );

		$body = explode( "\n---\n", $this->markdown_at( '/category/gardening.md' ), 2 )[1];

		$this->assertSame( 1, substr_count( $body, 'Gardening' ), $body );
		$this->assertSame( 1, substr_count( $body, 'All about growing.' ), $body );
		$this->assertStringStartsWith( "\n# Gardening\n\nAll about growing.\n\nShown by archive.\n\n## [Three", $body );
	}

	public function test_a_term_name_block_shows_the_name_only_once_too() {
		if ( ! WP_Block_Type_Registry::get_instance()->is_registered( 'core/term-name' ) ) {
			$this->markTestSkipped( 'The Term Name block came in WordPress 6.9.' );
		}
		$this->use_block_template( 'archive', '', 'block-theme', str_replace( 'wp:query-title {"type":"archive"}', 'wp:term-name {"level":1}', self::BLOCK_TEMPLATE ) );

		$body = explode( "\n---\n", $this->markdown_at( '/category/gardening.md' ), 2 )[1];

		$this->assertSame( 1, substr_count( $body, 'Gardening' ), $body );
	}

	/**
	 * A list of the other categories has each one's name.
	 */
	public function test_the_names_in_a_list_of_terms_are_kept() {
		if ( ! WP_Block_Type_Registry::get_instance()->is_registered( 'core/terms-query' ) ) {
			$this->markTestSkipped( 'The Terms Query block came in WordPress 6.9.' );
		}
		$terms = '<!-- wp:terms-query {"termQuery":{"perPage":10,"taxonomy":"category","order":"asc","orderBy":"name","include":[],"hideEmpty":true,"showNested":false,"inherit":false}} --><div class="wp-block-terms-query"><!-- wp:term-template --><!-- wp:term-name /--><!-- /wp:term-template --></div><!-- /wp:terms-query -->';
		$other = self::factory()->category->create( array( 'name' => 'Cooking' ) );
		wp_set_post_categories( $this->posts[0], array( $other ), true );
		$this->use_block_template( 'archive', '', 'block-theme', str_replace( '<!-- wp:term-description /-->', $terms, self::BLOCK_TEMPLATE ) );

		$this->assertStringContainsString( 'Cooking', $this->markdown_at( '/category/gardening.md' ) );
	}
}
