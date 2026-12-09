<?php
/**
 * The family-wide shipment record of an order.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Order;

use WC_Order;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes `_wareferry_shipments`: one entry per fulfiller that handles part of the
 * order, in a format shared by every Wareferry plugin.
 *
 * Emails, My Account and the admin read this record, never a plugin's own meta, so a store that
 * stops using a fulfiller still shows the tracking of past orders. Entry fields:
 * fulfiller, fulfiller_name, reference, fulfiller_order_number, lines (item id => qty),
 * tracking (list of {number, carrier, url}), status, updated_at.
 */
final class ShipmentRecord {

	public const META = '_wareferry_shipments';

	/**
	 * Every entry of an order, keyed by fulfiller id.
	 *
	 * @param WC_Order $order Order.
	 * @return array<string, array<string, mixed>>
	 */
	public static function all( WC_Order $order ): array {
		$raw     = $order->get_meta( self::META );
		$decoded = is_string( $raw ) ? json_decode( $raw, true ) : $raw;

		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * One fulfiller's entry, or null.
	 *
	 * @param WC_Order $order        Order.
	 * @param string   $fulfiller_id Fulfiller id.
	 * @return array<string, mixed>|null
	 */
	public static function get( WC_Order $order, string $fulfiller_id ): ?array {
		$all = self::all( $order );

		return isset( $all[ $fulfiller_id ] ) && is_array( $all[ $fulfiller_id ] ) ? $all[ $fulfiller_id ] : null;
	}

	/**
	 * Merges fields into one fulfiller's entry. The caller saves the order.
	 *
	 * @param WC_Order             $order        Order.
	 * @param string               $fulfiller_id Fulfiller id.
	 * @param array<string, mixed> $fields       Fields to set.
	 */
	public static function put( WC_Order $order, string $fulfiller_id, array $fields ): void {
		$all    = self::all( $order );
		$before = (string) ( $all[ $fulfiller_id ]['status'] ?? '' );

		$all[ $fulfiller_id ] = array_merge(
			$all[ $fulfiller_id ] ?? array( 'fulfiller' => $fulfiller_id ),
			$fields,
			array( 'updated_at' => gmdate( 'c' ) )
		);

		$order->update_meta_data( self::META, wp_json_encode( $all ) );

		$after = (string) ( $fields['status'] ?? $before );

		if ( $after !== $before ) {
			/**
			 * Fires when one fulfiller's shipment of an order changes state (family-wide; the
			 * order is not saved yet).
			 *
			 * @since 0.1.0
			 *
			 * @param WC_Order $order        Order.
			 * @param string   $fulfiller_id Fulfiller id.
			 * @param string   $before       Previous state ('' for a new shipment).
			 * @param string   $after        New state.
			 */
			do_action( 'wareferry_shipment_status_changed', $order, $fulfiller_id, $before, $after );
		}
	}

	/**
	 * Tracking numbers of every shipment of the order, in entry order.
	 *
	 * @param WC_Order $order Order.
	 * @return array<int, array{fulfiller_name: string, number: string, carrier: string, url: string}>
	 */
	public static function tracking( WC_Order $order ): array {
		$list = array();

		foreach ( self::all( $order ) as $entry ) {
			foreach ( (array) ( $entry['tracking'] ?? array() ) as $tracking ) {
				if ( is_array( $tracking ) && '' !== (string) ( $tracking['number'] ?? '' ) ) {
					$list[] = array(
						'fulfiller_name' => (string) ( $entry['fulfiller_name'] ?? '' ),
						'number'         => (string) $tracking['number'],
						'carrier'        => (string) ( $tracking['carrier'] ?? '' ),
						'url'            => (string) ( $tracking['url'] ?? '' ),
					);
				}
			}
		}

		return $list;
	}
}
