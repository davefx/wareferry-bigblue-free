<?php
/**
 * Stock batch DTO.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Fulfilment\Dto;

use DateTimeImmutable;

defined( 'ABSPATH' ) || exit;

/**
 * Stock of one SKU, one batch, one quality grade, in one warehouse.
 *
 * Dates are calendar dates (no time of day), as the warehouse records them.
 */
final class StockBatch {

	public const QUALITY_GOOD      = 'good';
	public const QUALITY_DEFECTIVE = 'defective';
	public const QUALITY_DAMAGED   = 'damaged';
	public const QUALITY_PENDING   = 'pending_inspection';
	public const QUALITY_UNKNOWN   = 'unknown';

	public const SHELF_LIFE_NORMAL   = 'normal';
	public const SHELF_LIFE_WARNING  = 'warning';
	public const SHELF_LIFE_DEADLINE = 'deadline';
	public const SHELF_LIFE_EXPIRED  = 'expired';
	public const SHELF_LIFE_UNKNOWN  = 'unknown';

	/**
	 * Merchant SKU.
	 *
	 * @var string
	 */
	private string $sku;

	/**
	 * Warehouse code.
	 *
	 * @var string
	 */
	private string $warehouse_code;

	/**
	 * Warehouse batch number.
	 *
	 * @var string
	 */
	private string $batch_number;

	/**
	 * Quality grade, one of the QUALITY_* constants.
	 *
	 * @var string
	 */
	private string $quality;

	/**
	 * Shelf-life state reported by the warehouse, one of the SHELF_LIFE_* constants.
	 *
	 * @var string
	 */
	private string $shelf_life_state;

	/**
	 * Expiry date, if the product is managed by expiry.
	 *
	 * @var DateTimeImmutable|null
	 */
	private ?DateTimeImmutable $expiry_date;

	/**
	 * Production date, if recorded.
	 *
	 * @var DateTimeImmutable|null
	 */
	private ?DateTimeImmutable $production_date;

	/**
	 * Merchant packaging lot code, if recorded.
	 *
	 * @var string
	 */
	private string $lot_code;

	/**
	 * Units that can be shipped now.
	 *
	 * @var int
	 */
	private int $available;

	/**
	 * Units physically in the warehouse (available + reserved + locked).
	 *
	 * @var int
	 */
	private int $total;

	/**
	 * Units reserved for orders not yet shipped.
	 *
	 * @var int
	 */
	private int $reserved;

	/**
	 * Constructor.
	 *
	 * @param string                 $sku              Merchant SKU.
	 * @param string                 $warehouse_code   Warehouse code.
	 * @param string                 $batch_number     Warehouse batch number.
	 * @param string                 $quality          One of the QUALITY_* constants.
	 * @param string                 $shelf_life_state One of the SHELF_LIFE_* constants.
	 * @param DateTimeImmutable|null $expiry_date      Expiry date.
	 * @param DateTimeImmutable|null $production_date  Production date.
	 * @param string                 $lot_code         Merchant packaging lot code.
	 * @param int                    $available        Units that can be shipped.
	 * @param int                    $total            Units in the warehouse.
	 * @param int                    $reserved         Units reserved for pending orders.
	 */
	public function __construct(
		string $sku,
		string $warehouse_code,
		string $batch_number,
		string $quality,
		string $shelf_life_state,
		?DateTimeImmutable $expiry_date,
		?DateTimeImmutable $production_date,
		string $lot_code,
		int $available,
		int $total,
		int $reserved
	) {
		$this->sku              = $sku;
		$this->warehouse_code   = $warehouse_code;
		$this->batch_number     = $batch_number;
		$this->quality          = $quality;
		$this->shelf_life_state = $shelf_life_state;
		$this->expiry_date      = $expiry_date;
		$this->production_date  = $production_date;
		$this->lot_code         = $lot_code;
		$this->available        = max( 0, $available );
		$this->total            = max( 0, $total );
		$this->reserved         = max( 0, $reserved );
	}

	/**
	 * Merchant SKU.
	 */
	public function get_sku(): string {
		return $this->sku;
	}

	/**
	 * Warehouse code.
	 */
	public function get_warehouse_code(): string {
		return $this->warehouse_code;
	}

	/**
	 * Warehouse batch number.
	 */
	public function get_batch_number(): string {
		return $this->batch_number;
	}

	/**
	 * Quality grade.
	 */
	public function get_quality(): string {
		return $this->quality;
	}

	/**
	 * Shelf-life state reported by the warehouse.
	 */
	public function get_shelf_life_state(): string {
		return $this->shelf_life_state;
	}

	/**
	 * Expiry date, or null.
	 */
	public function get_expiry_date(): ?DateTimeImmutable {
		return $this->expiry_date;
	}

	/**
	 * Production date, or null.
	 */
	public function get_production_date(): ?DateTimeImmutable {
		return $this->production_date;
	}

	/**
	 * Merchant packaging lot code.
	 */
	public function get_lot_code(): string {
		return $this->lot_code;
	}

	/**
	 * Units that can be shipped now.
	 */
	public function get_available(): int {
		return $this->available;
	}

	/**
	 * Units in the warehouse.
	 */
	public function get_total(): int {
		return $this->total;
	}

	/**
	 * Units reserved for pending orders.
	 */
	public function get_reserved(): int {
		return $this->reserved;
	}

	/**
	 * Whole days from $today until the expiry date (negative once expired), or null when the
	 * batch has no expiry date.
	 *
	 * @param DateTimeImmutable $today Reference day (its time of day is ignored).
	 */
	public function days_until_expiry( DateTimeImmutable $today ): ?int {
		if ( null === $this->expiry_date ) {
			return null;
		}

		$from = new DateTimeImmutable( $today->format( 'Y-m-d' ), $this->expiry_date->getTimezone() );
		$diff = $from->diff( $this->expiry_date );

		return (int) $diff->format( '%r%a' );
	}

	/**
	 * Whether this batch may be sold: good quality, not expired, and with at least
	 * $min_days_left days of shelf life when it has an expiry date.
	 *
	 * @param DateTimeImmutable $today         Reference day.
	 * @param int               $min_days_left Minimum remaining shelf life, in days.
	 */
	public function is_sellable( DateTimeImmutable $today, int $min_days_left = 0 ): bool {
		if ( self::QUALITY_GOOD !== $this->quality || self::SHELF_LIFE_EXPIRED === $this->shelf_life_state ) {
			return false;
		}

		$days = $this->days_until_expiry( $today );

		return null === $days || $days >= max( 0, $min_days_left );
	}
}
