<?php
/**
 * Runs the scheduled acceptance checks.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Order;

use WC_Order;

defined( 'ABSPATH' ) || exit;

/**
 * Handler of Scheduler::HOOK: refreshes the order and, once it is settled (no longer waiting
 * for acceptance), cancels the remaining checks. Continuous tracking until delivery is a Pro
 * feature; the free plugin checks acceptance and lets the merchant refresh by hand.
 */
final class BackgroundCheck {

	/**
	 * Service.
	 *
	 * @var callable(): FulfilmentService
	 */
	private $service;

	/**
	 * Scheduler.
	 *
	 * @var Scheduler
	 */
	private Scheduler $scheduler;

	/**
	 * Constructor.
	 *
	 * @param callable(): FulfilmentService $service   Builds the service.
	 * @param Scheduler                     $scheduler Scheduler.
	 */
	public function __construct( callable $service, Scheduler $scheduler ) {
		$this->service   = $service;
		$this->scheduler = $scheduler;
	}

	/**
	 * Hooks the handler.
	 */
	public function register(): void {
		add_action( Scheduler::HOOK, array( $this, 'run' ) );
	}

	/**
	 * Runs one check.
	 *
	 * Action Scheduler passes the order id first; the attempt index that follows only keeps the
	 * scheduled actions distinct.
	 *
	 * @param int|string $order_id Order id.
	 */
	public function run( $order_id ): void {
		$order = wc_get_order( (int) $order_id );

		if ( ! $order instanceof WC_Order ) {
			$this->scheduler->unschedule_checks( (int) $order_id );
			return;
		}

		( $this->service )()->refresh( $order );

		$state = ( new OrderFulfilment( $order ) )->state();

		if ( ! in_array( $state, array( FulfilmentState::SENDING, FulfilmentState::SUBMITTED ), true ) ) {
			$this->scheduler->unschedule_checks( $order->get_id() );
		}
	}
}
