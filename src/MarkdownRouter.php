<?php
/**
 * The bundled Markdown Alternate router, with BonBon's rule for which HTML
 * addresses send Accept: text/markdown on to Markdown.
 *
 * @package Praline
 */

namespace Praline;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Praline\Vendor\MarkdownAlternate\Router\RewriteHandler;
use WP_Post;

/**
 * Upstream serves .md addresses and ?format=markdown, and this keeps all
 * of that. Only its Accept redirect is replaced, because upstream sends on
 * any singular address: a password-protected post to a .md that answers
 * 403, and an attachment or another post type without Markdown to one
 * that 404s. Here only a post or page with Markdown for anyone to read is
 * sent on, to its .md on this site, and a category or tag archive to the
 * .md that TermArchives answers; everything else answers with its HTML.
 *
 * Upstream also serves category and tag archives as Markdown, but only the
 * first 100 posts of each. That's turned off here, for TermArchives.
 *
 * And upstream builds a .md address's post URL, and its trailing-slash
 * redirect, by adding the whole request path to home_url(). On a site whose
 * home is in a subdirectory, that path already starts with it, so /blog/a.md
 * was looked up as /blog/blog/a and answered 404. Here the home path comes
 * off first (Markdown Alternate 1.3.0, RewriteHandler.php:112-195, 463-475).
 */
class MarkdownRouter extends RewriteHandler {

	/**
	 * Registers upstream's hooks, with its taxonomy archives turned off.
	 */
	public function register(): void {
		parent::register();
		add_filter( 'markdown_alternate_supported_taxonomies', '__return_empty_array' );
	}

	/**
	 * Finds the post a .md address is for, as upstream does, with the
	 * request's path taken from the site's home.
	 *
	 * @param \WP $wp WordPress environment instance.
	 */
	public function parse_markdown_url( \WP $wp ): void {
		if ( ! isset( $_SERVER['REQUEST_URI'] ) ) {
			parent::parse_markdown_url( $wp );
			return;
		}

		// Upstream reads, unslashes and escapes it; it's only shortened here.
		$request_uri = $_SERVER['REQUEST_URI']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$home_path   = $this->get_home_path();
		if ( '' === $home_path || ! str_starts_with( $request_uri, $home_path . '/' ) ) {
			parent::parse_markdown_url( $wp );
			return;
		}

		$_SERVER['REQUEST_URI'] = substr( $request_uri, strlen( $home_path ) );
		try {
			parent::parse_markdown_url( $wp );
		} finally {
			$_SERVER['REQUEST_URI'] = $request_uri;
		}
	}

	/**
	 * Sends a .md address with a trailing slash on to the one without,
	 * then answers as upstream does.
	 */
	public function handle_markdown_request(): void {
		if ( get_query_var( 'markdown_request' ) ) {
			$url = $this->get_trailing_slash_redirect_url();
			if ( null !== $url ) {
				wp_safe_redirect( $url, 301 );
				exit;
			}
		}

		parent::handle_markdown_request();
	}

	/**
	 * Where a .md address with a trailing slash is sent, /blog/a.md/ to
	 * /blog/a.md with any query kept, or null for any other address.
	 */
	public function get_trailing_slash_redirect_url(): ?string {
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path        = (string) wp_parse_url( $request_uri, PHP_URL_PATH );
		if ( ! str_ends_with( $path, '.md/' ) ) {
			return null;
		}

		$home_path = $this->get_home_path();
		if ( '' !== $home_path ) {
			if ( ! str_starts_with( $path, $home_path . '/' ) ) {
				return null;
			}
			$path = substr( $path, strlen( $home_path ) );
		}

		$url   = home_url( rtrim( $path, '/' ) );
		$query = (string) wp_parse_url( $request_uri, PHP_URL_QUERY );
		return esc_url_raw( '' === $query ? $url : $url . '?' . $query );
	}

	/**
	 * The path of the site's home, with no trailing slash: '' at the top
	 * of a domain, '/blog' in a subdirectory.
	 */
	private function get_home_path(): string {
		return rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
	}

	/**
	 * Where the current request should be sent for its Markdown, or null
	 * to answer it as usual.
	 */
	public function get_redirect_url(): ?string {
		if ( get_query_var( 'markdown_request' ) ) {
			return null;
		}

		$accept = isset( $_SERVER['HTTP_ACCEPT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT'] ) ) : '';
		if ( ! str_contains( $accept, 'text/markdown' ) ) {
			return null;
		}

		if ( is_category() || is_tag() ) {
			return ( new TermArchives() )->current_markdown_url();
		}

		if ( ! is_singular() ) {
			return null;
		}

		$post = get_queried_object();
		if ( ! $post instanceof WP_Post || ! Servable::is_servable( $post ) ) {
			return null;
		}

		return Servable::markdown_url( $post );
	}

	/**
	 * Sends the request on to its Markdown with a 303, keeping upstream's
	 * cache handling (Markdown Alternate 1.3.0, RewriteHandler.php:597-611).
	 */
	public function handle_accept_negotiation(): void {
		$url = $this->get_redirect_url();
		if ( null === $url ) {
			return;
		}

		// Keep shared and WordPress page caches from storing the redirect.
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
}
