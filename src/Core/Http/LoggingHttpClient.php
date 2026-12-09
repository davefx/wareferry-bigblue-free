<?php
/**
 * HTTP client decorator that logs requests and responses.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Http;

use Wareferry\Bigblue\Core\Support\Logger;
use Wareferry\Bigblue\Core\Support\Redactor;

defined( 'ABSPATH' ) || exit;

/**
 * Logs every call: failures always, full (redacted) request and response in debug mode.
 */
final class LoggingHttpClient implements HttpClientInterface {

	/**
	 * Wrapped client.
	 *
	 * @var HttpClientInterface
	 */
	private HttpClientInterface $inner;

	/**
	 * Logger.
	 *
	 * @var Logger
	 */
	private Logger $logger;

	/**
	 * Constructor.
	 *
	 * @param HttpClientInterface $inner  Wrapped client.
	 * @param Logger              $logger Logger.
	 */
	public function __construct( HttpClientInterface $inner, Logger $logger ) {
		$this->inner  = $inner;
		$this->logger = $logger;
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
		$started  = microtime( true );
		$response = $this->inner->request( $method, $url, $headers, $body, $timeout );
		$context  = array(
			'method'      => strtoupper( $method ),
			'url'         => Redactor::url( $url ),
			'status'      => $response->get_status(),
			'duration_ms' => (int) round( ( microtime( true ) - $started ) * 1000 ),
		);

		if ( $response->is_transport_failure() || $response->get_status() >= 400 ) {
			$this->logger->error(
				'API call failed',
				array_merge(
					$context,
					array(
						'error'    => $response->get_error(),
						'response' => Redactor::body( $response->get_body() ),
					)
				)
			);

			return $response;
		}

		$this->logger->debug(
			'API call',
			array_merge(
				$context,
				array(
					'request'  => Redactor::body( $body ),
					'response' => Redactor::body( $response->get_body() ),
				)
			)
		);

		return $response;
	}
}
