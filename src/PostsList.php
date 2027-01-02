<?php
/**
 * A page of a list of posts, as Markdown.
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
 * Lists the posts WordPress's main query found for the page, in its order.
 * How much of each post is shown follows the theme: in a block theme, what
 * its template's Query Loop shows, with the rest of the template's main
 * part around the list; in a classic theme, whose PHP templates can't be
 * read, what the site's feeds show (Settings > Reading, "For each post in a
 * feed, include").
 */
class PostsList {

	/**
	 * Sets up.
	 *
	 * @param \Closure $html_url     Gives the HTML address of a page of the list, by its number, from 1.
	 * @param \Closure $markdown_url Gives its Markdown address.
	 * @param bool     $only_public  Whether to leave out the posts not everyone can read, rather than link them to their HTML.
	 */
	public function __construct(
		private readonly \Closure $html_url,
		private readonly \Closure $markdown_url,
		private readonly bool $only_public = false
	) {
	}

	/**
	 * The current page of the list, as Markdown.
	 *
	 * @param array<string, string|null> $about    The front matter that says what the list is: its title, and so on.
	 * @param string[]                   $sections The Markdown that goes before everything else, its title first.
	 */
	public function get_markdown( array $about, array $sections ): string {
		global $wp_query;

		$paged = max( 1, (int) get_query_var( 'paged' ) );
		$last  = max( 1, (int) $wp_query->max_num_pages );

		$fields = $about + array(
			'link'    => ( $this->html_url )( $paged ),
			'urlPrev' => $paged < $last ? ( $this->markdown_url )( $paged + 1 ) : null,
			'urlNext' => $paged > 1 ? ( $this->markdown_url )( $paged - 1 ) : null,
		);
		$lines  = array( '---' );
		foreach ( array_filter( $fields, 'is_string' ) as $key => $value ) {
			$lines[] = $key . ': ' . MarkdownDocument::format_yaml_value( FrontMatter::one_line( $value, 'string' ), 'string' );
		}
		$lines[] = '---';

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
			$post = get_post();
			if ( $this->only_public && ! Servable::is_public( $post ) ) {
				continue;
			}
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

		if ( $entries ) {
			return implode( "\n\n", $entries );
		}
		return $wp_query->post_count ? __( 'The posts on this page can\'t be shown here.', 'praline' ) : __( 'Nothing has been posted yet.', 'praline' );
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
}
