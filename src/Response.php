<?php
/**
 * An answer to a request: status, headers and body.
 *
 * @package Praline
 */

namespace Praline;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Built by the router, sent by send(), so the deciding can be tested
 * without sending headers or exiting.
 */
final readonly class Response {

	/**
	 * HTTP status.
	 *
	 * @var int
	 */
	public int $status;

	/**
	 * Headers, name => value.
	 *
	 * @var array<string, string>
	 */
	public array $headers;

	/**
	 * A 200 with a body of the given type.
	 *
	 * @param string                $content_type The Content-Type, without the charset.
	 * @param string                $body         The body.
	 * @param array<string, string> $headers      Any other headers.
	 */
	public function __construct( string $content_type, public string $body, array $headers = array() ) {
		$this->status  = 200;
		$this->headers = array(
			'Content-Type'           => $content_type . '; charset=UTF-8',
			'X-Content-Type-Options' => 'nosniff',
		) + $headers;
	}

	/**
	 * Sends the answer and ends the request.
	 */
	public function send(): never {
		status_header( $this->status );
		foreach ( $this->headers as $name => $value ) {
			header( $name . ': ' . $value );
		}
		if ( 'HEAD' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET' ) ) {
			echo $this->body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Not HTML: OPML serialized by DOMDocument, JSON by wp_json_encode(), Markdown with every title stripped of tags and backslash-escaped (Search::link_text()); sent with its own Content-Type and nosniff.
		}
		exit;
	}
}
