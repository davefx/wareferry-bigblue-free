<?php
/**
 * Settings and secrets storage.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Settings;

use Wareferry\Bigblue\Core\Support\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the plugin's settings, keeping secrets apart.
 *
 * Settings live in Options::SETTINGS (autoloaded: admin screens read them). Secrets live in
 * Options::SECRETS, never autoloaded, so they are not loaded on every page view and are less
 * likely to leak through a dump of autoloaded options. A secret submitted empty keeps its
 * stored value, because the settings screen never shows secrets back.
 */
final class SettingsStore {

	/**
	 * All settings, secrets excluded.
	 *
	 * @return array<string, string>
	 */
	public function settings(): array {
		return self::strings( get_option( Options::SETTINGS, array() ) );
	}

	/**
	 * All secrets.
	 *
	 * @return array<string, string>
	 */
	public function secrets(): array {
		return self::strings( get_option( Options::SECRETS, array() ) );
	}

	/**
	 * One setting.
	 *
	 * @param string $key     Key.
	 * @param string $fallback Value when unset.
	 */
	public function get( string $key, string $fallback = '' ): string {
		$settings = $this->settings();

		return $settings[ $key ] ?? $fallback;
	}

	/**
	 * Settings and secrets together, for building a client.
	 *
	 * @return array<string, string>
	 */
	public function all(): array {
		return array_merge( $this->settings(), $this->secrets() );
	}

	/**
	 * Splits submitted values into settings and secrets and stores both.
	 *
	 * @param array<string, mixed> $values      Sanitised values from the settings form.
	 * @param string[]             $secret_keys Keys that are secrets.
	 * @return array<string, string> The settings that were stored (without secrets).
	 */
	public function save( array $values, array $secret_keys ): array {
		$values   = self::strings( $values );
		$secrets  = $this->secrets();
		$settings = array();

		foreach ( $values as $key => $value ) {
			if ( in_array( $key, $secret_keys, true ) ) {
				if ( '' !== trim( $value ) ) {
					$secrets[ $key ] = trim( $value );
				}
				continue;
			}

			$settings[ $key ] = $value;
		}

		update_option( Options::SETTINGS, $settings, true );
		update_option( Options::SECRETS, $secrets, false );

		return $settings;
	}

	/**
	 * Removes one secret.
	 *
	 * @param string $key Secret key.
	 */
	public function forget_secret( string $key ): void {
		$secrets = $this->secrets();
		unset( $secrets[ $key ] );
		update_option( Options::SECRETS, $secrets, false );
	}

	/**
	 * An option value as an array of strings.
	 *
	 * @param mixed $value Stored value.
	 * @return array<string, string>
	 */
	private static function strings( $value ): array {
		$clean = array();

		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				if ( is_scalar( $item ) ) {
					$clean[ (string) $key ] = (string) $item;
				}
			}
		}

		return $clean;
	}
}
