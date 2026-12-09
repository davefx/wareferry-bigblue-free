<?php
/**
 * HTTP client on top of the WordPress HTTP API.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Http;

defined( 'ABSPATH' ) || exit;

/**
 * Sends requests with wp_remote_request(), so proxies and filters configured in WordPress
 * apply.
 */
final class WpHttpClient implements HttpClientInterface {

	/**
	 * User-Agent header sent with every request.
	 *
	 * @var string
	 */
	private string $user_agent;

	/**
	 * Constructor.
	 *
	 * @param string $user_agent User-Agent; some fulfillers expect a particular prefix.
	 */
	public function __construct( string $user_agent = '' ) {
		$this->user_agent = '' !== $user_agent ? $user_agent : 'wareferry-for-bigblue/' . WFBIGBLUE_VERSION;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string                $url     Full URL, query string included.
	 * @param array<string, string> $headers Request headers.
	 * @param string                $body    Request body.
	 * @param int                   $timeout Timeout in seconds.
	 */
	public function post( string $url, array $headers, string $body, int $timeout ): HttpResponse {
		return $this->request( 'POST', $url, $headers, $body, $timeout );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string                $method  HTTP method.
	 * @param string                $url     Full URL, query string included.
	 * @param array<string, string> $headers Request headers.
	 * @param string                $body    Request body ('' for none).
	 * @param int                   $timeout Timeout in seconds.
	 */
	public function request( string $method, string $url, array $headers, string $body, int $timeout ): HttpResponse {
		$response = wp_remote_request(
			$url,
			array(
				'method'      => strtoupper( $method ),
				'headers'     => $headers,
				'body'        => '' !== $body ? $body : null,
				'timeout'     => $timeout,
				'redirection' => 0,
				'user-agent'  => $this->user_agent,
			)
		);

		if ( is_wp_error( $response ) ) {
			return HttpResponse::failure( $response->get_error_message() );
		}

		return new HttpResponse(
			(int) wp_remote_retrieve_response_code( $response ),
			(string) wp_remote_retrieve_body( $response )
		);
	}
}
