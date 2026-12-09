<?php
/**
 * Fulfilment states of an order, for one fulfiller.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Order;

defined( 'ABSPATH' ) || exit;

/**
 * The states and the moves allowed between them.
 *
 * ```
 * none ─▶ sending ─▶ submitted ─▶ accepted ─▶ shipped ─▶ delivered
 *            │            └─────▶ failed / exception
 *            └─▶ failed (send rejected)
 * sending/submitted/accepted ─▶ cancelled; failed/exception/cancelled ─▶ sending (send again)
 * ```
 */
final class FulfilmentState {

	public const NONE      = 'none';
	public const SENDING   = 'sending';
	public const SUBMITTED = 'submitted';
	public const ACCEPTED  = 'accepted';
	public const SHIPPED   = 'shipped';
	public const DELIVERED = 'delivered';
	public const FAILED    = 'failed';
	public const EXCEPTION = 'exception';
	public const CANCELLED = 'cancelled';

	private const MOVES = array(
		self::NONE      => array( self::SENDING ),
		self::SENDING   => array( self::SUBMITTED, self::ACCEPTED, self::FAILED, self::CANCELLED ),
		self::SUBMITTED => array( self::ACCEPTED, self::SHIPPED, self::FAILED, self::EXCEPTION, self::CANCELLED ),
		self::ACCEPTED  => array( self::SHIPPED, self::DELIVERED, self::EXCEPTION, self::CANCELLED ),
		self::SHIPPED   => array( self::DELIVERED, self::EXCEPTION ),
		self::DELIVERED => array(),
		self::FAILED    => array( self::SENDING ),
		self::EXCEPTION => array( self::SENDING, self::ACCEPTED, self::SHIPPED, self::DELIVERED, self::CANCELLED ),
		self::CANCELLED => array( self::SENDING ),
	);

	/**
	 * Every state.
	 *
	 * @return string[]
	 */
	public static function all(): array {
		return array_keys( self::MOVES );
	}

	/**
	 * Whether moving from one state to another is allowed (staying put always is).
	 *
	 * @param string $from Current state.
	 * @param string $to   Next state.
	 */
	public static function can_move( string $from, string $to ): bool {
		return $from === $to || in_array( $to, self::MOVES[ $from ] ?? array(), true );
	}

	/**
	 * Whether the order can be (re)sent from this state.
	 *
	 * @param string $state State.
	 */
	public static function can_send( string $state ): bool {
		return self::can_move( $state, self::SENDING ) && self::SENDING !== $state;
	}

	/**
	 * Whether the shipment is still in the fulfiller's hands and may need checking.
	 *
	 * @param string $state State.
	 */
	public static function is_open( string $state ): bool {
		return in_array( $state, array( self::SENDING, self::SUBMITTED, self::ACCEPTED, self::SHIPPED, self::EXCEPTION ), true );
	}

	/**
	 * Human label.
	 *
	 * @param string $state State.
	 */
	public static function label( string $state ): string {
		$labels = array(
			self::NONE      => __( 'Not sent', 'wareferry-for-bigblue' ),
			self::SENDING   => __( 'Sending', 'wareferry-for-bigblue' ),
			self::SUBMITTED => __( 'Sent, awaiting acceptance', 'wareferry-for-bigblue' ),
			self::ACCEPTED  => __( 'Accepted by the warehouse', 'wareferry-for-bigblue' ),
			self::SHIPPED   => __( 'Shipped', 'wareferry-for-bigblue' ),
			self::DELIVERED => __( 'Delivered', 'wareferry-for-bigblue' ),
			self::FAILED    => __( 'Failed', 'wareferry-for-bigblue' ),
			self::EXCEPTION => __( 'Needs attention', 'wareferry-for-bigblue' ),
			self::CANCELLED => __( 'Cancelled', 'wareferry-for-bigblue' ),
		);

		return $labels[ $state ] ?? $state;
	}
}
