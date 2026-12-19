<?php
/**
 * Tests for the admin screen service provider.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Tests\Admin;

use OpenID_Connect_Generic_Option_Settings;
use OpenIdConnectGeneric\Admin\AdminServiceProvider;
use OpenIdConnectGeneric\Admin\LogsPage;
use OpenIdConnectGeneric\Admin\PageNav;
use OpenIdConnectGeneric\Container\Container;
use OpenIdConnectGeneric\Logging\LoggingServiceProvider;
use OpenIdConnectGeneric\PluginLocation;
use OpenIdConnectGeneric\Settings\LegacySettingsReader;
use OpenIdConnectGeneric\Settings\SettingsReaderInterface;
use OpenIdConnectGeneric\View\ViewServiceProvider;
use WP_UnitTestCase;

/**
 * Admin screen service provider test case.
 */
class AdminServiceProviderTest extends WP_UnitTestCase {

	/**
	 * A container with the services the admin screens use, and the admin provider.
	 *
	 * @return array{0: Container, 1: AdminServiceProvider}
	 */
	private function setUpProvider(): array {
		$container = new Container();
		$container->set( PluginLocation::class, fn () => new PluginLocation( dirname( __DIR__, 4 ) . '/openid-connect-generic.php' ) );
		$container->set( SettingsReaderInterface::class, fn () => new LegacySettingsReader( fn () => new OpenID_Connect_Generic_Option_Settings( [] ) ) );
		( new ViewServiceProvider() )->register( $container );
		( new LoggingServiceProvider() )->register( $container );
		$provider = new AdminServiceProvider( '1.0.0' );
		$provider->register( $container );

		return [ $container, $provider ];
	}

	/**
	 * In admin, the logs page is hooked into the menu, the menu highlight, the notice arguments and screen options.
	 */
	public function test_boot_hooks_logs_page_in_admin(): void {
		set_current_screen( 'dashboard' );
		[ $container, $provider ] = $this->setUpProvider();

		$provider->boot( $container );

		$page = $container->get( LogsPage::class );
		$this->assertSame( 10, has_action( 'admin_menu', [ $page, 'adminMenu' ] ) );
		$this->assertSame( 10, has_filter( 'parent_file', [ $page, 'parentFile' ] ) );
		$this->assertSame( 10, has_filter( 'submenu_file', [ $page, 'submenuFile' ] ) );
		$this->assertSame( 10, has_filter( 'removable_query_args', [ $page, 'removableQueryArgs' ] ) );
		$this->assertSame( 10, has_filter( 'set_screen_option_' . LogsPage::PER_PAGE_OPTION, [ $page, 'saveScreenOption' ] ) );
		$this->assertInstanceOf( PageNav::class, $container->get( PageNav::class ) );
	}

	/**
	 * Outside admin, nothing is hooked.
	 */
	public function test_boot_skips_front_end(): void {
		set_current_screen( 'front' );
		[ $container, $provider ] = $this->setUpProvider();

		$provider->boot( $container );

		$this->assertFalse( has_action( 'admin_menu', [ $container->get( LogsPage::class ), 'adminMenu' ] ) );
	}
}
