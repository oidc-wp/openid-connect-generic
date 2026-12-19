<?php
/**
 * Tests for the settings service provider.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Tests\Settings;

use OpenID_Connect_Generic;
use OpenID_Connect_Generic_Option_Logger;
use OpenID_Connect_Generic_Option_Settings;
use OpenIdConnectGeneric\Container\Container;
use OpenIdConnectGeneric\Settings\SettingsReaderInterface;
use OpenIdConnectGeneric\Settings\SettingsServiceProvider;
use WP_UnitTestCase;

/**
 * Settings service provider test case.
 */
class SettingsServiceProviderTest extends WP_UnitTestCase {

	/**
	 * The provider registers a reader over the settings object its closure returns.
	 */
	public function test_registers_reader_over_given_settings(): void {
		$settings = new OpenID_Connect_Generic_Option_Settings( [ 'example_text' => 'value' ] );
		$container = new Container();
		$provider = new SettingsServiceProvider( fn () => $settings );

		$provider->register( $container );
		$provider->boot( $container );

		$reader = $container->get( SettingsReaderInterface::class );
		$this->assertInstanceOf( SettingsReaderInterface::class, $reader );
		$this->assertSame( 'value', $reader->get( 'example_text' ) );
	}

	/**
	 * The plugin's container reads the running instance's settings, including a replacement the settings filter returned in init().
	 */
	public function test_plugin_reader_returns_what_the_settings_filter_returned(): void {
		$replacement = new OpenID_Connect_Generic_Option_Settings( [ 'example_text' => 'filtered' ] );
		$callback = fn () => $replacement;
		$instance = new \ReflectionProperty( OpenID_Connect_Generic::class, '_instance' );
		$instance->setAccessible( true );
		$original = $instance->getValue();
		add_filter( 'openid-connect-generic-settings', $callback );

		try {
			$plugin = new OpenID_Connect_Generic(
				new OpenID_Connect_Generic_Option_Settings( [ 'example_text' => 'original' ] ),
				new OpenID_Connect_Generic_Option_Logger( null, null, null, true )
			);
			$reader = OpenID_Connect_Generic::container()->get( SettingsReaderInterface::class );

			$this->assertSame( 'original', $reader->get( 'example_text' ) );

			$plugin->init();

			$this->assertSame( 'filtered', $reader->get( 'example_text' ) );
		} finally {
			remove_filter( 'openid-connect-generic-settings', $callback );
			$instance->setValue( null, $original );
		}
	}
}
