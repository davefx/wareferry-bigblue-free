<?php
/**
 * The Wareferry fulfillers active in this store.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Products;

defined( 'ABSPATH' ) || exit;

/**
 * Every Wareferry plugin announces its fulfiller on the shared `wareferry_fulfillers` filter,
 * so the product selector lists all of them, whichever plugin renders it.
 *
 * This is the first piece of the family layer: deliberately tiny, so that plugins with
 * different core versions agree on it. The filter returns id => name.
 */
final class FulfillerRegistry {

	/**
	 * Active fulfillers, id => name, sorted by name.
	 *
	 * @return array<string, string>
	 */
	public static function all(): array {
		/**
		 * Filters the Wareferry fulfillers active in this store (shared by every Wareferry plugin).
		 *
		 * @since 0.1.0
		 *
		 * @param array<string, string> $fulfillers Fulfiller id => name.
		 */
		$fulfillers = apply_filters( 'wareferry_fulfillers', array() );
		$clean      = array();

		foreach ( is_array( $fulfillers ) ? $fulfillers : array() as $id => $name ) {
			if ( is_string( $id ) && '' !== $id && is_scalar( $name ) ) {
				$clean[ sanitize_key( $id ) ] = (string) $name;
			}
		}

		asort( $clean, SORT_NATURAL | SORT_FLAG_CASE );

		return $clean;
	}

	/**
	 * Registers one fulfiller on the shared filter.
	 *
	 * @param string $id   Fulfiller id.
	 * @param string $name Fulfiller name.
	 */
	public static function announce( string $id, string $name ): void {
		add_filter(
			'wareferry_fulfillers',
			static function ( $fulfillers ) use ( $id, $name ) {
				$fulfillers        = is_array( $fulfillers ) ? $fulfillers : array();
				$fulfillers[ $id ] = $name;

				return $fulfillers;
			}
		);
	}
}
