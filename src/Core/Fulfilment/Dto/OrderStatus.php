<?php
/**
 * Order status DTO.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Fulfilment\Dto;

use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are plain text; every place that shows one escapes it there.

/**
 * Where the fulfiller is with an outbound order it accepted.
 *
 * Creating an order is asynchronous at most fulfillers: they first acknowledge it, then validates it and
 * assigns its own order number, waybill numbers and carrier tracking numbers.
 */
final class OrderStatus {

	public const STATE_PROCESSING = 'processing';
	public const STATE_ACCEPTED   = 'accepted';
	public const STATE_FAILED     = 'failed';
	public const STATE_EXCEPTION  = 'exception';
	public const STATE_UNKNOWN    = 'unknown';

	public const STATES = array(
		self::STATE_PROCESSING,
		self::STATE_ACCEPTED,
		self::STATE_FAILED,
		self::STATE_EXCEPTION,
		self::STATE_UNKNOWN,
	);

	/**
	 * Merchant order reference.
	 *
	 * @var string
	 */
	private string $reference;

	/**
	 * Normalised processing state.
	 *
	 * @var string
	 */
	private string $state;

	/**
	 * Fulfiller's own order number, once accepted.
	 *
	 * @var string
	 */
	private string $fulfiller_order_number;

	/**
	 * Fulfiller waybill numbers.
	 *
	 * @var string[]
	 */
	private array $waybill_numbers;

	/**
	 * Carrier tracking numbers (last-mile carrier).
	 *
	 * @var string[]
	 */
	private array $tracking_numbers;

	/**
	 * Why the order failed, when it did.
	 *
	 * @var string
	 */
	private string $reason;

	/**
	 * Constructor.
	 *
	 * @param string   $reference        Merchant order reference.
	 * @param string   $state            One of the STATE_* constants.
	 * @param string   $fulfiller_order_number Fulfiller's order number.
	 * @param string[] $waybill_numbers  Fulfiller waybill numbers.
	 * @param string[] $tracking_numbers Carrier tracking numbers.
	 * @param string   $reason           Failure reason.
	 * @throws InvalidArgumentException On an unknown state.
	 */
	public function __construct( string $reference, string $state, string $fulfiller_order_number = '', array $waybill_numbers = array(), array $tracking_numbers = array(), string $reason = '' ) {
		if ( ! in_array( $state, self::STATES, true ) ) {
			throw new InvalidArgumentException( 'Unknown order state.' );
		}

		$this->reference              = $reference;
		$this->state                  = $state;
		$this->fulfiller_order_number = $fulfiller_order_number;
		$this->waybill_numbers        = self::clean_list( $waybill_numbers );
		$this->tracking_numbers       = self::clean_list( $tracking_numbers );
		$this->reason                 = $reason;
	}

	/**
	 * Merchant order reference.
	 */
	public function get_reference(): string {
		return $this->reference;
	}

	/**
	 * Normalised processing state.
	 */
	public function get_state(): string {
		return $this->state;
	}

	/**
	 * Fulfiller's order number.
	 */
	public function get_fulfiller_order_number(): string {
		return $this->fulfiller_order_number;
	}

	/**
	 * Fulfiller waybill numbers.
	 *
	 * @return string[]
	 */
	public function get_waybill_numbers(): array {
		return $this->waybill_numbers;
	}

	/**
	 * Carrier tracking numbers.
	 *
	 * @return string[]
	 */
	public function get_tracking_numbers(): array {
		return $this->tracking_numbers;
	}

	/**
	 * Failure reason.
	 */
	public function get_reason(): string {
		return $this->reason;
	}

	/**
	 * Whether the fulfiller has finished processing the order, one way or the other.
	 */
	public function is_settled(): bool {
		return self::STATE_PROCESSING !== $this->state;
	}

	/**
	 * Non-empty, unique strings.
	 *
	 * @param array<int|string, mixed> $values Raw values.
	 * @return string[]
	 */
	private static function clean_list( array $values ): array {
		$clean = array();

		foreach ( $values as $value ) {
			if ( is_scalar( $value ) && '' !== (string) $value ) {
				$clean[] = (string) $value;
			}
		}

		return array_values( array_unique( $clean ) );
	}
}
