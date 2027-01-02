<?php
/**
 * Stands in for Yoast SEO: YoastSEO()->meta, which Markdown Alternate asks
 * for a post's or a term's robots values. Everything can be indexed but
 * what a test hides.
 *
 * @package Praline
 */

trait SimulatesYoast {

	/**
	 * Hides posts from search engines.
	 *
	 * @param int ...$post_ids The posts.
	 */
	protected function noindex_posts( int ...$post_ids ): void {
		$this->yoast()->posts = $post_ids;
	}

	/**
	 * Hides categories or tags from search engines.
	 *
	 * @param int ...$term_ids The categories or tags.
	 */
	protected function noindex_terms( int ...$term_ids ): void {
		$this->yoast()->terms = $term_ids;
	}

	/**
	 * What YoastSEO()->meta is, with the function defined the first time.
	 * It can't be undefined again, so what's hidden is forgotten after
	 * each test.
	 */
	private function yoast(): object {
		if ( ! function_exists( 'YoastSEO' ) ) {
			$GLOBALS['praline_test_yoast'] = new class() {
				public array $posts = array();
				public array $terms = array();

				public function for_post( int $id ): object {
					return $this->robots( in_array( $id, $this->posts, true ) );
				}

				public function for_term( int $id ): object {
					return $this->robots( in_array( $id, $this->terms, true ) );
				}

				private function robots( bool $hidden ): object {
					return (object) array( 'robots' => array( 'index' => $hidden ? 'noindex' : 'index' ) );
				}
			};
			eval( 'function YoastSEO() { return (object) array( "meta" => $GLOBALS["praline_test_yoast"] ); }' );
		}
		return $GLOBALS['praline_test_yoast'];
	}

	/**
	 * @after
	 */
	public function forget_what_is_hidden(): void {
		if ( isset( $GLOBALS['praline_test_yoast'] ) ) {
			$GLOBALS['praline_test_yoast']->posts = array();
			$GLOBALS['praline_test_yoast']->terms = array();
		}
	}
}
