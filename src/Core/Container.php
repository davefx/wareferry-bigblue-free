<?php
/**
 * Minimal service container.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core;

use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are plain text; every place that shows one escapes it there.

/**
 * Lazily builds and shares services by id.
 *
 * Deliberately tiny: factories are closures that receive the container, every service is
 * shared (built once), and there is no autowiring. The Pro add-on can replace a service
 * with set() before anything asks for it.
 */
final class Container {

	/**
	 * Service factories keyed by id.
	 *
	 * @var array<string, callable(Container): mixed>
	 */
	private array $factories = array();

	/**
	 * Services already built, keyed by id.
	 *
	 * @var array<string, mixed>
	 */
	private array $instances = array();

	/**
	 * Registers (or replaces) a service factory.
	 *
	 * Replacing a service that has already been built discards the built instance.
	 *
	 * @param string                     $id      Service id.
	 * @param callable(Container): mixed $factory Builds the service.
	 */
	public function set( string $id, callable $factory ): void {
		$this->factories[ $id ] = $factory;
		unset( $this->instances[ $id ] );
	}

	/**
	 * Whether a service is registered.
	 *
	 * @param string $id Service id.
	 */
	public function has( string $id ): bool {
		return isset( $this->factories[ $id ] );
	}

	/**
	 * Returns a service, building it on first use.
	 *
	 * @param string $id Service id.
	 * @return mixed
	 * @throws InvalidArgumentException When the service is not registered.
	 */
	public function get( string $id ) {
		if ( array_key_exists( $id, $this->instances ) ) {
			return $this->instances[ $id ];
		}

		if ( ! isset( $this->factories[ $id ] ) ) {
			throw new InvalidArgumentException( sprintf( 'Unknown service "%s".', $id ) );
		}

		$this->instances[ $id ] = ( $this->factories[ $id ] )( $this );

		return $this->instances[ $id ];
	}
}
