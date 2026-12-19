<?php
/**
 * Plugin bootstrap.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric;

use OpenIdConnectGeneric\Container\Container;
use OpenIdConnectGeneric\Container\ServiceProviderInterface;

/**
 * The plugin's entry point: starts each subsystem through its service provider, with every service registered before any subsystem adds hooks.
 *
 * @internal
 */
final class Plugin {

	/**
	 * The plugin's services.
	 *
	 * @var Container
	 */
	private Container $container;

	/**
	 * Whether the providers have run.
	 *
	 * @var bool
	 */
	private bool $booted = false;

	/**
	 * Set up the plugin with its service providers.
	 *
	 * @param string                     $pluginFile Absolute path of the main plugin file.
	 * @param ServiceProviderInterface[] $providers  One provider per subsystem, run in this order.
	 */
	public function __construct( private string $pluginFile, private array $providers ) {
		$this->container = new Container();
	}

	/**
	 * Start the plugin; runs once, at plugin load.
	 *
	 * @throws \LogicException When the plugin has already booted.
	 */
	public function boot(): void {
		if ( $this->booted ) {
			throw new \LogicException( 'The plugin has already booted.' );
		}
		$this->booted = true;

		// Registered first so every provider can locate the plugin's files.
		$this->container->set( PluginLocation::class, fn () => new PluginLocation( $this->pluginFile ) );

		foreach ( $this->providers as $provider ) {
			$provider->register( $this->container );
		}

		foreach ( $this->providers as $provider ) {
			$provider->boot( $this->container );
		}

		$this->container->freeze();
	}

	/**
	 * The container the providers registered their services in.
	 */
	public function container(): Container {
		return $this->container;
	}
}
