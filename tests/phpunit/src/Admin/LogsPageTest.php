<?php
/**
 * Tests for the logs page.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Tests\Admin;

use OpenID_Connect_Generic;
use OpenIdConnectGeneric\Admin\LogsPage;
use OpenIdConnectGeneric\Admin\PageNav;
use OpenIdConnectGeneric\Logging\LogEntry;
use OpenIdConnectGeneric\Logging\LoggingSettings;
use OpenIdConnectGeneric\Logging\LogQuery;
use OpenIdConnectGeneric\Logging\LogRepository;
use OpenIdConnectGeneric\PluginLocation;
use OpenIdConnectGeneric\Settings\ArraySettingsReader;
use OpenIdConnectGeneric\View\Renderer;
use WP_UnitTestCase;
use WPDieException;

/**
 * Logs page test case.
 */
class LogsPageTest extends WP_UnitTestCase {

	/**
	 * The plugin's log storage.
	 *
	 * @var LogRepository
	 */
	private LogRepository $repository;

	/**
	 * Start each test with one log entry and no request arguments.
	 */
	public function set_up(): void {
		parent::set_up();
		$this->repository = OpenID_Connect_Generic::container()->get( LogRepository::class );
		$this->repository->clear();
		$this->repository->insert( new LogEntry( 'error', 1700000000, 0, '/', 'kept entry' ) );
		$_GET = [];
	}

	/**
	 * Clear the request and admin globals a test set.
	 */
	public function tear_down(): void {
		$_GET = [];
		unset( $GLOBALS['plugin_page'], $GLOBALS['title'] );
		parent::tear_down();
	}

	/**
	 * A logs page over the plugin's services, with logging on or off.
	 *
	 * @param bool $enabled Whether logging is on.
	 */
	private function page( bool $enabled = true ): LogsPage {
		$container = OpenID_Connect_Generic::container();

		return new LogsPage(
			$this->repository,
			new LoggingSettings( new ArraySettingsReader( [ 'enable_logging' => $enabled ? 1 : 0 ] ) ),
			$container->get( Renderer::class ),
			$container->get( PageNav::class ),
			$container->get( PluginLocation::class ),
			'1.0.0'
		);
	}

	/**
	 * Log in as a new user with the given role.
	 *
	 * @param string $role The role.
	 */
	private function logInAs( string $role ): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => $role ] ) );
	}

	/**
	 * The page's printed output.
	 *
	 * @param LogsPage $page The page.
	 */
	private function display( LogsPage $page ): string {
		ob_start();
		$page->display();

		return (string) ob_get_clean();
	}

	/**
	 * An administrator's clear request with a valid nonce clears the log and returns to the page with a notice.
	 */
	public function test_clear_with_nonce(): void {
		$this->logInAs( 'administrator' );

		$redirect = $this->page()->handleClear(
			[
				'openid_connect_generic_action' => 'clear-logs',
				'_wpnonce'                      => wp_create_nonce( LogsPage::CLEAR_ACTION ),
			]
		);

		$this->assertSame( LogsPage::url( [ LogsPage::CLEARED_ARG => '1' ] ), $redirect );
		$this->assertSame( 0, $this->repository->count( new LogQuery() ) );
	}

	/**
	 * A clear request without a valid nonce ends the request and clears nothing.
	 *
	 * @testWith [""]
	 *           ["not-a-nonce"]
	 *
	 * @param string $nonce The nonce sent.
	 */
	public function test_clear_needs_nonce( string $nonce ): void {
		$this->logInAs( 'administrator' );

		try {
			$this->page()->handleClear(
				[
					'openid_connect_generic_action' => 'clear-logs',
					'_wpnonce'                      => $nonce,
				]
			);
			$this->fail( 'The request should end.' );
		} catch ( WPDieException $e ) {
			$this->assertSame( 1, $this->repository->count( new LogQuery() ) );
		}
	}

	/**
	 * A user who can't manage options can't clear the log, even with a nonce of their own.
	 */
	public function test_clear_needs_capability(): void {
		$this->logInAs( 'editor' );

		$redirect = $this->page()->handleClear(
			[
				'openid_connect_generic_action' => 'clear-logs',
				'_wpnonce'                      => wp_create_nonce( LogsPage::CLEAR_ACTION ),
			]
		);

		$this->assertNull( $redirect );
		$this->assertSame( 1, $this->repository->count( new LogQuery() ) );
	}

	/**
	 * Other posted forms are left alone.
	 */
	public function test_other_requests_are_not_clear_requests(): void {
		$this->logInAs( 'administrator' );

		$this->assertNull( $this->page()->handleClear( [] ) );
		$this->assertNull( $this->page()->handleClear( [ 'openid_connect_generic_action' => 'other' ] ) );
		$this->assertSame( 1, $this->repository->count( new LogQuery() ) );
	}

	/**
	 * The page shows nothing to users who can't manage options.
	 */
	public function test_display_needs_capability(): void {
		$this->logInAs( 'editor' );

		$this->assertSame( '', $this->display( $this->page() ) );
	}

	/**
	 * The page lists the entries, with the navigation, search, filters and clear form.
	 */
	public function test_display_lists_entries(): void {
		$this->logInAs( 'administrator' );
		set_current_screen( 'settings_page_' . LogsPage::SLUG );

		$output = $this->display( $this->page() );

		$this->assertStringContainsString( 'kept entry', $output );
		$this->assertStringContainsString( '<nav class="openid-connect-generic--admin-nav"', $output );
		$this->assertStringContainsString( 'name="s"', $output );
		$this->assertStringContainsString( 'name="log_type"', $output );
		$this->assertStringContainsString( '<input type="hidden" name="page" value="' . LogsPage::SLUG . '">', $output );
		$this->assertStringContainsString( 'name="openid_connect_generic_action" value="clear-logs"', $output );
		$this->assertStringContainsString( 'data-openid-connect-generic-confirm="Delete every log entry? This can&#039;t be undone."', $output );
		$this->assertMatchesRegularExpression( '#name="_wpnonce" value="' . wp_create_nonce( LogsPage::CLEAR_ACTION ) . '"#', $output );
		$this->assertStringNotContainsString( 'Logging is turned off', $output );
		$this->assertStringNotContainsString( 'Logs cleared.', $output );
	}

	/**
	 * The summary gives logging's state, the limit, how full the log is and the span of its entries.
	 */
	public function test_summary(): void {
		update_option( 'timezone_string', 'UTC' );
		$this->repository->insert( new LogEntry( 'error', 1700003600, 0, '/', 'newer entry' ) );
		$page = new LogsPage(
			$this->repository,
			new LoggingSettings(
				new ArraySettingsReader(
					[
						'enable_logging' => 1,
						'log_limit'      => 8,
					]
				)
			),
			OpenID_Connect_Generic::container()->get( Renderer::class ),
			OpenID_Connect_Generic::container()->get( PageNav::class ),
			OpenID_Connect_Generic::container()->get( PluginLocation::class ),
			'1.0.0'
		);

		$this->assertSame(
			[
				'Logging'         => 'On',
				'Verbose Logging' => 'Off',
				'Log Limit'       => '8',
				'Entries Stored' => '2 of 8 (25%)',
				'Oldest Entry'   => '2023-11-14 22:13',
				'Newest Entry'   => '2023-11-14 23:13',
			],
			array_column( $page->summary(), 'value', 'label' )
		);
	}

	/**
	 * With an empty log and logging off, the summary says so without dates.
	 */
	public function test_summary_empty_log(): void {
		$this->repository->clear();

		$this->assertSame(
			[
				'Logging'         => 'Off',
				'Verbose Logging' => 'Off',
				'Log Limit'       => '10,000',
				'Entries Stored' => '0 of 10,000 (0%)',
				'Oldest Entry'   => '—',
				'Newest Entry'   => '—',
			],
			array_column( $this->page( false )->summary(), 'value', 'label' )
		);
	}

	/**
	 * The page shows the summary above the table, with a link to the logging settings.
	 */
	public function test_display_shows_summary(): void {
		$this->logInAs( 'administrator' );
		set_current_screen( 'settings_page_' . LogsPage::SLUG );

		$output = $this->display( $this->page() );

		$this->assertMatchesRegularExpression( '#<dt>Entries Stored</dt>\s*<dd>1 of 10,000 \(0%\)</dd>#', $output );
		$this->assertStringContainsString( '<h1>OpenID Connect Client - Logs</h1>', $output );
		$this->assertLessThan( strpos( $output, '<table' ), strpos( $output, 'openid-connect-generic--logs-summary' ) );
	}

	/**
	 * With logging off, the page says so and still lists the entries.
	 */
	public function test_display_notes_logging_is_off(): void {
		$this->logInAs( 'administrator' );
		set_current_screen( 'settings_page_' . LogsPage::SLUG );

		$output = $this->display( $this->page( false ) );

		$this->assertStringContainsString( 'Logging is turned off', $output );
		$this->assertStringContainsString( esc_url( PageNav::settingsUrl() . '#logs' ), $output );
		$this->assertStringContainsString( 'kept entry', $output );
	}

	/**
	 * After clearing, the page says the log was cleared.
	 */
	public function test_display_confirms_clear(): void {
		$this->logInAs( 'administrator' );
		set_current_screen( 'settings_page_' . LogsPage::SLUG );
		$_GET[ LogsPage::CLEARED_ARG ] = '1';

		$this->assertStringContainsString( 'Logs cleared.', $this->display( $this->page() ) );
	}

	/**
	 * The page is registered for administrators without a menu item of its own.
	 */
	public function test_page_has_no_menu_item(): void {
		global $submenu, $_registered_pages;
		$this->logInAs( 'administrator' );

		$this->page()->adminMenu();

		$this->assertArrayHasKey( get_plugin_page_hookname( LogsPage::SLUG, 'options-general.php' ), $_registered_pages );
		$this->assertNotContains( LogsPage::SLUG, wp_list_pluck( $submenu['options-general.php'] ?? [], 2 ) );
	}

	/**
	 * On the logs page, the menu highlights the settings page; other pages keep what WordPress picked.
	 */
	public function test_menu_highlight(): void {
		$page = $this->page();

		$GLOBALS['plugin_page'] = 'other';
		$this->assertSame( 'tools.php', $page->parentFile( 'tools.php' ) );
		$this->assertNull( $page->submenuFile( null ) );

		$GLOBALS['plugin_page'] = LogsPage::SLUG;
		$this->assertSame( 'options-general.php', $page->parentFile( null ) );
		$this->assertSame( 'openid-connect-generic-settings', $page->submenuFile( null ) );
	}

	/**
	 * Loading the page sets its title and per page option and enqueues its stylesheet.
	 */
	public function test_load_prepares_screen(): void {
		$this->logInAs( 'administrator' );
		set_current_screen( 'settings_page_' . LogsPage::SLUG );

		$this->page()->load();

		$this->assertSame( 'OpenID Connect Client - Logs', $GLOBALS['title'] );
		$this->assertSame( LogsPage::PER_PAGE_OPTION, get_current_screen()->get_option( 'per_page', 'option' ) );
		$this->assertTrue( wp_style_is( 'daggerhart-openid-connect-generic-admin-logs', 'enqueued' ) );
		$this->assertTrue( wp_script_is( 'daggerhart-openid-connect-generic-admin-logs', 'enqueued' ) );
		$this->assertFileExists( dirname( __DIR__, 4 ) . '/assets/js/admin-logs.js' );
		$this->assertTrue( wp_style_is( 'daggerhart-openid-connect-generic-admin-nav', 'enqueued' ) );
		$this->assertFileExists( dirname( __DIR__, 4 ) . '/assets/css/admin-logs.css' );
	}

	/**
	 * The per page option is saved within its limits, and other options are left alone.
	 */
	public function test_save_screen_option(): void {
		$page = $this->page();

		$this->assertSame( 50, $page->saveScreenOption( false, LogsPage::PER_PAGE_OPTION, '50' ) );
		$this->assertSame( 1, $page->saveScreenOption( false, LogsPage::PER_PAGE_OPTION, '0' ) );
		$this->assertSame( 999, $page->saveScreenOption( false, LogsPage::PER_PAGE_OPTION, '5000' ) );
		$this->assertFalse( $page->saveScreenOption( false, 'other_per_page', '50' ) );
	}

	/**
	 * Without a choice in Screen Options, the table shows 50 entries a page.
	 */
	public function test_display_shows_50_per_page_by_default(): void {
		$this->logInAs( 'administrator' );
		set_current_screen( 'settings_page_' . LogsPage::SLUG );
		for ( $i = 1; $i <= 50; $i++ ) {
			$this->repository->insert( new LogEntry( 'error', 1700000000, 0, '/', "entry {$i}" ) );
		}

		$output = $this->display( $this->page() );

		$this->assertMatchesRegularExpression( '#Data:</span> entry 50\s*</div>#', $output );
		$this->assertMatchesRegularExpression( '#Data:</span> entry 1\s*</div>#', $output );
		$this->assertStringNotContainsString( 'kept entry', $output, 'The 51st entry is on page 2.' );
	}

	/**
	 * The table shows as many entries as the user chose.
	 */
	public function test_display_uses_per_page_option(): void {
		$this->logInAs( 'administrator' );
		set_current_screen( 'settings_page_' . LogsPage::SLUG );
		$this->repository->insert( new LogEntry( 'error', 1700000000, 0, '/', 'newest entry' ) );
		update_user_option( get_current_user_id(), LogsPage::PER_PAGE_OPTION, 1 );

		$output = $this->display( $this->page() );

		$this->assertStringContainsString( 'newest entry', $output );
		$this->assertStringNotContainsString( 'kept entry', $output );
	}

	/**
	 * Filter and search addresses lose the table's nonce fields and keep everything else; tidy addresses stay.
	 */
	public function test_tidy_address(): void {
		$page = $this->page();
		$uri = '/wp-admin/options-general.php?page=openid-connect-generic-logs&_wpnonce=abc&_wp_http_referer=%2Fwp-admin%2F&log_type=error&s=x';

		$this->assertSame( '/wp-admin/options-general.php?page=openid-connect-generic-logs&log_type=error&s=x', $page->tidyAddress( [ '_wp_http_referer' => '/wp-admin/' ], $uri ) );
		$this->assertNull( $page->tidyAddress( [ 'log_type' => 'error' ], '/wp-admin/options-general.php?page=openid-connect-generic-logs&log_type=error' ) );
	}

	/**
	 * The cleared notice's argument is dropped from addresses like core's own notice arguments.
	 */
	public function test_cleared_arg_is_removable(): void {
		$this->assertSame( [ 'updated', LogsPage::CLEARED_ARG ], $this->page()->removableQueryArgs( [ 'updated' ] ) );
	}
}
