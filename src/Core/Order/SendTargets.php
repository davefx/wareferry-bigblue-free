<?php
/**
 * Where an order goes: the warehouse and the delivery service.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Order;

use WC_Order;
use Wareferry\Bigblue\Core\Settings\SettingsStore;

defined( 'ABSPATH' ) || exit;

/**
 * The one place that decides the warehouse and the service of an order, so sending it and
 * estimating its cost (Pro) always agree.
 */
final class SendTargets {

	/**
	 * The warehouse an order goes to.
	 *
	 * @param WC_Order      $order        Order.
	 * @param SettingsStore $settings     Settings.
	 * @param string        $fulfiller_id Fulfiller id.
	 */
	public static function warehouse( WC_Order $order, SettingsStore $settings, string $fulfiller_id ): string {
		$default = $settings->get( 'warehouse_code' );

		/**
		 * Filters the warehouse an order is sent to, on sending and on cost estimates. Pro's
		 * warehouses by destination run at priority 5, so a callback at the default priority
		 * receives their choice and has the last word. Anything but a string keeps the value.
		 *
		 * @since 0.1.0
		 *
		 * @param string   $warehouse    Warehouse code: the settings' warehouse, or Pro's choice by destination.
		 * @param WC_Order $order        Order.
		 * @param string   $fulfiller_id Fulfiller id (since 0.1.1).
		 * @return string The warehouse code.
		 */
		$warehouse = apply_filters( 'wfbigblue_order_warehouse', $default, $order, $fulfiller_id );

		return is_string( $warehouse ) ? trim( $warehouse ) : $default;
	}

	/**
	 * The delivery service an order is sent with.
	 *
	 * @param WC_Order      $order        Order.
	 * @param SettingsStore $settings     Settings.
	 * @param string        $fulfiller_id Fulfiller id.
	 */
	public static function service( WC_Order $order, SettingsStore $settings, string $fulfiller_id ): string {
		$default = $settings->get( 'service_code' );

		/**
		 * Filters the delivery service an order is sent with, on sending and on cost estimates,
		 * e.g. express for some shipping methods. The code must be one the fulfiller offers.
		 * Anything but a string keeps the settings' service.
		 *
		 * @since 0.1.1
		 *
		 * @param string   $service_code Service code from the settings.
		 * @param WC_Order $order        Order.
		 * @param string   $fulfiller_id Fulfiller id.
		 * @return string The service code.
		 */
		$service = apply_filters( 'wfbigblue_order_service', $default, $order, $fulfiller_id );

		return is_string( $service ) ? trim( $service ) : $default;
	}
}
