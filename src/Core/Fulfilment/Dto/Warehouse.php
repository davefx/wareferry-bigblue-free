<?php
/**
 * Warehouse DTO.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Fulfilment\Dto;

defined( 'ABSPATH' ) || exit;

/**
 * A fulfiller warehouse the merchant has a contract with.
 */
final class Warehouse {

	/**
	 * Warehouse code.
	 *
	 * @var string
	 */
	private string $code;

	/**
	 * Warehouse name.
	 *
	 * @var string
	 */
	private string $name;

	/**
	 * ISO 3166-1 alpha-2 country code.
	 *
	 * @var string
	 */
	private string $country;

	/**
	 * Constructor.
	 *
	 * @param string $code    Warehouse code.
	 * @param string $name    Warehouse name.
	 * @param string $country Country code.
	 */
	public function __construct( string $code, string $name, string $country ) {
		$this->code    = $code;
		$this->name    = $name;
		$this->country = strtoupper( $country );
	}

	/**
	 * Warehouse code.
	 */
	public function get_code(): string {
		return $this->code;
	}

	/**
	 * Warehouse name.
	 */
	public function get_name(): string {
		return $this->name;
	}

	/**
	 * Country code.
	 */
	public function get_country(): string {
		return $this->country;
	}
}
