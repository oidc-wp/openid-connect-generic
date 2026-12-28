<?php
/**
 * Logging services.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Logging;

use OpenIdConnectGeneric\Container\Container;
use OpenIdConnectGeneric\Container\ServiceProviderInterface;
use OpenIdConnectGeneric\Settings\SettingsReaderInterface;

/**
 * Gives src/ services the logger and log storage, and keeps the log table's schema current.
 *
 * @internal
 */
final class LoggingServiceProvider implements ServiceProviderInterface {

	/**
	 * {@inheritDoc}
	 *
	 * @param Container $container The plugin's container.
	 */
	public function register( Container $container ): void {
		$container->set( LoggingSettings::class, fn ( Container $c ) => new LoggingSettings( $c->get( SettingsReaderInterface::class ) ) );
		$container->set( LegacyLogMigration::class, fn () => new LegacyLogMigration() );
		$container->set( LogSchema::class, fn ( Container $c ) => new LogSchema( $GLOBALS['wpdb'], $c->get( LegacyLogMigration::class ) ) );
		$container->set( LogRepository::class, fn ( Container $c ) => new LogRepository( $GLOBALS['wpdb'], $c->get( LogSchema::class ) ) );
		$container->set( LoggerInterface::class, fn ( Container $c ) => new Logger( $c->get( LogRepository::class ), $c->get( LoggingSettings::class ), 'error' ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Container $container The plugin's container.
	 */
	public function boot( Container $container ): void {
		// Early on init, before anything logs during the request.
		add_action( 'init', [ $container->get( LogRepository::class ), 'ensureSchema' ], 0 );
	}
}
