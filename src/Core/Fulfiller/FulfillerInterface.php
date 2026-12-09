<?php
/**
 * The seam between the shared core and one fulfiller.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Fulfiller;

use Wareferry\Bigblue\Core\Fulfilment\FulfilmentClientInterface;
use Wareferry\Bigblue\Core\Support\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Everything the core needs to know about the fulfiller this plugin is built for.
 *
 * Each sibling plugin (one per logistics fulfiller) has exactly one implementation, in its own
 * src/Fulfiller/. The core never names a fulfiller; it only talks to this interface and to the
 * contracts in Core\Fulfilment.
 */
interface FulfillerInterface {

	/**
	 * Short machine id of the fulfiller, e.g. "northwind". Lowercase letters and digits.
	 */
	public function id(): string;

	/**
	 * Fulfiller brand name, e.g. "Northwind Fulfilment". Not translated.
	 */
	public function name(): string;

	/**
	 * Name of this plugin, e.g. "Wareferry for Northwind Fulfilment". Not translated.
	 */
	public function plugin_name(): string;

	/**
	 * Maximum length of the order reference the fulfiller accepts (e.g. 50).
	 */
	public function reference_max_length(): int;

	/**
	 * Settings fields for the fulfiller's credentials and account, in the WooCommerce settings
	 * API format (key => field definition). The core adds its own fields (warehouse, service,
	 * debug) after these.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function settings_fields(): array;

	/**
	 * Keys among settings_fields() that are secrets: stored apart, never autoloaded, never shown.
	 *
	 * @return string[]
	 */
	public function secret_fields(): array;

	/**
	 * Builds the client that talks to the fulfiller's real API.
	 *
	 * @param array<string, string> $settings Stored settings and secrets, by field key.
	 * @param Logger                $logger   Logger for API traffic (wrap the HTTP client with it).
	 */
	public function create_client( array $settings, Logger $logger ): FulfilmentClientInterface;

	/**
	 * Lowercase words that identify this fulfiller's own WooCommerce connector in the
	 * description of a WooCommerce REST API key. They are used to warn that a pull connector is
	 * also active. Return an empty array to skip the check.
	 *
	 * @return string[]
	 */
	public function pull_connector_hints(): array;

	/**
	 * Where order data goes, for the privacy policy text, translated: e.g. "Northwind's
	 * European API servers". Completes the sentence "…is sent to {this}."
	 */
	public function privacy_destination(): string;
}
