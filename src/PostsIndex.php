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

use Praline\Vendor\MarkdownAlternate\Converter\MarkdownConverter;
use Praline\Vendor\MarkdownAlternate\Output\MarkdownDocument;

/**
 * Where WordPress lists the latest posts (the front page, or the posts
 * page when the front page is a static page), BonBon is sent on to
 * /index.md, or to the posts page's .md, and to /page/2.md and so on for
 * the pages after the first. The HTML links to the same addresses.
 *
 * Those addresses are answered with WordPress's own main query for the
 * page, so the posts, their order, sticky posts and posts_per_page are
 * the ones the HTML page shows. How much of each post is shown follows the
 * theme: in a block theme, what its template's Query Loop shows, with the
 * rest of the template's main part around the list; in a classic theme,
 * whose PHP templates can't be read, what the site's feeds show (Settings
 * > Reading, "For each post in a feed, include").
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
		add_action( 'wp_head', array( $this, 'output_alternate_link' ), 5 );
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

			// Batcache, WordPress.com's page cache, reads none of the above.
			if ( function_exists( 'batcache_cancel' ) ) {
				batcache_cancel();
			}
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
		if ( ! str_contains( $accept, 'text/markdown' ) ) {
			return null;
		}

		return $this->current_markdown_url();
	}

	/**
	 * Links the HTML list of posts to its Markdown, as Markdown Alternate
	 * does for a post.
	 *
	 * Some hosts' caches answer BonBon with the HTML they saved for a
	 * browser, so WordPress never gets to send it on. BonBon follows this
	 * link when it's given HTML, and the link is in the saved copy too.
	 */
	public function output_alternate_link(): void {
		$url = $this->current_markdown_url();
		if ( null !== $url ) {
			printf( '<link rel="alternate" type="text/markdown" href="%s" />' . "\n", esc_url( $url ) );
		}
	}

	/**
	 * The Markdown address of the page of the list being shown, or null
	 * when the request is for anything else.
	 */
	private function current_markdown_url(): ?string {
		if ( ! is_home() || is_404() || null === $this->base_path() ) {
			return null;
		}

		return $this->markdown_url( max( 1, (int) get_query_var( 'paged' ) ) );
	}

	/**
	 * The current page of the list, as Markdown.
	 */
	public function get_markdown(): string {
		global $wp_query;

		$paged    = max( 1, (int) get_query_var( 'paged' ) );
		$last     = max( 1, (int) $wp_query->max_num_pages );
		$posts_id = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_for_posts' ) : 0;
		$title    = $posts_id ? get_the_title( $posts_id ) : get_bloginfo( 'name' );

		$fields = array(
			'title'   => $title,
			'link'    => $this->html_url( $paged ),
			'urlPrev' => $paged < $last ? $this->markdown_url( $paged + 1 ) : null,
			'urlNext' => $paged > 1 ? $this->markdown_url( $paged - 1 ) : null,
		);
		$lines  = array( '---' );
		foreach ( array_filter( $fields, 'is_string' ) as $key => $value ) {
			$lines[] = $key . ': ' . MarkdownDocument::format_yaml_value( FrontMatter::one_line( $value, 'string' ), 'string' );
		}
		$lines[] = '---';

		$sections = array( '# ' . MarkdownDocument::decode_entities( $title ) );

		$template = BlogTemplate::for_request();
		if ( null !== $template ) {
			[ $before, $after ] = $template->around_the_list( $this->to_markdown( ... ) );
			$show               = $template->show;
			$excerpt_length     = $template->excerpt_length;
		} else {
			$before         = '';
			$after          = '';
			$show           = get_option( 'rss_use_excerpt' ) ? BlogTemplate::EXCERPT : BlogTemplate::FULL;
			$excerpt_length = null;
		}

		$sections[] = $before;
		$sections[] = $this->list_posts( $show, $excerpt_length );
		$sections[] = $after;

		$links = array();
		if ( null !== $fields['urlPrev'] ) {
			$links[] = '[' . __( 'Older posts', 'praline' ) . '](' . $fields['urlPrev'] . ')';
		}
		if ( null !== $fields['urlNext'] ) {
			$links[] = '[' . __( 'Newer posts', 'praline' ) . '](' . $fields['urlNext'] . ')';
		}
		$sections[] = implode( ' · ', $links );

		return implode( "\n", $lines ) . "\n\n" . implode( "\n\n", array_filter( $sections, static fn( string $s ) => '' !== trim( $s ) ) ) . "\n";
	}

	/**
	 * The line under a post's title: its date, in italics so it stands
	 * apart from the text.
	 *
	 * @param \WP_Post $post The post.
	 */
	private static function published_on( \WP_Post $post ): string {
		/* translators: %s: The post's date. */
		$text = sprintf( __( 'Published on: %s', 'praline' ), get_the_date( '', $post ) );

		// A date format can hold characters Markdown reads: keep them as they are.
		return '*' . addcslashes( $text, '\\*_[]<>&`' ) . '*';
	}

	/**
	 * The main query's posts: each one's title, linked to its Markdown,
	 * its date, and as much of it as the page shows.
	 *
	 * @param string   $show           BlogTemplate::FULL, EXCERPT or TITLE.
	 * @param int|null $excerpt_length The excerpts' length in words, or null for WordPress's.
	 */
	private function list_posts( string $show, ?int $excerpt_length ): string {
		global $wp_query;

		$length = static fn() => $excerpt_length;
		if ( null !== $excerpt_length ) {
			add_filter( 'excerpt_length', $length, PHP_INT_MAX );
		}

		$entries = array();
		$wp_query->rewind_posts();
		while ( $wp_query->have_posts() ) {
			$wp_query->the_post();
			$post     = get_post();
			$servable = Servable::is_servable( $post );
			$url      = $servable ? Servable::markdown_url( $post ) : Servable::local_permalink( $post );
			$entry    = '## [' . Search::link_text( get_the_title( $post ) ) . '](' . $url . ")\n\n" . self::published_on( $post );

			$html = '';
			if ( $servable && BlogTemplate::FULL === $show ) {
				// Inside the loop, so a <!--more--> cuts it as the page does.
				$html = (string) apply_filters( 'the_content', get_the_content() );
			} elseif ( $servable && BlogTemplate::EXCERPT === $show ) {
				$html = wpautop( get_the_excerpt( $post ) );
			}
			$body = $this->to_markdown( $html );
			if ( '' !== $body ) {
				$entry .= "\n\n" . $body;
			}
			$entries[] = $entry;
		}
		wp_reset_postdata();

		if ( null !== $excerpt_length ) {
			remove_filter( 'excerpt_length', $length, PHP_INT_MAX );
		}

		return $entries ? implode( "\n\n", $entries ) : __( 'Nothing has been posted yet.', 'praline' );
	}

	/**
	 * HTML as Markdown, the way Markdown Alternate converts a post, or as
	 * plain text when it can't be converted.
	 *
	 * @param string $html HTML.
	 */
	public function to_markdown( string $html ): string {
		$html = $this->clean_code_blocks( $html );
		try {
			return trim( ( new MarkdownConverter() )->convert( $html ) );
		} catch ( \Throwable $e ) {
			return trim( MarkdownDocument::decode_entities( wp_strip_all_tags( $html ) ) );
		}
	}

	/**
	 * Code blocks with the markup syntax highlighters add taken out, as
	 * Markdown Alternate does (ContentRenderer::strip_code_block_markup()).
	 *
	 * @param string $html HTML.
	 */
	private function clean_code_blocks( string $html ): string {
		return (string) preg_replace_callback(
			'/<pre([^>]*)>(.*?)<\/pre>/is',
			static function ( array $matches ): string {
				$lang  = preg_match( '/<code[^>]*class="[^"]*language-(\w+)[^"]*"[^>]*>/i', $matches[2], $lang_match ) ? $lang_match[1] : '';
				$clean = html_entity_decode( wp_strip_all_tags( $matches[2] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				return '<pre><code' . ( $lang ? ' class="language-' . $lang . '"' : '' ) . '>' . htmlspecialchars( $clean, ENT_NOQUOTES, 'UTF-8' ) . '</code></pre>';
			},
			$html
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
