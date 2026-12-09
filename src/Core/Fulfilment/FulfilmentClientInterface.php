<?php
/**
 * Fulfiller client contract.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Fulfilment;

use Wareferry\Bigblue\Core\Fulfilment\Dto\OrderStatus;
use Wareferry\Bigblue\Core\Fulfilment\Dto\OutboundOrderRequest;
use Wareferry\Bigblue\Core\Fulfilment\Dto\TrackingEvent;

defined( 'ABSPATH' ) || exit;

/**
 * What every fulfiller must offer, in the plugin's own terms.
 *
 * The merchant's stock sits in the fulfiller's warehouse. The plugin sends each order as an
 * outbound order, the fulfiller picks, packs and hands it to a carrier, and the plugin follows
 * it until delivery. Optional capabilities (cancelling, listing warehouses, batch stock) are
 * separate interfaces in this namespace. A client implements the ones its fulfiller supports,
 * and the rest of the plugin checks with `instanceof` before offering the feature.
 *
 * Orders are identified by the merchant's reference (the WooCommerce order number). Every
 * method throws ApiException on failure.
 */
interface FulfilmentClientInterface {

	/**
	 * Checks that the fulfiller is reachable and the credentials and account are accepted.
	 *
	 * @throws ApiException When the connection, credentials or account fail.
	 */
	public function test_connection(): void;

	/**
	 * Sends an order to the warehouse. Fulfillers may process it asynchronously: poll
	 * get_order_status() for the outcome.
	 *
	 * @param OutboundOrderRequest $request The order.
	 * @throws ApiException When the fulfiller rejects the request (e.g. a duplicate reference).
	 */
	public function create_outbound_order( OutboundOrderRequest $request ): void;

	/**
	 * Processing state of an order sent with create_outbound_order().
	 *
	 * @param string $reference Merchant order reference.
	 * @throws ApiException When the call fails.
	 */
	public function get_order_status( string $reference ): OrderStatus;

	/**
	 * Tracking history of an order's parcels, oldest event first.
	 *
	 * @param string $reference Merchant order reference.
	 * @return TrackingEvent[]
	 * @throws ApiException When the call fails.
	 */
	public function get_tracking( string $reference ): array;
}
