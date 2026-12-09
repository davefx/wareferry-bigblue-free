<?php
/**
 * Background checks with Action Scheduler.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Order;

defined( 'ABSPATH' ) || exit;

/**
 * Schedules the acceptance checks after an order is sent: +1, +5, +15 and +60 minutes, each a
 * single action with the order id. A check that finds the order settled cancels the rest.
 *
 * Action Scheduler ships with WooCommerce. Everything runs in the plugin's own group, so
 * deactivation can remove it all at once.
 */
final class Scheduler {

	public const HOOK  = 'wfbigblue_check_order';
	public const GROUP = 'wfbigblue';

	/**
	 * Delays of the checks after sending, in seconds.
	 */
	public const DELAYS = array( 60, 300, 900, 3600 );

	/**
	 * Returns the current Unix time.
	 *
	 * @var callable(): int
	 */
	private $clock;

	/**
	 * Constructor.
	 *
	 * @param (callable(): int)|null $clock Time source (tests pass their own).
	 */
	public function __construct( ?callable $clock = null ) {
		$this->clock = $clock ?? 'time';
	}

	/**
	 * Schedules the checks for an order (replacing pending ones).
	 *
	 * @param int $order_id Order id.
	 */
	public function schedule_checks( int $order_id ): void {
		if ( ! function_exists( 'as_schedule_single_action' ) ) {
			return;
		}

		$this->unschedule_checks( $order_id );

		$now = (int) ( $this->clock )();

		foreach ( self::DELAYS as $attempt => $delay ) {
			as_schedule_single_action( $now + $delay, self::HOOK, self::args( $order_id, $attempt ), self::GROUP );
		}
	}

	/**
	 * Removes an order's pending checks.
	 *
	 * @param int $order_id Order id.
	 */
	public function unschedule_checks( int $order_id ): void {
		if ( ! function_exists( 'as_unschedule_all_actions' ) ) {
			return;
		}

		foreach ( array_keys( self::DELAYS ) as $attempt ) {
			as_unschedule_all_actions( self::HOOK, self::args( $order_id, $attempt ), self::GROUP );
		}
	}

	/**
	 * Removes every action of the plugin (on deactivation).
	 */
	public static function unschedule_all(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), self::GROUP );
		}
	}

	/**
	 * Arguments of one check.
	 *
	 * @param int $order_id Order id.
	 * @param int $attempt  Attempt index.
	 * @return array{order_id: int, attempt: int}
	 */
	public static function args( int $order_id, int $attempt ): array {
		return array(
			'order_id' => $order_id,
			'attempt'  => $attempt,
		);
	}
}
