<?php
/**
 * Class OpenID_Connect_Generic_Test
 *
 * @package   OpenID_Connect_Generic
 */

/**
 * Plugin initialization functionality class test case.
 */
class OpenID_Connect_Generic_Test extends WP_UnitTestCase {

	/**
	 * @var OpenID_Connect_Generic $oidc_plugin
	 */
	private $oidc_plugin = null;

	/**
	 * @var OpenID_Connect_Generic_Option_Settings $oidc_plugin_settings
	 */
	private $oidc_plugin_settings = null;

	/**
	 * @var int
	 */
	private $state_time_limit_default = 9999;

	/**
	 * Test case setup method.
	 *
	 * @return void
	 */
	public function setUp(): void {

		parent::setUp();
		$this->oidc_plugin = OpenID_Connect_Generic::instance();
		$this->oidc_plugin_settings = new OpenID_Connect_Generic_Option_Settings(
			// Default settings values.
			array(
				'state_time_limit' => $this->state_time_limit_default,
			)
		);

	}

	/**
	 * Test case cleanup method.
	 *
	 * @return void
	 */
	public function tearDown(): void {

		unset( $this->oidc_plugin );
		parent::tearDown();

	}

	/**
	 * Test plugin has an OpenID_Connect_Generic $_instance property.
	 *
	 * @group PluginTests
	 */
	public function test_plugin_has_instance_propery() {

		$this->assertObjectHasProperty( '_instance', $this->oidc_plugin, 'OpenID_Connect_Generic has a $_instance property.' );

	}

	/**
	 * Test plugin has an OpenID_Connect_Generic_Option_Settings $settings property.
	 *
	 * @group PluginTests
	 */
	public function test_plugin_has_settings_propery() {

		$this->assertObjectHasProperty( 'settings', $this->oidc_plugin, 'OpenID_Connect_Generic has a $settings property.' );

	}

	/**
	 * Test plugin has an OpenID_Connect_Generic_Option_Logger $logger property.
	 *
	 * @group PluginTests
	 */
	public function test_plugin_has_logger_propery() {

		$this->assertObjectHasProperty( 'logger', $this->oidc_plugin, 'OpenID_Connect_Generic has a $logger property.' );

	}

	/**
	 * Test plugin has an OpenID_Connect_Generic_Client $client property.
	 *
	 * @group PluginTests
	 */
	public function test_plugin_has_client_propery() {

		$this->assertObjectHasProperty( 'client', $this->oidc_plugin, 'OpenID_Connect_Generic has a $client property.' );

	}

	/**
	 * Test plugin has an OpenID_Connect_Generic_Client_Wrapper $client_wrapper property.
	 *
	 * @group PluginTests
	 */
	public function test_plugin_has_client_wrapper_propery() {

		$this->assertObjectHasProperty( 'settings', $this->oidc_plugin, 'OpenID_Connect_Generic has a $settings property.' );
		$this->assertInstanceOf( 'OpenID_Connect_Generic_Client_Wrapper', $this->oidc_plugin->client_wrapper, 'Plugin $client_wrapper property is an OpenID_Connect_Generic_Client_Wrapper instance.' );

	}

	/**
	 * Test plugin get_redirect_uri() method.
	 *
	 * @group PluginTests
	 */
	public function test_plugin_redirect_uri() {

		$this->assertInstanceOf( 'OpenID_Connect_Generic', $this->oidc_plugin, 'Instance is of type OpenID_Connect_Generic.' );

	}

	/**
	 * Test the redirect URI with and without the alternate redirect URI setting.
	 *
	 * @group PluginTests
	 */
	public function test_plugin_redirect_uri_follows_home_url() {
		// WordPress in a subdirectory, as on Bedrock installs.
		update_option( 'siteurl', home_url( '/wp' ) );

		$settings = new OpenID_Connect_Generic_Option_Settings();

		$settings->alternate_redirect_uri = 0;
		$this->assertSame( admin_url( 'admin-ajax.php?action=openid-connect-authorize' ), $this->oidc_plugin->get_redirect_uri( $settings ) );

		// The alternate route is a rewrite rule, which WordPress matches relative to the home URL.
		$settings->alternate_redirect_uri = 1;
		$this->assertSame( home_url( '/openid-connect-authorize' ), $this->oidc_plugin->get_redirect_uri( $settings ) );
		$this->assertStringNotContainsString( '/wp/', $this->oidc_plugin->get_redirect_uri( $settings ) );
	}

	/**
	 * Upgrading a subdirectory install that uses the alternate redirect URI records the old URI.
	 *
	 * @group PluginTests
	 */
	public function test_upgrade_records_changed_redirect_uri() {
		update_option( 'siteurl', home_url( '/wp' ) );

		$this->run_upgrade( array( 'alternate_redirect_uri' => 1 ), '3.11.4' );
		$this->assertSame( home_url( '/wp/openid-connect-authorize' ), get_option( OpenID_Connect_Generic::NOTICE_REDIRECT_URI_OPTION ) );

		$this->run_upgrade( array( 'alternate_redirect_uri' => 0 ), '3.11.4' );
		$this->assertFalse( get_option( OpenID_Connect_Generic::NOTICE_REDIRECT_URI_OPTION ), 'Sites using the admin-ajax redirect URI are unaffected.' );

		$this->run_upgrade( array( 'alternate_redirect_uri' => 1 ), null );
		$this->assertFalse( get_option( OpenID_Connect_Generic::NOTICE_REDIRECT_URI_OPTION ), 'New installs have nothing to update.' );
	}

	/**
	 * Sites where WordPress is not in a subdirectory keep the same redirect URI and get no notice.
	 *
	 * @group PluginTests
	 */
	public function test_upgrade_ignores_unchanged_redirect_uri() {
		$this->run_upgrade( array( 'alternate_redirect_uri' => 1 ), '3.11.4' );
		$this->assertFalse( get_option( OpenID_Connect_Generic::NOTICE_REDIRECT_URI_OPTION ) );
	}

	/**
	 * The redirect URI notice shows both URIs, and clears itself once they match.
	 *
	 * @group PluginTests
	 */
	public function test_redirect_uri_notice() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		if ( is_multisite() ) {
			grant_super_admin( get_current_user_id() );
		}
		update_option( 'siteurl', home_url( '/wp' ) );
		update_option( OpenID_Connect_Generic::NOTICE_REDIRECT_URI_OPTION, home_url( '/wp/openid-connect-authorize' ) );

		$property = new ReflectionProperty( OpenID_Connect_Generic::class, 'settings' );
		$property->setAccessible( true );
		$original = $property->getValue( $this->oidc_plugin );
		$settings = new OpenID_Connect_Generic_Option_Settings();
		$property->setValue( $this->oidc_plugin, $settings );

		try {
			$settings->alternate_redirect_uri = 1;
			ob_start();
			$this->oidc_plugin->admin_notice_redirect_uri_changed();
			$output = ob_get_clean();

			// A filter sending the old URI again means there is nothing left to update.
			$keep_old = function () {
				return home_url( '/wp/openid-connect-authorize' );
			};
			add_filter( 'openid-connect-generic-redirect-uri', $keep_old );
			ob_start();
			$this->oidc_plugin->admin_notice_redirect_uri_changed();
			$cleared_output = ob_get_clean();
			remove_filter( 'openid-connect-generic-redirect-uri', $keep_old );
		} finally {
			$property->setValue( $this->oidc_plugin, $original );
		}

		$this->assertStringContainsString( esc_html( home_url( '/wp/openid-connect-authorize' ) ), $output );
		$this->assertStringContainsString( esc_html( home_url( '/openid-connect-authorize' ) ), $output );
		$this->assertSame( '', $cleared_output );
		$this->assertFalse( get_option( OpenID_Connect_Generic::NOTICE_REDIRECT_URI_OPTION ) );
	}

	/**
	 * The redirect URI filter can change the URI sent to the identity provider.
	 *
	 * @group PluginTests
	 */
	public function test_redirect_uri_filter() {
		$settings = new OpenID_Connect_Generic_Option_Settings();
		$settings->alternate_redirect_uri = 1;

		$filter = function ( $redirect_uri, $filter_settings ) use ( $settings ) {
			$this->assertSame( home_url( '/openid-connect-authorize' ), $redirect_uri );
			$this->assertSame( $settings, $filter_settings );
			return 'https://example.com/custom-callback';
		};
		add_filter( 'openid-connect-generic-redirect-uri', $filter, 10, 2 );
		$result = $this->oidc_plugin->get_redirect_uri( $settings );
		remove_filter( 'openid-connect-generic-redirect-uri', $filter, 10 );

		$this->assertSame( 'https://example.com/custom-callback', $result );
	}

	/**
	 * Test plugin instance() method.
	 *
	 * @group PluginTests
	 */
	public function test_plugin_returns_valid_instance() {

		$this->assertInstanceOf( 'OpenID_Connect_Generic', $this->oidc_plugin, 'Instance is of type OpenID_Connect_Generic.' );

	}

	/**
	 * Test plugin settings `state_time_limit` has a default.
	 *
	 * @group PluginTests
	 */
	public function test_plugin_settings_has_state_time_limit_default() {

		$this->assertIsInt( $this->oidc_plugin_settings->state_time_limit, "The OpenID_Connect_Generic_Option_Settings `state_time_limit` value '{$this->oidc_plugin_settings->state_time_limit}' is not and integer or is not set." );
		$this->assertEquals( $this->state_time_limit_default, $this->oidc_plugin_settings->state_time_limit, "The OpenID_Connect_Generic_Option_Settings `state_time_limit` default value '{$this->oidc_plugin_settings->state_time_limit}' is not '{$this->state_time_limit_default}'." );

	}

	/**
	 * Run upgrade() against the given stored settings and previous version.
	 *
	 * @param array<string, mixed> $stored_settings Settings saved in the database.
	 * @param string|null          $last_version    Previously installed version, or null for a new install.
	 *
	 * @return OpenID_Connect_Generic_Option_Settings
	 */
	private function run_upgrade( array $stored_settings, ?string $last_version ): OpenID_Connect_Generic_Option_Settings {
		update_option( OpenID_Connect_Generic_Option_Settings::OPTION_NAME, $stored_settings );
		if ( null === $last_version ) {
			delete_option( 'openid-connect-generic-plugin-version' );
		} else {
			update_option( 'openid-connect-generic-plugin-version', $last_version );
		}
		delete_option( OpenID_Connect_Generic::NOTICE_LINK_UNVERIFIED_OPTION );
		delete_option( OpenID_Connect_Generic::NOTICE_REDIRECT_URI_OPTION );

		$settings = new OpenID_Connect_Generic_Option_Settings(
			array(
				'link_existing_users'   => 0,
				'link_unverified_users' => 0,
				'enable_pkce'           => 1,
			)
		);

		$property = new ReflectionProperty( OpenID_Connect_Generic::class, 'settings' );
		$property->setAccessible( true );
		$original = $property->getValue( $this->oidc_plugin );
		$property->setValue( $this->oidc_plugin, $settings );

		try {
			$this->oidc_plugin->upgrade();
		} finally {
			$property->setValue( $this->oidc_plugin, $original );
		}

		return new OpenID_Connect_Generic_Option_Settings();
	}

	/**
	 * Upgrading a site that links existing users keeps linking working and flags the notice.
	 *
	 * @group PluginTests
	 */
	public function test_upgrade_enables_link_unverified_users_for_sites_linking_users() {

		$saved = $this->run_upgrade( array( 'link_existing_users' => 1 ), '3.11.2' );

		$this->assertEquals( 1, $saved->link_unverified_users );
		$this->assertEquals( 1, get_option( OpenID_Connect_Generic::NOTICE_LINK_UNVERIFIED_OPTION ) );

	}

	/**
	 * Upgrading a site that does not link existing users leaves the new setting off.
	 *
	 * @group PluginTests
	 */
	public function test_upgrade_leaves_link_unverified_users_off_when_not_linking() {

		$saved = $this->run_upgrade( array( 'link_existing_users' => 0 ), '3.11.2' );

		$this->assertEmpty( $saved->link_unverified_users );
		$this->assertFalse( get_option( OpenID_Connect_Generic::NOTICE_LINK_UNVERIFIED_OPTION ) );

	}

	/**
	 * A new install never enables linking without a verified email.
	 *
	 * @group PluginTests
	 */
	public function test_new_install_leaves_link_unverified_users_off() {

		$saved = $this->run_upgrade( array( 'link_existing_users' => 1 ), null );

		$this->assertEmpty( $saved->link_unverified_users );
		$this->assertFalse( get_option( OpenID_Connect_Generic::NOTICE_LINK_UNVERIFIED_OPTION ) );

	}

	/**
	 * Existing sites keep PKCE off after upgrading; new installs get it on.
	 *
	 * @group PluginTests
	 */
	public function test_upgrade_leaves_pkce_off_for_existing_sites() {

		$this->assertEmpty( $this->run_upgrade( array( 'client_id' => 'existing' ), '3.11.2' )->enable_pkce, 'An upgraded site should not start sending PKCE.' );

		$this->run_upgrade( array(), null );
		$settings = new OpenID_Connect_Generic_Option_Settings( array( 'enable_pkce' => 1 ) );
		$this->assertNotEmpty( $settings->enable_pkce, 'A new install should use PKCE by default.' );
		$this->assertArrayNotHasKey( 'enable_pkce', (array) get_option( OpenID_Connect_Generic_Option_Settings::OPTION_NAME ), 'A new install should not store an explicit PKCE value.' );

	}

	/**
	 * The notice clears itself once the setting is turned off.
	 *
	 * @group PluginTests
	 */
	public function test_link_unverified_notice_clears_when_setting_off() {

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		update_option( OpenID_Connect_Generic::NOTICE_LINK_UNVERIFIED_OPTION, 1 );

		$property = new ReflectionProperty( OpenID_Connect_Generic::class, 'settings' );
		$property->setAccessible( true );
		$original = $property->getValue( $this->oidc_plugin );
		$property->setValue( $this->oidc_plugin, new OpenID_Connect_Generic_Option_Settings( array( 'link_unverified_users' => 0 ) ) );

		try {
			ob_start();
			$this->oidc_plugin->admin_notice_link_unverified_users();
			$output = ob_get_clean();
		} finally {
			$property->setValue( $this->oidc_plugin, $original );
		}

		$this->assertSame( '', $output );
		$this->assertFalse( get_option( OpenID_Connect_Generic::NOTICE_LINK_UNVERIFIED_OPTION ) );

	}

	/**
	 * Test the missing dependencies notice is shown only to users who can activate plugins.
	 *
	 * @group PluginTests
	 */
	public function test_admin_notice_missing_dependencies() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		ob_start();
		OpenID_Connect_Generic::admin_notice_missing_dependencies();
		$this->assertSame( '', ob_get_clean() );

		// On multisite, only super admins can activate plugins.
		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $admin_id );
		}
		wp_set_current_user( $admin_id );
		ob_start();
		OpenID_Connect_Generic::admin_notice_missing_dependencies();
		$output = ob_get_clean();
		$this->assertStringContainsString( 'dependencies are missing', $output );
		$this->assertStringContainsString( '<code>composer install --no-dev</code>', $output );
	}

	/**
	 * Test the auth URL shortcode callback escapes the URL for HTML.
	 *
	 * @group PluginTests
	 */
	public function test_auth_url_shortcode_is_escaped() {

		$client_wrapper = $this->oidc_plugin->client_wrapper;
		$mock = $this->createMock( OpenID_Connect_Generic_Client_Wrapper::class );
		$mock->method( 'sanitize_shortcode_atts' )->willReturnArgument( 0 );
		// Shortcodes pass '' when there are no attributes.
		$mock->method( 'get_authentication_url' )
			->with( '' )
			->willReturn( 'https://idp.example.com/authorize?response_type=code&scope=openid&state=abc' );
		$this->oidc_plugin->client_wrapper = $mock;

		$output = $this->oidc_plugin->make_auth_url( '' );

		$this->oidc_plugin->client_wrapper = $client_wrapper;

		$this->assertSame( 'https://idp.example.com/authorize?response_type=code&#038;scope=openid&#038;state=abc', $output );

	}

	/**
	 * Run init() on a new plugin instance with a settings filter, and return the settings the instance holds afterwards.
	 *
	 * The constructor replaces the plugin instance, so the running one is put back afterwards.
	 *
	 * @param OpenID_Connect_Generic_Option_Settings $settings The settings to construct the plugin with.
	 * @param callable                               $callback The 'openid-connect-generic-settings' callback.
	 *
	 * @return OpenID_Connect_Generic_Option_Settings
	 */
	private function init_with_settings_filter( $settings, $callback ) {

		$previous = OpenID_Connect_Generic::instance();
		$instance = new ReflectionProperty( OpenID_Connect_Generic::class, '_instance' );
		$instance->setAccessible( true );
		$property = new ReflectionProperty( OpenID_Connect_Generic::class, 'settings' );
		$property->setAccessible( true );

		add_filter( 'openid-connect-generic-settings', $callback );

		try {
			$plugin = new OpenID_Connect_Generic( $settings, new OpenID_Connect_Generic_Option_Logger( null, null, null, true ) );
			$plugin->init();
			return $property->getValue( $plugin );
		} finally {
			remove_filter( 'openid-connect-generic-settings', $callback );
			$instance->setValue( null, $previous );
		}

	}

	/**
	 * Test the settings filter fires once in init() with the plugin's settings object.
	 *
	 * @group PluginTests
	 */
	public function test_settings_filter_receives_settings_in_init() {

		$settings = new OpenID_Connect_Generic_Option_Settings( array( 'client_id' => 'original' ) );
		$received = array();

		$this->init_with_settings_filter(
			$settings,
			function ( $value ) use ( &$received ) {
				$received[] = $value;
				return $value;
			}
		);

		$this->assertCount( 1, $received );
		$this->assertSame( $settings, $received[0] );

	}

	/**
	 * Test a settings object returned by the filter replaces the plugin's settings.
	 *
	 * @group PluginTests
	 */
	public function test_settings_filter_replacement_takes_effect() {

		$replacement = new OpenID_Connect_Generic_Option_Settings( array( 'client_id' => 'replaced' ) );

		$result = $this->init_with_settings_filter(
			new OpenID_Connect_Generic_Option_Settings( array( 'client_id' => 'original' ) ),
			function () use ( $replacement ) {
				return $replacement;
			}
		);

		$this->assertSame( $replacement, $result );

	}

	/**
	 * Test a change the filter makes to the settings object in place is kept.
	 *
	 * @group PluginTests
	 */
	public function test_settings_filter_change_in_place_takes_effect() {

		$result = $this->init_with_settings_filter(
			new OpenID_Connect_Generic_Option_Settings( array( 'client_id' => 'original' ) ),
			function ( $settings ) {
				$settings->client_id = 'changed';
				return $settings;
			}
		);

		$this->assertSame( 'changed', $result->client_id );

	}

	/**
	 * Test the plugin's own logger raises no deprecation notice, and writes to the log table through the deprecated class.
	 *
	 * @group PluginTests
	 */
	public function test_plugin_logger_is_not_deprecated_for_the_plugin() {

		$logger = new OpenID_Connect_Generic_Option_Logger( 'error', true, 5, true );
		$logger->clear_logs();

		$this->assertTrue( $logger->log( 'from the plugin' ) );
		$this->assertSame( array( 'from the plugin' ), wp_list_pluck( $logger->get_logs(), 'data' ) );
		$this->assertSame( 'error', $logger->get_logs()[0]['type'] );

	}

	/**
	 * Test the plugin's bootstrap builds its logger without the deprecation notice outside code gets.
	 *
	 * @group PluginTests
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_bootstrap_logger_raises_no_deprecation() {

		OpenID_Connect_Generic::bootstrap();

		$this->assertNotContains( 'OpenID_Connect_Generic_Option_Logger', $this->caught_deprecated );

	}

	/**
	 * Build a plugin instance with its own privacy setting, keeping the running instance.
	 *
	 * @param int $enforce_privacy The enforce_privacy setting.
	 *
	 * @return OpenID_Connect_Generic
	 */
	private function create_privacy_plugin( $enforce_privacy ) {

		$previous = OpenID_Connect_Generic::instance();
		$plugin = new OpenID_Connect_Generic(
			new OpenID_Connect_Generic_Option_Settings( array( 'enforce_privacy' => $enforce_privacy ) ),
			new OpenID_Connect_Generic_Option_Logger( null, null, null, true )
		);

		$instance = new ReflectionProperty( OpenID_Connect_Generic::class, '_instance' );
		$instance->setAccessible( true );
		$instance->setValue( null, $previous );

		return $plugin;

	}

	/**
	 * Run the privacy redirect, stopping at the redirect before its exit.
	 *
	 * @param OpenID_Connect_Generic $plugin The plugin instance.
	 *
	 * @return string|null The redirect location, or null when there was no redirect.
	 */
	private function get_privacy_redirect( $plugin ) {

		$stop = function ( $location ) {
			throw new RuntimeException( $location );
		};
		add_filter( 'wp_redirect', $stop );

		try {
			$plugin->enforce_privacy_redirect();
			return null;
		} catch ( RuntimeException $redirect ) {
			return $redirect->getMessage();
		} finally {
			remove_filter( 'wp_redirect', $stop );
		}

	}

	/**
	 * Test a logged out visitor is sent to the login page when privacy is enforced.
	 *
	 * @group PluginTests
	 */
	public function test_privacy_redirects_logged_out_visitor() {

		wp_set_current_user( 0 );

		$location = $this->get_privacy_redirect( $this->create_privacy_plugin( 1 ) );

		$this->assertNotNull( $location );
		$this->assertStringStartsWith( wp_login_url(), $location );

	}

	/**
	 * Test the main class's redirect callback keeps a request public when the filter returns true.
	 *
	 * @group PluginTests
	 */
	public function test_privacy_redirect_allows_filtered_request() {

		wp_set_current_user( 0 );
		add_filter( 'openid-connect-generic-private-site-allowed-public', '__return_true' );

		$this->assertNull( $this->get_privacy_redirect( $this->create_privacy_plugin( 1 ) ) );

	}

	/**
	 * Test a logged in user is not redirected when privacy is enforced.
	 *
	 * @group PluginTests
	 */
	public function test_privacy_leaves_logged_in_user() {

		wp_set_current_user( self::factory()->user->create() );

		$this->assertNull( $this->get_privacy_redirect( $this->create_privacy_plugin( 1 ) ) );

	}

	/**
	 * Test nobody is redirected when privacy is not enforced.
	 *
	 * @group PluginTests
	 */
	public function test_privacy_off_leaves_logged_out_visitor() {

		wp_set_current_user( 0 );

		$this->assertNull( $this->get_privacy_redirect( $this->create_privacy_plugin( 0 ) ) );

	}

	/**
	 * Test the authorize action outside an ajax request is still redirected.
	 *
	 * @group PluginTests
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_privacy_redirects_authorize_action_outside_ajax() {

		wp_set_current_user( 0 );
		$_GET['action'] = 'openid-connect-authorize';

		$this->assertNotNull( $this->get_privacy_redirect( $this->create_privacy_plugin( 1 ) ) );

	}

	/**
	 * Test a front-end request is redirected whatever its action; the login callback's ajax requests never reach the redirect.
	 *
	 * @group PluginTests
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_privacy_redirects_front_end_request_with_authorize_action() {

		define( 'DOING_AJAX', true );
		wp_set_current_user( 0 );
		$_GET['action'] = 'openid-connect-authorize';

		$this->assertNotNull( $this->get_privacy_redirect( $this->create_privacy_plugin( 1 ) ) );

	}

	/**
	 * Test other ajax actions, and ajax requests without an action, are redirected.
	 *
	 * @group PluginTests
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_privacy_redirects_other_ajax_actions() {

		define( 'DOING_AJAX', true );
		wp_set_current_user( 0 );
		$plugin = $this->create_privacy_plugin( 1 );

		unset( $_GET['action'] );
		$this->assertNotNull( $this->get_privacy_redirect( $plugin ) );

		$_GET['action'] = 'heartbeat';
		$this->assertNotNull( $this->get_privacy_redirect( $plugin ) );

		$_GET['action'] = array( 'openid-connect-authorize' );
		$this->assertNotNull( $this->get_privacy_redirect( $plugin ) );

	}

	/**
	 * Test a false DOING_AJAX does not count as an ajax request.
	 *
	 * @group PluginTests
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_privacy_redirects_authorize_action_when_doing_ajax_false() {

		define( 'DOING_AJAX', false );
		wp_set_current_user( 0 );
		$_GET['action'] = 'openid-connect-authorize';

		$this->assertNotNull( $this->get_privacy_redirect( $this->create_privacy_plugin( 1 ) ) );

	}

	/**
	 * Feed filters the privacy callback replaces content on.
	 *
	 * @return array<string, array{string}>
	 */
	public function privacy_feed_filters() {
		return array(
			'the_content_feed' => array( 'the_content_feed' ),
			'the_excerpt_rss'  => array( 'the_excerpt_rss' ),
			'comment_text_rss' => array( 'comment_text_rss' ),
		);
	}

	/**
	 * Test feed content is replaced for logged out visitors when privacy is enforced, and kept otherwise, through each hooked feed filter.
	 *
	 * @group PluginTests
	 *
	 * @dataProvider privacy_feed_filters
	 *
	 * @param string $hook The feed filter.
	 */
	public function test_privacy_feed_hides_content_from_logged_out_visitor( $hook ) {

		wp_set_current_user( 0 );
		$this->assertSame( 'Private site', $this->create_privacy_plugin( 1 )->enforce_privacy_feeds( 'Secret' ) );

		// The hooked instance applies its own settings to the feed filter.
		$plugin = $this->find_hooked_plugin( $hook, 'enforce_privacy_feeds', 999 );
		$this->assertNotNull( $plugin, $hook );
		$property = new ReflectionProperty( OpenID_Connect_Generic::class, 'settings' );
		$property->setAccessible( true );
		$settings = $property->getValue( $plugin );
		$enforce_privacy = $settings->enforce_privacy;
		$settings->enforce_privacy = 1;

		try {
			$this->assertSame( 'Private site', apply_filters( $hook, 'Secret' ) );

			wp_set_current_user( self::factory()->user->create() );
			$this->assertSame( 'Secret', apply_filters( $hook, 'Secret' ) );

			wp_set_current_user( 0 );
			$settings->enforce_privacy = 0;
			$this->assertSame( 'Secret', apply_filters( $hook, 'Secret' ) );
		} finally {
			$settings->enforce_privacy = $enforce_privacy;
		}

	}

	/**
	 * Test feed content is kept for logged in users when privacy is enforced.
	 *
	 * @group PluginTests
	 */
	public function test_privacy_feed_keeps_content_for_logged_in_user() {

		wp_set_current_user( self::factory()->user->create() );

		$this->assertSame( 'Secret', $this->create_privacy_plugin( 1 )->enforce_privacy_feeds( 'Secret' ) );

	}

	/**
	 * Test feed content is kept, whatever its type, when privacy is not enforced.
	 *
	 * @group PluginTests
	 */
	public function test_privacy_off_keeps_feed_content() {

		wp_set_current_user( 0 );
		$plugin = $this->create_privacy_plugin( 0 );

		$this->assertSame( 'Secret', $plugin->enforce_privacy_feeds( 'Secret' ) );
		$this->assertNull( $plugin->enforce_privacy_feeds( null ) );

	}

	/**
	 * Find the plugin's callback for a method on a WordPress hook at a priority.
	 *
	 * @param string $hook     The WordPress hook.
	 * @param string $method   The main class method.
	 * @param int    $priority The priority.
	 *
	 * @return OpenID_Connect_Generic|null The object the method is hooked on, or null when it is not hooked.
	 */
	private function find_hooked_plugin( $hook, $method, $priority ) {

		$callbacks = isset( $GLOBALS['wp_filter'][ $hook ]->callbacks[ $priority ] ) ? $GLOBALS['wp_filter'][ $hook ]->callbacks[ $priority ] : array();
		foreach ( $callbacks as $callback ) {
			if ( is_array( $callback['function'] ) && $callback['function'][0] instanceof OpenID_Connect_Generic && $method === $callback['function'][1] ) {
				return $callback['function'][0];
			}
		}
		return null;

	}

	/**
	 * Test the privacy callbacks stay on the main class at their priorities, so remove_action() and remove_filter() keep working.
	 *
	 * @group PluginTests
	 */
	public function test_privacy_callbacks_are_hooked_on_main_class() {

		$plugin = $this->find_hooked_plugin( 'template_redirect', 'enforce_privacy_redirect', 0 );
		$this->assertInstanceOf( OpenID_Connect_Generic::class, $plugin );

		foreach ( array( 'the_content_feed', 'the_excerpt_rss', 'comment_text_rss' ) as $hook ) {
			$this->assertSame( $plugin, $this->find_hooked_plugin( $hook, 'enforce_privacy_feeds', 999 ), $hook );
		}

		remove_action( 'template_redirect', array( $plugin, 'enforce_privacy_redirect' ), 0 );
		$this->assertFalse( has_action( 'template_redirect', array( $plugin, 'enforce_privacy_redirect' ) ) );
		add_action( 'template_redirect', array( $plugin, 'enforce_privacy_redirect' ), 0 );

	}

}
