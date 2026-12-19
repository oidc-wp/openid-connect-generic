<?php
/**
 * Service provider contract.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Container;

/**
 * Keeps each subsystem's wiring in its own folder: one provider per `src/` folder registers that folder's services and hooks.
 *
 * @internal
 */
interface ServiceProviderInterface {

	/**
	 * Add the subsystem's service definitions.
	 *
	 * Runs for every provider before any provider boots, so definitions only: no hooks, and no services built.
	 *
	 * @param Container $container The plugin's container, not yet frozen.
	 */
	public function register( Container $container ): void;

	/**
	 * Add the subsystem's WordPress hooks.
	 *
	 * Runs after every provider has registered, so services from other subsystems can be used.
	 *
	 * @param Container $container The plugin's container.
	 */
	public function boot( Container $container ): void;
}
