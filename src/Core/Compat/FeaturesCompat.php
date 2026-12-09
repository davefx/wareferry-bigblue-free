<?php
/**
 * WooCommerce feature compatibility declarations.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Compat;

use Automattic\WooCommerce\Utilities\FeaturesUtil;

defined( 'ABSPATH' ) || exit;

/**
 * Tells WooCommerce which optional features this plugin supports.
 */
final class FeaturesCompat {

	/**
	 * Features the plugin is compatible with.
	 *
	 * `custom_order_tables` is HPOS; `cart_checkout_blocks` is the block-based Cart and Checkout.
	 */
	public const COMPATIBLE_FEATURES = array(
		'custom_order_tables',
		'cart_checkout_blocks',
	);

	/**
	 * Declares compatibility. Hooked on `before_woocommerce_init`.
	 */
	public static function declare_compatibility(): void {
		if ( ! class_exists( FeaturesUtil::class ) ) {
			return;
		}

		foreach ( self::COMPATIBLE_FEATURES as $feature ) {
			FeaturesUtil::declare_compatibility( $feature, WFBIGBLUE_PLUGIN_FILE, true );
		}
	}
}
