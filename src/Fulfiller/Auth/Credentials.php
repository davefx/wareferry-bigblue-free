<?php
/**
 * Bigblue credentials.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Fulfiller\Auth;

defined( 'ABSPATH' ) || exit;

/**
 * The API key of an integration the merchant created in the Bigblue app and, optionally, the
 * account's four-character tenant code. Bigblue has a single, production environment.
 */
final class Credentials {

	/**
	 * API key.
	 *
	 * @var string
	 */
	private string $api_key;

	/**
	 * Tenant code, upper case, or '' to detect it from the catalogue.
	 *
	 * @var string
	 */
	private string $tenant;

	/**
	 * Constructor.
	 *
	 * @param string $api_key API key.
	 * @param string $tenant  Tenant code, or ''. Anything that is not four letters or digits is ignored.
	 */
	public function __construct( string $api_key, string $tenant = '' ) {
		$tenant        = strtoupper( trim( $tenant ) );
		$this->api_key = trim( $api_key );
		$this->tenant  = 1 === preg_match( '/^[A-Z0-9]{4}$/', $tenant ) ? $tenant : '';
	}

	/**
	 * API key.
	 */
	public function get_api_key(): string {
		return $this->api_key;
	}

	/**
	 * Tenant code, or ''.
	 */
	public function get_tenant(): string {
		return $this->tenant;
	}

	/**
	 * Whether an API key is set.
	 */
	public function is_complete(): bool {
		return '' !== $this->api_key;
	}
}
