<?php
/**
 * Optional capability: listing the merchant's warehouses.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Fulfilment;

use Wareferry\Bigblue\Core\Fulfilment\Dto\Warehouse;

defined( 'ABSPATH' ) || exit;

/**
 * Implemented by clients whose fulfiller exposes the warehouses a merchant can ship from.
 * Without it, the settings screen asks for the warehouse code as text.
 */
interface ListsWarehousesInterface {

	/**
	 * Warehouses the merchant has a contract with.
	 *
	 * @return Warehouse[]
	 * @throws ApiException When the call fails.
	 */
	public function list_warehouses(): array;
}
