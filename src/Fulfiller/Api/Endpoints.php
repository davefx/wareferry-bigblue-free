<?php
/**
 * Bigblue Store API host, service path, methods and limits.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Fulfiller\Api;

defined( 'ABSPATH' ) || exit;

/**
 * Every literal from Bigblue's Store API v1 that the client depends on (docs/BIGBLUE-API-SPEC.md).
 * Pinned by EndpointsTest, so a rename shows up as a failing test.
 *
 * Every operation is a POST to HOST . SERVICE . {Method}, reads included.
 */
final class Endpoints {

	public const HOST = 'https://api.bigblue.co';

	/**
	 * Service path, version included (`bigblue.storeapi.v1`).
	 */
	public const SERVICE = '/bigblue.storeapi.v1.PublicAPI/';

	public const CREATE_ORDER     = 'CreateOrder';
	public const GET_ORDER        = 'GetOrder';
	public const CANCEL_ORDER     = 'CancelOrder';
	public const LIST_TRACKINGS   = 'ListTrackings';
	public const LIST_INVENTORIES = 'ListInventories';
	public const LIST_PRODUCTS    = 'ListProducts';
	public const GET_PRODUCT      = 'GetProduct';
	public const CREATE_PRODUCT   = 'CreateProduct';

	/**
	 * Products per ListProducts page (the documented default; there is no maximum).
	 */
	public const PRODUCTS_PAGE_SIZE = 500;

	/**
	 * Rows per ListInventories page (the documented maximum).
	 */
	public const INVENTORIES_PAGE_SIZE = 1000;

	/**
	 * Product ID: tenant code, six-character family, four-character variant.
	 */
	public const PATTERN_PRODUCT = '/^[A-Za-z0-9]{4}-[A-Za-z0-9]{6}-[A-Za-z0-9]{4}$/';

	/**
	 * What an order line accepts: a product or a bundle ID.
	 */
	public const PATTERN_LINE_ITEM = '/^[A-Za-z0-9]{4}(BU)?-[A-Za-z0-9]{6}-[A-Za-z0-9]{4}$/';

	/**
	 * Warehouse ID, e.g. FR-CDG-001.
	 */
	public const PATTERN_WAREHOUSE = '/^[A-Za-z]{2}-[A-Za-z]{3}-[0-9]{3}$/';

	/**
	 * HS code for tariff_number: 6 to 16 digits and dots.
	 */
	public const PATTERN_TARIFF = '/^[0-9.]{6,16}$/';

	/**
	 * Length of an order ID.
	 */
	public const ORDER_ID_LENGTH = 12;

	/**
	 * Length of the account's tenant code.
	 */
	public const TENANT_LENGTH = 4;

	/**
	 * Longest address line, name, company, city or state.
	 */
	public const MAX_ADDRESS_LINE = 38;

	public const MAX_POSTAL = 12;
	public const MAX_PHONE  = 32;
	public const MAX_EMAIL  = 128;

	/**
	 * Address lines a shipping address has (line1 to line4).
	 */
	public const ADDRESS_LINES = 4;

	public const MAX_PRODUCT_NAME = 128;
	public const MAX_SKU          = 40;
}
