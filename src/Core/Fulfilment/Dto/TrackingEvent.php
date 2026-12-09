<?php
/**
 * Tracking event DTO.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Fulfilment\Dto;

use DateTimeImmutable;
use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are plain text; every place that shows one escapes it there.

/**
 * One step in a shipment's journey.
 *
 * `status` is the plugin's normalised status (STATUS_* constants), so the rest of the plugin
 * never deals with carrier codes. The carrier's own code is kept in `carrier_code` for the
 * log and for support.
 */
final class TrackingEvent {

	public const STATUS_CREATED          = 'created';
	public const STATUS_PICKED_UP        = 'picked_up';
	public const STATUS_IN_TRANSIT       = 'in_transit';
	public const STATUS_CUSTOMS          = 'customs';
	public const STATUS_OUT_FOR_DELIVERY = 'out_for_delivery';
	public const STATUS_DELIVERED        = 'delivered';
	public const STATUS_EXCEPTION        = 'exception';
	public const STATUS_RETURNED         = 'returned';
	public const STATUS_CANCELLED        = 'cancelled';
	public const STATUS_UNKNOWN          = 'unknown';

	public const STATUSES = array(
		self::STATUS_CREATED,
		self::STATUS_PICKED_UP,
		self::STATUS_IN_TRANSIT,
		self::STATUS_CUSTOMS,
		self::STATUS_OUT_FOR_DELIVERY,
		self::STATUS_DELIVERED,
		self::STATUS_EXCEPTION,
		self::STATUS_RETURNED,
		self::STATUS_CANCELLED,
		self::STATUS_UNKNOWN,
	);

	/**
	 * When the event happened.
	 *
	 * @var DateTimeImmutable
	 */
	private DateTimeImmutable $occurred_at;

	/**
	 * Normalised status.
	 *
	 * @var string
	 */
	private string $status;

	/**
	 * Carrier description of the event, as returned.
	 *
	 * @var string
	 */
	private string $description;

	/**
	 * Where the event happened, if known.
	 *
	 * @var string
	 */
	private string $location;

	/**
	 * Carrier's own status code.
	 *
	 * @var string
	 */
	private string $carrier_code;

	/**
	 * Carrier tracking number of the parcel this event belongs to, if known.
	 *
	 * @var string
	 */
	private string $tracking_number;

	/**
	 * Constructor.
	 *
	 * @param DateTimeImmutable $occurred_at  When it happened.
	 * @param string            $status       One of the STATUS_* constants.
	 * @param string            $description  Carrier description.
	 * @param string            $location     Location, if known.
	 * @param string            $carrier_code    Carrier status code.
	 * @param string            $tracking_number Parcel tracking number, if known.
	 * @throws InvalidArgumentException On an unknown status.
	 */
	public function __construct( DateTimeImmutable $occurred_at, string $status, string $description = '', string $location = '', string $carrier_code = '', string $tracking_number = '' ) {
		if ( ! in_array( $status, self::STATUSES, true ) ) {
			throw new InvalidArgumentException( sprintf( 'Unknown tracking status "%s".', $status ) );
		}

		$this->occurred_at     = $occurred_at;
		$this->status          = $status;
		$this->description     = $description;
		$this->location        = $location;
		$this->carrier_code    = $carrier_code;
		$this->tracking_number = $tracking_number;
	}

	/**
	 * When it happened.
	 */
	public function get_occurred_at(): DateTimeImmutable {
		return $this->occurred_at;
	}

	/**
	 * Normalised status.
	 */
	public function get_status(): string {
		return $this->status;
	}

	/**
	 * Carrier description.
	 */
	public function get_description(): string {
		return $this->description;
	}

	/**
	 * Location, if known.
	 */
	public function get_location(): string {
		return $this->location;
	}

	/**
	 * Carrier status code.
	 */
	public function get_carrier_code(): string {
		return $this->carrier_code;
	}

	/**
	 * Parcel tracking number, if known.
	 */
	public function get_tracking_number(): string {
		return $this->tracking_number;
	}

	/**
	 * Whether the shipment has reached a final state.
	 */
	public function is_final(): bool {
		return in_array( $this->status, array( self::STATUS_DELIVERED, self::STATUS_RETURNED, self::STATUS_CANCELLED ), true );
	}
}
