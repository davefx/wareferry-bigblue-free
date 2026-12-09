<?php
/**
 * Bigblue Store API client.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Fulfiller;

use DateTimeImmutable;
use Exception;
use Wareferry\Bigblue\Core\Fulfilment\ApiException;
use Wareferry\Bigblue\Core\Fulfilment\CancelsOrdersInterface;
use Wareferry\Bigblue\Core\Fulfilment\Dto\ApiError;
use Wareferry\Bigblue\Core\Fulfilment\Dto\OrderStatus;
use Wareferry\Bigblue\Core\Fulfilment\Dto\OutboundOrderRequest;
use Wareferry\Bigblue\Core\Fulfilment\Dto\ProductRegistration;
use Wareferry\Bigblue\Core\Fulfilment\Dto\ShippedBatch;
use Wareferry\Bigblue\Core\Fulfilment\Dto\StockBatch;
use Wareferry\Bigblue\Core\Fulfilment\Dto\TrackingEvent;
use Wareferry\Bigblue\Core\Fulfilment\Dto\Warehouse;
use Wareferry\Bigblue\Core\Fulfilment\FulfilmentClientInterface;
use Wareferry\Bigblue\Core\Fulfilment\ListsWarehousesInterface;
use Wareferry\Bigblue\Core\Fulfilment\RegistersProductsInterface;
use Wareferry\Bigblue\Core\Fulfilment\ReportsBatchStockInterface;
use Wareferry\Bigblue\Core\Fulfilment\ReportsShippedBatchesInterface;
use Wareferry\Bigblue\Core\Fulfilment\TrackingStatusMap;
use Wareferry\Bigblue\Fulfiller\Api\BigblueTransport;
use Wareferry\Bigblue\Fulfiller\Api\Endpoints;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are plain text; every place that shows one escapes it there.

/**
 * Maps the core's DTOs to Bigblue's Store API v1 (docs/BIGBLUE-API-SPEC.md).
 *
 * Bigblue looks orders up only by its own 12-character id, so the client derives that id from
 * our reference (tenant code + 8 characters of a hash of the store key and the reference). The
 * same reference always gives the same id: GetOrder finds the order, and a resent CreateOrder
 * answers `already_exists` instead of creating a second one.
 *
 * Order lines, stock rows and shipped packages use Bigblue product ids, not SKUs, and Bigblue
 * has no lookup by SKU: the catalogue is read once per client (ListProducts) and indexed.
 *
 * Bigblue has no warehouse, shipping-method, quote or carrier lists. The warehouse list is the
 * pseudo-warehouse PRIMARY_WAREHOUSE (the integration's primary warehouse) plus the warehouses
 * that appear in the inventory, and the delivery service is free text sent as shipping_method.
 */
final class BigblueClient implements FulfilmentClientInterface, CancelsOrdersInterface, ListsWarehousesInterface, ReportsBatchStockInterface, ReportsShippedBatchesInterface, RegistersProductsInterface {

	/**
	 * Warehouse code meaning "the integration's primary warehouse" (no auto_fulfill_warehouse).
	 */
	public const PRIMARY_WAREHOUSE = 'primary';

	/**
	 * Longest reference sent. Bigblue documents no limit for external_id; the core allows 50.
	 */
	public const MAX_REFERENCE_LENGTH = 50;

	/**
	 * Reason shown in the Bigblue app for a cancellation.
	 */
	public const CANCEL_REASON = 'Cancelled in WooCommerce';

	/**
	 * Most pages read in one listing, as a guard against a loop. Reaching it is an error, never
	 * a partial answer.
	 */
	private const MAX_PAGES = 200;

	/**
	 * Order status codes (docs/BIGBLUE-API-SPEC.md 5.6) => acceptance state.
	 */
	private const ORDER_STATES = array(
		'PENDING'                => OrderStatus::STATE_ACCEPTED,
		'IN_PREPARATION'         => OrderStatus::STATE_ACCEPTED,
		'HANDED_OVER'            => OrderStatus::STATE_ACCEPTED,
		'SHIPPED'                => OrderStatus::STATE_ACCEPTED,
		'DELIVERED'              => OrderStatus::STATE_ACCEPTED,
		'RETURNED'               => OrderStatus::STATE_ACCEPTED,
		'BACKORDER'              => OrderStatus::STATE_EXCEPTION,
		'EXCEPTION'              => OrderStatus::STATE_EXCEPTION,
		'CANCELLED'              => OrderStatus::STATE_FAILED,
		'FULFILLMENTS_CANCELLED' => OrderStatus::STATE_FAILED,
	);

	/**
	 * Transport.
	 *
	 * @var BigblueTransport
	 */
	private BigblueTransport $transport;

	/**
	 * Store key mixed into order ids, so two stores on one Bigblue account never share one. It
	 * must not change once orders were sent (BigblueFulfiller::order_id_key() keeps it stable).
	 *
	 * @var string
	 */
	private string $store_key;

	/**
	 * ISO 639-1 language for Bigblue's customer notifications.
	 *
	 * @var string
	 */
	private string $language;

	/**
	 * Whether the recipient's email is sent.
	 *
	 * @var bool
	 */
	private bool $send_email;

	/**
	 * Whether the recipient's phone is sent.
	 *
	 * @var bool
	 */
	private bool $send_phone;

	/**
	 * Tracking status map.
	 *
	 * @var TrackingStatusMap
	 */
	private TrackingStatusMap $tracking_map;

	/**
	 * Catalogue index, SKU => product id, once read.
	 *
	 * @var array<string, string>|null
	 */
	private ?array $by_sku = null;

	/**
	 * Catalogue index, product id => SKU ('' when the product has none), once read.
	 *
	 * @var array<string, string>
	 */
	private array $by_id = array();

	/**
	 * Tenant code detected from a product id.
	 *
	 * @var string
	 */
	private string $tenant = '';

	/**
	 * Constructor.
	 *
	 * @param BigblueTransport       $transport    Transport.
	 * @param string                 $store_key    Store key for order ids (e.g. the home URL without scheme).
	 * @param string                 $language     ISO 639-1 language; anything else falls back to "en".
	 * @param bool                   $send_email   Whether to send the recipient's email.
	 * @param bool                   $send_phone   Whether to send the recipient's phone.
	 * @param TrackingStatusMap|null $tracking_map Tracking map; defaults to Bigblue's documented codes.
	 */
	public function __construct( BigblueTransport $transport, string $store_key = '', string $language = 'en', bool $send_email = false, bool $send_phone = false, ?TrackingStatusMap $tracking_map = null ) {
		$language           = strtolower( substr( trim( $language ), 0, 2 ) );
		$this->transport    = $transport;
		$this->store_key    = $store_key;
		$this->language     = 1 === preg_match( '/^[a-z]{2}$/', $language ) ? $language : 'en';
		$this->send_email   = $send_email;
		$this->send_phone   = $send_phone;
		$this->tracking_map = $tracking_map ?? TrackingCodes::map();
	}

	/**
	 * Checks the API key with a read-only call (ListProducts, one product), which also gives the
	 * tenant code when the catalogue is not empty.
	 *
	 * @throws ApiException When the key or the call fail.
	 */
	public function test_connection(): void {
		$answer = $this->transport->call( Endpoints::LIST_PRODUCTS, array( 'page_size' => 1 ) );

		foreach ( self::rows( $answer['products'] ?? null ) as $product ) {
			$this->remember_tenant( self::text( $product, 'id' ) );
		}
	}

	/**
	 * Sends an order (CreateOrder) with our own order id.
	 *
	 * Only what shipping needs is sent: the recipient's name and address, the email and the phone
	 * only when the merchant turned each on, and each line's Bigblue product id, quantity and
	 * unit price before tax (Bigblue requires prices). `already_exists` means an earlier attempt
	 * created the order: once its external_id is confirmed as ours, the send counts as done.
	 *
	 * @param OutboundOrderRequest $request The order.
	 * @throws ApiException When a SKU is unknown, the order cannot be sent or Bigblue rejects it.
	 */
	public function create_outbound_order( OutboundOrderRequest $request ): void {
		$products = $this->product_ids( self::line_skus( $request ) );

		foreach ( $products as $id ) {
			$this->remember_tenant( $id );
		}

		$id   = $this->order_id( $request->get_reference() );
		$form = $this->order_form( $request, $id, $products );

		try {
			$this->transport->call( Endpoints::CREATE_ORDER, array( 'order' => $form ) );
		} catch ( ApiException $e ) {
			if ( 'already_exists' !== $e->get_error()->get_carrier_code() ) {
				throw $e;
			}

			$existing = $this->get_order( $id );

			if ( self::text( $existing, 'external_id' ) !== $request->get_reference() ) {
				throw new ApiException( new ApiError( ApiError::CODE_VALIDATION, sprintf( 'Bigblue already has an order %s for another reference.', $id ), 409, 'already_exists' ), $e );
			}

			// Same reference, other contents: another copy of this store (a staging site cloned
			// from the database shares the id key) sent an order with the same number first.
			if ( self::line_totals( self::rows( $existing['line_items'] ?? null ) ) !== self::line_totals( $form['line_items'] ) ) {
				throw new ApiException( new ApiError( ApiError::CODE_VALIDATION, sprintf( 'Bigblue already has an order %s with this reference but other products. It was not sent from this order: check it in Bigblue, then send this order again.', $id ), 409, 'already_exists' ), $e );
			}
		}
	}

	/**
	 * Units per product or bundle id of a list of order lines, to compare two orders.
	 *
	 * @param array<mixed> $lines Order lines (`product`, `quantity`).
	 * @return array<string, int>
	 */
	private static function line_totals( array $lines ): array {
		$totals = array();

		foreach ( $lines as $line ) {
			if ( ! is_array( $line ) ) {
				continue;
			}

			$product            = strtoupper( self::text( $line, 'product' ) );
			$totals[ $product ] = ( $totals[ $product ] ?? 0 ) + self::count( $line, 'quantity' );
		}

		ksort( $totals );

		return $totals;
	}

	/**
	 * The order form for CreateOrder.
	 *
	 * @param OutboundOrderRequest  $request  The order.
	 * @param string                $id       Our Bigblue order id.
	 * @param array<string, string> $products SKU => Bigblue product id.
	 * @return array<string, mixed>
	 * @throws ApiException When the order has no currency or its address does not fit Bigblue's limits.
	 */
	public function order_form( OutboundOrderRequest $request, string $id, array $products ): array {
		if ( 1 !== preg_match( '/^[A-Z]{3}$/', $request->get_currency() ) ) {
			throw new ApiException( new ApiError( ApiError::CODE_VALIDATION, 'The order has no currency, which Bigblue requires.' ) );
		}

		$lines = array();

		foreach ( $request->get_lines() as $line ) {
			$lines[] = array(
				'product'    => $products[ $line->get_sku() ],
				'quantity'   => $line->get_quantity(),
				'unit_price' => self::amount( $line->get_unit_price() ?? 0.0 ),
				'unit_tax'   => '0',
			);
		}

		$form = array(
			'id'               => $id,
			'external_id'      => $request->get_reference(),
			'language'         => $this->language,
			'currency'         => $request->get_currency(),
			'shipping_address' => $this->shipping_address( $request ),
			'line_items'       => $lines,
			'shipping_price'   => '0',
			'shipping_method'  => $request->get_service_code(),
		);

		if ( 1 === preg_match( Endpoints::PATTERN_WAREHOUSE, $request->get_warehouse_code() ) ) {
			$form['auto_fulfill_warehouse'] = strtoupper( $request->get_warehouse_code() );
		}

		// Add-ons may add Bigblue fields (e.g. a pickup point), but not change what identifies the order.
		$extra = array_diff_key( $request->get_extra(), array_flip( array( 'id', 'external_id', 'line_items' ) ) );

		return array_merge( $form, $extra );
	}

	/**
	 * Shipping address in Bigblue's shape. Lines are wrapped into line1 to line4 (38 characters
	 * each) instead of being cut; a city, state or postcode that is too long stops the send,
	 * because Bigblue rejects long values rather than shortening them.
	 *
	 * @param OutboundOrderRequest $request The order.
	 * @return array<string, string>
	 * @throws ApiException When the address does not fit.
	 */
	private function shipping_address( OutboundOrderRequest $request ): array {
		$recipient = $request->get_recipient();
		$name      = preg_split( '/\s+/u', trim( $recipient->get_name() ), 2 );
		$name      = is_array( $name ) ? $name : array();
		$lines     = array_merge( self::wrap( $recipient->get_address_1() ), self::wrap( $recipient->get_address_2() ) );

		if ( count( $lines ) > Endpoints::ADDRESS_LINES ) {
			throw new ApiException( new ApiError( ApiError::CODE_VALIDATION, 'The delivery address is too long for Bigblue (at most four lines of 38 characters).', 0, '', array( 'shipping_address.line1' => 'Too long.' ) ) );
		}

		foreach ( array(
			'city'   => array( $recipient->get_city(), Endpoints::MAX_ADDRESS_LINE ),
			'state'  => array( $recipient->get_state(), Endpoints::MAX_ADDRESS_LINE ),
			'postal' => array( $recipient->get_postcode(), Endpoints::MAX_POSTAL ),
		) as $field => $limit ) {
			if ( mb_strlen( trim( $limit[0] ) ) > $limit[1] ) {
				throw new ApiException( new ApiError( ApiError::CODE_VALIDATION, sprintf( 'The delivery address %1$s is longer than the %2$d characters Bigblue accepts.', $field, $limit[1] ), 0, '', array( 'shipping_address.' . $field => 'Too long.' ) ) );
			}
		}

		$address = array(
			'first_name' => self::cut( $name[0] ?? '', Endpoints::MAX_ADDRESS_LINE ),
			'last_name'  => self::cut( $name[1] ?? '', Endpoints::MAX_ADDRESS_LINE ),
			'company'    => self::cut( $recipient->get_company(), Endpoints::MAX_ADDRESS_LINE ),
			'city'       => trim( $recipient->get_city() ),
			'postal'     => trim( $recipient->get_postcode() ),
			'state'      => trim( $recipient->get_state() ),
			'country'    => $recipient->get_country(),
		);

		foreach ( array_values( $lines ) as $index => $text ) {
			$address[ 'line' . ( $index + 1 ) ] = $text;
		}

		if ( $this->send_email && mb_strlen( trim( $recipient->get_email() ) ) <= Endpoints::MAX_EMAIL ) {
			$address['email'] = trim( $recipient->get_email() );
		}

		if ( $this->send_phone ) {
			$address['phone'] = self::cut( $recipient->get_phone(), Endpoints::MAX_PHONE );
		}

		return array_filter(
			$address,
			static function ( string $value ): bool {
				return '' !== $value;
			}
		);
	}

	/**
	 * Acceptance state of the order (GetOrder): its status code, tracking numbers and packages.
	 *
	 * @param string $reference Merchant order reference.
	 * @throws ApiException When the order is unknown or the call fails.
	 */
	public function get_order_status( string $reference ): OrderStatus {
		$order    = $this->require_order( $reference );
		$status   = is_array( $order['status'] ?? null ) ? $order['status'] : array();
		$code     = strtoupper( self::text( $status, 'code' ) );
		$state    = self::ORDER_STATES[ $code ] ?? OrderStatus::STATE_UNKNOWN;
		$reason   = '';
		$tracking = array( self::text( $order, 'tracking_number' ) );
		$packages = array();

		foreach ( self::rows( $order['shipped_packages'] ?? null ) as $package ) {
			$packages[] = self::text( $package, 'id' );
			$tracking[] = self::text( $package, 'tracking_number' );
		}

		if ( OrderStatus::STATE_ACCEPTED !== $state ) {
			$reason = self::text( $status, 'message' );

			if ( '' === $reason ) {
				$reason = array(
					'BACKORDER'              => 'Bigblue is waiting for stock (backorder).',
					'CANCELLED'              => 'The order was cancelled at Bigblue.',
					'FULFILLMENTS_CANCELLED' => 'The order was cancelled at Bigblue.',
				)[ $code ] ?? $code;
			}
		}

		return new OrderStatus( $reference, $state, self::text( $order, 'id' ), $packages, $tracking, $reason );
	}

	/**
	 * Tracking history of every parcel of the order (ListTrackings by order id), oldest first.
	 *
	 * @param string $reference Merchant order reference.
	 * @return TrackingEvent[]
	 * @throws ApiException When the call fails.
	 */
	public function get_tracking( string $reference ): array {
		$answer = $this->transport->call( Endpoints::LIST_TRACKINGS, array( 'order_id' => $this->order_id( $reference ) ) );
		$events = array();

		foreach ( self::rows( $answer['trackings'] ?? null ) as $parcel ) {
			$number  = self::text( $parcel, 'tracking_number' );
			$carrier = self::text( $parcel, 'carrier_service' );
			$history = self::rows( $parcel['events'] ?? null );

			if ( array() === $history && is_array( $parcel['status'] ?? null ) ) {
				$history = array(
					array(
						'status_code'       => self::text( $parcel['status'], 'code' ),
						'notification_code' => self::text( $parcel['status'], 'notification_code' ),
						'message'           => self::text( $parcel['status'], 'message' ),
						'timestamp'         => self::text( $parcel, 'update_time' ),
					),
				);
			}

			foreach ( $history as $entry ) {
				$event = $this->event( $entry, $carrier, $number );

				if ( null !== $event ) {
					$events[] = $event;
				}
			}
		}

		usort(
			$events,
			static function ( TrackingEvent $a, TrackingEvent $b ): int {
				return $a->get_occurred_at() <=> $b->get_occurred_at();
			}
		);

		return $events;
	}

	/**
	 * One tracking event, or null without a usable time. An event flagged EXCEPTION or
	 * FAILED_ATTEMPT is an exception unless the parcel is already delivered or returned.
	 *
	 * @param array<mixed> $entry   Event.
	 * @param string       $carrier Carrier service.
	 * @param string       $number  Tracking number.
	 */
	private function event( array $entry, string $carrier, string $number ): ?TrackingEvent {
		$time = self::date( self::text( $entry, 'timestamp' ) );

		if ( null === $time ) {
			return null;
		}

		$code   = strtoupper( self::text( $entry, 'status_code' ) );
		$status = $this->tracking_map->status_for( $code );

		if ( in_array( strtoupper( self::text( $entry, 'notification_code' ) ), TrackingCodes::PROBLEM_NOTIFICATIONS, true )
			&& ! in_array( $status, array( TrackingEvent::STATUS_DELIVERED, TrackingEvent::STATUS_RETURNED ), true ) ) {
			$status = TrackingEvent::STATUS_EXCEPTION;
		}

		return new TrackingEvent( $time, $status, self::text( $entry, 'message' ), '', $code, $number );
	}

	/**
	 * Cancels the order (CancelOrder). Bigblue cancels only PENDING and BACKORDER orders; on
	 * `failed_precondition` the order is read, and one already cancelled counts as done.
	 *
	 * @param string $reference Merchant order reference.
	 * @throws ApiException When the order is unknown or can no longer be cancelled.
	 */
	public function cancel_outbound_order( string $reference ): void {
		$id = $this->order_id( $reference );

		try {
			$this->transport->call(
				Endpoints::CANCEL_ORDER,
				array(
					'id'     => $id,
					'reason' => self::CANCEL_REASON,
				)
			);
		} catch ( ApiException $e ) {
			if ( 'failed_precondition' !== $e->get_error()->get_carrier_code() ) {
				throw $e;
			}

			$order  = $this->get_order( $id );
			$status = is_array( $order['status'] ?? null ) ? strtoupper( self::text( $order['status'], 'code' ) ) : '';

			if ( OrderStatus::STATE_FAILED === ( self::ORDER_STATES[ $status ] ?? '' ) ) {
				return;
			}

			throw new ApiException( new ApiError( ApiError::CODE_NOT_CANCELLABLE, sprintf( 'Bigblue can no longer cancel this order (%s).', '' !== $status ? $status : $e->get_error()->get_message() ), 412, 'failed_precondition' ), $e );
		}
	}

	/**
	 * The integration's primary warehouse, then every warehouse that appears in the inventory
	 * (Bigblue has no warehouse list). The country is the first two letters of the id.
	 *
	 * @return Warehouse[]
	 * @throws ApiException When the call fails.
	 */
	public function list_warehouses(): array {
		$warehouses = array( self::PRIMARY_WAREHOUSE => new Warehouse( self::PRIMARY_WAREHOUSE, __( 'The primary warehouse of your Bigblue integration', 'wareferry-for-bigblue' ), '' ) );

		foreach ( $this->inventories( '' ) as $row ) {
			$code = strtoupper( self::text( $row, 'warehouse' ) );

			if ( 1 === preg_match( Endpoints::PATTERN_WAREHOUSE, $code ) && ! isset( $warehouses[ $code ] ) ) {
				$warehouses[ $code ] = new Warehouse( $code, $code, substr( $code, 0, 2 ) );
			}
		}

		return array_values( $warehouses );
	}

	/**
	 * Stock per lot (ListInventories), for one warehouse or, for PRIMARY_WAREHOUSE, every
	 * warehouse. Rows use Bigblue product ids, mapped back to the SKUs asked for.
	 *
	 * Lots have no available count, so the row's reserved units are taken from the lots that
	 * expire first (the warehouse's documented picking order). Damaged, quality-control and
	 * expired units are reported as separate batches with nothing available.
	 *
	 * @param string   $warehouse_code Warehouse id, or PRIMARY_WAREHOUSE.
	 * @param string[] $skus           SKUs to report; empty for all.
	 * @return StockBatch[]
	 * @throws ApiException When a call fails.
	 */
	public function list_stock_batches( string $warehouse_code, array $skus = array() ): array {
		$wanted  = $this->skus_by_product( $skus );
		$filter  = 1 === preg_match( Endpoints::PATTERN_WAREHOUSE, $warehouse_code ) ? strtoupper( $warehouse_code ) : '';
		$batches = array();

		foreach ( $this->inventories( $filter ) as $row ) {
			$product = self::text( $row, 'product' );

			if ( ! isset( $wanted[ $product ] ) ) {
				continue;
			}

			foreach ( self::row_batches( $wanted[ $product ], self::text( $row, 'warehouse' ), $row ) as $batch ) {
				$batches[] = $batch;
			}
		}

		return $batches;
	}

	/**
	 * Batches of one inventory row.
	 *
	 * @param string       $sku       SKU.
	 * @param string       $warehouse Warehouse id.
	 * @param array<mixed> $row       Inventory row.
	 * @return StockBatch[]
	 */
	private static function row_batches( string $sku, string $warehouse, array $row ): array {
		$available = self::count( $row, 'available' );
		$good      = self::count( $row, 'in_warehouse' );
		$lots      = self::rows( $row['lots'] ?? null );
		$batches   = array();

		if ( array() === $lots ) {
			if ( $good > 0 || $available > 0 ) {
				$batches[] = self::batch( $sku, $warehouse, '', null, StockBatch::QUALITY_GOOD, StockBatch::SHELF_LIFE_UNKNOWN, $available, max( $good, $available ) );
			}

			return array_merge( $batches, self::unsellable( $sku, $warehouse, '', null, $row ) );
		}

		usort(
			$lots,
			static function ( array $a, array $b ): int {
				$first  = self::text( $a, 'lot_expiration_date' );
				$second = self::text( $b, 'lot_expiration_date' );

				if ( '' === $first || '' === $second ) {
					return ( '' === $first ? 1 : 0 ) - ( '' === $second ? 1 : 0 );
				}

				return strcmp( $first, $second );
			}
		);

		$reserved = max( 0, $good - $available );

		foreach ( $lots as $lot ) {
			$code   = self::text( $lot, 'lot_code' );
			$expiry = self::date( self::text( $lot, 'lot_expiration_date' ) );
			$units  = self::count( $lot, 'in_warehouse' );
			$taken  = min( $units, $reserved );

			$reserved -= $taken;

			if ( $units > 0 ) {
				$batches[] = self::batch( $sku, $warehouse, $code, $expiry, StockBatch::QUALITY_GOOD, StockBatch::SHELF_LIFE_UNKNOWN, $units - $taken, $units );
			}

			foreach ( self::unsellable( $sku, $warehouse, $code, $expiry, $lot ) as $batch ) {
				$batches[] = $batch;
			}
		}

		return $batches;
	}

	/**
	 * Damaged, quality-control and expired units of a row or lot, as batches with nothing available.
	 *
	 * @param string                 $sku       SKU.
	 * @param string                 $warehouse Warehouse id.
	 * @param string                 $lot       Lot code.
	 * @param DateTimeImmutable|null $expiry    Expiry date.
	 * @param array<mixed>           $counts    Row or lot.
	 * @return StockBatch[]
	 */
	private static function unsellable( string $sku, string $warehouse, string $lot, ?DateTimeImmutable $expiry, array $counts ): array {
		$batches = array();
		$kinds   = array(
			'damaged'         => array( StockBatch::QUALITY_DAMAGED, StockBatch::SHELF_LIFE_UNKNOWN ),
			'quality_control' => array( StockBatch::QUALITY_PENDING, StockBatch::SHELF_LIFE_UNKNOWN ),
			'expired'         => array( StockBatch::QUALITY_GOOD, StockBatch::SHELF_LIFE_EXPIRED ),
		);

		foreach ( $kinds as $field => $kind ) {
			$units = self::count( $counts, $field );

			if ( $units > 0 ) {
				$batches[] = self::batch( $sku, $warehouse, $lot, $expiry, $kind[0], $kind[1], 0, $units );
			}
		}

		return $batches;
	}

	/**
	 * One stock batch.
	 *
	 * @param string                 $sku        SKU.
	 * @param string                 $warehouse  Warehouse id.
	 * @param string                 $lot        Lot code.
	 * @param DateTimeImmutable|null $expiry     Expiry date.
	 * @param string                 $quality    Quality grade.
	 * @param string                 $shelf_life Shelf-life state.
	 * @param int                    $available  Units available.
	 * @param int                    $total      Units in the warehouse.
	 */
	private static function batch( string $sku, string $warehouse, string $lot, ?DateTimeImmutable $expiry, string $quality, string $shelf_life, int $available, int $total ): StockBatch {
		return new StockBatch( $sku, $warehouse, $lot, $quality, $shelf_life, $expiry, null, '', $available, $total, max( 0, $total - $available ) );
	}

	/**
	 * Lots each line was shipped from (GetOrder: shipped_packages[].items[]). Bundle lines are
	 * reported as their components, which is how Bigblue lists them.
	 *
	 * @param string $reference      Merchant order reference.
	 * @param string $warehouse_code Unused: Bigblue reports per package.
	 * @return ShippedBatch[]
	 * @throws ApiException When the order is unknown or a call fails.
	 */
	public function shipped_batches( string $reference, string $warehouse_code ): array {
		$items = array();

		foreach ( self::rows( $this->require_order( $reference )['shipped_packages'] ?? null ) as $package ) {
			foreach ( self::rows( $package['items'] ?? null ) as $item ) {
				if ( '' !== self::text( $item, 'lot_code' ) || '' !== self::text( $item, 'lot_expiration_date' ) ) {
					$items[] = $item;
				}
			}
		}

		if ( array() === $items ) {
			return array();
		}

		$this->catalogue();
		$batches = array();

		foreach ( $items as $item ) {
			$product = self::text( $item, 'product' );
			$sku     = '' !== ( $this->by_id[ $product ] ?? '' ) ? $this->by_id[ $product ] : $product;

			$batches[] = new ShippedBatch( $sku, self::text( $item, 'lot_code' ), self::date( self::text( $item, 'lot_expiration_date' ) ), '', (int) ( $item['quantity'] ?? 0 ) );
		}

		return $batches;
	}

	/**
	 * Registers the product (CreateProduct) unless the catalogue already has its SKU, and returns
	 * Bigblue's product id. Bigblue requires a barcode, a declared value, an HS code and a country
	 * of origin, and measures weight and size itself. A shelf life turns on lot and expiry tracking,
	 * which can only be set at creation.
	 *
	 * @param ProductRegistration $product The product.
	 * @throws ApiException When data is missing or Bigblue rejects it.
	 */
	public function register_product( ProductRegistration $product ): string {
		$data = $product->to_array();
		$sku  = trim( $data['sku'] );

		if ( mb_strlen( $sku ) > Endpoints::MAX_SKU ) {
			throw new ApiException( new ApiError( ApiError::CODE_VALIDATION, sprintf( 'Bigblue accepts SKUs of up to %d characters.', Endpoints::MAX_SKU ), 0, '', array( 'sku' => 'Too long.' ) ) );
		}

		$catalogue = $this->catalogue();

		if ( isset( $catalogue[ $sku ] ) ) {
			return $catalogue[ $sku ];
		}

		$tariff  = trim( $data['hs_code'] );
		$missing = array();

		if ( '' === $sku ) {
			$missing[] = 'SKU';
		}
		if ( '' === trim( $data['name'] ) ) {
			$missing[] = 'name';
		}
		if ( array() === $data['barcodes'] ) {
			$missing[] = 'barcode (GTIN, EAN or UPC)';
		}
		if ( null === $data['declared_value'] || 1 !== preg_match( '/^[A-Z]{3}$/', $data['currency'] ) ) {
			$missing[] = 'declared value';
		}
		if ( 1 !== preg_match( Endpoints::PATTERN_TARIFF, $tariff ) ) {
			$missing[] = 'HS code (6 to 16 digits and dots)';
		}
		if ( 1 !== preg_match( '/^[A-Z]{2}$/', $data['origin_country'] ) ) {
			$missing[] = 'country of origin';
		}

		if ( array() !== $missing ) {
			throw new ApiException( new ApiError( ApiError::CODE_VALIDATION, sprintf( 'Bigblue needs these product fields: %s.', implode( ', ', $missing ) ) ) );
		}

		$id   = self::product_id( $this->tenant(), $sku );
		$form = array(
			'id'             => $id,
			'sku'            => $sku,
			'name'           => self::cut( $data['name'], Endpoints::MAX_PRODUCT_NAME ),
			'barcode'        => $data['barcodes'][0],
			'value'          => array(
				'amount'   => self::amount( (float) $data['declared_value'] ),
				'currency' => $data['currency'],
			),
			'tariff_number'  => $tariff,
			'origin_country' => $data['origin_country'],
		);

		if ( $data['shelf_life_days'] > 0 ) {
			$form['track_lots']       = true;
			$form['track_lot_expiry'] = true;
		}

		try {
			$created = $this->transport->call( Endpoints::CREATE_PRODUCT, array( 'product' => $form ) );
		} catch ( ApiException $e ) {
			if ( 'already_exists' !== $e->get_error()->get_carrier_code() ) {
				throw $e;
			}

			$answer = $this->transport->call( Endpoints::GET_PRODUCT, array( 'id' => $id ) );

			if ( self::text( is_array( $answer['product'] ?? null ) ? $answer['product'] : array(), 'sku' ) !== $sku ) {
				throw new ApiException( new ApiError( ApiError::CODE_VALIDATION, sprintf( 'Bigblue already has a product %s with another SKU.', $id ), 409, 'already_exists' ), $e );
			}

			$created = $answer;
		}

		$created_id = self::text( is_array( $created['product'] ?? null ) ? $created['product'] : array(), 'id' );
		$created_id = '' !== $created_id ? $created_id : $id;

		$this->by_sku[ $sku ]       = $created_id;
		$this->by_id[ $created_id ] = $sku;

		return $created_id;
	}

	/**
	 * The Bigblue order id for a reference: tenant code + 8 upper-case letters or digits from a
	 * hash of the store key and the reference.
	 *
	 * @param string $reference Merchant order reference.
	 * @throws ApiException When the tenant code is unknown.
	 */
	public function order_id( string $reference ): string {
		return $this->tenant() . self::hash36( $this->store_key . '|' . $reference, Endpoints::ORDER_ID_LENGTH - Endpoints::TENANT_LENGTH );
	}

	/**
	 * A product id for a new product: tenant code, the first six letters or digits of the SKU
	 * (padded with X), and four characters of a hash of the SKU.
	 *
	 * @param string $tenant Tenant code.
	 * @param string $sku    SKU.
	 */
	public static function product_id( string $tenant, string $sku ): string {
		$family = substr( (string) preg_replace( '/[^A-Z0-9]/', '', strtoupper( $sku ) ), 0, 6 );

		return $tenant . '-' . str_pad( $family, 6, 'X' ) . '-' . self::hash36( $sku, 4 );
	}

	/**
	 * The account's tenant code: the configured one, else the one seen in a product id, else
	 * the first product of the catalogue.
	 *
	 * @throws ApiException When there is none.
	 */
	public function tenant(): string {
		$configured = $this->transport->credentials()->get_tenant();

		if ( '' !== $configured ) {
			return $configured;
		}

		if ( '' === $this->tenant && null === $this->by_sku ) {
			$this->test_connection();
		}

		if ( '' === $this->tenant ) {
			throw new ApiException( new ApiError( ApiError::CODE_CONFIGURATION, 'Your Bigblue catalogue is empty, so the plugin cannot tell your tenant code. Enter it in the settings (the first four characters of your Bigblue product IDs).' ) );
		}

		return $this->tenant;
	}

	/**
	 * Remembers the tenant code from a product or bundle id.
	 *
	 * @param string $id Product or bundle id.
	 */
	private function remember_tenant( string $id ): void {
		if ( '' === $this->tenant && 1 === preg_match( Endpoints::PATTERN_LINE_ITEM, $id ) ) {
			$this->tenant = strtoupper( substr( $id, 0, Endpoints::TENANT_LENGTH ) );
		}
	}

	/**
	 * SKU => Bigblue product or bundle id for the given SKUs. A SKU that is not in the catalogue
	 * but is itself a product or bundle id (set as the per-fulfiller SKU) is used as is.
	 *
	 * @param string[] $skus SKUs.
	 * @return array<string, string>
	 * @throws ApiException When a SKU is unknown or the catalogue cannot be read.
	 */
	public function product_ids( array $skus ): array {
		$catalogue = $this->catalogue();
		$ids       = array();
		$missing   = array();

		foreach ( $skus as $sku ) {
			if ( isset( $catalogue[ $sku ] ) ) {
				$ids[ $sku ] = $catalogue[ $sku ];
			} elseif ( 1 === preg_match( Endpoints::PATTERN_LINE_ITEM, $sku ) ) {
				$ids[ $sku ] = $sku;
			} else {
				$missing[] = $sku;
			}
		}

		if ( array() !== $missing ) {
			throw new ApiException( new ApiError( ApiError::CODE_VALIDATION, sprintf( 'Bigblue has no product with these SKUs: %s. Create them in Bigblue, or enter the Bigblue product ID as the product\'s SKU for Bigblue.', implode( ', ', $missing ) ) ) );
		}

		return $ids;
	}

	/**
	 * Product id => SKU to report, for the SKUs asked for, or for the whole catalogue.
	 *
	 * @param string[] $skus SKUs; empty for all.
	 * @return array<string, string>
	 * @throws ApiException When the catalogue cannot be read.
	 */
	private function skus_by_product( array $skus ): array {
		$catalogue = $this->catalogue();
		$wanted    = array();

		if ( array() === $skus ) {
			foreach ( $this->by_id as $id => $sku ) {
				$wanted[ $id ] = '' !== $sku ? $sku : $id;
			}

			return $wanted;
		}

		foreach ( $skus as $sku ) {
			$sku = (string) $sku;

			if ( isset( $catalogue[ $sku ] ) ) {
				$wanted[ $catalogue[ $sku ] ] = $sku;
			} elseif ( 1 === preg_match( Endpoints::PATTERN_PRODUCT, $sku ) ) {
				$wanted[ $sku ] = $sku;
			}
		}

		return $wanted;
	}

	/**
	 * The catalogue index, SKU => product id, read once (ListProducts, every page).
	 *
	 * @return array<string, string>
	 * @throws ApiException When a call fails.
	 */
	private function catalogue(): array {
		if ( null !== $this->by_sku ) {
			return $this->by_sku;
		}

		$by_sku = array();
		$body   = array( 'page_size' => Endpoints::PRODUCTS_PAGE_SIZE );

		for ( $page = 0; ; $page++ ) {
			$answer = $this->transport->call( Endpoints::LIST_PRODUCTS, $body );

			foreach ( self::listing( $answer, 'products' ) as $product ) {
				$id  = self::text( $product, 'id' );
				$sku = self::text( $product, 'sku' );

				if ( '' === $id ) {
					continue;
				}

				$this->remember_tenant( $id );
				$this->by_id[ $id ] = $sku;

				if ( '' !== $sku && ! isset( $by_sku[ $sku ] ) ) {
					$by_sku[ $sku ] = $id;
				}
			}

			$token = self::page_token( $answer );

			if ( '' === $token ) {
				break;
			}

			$body['page_token'] = self::next_token( $body, $token, $page );
		}

		$this->by_sku = $by_sku;

		return $by_sku;
	}

	/**
	 * Every inventory row (ListInventories, every page), optionally for one warehouse.
	 *
	 * @param string $warehouse Warehouse id, or '' for all.
	 * @return array<int, array<mixed>>
	 * @throws ApiException When a call fails.
	 */
	private function inventories( string $warehouse ): array {
		$rows = array();
		$body = array( 'page_size' => Endpoints::INVENTORIES_PAGE_SIZE );

		if ( '' !== $warehouse ) {
			$body['warehouse'] = $warehouse;
		}

		for ( $page = 0; ; $page++ ) {
			$answer = $this->transport->call( Endpoints::LIST_INVENTORIES, $body );

			foreach ( self::listing( $answer, 'inventories' ) as $row ) {
				$rows[] = $row;
			}

			$token = self::page_token( $answer );

			if ( '' === $token ) {
				break;
			}

			$body['page_token'] = self::next_token( $body, $token, $page );
		}

		return $rows;
	}

	/**
	 * The rows of one listing page. Bigblue omits empty lists, so a missing list is an empty
	 * page ({} is the documented empty answer); a list of the wrong type is an error, never an
	 * empty page, so the stock sync cannot set every product to zero.
	 *
	 * @param array<mixed> $answer Page.
	 * @param string       $key    Key of the list.
	 * @return array<int, array<mixed>>
	 * @throws ApiException When the list is not a list.
	 */
	private static function listing( array $answer, string $key ): array {
		if ( ! array_key_exists( $key, $answer ) ) {
			return array();
		}

		if ( ! is_array( $answer[ $key ] ) ) {
			throw new ApiException( new ApiError( ApiError::CODE_UNKNOWN, sprintf( 'Bigblue answered the listing with a malformed %s list; the listing was stopped.', $key ) ) );
		}

		return self::rows( $answer[ $key ] );
	}

	/**
	 * The next_page_token of a page, or '' on the last page (missing or empty). A token of the
	 * wrong type is an error: reading it as the last page would cut the listing short.
	 *
	 * @param array<mixed> $answer Page.
	 * @throws ApiException When the token is not text.
	 */
	private static function page_token( array $answer ): string {
		if ( isset( $answer['next_page_token'] ) && ! is_string( $answer['next_page_token'] ) ) {
			throw new ApiException( new ApiError( ApiError::CODE_UNKNOWN, 'Bigblue answered the listing with a malformed page token; the listing was stopped.' ) );
		}

		return self::text( $answer, 'next_page_token' );
	}

	/**
	 * The token of the next page, checked. A listing cut short would look like products with no
	 * stock (and the stock sync would set them to zero), and a token that repeats would read the
	 * same rows twice, so both stop the listing with an error instead.
	 *
	 * @param array<string, mixed> $body  Request of the page just read.
	 * @param string               $token Its next_page_token.
	 * @param int                  $page  Index of the page just read.
	 * @throws ApiException When the token repeats or there are too many pages.
	 */
	private static function next_token( array $body, string $token, int $page ): string {
		if ( ( $body['page_token'] ?? '' ) === $token ) {
			throw new ApiException( new ApiError( ApiError::CODE_UNKNOWN, 'Bigblue returned the same page token twice; the listing was stopped.' ) );
		}

		if ( $page + 1 >= self::MAX_PAGES ) {
			throw new ApiException( new ApiError( ApiError::CODE_UNKNOWN, sprintf( 'Bigblue returned more than %d pages; the listing was stopped.', self::MAX_PAGES ) ) );
		}

		return $token;
	}

	/**
	 * Our order at Bigblue, checked against our reference.
	 *
	 * @param string $reference Merchant order reference.
	 * @return array<mixed>
	 * @throws ApiException When it is unknown or the call fails.
	 */
	private function require_order( string $reference ): array {
		$order    = $this->get_order( $this->order_id( $reference ) );
		$external = self::text( $order, 'external_id' );

		if ( '' !== $external && $external !== $reference ) {
			throw new ApiException( new ApiError( ApiError::CODE_NOT_FOUND, 'Bigblue has no order with this reference.' ) );
		}

		return $order;
	}

	/**
	 * An order by Bigblue id (GetOrder).
	 *
	 * @param string $id Bigblue order id.
	 * @return array<mixed>
	 * @throws ApiException When it is unknown or the call fails.
	 */
	private function get_order( string $id ): array {
		$answer = $this->transport->call( Endpoints::GET_ORDER, array( 'id' => $id ) );

		return is_array( $answer['order'] ?? null ) ? $answer['order'] : array();
	}

	/**
	 * The distinct SKUs of an order's lines.
	 *
	 * @param OutboundOrderRequest $request The order.
	 * @return string[]
	 */
	private static function line_skus( OutboundOrderRequest $request ): array {
		$skus = array();

		foreach ( $request->get_lines() as $line ) {
			$skus[ $line->get_sku() ] = $line->get_sku();
		}

		return array_values( $skus );
	}

	/**
	 * Text split into lines of at most 38 characters, at spaces where possible.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	private static function wrap( string $text ): array {
		$words = preg_split( '/\s+/u', trim( $text ), -1, PREG_SPLIT_NO_EMPTY );
		$lines = array();
		$line  = '';

		foreach ( is_array( $words ) ? $words : array() as $word ) {
			while ( mb_strlen( $word ) > Endpoints::MAX_ADDRESS_LINE ) {
				if ( '' !== $line ) {
					$lines[] = $line;
					$line    = '';
				}

				$lines[] = mb_substr( $word, 0, Endpoints::MAX_ADDRESS_LINE );
				$word    = mb_substr( $word, Endpoints::MAX_ADDRESS_LINE );
			}

			$candidate = '' === $line ? $word : $line . ' ' . $word;

			if ( mb_strlen( $candidate ) > Endpoints::MAX_ADDRESS_LINE ) {
				$lines[] = $line;
				$line    = $word;
			} else {
				$line = $candidate;
			}
		}

		if ( '' !== $line ) {
			$lines[] = $line;
		}

		return $lines;
	}

	/**
	 * Upper-case base-36 digest of a text, of the given length.
	 *
	 * @param string $text   Text.
	 * @param int    $length Length (up to 10).
	 */
	private static function hash36( string $text, int $length ): string {
		$number = base_convert( substr( hash( 'sha256', $text ), 0, 12 ), 16, 36 );

		return strtoupper( substr( str_pad( $number, 10, '0', STR_PAD_LEFT ), -$length ) );
	}

	/**
	 * An amount as Bigblue writes it: a decimal string with a dot.
	 *
	 * @param float $value Amount.
	 */
	private static function amount( float $value ): string {
		return number_format( max( 0.0, $value ), 2, '.', '' );
	}

	/**
	 * Text cut to a number of characters.
	 *
	 * @param string $text  Text.
	 * @param int    $limit Characters.
	 */
	private static function cut( string $text, int $limit ): string {
		return trim( mb_substr( trim( $text ), 0, $limit ) );
	}

	/**
	 * A count that Bigblue may leave out (missing means 0).
	 *
	 * @param array<mixed> $row Row.
	 * @param string       $key Key.
	 */
	private static function count( array $row, string $key ): int {
		return isset( $row[ $key ] ) && is_numeric( $row[ $key ] ) ? max( 0, (int) $row[ $key ] ) : 0;
	}

	/**
	 * Rows that are arrays.
	 *
	 * @param mixed $value List.
	 * @return array<int, array<mixed>>
	 */
	private static function rows( $value ): array {
		return is_array( $value ) ? array_values( array_filter( $value, 'is_array' ) ) : array();
	}

	/**
	 * A scalar field as text.
	 *
	 * @param array<mixed> $row Row.
	 * @param string       $key Key.
	 */
	private static function text( array $row, string $key ): string {
		return isset( $row[ $key ] ) && is_scalar( $row[ $key ] ) ? trim( (string) $row[ $key ] ) : '';
	}

	/**
	 * A date or date-time, or null.
	 *
	 * @param string $value RFC 3339 date-time or YYYY-MM-DD.
	 */
	private static function date( string $value ): ?DateTimeImmutable {
		if ( '' === $value ) {
			return null;
		}

		try {
			return new DateTimeImmutable( $value );
		} catch ( Exception $e ) {
			return null;
		}
	}
}
