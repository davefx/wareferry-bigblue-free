<?php
/**
 * Batch an order line was shipped from.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Fulfilment\Dto;

use DateTimeImmutable;

defined( 'ABSPATH' ) || exit;

/**
 * One SKU of a shipped order, from one batch.
 */
final class ShippedBatch {

	/**
	 * Merchant SKU.
	 *
	 * @var string
	 */
	private string $sku;

	/**
	 * Warehouse batch number.
	 *
	 * @var string
	 */
	private string $batch_number;

	/**
	 * Expiry date, if known.
	 *
	 * @var DateTimeImmutable|null
	 */
	private ?DateTimeImmutable $expiry_date;

	/**
	 * Merchant packaging lot code, if known.
	 *
	 * @var string
	 */
	private string $lot_code;

	/**
	 * Units shipped from this batch.
	 *
	 * @var int
	 */
	private int $quantity;

	/**
	 * Constructor.
	 *
	 * @param string                 $sku          Merchant SKU.
	 * @param string                 $batch_number Warehouse batch number.
	 * @param DateTimeImmutable|null $expiry_date  Expiry date.
	 * @param string                 $lot_code     Merchant packaging lot code.
	 * @param int                    $quantity     Units shipped.
	 */
	public function __construct( string $sku, string $batch_number, ?DateTimeImmutable $expiry_date, string $lot_code, int $quantity ) {
		$this->sku          = $sku;
		$this->batch_number = $batch_number;
		$this->expiry_date  = $expiry_date;
		$this->lot_code     = $lot_code;
		$this->quantity     = max( 0, $quantity );
	}

	/**
	 * Merchant SKU.
	 */
	public function get_sku(): string {
		return $this->sku;
	}

	/**
	 * Warehouse batch number.
	 */
	public function get_batch_number(): string {
		return $this->batch_number;
	}

	/**
	 * Expiry date, or null.
	 */
	public function get_expiry_date(): ?DateTimeImmutable {
		return $this->expiry_date;
	}

	/**
	 * Merchant packaging lot code.
	 */
	public function get_lot_code(): string {
		return $this->lot_code;
	}

	/**
	 * Units shipped from this batch.
	 */
	public function get_quantity(): int {
		return $this->quantity;
	}

	/**
	 * Array form, as stored on the order.
	 *
	 * @return array{sku: string, batch: string, expiry: string, lot: string, quantity: int}
	 */
	public function to_array(): array {
		return array(
			'sku'      => $this->sku,
			'batch'    => $this->batch_number,
			'expiry'   => null !== $this->expiry_date ? $this->expiry_date->format( 'Y-m-d' ) : '',
			'lot'      => $this->lot_code,
			'quantity' => $this->quantity,
		);
	}
}
