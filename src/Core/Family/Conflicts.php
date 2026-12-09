<?php
/**
 * Family layer: warnings about products assigned to fulfillers that are not active.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Family;

use Wareferry\Bigblue\Core\Products\Assignment;
use Wareferry\Bigblue\Core\Products\FulfillerRegistry;
use Wareferry\Bigblue\Core\Products\ProductsListColumn;

defined( 'ABSPATH' ) || exit;

/**
 * A product assigned to a fulfiller whose Wareferry plugin was deactivated is never sent
 * anywhere, silently. This warns about it on the WooCommerce screens, with a link to those
 * products and to the migration assistant.
 */
final class Conflicts {

	/**
	 * Transient with the fulfiller ids in use on products.
	 */
	private const CACHE = 'wareferry_assigned_fulfillers';

	/**
	 * Hooks the notice and the cache invalidation.
	 */
	public function register(): void {
		add_action( 'admin_notices', array( $this, 'notice' ) );
		add_action( 'updated_post_meta', array( $this, 'flush' ), 10, 3 );
		add_action( 'added_post_meta', array( $this, 'flush' ), 10, 3 );
		add_action( 'deleted_post_meta', array( $this, 'flush' ), 10, 3 );
	}

	/**
	 * Drops the cache when an assignment changes.
	 *
	 * @param mixed $meta_id   Unused.
	 * @param mixed $object_id Unused.
	 * @param mixed $meta_key  Meta key.
	 */
	public function flush( $meta_id, $object_id, $meta_key ): void {
		if ( Assignment::META_FULFILLER === $meta_key ) {
			delete_transient( self::CACHE );
		}
	}

	/**
	 * Fulfiller ids assigned to products or variations, with the number of products each.
	 *
	 * @return array<string, int>
	 */
	public static function assigned(): array {
		$cached = get_transient( self::CACHE );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		global $wpdb;

		// One grouped count over the meta table; WP_Query cannot group by meta value.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached in a transient below.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT pm.meta_value AS fulfiller, COUNT(*) AS products FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND pm.meta_value <> '' AND p.post_type IN ('product', 'product_variation') AND p.post_status <> 'trash' GROUP BY pm.meta_value",
				Assignment::META_FULFILLER
			),
			ARRAY_A
		);

		$assigned = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$assigned[ (string) $row['fulfiller'] ] = (int) $row['products'];
		}

		set_transient( self::CACHE, $assigned, 10 * MINUTE_IN_SECONDS );

		return $assigned;
	}

	/**
	 * Assigned fulfiller ids with no active plugin, with their product counts.
	 *
	 * @return array<string, int>
	 */
	public static function orphaned(): array {
		return array_diff_key( self::assigned(), FulfillerRegistry::all() );
	}

	/**
	 * The notice, for shop managers on WooCommerce screens.
	 */
	public function notice(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! self::on_woocommerce_screen() ) {
			return;
		}

		foreach ( self::orphaned() as $id => $count ) {
			$products = add_query_arg(
				array(
					'post_type'                => 'product',
					ProductsListColumn::FILTER => $id,
				),
				admin_url( 'edit.php' )
			);

			$assistant = add_query_arg(
				array(
					'page' => MigrationAssistant::PAGE,
					'from' => $id,
				),
				admin_url( 'tools.php' )
			);

			echo '<div class="notice notice-warning"><p>';
			echo esc_html(
				sprintf(
					/* translators: 1: number of products, 2: fulfiller id. */
					_n(
						'%1$d product is assigned to "%2$s", but no active Wareferry plugin handles that fulfiller. Its orders are not sent to any warehouse.',
						'%1$d products are assigned to "%2$s", but no active Wareferry plugin handles that fulfiller. Their orders are not sent to any warehouse.',
						$count,
						'wareferry-for-bigblue'
					),
					$count,
					$id
				)
			);
			echo ' <a href="' . esc_url( $products ) . '">' . esc_html__( 'Show them', 'wareferry-for-bigblue' ) . '</a> · <a href="' . esc_url( $assistant ) . '">' . esc_html__( 'Reassign them', 'wareferry-for-bigblue' ) . '</a>';
			echo '</p></div>';
		}
	}

	/**
	 * Whether the current screen is a WooCommerce one (products, orders, settings, dashboard).
	 */
	private static function on_woocommerce_screen(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( null === $screen ) {
			return false;
		}

		return in_array( $screen->post_type, array( 'product', 'shop_order' ), true )
			|| false !== strpos( (string) $screen->id, 'woocommerce' )
			|| 'dashboard' === $screen->id;
	}
}
