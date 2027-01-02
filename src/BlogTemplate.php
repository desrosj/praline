<?php
/**
 * What a block theme's template shows around its list of posts, and how
 * much of each post the list shows.
 *
 * @package Praline
 */

namespace Praline;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Read from the block template WordPress would use for the front page, the
 * posts page, or a category or tag archive. Only its main part is kept: the
 * blocks in the Group whose tag is <main>, or, in a template without one,
 * every top-level block but the template parts (the header and footer). The
 * Query Loop that shows the page's own posts (inherit: true) is taken out,
 * with a mark left where it was, since PostsList lists the posts itself. So
 * are an archive's title and description, which TermArchives puts first.
 */
final class BlogTemplate {

	/**
	 * A paragraph left where the list of posts goes: only letters, so it
	 * comes through the conversion to Markdown as it is.
	 */
	const MARK = 'pralinepostslistgoeshere';

	/**
	 * Each post whole.
	 */
	const FULL = 'full';

	/**
	 * Each post's excerpt.
	 */
	const EXCERPT = 'excerpt';

	/**
	 * Only each post's title.
	 */
	const TITLE = 'title';

	/**
	 * Sets up.
	 *
	 * @param array    $blocks         The main part's blocks, with the mark for the list.
	 * @param string   $show           How much of each post the list shows: FULL, EXCERPT or TITLE.
	 * @param int|null $excerpt_length The excerpts' length in words, or null for WordPress's.
	 */
	private function __construct(
		public readonly array $blocks,
		public readonly string $show,
		public readonly ?int $excerpt_length
	) {
	}

	/**
	 * The template for the current request, when the theme uses block
	 * templates and the one it would use lists the page's own posts.
	 */
	public static function for_request(): ?self {
		if ( ! wp_is_block_theme() && ! current_theme_supports( 'block-templates' ) ) {
			return null;
		}

		$hierarchy = self::hierarchy();

		// A theme's PHP template comes before any block template less specific than it, as in locate_block_template().
		$php_template = locate_template( array_map( static fn( string $slug ) => $slug . '.php', $hierarchy ) );
		if ( '' !== $php_template ) {
			$hierarchy = array_slice( $hierarchy, 0, 1 + (int) array_search( basename( $php_template, '.php' ), $hierarchy, true ) );
		}

		$template = resolve_block_template( $hierarchy[0], $hierarchy, $php_template );
		if ( ! $template instanceof \WP_Block_Template || '' === trim( (string) $template->content ) ) {
			return null;
		}

		return self::from_content( $template->content );
	}

	/**
	 * The names of the templates for the current request, in the order
	 * template-loader.php tries them.
	 *
	 * @return string[]
	 */
	private static function hierarchy(): array {
		if ( is_category() || is_tag() ) {
			$type = is_category() ? 'category' : 'tag';
			$term = get_queried_object();
			return array( $type . '-' . urldecode( $term->slug ), $type . '-' . $term->slug, $type . '-' . $term->term_id, $type, 'archive', 'index' );
		}
		return is_front_page() ? array( 'front-page', 'home', 'index' ) : array( 'home', 'index' );
	}

	/**
	 * Read from a template's block markup, or null when no Query Loop in
	 * its main part lists the page's own posts.
	 *
	 * @param string $content The template's block markup.
	 */
	public static function from_content( string $content ): ?self {
		$blocks = parse_blocks( $content );
		// Patterns in the template, swapped for their blocks (WordPress 6.6 and later).
		if ( function_exists( 'resolve_pattern_blocks' ) ) {
			$blocks = resolve_pattern_blocks( $blocks );
		}
		$blocks = self::main_part( $blocks );

		$query = self::find( $blocks, static fn( array $block ) => 'core/query' === $block['blockName'] && ! empty( $block['attrs']['query']['inherit'] ) );
		if ( null === $query ) {
			return null;
		}

		$excerpt_length = null;
		if ( null !== self::find( $query['innerBlocks'], static fn( array $block ) => 'core/post-content' === $block['blockName'] ) ) {
			$show = self::FULL;
		} else {
			$excerpt = self::find( $query['innerBlocks'], static fn( array $block ) => 'core/post-excerpt' === $block['blockName'] );
			$show    = null === $excerpt ? self::TITLE : self::EXCERPT;
			if ( isset( $excerpt['attrs']['excerptLength'] ) ) {
				$excerpt_length = max( 1, (int) $excerpt['attrs']['excerptLength'] );
			}
		}

		return new self( self::replace_query( self::without_archive_title( $blocks ) ), $show, $excerpt_length );
	}

	/**
	 * The template's main part, rendered, as Markdown on either side of
	 * where the list of posts goes.
	 *
	 * @param callable $to_markdown Turns HTML into Markdown.
	 * @return string[] What comes before the list, and what comes after.
	 */
	public function around_the_list( callable $to_markdown ): array {
		$html     = do_shortcode( do_blocks( serialize_blocks( $this->blocks ) ) );
		$markdown = (string) $to_markdown( $html );
		$parts    = explode( self::MARK, $markdown, 2 );

		return array( trim( $parts[0] ), trim( $parts[1] ?? '' ) );
	}

	/**
	 * The blocks of the Group whose tag is <main>, or every top-level
	 * block but the template parts.
	 *
	 * @param array $blocks Parsed blocks.
	 */
	private static function main_part( array $blocks ): array {
		$main = self::find( $blocks, static fn( array $block ) => 'core/group' === $block['blockName'] && 'main' === ( $block['attrs']['tagName'] ?? '' ) );
		if ( null !== $main ) {
			return $main['innerBlocks'];
		}

		return array_values( array_filter( $blocks, static fn( array $block ) => 'core/template-part' !== $block['blockName'] ) );
	}

	/**
	 * The first block, depth first, that matches.
	 *
	 * @param array    $blocks  Parsed blocks.
	 * @param callable $matches Whether a block is the one.
	 */
	private static function find( array $blocks, callable $matches ): ?array {
		foreach ( $blocks as $block ) {
			if ( $matches( $block ) ) {
				return $block;
			}
			$found = self::find( $block['innerBlocks'] ?? array(), $matches );
			if ( null !== $found ) {
				return $found;
			}
		}
		return null;
	}

	/**
	 * The blocks, with the ones that show the archive's title, name or
	 * description emptied. The ones in a list of terms are about those terms.
	 *
	 * @param array $blocks Parsed blocks.
	 */
	private static function without_archive_title( array $blocks ): array {
		foreach ( $blocks as $i => $block ) {
			if ( in_array( $block['blockName'], array( 'core/term-name', 'core/term-description' ), true )
				|| ( 'core/query-title' === $block['blockName'] && 'archive' === ( $block['attrs']['type'] ?? '' ) ) ) {
				$blocks[ $i ] = parse_blocks( ' ' )[0];
			} elseif ( 'core/terms-query' !== $block['blockName'] && ! empty( $block['innerBlocks'] ) ) {
				$blocks[ $i ]['innerBlocks'] = self::without_archive_title( $block['innerBlocks'] );
			}
		}
		return $blocks;
	}

	/**
	 * The blocks, with the first Query Loop that lists the page's own
	 * posts swapped for the mark.
	 *
	 * @param array $blocks Parsed blocks.
	 * @param bool  $done   Whether it has been swapped already.
	 */
	private static function replace_query( array $blocks, bool &$done = false ): array {
		foreach ( $blocks as $i => $block ) {
			if ( $done ) {
				break;
			}
			if ( 'core/query' === $block['blockName'] && ! empty( $block['attrs']['query']['inherit'] ) ) {
				$blocks[ $i ] = parse_blocks( '<!-- wp:paragraph --><p>' . self::MARK . '</p><!-- /wp:paragraph -->' )[0];
				$done         = true;
				break;
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				$blocks[ $i ]['innerBlocks'] = self::replace_query( $block['innerBlocks'], $done );
			}
		}
		return $blocks;
	}
}
