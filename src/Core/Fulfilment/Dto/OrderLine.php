<?php
/**
 * Order line DTO.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Fulfilment\Dto;

use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are plain text; every place that shows one escapes it there.

/**
 * One SKU and quantity to pick from the warehouse.
 *
 * The SKU is the merchant's own code, as registered in the fulfiller's warehouse (some fulfillers call it the
 * customer goods id). Unit price and currency are only needed for cross-border orders, where
 * they become the declared value.
 */
final class OrderLine {

	public const UNIT_PIECE  = 1;
	public const UNIT_BOX    = 2;
	public const UNIT_PALLET = 3;

	/**
	 * Merchant SKU.
	 *
	 * @var string
	 */
	private string $sku;

	/**
	 * Quantity, in units of $unit.
	 *
	 * @var int
	 */
	private int $quantity;

	/**
	 * Packing unit, one of the UNIT_* constants.
	 *
	 * @var int
	 */
	private int $unit;

	/**
	 * Unit price, or null when not declared.
	 *
	 * @var float|null
	 */
	private ?float $unit_price;

	/**
	 * Product name, for fulfillers that create unknown SKUs from the order ('' when not given).
	 *
	 * @var string
	 */
	private string $name;

	/**
	 * Constructor.
	 *
	 * @param string     $sku        Merchant SKU.
	 * @param int        $quantity   Quantity; must be at least 1.
	 * @param float|null $unit_price Unit price, or null.
	 * @param int        $unit       One of the UNIT_* constants.
	 * @param string     $name       Product name, or ''.
	 * @throws InvalidArgumentException On an empty SKU, a quantity below 1 or an unknown unit.
	 */
	public function __construct( string $sku, int $quantity, ?float $unit_price = null, int $unit = self::UNIT_PIECE, string $name = '' ) {
		if ( '' === trim( $sku ) ) {
			throw new InvalidArgumentException( 'An order line needs a SKU.' );
		}

		if ( $quantity < 1 ) {
			throw new InvalidArgumentException( 'An order line needs a quantity of at least 1.' );
		}

		if ( ! in_array( $unit, array( self::UNIT_PIECE, self::UNIT_BOX, self::UNIT_PALLET ), true ) ) {
			throw new InvalidArgumentException( 'Unknown packing unit.' );
		}

		$this->sku        = $sku;
		$this->quantity   = $quantity;
		$this->unit_price = $unit_price;
		$this->unit       = $unit;
		$this->name       = $name;
	}

	/**
	 * Product name, or ''.
	 */
	public function get_name(): string {
		return $this->name;
	}

	/**
	 * Merchant SKU.
	 */
	public function get_sku(): string {
		return $this->sku;
	}

	/**
	 * Quantity.
	 */
	public function get_quantity(): int {
		return $this->quantity;
	}

	/**
	 * Packing unit.
	 */
	public function get_unit(): int {
		return $this->unit;
	}

	/**
	 * Unit price, or null.
	 */
	public function get_unit_price(): ?float {
		return $this->unit_price;
	}
}
