<?php
/**
 * Tests for the privacy mode service provider.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Tests\PrivateSite;

use OpenID_Connect_Generic;
use OpenID_Connect_Generic_Option_Settings;
use OpenIdConnectGeneric\Container\Container;
use OpenIdConnectGeneric\PrivateSite\PrivacyEnforcer;
use OpenIdConnectGeneric\PrivateSite\PrivateSiteServiceProvider;
use OpenIdConnectGeneric\PrivateSite\PrivateSiteSettings;
use OpenIdConnectGeneric\Settings\LegacySettingsReader;
use OpenIdConnectGeneric\Settings\SettingsReaderInterface;
use WP_UnitTestCase;

/**
 * Privacy mode service provider test case.
 */
class PrivateSiteServiceProviderTest extends WP_UnitTestCase {

	/**
	 * The provider registers the settings and the enforcer over the container's settings reader.
	 */
	public function test_registers_services(): void {
		$object = new OpenID_Connect_Generic_Option_Settings( [ 'enforce_privacy' => 1 ] );
		$container = new Container();
		$container->set( SettingsReaderInterface::class, fn () => new LegacySettingsReader( fn () => $object ) );
		$provider = new PrivateSiteServiceProvider();

		$provider->register( $container );
		$provider->boot( $container );

		$this->assertTrue( $container->get( PrivateSiteSettings::class )->isEnabled() );

		wp_set_current_user( 0 );
		$this->assertSame( 'Private site', $container->get( PrivacyEnforcer::class )->feedContent( 'Secret' ) );
	}

	/**
	 * The provider adds no hooks: the released privacy callbacks stay on the main class.
	 */
	public function test_boot_adds_no_privacy_hooks(): void {
		$before = $this->countPrivacyCallbacks();
		$container = new Container();
		$provider = new PrivateSiteServiceProvider();
		$provider->register( $container );
		$provider->boot( $container );

		$this->assertSame( $before, $this->countPrivacyCallbacks() );
	}

	/**
	 * Count the callbacks on the hooks privacy mode uses.
	 *
	 * @return array<string, int>
	 */
	private function countPrivacyCallbacks(): array {
		$counts = [];
		foreach ( [ 'template_redirect', 'the_content_feed', 'the_excerpt_rss', 'comment_text_rss' ] as $hook ) {
			$callbacks = isset( $GLOBALS['wp_filter'][ $hook ] ) ? $GLOBALS['wp_filter'][ $hook ]->callbacks : [];
			$counts[ $hook ] = array_sum( array_map( 'count', $callbacks ) );
		}
		return $counts;
	}

	/**
	 * The plugin's container has the privacy services.
	 */
	public function test_plugin_container_has_services(): void {
		$container = OpenID_Connect_Generic::container();

		$this->assertInstanceOf( PrivateSiteSettings::class, $container->get( PrivateSiteSettings::class ) );
		$this->assertInstanceOf( PrivacyEnforcer::class, $container->get( PrivacyEnforcer::class ) );
	}
}
