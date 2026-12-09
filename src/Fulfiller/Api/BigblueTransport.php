<?php
/**
 * Bigblue Store API transport.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Fulfiller\Api;

use Wareferry\Bigblue\Core\Fulfilment\ApiException;
use Wareferry\Bigblue\Core\Fulfilment\Dto\ApiError;
use Wareferry\Bigblue\Core\Http\HttpClientInterface;
use Wareferry\Bigblue\Core\Http\HttpResponse;
use Wareferry\Bigblue\Fulfiller\Auth\Credentials;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are plain text; every place that shows one escapes it there.

/**
 * Sends one Store API call (a POST with a JSON body and the API key as a bearer token) and turns
 * Bigblue's errors into ApiError codes. It reads the error `code`, not only the HTTP status,
 * because Bigblue shares statuses between codes (403 is both a bad key and the rate limit).
 *
 * It never retries: the core reschedules retryable failures, and order creation must not be
 * repeated blindly.
 */
final class BigblueTransport {

	private const TIMEOUT = 30;

	/**
	 * Bigblue error code => normalised code.
	 */
	private const CODES = array(
		'invalid_argument'    => ApiError::CODE_VALIDATION,
		'malformed'           => ApiError::CODE_VALIDATION,
		'out_of_range'        => ApiError::CODE_VALIDATION,
		'unauthenticated'     => ApiError::CODE_AUTHENTICATION,
		'permission_denied'   => ApiError::CODE_AUTHENTICATION,
		'resource_exhausted'  => ApiError::CODE_RATE_LIMITED,
		'not_found'           => ApiError::CODE_NOT_FOUND,
		'bad_route'           => ApiError::CODE_CONFIGURATION,
		'already_exists'      => ApiError::CODE_VALIDATION,
		'aborted'             => ApiError::CODE_SERVER,
		'failed_precondition' => ApiError::CODE_VALIDATION,
		'canceled'            => ApiError::CODE_SERVER,
		'deadline_exceeded'   => ApiError::CODE_SERVER,
		'unimplemented'       => ApiError::CODE_NOT_IMPLEMENTED,
		'internal'            => ApiError::CODE_SERVER,
		'unknown'             => ApiError::CODE_SERVER,
		'unavailable'         => ApiError::CODE_SERVER,
		'data_loss'           => ApiError::CODE_SERVER,
	);

	/**
	 * Credentials.
	 *
	 * @var Credentials
	 */
	private Credentials $credentials;

	/**
	 * HTTP client.
	 *
	 * @var HttpClientInterface
	 */
	private HttpClientInterface $http;

	/**
	 * Constructor.
	 *
	 * @param Credentials         $credentials Credentials.
	 * @param HttpClientInterface $http        HTTP client.
	 */
	public function __construct( Credentials $credentials, HttpClientInterface $http ) {
		$this->credentials = $credentials;
		$this->http        = $http;
	}

	/**
	 * Credentials.
	 */
	public function credentials(): Credentials {
		return $this->credentials;
	}

	/**
	 * Calls one Store API method.
	 *
	 * @param string               $method Method name, one of the Endpoints constants.
	 * @param array<string, mixed> $body   Request body.
	 * @return array<mixed> Decoded JSON object ({} for nothing to return).
	 * @throws ApiException On a transport, API or decoding error.
	 */
	public function call( string $method, array $body = array() ): array {
		if ( ! $this->credentials->is_complete() ) {
			throw new ApiException( new ApiError( ApiError::CODE_AUTHENTICATION, 'Enter the API key of your Bigblue integration first.' ) );
		}

		$headers = array(
			'Authorization' => 'Bearer ' . $this->credentials->get_api_key(),
			'Content-Type'  => 'application/json',
			'Accept'        => 'application/json',
		);

		$json     = array() === $body ? '{}' : (string) wp_json_encode( $body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		$response = $this->http->request( 'POST', Endpoints::HOST . Endpoints::SERVICE . $method, $headers, $json, self::TIMEOUT );

		if ( $response->is_transport_failure() ) {
			throw new ApiException( new ApiError( ApiError::CODE_TRANSPORT, sprintf( 'Bigblue could not be reached: %s', $response->get_error() ) ) );
		}

		$status = $response->get_status();

		if ( $status >= 400 ) {
			throw new ApiException( self::error( $response ) );
		}

		// Responses are always a JSON object, `{}` at least (spec 2.2): an empty body is not an
		// empty list, and reading it as one would zero the stock.
		if ( '' === trim( $response->get_body() ) ) {
			throw new ApiException( new ApiError( ApiError::CODE_UNKNOWN, 'Bigblue returned an empty response.', $status ) );
		}

		$decoded = json_decode( $response->get_body(), true );

		if ( ! is_array( $decoded ) ) {
			throw new ApiException( new ApiError( ApiError::CODE_UNKNOWN, 'Bigblue returned a response that is not JSON.', $status ) );
		}

		return $decoded;
	}

	/**
	 * Error for a 4xx or 5xx answer: `{code, msg, meta: {argument}}`.
	 *
	 * @param HttpResponse $response Response.
	 */
	private static function error( HttpResponse $response ): ApiError {
		$status  = $response->get_status();
		$decoded = json_decode( $response->get_body(), true );
		$decoded = is_array( $decoded ) ? $decoded : array();
		$code    = isset( $decoded['code'] ) && is_string( $decoded['code'] ) ? $decoded['code'] : '';
		$message = isset( $decoded['msg'] ) && is_string( $decoded['msg'] ) ? trim( $decoded['msg'] ) : '';
		$meta    = isset( $decoded['meta'] ) && is_array( $decoded['meta'] ) ? $decoded['meta'] : array();
		$fields  = array();

		if ( isset( $meta['argument'] ) && is_string( $meta['argument'] ) && '' !== $meta['argument'] ) {
			$fields[ $meta['argument'] ] = $message;
		}

		if ( '' === $message ) {
			$message = sprintf( 'Bigblue answered HTTP %d.', $status );
		}

		$normalised = self::CODES[ $code ] ?? self::from_status( $status );

		if ( 'unauthenticated' === $code ) {
			$message = 'Bigblue did not receive the API key. Enter it again in the settings.';
		} elseif ( 'permission_denied' === $code || ( '' === $code && ApiError::CODE_AUTHENTICATION === $normalised ) ) {
			$message = 'Bigblue rejected the API key: it is not recognised or was revoked.';
		} elseif ( 'bad_route' === $code ) {
			$message = 'Bigblue does not know this API call. Update the plugin.';
		}

		return new ApiError( $normalised, $message, $status, $code, $fields );
	}

	/**
	 * Normalised code from the HTTP status alone, for an answer without a known `code`.
	 *
	 * @param int $status HTTP status.
	 */
	private static function from_status( int $status ): string {
		if ( 401 === $status || 403 === $status ) {
			return ApiError::CODE_AUTHENTICATION;
		}

		// Bigblue's own "not found" always carries the `not_found` code. A bare 404 (a proxy, a
		// wrong host) says nothing about the order, and reading it as "not found" would let the
		// core declare a sent order lost and invite a second send.
		if ( 404 === $status ) {
			return ApiError::CODE_UNKNOWN;
		}

		if ( 429 === $status ) {
			return ApiError::CODE_RATE_LIMITED;
		}

		if ( $status >= 500 ) {
			return ApiError::CODE_SERVER;
		}

		return ApiError::CODE_VALIDATION;
	}
}
