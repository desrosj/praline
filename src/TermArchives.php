<?php
/**
 * Category and tag archives, as Markdown.
 *
 * @package Praline
 */

namespace Praline;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Praline\Vendor\MarkdownAlternate\Router\UrlConverter;
use Praline\Vendor\MarkdownAlternate\TaxonomySupport;
use WP_Term;

/**
 * BonBon is sent on from /category/x/ to /category/x.md, from
 * /category/x/page/2/ to /category/x/page/2.md, and the same for tags
 * (MarkdownRouter sends the redirect). The HTML links to the same addresses.
 *
 * As PostsIndex does, this answers them with WordPress's own main query for
 * the archive, so each page has the posts the same page of the HTML has.
 * Upstream can serve these archives too, but lists only the first 100 posts,
 * so its version stays off. With the standalone Markdown Alternate active,
 * this isn't started, and that plugin serves them its own way.
 */
class TermArchives {

	/**
	 * The taxonomies whose archives have Markdown.
	 */
	const TAXONOMIES = array( 'category', 'post_tag' );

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
		add_action( 'wp_head', array( $this, 'output_alternate_link' ), 5 );

		// Hidden from search engines, hidden here: what NoindexPolicy does for posts.
		add_filter( 'markdown_alternate_skip_noindexed_terms', '__return_true' );
		// Even if a site has turned upstream's archives on, these are answered here.
		add_filter( 'markdown_alternate_supported_taxonomies', array( $this, 'leave_out_of_upstream' ), PHP_INT_MAX );
	}

	/**
	 * The taxonomies upstream serves, without the ones served here.
	 *
	 * @param mixed $taxonomies Taxonomy names.
	 */
	public function leave_out_of_upstream( mixed $taxonomies ): array {
		return array_diff( array_filter( (array) $taxonomies, 'is_string' ), self::TAXONOMIES );
	}

	/**
	 * For one of these .md addresses, has WordPress query the archive it is
	 * for, as it would for the HTML, and leaves Markdown Alternate out.
	 *
	 * @param \WP $wp WordPress environment instance.
	 */
	public function match( \WP $wp ): void {
		$this->matched = false;

		[ $term, $paged ] = $this->requested_page();
		if ( null === $term ) {
			return;
		}

		$wp->query_vars = array( 'category' === $term->taxonomy ? 'category_name' : 'tag' => $term->slug );
		if ( $paged > 1 ) {
			$wp->query_vars['paged'] = $paged;
		}
		$this->matched = true;

		add_filter( 'redirect_canonical', '__return_false' );
	}

	/**
	 * Answers one of these .md addresses. A page past the last is left to
	 * WordPress, which has made it a 404.
	 */
	public function handle(): void {
		if ( $this->matched && ( is_category() || is_tag() ) ) {
			( new Response( 'text/markdown', $this->get_markdown(), array( 'Vary' => 'Accept' ) ) )->send();
		}
	}

	/**
	 * Links the archive's HTML to its Markdown, as Markdown Alternate does
	 * for a post.
	 */
	public function output_alternate_link(): void {
		$url = $this->current_markdown_url();
		if ( null !== $url ) {
			printf( '<link rel="alternate" type="text/markdown" href="%s" />' . "\n", esc_url( $url ) );
		}
	}

	/**
	 * The Markdown address of the page of the archive being shown, or null
	 * when it has none, or the request is for anything else.
	 */
	public function current_markdown_url(): ?string {
		$term = is_category() || is_tag() ? get_queried_object() : null;
		$base = $term instanceof WP_Term ? $this->base_url( $term ) : null;
		if ( null === $base ) {
			return null;
		}

		// Only for the archive as it is: not for its feed, two tags at once (/tag/a+b/), or a search in it.
		$asked_for = (string) ( $GLOBALS['wp']->query_vars[ is_category() ? 'category_name' : 'tag' ] ?? '' );
		if ( is_feed() || sanitize_title( wp_basename( $asked_for ) ) !== $term->slug || $this->request_has_query_vars() ) {
			return null;
		}

		$url = $this->markdown_url( $base, max( 1, (int) get_query_var( 'paged' ) ) );
		return $this->is_a_posts( $url ) ? null : $url;
	}

	/**
	 * The current page of the archive, as Markdown.
	 */
	public function get_markdown(): string {
		$term        = get_queried_object();
		$base        = (string) $this->base_url( $term );
		$name        = (string) single_term_title( '', false );
		$description = term_description();
		$summary     = wp_strip_all_tags( $description, true );
		$list        = new PostsList(
			fn( int $paged ) => $this->html_url( $term, $paged ),
			fn( int $paged ) => $this->markdown_url( $base, $paged ),
			true
		);

		return $list->get_markdown(
			array(
				'title'       => $name,
				'description' => '' === $summary ? null : $summary,
			),
			array(
				// A name isn't Markdown: link_text() keeps links and HTML from being read in it, and this the rest.
				'# ' . addcslashes( Search::link_text( $name ), '*_`~#' ),
				$list->to_markdown( $description ),
			)
		);
	}

	/**
	 * The category or tag, and the page of its archive, a request for one of
	 * these .md addresses is for.
	 *
	 * @return array{0: WP_Term|null, 1: int} No term when it's for anything else.
	 */
	private function requested_page(): array {
		// MarkdownRouter sends /category/x.md/ on to the address without the last slash.
		$path = rawurldecode( (string) wp_parse_url( $this->request_uri(), PHP_URL_PATH ) );
		if ( ! str_ends_with( $path, '.md' ) ) {
			return array( null, 1 );
		}
		$path = substr( $path, 0, -3 );

		// As WordPress reads /x/page/2/: page 2 of x, or a category "2" in "page" when there's no x.
		$pages   = array( array( $path, 1 ) );
		$pattern = '#^(.+)/' . preg_quote( $GLOBALS['wp_rewrite']->pagination_base, '#' ) . '/([1-9][0-9]*)$#';
		if ( preg_match( $pattern, $path, $matches ) && (int) $matches[2] > 1 ) {
			array_unshift( $pages, array( $matches[1], (int) $matches[2] ) );
		}

		foreach ( $pages as [ $term_path, $paged ] ) {
			$term = $this->find_term( $term_path );
			if ( null === $term ) {
				continue;
			}
			$url = $this->markdown_url( (string) $this->base_url( $term ), $paged );
			if ( ! url_to_postid( substr( $url, 0, -3 ) ) && ! $this->is_a_posts( $url ) ) {
				return array( $term, $paged );
			}
		}
		return array( null, 1 );
	}

	/**
	 * The category or tag whose archive is at a path. It's found by its slug,
	 * the path's last part, and then must be at the whole path, so nested
	 * categories and changed bases are followed.
	 *
	 * @param string $path The archive's path, as path() gives it.
	 */
	private function find_term( string $path ): ?WP_Term {
		$terms = get_terms(
			array(
				'taxonomy'   => self::TAXONOMIES,
				'slug'       => wp_basename( $path ),
				'hide_empty' => false,
			)
		);
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$base = $this->base_url( $term );
			if ( null !== $base && $this->path( $base ) === $path ) {
				return $term;
			}
		}
		return null;
	}

	/**
	 * Whether a .md address is already a post's, or the front page's, which
	 * then keeps it. On a site with its posts at /news.html and, through
	 * another plugin, its categories at /news/, both would have /news.md.
	 *
	 * @param string $markdown_url The .md address.
	 */
	private function is_a_posts( string $markdown_url ): bool {
		global $wp_rewrite;

		if ( home_url( '/index.md' ) === $markdown_url ) {
			return true;
		}

		// Looking up an address takes a few queries, so only the extensions in use.
		$permalinks = $wp_rewrite->permalink_structure . ' ' . $wp_rewrite->get_page_permastruct();
		foreach ( UrlConverter::PERMALINK_EXTENSIONS as $extension ) {
			if ( str_contains( $permalinks, $extension ) && url_to_postid( substr( $markdown_url, 0, -3 ) . $extension ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * A category's or tag's archive address with no trailing slash, which its
	 * .md addresses are built on, or null when it has no Markdown: with plain
	 * permalinks (/?cat=3), or hidden from search engines.
	 *
	 * @param WP_Term $term The category or tag.
	 */
	private function base_url( WP_Term $term ): ?string {
		if ( ! in_array( $term->taxonomy, self::TAXONOMIES, true ) || TaxonomySupport::should_skip_noindexed( $term ) ) {
			return null;
		}

		$link = get_term_link( $term );
		if ( is_wp_error( $link ) || str_contains( $link, '?' ) ) {
			return null;
		}
		return untrailingslashit( $link );
	}

	/**
	 * The Markdown address of a page of an archive.
	 *
	 * @param string $base  The archive's base_url().
	 * @param int    $paged The page, from 1.
	 */
	private function markdown_url( string $base, int $paged ): string {
		return $base . ( $paged > 1 ? '/' . $GLOBALS['wp_rewrite']->pagination_base . '/' . $paged : '' ) . '.md';
	}

	/**
	 * The HTML address of a page of an archive.
	 *
	 * @param WP_Term $term  The category or tag.
	 * @param int     $paged The page, from 1.
	 */
	private function html_url( WP_Term $term, int $paged ): string {
		$link = (string) get_term_link( $term );
		if ( 1 === $paged ) {
			return $link;
		}
		return untrailingslashit( $link ) . user_trailingslashit( '/' . $GLOBALS['wp_rewrite']->pagination_base . '/' . $paged, 'paged' );
	}

	/**
	 * The path of an address, to compare: decoded, since one %d7 can be
	 * another's %D7, and with no trailing slash.
	 *
	 * @param string $url An address.
	 */
	private function path( string $url ): string {
		return untrailingslashit( rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );
	}

	/**
	 * The current request's path and query.
	 */
	private function request_uri(): string {
		return isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
	}

	/**
	 * Whether the current request's query asks WordPress for something, as
	 * ?orderby=title does and ?utm_source=x doesn't.
	 */
	private function request_has_query_vars(): bool {
		wp_parse_str( (string) wp_parse_url( $this->request_uri(), PHP_URL_QUERY ), $query );
		return (bool) array_intersect( array_keys( $query ), $GLOBALS['wp']->public_query_vars );
	}
}
