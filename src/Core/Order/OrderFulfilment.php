<?php
/**
 * This plugin's fulfilment data on one order.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Order;

use WC_Order;
use Wareferry\Bigblue\Core\Fulfilment\Dto\ApiError;
use Wareferry\Bigblue\Core\Fulfilment\Dto\TrackingEvent;

defined( 'ABSPATH' ) || exit;

/**
 * The only class that reads or writes this plugin's own order meta, always through WC_Order
 * CRUD (HPOS-safe). Callers save the order.
 */
final class OrderFulfilment {

	private const STATE            = '_wfbigblue_state';
	private const REFERENCE        = '_wfbigblue_reference';
	private const ATTEMPT          = '_wfbigblue_attempt';
	private const FULFILLER_NUMBER = '_wfbigblue_provider_order_number';
	private const LINES            = '_wfbigblue_lines';
	private const LAST_ERROR       = '_wfbigblue_last_error';
	private const EVENTS           = '_wfbigblue_events';
	private const SYNCED_AT        = '_wfbigblue_synced_at';
	private const WAREHOUSE        = '_wfbigblue_warehouse';
	private const SENDING_AT       = '_wfbigblue_sending_at';

	/**
	 * Events kept on the order.
	 */
	private const MAX_EVENTS = 30;

	/**
	 * The order.
	 *
	 * @var WC_Order
	 */
	private WC_Order $order;

	/**
	 * Constructor.
	 *
	 * @param WC_Order $order Order.
	 */
	public function __construct( WC_Order $order ) {
		$this->order = $order;
	}

	/**
	 * The order.
	 */
	public function order(): WC_Order {
		return $this->order;
	}

	/**
	 * Current state.
	 */
	public function state(): string {
		$state = (string) $this->order->get_meta( self::STATE );

		return in_array( $state, FulfilmentState::all(), true ) ? $state : FulfilmentState::NONE;
	}

	/**
	 * Moves to another state, with an order note when the state really changes. Returns false
	 * (and changes nothing) when the move is not allowed.
	 *
	 * @param string $to   Next state.
	 * @param string $note Order note (plain text), or '' for none.
	 */
	public function transition( string $to, string $note = '' ): bool {
		$from = $this->state();

		if ( ! FulfilmentState::can_move( $from, $to ) ) {
			return false;
		}

		$this->order->update_meta_data( self::STATE, $to );

		if ( FulfilmentState::SENDING === $to ) {
			$this->order->update_meta_data( self::SENDING_AT, (string) time() );
		}

		// A check that finds the same state again says nothing new: no note, or a shipped order
		// would get one on every tracking check until it is delivered.
		if ( '' !== $note && $from !== $to ) {
			$this->order->add_order_note( $note );
		}

		if ( $from !== $to ) {
			/**
			 * Fires when an order's fulfilment state changes.
			 *
			 * @since 0.1.0
			 *
			 * @param WC_Order $order Order (not yet saved).
			 * @param string   $from  Previous state.
			 * @param string   $to    New state.
			 */
			do_action( 'wfbigblue_fulfilment_state_changed', $this->order, $from, $to );
		}

		return true;
	}

	/**
	 * Reference sent to the fulfiller, or ''.
	 */
	public function reference(): string {
		return (string) $this->order->get_meta( self::REFERENCE );
	}

	/**
	 * Reference for the next send: the order number on the first attempt, then with a suffix,
	 * because fulfillers reject a reference they have seen before. Records the attempt.
	 *
	 * @param string $base       Order number (after filters).
	 * @param int    $max_length Longest reference the fulfiller accepts.
	 */
	public function next_reference( string $base, int $max_length = 50 ): string {
		$reference = $this->upcoming_reference( $base, $max_length );
		$this->order->update_meta_data( self::ATTEMPT, (string) ( (int) $this->order->get_meta( self::ATTEMPT ) + 1 ) );
		$this->order->update_meta_data( self::REFERENCE, $reference );

		return $this->reference();
	}

	/**
	 * The reference next_reference() would return, without recording anything.
	 *
	 * @param string $base       Order number (after filters).
	 * @param int    $max_length Longest reference the fulfiller accepts.
	 */
	public function upcoming_reference( string $base, int $max_length = 50 ): string {
		$attempt = (int) $this->order->get_meta( self::ATTEMPT ) + 1;
		$suffix  = 1 === $attempt ? '' : '-' . $attempt;

		return substr( $base, 0, max( 1, $max_length - strlen( $suffix ) ) ) . $suffix;
	}

	/**
	 * Warehouse the order was sent to, or '' (older orders: the settings' warehouse).
	 */
	public function warehouse(): string {
		return (string) $this->order->get_meta( self::WAREHOUSE );
	}

	/**
	 * Records the warehouse the order was sent to. The caller saves the order.
	 *
	 * @param string $code Warehouse code.
	 */
	public function set_warehouse( string $code ): void {
		$this->order->update_meta_data( self::WAREHOUSE, $code );
	}

	/**
	 * The fulfiller's own order number, or ''.
	 */
	public function fulfiller_order_number(): string {
		return (string) $this->order->get_meta( self::FULFILLER_NUMBER );
	}

	/**
	 * Sets the fulfiller's own order number.
	 *
	 * @param string $number Number.
	 */
	public function set_fulfiller_order_number( string $number ): void {
		if ( '' !== $number ) {
			$this->order->update_meta_data( self::FULFILLER_NUMBER, $number );
		}
	}

	/**
	 * Lines sent, item id => quantity.
	 *
	 * @return array<int, int>
	 */
	public function lines(): array {
		$lines = json_decode( (string) $this->order->get_meta( self::LINES ), true );

		return is_array( $lines ) ? array_map( 'intval', $lines ) : array();
	}

	/**
	 * Records the lines sent.
	 *
	 * @param array<int, int> $lines Item id => quantity.
	 */
	public function set_lines( array $lines ): void {
		$this->order->update_meta_data( self::LINES, wp_json_encode( $lines ) );
	}

	/**
	 * Last error, or null.
	 *
	 * @return array{code: string, message: string, provider_code: string, request_id: string, at: string}|null
	 */
	public function last_error(): ?array {
		$error = json_decode( (string) $this->order->get_meta( self::LAST_ERROR ), true );

		return is_array( $error ) && isset( $error['message'] ) ? array(
			'code'          => (string) ( $error['code'] ?? '' ),
			'message'       => (string) $error['message'],
			'provider_code' => (string) ( $error['provider_code'] ?? '' ),
			'request_id'    => (string) ( $error['request_id'] ?? '' ),
			'at'            => (string) ( $error['at'] ?? '' ),
		) : null;
	}

	/**
	 * Records an error (from the fulfiller, or a local one with code "local").
	 *
	 * @param ApiError|string $error Error or local message.
	 */
	public function set_error( $error ): void {
		$data = $error instanceof ApiError
			? array(
				'code'          => $error->get_code(),
				'message'       => $error->get_message(),
				'provider_code' => $error->get_carrier_code(),
				'request_id'    => $error->get_request_id(),
			)
			: array(
				'code'    => 'local',
				'message' => $error,
			);

		$data['at'] = gmdate( 'c' );
		$this->order->update_meta_data( self::LAST_ERROR, wp_json_encode( $data ) );
	}

	/**
	 * Clears the last error.
	 */
	public function clear_error(): void {
		$this->order->delete_meta_data( self::LAST_ERROR );
	}

	/**
	 * Stored tracking events, oldest first.
	 *
	 * @return array<int, array{at: string, status: string, description: string, location: string, tracking_number: string}>
	 */
	public function events(): array {
		$events = json_decode( (string) $this->order->get_meta( self::EVENTS ), true );

		return is_array( $events ) ? $events : array();
	}

	/**
	 * Stores the latest tracking events (oldest first) and marks the sync time.
	 *
	 * @param TrackingEvent[] $events Events.
	 */
	public function set_events( array $events ): void {
		$rows = array();

		foreach ( array_slice( $events, -self::MAX_EVENTS ) as $event ) {
			$rows[] = array(
				'at'              => $event->get_occurred_at()->format( 'c' ),
				'status'          => $event->get_status(),
				'description'     => $event->get_description(),
				'location'        => $event->get_location(),
				'tracking_number' => $event->get_tracking_number(),
			);
		}

		$this->order->update_meta_data( self::EVENTS, wp_json_encode( $rows ) );
		$this->mark_synced();
	}

	/**
	 * When the order last entered "sending" (Unix time), or 0.
	 */
	public function sending_at(): int {
		return (int) $this->order->get_meta( self::SENDING_AT );
	}

	/**
	 * Records a successful sync now.
	 */
	public function mark_synced(): void {
		$this->order->update_meta_data( self::SYNCED_AT, (string) time() );
	}

	/**
	 * Last successful sync (Unix time), or 0.
	 */
	public function synced_at(): int {
		return (int) $this->order->get_meta( self::SYNCED_AT );
	}

	/**
	 * Meta key of the state, for order queries (wc_get_orders meta_query is HPOS-safe).
	 */
	public static function state_meta_key(): string {
		return self::STATE;
	}
}
