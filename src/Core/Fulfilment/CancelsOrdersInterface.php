<?php
/**
 * Optional capability: cancelling outbound orders.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Fulfilment;

defined( 'ABSPATH' ) || exit;

/**
 * Implemented by clients whose fulfiller lets the merchant cancel an order through the API.
 */
interface CancelsOrdersInterface {

	/**
	 * Cancels an outbound order.
	 *
	 * @param string $reference Merchant order reference.
	 * @throws ApiException When the order is unknown or can no longer be cancelled.
	 */
	public function cancel_outbound_order( string $reference ): void;
}
