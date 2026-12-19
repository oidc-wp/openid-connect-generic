<?php
/**
 * Privacy mode services.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\PrivateSite;

use OpenIdConnectGeneric\Container\Container;
use OpenIdConnectGeneric\Container\ServiceProviderInterface;
use OpenIdConnectGeneric\Settings\SettingsReaderInterface;

/**
 * Gives src/ services privacy mode's settings and enforcement, and keeps the REST API, comments, pingbacks and trackbacks private.
 *
 * The released page and feed callbacks stay hooked on the main class, so they can still be removed there.
 *
 * @internal
 */
final class PrivateSiteServiceProvider implements ServiceProviderInterface {

	/**
	 * {@inheritDoc}
	 *
	 * @param Container $container The plugin's container.
	 */
	public function register( Container $container ): void {
		$container->set( PrivateSiteSettings::class, fn ( Container $c ) => new PrivateSiteSettings( $c->get( SettingsReaderInterface::class ) ) );
		$container->set( PrivacyEnforcer::class, fn ( Container $c ) => new PrivacyEnforcer( $c->get( PrivateSiteSettings::class ) ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Container $container The plugin's container.
	 */
	public function boot( Container $container ): void {
		$enforcer = $container->get( PrivacyEnforcer::class );

		// Early, so the check runs before other callbacks answer the request.
		add_filter( 'rest_pre_dispatch', [ $enforcer, 'restPreDispatch' ], 0, 3 );
		add_filter( 'xmlrpc_methods', [ $enforcer, 'xmlrpcMethods' ], 999 );

		// Late, so comments and pings stay closed whatever other callbacks decided.
		add_filter( 'comments_open', [ $enforcer, 'commentsOpen' ], 1000 );
		add_filter( 'pings_open', [ $enforcer, 'pingsOpen' ], 1000 );
		add_action( 'wp', [ $enforcer, 'redirectTrackbackIfPrivate' ], 0 );
	}
}
