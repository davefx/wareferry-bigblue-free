<?php
/**
 * Masks secrets and personal data before anything is logged.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Redacts sensitive values in URLs, JSON bodies and arrays.
 *
 * A key is sensitive when its name looks like a credential (token, secret, signature, password,
 * key) or like personal data (name, phone, email, address, street, postcode, tax id). Short
 * words are anchored, so "sign" matches the key "sign" but not "consigneeInformation". Matching
 * by key name rather than by fulfiller field list keeps this fulfiller-agnostic. It errs on the
 * side of masking too much, which is the right failure for a log.
 */
final class Redactor {

	private const SENSITIVE = '/(token|secret|password|passwd|api[_-]?key|app[_-]?key|authorization|signature|^sign$|name|company|phone|mobile|^tel|email|^mail|address|street|house|zip|postcode|postal|^vat|vat$|tax|ioss|eori|id_?card|id_?number)/i';

	/**
	 * Keys that match the pattern but are not sensitive.
	 */
	private const ALLOWED = array( 'warehouseName', 'goodsName', 'cargoOwnerName', 'levelName', 'shelfLifeStateName', 'eventName', 'fulfiller_name', 'filename' );

	/**
	 * Whether a key holds a sensitive value.
	 *
	 * @param string $key Array key or query parameter name.
	 */
	public static function is_sensitive( string $key ): bool {
		return ! in_array( $key, self::ALLOWED, true ) && 1 === preg_match( self::SENSITIVE, $key );
	}

	/**
	 * Masks a value: keeps its length class and at most its last two characters.
	 *
	 * @param mixed $value Value to mask.
	 * @return mixed
	 */
	public static function mask_value( $value ) {
		if ( is_array( $value ) ) {
			return self::array( $value, true );
		}

		if ( ! is_scalar( $value ) || '' === (string) $value ) {
			return $value;
		}

		$text = (string) $value;

		return strlen( $text ) <= 6 ? '***' : '***' . substr( $text, -2 );
	}

	/**
	 * Redacts an array recursively.
	 *
	 * @param array<mixed> $data      Data.
	 * @param bool         $mask_all  Mask every scalar (used inside a sensitive key).
	 * @return array<mixed>
	 */
	public static function array( array $data, bool $mask_all = false ): array {
		$out = array();

		foreach ( $data as $key => $value ) {
			$sensitive = $mask_all || ( is_string( $key ) && self::is_sensitive( $key ) );

			if ( is_array( $value ) ) {
				$out[ $key ] = self::array( $value, $sensitive );
			} else {
				$out[ $key ] = $sensitive ? self::mask_value( $value ) : $value;
			}
		}

		return $out;
	}

	/**
	 * Redacts the query string of a URL.
	 *
	 * @param string $url URL.
	 */
	public static function url( string $url ): string {
		$parts = explode( '?', $url, 2 );

		if ( 2 !== count( $parts ) ) {
			return $url;
		}

		parse_str( $parts[1], $query );

		return $parts[0] . '?' . http_build_query( self::array( $query ) );
	}

	/**
	 * Redacts a body: JSON is parsed and redacted, anything else is reduced to its length.
	 *
	 * @param string $body Body.
	 */
	public static function body( string $body ): string {
		if ( '' === $body ) {
			return '';
		}

		$decoded = json_decode( $body, true );

		if ( is_array( $decoded ) ) {
			return (string) wp_json_encode( self::array( $decoded ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		}

		return sprintf( '[%d bytes, not JSON]', strlen( $body ) );
	}
}
