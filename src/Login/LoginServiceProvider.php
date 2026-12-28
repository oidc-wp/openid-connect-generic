<?php
/**
 * Login services.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Login;

use OpenIdConnectGeneric\Container\Container;
use OpenIdConnectGeneric\Container\ServiceProviderInterface;
use OpenIdConnectGeneric\Settings\SettingsReaderInterface;

/**
 * Gives src/ services the login button's settings.
 *
 * @internal
 */
final class LoginServiceProvider implements ServiceProviderInterface {

	/**
	 * {@inheritDoc}
	 *
	 * @param Container $container The plugin's container.
	 */
	public function register( Container $container ): void {
		$container->set( LoginButtonSettings::class, fn ( Container $c ) => new LoginButtonSettings( $c->get( SettingsReaderInterface::class ) ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Container $container The plugin's container.
	 */
	public function boot( Container $container ): void {
	}
}
