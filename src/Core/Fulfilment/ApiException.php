<?php
/**
 * API exception.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Fulfilment;

use RuntimeException;
use Wareferry\Bigblue\Core\Fulfilment\Dto\ApiError;
use Throwable;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown by API clients when a call fails. Carries the normalised error.
 */
final class ApiException extends RuntimeException {

	/**
	 * The normalised error.
	 *
	 * @var ApiError
	 */
	private ApiError $error;

	/**
	 * Constructor.
	 *
	 * @param ApiError       $error    The normalised error.
	 * @param Throwable|null $previous Underlying exception, if any.
	 */
	public function __construct( ApiError $error, ?Throwable $previous = null ) {
		parent::__construct( $error->get_message(), $error->get_http_status(), $previous );
		$this->error = $error;
	}

	/**
	 * The normalised error.
	 */
	public function get_error(): ApiError {
		return $this->error;
	}
}
