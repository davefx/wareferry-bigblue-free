<?php
/**
 * API error DTO.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Fulfilment\Dto;

defined( 'ABSPATH' ) || exit;

/**
 * A failed API call, normalised.
 *
 * `code` is one of the plugin's CODE_* constants, so callers can react without knowing
 * the fulfiller's error codes; the fulfiller's code and message are kept for the log.
 */
final class ApiError {

	public const CODE_AUTHENTICATION  = 'authentication';
	public const CODE_VALIDATION      = 'validation';
	public const CODE_CONFIGURATION   = 'configuration';
	public const CODE_NOT_FOUND       = 'not_found';
	public const CODE_NOT_CANCELLABLE = 'not_cancellable';
	public const CODE_RATE_LIMITED    = 'rate_limited';
	public const CODE_TRANSPORT       = 'transport';
	public const CODE_SERVER          = 'server';
	public const CODE_NOT_IMPLEMENTED = 'not_implemented';
	public const CODE_UNKNOWN         = 'unknown';

	/**
	 * Normalised error code.
	 *
	 * @var string
	 */
	private string $code;

	/**
	 * Message safe to show to a shop manager.
	 *
	 * @var string
	 */
	private string $message;

	/**
	 * HTTP status, or 0 when the request never got a response.
	 *
	 * @var int
	 */
	private int $http_status;

	/**
	 * Carrier's own error code.
	 *
	 * @var string
	 */
	private string $carrier_code;

	/**
	 * Per-field validation messages, keyed by plugin field name.
	 *
	 * @var array<string, string>
	 */
	private array $field_errors;

	/**
	 * Carrier request id, for support tickets.
	 *
	 * @var string
	 */
	private string $request_id;

	/**
	 * Constructor.
	 *
	 * @param string                $code         One of the CODE_* constants.
	 * @param string                $message      Message for the shop manager.
	 * @param int                   $http_status  HTTP status, or 0.
	 * @param string                $carrier_code Carrier error code.
	 * @param array<string, string> $field_errors Per-field validation messages.
	 * @param string                $request_id   Carrier request id.
	 */
	public function __construct( string $code, string $message, int $http_status = 0, string $carrier_code = '', array $field_errors = array(), string $request_id = '' ) {
		$this->code         = $code;
		$this->message      = $message;
		$this->http_status  = $http_status;
		$this->carrier_code = $carrier_code;
		$this->field_errors = $field_errors;
		$this->request_id   = $request_id;
	}

	/**
	 * Carrier request id.
	 */
	public function get_request_id(): string {
		return $this->request_id;
	}

	/**
	 * Normalised error code.
	 */
	public function get_code(): string {
		return $this->code;
	}

	/**
	 * Message for the shop manager.
	 */
	public function get_message(): string {
		return $this->message;
	}

	/**
	 * HTTP status, or 0.
	 */
	public function get_http_status(): int {
		return $this->http_status;
	}

	/**
	 * Carrier error code.
	 */
	public function get_carrier_code(): string {
		return $this->carrier_code;
	}

	/**
	 * Per-field validation messages.
	 *
	 * @return array<string, string>
	 */
	public function get_field_errors(): array {
		return $this->field_errors;
	}

	/**
	 * Whether repeating the same request later might succeed.
	 */
	public function is_retryable(): bool {
		return in_array( $this->code, array( self::CODE_RATE_LIMITED, self::CODE_TRANSPORT, self::CODE_SERVER ), true );
	}
}
