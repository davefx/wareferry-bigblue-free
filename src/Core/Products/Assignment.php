<?php
/**
 * Which fulfiller ships a product.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Products;

use WC_Order_Item_Product;
use WC_Product;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the family-wide product assignment.
 *
 * `_wareferry_fulfiller` holds the id of the one fulfiller that ships a product, and is shared
 * by every Wareferry plugin in the store, so a product can never go to two warehouses.
 * Variations inherit the parent's value unless they set their own. `_wareferry_sku_{id}`
 * optionally overrides the SKU for one fulfiller. These names are a contract between plugins:
 * they are deliberately not prefixed per plugin.
 */
final class Assignment {

	public const META_FULFILLER = '_wareferry_fulfiller';
	public const META_SKU       = '_wareferry_sku_';

	/**
	 * Value meaning "the variation follows its parent".
	 */
	public const INHERIT = '';

	/**
	 * Fulfiller id assigned to a product (resolving variation inheritance), or '' for none.
	 *
	 * @param WC_Product $product Product or variation.
	 */
	public static function fulfiller_of( WC_Product $product ): string {
		$own = (string) $product->get_meta( self::META_FULFILLER );

		if ( self::INHERIT !== $own || ! $product->is_type( 'variation' ) ) {
			return $own;
		}

		$parent = wc_get_product( $product->get_parent_id() );

		return $parent instanceof WC_Product ? (string) $parent->get_meta( self::META_FULFILLER ) : '';
	}

	/**
	 * Sets the product's own assignment ('' clears it or, on a variation, means inherit).
	 *
	 * @param WC_Product $product      Product or variation.
	 * @param string     $fulfiller_id Fulfiller id, or ''.
	 */
	public static function assign( WC_Product $product, string $fulfiller_id ): void {
		$fulfiller_id = sanitize_key( $fulfiller_id );

		if ( '' === $fulfiller_id ) {
			$product->delete_meta_data( self::META_FULFILLER );
		} else {
			$product->update_meta_data( self::META_FULFILLER, $fulfiller_id );
		}
	}

	/**
	 * Fulfiller of an order line: the line's own routing decision (item meta, set by Pro
	 * routing rules), else the product's assignment.
	 *
	 * @param WC_Order_Item_Product $item    Order line.
	 * @param WC_Product            $product Its product.
	 */
	public static function fulfiller_of_item( WC_Order_Item_Product $item, WC_Product $product ): string {
		$routed = (string) $item->get_meta( self::META_FULFILLER );

		return '' !== $routed ? $routed : self::fulfiller_of( $product );
	}

	/**
	 * Routes one order line to a fulfiller. The caller saves the item or the order.
	 *
	 * @param WC_Order_Item_Product $item         Order line.
	 * @param string                $fulfiller_id Fulfiller id.
	 */
	public static function route_item( WC_Order_Item_Product $item, string $fulfiller_id ): void {
		$item->update_meta_data( self::META_FULFILLER, sanitize_key( $fulfiller_id ) );
	}

	/**
	 * The SKU a fulfiller knows the product by: its override, else the WooCommerce SKU (a
	 * variation without SKU falls back to its parent's, as WooCommerce does).
	 *
	 * @param WC_Product $product      Product or variation.
	 * @param string     $fulfiller_id Fulfiller id.
	 */
	public static function sku_for( WC_Product $product, string $fulfiller_id ): string {
		$override = (string) $product->get_meta( self::META_SKU . $fulfiller_id );

		return '' !== trim( $override ) ? trim( $override ) : (string) $product->get_sku();
	}
}
