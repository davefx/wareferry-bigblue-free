<?php
/**
 * Cancels at the fulfiller the orders the store cancels or refunds.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Order;

use WC_Order;

defined( 'ABSPATH' ) || exit;

/**
 * When an order already sent is cancelled or fully refunded in WooCommerce, asks the fulfiller
 * to cancel it too, so it is not shipped anyway.
 *
 * The call runs in an Action Scheduler job, so the status change never waits for the API. If
 * the fulfiller refuses (for example, the order is already picked), FulfilmentService::cancel()
 * leaves a note on the order and the state as it was.
 */
final class CancelOnClose {

	public const HOOK  = 'wfbigblue_cancel_closed';
	public const GROUP = 'wfbigblue';

	/**
	 * WooCommerce statuses that close an order.
	 */
	private const CLOSED = array( 'cancelled', 'refunded' );

	/**
	 * Builds the service.
	 *
	 * @var callable(): FulfilmentService
	 */
	private $service;

	/**
	 * Constructor.
	 *
	 * @param callable(): FulfilmentService $service Builds the service.
	 */
	public function __construct( callable $service ) {
		$this->service = $service;
	}

	/**
	 * Hooks the status changes and the job.
	 */
	public function register(): void {
		foreach ( self::CLOSED as $status ) {
			add_action( 'woocommerce_order_status_' . $status, array( $this, 'on_closed' ), 20, 2 );
		}

		add_action( self::HOOK, array( $this, 'run' ) );
	}

	/**
	 * Queues the cancellation of an order the store just closed, if the fulfiller has it.
	 *
	 * @param int|string    $order_id Order id.
	 * @param WC_Order|null $order    Order.
	 */
	public function on_closed( $order_id, $order = null ): void {
		$order = $order instanceof WC_Order ? $order : wc_get_order( (int) $order_id );

		if ( ! $order instanceof WC_Order || ! self::cancellable( $order ) || ! function_exists( 'as_enqueue_async_action' ) ) {
			return;
		}

		$args = array( 'order_id' => $order->get_id() );

		if ( ! as_has_scheduled_action( self::HOOK, $args, self::GROUP ) ) {
			as_enqueue_async_action( self::HOOK, $args, self::GROUP );
			$order->add_order_note( __( 'The order was closed in the store: asking the warehouse to cancel it.', 'wareferry-for-bigblue' ) );
		}
	}

	/**
	 * Background cancellation, if the order is still closed and still cancellable.
	 *
	 * @param int|string $order_id Order id.
	 */
	public function run( $order_id ): void {
		$order = wc_get_order( (int) $order_id );

		if ( $order instanceof WC_Order && $order->has_status( self::CLOSED ) && self::cancellable( $order ) ) {
			( $this->service )()->cancel( $order );
		}
	}

	/**
	 * Whether the fulfiller has the order and it can still be cancelled there.
	 *
	 * @param WC_Order $order Order.
	 */
	private static function cancellable( WC_Order $order ): bool {
		$state = ( new OrderFulfilment( $order ) )->state();

		return FulfilmentState::CANCELLED !== $state && FulfilmentState::can_move( $state, FulfilmentState::CANCELLED );
	}
}
