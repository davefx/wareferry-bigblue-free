<?php
/**
 * Address DTO.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Fulfilment\Dto;

defined( 'ABSPATH' ) || exit;

/**
 * A postal address with contact details, in the plugin's own shape.
 *
 * This is not any fulfiller's address format: each client maps it to what its API expects.
 * Country is an ISO 3166-1 alpha-2 code, as WooCommerce stores it.
 */
final class Address {

	/**
	 * Contact name.
	 *
	 * @var string
	 */
	private string $name;

	/**
	 * Company name.
	 *
	 * @var string
	 */
	private string $company;

	/**
	 * Phone number.
	 *
	 * @var string
	 */
	private string $phone;

	/**
	 * Email address.
	 *
	 * @var string
	 */
	private string $email;

	/**
	 * First address line.
	 *
	 * @var string
	 */
	private string $address_1;

	/**
	 * Second address line.
	 *
	 * @var string
	 */
	private string $address_2;

	/**
	 * City.
	 *
	 * @var string
	 */
	private string $city;

	/**
	 * State, province or region code.
	 *
	 * @var string
	 */
	private string $state;

	/**
	 * Postcode.
	 *
	 * @var string
	 */
	private string $postcode;

	/**
	 * ISO 3166-1 alpha-2 country code.
	 *
	 * @var string
	 */
	private string $country;

	/**
	 * Constructor.
	 *
	 * @param array<string, string> $fields Keys as in WooCommerce addresses: name, company, phone,
	 *                                      email, address_1, address_2, city, state, postcode, country.
	 */
	public function __construct( array $fields ) {
		$this->name      = (string) ( $fields['name'] ?? '' );
		$this->company   = (string) ( $fields['company'] ?? '' );
		$this->phone     = (string) ( $fields['phone'] ?? '' );
		$this->email     = (string) ( $fields['email'] ?? '' );
		$this->address_1 = (string) ( $fields['address_1'] ?? '' );
		$this->address_2 = (string) ( $fields['address_2'] ?? '' );
		$this->city      = (string) ( $fields['city'] ?? '' );
		$this->state     = (string) ( $fields['state'] ?? '' );
		$this->postcode  = (string) ( $fields['postcode'] ?? '' );
		$this->country   = strtoupper( (string) ( $fields['country'] ?? '' ) );
	}

	/**
	 * Contact name.
	 */
	public function get_name(): string {
		return $this->name;
	}

	/**
	 * Company name.
	 */
	public function get_company(): string {
		return $this->company;
	}

	/**
	 * Phone number.
	 */
	public function get_phone(): string {
		return $this->phone;
	}

	/**
	 * Email address.
	 */
	public function get_email(): string {
		return $this->email;
	}

	/**
	 * First address line.
	 */
	public function get_address_1(): string {
		return $this->address_1;
	}

	/**
	 * Second address line.
	 */
	public function get_address_2(): string {
		return $this->address_2;
	}

	/**
	 * City.
	 */
	public function get_city(): string {
		return $this->city;
	}

	/**
	 * State, province or region code.
	 */
	public function get_state(): string {
		return $this->state;
	}

	/**
	 * Postcode.
	 */
	public function get_postcode(): string {
		return $this->postcode;
	}

	/**
	 * ISO 3166-1 alpha-2 country code.
	 */
	public function get_country(): string {
		return $this->country;
	}

	/**
	 * The address as an array, with the same keys the constructor takes.
	 *
	 * @return array<string, string>
	 */
	public function to_array(): array {
		return array(
			'name'      => $this->name,
			'company'   => $this->company,
			'phone'     => $this->phone,
			'email'     => $this->email,
			'address_1' => $this->address_1,
			'address_2' => $this->address_2,
			'city'      => $this->city,
			'state'     => $this->state,
			'postcode'  => $this->postcode,
			'country'   => $this->country,
		);
	}
}
