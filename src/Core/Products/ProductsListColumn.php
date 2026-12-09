<?php
/**
 * "Fulfilled by" column and filter on the products list (Wareferry family).
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Products;

use WC_Product;

defined( 'ABSPATH' ) || exit;

/**
 * Shows which fulfiller each product is assigned to, and filters the list by it. Together
 * with the bulk-edit selector, it is how a store moves products between fulfillers.
 *
 * Several Wareferry plugins hook it; the column key is shared, and the cell and the filter
 * are printed once per request.
 */
final class ProductsListColumn {

	public const COLUMN = 'wareferry_fulfiller';
	public const FILTER = 'wareferry_fulfiller';

	/**
	 * Filter value for products without a fulfiller.
	 */
	public const NONE = '__none';

	/**
	 * Hooks the column, its cells and the filter.
	 */
	public function register(): void {
		add_filter( 'manage_edit-product_columns', array( $this, 'add_column' ), 20 );
		add_action( 'manage_product_posts_custom_column', array( $this, 'render_cell' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( $this, 'render_filter' ), 20 );
		add_filter( 'request', array( $this, 'filter_query' ) );
	}

	/**
	 * Adds the column after the SKU (or at the end).
	 *
	 * @param array<string, string>|mixed $columns Columns.
	 * @return array<string, string>
	 */
	public function add_column( $columns ): array {
		$columns = is_array( $columns ) ? $columns : array();

		if ( isset( $columns[ self::COLUMN ] ) ) {
			return $columns;
		}

		$label  = __( 'Fulfilled by', 'wareferry-for-bigblue' );
		$result = array();

		foreach ( $columns as $key => $value ) {
			$result[ $key ] = $value;
			if ( 'sku' === $key ) {
				$result[ self::COLUMN ] = $label;
			}
		}

		if ( ! isset( $result[ self::COLUMN ] ) ) {
			$result[ self::COLUMN ] = $label;
		}

		return $result;
	}

	/**
	 * Prints one cell, once per product per request.
	 *
	 * @param string|mixed $column  Column key.
	 * @param int|mixed    $post_id Product id.
	 */
	public function render_cell( $column, $post_id ): void {
		$post_id = (int) $post_id;

		if ( self::COLUMN !== $column || ! empty( $GLOBALS['wareferry_column_rendered'][ $post_id ] ) ) {
			return;
		}

		$GLOBALS['wareferry_column_rendered'][ $post_id ] = true;

		$product = wc_get_product( $post_id );
		$id      = $product instanceof WC_Product ? Assignment::fulfiller_of( $product ) : '';

		if ( '' === $id ) {
			echo '<span class="na">&ndash;</span>';
			return;
		}

		$names = FulfillerRegistry::all();

		/* translators: %s: fulfiller id. */
		echo esc_html( $names[ $id ] ?? sprintf( __( '%s (plugin not active)', 'wareferry-for-bigblue' ), $id ) );
	}

	/**
	 * The filter dropdown, once, on the products list.
	 *
	 * @param string|mixed $post_type Post type of the list.
	 */
	public function render_filter( $post_type = '' ): void {
		if ( 'product' !== $post_type || did_action( 'wareferry_products_filter_rendered' ) ) {
			return;
		}

		/**
		 * Marks the shared products-list filter as rendered in this request (Wareferry family).
		 *
		 * @since 0.1.0
		 */
		do_action( 'wareferry_products_filter_rendered' );

		$current = self::requested();
		$options = array(
			''         => __( 'Any fulfiller', 'wareferry-for-bigblue' ),
			self::NONE => __( 'Not sent to a warehouse', 'wareferry-for-bigblue' ),
		) + FulfillerRegistry::all();

		echo '<select name="' . esc_attr( self::FILTER ) . '">';
		foreach ( $options as $value => $label ) {
			echo '<option value="' . esc_attr( (string) $value ) . '"' . selected( $current, (string) $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * Requested filter value, or ''.
	 */
	public static function requested(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
		return isset( $_GET[ self::FILTER ] ) ? sanitize_key( wp_unslash( $_GET[ self::FILTER ] ) ) : '';
	}

	/**
	 * Adds the filter to the products list query, once.
	 *
	 * @param array<string, mixed>|mixed $vars Query vars.
	 * @return array<string, mixed>
	 */
	public function filter_query( $vars ): array {
		$vars = is_array( $vars ) ? $vars : array();

		return self::apply_filter( $vars, self::requested() );
	}

	/**
	 * Query vars with the fulfiller clause for a filter value.
	 *
	 * @param array<string, mixed> $vars  Query vars.
	 * @param string               $value Filter value: a fulfiller id, NONE, or ''.
	 * @return array<string, mixed>
	 */
	public static function apply_filter( array $vars, string $value ): array {
		if ( '' === $value || ( $vars['post_type'] ?? '' ) !== 'product' || ! empty( $vars['wareferry_filtered'] ) ) {
			return $vars;
		}

		$clause = self::NONE === $value
			? array(
				'relation' => 'OR',
				array(
					'key'     => Assignment::META_FULFILLER,
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'   => Assignment::META_FULFILLER,
					'value' => '',
				),
			)
			: array(
				'key'   => Assignment::META_FULFILLER,
				'value' => $value,
			);

		$meta_query                 = isset( $vars['meta_query'] ) && is_array( $vars['meta_query'] ) ? $vars['meta_query'] : array(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin list filter.
		$meta_query[]               = $clause;
		$vars['meta_query']         = $meta_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin list filter.
		$vars['wareferry_filtered'] = true;

		return $vars;
	}
}
