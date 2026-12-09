<?php
/**
 * Runtime dependency checks.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Compat;

defined( 'ABSPATH' ) || exit;

/**
 * Checks that the environment can run the plugin.
 *
 * WordPress 6.5+ already refuses to activate the plugin without WooCommerce thanks to the
 * `Requires Plugins` header, but WooCommerce can still be deactivated later, or be too old,
 * so the plugin checks again on every load and stays dormant when something is missing.
 */
final class Dependencies {

	/**
	 * Plugin name, for the messages.
	 *
	 * @var string
	 */
	private string $plugin_name;

	/**
	 * Minimum PHP version.
	 *
	 * @var string
	 */
	private string $min_php;

	/**
	 * Minimum WooCommerce version.
	 *
	 * @var string
	 */
	private string $min_wc;

	/**
	 * Returns the active WooCommerce version, or null when WooCommerce is not loaded.
	 *
	 * @var callable(): ?string
	 */
	private $wc_version_resolver;

	/**
	 * Constructor.
	 *
	 * @param string                     $plugin_name         Plugin name, for the messages.
	 * @param string                     $min_php             Minimum PHP version.
	 * @param string                     $min_wc              Minimum WooCommerce version.
	 * @param (callable(): ?string)|null $wc_version_resolver Detects the WooCommerce version (tests pass their own).
	 */
	public function __construct( string $plugin_name, string $min_php, string $min_wc, ?callable $wc_version_resolver = null ) {
		$this->plugin_name         = $plugin_name;
		$this->min_php             = $min_php;
		$this->min_wc              = $min_wc;
		$this->wc_version_resolver = $wc_version_resolver ?? array( self::class, 'detect_woocommerce_version' );
	}

	/**
	 * Unmet dependencies, untranslated, so they can be checked before `init`.
	 *
	 * Keys are php, woocommerce_missing and woocommerce_old; values hold the versions involved.
	 *
	 * @return array<string, array{required: string, current: string}>
	 */
	public function failures(): array {
		$failures = array();

		if ( version_compare( PHP_VERSION, $this->min_php, '<' ) ) {
			$failures['php'] = array(
				'required' => $this->min_php,
				'current'  => PHP_VERSION,
			);
		}

		$wc_version = ( $this->wc_version_resolver )();

		if ( null === $wc_version ) {
			$failures['woocommerce_missing'] = array(
				'required' => $this->min_wc,
				'current'  => '',
			);
		} elseif ( version_compare( $wc_version, $this->min_wc, '<' ) ) {
			$failures['woocommerce_old'] = array(
				'required' => $this->min_wc,
				'current'  => $wc_version,
			);
		}

		return $failures;
	}

	/**
	 * Whether every dependency is met. Safe to call before `init` (translates nothing).
	 */
	public function are_met(): bool {
		return array() === $this->failures();
	}

	/**
	 * Human-readable problems; empty when all is well. Translates, so call it on `init` or later.
	 *
	 * @return string[]
	 */
	public function problems(): array {
		$problems = array();

		foreach ( $this->failures() as $key => $versions ) {
			switch ( $key ) {
				case 'php':
					$problems[] = sprintf(
						/* translators: 1: plugin name, 2: required PHP version, 3: current PHP version. */
						__( '%1$s needs PHP %2$s or newer. This site runs PHP %3$s.', 'wareferry-for-bigblue' ),
						$this->plugin_name,
						$versions['required'],
						$versions['current']
					);
					break;
				case 'woocommerce_missing':
					$problems[] = sprintf(
						/* translators: %s: plugin name. */
						__( '%s needs WooCommerce. Please install and activate WooCommerce.', 'wareferry-for-bigblue' ),
						$this->plugin_name
					);
					break;
				default:
					$problems[] = sprintf(
						/* translators: 1: plugin name, 2: required WooCommerce version, 3: installed WooCommerce version. */
						__( '%1$s needs WooCommerce %2$s or newer. This site runs WooCommerce %3$s.', 'wareferry-for-bigblue' ),
						$this->plugin_name,
						$versions['required'],
						$versions['current']
					);
			}
		}

		return $problems;
	}

	/**
	 * Active WooCommerce version, or null when WooCommerce is not loaded.
	 */
	public static function detect_woocommerce_version(): ?string {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return null;
		}

		return defined( 'WC_VERSION' ) ? (string) constant( 'WC_VERSION' ) : '0';
	}
}
