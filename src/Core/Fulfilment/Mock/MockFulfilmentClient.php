<?php
/**
 * Simulated fulfilment API.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Fulfilment\Mock;

use ArrayAccess;
use DateTimeImmutable;
use DateTimeZone;
use Wareferry\Bigblue\Core\Fulfilment\Dto\ApiError;
use Wareferry\Bigblue\Core\Fulfilment\Dto\CostEstimate;
use Wareferry\Bigblue\Core\Fulfilment\Dto\OrderStatus;
use Wareferry\Bigblue\Core\Fulfilment\Dto\OutboundOrderRequest;
use Wareferry\Bigblue\Core\Fulfilment\Dto\ProductRegistration;
use Wareferry\Bigblue\Core\Fulfilment\Dto\ShippedBatch;
use Wareferry\Bigblue\Core\Fulfilment\Dto\StockBatch;
use Wareferry\Bigblue\Core\Fulfilment\Dto\TrackingEvent;
use Wareferry\Bigblue\Core\Fulfilment\Dto\Warehouse;
use Wareferry\Bigblue\Core\Fulfilment\ApiException;
use Wareferry\Bigblue\Core\Fulfilment\CancelsOrdersInterface;
use Wareferry\Bigblue\Core\Fulfilment\EstimatesCostInterface;
use Wareferry\Bigblue\Core\Fulfilment\FulfilmentClientInterface;
use Wareferry\Bigblue\Core\Fulfilment\ListsServicesInterface;
use Wareferry\Bigblue\Core\Fulfilment\ListsWarehousesInterface;
use Wareferry\Bigblue\Core\Fulfilment\RegistersProductsInterface;
use Wareferry\Bigblue\Core\Fulfilment\ReportsBatchStockInterface;
use Wareferry\Bigblue\Core\Fulfilment\ReportsShippedBatchesInterface;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are plain text; every place that shows one escapes it there.

/**
 * A fake fulfilment warehouse for development, demos and tests. It never touches the network.
 *
 * Orders are kept in a store (a WordPress option by default) so the simulation survives
 * between requests. Timeline after an order is created at T:
 *
 * - order status: processing until T+1 min, then accepted with fulfiller order, waybill and
 *   tracking numbers;
 * - tracking: received at T, picked at T+2h, shipped at T+6h, out for delivery at T+24h,
 *   delivered at T+30h;
 * - cancellation is accepted before picking (T+2h) and stops the timeline.
 *
 * Failures can be triggered on purpose to exercise the error paths in the UI:
 *
 * - a reference already sent: duplicate error (validation), as real fulfillers do;
 * - recipient postcode `00000`: validation error on `recipient.postcode`;
 * - customer note containing `[mock:server-error]`: server error (retryable);
 * - customer note containing `[mock:timeout]`: transport error (retryable);
 * - built with `$authenticated = false`: authentication error on every call.
 */
final class MockFulfilmentClient implements FulfilmentClientInterface, CancelsOrdersInterface, ListsWarehousesInterface, ListsServicesInterface, ReportsBatchStockInterface, ReportsShippedBatchesInterface, EstimatesCostInterface, RegistersProductsInterface {

	private const MINUTE                 = 60;
	private const HOUR                   = 3600;
	private const ACCEPTED_AFTER         = self::MINUTE;
	private const PICKED_AFTER           = 2 * self::HOUR;
	private const SHIPPED_AFTER          = 6 * self::HOUR;
	private const OUT_FOR_DELIVERY_AFTER = 24 * self::HOUR;
	private const DELIVERED_AFTER        = 30 * self::HOUR;

	/**
	 * Orders created so far, keyed by reference.
	 *
	 * @var ArrayAccess<string, array{created_at: int, cancelled_at: int, lines?: array<string, int>}>
	 */
	private ArrayAccess $store;

	/**
	 * Whether calls are accepted (false simulates rejected credentials).
	 *
	 * @var bool
	 */
	private bool $authenticated;

	/**
	 * Returns the current Unix timestamp.
	 *
	 * @var callable(): int
	 */
	private $clock;

	/**
	 * Constructor.
	 *
	 * @param ArrayAccess<string, array{created_at: int, cancelled_at: int, lines?: array<string, int>}>|null $store       Order store; defaults to a WordPress option.
	 * @param bool                                                                                            $authenticated Whether calls are accepted (false simulates rejected credentials).
	 * @param (callable(): int)|null                                                                          $clock       Current time source (for tests); defaults to time().
	 */
	public function __construct( ?ArrayAccess $store = null, bool $authenticated = true, ?callable $clock = null ) {
		$this->store         = $store ?? new MockOrderStore();
		$this->authenticated = $authenticated;
		$this->clock         = $clock ?? 'time';
	}

	/**
	 * Accepts the connection, unless built to reject credentials.
	 *
	 * @throws ApiException When built to reject credentials.
	 */
	public function test_connection(): void {
		$this->assert_authenticated();
	}

	/**
	 * Two fake warehouses.
	 *
	 * @return Warehouse[]
	 * @throws ApiException When built to reject credentials.
	 */
	public function list_warehouses(): array {
		$this->assert_authenticated();

		return array(
			new Warehouse( 'MOCK-US-LAX', 'Mock warehouse Los Angeles', 'US' ),
			new Warehouse( 'MOCK-NL-VNL', 'Mock warehouse Venlo', 'NL' ),
		);
	}

	/**
	 * Two fake delivery services.
	 *
	 * @return array<string, string>
	 * @throws ApiException When built to reject credentials.
	 */
	public function list_services(): array {
		$this->assert_authenticated();

		return array(
			'MOCK-STD' => 'Mock standard delivery',
			'MOCK-EXP' => 'Mock express delivery',
		);
	}

	/**
	 * Records a simulated order.
	 *
	 * @param OutboundOrderRequest $request The order.
	 * @throws ApiException On the failures the class description lists.
	 */
	public function create_outbound_order( OutboundOrderRequest $request ): void {
		$this->assert_authenticated();

		$note      = $request->get_customer_note();
		$reference = $request->get_reference();

		if ( false !== strpos( $note, '[mock:server-error]' ) ) {
			throw new ApiException( new ApiError( ApiError::CODE_SERVER, 'Simulated system exception.', 200, '4000' ) );
		}

		if ( false !== strpos( $note, '[mock:timeout]' ) ) {
			throw new ApiException( new ApiError( ApiError::CODE_TRANSPORT, 'Simulated timeout.' ) );
		}

		if ( isset( $this->store[ $reference ] ) ) {
			throw new ApiException( new ApiError( ApiError::CODE_VALIDATION, 'Request parameter error: duplicate customer order number.', 200, '2000' ) );
		}

		if ( '00000' === $request->get_recipient()->get_postcode() ) {
			throw new ApiException(
				new ApiError(
					ApiError::CODE_VALIDATION,
					'Request parameter error: invalid zip code.',
					200,
					'2000',
					array( 'recipient.postcode' => 'Simulated invalid postcode.' )
				)
			);
		}

		$lines = array();
		foreach ( $request->get_lines() as $line ) {
			$lines[ $line->get_sku() ] = ( $lines[ $line->get_sku() ] ?? 0 ) + $line->get_quantity();
		}

		$this->store[ $reference ] = array(
			'created_at'   => $this->now(),
			'cancelled_at' => 0,
			'lines'        => $lines,
		);
	}

	/**
	 * Simulated processing state.
	 *
	 * @param string $reference Merchant order reference.
	 * @throws ApiException When the order is unknown.
	 */
	public function get_order_status( string $reference ): OrderStatus {
		$order = $this->find( $reference );

		if ( $this->now() - $order['created_at'] < self::ACCEPTED_AFTER ) {
			return new OrderStatus( $reference, OrderStatus::STATE_PROCESSING, '', array(), array(), 'Order received, being processed.' );
		}

		$suffix = self::suffix( $reference );

		return new OrderStatus(
			$reference,
			OrderStatus::STATE_ACCEPTED,
			'MOCKFS' . $suffix,
			array( 'MOCKWB' . $suffix ),
			array( 'MOCK1Z' . $suffix )
		);
	}

	/**
	 * Cancels a simulated order before picking.
	 *
	 * @param string $reference Merchant order reference.
	 * @throws ApiException When the order is unknown or already picked.
	 */
	public function cancel_outbound_order( string $reference ): void {
		$order = $this->find( $reference );

		if ( $order['cancelled_at'] > 0 ) {
			return;
		}

		if ( $this->now() - $order['created_at'] >= self::PICKED_AFTER ) {
			throw new ApiException( new ApiError( ApiError::CODE_NOT_CANCELLABLE, 'The order has already been picked.' ) );
		}

		$order['cancelled_at']     = $this->now();
		$this->store[ $reference ] = $order;
	}

	/**
	 * Events reached so far on the simulated timeline, oldest first.
	 *
	 * @param string $reference Merchant order reference.
	 * @return TrackingEvent[]
	 * @throws ApiException When the order is unknown.
	 */
	public function get_tracking( string $reference ): array {
		$order    = $this->find( $reference );
		$tracking = 'MOCK1Z' . self::suffix( $reference );
		$utc      = new DateTimeZone( 'UTC' );
		$at       = static function ( int $timestamp ) use ( $utc ): DateTimeImmutable {
			return ( new DateTimeImmutable( '@' . $timestamp ) )->setTimezone( $utc );
		};

		$steps = array(
			array( 0, TrackingEvent::STATUS_CREATED, 'Order received by the warehouse.', 'MOCK_RECEIVED' ),
			array( self::PICKED_AFTER, TrackingEvent::STATUS_PICKED_UP, 'Picked and packed.', 'MOCK_PICKED' ),
			array( self::SHIPPED_AFTER, TrackingEvent::STATUS_IN_TRANSIT, 'Handed to the carrier.', 'MOCK_SHIPPED' ),
			array( self::OUT_FOR_DELIVERY_AFTER, TrackingEvent::STATUS_OUT_FOR_DELIVERY, 'Out for delivery.', 'MOCK_OFD' ),
			array( self::DELIVERED_AFTER, TrackingEvent::STATUS_DELIVERED, 'Delivered.', 'MOCK_DELIVERED' ),
		);

		$end    = $order['cancelled_at'] > 0 ? $order['cancelled_at'] : $this->now();
		$events = array();

		foreach ( $steps as list( $offset, $status, $description, $code ) ) {
			if ( $end - $order['created_at'] < $offset ) {
				break;
			}

			$events[] = new TrackingEvent( $at( $order['created_at'] + $offset ), $status, $description, 'Mock warehouse', $code, $tracking );
		}

		if ( $order['cancelled_at'] > 0 ) {
			$events[] = new TrackingEvent( $at( $order['cancelled_at'] ), TrackingEvent::STATUS_CANCELLED, 'Order cancelled.', 'Mock warehouse', 'MOCK_CANCELLED', $tracking );
		}

		return $events;
	}

	/**
	 * Three batches per SKU, dated relative to now: one expired (not available), one
	 * expiring in 20 days (warning) and one expiring in 200 days. Without SKUs, two sample
	 * SKUs are used.
	 *
	 * @param string   $warehouse_code Warehouse code.
	 * @param string[] $skus           Merchant SKUs.
	 * @return StockBatch[]
	 * @throws ApiException When built to reject credentials.
	 */
	public function list_stock_batches( string $warehouse_code, array $skus = array() ): array {
		$this->assert_authenticated();

		$utc   = new DateTimeZone( 'UTC' );
		$today = ( new DateTimeImmutable( '@' . $this->now() ) )->setTimezone( $utc );
		$day   = static function ( int $offset ) use ( $today ): DateTimeImmutable {
			return new DateTimeImmutable( $today->modify( sprintf( '%+d days', $offset ) )->format( 'Y-m-d' ), new DateTimeZone( 'UTC' ) );
		};

		$batches = array();

		foreach ( array() === $skus ? array( 'MOCK-SKU-1', 'MOCK-SKU-2' ) : $skus as $sku ) {
			$seed = hexdec( substr( md5( (string) $sku ), 0, 4 ) ) % 50;

			$batches[] = new StockBatch( (string) $sku, $warehouse_code, 'B' . ( 1000 + $seed ), StockBatch::QUALITY_GOOD, StockBatch::SHELF_LIFE_EXPIRED, $day( -3 ), $day( -400 ), 'LOT-A', 0, 4, 4 );
			$batches[] = new StockBatch( (string) $sku, $warehouse_code, 'B' . ( 2000 + $seed ), StockBatch::QUALITY_GOOD, StockBatch::SHELF_LIFE_WARNING, $day( 20 ), $day( -345 ), 'LOT-B', 10 + $seed, 12 + $seed, 2 );
			$batches[] = new StockBatch( (string) $sku, $warehouse_code, 'B' . ( 3000 + $seed ), StockBatch::QUALITY_GOOD, StockBatch::SHELF_LIFE_NORMAL, $day( 200 ), $day( -165 ), 'LOT-C', 50 + $seed, 50 + $seed, 0 );
		}

		return $batches;
	}

	/**
	 * Batches of an accepted order: each SKU ships from its long-dated batch (see
	 * list_stock_batches()). Nothing before acceptance.
	 *
	 * @param string $reference      Merchant order reference.
	 * @param string $warehouse_code Unused.
	 * @return ShippedBatch[]
	 * @throws ApiException When the order is unknown.
	 */
	public function shipped_batches( string $reference, string $warehouse_code ): array {
		$order = $this->find( $reference );

		if ( $this->now() - $order['created_at'] < self::ACCEPTED_AFTER || ! empty( $order['cancelled_at'] ) ) {
			return array();
		}

		$expiry  = new DateTimeImmutable( gmdate( 'Y-m-d', $this->now() + 200 * 86400 ), new DateTimeZone( 'UTC' ) );
		$batches = array();

		foreach ( $order['lines'] ?? array() as $sku => $quantity ) {
			$seed      = hexdec( substr( md5( (string) $sku ), 0, 4 ) ) % 50;
			$batches[] = new ShippedBatch( (string) $sku, 'B' . ( 3000 + $seed ), $expiry, 'LOT-C', (int) $quantity );
		}

		return $batches;
	}

	/**
	 * Simulated quote: 4.50 per order plus 1.20 per unit, 21 % tax, in the order's currency.
	 *
	 * @param OutboundOrderRequest $request The order.
	 * @throws ApiException When the credentials are rejected.
	 */
	public function estimate_cost( OutboundOrderRequest $request ): CostEstimate {
		$this->assert_authenticated();

		$units = 0;
		foreach ( $request->get_lines() as $line ) {
			$units += $line->get_quantity();
		}

		$currency = '' !== $request->get_currency() ? $request->get_currency() : 'USD';
		$base     = 4.50;
		$picking  = round( 1.20 * $units, 2 );
		$net      = $base + $picking;
		$tax      = round( $net * 0.21, 2 );

		return new CostEstimate(
			round( $net + $tax, 2 ),
			$net,
			$tax,
			$currency,
			array(
				array(
					'name'     => 'Base rate',
					'amount'   => round( $base * 1.21, 2 ),
					'currency' => $currency,
				),
				array(
					'name'     => 'Picking',
					'amount'   => round( $picking * 1.21, 2 ),
					'currency' => $currency,
				),
			)
		);
	}

	/**
	 * Simulated registration: accepts complete products and returns a stable fake id.
	 *
	 * @param ProductRegistration $product The product.
	 * @throws ApiException When credentials are rejected or data is missing.
	 */
	public function register_product( ProductRegistration $product ): string {
		$this->assert_authenticated();

		$missing = $product->missing();

		if ( array() !== $missing ) {
			throw new ApiException( new ApiError( ApiError::CODE_VALIDATION, 'Request parameter error: missing ' . implode( ', ', $missing ) . '.', 200, '2000' ) );
		}

		return 'MOCKFG' . strtoupper( substr( md5( $product->to_array()['sku'] ), 0, 8 ) );
	}

	/**
	 * Stable suffix for the fake numbers of an order.
	 *
	 * @param string $reference Merchant order reference.
	 */
	private static function suffix( string $reference ): string {
		return strtoupper( substr( md5( $reference ), 0, 8 ) );
	}

	/**
	 * Current Unix time.
	 */
	private function now(): int {
		return (int) ( $this->clock )();
	}

	/**
	 * A stored order.
	 *
	 * @param string $reference Merchant order reference.
	 * @return array{created_at: int, cancelled_at: int, lines?: array<string, int>}
	 * @throws ApiException When built to reject credentials or the order is unknown.
	 */
	private function find( string $reference ): array {
		$this->assert_authenticated();

		if ( ! isset( $this->store[ $reference ] ) ) {
			throw new ApiException( new ApiError( ApiError::CODE_NOT_FOUND, 'Unknown order.', 200, '2000' ) );
		}

		return $this->store[ $reference ];
	}

	/**
	 * Fails when built to reject credentials.
	 *
	 * @throws ApiException When built to reject credentials.
	 */
	private function assert_authenticated(): void {
		if ( ! $this->authenticated ) {
			throw new ApiException( new ApiError( ApiError::CODE_AUTHENTICATION, 'Invalid app_key or token.', 200, 'gateway:21' ) );
		}
	}
}
