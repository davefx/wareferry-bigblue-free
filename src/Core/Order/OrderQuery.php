<?php
/**
 * Order queries by fulfilment state, on both order storages.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Order;

use Automattic\WooCommerce\Utilities\OrderUtil;
use WC_Order;

defined( 'ABSPATH' ) || exit;

/**
 * Finds orders by this plugin's order meta: fulfilment state, shipped batch.
 *
 * With HPOS, wc_get_orders() accepts `meta_query`. The legacy posts storage ignores it (and
 * WooCommerce flags it as incorrect usage), so there the meta query is added through the
 * documented `woocommerce_order_data_store_cpt_get_orders_query` filter, only for this query.
 */
final class OrderQuery {

	/**
	 * Query variable that carries the meta clause through to the legacy filter.
	 */
	private const VAR = 'wfbigblue_states';

	/**
	 * Orders in any of the given states, least recently modified first.
	 *
	 * @param string[] $states FulfilmentState values.
	 * @param int      $limit  Maximum orders.
	 * @return WC_Order[]
	 */
	public static function in_states( array $states, int $limit ): array {
		return self::query(
			array(
				'key'     => OrderFulfilment::state_meta_key(),
				'value'   => array_values( $states ),
				'compare' => 'IN',
			),
			$limit,
			'ASC'
		);
	}

	/**
	 * Orders with a meta entry of exactly this value (the key may repeat on an order), newest
	 * first.
	 *
	 * @param string $key   Meta key.
	 * @param string $value Value.
	 * @param int    $limit Maximum orders.
	 * @return WC_Order[]
	 */
	public static function with_meta_value( string $key, string $value, int $limit ): array {
		return self::query(
			array(
				'key'     => $key,
				'value'   => $value,
				'compare' => '=',
			),
			$limit,
			'DESC'
		);
	}

	/**
	 * Runs one meta clause on whichever order storage is active.
	 *
	 * @param array<string, mixed> $clause Meta query clause.
	 * @param int                  $limit  Maximum orders.
	 * @param string               $order  ASC or DESC, by modification date.
	 * @return WC_Order[]
	 */
	private static function query( array $clause, int $limit, string $order ): array {
		$meta_query = array( $clause );

		$args = array(
			'limit'   => $limit,
			'type'    => 'shop_order',
			'orderby' => 'modified',
			'order'   => $order,
		);

		if ( self::hpos_enabled() ) {
			$args['meta_query'] = $meta_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Small batches in background jobs and admin searches.
			$orders             = wc_get_orders( $args );
		} else {
			$args[ self::VAR ] = $meta_query;
			$filter            = static function ( $query, $query_vars ) {
				if ( isset( $query_vars[ self::VAR ] ) && is_array( $query_vars[ self::VAR ] ) ) {
					$query['meta_query']   = isset( $query['meta_query'] ) && is_array( $query['meta_query'] ) ? $query['meta_query'] : array(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Small batches in background jobs and admin searches.
					$query['meta_query'][] = $query_vars[ self::VAR ];
				}

				return $query;
			};

			add_filter( 'woocommerce_order_data_store_cpt_get_orders_query', $filter, 10, 2 );
			$orders = wc_get_orders( $args );
			remove_filter( 'woocommerce_order_data_store_cpt_get_orders_query', $filter, 10 );
		}

		return array_values(
			array_filter(
				is_array( $orders ) ? $orders : array(),
				static function ( $order ): bool {
					return $order instanceof WC_Order;
				}
			)
		);
	}

	/**
	 * Whether orders are stored in WooCommerce's own tables (HPOS).
	 */
	private static function hpos_enabled(): bool {
		return class_exists( OrderUtil::class ) && OrderUtil::custom_orders_table_usage_is_enabled();
	}
}
