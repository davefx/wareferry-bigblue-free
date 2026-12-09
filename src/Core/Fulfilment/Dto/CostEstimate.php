<?php
/**
 * A fulfiller's cost estimate for an order.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Fulfilment\Dto;

defined( 'ABSPATH' ) || exit;

/**
 * Total with and without tax, currency, and the charges it adds up.
 */
final class CostEstimate {

	/**
	 * Total, tax included.
	 *
	 * @var float
	 */
	private float $total;

	/**
	 * Net amount.
	 *
	 * @var float
	 */
	private float $net;

	/**
	 * Tax.
	 *
	 * @var float
	 */
	private float $tax;

	/**
	 * Currency (ISO 4217).
	 *
	 * @var string
	 */
	private string $currency;

	/**
	 * Charges: name, amount (tax included) and currency.
	 *
	 * @var array<int, array{name: string, amount: float, currency: string}>
	 */
	private array $charges;

	/**
	 * Constructor.
	 *
	 * @param float                                                            $total    Total, tax included.
	 * @param float                                                            $net      Net amount.
	 * @param float                                                            $tax      Tax.
	 * @param string                                                           $currency Currency.
	 * @param array<int, array{name: string, amount: float, currency: string}> $charges  Charges.
	 */
	public function __construct( float $total, float $net, float $tax, string $currency, array $charges = array() ) {
		$this->total    = $total;
		$this->net      = $net;
		$this->tax      = $tax;
		$this->currency = strtoupper( $currency );
		$this->charges  = $charges;
	}

	/**
	 * Total, tax included.
	 */
	public function get_total(): float {
		return $this->total;
	}

	/**
	 * Net amount.
	 */
	public function get_net(): float {
		return $this->net;
	}

	/**
	 * Tax.
	 */
	public function get_tax(): float {
		return $this->tax;
	}

	/**
	 * Currency.
	 */
	public function get_currency(): string {
		return $this->currency;
	}

	/**
	 * Charges.
	 *
	 * @return array<int, array{name: string, amount: float, currency: string}>
	 */
	public function get_charges(): array {
		return $this->charges;
	}

	/**
	 * Array form, as stored on the order.
	 *
	 * @return array{total: float, net: float, tax: float, currency: string, charges: array<int, array{name: string, amount: float, currency: string}>}
	 */
	public function to_array(): array {
		return array(
			'total'    => $this->total,
			'net'      => $this->net,
			'tax'      => $this->tax,
			'currency' => $this->currency,
			'charges'  => $this->charges,
		);
	}
}
