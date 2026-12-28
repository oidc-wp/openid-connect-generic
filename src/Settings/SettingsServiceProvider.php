<?php
/**
 * Settings services.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Settings;

use OpenIdConnectGeneric\Container\Container;
use OpenIdConnectGeneric\Container\ServiceProviderInterface;

/**
 * Gives src/ services the plugin's current settings.
 *
 * @internal
 */
final class SettingsServiceProvider implements ServiceProviderInterface {

	/**
	 * Set up the provider.
	 *
	 * @param \Closure $settings Returns the plugin's current settings object.
	 *
	 * @phpstan-param \Closure(): \OpenID_Connect_Generic_Option_Settings $settings
	 */
	public function __construct( private \Closure $settings ) {
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Container $container The plugin's container.
	 */
	public function register( Container $container ): void {
		$container->set( SettingsReaderInterface::class, fn () => new LegacySettingsReader( $this->settings ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Container $container The plugin's container.
	 */
	public function boot( Container $container ): void {
	}
}
