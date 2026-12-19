<?php
/**
 * Tests for the logging service provider.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Tests\Logging;

use OpenID_Connect_Generic;
use OpenID_Connect_Generic_Option_Settings;
use OpenIdConnectGeneric\Container\Container;
use OpenIdConnectGeneric\Logging\LegacyLogMigration;
use OpenIdConnectGeneric\Logging\Logger;
use OpenIdConnectGeneric\Logging\LoggerInterface;
use OpenIdConnectGeneric\Logging\LoggingServiceProvider;
use OpenIdConnectGeneric\Logging\LoggingSettings;
use OpenIdConnectGeneric\Logging\LogQuery;
use OpenIdConnectGeneric\Logging\LogRepository;
use OpenIdConnectGeneric\Logging\LogSchema;
use OpenIdConnectGeneric\Settings\LegacySettingsReader;
use OpenIdConnectGeneric\Settings\SettingsReaderInterface;
use WP_UnitTestCase;

/**
 * Logging service provider test case.
 */
class LoggingServiceProviderTest extends WP_UnitTestCase {

	/**
	 * The provider registers a logger that reads the settings when it logs, and checks the schema early on init.
	 */
	public function test_registers_services_and_schema_check(): void {
		$settings = new OpenID_Connect_Generic_Option_Settings( [] );
		$settings->enable_logging = 0;
		$settings->log_limit = 5;
		$container = new Container();
		$container->set( SettingsReaderInterface::class, fn () => new LegacySettingsReader( fn () => $settings ) );
		$provider = new LoggingServiceProvider();
		$provider->register( $container );
		$provider->boot( $container );

		$repository = $container->get( LogRepository::class );
		$repository->clear();
		$logger = $container->get( LoggerInterface::class );
		$this->assertInstanceOf( Logger::class, $logger );
		$this->assertSame( 5, $container->get( LoggingSettings::class )->limit() );

		$this->assertFalse( $logger->log( 'off' ) );
		$settings->enable_logging = 1;
		$this->assertTrue( $logger->log( 'on' ), 'A setting changed after the logger was built takes effect.' );
		$this->assertSame( 'error', $repository->find( new LogQuery() )[0]->type, 'The plugin\'s logger defaults to the error type.' );

		$this->assertSame( 0, has_action( 'init', [ $repository, 'ensureSchema' ] ) );
	}

	/**
	 * The plugin's container has the logging services.
	 */
	public function test_plugin_container_has_services(): void {
		$container = OpenID_Connect_Generic::container();

		$this->assertInstanceOf( LoggerInterface::class, $container->get( LoggerInterface::class ) );
		$this->assertInstanceOf( LogRepository::class, $container->get( LogRepository::class ) );
		$this->assertInstanceOf( LogSchema::class, $container->get( LogSchema::class ) );
		$this->assertInstanceOf( LegacyLogMigration::class, $container->get( LegacyLogMigration::class ) );
	}
}
