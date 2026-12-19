<?php
/**
 * View services.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\View;

use OpenIdConnectGeneric\Container\Container;
use OpenIdConnectGeneric\Container\ServiceProviderInterface;

/**
 * Gives src/ services the renderer for the plugin's templates.
 *
 * @internal
 */
final class ViewServiceProvider implements ServiceProviderInterface {

	/**
	 * {@inheritDoc}
	 *
	 * @param Container $container The plugin's container.
	 */
	public function register( Container $container ): void {
		$container->set( Renderer::class, fn () => new Renderer( dirname( __DIR__, 2 ) . '/templates' ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Container $container The plugin's container.
	 */
	public function boot( Container $container ): void {
	}
}
