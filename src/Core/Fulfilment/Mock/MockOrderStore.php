<?php
/**
 * Persistent store for the simulated warehouse.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Fulfilment\Mock;

use ArrayAccess;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps mock orders in a non-autoloaded WordPress option.
 *
 * @implements ArrayAccess<string, array{created_at: int, cancelled_at: int}>
 */
final class MockOrderStore implements ArrayAccess {

	public const OPTION = \Wareferry\Bigblue\Core\Support\Options::MOCK_ORDERS;

	/**
	 * Stored orders.
	 *
	 * @return array<string, array{created_at: int, cancelled_at: int}>
	 */
	private function all(): array {
		$orders = get_option( self::OPTION, array() );

		return is_array( $orders ) ? $orders : array();
	}

	/**
	 * Whether an order exists.
	 *
	 * @param mixed $offset Reference.
	 */
	public function offsetExists( $offset ): bool {
		return isset( $this->all()[ (string) $offset ] );
	}

	/**
	 * An order.
	 *
	 * @param mixed $offset Reference.
	 * @return array{created_at: int, cancelled_at: int}|null
	 */
	#[\ReturnTypeWillChange]
	public function offsetGet( $offset ) {
		return $this->all()[ (string) $offset ] ?? null;
	}

	/**
	 * Saves an order.
	 *
	 * @param mixed $offset Reference.
	 * @param mixed $value  Order data.
	 */
	public function offsetSet( $offset, $value ): void {
		$orders                     = $this->all();
		$orders[ (string) $offset ] = $value;
		update_option( self::OPTION, $orders, false );
	}

	/**
	 * Deletes an order.
	 *
	 * @param mixed $offset Reference.
	 */
	public function offsetUnset( $offset ): void {
		$orders = $this->all();
		unset( $orders[ (string) $offset ] );
		update_option( self::OPTION, $orders, false );
	}
}
