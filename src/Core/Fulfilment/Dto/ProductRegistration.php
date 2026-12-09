<?php
/**
 * A product as sent to a fulfiller for registration.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Fulfilment\Dto;

defined( 'ABSPATH' ) || exit;

/**
 * Generic product data in fixed units (kg, cm), plus fulfiller-specific extras.
 */
final class ProductRegistration {

	/**
	 * Fields.
	 *
	 * @var array{sku: string, name: string, weight_kg: float, length_cm: float, width_cm: float, height_cm: float, barcodes: string[], url: string, origin_country: string, hs_code: string, declared_value: float|null, currency: string, images: string[], shelf_life_days: int, extra: array<string, mixed>}
	 */
	private array $data;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $data Fields: sku, name, weight_kg, length_cm, width_cm, height_cm, barcodes,
	 *                                   url, origin_country, hs_code, declared_value, currency, images,
	 *                                   shelf_life_days (0 = no expiry management), extra.
	 */
	public function __construct( array $data ) {
		$this->data = array(
			'sku'             => (string) ( $data['sku'] ?? '' ),
			'name'            => (string) ( $data['name'] ?? '' ),
			'weight_kg'       => (float) ( $data['weight_kg'] ?? 0 ),
			'length_cm'       => (float) ( $data['length_cm'] ?? 0 ),
			'width_cm'        => (float) ( $data['width_cm'] ?? 0 ),
			'height_cm'       => (float) ( $data['height_cm'] ?? 0 ),
			'barcodes'        => array_values( array_filter( array_map( 'strval', (array) ( $data['barcodes'] ?? array() ) ) ) ),
			'url'             => (string) ( $data['url'] ?? '' ),
			'origin_country'  => strtoupper( (string) ( $data['origin_country'] ?? '' ) ),
			'hs_code'         => (string) ( $data['hs_code'] ?? '' ),
			'declared_value'  => isset( $data['declared_value'] ) && is_numeric( $data['declared_value'] ) ? (float) $data['declared_value'] : null,
			'currency'        => strtoupper( (string) ( $data['currency'] ?? '' ) ),
			'images'          => array_values( array_filter( array_map( 'strval', (array) ( $data['images'] ?? array() ) ) ) ),
			'shelf_life_days' => max( 0, (int) ( $data['shelf_life_days'] ?? 0 ) ),
			'extra'           => is_array( $data['extra'] ?? null ) ? $data['extra'] : array(),
		);
	}

	/**
	 * Every field.
	 *
	 * @return array{sku: string, name: string, weight_kg: float, length_cm: float, width_cm: float, height_cm: float, barcodes: string[], url: string, origin_country: string, hs_code: string, declared_value: float|null, currency: string, images: string[], shelf_life_days: int, extra: array<string, mixed>}
	 */
	public function to_array(): array {
		return $this->data;
	}

	/**
	 * Fields missing for any fulfiller: SKU, name, a positive weight and dimensions.
	 *
	 * @return string[]
	 */
	public function missing(): array {
		$missing = array();

		foreach ( array( 'sku', 'name' ) as $key ) {
			if ( '' === trim( $this->data[ $key ] ) ) {
				$missing[] = $key;
			}
		}

		foreach ( array( 'weight_kg', 'length_cm', 'width_cm', 'height_cm' ) as $key ) {
			if ( $this->data[ $key ] <= 0 ) {
				$missing[] = $key;
			}
		}

		return $missing;
	}
}
