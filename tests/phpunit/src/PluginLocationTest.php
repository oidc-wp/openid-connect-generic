<?php
/**
 * Tests for the plugin location.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Tests;

use OpenIdConnectGeneric\PluginLocation;
use WP_UnitTestCase;

/**
 * Plugin location test case.
 */
class PluginLocationTest extends WP_UnitTestCase {

	/**
	 * The main plugin file of the location under test.
	 *
	 * @var string
	 */
	private const PLUGIN_FILE = WP_PLUGIN_DIR . '/example/example.php';

	/**
	 * Paths are built from the plugin file's folder, with or without a leading slash.
	 */
	public function test_path(): void {
		$location = new PluginLocation( self::PLUGIN_FILE );

		$this->assertSame( WP_PLUGIN_DIR . '/example', $location->path() );
		$this->assertSame( WP_PLUGIN_DIR . '/example/templates', $location->path( 'templates' ) );
		$this->assertSame( WP_PLUGIN_DIR . '/example/templates/Login', $location->path( '/templates/Login' ) );
	}

	/**
	 * URLs are WordPress's plugin URLs for the plugin's folder.
	 */
	public function test_url(): void {
		$location = new PluginLocation( self::PLUGIN_FILE );

		$this->assertSame( plugins_url( 'assets/css/example.css', self::PLUGIN_FILE ), $location->url( 'assets/css/example.css' ) );
		$this->assertSame( plugins_url( 'assets/css/example.css', self::PLUGIN_FILE ), $location->url( '/assets/css/example.css' ) );
		$this->assertStringEndsWith( '/example/assets/css/example.css', $location->url( 'assets/css/example.css' ) );
		$this->assertSame( plugins_url( '', self::PLUGIN_FILE ), $location->url() );
	}

	/**
	 * A plugins_url filter added after the location was built still applies, as when a CDN plugin loads after this one.
	 */
	public function test_url_applies_later_filters(): void {
		$location = new PluginLocation( self::PLUGIN_FILE );
		$callback = fn ( $url ) => str_replace( home_url(), 'https://cdn.example.com', $url );

		add_filter( 'plugins_url', $callback );
		$url = $location->url( 'assets/css/example.css' );
		remove_filter( 'plugins_url', $callback );

		$this->assertStringStartsWith( 'https://cdn.example.com/', $url );
	}

	/**
	 * The main plugin file is returned as given.
	 */
	public function test_file(): void {
		$this->assertSame( self::PLUGIN_FILE, ( new PluginLocation( self::PLUGIN_FILE ) )->file() );
	}
}
