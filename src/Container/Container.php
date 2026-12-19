<?php
/**
 * Service container.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Container;

/**
 * Builds the plugin's services from explicit definitions, so wiring stays visible in each service provider.
 *
 * Definitions are registered while the plugin boots; the container is then frozen so no code can replace a service later in the request.
 *
 * @internal
 */
final class Container {

	/**
	 * Definitions of shared services, by id.
	 *
	 * @var array<string, callable(Container): mixed>
	 */
	private array $shared = [];

	/**
	 * Definitions of services built anew on every request for them, by id.
	 *
	 * @var array<string, callable(Container): mixed>
	 */
	private array $factories = [];

	/**
	 * Shared services already built, by id.
	 *
	 * @var array<string, mixed>
	 */
	private array $instances = [];

	/**
	 * Ids whose definitions are running, in call order, to stop a dependency cycle before it exhausts the stack.
	 *
	 * @var array<string, true>
	 */
	private array $building = [];

	/**
	 * Whether definitions can still be added.
	 *
	 * @var bool
	 */
	private bool $frozen = false;

	/**
	 * Register a service that is built once, on first use, and shared after that.
	 *
	 * @param string                     $id         The interface name, or the class name when the service has no interface.
	 * @param callable(Container): mixed $definition Builds the service; receives this container to get dependencies.
	 *
	 * @throws \LogicException When the container is frozen.
	 */
	public function set( string $id, callable $definition ): void {
		$this->assertCanRegister( $id );
		unset( $this->factories[ $id ], $this->instances[ $id ] );
		$this->shared[ $id ] = $definition;
	}

	/**
	 * Register a service that is built anew every time it is requested.
	 *
	 * @param string                     $id         The interface name, or the class name when the service has no interface.
	 * @param callable(Container): mixed $definition Builds the service; receives this container to get dependencies.
	 *
	 * @throws \LogicException When the container is frozen.
	 */
	public function factory( string $id, callable $definition ): void {
		$this->assertCanRegister( $id );
		unset( $this->shared[ $id ], $this->instances[ $id ] );
		$this->factories[ $id ] = $definition;
	}

	/**
	 * Get a service, building it if needed.
	 *
	 * A service that needs itself, directly or through other services, throws a \LogicException.
	 *
	 * @param string $id The service id.
	 *
	 * @return mixed
	 *
	 * @throws NotFoundException When no service is registered under the id.
	 */
	public function get( string $id ): mixed {
		if ( array_key_exists( $id, $this->instances ) ) {
			return $this->instances[ $id ];
		}

		if ( isset( $this->factories[ $id ] ) ) {
			return $this->build( $id, $this->factories[ $id ] );
		}

		if ( isset( $this->shared[ $id ] ) ) {
			$this->instances[ $id ] = $this->build( $id, $this->shared[ $id ] );
			return $this->instances[ $id ];
		}

		throw new NotFoundException( sprintf( 'No service is registered as "%s".', esc_html( $id ) ) );
	}

	/**
	 * Whether a service is registered under the id.
	 *
	 * @param string $id The service id.
	 */
	public function has( string $id ): bool {
		return isset( $this->shared[ $id ] ) || isset( $this->factories[ $id ] );
	}

	/**
	 * Stop accepting definitions, once every service provider has registered its services.
	 */
	public function freeze(): void {
		$this->frozen = true;
	}

	/**
	 * Whether definitions can no longer be added.
	 */
	public function isFrozen(): bool {
		return $this->frozen;
	}

	/**
	 * Run a definition, refusing a service that needs itself, directly or through other services.
	 *
	 * @param string                     $id         The service id.
	 * @param callable(Container): mixed $definition The service's definition.
	 *
	 * @return mixed
	 *
	 * @throws \LogicException When the service is already being built.
	 */
	private function build( string $id, callable $definition ): mixed {
		if ( isset( $this->building[ $id ] ) ) {
			$chain = implode( ' needs ', [ ...array_keys( $this->building ), $id ] );
			throw new \LogicException( sprintf( 'Circular dependency: %s.', esc_html( $chain ) ) );
		}

		$this->building[ $id ] = true;
		try {
			return $definition( $this );
		} finally {
			unset( $this->building[ $id ] );
		}
	}

	/**
	 * Refuse a definition once the container is frozen, or while it is being built.
	 *
	 * @param string $id The service id being registered.
	 *
	 * @throws \LogicException When the container is frozen or the service is being built.
	 */
	private function assertCanRegister( string $id ): void {
		if ( $this->frozen ) {
			throw new \LogicException( sprintf( 'The container is frozen; "%s" can not be registered.', esc_html( $id ) ) );
		}
		if ( isset( $this->building[ $id ] ) ) {
			throw new \LogicException( sprintf( '"%s" can not be registered while it is being built.', esc_html( $id ) ) );
		}
	}
}
