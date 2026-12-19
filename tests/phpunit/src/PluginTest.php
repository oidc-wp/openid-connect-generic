<?php
/**
 * Tests for the src/ plugin bootstrap.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Tests;

use OpenID_Connect_Generic;
use OpenID_Connect_Generic_Option_Logger;
use OpenID_Connect_Generic_Option_Settings;
use OpenIdConnectGeneric\Container\Container;
use OpenIdConnectGeneric\Container\ServiceProviderInterface;
use OpenIdConnectGeneric\Plugin;
use OpenIdConnectGeneric\PluginLocation;
use WP_UnitTestCase;

/**
 * Plugin bootstrap test case.
 */
class PluginTest extends WP_UnitTestCase {

	/**
	 * A main plugin file for plugins built in these tests.
	 *
	 * @var string
	 */
	private const PLUGIN_FILE = '/var/www/plugins/example/example.php';

	/**
	 * Build a provider that records its calls in a shared log.
	 *
	 * @param string       $name The provider's name in the log.
	 * @param array<mixed> $log  The shared log.
	 */
	private function recordingProvider( string $name, array &$log ): ServiceProviderInterface {
		return new class( $name, $log ) implements ServiceProviderInterface {

			/**
			 * @param string       $name The provider's name in the log.
			 * @param array<mixed> $log  The shared log.
			 */
			public function __construct( private string $name, private array &$log ) {
			}

			public function register( Container $container ): void {
				$this->log[] = [ 'register', $this->name, $container->isFrozen() ];
				$container->set( $this->name, fn () => $this->name );
			}

			public function boot( Container $container ): void {
				$this->log[] = [ 'boot', $this->name, $container->isFrozen() ];
			}
		};
	}

	/**
	 * Every provider registers before any provider boots, in the given order, and the container is frozen only after that.
	 */
	public function test_boot_registers_all_then_boots_all_then_freezes(): void {
		$log = [];
		$plugin = new Plugin( self::PLUGIN_FILE, [ $this->recordingProvider( 'a', $log ), $this->recordingProvider( 'b', $log ) ] );

		$plugin->boot();

		$this->assertSame(
			[
				[ 'register', 'a', false ],
				[ 'register', 'b', false ],
				[ 'boot', 'a', false ],
				[ 'boot', 'b', false ],
			],
			$log
		);
		$this->assertTrue( $plugin->container()->isFrozen() );
		$this->assertSame( 'b', $plugin->container()->get( 'b' ) );
	}

	/**
	 * The plugin's location is registered before any provider registers, and points at the plugin file given.
	 */
	public function test_location_is_registered_before_providers(): void {
		$seen = null;
		$provider = new class( $seen ) implements ServiceProviderInterface {

			/**
			 * @param bool|null $seen Whether the location was registered when register() ran.
			 */
			public function __construct( private ?bool &$seen ) {
			}

			public function register( Container $container ): void {
				$this->seen = $container->has( PluginLocation::class );
			}

			public function boot( Container $container ): void {
			}
		};
		$plugin = new Plugin( self::PLUGIN_FILE, [ $provider ] );

		$plugin->boot();

		$this->assertTrue( $seen );
		$this->assertSame( self::PLUGIN_FILE, $plugin->container()->get( PluginLocation::class )->file() );
	}

	/**
	 * The running plugin's location is the main plugin file, and its templates are found there.
	 */
	public function test_main_class_location_is_the_plugin_file(): void {
		$location = OpenID_Connect_Generic::container()->get( PluginLocation::class );

		$this->assertSame( 'openid-connect-generic.php', basename( $location->file() ) );
		$this->assertFileExists( $location->path( 'templates/Login/login-button.php' ) );
	}

	/**
	 * Providers don't run until the plugin boots.
	 */
	public function test_providers_wait_for_boot(): void {
		$log = [];
		$plugin = new Plugin( self::PLUGIN_FILE, [ $this->recordingProvider( 'a', $log ) ] );

		$this->assertSame( [], $log );
		$this->assertFalse( $plugin->container()->isFrozen() );
	}

	/**
	 * A plugin without providers still boots to a frozen container.
	 */
	public function test_boot_without_providers(): void {
		$plugin = new Plugin( self::PLUGIN_FILE, [] );

		$plugin->boot();

		$this->assertTrue( $plugin->container()->isFrozen() );
	}

	/**
	 * Booting twice would add every hook twice, so it is refused.
	 */
	public function test_boot_twice_throws(): void {
		$plugin = new Plugin( self::PLUGIN_FILE, [] );
		$plugin->boot();

		$this->expectException( \LogicException::class );

		$plugin->boot();
	}

	/**
	 * The main class starts the plugin at load, so shims find a frozen container.
	 */
	public function test_main_class_exposes_booted_container(): void {
		$this->assertTrue( OpenID_Connect_Generic::container()->isFrozen() );
	}

	/**
	 * Tests that construct their own main class instance keep the same container.
	 */
	public function test_container_survives_a_new_main_class_instance(): void {
		$container = OpenID_Connect_Generic::container();
		$instance = new \ReflectionProperty( OpenID_Connect_Generic::class, '_instance' );
		$instance->setAccessible( true );
		$original = $instance->getValue();

		try {
			new OpenID_Connect_Generic(
				new OpenID_Connect_Generic_Option_Settings( [] ),
				new OpenID_Connect_Generic_Option_Logger( null, null, null, true )
			);

			$this->assertSame( $container, OpenID_Connect_Generic::container() );
		} finally {
			$instance->setValue( null, $original );
		}
	}

	/**
	 * Shims fail loudly when the plugin never started, rather than getting no services.
	 */
	public function test_container_throws_when_plugin_not_started(): void {
		$plugin = new \ReflectionProperty( OpenID_Connect_Generic::class, 'plugin' );
		$plugin->setAccessible( true );
		$original = $plugin->getValue();
		$plugin->setValue( null, null );

		try {
			$this->expectException( \LogicException::class );
			OpenID_Connect_Generic::container();
		} finally {
			$plugin->setValue( null, $original );
		}
	}
}
