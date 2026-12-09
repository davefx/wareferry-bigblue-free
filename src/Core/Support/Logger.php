<?php
/**
 * Plugin logger.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Writes to WooCommerce's log (WooCommerce → Status → Logs) under the plugin's source.
 *
 * Errors are always logged; debug lines only when debug mode is on in the settings. Callers
 * pass context that is already redacted (see Redactor).
 */
final class Logger {

	public const SOURCE = 'wfbigblue';

	/**
	 * Whether debug lines are written.
	 *
	 * @var bool
	 */
	private bool $debug;

	/**
	 * Constructor.
	 *
	 * @param bool $debug Whether debug lines are written.
	 */
	public function __construct( bool $debug ) {
		$this->debug = $debug;
	}

	/**
	 * Whether debug lines are written.
	 */
	public function is_debug(): bool {
		return $this->debug;
	}

	/**
	 * Logs an error.
	 *
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Redacted context.
	 */
	public function error( string $message, array $context = array() ): void {
		$this->write( 'error', $message, $context );
	}

	/**
	 * Logs a notable event, such as a stock correction. Always written.
	 *
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Redacted context.
	 */
	public function info( string $message, array $context = array() ): void {
		$this->write( 'info', $message, $context );
	}

	/**
	 * Logs a debug line, if debug mode is on.
	 *
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Redacted context.
	 */
	public function debug( string $message, array $context = array() ): void {
		if ( $this->debug ) {
			$this->write( 'debug', $message, $context );
		}
	}

	/**
	 * Writes a line.
	 *
	 * @param string               $level   WooCommerce log level.
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Context.
	 */
	private function write( string $level, string $message, array $context ): void {
		if ( ! function_exists( 'wc_get_logger' ) ) {
			return;
		}

		wc_get_logger()->log( $level, $message, array_merge( $context, array( 'source' => self::SOURCE ) ) );
	}
}
