<?php
/**
 * Hands tracking numbers to popular tracking plugins.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Order;

use WC_Order;
use Wareferry\Bigblue\Core\Fulfiller\FulfillerInterface;

defined( 'ABSPATH' ) || exit;

/**
 * When Advanced Shipment Tracking or WooCommerce Shipment Tracking is active, adds each new
 * tracking number through its public function, so their emails, apps and integrations keep
 * working. Each number is handed over once.
 */
final class TrackingCompat {

	private const PUSHED = '_wfbigblue_tracking_pushed';

	/**
	 * The fulfiller.
	 *
	 * @var FulfillerInterface
	 */
	private FulfillerInterface $fulfiller;

	/**
	 * Constructor.
	 *
	 * @param FulfillerInterface $fulfiller The fulfiller.
	 */
	public function __construct( FulfillerInterface $fulfiller ) {
		$this->fulfiller = $fulfiller;
	}

	/**
	 * Hooks the handover.
	 */
	public function register(): void {
		add_action( 'wfbigblue_tracking_updated', array( $this, 'push' ), 10, 2 );
	}

	/**
	 * Hands new numbers to the active tracking plugin.
	 *
	 * @param WC_Order                                                        $order    Order.
	 * @param array<int, array{number: string, carrier: string, url: string}> $tracking Tracking numbers.
	 */
	public function push( $order, $tracking ): void {
		if ( ! $order instanceof WC_Order || ! is_array( $tracking ) ) {
			return;
		}

		$has_ast = function_exists( 'ast_insert_tracking_number' );
		$has_st  = function_exists( 'wc_st_add_tracking_number' );

		if ( ! $has_ast && ! $has_st ) {
			return;
		}

		$pushed = (array) json_decode( (string) $order->get_meta( self::PUSHED ), true );

		foreach ( $tracking as $item ) {
			$number = is_array( $item ) ? (string) ( $item['number'] ?? '' ) : '';

			if ( '' === $number || in_array( $number, $pushed, true ) ) {
				continue;
			}

			if ( $has_ast ) {
				ast_insert_tracking_number( $order->get_id(), $number, $this->fulfiller->name(), time(), 0 );
			} else {
				wc_st_add_tracking_number( $order->get_id(), $number, $this->fulfiller->name(), time(), (string) ( $item['url'] ?? '' ) );
			}

			$pushed[] = $number;
		}

		$order->update_meta_data( self::PUSHED, wp_json_encode( array_values( $pushed ) ) );
	}
}
