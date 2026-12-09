<?php
/**
 * Optional capability: which batches an order was shipped from.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Fulfilment;

use Wareferry\Bigblue\Core\Fulfilment\Dto\ShippedBatch;

defined( 'ABSPATH' ) || exit;

/**
 * Implemented by clients whose fulfiller reports the batch of each shipped line. It is the
 * basis of traceability: "which orders received batch X?".
 */
interface ReportsShippedBatchesInterface {

	/**
	 * Batches an order was shipped from. Empty while the order has not been picked.
	 *
	 * @param string $reference      Merchant order reference.
	 * @param string $warehouse_code Warehouse the order was sent to.
	 * @return ShippedBatch[]
	 * @throws ApiException When the call fails.
	 */
	public function shipped_batches( string $reference, string $warehouse_code ): array;
}
