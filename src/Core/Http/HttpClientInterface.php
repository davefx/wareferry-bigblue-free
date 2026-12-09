<?php
/**
 * Minimal HTTP client contract.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Http;

defined( 'ABSPATH' ) || exit;

/**
 * Sends one HTTP request. Implementations never throw: transport failures come back as
 * HttpResponse::failure().
 */
interface HttpClientInterface {

	/**
	 * Sends a POST request.
	 *
	 * @param string                $url     Full URL, query string included.
	 * @param array<string, string> $headers Request headers.
	 * @param string                $body    Request body.
	 * @param int                   $timeout Timeout in seconds.
	 */
	public function post( string $url, array $headers, string $body, int $timeout ): HttpResponse;

	/**
	 * Sends a request with any method (GET, POST, PUT, PATCH, DELETE), for REST APIs.
	 *
	 * @param string                $method  HTTP method.
	 * @param string                $url     Full URL, query string included.
	 * @param array<string, string> $headers Request headers.
	 * @param string                $body    Request body ('' for none).
	 * @param int                   $timeout Timeout in seconds.
	 */
	public function request( string $method, string $url, array $headers, string $body, int $timeout ): HttpResponse;
}
