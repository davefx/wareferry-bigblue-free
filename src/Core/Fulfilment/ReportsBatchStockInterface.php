<?php
/**
 * Optional capability: stock per batch, with expiry dates.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Fulfilment;

use Wareferry\Bigblue\Core\Fulfilment\Dto\StockBatch;

defined( 'ABSPATH' ) || exit;

/**
 * Implemented by clients whose fulfiller reports stock per batch. It is the basis of stock
 * sync and of expiry-date management.
 */
interface ReportsBatchStockInterface {

	/**
	 * Stock per batch in a warehouse. Batches with no stock left are not returned.
	 *
	 * @param string   $warehouse_code Warehouse code.
	 * @param string[] $skus           Merchant SKUs to look up; empty for every SKU.
	 * @return StockBatch[]
	 * @throws ApiException When the call fails.
	 */
	public function list_stock_batches( string $warehouse_code, array $skus = array() ): array;
}
