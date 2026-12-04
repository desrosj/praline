<?php
/**
 * Which HTML addresses BonBon's Accept: text/markdown is sent on from:
 * posts and pages that have Markdown for anyone to read, and nothing else.
 *
 * @package Praline
 */

use Praline\MarkdownRouter;
use Praline\Servable;

class MarkdownRouterTest extends WP_UnitTestCase {

	use SimulatesPageLinksTo;

	public function set_up() {
		parent::set_up();
		$this->set_permalink_structure( '/%year%/%monthnum%/%day%/%postname%/' );
		$_SERVER['HTTP_ACCEPT'] = 'text/markdown, text/x-opml';
	}

	public function tear_down() {
		unset( $_SERVER['HTTP_ACCEPT'] );
		parent::tear_down();
	}

	private function redirect_from( string $url ): ?string {
		$this->go_to( $url );
		return ( new MarkdownRouter() )->get_redirect_url();
	}

	public function test_a_post_is_sent_to_its_md() {
		$post = self::factory()->post->create_and_get();

		$this->assertSame( Servable::markdown_url( $post ), $this->redirect_from( get_permalink( $post ) ) );
	}

	public function test_a_page_is_sent_to_its_md() {
		$page = self::factory()->post->create_and_get( array( 'post_type' => 'page' ) );

		$this->assertSame( Servable::markdown_url( $page ), $this->redirect_from( get_permalink( $page ) ) );
	}

	public function test_the_static_front_page_is_sent_to_index_md() {
		$front = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $front );

		$this->assertSame( home_url( '/index.md' ), $this->redirect_from( home_url( '/' ) ) );
	}

	public function test_author_date_and_category_archives_are_not() {
		$author   = self::factory()->user->create();
		$category = self::factory()->category->create();
		self::factory()->post->create(
			array(
				'post_author'   => $author,
				'post_category' => array( $category ),
				'post_date'     => '2026-11-02 10:00:00',
			)
		);

		$this->assertNull( $this->redirect_from( get_author_posts_url( $author ) ) );
		$this->assertTrue( is_author() );
		$this->assertNull( $this->redirect_from( get_month_link( 2026, 11 ) ) );
		$this->assertTrue( is_month() );
		$this->assertNull( $this->redirect_from( get_day_link( 2026, 11, 2 ) ) );
		$this->assertTrue( is_day() );
		$this->assertNull( $this->redirect_from( get_category_link( $category ) ) );
		$this->assertTrue( is_category() );
	}

	public function test_a_password_protected_post_is_not() {
		$post = self::factory()->post->create( array( 'post_password' => 'secret' ) );

		$this->assertNull( $this->redirect_from( get_permalink( $post ) ) );
	}

	public function test_not_without_text_markdown_in_accept() {
		$post                   = self::factory()->post->create();
		$_SERVER['HTTP_ACCEPT'] = 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8';

		$this->assertNull( $this->redirect_from( get_permalink( $post ) ) );
	}

	public function test_a_page_links_to_post_is_sent_to_its_md_on_this_site() {
		$post = self::factory()->post->create();
		$this->go_to( get_permalink( $post ) );
		$this->link_post_elsewhere( $post, 'https://make.wordpress.org/core/2019/10/15/json/', '#new_tab' );

		$url = ( new MarkdownRouter() )->get_redirect_url();

		$this->assertStringStartsWith( home_url( '/' ), $url );
		$this->assertStringEndsWith( '.md', $url );
	}

	public function test_upstream_registers_our_redirect() {
		$router = new MarkdownRouter();
		$router->register();

		$this->assertNotFalse( has_action( 'template_redirect', array( $router, 'handle_accept_negotiation' ) ) );
	}

	public function test_markdown_is_answered_after_template_redirect_hooks_at_the_default_priority() {
		// Plugins that restrict content (a login requirement, a maintenance
		// mode) and WordPress's redirect_canonical() run at 10. Upstream
		// answers at 15 since 1.3.0.
		$router = new MarkdownRouter();
		$router->register();

		foreach ( array( 'handle_format_parameter', 'handle_accept_negotiation', 'handle_markdown_request' ) as $handler ) {
			$this->assertGreaterThan( 10, has_action( 'template_redirect', array( $router, $handler ) ), $handler );
		}
	}

	public function test_no_taxonomy_archives_are_served() {
		( new MarkdownRouter() )->register();

		$this->assertSame( array(), Praline\Vendor\MarkdownAlternate\TaxonomySupport::get_supported_taxonomies() );
	}

	public function test_bonbon_gets_a_category_archives_html() {
		( new MarkdownRouter() )->register();
		$category = self::factory()->category->create( array( 'slug' => 'baseball' ) );
		self::factory()->post->create( array( 'post_category' => array( $category ) ) );

		$this->assertNull( $this->redirect_from( get_category_link( $category ) ) );
	}

	/**
	 * The post upstream's parse_markdown_url() finds for a request path.
	 */
	private function post_for_md( string $request_uri ): ?int {
		$_SERVER['REQUEST_URI'] = $request_uri;
		$wp                     = new WP();
		( new MarkdownRouter() )->parse_markdown_url( $wp );
		return isset( $wp->query_vars['p'] ) ? (int) $wp->query_vars['p'] : null;
	}

	public function test_a_md_address_finds_its_post_at_the_top_of_a_domain() {
		$post = self::factory()->post->create( array( 'post_name' => 'silent-sunday', 'post_date' => '2026-11-02 09:00:00' ) );

		$this->assertSame( $post, $this->post_for_md( '/2026/11/02/silent-sunday.md' ) );
	}

	public function test_a_md_address_finds_its_post_when_the_home_is_in_a_subdirectory() {
		update_option( 'home', 'http://example.org/blog' );
		$post = self::factory()->post->create( array( 'post_name' => 'silent-sunday', 'post_date' => '2026-11-02 09:00:00' ) );

		$this->assertSame( $post, $this->post_for_md( '/blog/2026/11/02/silent-sunday.md' ) );
	}

	public function test_a_md_address_finds_its_page_when_the_home_is_in_a_subdirectory() {
		update_option( 'home', 'http://example.org/blog' );
		$page = self::factory()->post->create( array( 'post_type' => 'page', 'post_name' => 'about' ) );

		$this->assertSame( $page, $this->post_for_md( '/blog/about.md' ) );
	}

	public function test_index_md_finds_the_static_front_page_when_the_home_is_in_a_subdirectory() {
		update_option( 'home', 'http://example.org/blog' );
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $page );

		$this->assertSame( $page, $this->post_for_md( '/blog/index.md' ) );
	}

	public function test_a_md_address_outside_a_subdirectory_home_finds_nothing() {
		update_option( 'home', 'http://example.org/blog' );
		self::factory()->post->create( array( 'post_name' => 'silent-sunday', 'post_date' => '2026-11-02 09:00:00' ) );

		$this->assertNull( $this->post_for_md( '/elsewhere/2026/11/02/silent-sunday.md' ) );
	}

	public function test_the_request_uri_is_left_as_it_was() {
		update_option( 'home', 'http://example.org/blog' );
		self::factory()->post->create( array( 'post_name' => 'silent-sunday', 'post_date' => '2026-11-02 09:00:00' ) );

		$this->post_for_md( '/blog/2026/11/02/silent-sunday.md' );
		$this->assertSame( '/blog/2026/11/02/silent-sunday.md', $_SERVER['REQUEST_URI'] );
	}

	public function test_a_trailing_slash_is_dropped_from_a_md_address() {
		$_SERVER['REQUEST_URI'] = '/about.md/?x=1';

		$this->assertSame( home_url( '/about.md?x=1' ), ( new MarkdownRouter() )->get_trailing_slash_redirect_url() );
	}

	public function test_a_trailing_slash_is_dropped_from_a_md_address_when_the_home_is_in_a_subdirectory() {
		update_option( 'home', 'http://example.org/blog' );
		$_SERVER['REQUEST_URI'] = '/blog/about.md/';

		$this->assertSame( 'http://example.org/blog/about.md', ( new MarkdownRouter() )->get_trailing_slash_redirect_url() );
	}

	public function test_no_trailing_slash_redirect_for_other_addresses() {
		$router = new MarkdownRouter();
		foreach ( array( '/about.md', '/about/', '/about.mdx/' ) as $request_uri ) {
			$_SERVER['REQUEST_URI'] = $request_uri;
			$this->assertNull( $router->get_trailing_slash_redirect_url(), $request_uri );
		}
	}
}
