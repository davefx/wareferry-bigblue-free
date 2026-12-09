<?php
/**
 * Warns when the fulfiller's own pull connector seems to be active too.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Looks for WooCommerce REST API keys whose description names the fulfiller.
 *
 * If the fulfiller is also pulling orders with the store's keys, two systems write the same
 * orders and stock. The plugin cannot know for sure, so it warns and explains, and never
 * revokes keys itself.
 */
final class PullConnectorDetector {

	/**
	 * Descriptions of the REST keys that match any hint.
	 *
	 * @param string[] $descriptions Key descriptions.
	 * @param string[] $hints        Lowercase words naming the fulfiller.
	 * @return string[]
	 */
	public static function matches( array $descriptions, array $hints ): array {
		$found = array();

		foreach ( $descriptions as $description ) {
			foreach ( $hints as $hint ) {
				if ( '' !== $hint && 1 === preg_match( '/\b' . preg_quote( $hint, '/' ) . '\b/i', $description ) ) {
					$found[] = $description;
					break;
				}
			}
		}

		return array_values( array_unique( $found ) );
	}

	/**
	 * Descriptions of the store's REST API keys.
	 *
	 * @return string[]
	 */
	public static function key_descriptions(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WooCommerce has no API to list REST keys; read-only, admin settings screen only.
		$rows = $wpdb->get_col( "SELECT description FROM {$wpdb->prefix}woocommerce_api_keys" );

		return is_array( $rows ) ? array_map( 'strval', $rows ) : array();
	}
}
