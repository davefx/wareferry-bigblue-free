<?php
/**
 * HTTP response value object.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Http;

defined( 'ABSPATH' ) || exit;

/**
 * The outcome of one HTTP request. A transport failure (no response at all) has status 0
 * and a non-empty error.
 */
final class HttpResponse {

	/**
	 * HTTP status, or 0 when no response was received.
	 *
	 * @var int
	 */
	private int $status;

	/**
	 * Response body.
	 *
	 * @var string
	 */
	private string $body;

	/**
	 * Transport error message, when there was no response.
	 *
	 * @var string
	 */
	private string $error;

	/**
	 * Constructor.
	 *
	 * @param int    $status HTTP status, or 0.
	 * @param string $body   Response body.
	 * @param string $error  Transport error message.
	 */
	public function __construct( int $status, string $body, string $error = '' ) {
		$this->status = $status;
		$this->body   = $body;
		$this->error  = $error;
	}

	/**
	 * A transport failure.
	 *
	 * @param string $error What went wrong.
	 */
	public static function failure( string $error ): self {
		return new self( 0, '', $error );
	}

	/**
	 * HTTP status, or 0.
	 */
	public function get_status(): int {
		return $this->status;
	}

	/**
	 * Response body.
	 */
	public function get_body(): string {
		return $this->body;
	}

	/**
	 * Transport error message.
	 */
	public function get_error(): string {
		return $this->error;
	}

	/**
	 * Whether the request never got a response.
	 */
	public function is_transport_failure(): bool {
		return 0 === $this->status;
	}
}
