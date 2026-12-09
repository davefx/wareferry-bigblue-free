<?php
/**
 * Optional capability: product fields only one fulfiller asks for.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Fulfiller;

defined( 'ABSPATH' ) || exit;

/**
 * A fulfiller that needs product data WooCommerce does not hold, beyond the family's shared
 * customs fields (HS code, origin, shelf life, Chinese name), declares it here. Pro shows the
 * fields on the product screen (Shipping tab), saves them, and passes their values to the
 * client as the registration's extras, keyed like the fields.
 */
interface ProductFieldsInterface {

	/**
	 * Fields by key. Type 'decimal' keeps a non-negative number or nothing; 'text' keeps
	 * trimmed text, cut to max_length characters when set.
	 *
	 * @return array<string, array{label: string, description: string, type: string, max_length?: int}>
	 */
	public function product_fields(): array;
}
