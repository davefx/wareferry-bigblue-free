<?php
/**
 * Optional capability: listing the delivery services the merchant can use.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Fulfilment;

defined( 'ABSPATH' ) || exit;

/**
 * Implemented by clients whose fulfiller exposes the service products a merchant has signed.
 * Without it, the settings screen asks for the service code as text.
 */
interface ListsServicesInterface {

	/**
	 * Services the merchant can ship with, code => display name.
	 *
	 * @return array<string, string>
	 * @throws ApiException When the call fails.
	 */
	public function list_services(): array;
}
