<?php
/**
 * Optional prefix for the references sent to the fulfiller.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Order;

defined( 'ABSPATH' ) || exit;

/**
 * Fulfillers reject a reference they have seen before, cancelled orders included. Stores that
 * share one fulfiller account, or a store that starts numbering again, need a prefix to keep
 * their order numbers apart.
 */
final class ReferencePrefix {

	/**
	 * Settings key.
	 */
	public const SETTING = 'reference_prefix';

	/**
	 * Longest prefix: leaves room for the order number and a resend suffix in every fulfiller.
	 */
	public const MAX_LENGTH = 12;

	/**
	 * Keeps only ASCII letters, digits, hyphens and underscores, which every fulfiller accepts.
	 *
	 * @param string $prefix Prefix as entered.
	 */
	public static function sanitize( string $prefix ): string {
		return substr( (string) preg_replace( '/[^A-Za-z0-9_-]/', '', $prefix ), 0, self::MAX_LENGTH );
	}

	/**
	 * The reference base for an order number.
	 *
	 * @param string $prefix       Prefix from the settings.
	 * @param string $order_number Order number.
	 */
	public static function apply( string $prefix, string $order_number ): string {
		return self::sanitize( $prefix ) . $order_number;
	}
}
