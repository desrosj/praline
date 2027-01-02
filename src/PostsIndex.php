<?php
/**
 * The front page or posts page that lists the latest posts, as Markdown.
 *
 * @package Praline
 */

namespace Praline;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Praline\Vendor\MarkdownAlternate\Output\MarkdownDocument;

/**
 * Where WordPress lists the latest posts (the front page, or the posts
 * page when the front page is a static page), BonBon is sent on to
 * /index.md, or to the posts page's .md, and to /page/2.md and so on for
 * the pages after the first.
 *
 * Those addresses are answered with WordPress's own main query for the
 * page, so the posts, their order, sticky posts and posts_per_page are
 * the ones the HTML page shows. PostsList writes the Markdown.
 *
 * This works the same whichever copy of Markdown Alternate serves the
 * posts, since neither has Markdown for a list of the latest posts.
 */
class PostsIndex {

	/**
	 * Whether the current request is for one of these .md addresses.
	 *
	 * @var bool
	 */
	private bool $matched = false;

	/**
	 * Hooks in: after Markdown Alternate has read the request, and before
	 * its handlers answer (Router::SERVE_PRIORITY).
	 */
	public function register(): void {
		add_action( 'parse_request', array( $this, 'match' ), 20 );
		add_action( 'template_redirect', array( $this, 'handle' ), Router::SERVE_PRIORITY );
	}

	/**
	 * For one of these .md addresses, has WordPress query the page it is
	 * for, as it would for the HTML, and leaves Markdown Alternate out.
	 *
	 * @param \WP $wp WordPress environment instance.
	 */
	public function match( \WP $wp ): void {
		$this->matched = false;

		$paged = $this->requested_page();
		if ( null === $paged ) {
			return;
		}

		$query_vars = array();
		if ( 'page' === get_option( 'show_on_front' ) ) {
			$query_vars['page_id'] = (int) get_option( 'page_for_posts' );
		}
		if ( $paged > 1 ) {
			$query_vars['paged'] = $paged;
		}
		$wp->query_vars = $query_vars;
		$this->matched  = true;

		add_filter( 'redirect_canonical', '__return_false' );
	}

	/**
	 * Answers one of these .md addresses, or sends BonBon on to one.
	 */
	public function handle(): void {
		if ( $this->matched ) {
			if ( is_home() && ! is_404() ) {
				( new Response( 'text/markdown', $this->get_markdown(), array( 'Vary' => 'Accept' ) ) )->send();
			}
			return;
		}

		$url = $this->get_redirect_url();
		if ( null === $url ) {
			return;
		}

		// As MarkdownRouter::handle_accept_negotiation() does.
		if ( apply_filters( 'markdown_alternate_disable_page_cache_on_redirect', true ) ) {
			header( 'Cache-Control: private' );
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
			do_action( 'litespeed_control_set_nocache', 'Content negotiation redirect' );
		}
		header( 'Vary: Accept' );
		wp_safe_redirect( $url, 303 );
		exit;
	}

	/**
	 * Where a request for the HTML list of posts should be sent for its
	 * Markdown, or null to answer it as usual.
	 */
	public function get_redirect_url(): ?string {
		if ( $this->matched || get_query_var( 'markdown_request' ) ) {
			return null;
		}

		$accept = isset( $_SERVER['HTTP_ACCEPT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT'] ) ) : '';
		if ( ! str_contains( $accept, 'text/markdown' ) || ! is_home() || is_404() || null === $this->base_path() ) {
			return null;
		}

		return $this->markdown_url( max( 1, (int) get_query_var( 'paged' ) ) );
	}

	/**
	 * The current page of the list, as Markdown.
	 */
	public function get_markdown(): string {
		$posts_id = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_for_posts' ) : 0;
		$title    = $posts_id ? get_the_title( $posts_id ) : get_bloginfo( 'name' );

		return ( new PostsList( $this->html_url( ... ), $this->markdown_url( ... ) ) )->get_markdown(
			array( 'title' => $title ),
			array( '# ' . MarkdownDocument::decode_entities( $title ) )
		);
	}

	/**
	 * Which page of the list a request is for, or null when it isn't for
	 * one of these .md addresses.
	 */
	private function requested_page(): ?int {
		$base = $this->base_path();
		if ( null === $base ) {
			return null;
		}

		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path        = (string) wp_parse_url( $request_uri, PHP_URL_PATH );
		$home_path   = $this->home_path();
		if ( '' !== $home_path ) {
			if ( ! str_starts_with( $path, $home_path . '/' ) ) {
				return null;
			}
			$path = substr( $path, strlen( $home_path ) );
		}

		if ( ( '' === $base ? '/index.md' : $base . '.md' ) === $path ) {
			// A page named "index" keeps /index.md, as in Markdown Alternate.
			return '' === $base && url_to_postid( home_url( '/index' ) ) ? null : 1;
		}

		$pattern = '#^' . preg_quote( $base . '/' . $GLOBALS['wp_rewrite']->pagination_base . '/', '#' ) . '([1-9][0-9]*)\.md$#';
		if ( preg_match( $pattern, $path, $matches ) && (int) $matches[1] > 1 ) {
			return (int) $matches[1];
		}
		return null;
	}

	/**
	 * The list's Markdown address for a page of it.
	 *
	 * @param int $paged The page, from 1.
	 */
	public function markdown_url( int $paged ): string {
		$base = (string) $this->base_path();
		if ( 1 === $paged ) {
			return home_url( '' === $base ? '/index.md' : $base . '.md' );
		}
		return home_url( $base . '/' . $GLOBALS['wp_rewrite']->pagination_base . '/' . $paged . '.md' );
	}

	/**
	 * The list's HTML address for a page of it.
	 *
	 * @param int $paged The page, from 1.
	 */
	private function html_url( int $paged ): string {
		$base = (string) $this->base_path();
		if ( 1 === $paged ) {
			return home_url( $base . '/' );
		}
		return home_url( user_trailingslashit( $base . '/' . $GLOBALS['wp_rewrite']->pagination_base . '/' . $paged, 'paged' ) );
	}

	/**
	 * Where the list is, from the site's home with no trailing slash: ''
	 * for the front page, '/blog' for a posts page, or null when there is
	 * no list of the latest posts with Markdown for anyone to read.
	 */
	private function base_path(): ?string {
		if ( 'page' !== get_option( 'show_on_front' ) ) {
			return '';
		}

		$posts_page = get_post( (int) get_option( 'page_for_posts' ) );
		if ( ! $posts_page instanceof \WP_Post || 'publish' !== get_post_status( $posts_page ) || '' !== $posts_page->post_password ) {
			return null;
		}

		$path = (string) wp_parse_url( (string) get_permalink( $posts_page ), PHP_URL_PATH );
		$home = $this->home_path();
		if ( '' !== $home && str_starts_with( $path, $home . '/' ) ) {
			$path = substr( $path, strlen( $home ) );
		}
		$path = untrailingslashit( $path );
		return '' === $path ? null : $path;
	}

	/**
	 * The path of the site's home, with no trailing slash.
	 */
	private function home_path(): string {
		return rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
	}
}
