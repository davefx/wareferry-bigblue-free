<?php
/**
 * Outbound order request DTO.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Fulfilment\Dto;

use DateTimeImmutable;
use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are plain text; every place that shows one escapes it there.

/**
 * Asks the fulfiller's warehouse to pick, pack and ship an order (a sales outbound order).
 *
 * The plugin's own shape: each fulfiller client maps it to its API's fields. Account-level codes
 * (customer, cargo owner, system) live in FopAccount, not here.
 */
final class OutboundOrderRequest {

	/**
	 * Merchant order reference; fulfillers use it as the order key and reject duplicates.
	 *
	 * @var string
	 */
	private string $reference;

	/**
	 * Warehouse that ships the order.
	 *
	 * @var string
	 */
	private string $warehouse_code;

	/**
	 * Service product code (the delivery service to use).
	 *
	 * @var string
	 */
	private string $service_code;

	/**
	 * Recipient.
	 *
	 * @var Address
	 */
	private Address $recipient;

	/**
	 * What to ship.
	 *
	 * @var OrderLine[]
	 */
	private array $lines;

	/**
	 * When the customer placed the order.
	 *
	 * @var DateTimeImmutable
	 */
	private DateTimeImmutable $ordered_at;

	/**
	 * ISO 4217 currency of the line prices.
	 *
	 * @var string
	 */
	private string $currency;

	/**
	 * Sales channel name (e.g. the store's name), as the fulfiller shows it to the merchant.
	 *
	 * @var string
	 */
	private string $sales_channel;

	/**
	 * Customer note for the warehouse.
	 *
	 * @var string
	 */
	private string $customer_note;

	/**
	 * Add-on data merged into the fulfiller payload as-is (fulfiller field names).
	 *
	 * @var array<string, mixed>
	 */
	private array $extra;

	/**
	 * Constructor.
	 *
	 * @param string               $reference      Merchant order reference (max 50 characters).
	 * @param string               $warehouse_code Warehouse code.
	 * @param string               $service_code   Service product code.
	 * @param Address              $recipient      Recipient.
	 * @param OrderLine[]          $lines          At least one line.
	 * @param DateTimeImmutable    $ordered_at     When the order was placed.
	 * @param string               $currency       ISO 4217 currency of the prices.
	 * @param string               $sales_channel  Sales channel name.
	 * @param string               $customer_note  Note for the warehouse.
	 * @param array<string, mixed> $extra          Extra fulfiller fields.
	 * @throws InvalidArgumentException On a missing reference, warehouse, service or lines.
	 */
	public function __construct(
		string $reference,
		string $warehouse_code,
		string $service_code,
		Address $recipient,
		array $lines,
		DateTimeImmutable $ordered_at,
		string $currency = '',
		string $sales_channel = '',
		string $customer_note = '',
		array $extra = array()
	) {
		if ( '' === trim( $reference ) || strlen( $reference ) > 50 ) {
			throw new InvalidArgumentException( 'An outbound order needs a reference of 1 to 50 characters.' );
		}

		if ( '' === $warehouse_code || '' === $service_code ) {
			throw new InvalidArgumentException( 'An outbound order needs a warehouse and a service product.' );
		}

		if ( array() === $lines ) {
			throw new InvalidArgumentException( 'An outbound order needs at least one line.' );
		}

		foreach ( $lines as $line ) {
			if ( ! $line instanceof OrderLine ) {
				throw new InvalidArgumentException( 'Every line must be an OrderLine instance.' );
			}
		}

		$this->reference      = $reference;
		$this->warehouse_code = $warehouse_code;
		$this->service_code   = $service_code;
		$this->recipient      = $recipient;
		$this->lines          = array_values( $lines );
		$this->ordered_at     = $ordered_at;
		$this->currency       = strtoupper( $currency );
		$this->sales_channel  = $sales_channel;
		$this->customer_note  = $customer_note;
		$this->extra          = $extra;
	}

	/**
	 * Merchant order reference.
	 */
	public function get_reference(): string {
		return $this->reference;
	}

	/**
	 * Warehouse code.
	 */
	public function get_warehouse_code(): string {
		return $this->warehouse_code;
	}

	/**
	 * Service product code.
	 */
	public function get_service_code(): string {
		return $this->service_code;
	}

	/**
	 * Recipient.
	 */
	public function get_recipient(): Address {
		return $this->recipient;
	}

	/**
	 * Order lines.
	 *
	 * @return OrderLine[]
	 */
	public function get_lines(): array {
		return $this->lines;
	}

	/**
	 * When the order was placed.
	 */
	public function get_ordered_at(): DateTimeImmutable {
		return $this->ordered_at;
	}

	/**
	 * Currency of the prices.
	 */
	public function get_currency(): string {
		return $this->currency;
	}

	/**
	 * Sales channel name.
	 */
	public function get_sales_channel(): string {
		return $this->sales_channel;
	}

	/**
	 * Note for the warehouse.
	 */
	public function get_customer_note(): string {
		return $this->customer_note;
	}

	/**
	 * Extra fulfiller fields.
	 *
	 * @return array<string, mixed>
	 */
	public function get_extra(): array {
		return $this->extra;
	}
}
