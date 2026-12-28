<?php
/**
 * Class OpenID_Connect_Generic_Settings_Page_Test
 *
 * @package   OpenID_Connect_Generic
 */

/**
 * Plugin admin settings page class test case.
 */
class OpenID_Connect_Generic_Settings_Page_Test extends WP_UnitTestCase {

	/**
	 * Test case setup method.
	 *
	 * @return void
	 */
	public function setUp(): void {

		parent::setUp();

	}

	/**
	 * Test case cleanup method.
	 *
	 * @return void
	 */
	public function tearDown(): void {

		parent::tearDown();

	}

	/**
	 * Test plugin admin settings do_text_field() method.
	 *
	 * @group SettingsPageTests
	 */
	public function test_plugin_settings_page_do_text_field() {

		$this->assertTrue( true, 'Needs Unit Tests.' );

	}

	/**
	 * Test fetch_discovery_document with valid response.
	 *
	 * @group SettingsPageTests
	 * @group DiscoveryTests
	 */
	public function test_fetch_discovery_document_success() {
		// Mock wp_remote_get to return valid discovery document.
		add_filter( 'pre_http_request', array( $this, 'mock_valid_discovery_response' ), 10, 3 );

		$settings_page = $this->create_settings_page();
		$discovery = $this->call_private_method(
			$settings_page,
			'fetch_discovery_document',
			array( 'https://example.com/.well-known/openid-configuration' )
		);

		$this->assertIsArray( $discovery );
		$this->assertArrayHasKey( 'authorization_endpoint', $discovery );
		$this->assertArrayHasKey( 'token_endpoint', $discovery );
		$this->assertArrayHasKey( 'jwks_uri', $discovery );
		$this->assertArrayHasKey( 'issuer', $discovery );

		remove_filter( 'pre_http_request', array( $this, 'mock_valid_discovery_response' ) );
	}

	/**
	 * Mock a valid discovery document response.
	 *
	 * @return array Mocked HTTP response.
	 */
	public function mock_valid_discovery_response() {
		return array(
			'response' => array( 'code' => 200 ),
			'body'     => json_encode(
				array(
					'issuer'                 => 'https://example.com/',
					'authorization_endpoint' => 'https://example.com/authorize',
					'token_endpoint'         => 'https://example.com/token',
					'userinfo_endpoint'      => 'https://example.com/userinfo',
					'jwks_uri'               => 'https://example.com/.well-known/jwks.json',
					'end_session_endpoint'   => 'https://example.com/logout',
				)
			),
		);
	}

	/**
	 * Test fetch_discovery_document with empty URL.
	 *
	 * @group SettingsPageTests
	 * @group DiscoveryTests
	 */
	public function test_fetch_discovery_document_empty_url() {
		$settings_page = $this->create_settings_page();
		$result = $this->call_private_method(
			$settings_page,
			'fetch_discovery_document',
			array( '' )
		);

		$this->assertWPError( $result );
		$this->assertEquals( 'empty-discovery-url', $result->get_error_code() );
	}

	/**
	 * Test fetch_discovery_document with invalid URL format.
	 *
	 * @group SettingsPageTests
	 * @group DiscoveryTests
	 */
	public function test_fetch_discovery_document_invalid_url() {
		$settings_page = $this->create_settings_page();
		$result = $this->call_private_method(
			$settings_page,
			'fetch_discovery_document',
			array( 'not-a-valid-url' )
		);

		$this->assertWPError( $result );
		$this->assertEquals( 'invalid-discovery-url', $result->get_error_code() );
	}

	/**
	 * A JWKS URI filled in by discovery can be cleared, and stays empty (#739).
	 *
	 * @group SettingsPageTests
	 */
	public function test_jwks_uri_can_be_cleared() {
		$option = ( new OpenID_Connect_Generic_Option_Settings( array() ) )->get_option_name();
		$before = get_option( $option );
		update_option( $option, array( 'endpoint_jwks' => 'https://example.com/jwks.json' ) );

		$saved = $this->create_settings_page()->sanitize_settings( array( 'endpoint_jwks' => '' ) );
		update_option( $option, $saved );
		$settings = new OpenID_Connect_Generic_Option_Settings( array() );
		false === $before ? delete_option( $option ) : update_option( $option, $before );

		$this->assertSame( '', $settings->endpoint_jwks );
	}

	/**
	 * Settings are only imported over HTTPS outside local development.
	 *
	 * The test site has no environment type set, so WordPress treats it as production.
	 *
	 * @group SettingsPageTests
	 */
	public function test_fetch_discovery_document_requires_https_outside_local_development() {
		if ( 'local' === wp_get_environment_type() ) {
			$this->markTestSkipped( 'The test site is a local environment.' );
		}

		add_filter( 'pre_http_request', array( $this, 'mock_valid_discovery_response' ), 10, 3 );
		$result = $this->call_private_method(
			$this->create_settings_page(),
			'fetch_discovery_document',
			array( 'http://idp.example.com/.well-known/openid-configuration' )
		);
		remove_filter( 'pre_http_request', array( $this, 'mock_valid_discovery_response' ) );

		$this->assertWPError( $result );
		$this->assertSame( 'discovery-url-not-https', $result->get_error_code() );
	}

	/**
	 * Test fetch_discovery_document with missing required fields.
	 *
	 * @group SettingsPageTests
	 * @group DiscoveryTests
	 */
	public function test_fetch_discovery_document_missing_required_fields() {
		add_filter( 'pre_http_request', array( $this, 'mock_incomplete_discovery_response' ), 10, 3 );

		$settings_page = $this->create_settings_page();
		$result = $this->call_private_method(
			$settings_page,
			'fetch_discovery_document',
			array( 'https://example.com/.well-known/openid-configuration' )
		);

		$this->assertWPError( $result );
		$this->assertEquals( 'discovery-missing-fields', $result->get_error_code() );
		$this->assertStringContainsString( 'token_endpoint', $result->get_error_message() );

		remove_filter( 'pre_http_request', array( $this, 'mock_incomplete_discovery_response' ) );
	}

	/**
	 * Mock an incomplete discovery document response.
	 *
	 * @return array Mocked HTTP response with missing fields.
	 */
	public function mock_incomplete_discovery_response() {
		return array(
			'response' => array( 'code' => 200 ),
			'body'     => json_encode(
				array(
					'issuer'                 => 'https://example.com/',
					'authorization_endpoint' => 'https://example.com/authorize',
					// Missing token_endpoint and jwks_uri.
				)
			),
		);
	}

	/**
	 * Test fetch_discovery_document with invalid JSON.
	 *
	 * @group SettingsPageTests
	 * @group DiscoveryTests
	 */
	public function test_fetch_discovery_document_invalid_json() {
		add_filter( 'pre_http_request', array( $this, 'mock_invalid_json_response' ), 10, 3 );

		$settings_page = $this->create_settings_page();
		$result = $this->call_private_method(
			$settings_page,
			'fetch_discovery_document',
			array( 'https://example.com/.well-known/openid-configuration' )
		);

		$this->assertWPError( $result );
		$this->assertEquals( 'discovery-invalid-json', $result->get_error_code() );

		remove_filter( 'pre_http_request', array( $this, 'mock_invalid_json_response' ) );
	}

	/**
	 * Mock an invalid JSON response.
	 *
	 * @return array Mocked HTTP response with invalid JSON.
	 */
	public function mock_invalid_json_response() {
		return array(
			'response' => array( 'code' => 200 ),
			'body'     => 'this is not valid json',
		);
	}

	/**
	 * Test fetch_discovery_document with HTTP error.
	 *
	 * @group SettingsPageTests
	 * @group DiscoveryTests
	 */
	public function test_fetch_discovery_document_http_error() {
		add_filter( 'pre_http_request', array( $this, 'mock_http_error_response' ), 10, 3 );

		$settings_page = $this->create_settings_page();
		$result = $this->call_private_method(
			$settings_page,
			'fetch_discovery_document',
			array( 'https://example.com/.well-known/openid-configuration' )
		);

		$this->assertWPError( $result );
		$this->assertEquals( 'discovery-fetch-failed', $result->get_error_code() );

		remove_filter( 'pre_http_request', array( $this, 'mock_http_error_response' ) );
	}

	/**
	 * Mock an HTTP error response.
	 *
	 * @return array Mocked HTTP error response.
	 */
	public function mock_http_error_response() {
		return array(
			'response' => array( 'code' => 404 ),
			'body'     => 'Not Found',
		);
	}

	/**
	 * Test populate_settings_from_discovery maps fields correctly.
	 *
	 * @group SettingsPageTests
	 * @group DiscoveryTests
	 */
	public function test_populate_settings_from_discovery() {
		$settings = new OpenID_Connect_Generic_Option_Settings( array() );
		$logger = $this->createMock( OpenID_Connect_Generic_Option_Logger::class );
		$settings_page = new OpenID_Connect_Generic_Settings_Page( $settings, $logger );

		$discovery = array(
			'authorization_endpoint' => 'https://example.com/auth',
			'token_endpoint'         => 'https://example.com/token',
			'userinfo_endpoint'      => 'https://example.com/userinfo',
			'jwks_uri'               => 'https://example.com/jwks.json',
			'end_session_endpoint'   => 'https://example.com/logout',
		);

		$populated = $this->call_private_method(
			$settings_page,
			'populate_settings_from_discovery',
			array( $discovery )
		)['populated'];

		// Verify returned list of populated fields.
		$this->assertContains( 'endpoint_login', $populated );
		$this->assertContains( 'endpoint_token', $populated );
		$this->assertContains( 'endpoint_userinfo', $populated );
		$this->assertContains( 'endpoint_jwks', $populated );
		$this->assertContains( 'endpoint_end_session', $populated );

		// Verify settings were actually updated.
		$this->assertEquals( 'https://example.com/auth', $settings->endpoint_login );
		$this->assertEquals( 'https://example.com/token', $settings->endpoint_token );
		$this->assertEquals( 'https://example.com/userinfo', $settings->endpoint_userinfo );
		$this->assertEquals( 'https://example.com/jwks.json', $settings->endpoint_jwks );
		$this->assertEquals( 'https://example.com/logout', $settings->endpoint_end_session );
	}

	/**
	 * The discovery import leaves settings set by constants alone, and says which (#721).
	 *
	 * @group SettingsPageTests
	 * @group DiscoveryTests
	 */
	public function test_populate_settings_from_discovery_skips_constants() {
		$settings      = new OpenID_Connect_Generic_Test_Settings_With_Constants( array( 'OIDC_ENDPOINT_LOGIN_URL' => 'https://constant.example.com/auth' ) );
		$settings_page = new OpenID_Connect_Generic_Settings_Page( $settings, $this->createMock( OpenID_Connect_Generic_Option_Logger::class ) );

		$result = $this->call_private_method(
			$settings_page,
			'populate_settings_from_discovery',
			array(
				array(
					'authorization_endpoint' => 'https://example.com/auth',
					'token_endpoint'         => 'https://example.com/token',
				),
			)
		);

		$this->assertSame(
			array(
				'populated' => array( 'endpoint_token' ),
				'skipped'   => array( 'OIDC_ENDPOINT_LOGIN_URL' ),
			),
			$result
		);
		$this->assertSame( 'https://constant.example.com/auth', $settings->endpoint_login );
		$this->assertSame( 'https://example.com/token', $settings->endpoint_token );
	}

	/**
	 * Test populate_settings_from_discovery with partial fields.
	 *
	 * @group SettingsPageTests
	 * @group DiscoveryTests
	 */
	public function test_populate_settings_from_discovery_partial() {
		$settings = new OpenID_Connect_Generic_Option_Settings( array() );
		$logger = $this->createMock( OpenID_Connect_Generic_Option_Logger::class );
		$settings_page = new OpenID_Connect_Generic_Settings_Page( $settings, $logger );

		$discovery = array(
			'authorization_endpoint' => 'https://example.com/auth',
			'token_endpoint'         => 'https://example.com/token',
			'jwks_uri'               => 'https://example.com/jwks.json',
			// Missing userinfo_endpoint and end_session_endpoint.
		);

		$populated = $this->call_private_method(
			$settings_page,
			'populate_settings_from_discovery',
			array( $discovery )
		)['populated'];

		// Should only populate fields that exist.
		$this->assertContains( 'endpoint_login', $populated );
		$this->assertContains( 'endpoint_token', $populated );
		$this->assertContains( 'endpoint_jwks', $populated );
		$this->assertNotContains( 'endpoint_userinfo', $populated );
		$this->assertNotContains( 'endpoint_end_session', $populated );

		// Verify only provided fields were set.
		$this->assertEquals( 'https://example.com/auth', $settings->endpoint_login );
		$this->assertEquals( 'https://example.com/token', $settings->endpoint_token );
		$this->assertEquals( 'https://example.com/jwks.json', $settings->endpoint_jwks );
	}

	/**
	 * Helper to call private methods for testing.
	 *
	 * @param object $object     The object instance.
	 * @param string $method_name The method name to call.
	 * @param array  $parameters  The method parameters.
	 *
	 * @return mixed The method return value.
	 */
	private function call_private_method( $object, $method_name, $parameters = array() ) {
		$reflection = new ReflectionClass( get_class( $object ) );
		$method = $reflection->getMethod( $method_name );
		$method->setAccessible( true );
		return $method->invokeArgs( $object, $parameters );
	}

	/**
	 * Render the settings page.
	 *
	 * @param OpenID_Connect_Generic_Settings_Page $settings_page The settings page.
	 *
	 * @return string
	 */
	private function render_settings_page( $settings_page ) {
		// As on a real request for the page, which get_admin_page_title() reads for the heading.
		$GLOBALS['plugin_page'] = 'openid-connect-generic-settings';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$settings_page->admin_init();
		$settings_page->add_url_fields();
		ob_start();
		$settings_page->settings_page();
		return ob_get_clean();
	}

	/**
	 * Get the HTML of one tab's panel inside the settings form.
	 *
	 * @param string $output The settings page HTML.
	 * @param string $tab    The tab ID.
	 *
	 * @return string
	 */
	private function get_tab_panel( $output, $tab ) {
		$start = strpos( $output, 'id="oidc-tab-' . $tab . '"' );
		$this->assertNotFalse( $start, "The {$tab} tab has a panel." );
		$end = strpos( $output, 'class="oidc-tab-panel"', $start );
		return false === $end ? substr( $output, $start ) : substr( $output, $start, $end - $start );
	}

	/**
	 * The settings page loads its own stylesheet and script, and both files ship with the plugin.
	 *
	 * @group SettingsPageTests
	 */
	public function test_settings_page_enqueues_its_assets() {
		$this->render_settings_page( $this->create_settings_page() );

		$handle = 'daggerhart-openid-connect-generic-admin-settings';
		$this->assertTrue( wp_style_is( $handle, 'enqueued' ), 'Stylesheet enqueued' );
		$this->assertTrue( wp_script_is( $handle, 'enqueued' ), 'Script enqueued' );

		$root = dirname( __DIR__, 3 );
		foreach ( array( wp_styles()->registered[ $handle ]->src, wp_scripts()->registered[ $handle ]->src ) as $src ) {
			$path = substr( $src, strlen( plugin_dir_url( $root . '/openid-connect-generic.php' ) ) );
			$this->assertFileExists( $root . '/' . $path, "{$src} points to a file in the plugin" );
		}
	}

	/**
	 * Every tab's settings are in one form, so saving never clears the settings on other tabs.
	 *
	 * @group SettingsPageTests
	 */
	public function test_settings_page_tabs_share_one_form() {
		$output = $this->render_settings_page( $this->create_settings_page() );

		$this->assertSame( 1, substr_count( $output, 'action="options.php"' ) );
		foreach ( array( 'connection', 'urls', 'login', 'users', 'privacy', 'advanced', 'logs' ) as $tab ) {
			$this->assertStringContainsString( 'data-oidc-tab="' . $tab . '"', $output );
		}

		$form = substr( $output, strpos( $output, 'action="options.php"' ) );
		$form = substr( $form, 0, strpos( $form, '</form>' ) );
		foreach ( array( 'client_id', 'login_type', 'login_button_text', 'woocommerce_login', 'identity_key', 'link_existing_users', 'backchannel_logout', 'enforce_privacy', 'password_login', 'no_sslverify', 'log_limit' ) as $key ) {
			$this->assertStringContainsString( 'id="' . $key . '"', $form, "{$key} is in the settings form." );
		}
	}

	/**
	 * The login tab says who sees the login button shortcode, and how to show it to everyone.
	 *
	 * @group SettingsPageTests
	 */
	public function test_login_tab_explains_shortcode_visibility() {
		$output = $this->render_settings_page( $this->create_settings_page() );

		$this->assertStringContainsString( 'Shown only to logged out visitors. Add <code>show_to="everyone"</code> to show it to logged in users too.', $this->get_tab_panel( $output, 'login' ) );
	}

	/**
	 * Settings are grouped into the tab they belong to.
	 *
	 * @group SettingsPageTests
	 */
	public function test_settings_page_groups_settings_into_tabs() {
		$output = $this->render_settings_page( $this->create_settings_page() );

		$expected = array(
			'connection' => array( 'client_id', 'client_secret', 'scope', 'acr_values', 'endpoint_login', 'endpoint_token', 'endpoint_userinfo', 'endpoint_end_session', 'endpoint_jwks', 'issuer', 'jwks_cache_ttl', 'alternate_redirect_uri' ),
			'urls'       => array( 'redirect_uri', 'post_logout_redirect', 'post_logout_redirect_woocommerce', 'backchannel_logout_url', 'login_link' ),
			'login'      => array( 'login_type', 'login_button_text', 'login_button_icon', 'woocommerce_login', 'password_login' ),
			'users'      => array( 'identity_key', 'identify_with_username', 'link_existing_users', 'link_unverified_users', 'create_if_does_not_exist', 'nickname_key', 'email_format', 'displayname_format', 'redirect_user_back', 'token_refresh_enable', 'backchannel_logout' ),
			'privacy'    => array( 'enforce_privacy' ),
			'advanced'   => array( 'http_request_timeout', 'state_time_limit', 'enable_pkce', 'no_sslverify', 'allow_internal_idp' ),
			'logs'       => array( 'enable_logging', 'log_limit', 'verbose_logging' ),
		);

		foreach ( $expected as $tab => $keys ) {
			$panel = $this->get_tab_panel( $output, $tab );
			foreach ( $expected as $other_tab => $other_keys ) {
				foreach ( $other_keys as $key ) {
					if ( $other_tab === $tab ) {
						$this->assertStringContainsString( 'id="' . $key . '"', $panel, "{$key} is on the {$tab} tab." );
					} else {
						$this->assertStringNotContainsString( 'id="' . $key . '"', $panel, "{$key} is not on the {$tab} tab." );
					}
				}
			}
		}

		$this->assertStringContainsString( 'oidc-login-preview', $this->get_tab_panel( $output, 'login' ) );
		$this->assertStringContainsString( 'password_login_roles', $this->get_tab_panel( $output, 'login' ) );
		$this->assertStringContainsString( '[openid_connect_generic_login_button]', $this->get_tab_panel( $output, 'login' ) );
		$this->assertStringContainsString( '<h2>Endpoints</h2>', $this->get_tab_panel( $output, 'connection' ) );
		$this->assertStringContainsString( '<h2>Profile</h2>', $this->get_tab_panel( $output, 'users' ) );
		$this->assertStringContainsString( '<h2>Sessions</h2>', $this->get_tab_panel( $output, 'users' ) );

		$advanced = $this->get_tab_panel( $output, 'advanced' );
		$this->assertStringContainsString( '<h2>Development</h2>', $advanced );
		$this->assertStringContainsString( 'for local development only', $advanced );
		$this->assertLessThan( strpos( $advanced, 'id="no_sslverify"' ), strpos( $advanced, '<h2>Development</h2>' ) );
		$this->assertLessThan( strpos( $advanced, '<h2>Development</h2>' ), strpos( $advanced, 'id="enable_pkce"' ) );

		$urls = $this->get_tab_panel( $output, 'urls' );
		$this->assertStringContainsString( 'value="' . esc_attr( admin_url( 'admin-ajax.php?action=openid-connect-authorize' ) ) . '"', $urls );
		$this->assertStringContainsString( 'value="' . esc_attr( admin_url( 'admin-ajax.php?action=openid-connect-backchannel-logout' ) ) . '"', $urls );
		$this->assertStringContainsString( 'force_redirect=1', $urls );
	}

	/**
	 * The preview frame gets a nonced URL for each page that can be previewed, and runs no scripts.
	 *
	 * @group SettingsPageTests
	 */
	public function test_settings_page_preview_urls() {
		$output = $this->render_settings_page( $this->create_settings_page() );

		$this->assertSame( 1, preg_match( '/data-oidc-preview-urls="([^"]*)"/', $output, $matches ) );
		$urls = json_decode( html_entity_decode( $matches[1] ), true );

		$this->assertSame( array( 'login', 'shortcode' ), array_keys( $urls ), 'My Account needs WooCommerce.' );
		$this->assertStringContainsString( '_wpnonce=', $urls['login'] );
		$this->assertStringContainsString( 'data-oidc-preview-view="login"', $output );
		$this->assertStringNotContainsString( 'data-oidc-preview-view="myaccount"', $output );
		$this->assertStringContainsString( 'sandbox="allow-same-origin"', $output );
		$this->assertStringContainsString( 'data-oidc-preview-scheme="light"', $output );
		$this->assertStringContainsString( 'data-oidc-preview-scheme="dark"', $output );
	}

	/**
	 * Settings are shown in the order of the layout: the endpoints in the order a discovery document lists them.
	 *
	 * @group SettingsPageTests
	 */
	public function test_settings_page_orders_settings_by_layout() {
		$output     = $this->render_settings_page( $this->create_settings_page() );
		$connection = $this->get_tab_panel( $output, 'connection' );

		$order = array( 'client_id', 'client_secret', 'scope', 'acr_values', 'endpoint_login', 'endpoint_token', 'endpoint_userinfo', 'endpoint_end_session', 'endpoint_jwks', 'issuer', 'jwks_cache_ttl', 'alternate_redirect_uri' );
		$found = array();
		foreach ( $order as $key ) {
			$found[] = strpos( $connection, 'id="' . $key . '"' );
		}
		$sorted = $found;
		sort( $sorted );
		$this->assertSame( $sorted, $found );
	}

	/**
	 * The Connection tab starts with the Quick Setup discovery import, then the Redirect URI to copy, outside the settings form.
	 *
	 * @group SettingsPageTests
	 */
	public function test_settings_page_connection_starts_with_quick_setup() {
		$output = $this->render_settings_page( $this->create_settings_page() );

		$redirect  = strpos( $output, 'id="connection_redirect_uri"' );
		$discovery = strpos( $output, 'name="oidc_discovery_url"' );
		$form      = strpos( $output, 'action="options.php"' );

		$this->assertNotFalse( $discovery );
		$this->assertLessThan( $redirect, $discovery );
		$this->assertLessThan( $form, $redirect );
		$this->assertStringContainsString( 'data-oidc-tab-panel="connection">', substr( $output, 0, $discovery ) );
	}

	/**
	 * The URLs tab lists each address users come back to after logging out, for the saved settings.
	 *
	 * @group SettingsPageTests
	 */
	public function test_settings_page_lists_post_logout_redirects() {
		$login_page = add_query_arg(
			array(
				'loggedout' => 'true',
				'wp_lang'   => get_user_locale(),
			),
			wp_login_url()
		);

		foreach ( array( 'button', 'shortcode' ) as $login_type ) {
			$urls = $this->create_settings_page( array( 'login_type' => $login_type ) )->get_urls();
			$this->assertSame( $login_page, $urls['post_logout_redirect']['url'] );
			$this->assertSame( home_url( '/my-account/' ), $urls['post_logout_redirect_woocommerce']['url'] );
		}

		$urls = $this->create_settings_page(
			array(
				'login_type'        => 'auto',
				'woocommerce_login' => 'auto',
			)
		)->get_urls();
		$this->assertSame( home_url(), $urls['post_logout_redirect']['url'] );
		$this->assertSame( home_url( '/' ), $urls['post_logout_redirect_woocommerce']['url'] );

		// The wildcard advice comes once, after the last of the addresses.
		$this->assertStringNotContainsString( trailingslashit( home_url() ) . '*', $urls['post_logout_redirect']['description'] );
		$this->assertStringContainsString( trailingslashit( home_url() ) . '*', $urls['post_logout_redirect_woocommerce']['description'] );

		$urls = $this->create_settings_page( array(), false )->get_urls();
		$this->assertArrayNotHasKey( 'post_logout_redirect_woocommerce', $urls, 'Only with WooCommerce.' );
		$this->assertStringContainsString( trailingslashit( home_url() ) . '*', $urls['post_logout_redirect']['description'] );
	}

	/**
	 * Settings the layout places by key go to their section once the plugin has them, and are skipped until then.
	 *
	 * @group SettingsPageTests
	 */
	public function test_settings_page_layout_places_settings_by_key() {
		$settings_page = $this->create_settings_page();

		$arranged = $this->call_private_method(
			$settings_page,
			'arrange_fields',
			array(
				array(
					'extra_setting'      => array( 'section' => 'extra_settings' ),
					'backchannel_logout' => array( 'section' => 'user_settings' ),
					'password_login'     => array( 'section' => 'authorization_settings' ),
					'client_id'          => array( 'section' => 'client_settings' ),
				),
			)
		);

		$this->assertSame( array( 'client_id', 'password_login', 'backchannel_logout', 'extra_setting' ), array_keys( $arranged ) );
		$this->assertSame( 'session_settings', $arranged['backchannel_logout']['section'] );
		$this->assertSame( 'login_settings', $arranged['password_login']['section'] );
		$this->assertSame( 'extra_settings', $arranged['extra_setting']['section'] );
	}

	/**
	 * The Identity Key setting is labelled Username Key, since it sets the username, not the user's identity (#714).
	 *
	 * @group SettingsPageTests
	 */
	public function test_identity_key_is_labelled_username_key() {
		$output = $this->render_settings_page( $this->create_settings_page() );
		$users  = $this->get_tab_panel( $output, 'users' );

		$this->assertStringContainsString( '<th scope="row">Username Key</th>', $users );
		$this->assertStringContainsString( 'identity is always the sub claim.', $users );
		$this->assertStringNotContainsString( 'Identity Key', $output );
	}

	/**
	 * Every checkbox has clickable text beside it saying what ticking it turns on.
	 *
	 * @group SettingsPageTests
	 */
	public function test_checkboxes_have_labels() {
		$output = $this->render_settings_page( $this->create_settings_page() );

		$this->assertSame( 1, preg_match( '/<label for="enforce_privacy">\s*<input type="checkbox"\s+id="enforce_privacy"[^>]*>\s*Only show the site to logged in users\s*<\/label>/', $output ) );
		$this->assertSame( 0, preg_match( '/<input type="checkbox"\s+id="[^"]*"[^>]*>\s*<p class="description">/', $output ), 'No checkbox is missing its label.' );
	}

	/**
	 * The privacy setting says it isn't a security feature and what it doesn't cover, then lists what it makes private under its own intro.
	 *
	 * @group SettingsPageTests
	 */
	public function test_privacy_setting_lists_what_it_covers() {
		$output = $this->render_settings_page( $this->create_settings_page() );

		$this->assertSame(
			1,
			preg_match( '/id="enforce_privacy".*?<p class="description">\s*A simple privacy option for sites with basic needs, not a security feature.*?<\/p>\s*<p class="description">For visitors who aren&#039;t logged in:<\/p>\s*<ul class="description openid-connect-generic--field-list">(.*?)<\/ul>/s', $output, $matches )
		);
		$this->assertSame( 3, substr_count( $matches[1], '<li>' ) );
		foreach ( array( 'Pages and feeds send them to log in first.', 'The REST API refuses their requests.', 'They can&#039;t post comments, and pingbacks and trackbacks are turned off.' ) as $item ) {
			$this->assertStringContainsString( $item, $matches[1] );
		}
		$this->assertSame( 1, substr_count( $output, 'openid-connect-generic--field-list' ), 'Only fields with a list show one.' );
	}

	/**
	 * A field's list intro and items are shown as text, so markup added through the fields filter is escaped, and items that aren't text are skipped.
	 *
	 * @group SettingsPageTests
	 */
	public function test_field_list_items_are_escaped() {
		$callback = function ( $fields ) {
			$fields['enforce_privacy']['list_intro'] = '<i>intro</i>';
			$fields['enforce_privacy']['list'] = array( '<b>bold</b>', array( 'not text' ), 42 );
			return $fields;
		};
		add_filter( 'openid-connect-generic-settings-fields', $callback );

		try {
			$output = $this->render_settings_page( $this->create_settings_page() );
		} finally {
			remove_filter( 'openid-connect-generic-settings-fields', $callback );
		}

		$this->assertStringContainsString( '<li>&lt;b&gt;bold&lt;/b&gt;</li>', $output );
		$this->assertStringContainsString( '<li>42</li>', $output );
		$this->assertStringContainsString( '<p class="description">&lt;i&gt;intro&lt;/i&gt;</p>', $output );
		$this->assertStringNotContainsString( 'Array', $output );
	}

	/**
	 * The fields filter receives the logging settings in their section, and its changes to them show on the Logs tab.
	 *
	 * @group SettingsPageTests
	 */
	public function test_fields_filter_receives_logging_settings() {
		$received = array();
		$callback = function ( $fields ) use ( &$received ) {
			$received = $fields;
			$fields['log_limit']['title'] = 'Filtered Log Limit';
			return $fields;
		};
		add_filter( 'openid-connect-generic-settings-fields', $callback );

		try {
			$output = $this->render_settings_page( $this->create_settings_page() );
		} finally {
			remove_filter( 'openid-connect-generic-settings-fields', $callback );
		}

		$this->assertSame( 'log_settings', $received['enable_logging']['section'] );
		$this->assertSame( 'checkbox', $received['enable_logging']['type'] );
		$this->assertSame( 'log_settings', $received['log_limit']['section'] );
		$this->assertSame( 'number', $received['log_limit']['type'] );
		$this->assertSame( 'log_settings', $received['verbose_logging']['section'] );
		$this->assertSame( 'checkbox', $received['verbose_logging']['type'] );
		$keys = array_keys( $received );
		$this->assertSame( array( 'enable_logging', 'log_limit' ), array_slice( $keys, array_search( 'enable_logging', $keys, true ), 2 ), 'Logging settings stay together, in order.' );
		$this->assertStringContainsString( 'Filtered Log Limit', $this->get_tab_panel( $output, 'logs' ) );
	}

	/**
	 * The Logs tab links to the Logs page instead of listing entries, and the page links to it from its navigation.
	 *
	 * @group SettingsPageTests
	 */
	public function test_logs_tab_links_to_logs_page() {
		$output = $this->render_settings_page( $this->create_settings_page( array( 'enable_logging' => 1 ) ) );
		$logs_url = esc_url( \OpenIdConnectGeneric\Admin\LogsPage::url() );

		$this->assertStringContainsString( '<a class="button" href="' . $logs_url . '">View Logs</a>', $this->get_tab_panel( $output, 'logs' ) );
		$this->assertStringContainsString( 'class="current" aria-current="page">Settings</a>', $output );
		$this->assertStringContainsString( '<a href="' . $logs_url . '">Logs</a>', $output );
		$this->assertStringNotContainsString( 'logger-table', $output );
		$this->assertStringContainsString( '<h1>OpenID Connect Client - Settings</h1>', $output );
		$this->assertTrue( wp_style_is( 'daggerhart-openid-connect-generic-admin-nav', 'enqueued' ) );
	}

	/**
	 * Every address to copy has a copy button for it, hidden until the script shows it.
	 *
	 * @group SettingsPageTests
	 */
	public function test_urls_have_copy_buttons() {
		$output = $this->render_settings_page( $this->create_settings_page() );

		foreach ( array( 'connection_redirect_uri', 'redirect_uri', 'post_logout_redirect', 'post_logout_redirect_woocommerce', 'backchannel_logout_url', 'login_link' ) as $key ) {
			$this->assertSame( 1, preg_match( '/<button type="button"\s+class="button oidc-copy-button"\s+aria-controls="' . $key . '"[^>]*\bhidden>/', $output ), "{$key} has a copy button." );
		}
	}

	/**
	 * A saved Client Secret is never in the page, only a hint of which one it is (#574).
	 *
	 * @group SettingsPageTests
	 */
	public function test_client_secret_is_never_output() {
		$output = $this->render_settings_page( $this->create_settings_page( array( 'client_secret' => 'stored-secret-1234' ) ) );

		$this->assertStringNotContainsString( 'stored-secret', $output );
		$this->assertStringContainsString( 'Set: 18 characters, ends in …1234', $output );

		$this->assertSame( 1, preg_match( '/<input type="password"\s+id="client_secret"[^>]*>/', $output, $matches ) );
		$this->assertStringContainsString( 'value=""', $matches[0] );
		// Browsers ignore "off" on password fields and could fill in the admin's own password.
		$this->assertStringContainsString( 'autocomplete="new-password"', $matches[0] );
		$this->assertStringContainsString( 'data-1p-ignore="true"', $matches[0] );
		$this->assertStringContainsString( 'data-lpignore="true"', $matches[0] );
		$this->assertStringContainsString( 'data-bwignore="true"', $matches[0] );
		$this->assertStringContainsString( 'class="button oidc-secret-toggle"', $output );
		$this->assertStringContainsString( 'aria-controls="client_secret"', $output );
	}

	/**
	 * A Client Secret set by a constant is never printed in the page, and has no reveal button.
	 *
	 * @group SettingsPageTests
	 */
	public function test_client_secret_set_by_constant_is_not_output() {
		$settings_page = $this->create_settings_page( array( 'client_secret' => 'constant-secret' ) );

		ob_start();
		$settings_page->do_secret_field(
			array(
				'key'         => 'client_secret',
				'name'        => 'openid_connect_generic_settings[client_secret]',
				'description' => '',
				'disabled'    => true,
			)
		);
		$output = ob_get_clean();

		$this->assertStringNotContainsString( 'constant-secret', $output );
		$this->assertStringContainsString( 'Set: 15 characters.', $output );
		$this->assertStringNotContainsString( 'Leave the field empty', $output );
		$this->assertStringContainsString( 'value="secret"', $output, 'A stand-in shows the secret is set.' );
		$this->assertStringNotContainsString( 'name="openid_connect_generic_settings[client_secret]"', $output );
		$this->assertStringNotContainsString( 'oidc-secret-toggle', $output );
		$this->assertStringContainsString( 'disabled', $output );

		// An empty secret looks empty.
		$settings_page = $this->create_settings_page( array( 'client_secret' => '' ) );
		ob_start();
		$settings_page->do_secret_field(
			array(
				'key'         => 'client_secret',
				'name'        => 'openid_connect_generic_settings[client_secret]',
				'description' => '',
				'disabled'    => true,
			)
		);
		$this->assertStringContainsString( 'value=""', ob_get_clean() );
	}

	/**
	 * The hint tells secrets apart, without showing any of a short one.
	 *
	 * @dataProvider data_secret_hints
	 *
	 * @group SettingsPageTests
	 *
	 * @param string $secret The secret.
	 * @param string $hint   The expected hint.
	 */
	public function test_secret_hint( $secret, $hint ) {
		$this->assertSame( $hint, $this->call_private_method( new OpenID_Connect_Generic_Settings_Page( new OpenID_Connect_Generic_Option_Settings(), $this->createMock( OpenID_Connect_Generic_Option_Logger::class ) ), 'get_secret_hint', array( $secret ) ) );
	}

	/**
	 * Secrets and their hints.
	 *
	 * @return array
	 */
	public function data_secret_hints() {
		return array(
			'none'                  => array( '', 'Not set.' ),
			'"0"'                   => array( '0', 'Set: 1 character.' ),
			'just too short'        => array( 'abcdefghijklmno', 'Set: 15 characters.' ),
			'just long enough'      => array( 'abcdefghijklmnop', 'Set: 16 characters, ends in …mnop' ),
			'multibyte characters'  => array( 'abcdefghijkléééé', 'Set: 16 characters, ends in …éééé' ),
		);
	}

	/**
	 * Saving keeps, replaces or removes the stored Client Secret as the form says (#574).
	 *
	 * @dataProvider data_client_secret_submissions
	 *
	 * @group SettingsPageTests
	 *
	 * @param array  $input    The submitted values.
	 * @param string $expected The secret that should be saved.
	 */
	public function test_saving_client_secret( $input, $expected ) {
		// Characters sanitizing would remove: an unchanged secret is kept exactly as stored.
		update_option( OpenID_Connect_Generic_Option_Settings::OPTION_NAME, array( 'client_secret' => 'stored%20<secret' ) );

		$saved = $this->create_settings_page()->sanitize_settings( $input );

		$this->assertSame( $expected, $saved['client_secret'] );
		$this->assertArrayNotHasKey( 'client_secret_action', $saved );
	}

	/**
	 * Submitted values, and the Client Secret each should save.
	 *
	 * @return array
	 */
	public function data_client_secret_submissions() {
		return array(
			'left empty'                => array( array( 'client_secret' => '', 'client_secret_action' => 'keep' ), 'stored%20<secret' ),
			'only spaces'               => array( array( 'client_secret' => '  ', 'client_secret_action' => 'keep' ), 'stored%20<secret' ),
			'field hidden by a filter'  => array( array( 'client_secret_action' => 'keep' ), 'stored%20<secret' ),
			'replaced'                  => array( array( 'client_secret' => 'new-secret', 'client_secret_action' => 'keep' ), 'new-secret' ),
			'special characters'        => array( array( 'client_secret' => 'a%3fb<c>&amp;"\'\\  é', 'client_secret_action' => 'keep' ), 'a%3fb<c>&amp;"\'\\  é' ),
			'pasted with a line break'  => array( array( 'client_secret' => " new-secret\r\n", 'client_secret_action' => 'keep' ), 'new-secret' ),
			'an array'                  => array( array( 'client_secret' => array( 'x' ), 'client_secret_action' => 'keep' ), 'stored%20<secret' ),
			'removed'                   => array( array( 'client_secret' => '', 'client_secret_action' => 'remove' ), '' ),
			'removed, but a new one set' => array( array( 'client_secret' => 'new-secret', 'client_secret_action' => 'remove' ), 'new-secret' ),
			'cleared by other code'     => array( array( 'client_secret' => '' ), '' ),
		);
	}

	/**
	 * Removing a secret is only offered when one is stored.
	 *
	 * @group SettingsPageTests
	 */
	public function test_remove_client_secret_needs_a_stored_secret() {
		$remove = '<input type="checkbox" name="openid_connect_generic_settings[client_secret_action]" value="remove">';

		$this->assertStringNotContainsString( $remove, $this->render_settings_page( $this->create_settings_page() ) );

		update_option( OpenID_Connect_Generic_Option_Settings::OPTION_NAME, array( 'client_secret' => 'stored-secret' ) );
		$output = $this->render_settings_page( $this->create_settings_page() );
		$this->assertStringContainsString( $remove, $output );
		// The last of two inputs with one name is the one PHP reads.
		$this->assertGreaterThan( strpos( $output, 'name="openid_connect_generic_settings[client_secret_action]" value="keep"' ), strpos( $output, $remove ) );
	}

	/**
	 * A Client Secret field changed by a filter still keeps the secret out of the page, and keeps it on save.
	 *
	 * @dataProvider data_filtered_client_secret_fields
	 *
	 * @group SettingsPageTests
	 *
	 * @param array $changes Values the filter sets on the field.
	 * @param bool  $replace Whether the filter replaces the field's definition.
	 */
	public function test_filtered_client_secret_is_not_output( $changes, $replace ) {
		$hide = function ( $fields ) use ( $changes, $replace ) {
			$fields['client_secret'] = $replace ? $changes : array_merge( $fields['client_secret'], $changes );
			return $fields;
		};
		add_filter( 'openid-connect-generic-settings-fields', $hide );
		$output = $this->render_settings_page( $this->create_settings_page( array( 'client_secret' => 'stored-secret-1234' ) ) );
		remove_filter( 'openid-connect-generic-settings-fields', $hide );

		$this->assertStringNotContainsString( 'stored-secret', $output );
		$this->assertStringContainsString( 'name="openid_connect_generic_settings[client_secret_action]" value="keep"', $output );
	}

	/**
	 * Ways a filter can change the Client Secret field.
	 *
	 * @return array
	 */
	public function data_filtered_client_secret_fields() {
		$definition = array(
			'title'       => 'Secret',
			'description' => '',
			'type'        => 'text',
			'section'     => 'client_settings',
		);
		return array(
			'hidden'              => array( array( 'hidden' => true ), false ),
			'disabled'            => array( array( 'disabled' => true ), false ),
			'replaced'            => array( $definition, true ),
			'replaced and hidden' => array( $definition + array( 'hidden' => true ), true ),
		);
	}

	/**
	 * Saving the option runs the secret through the registered sanitize callback, also when the option is new.
	 *
	 * @group SettingsPageTests
	 */
	public function test_client_secret_is_saved_through_the_option() {
		$option = OpenID_Connect_Generic_Option_Settings::OPTION_NAME;
		delete_option( $option );
		$this->create_settings_page()->admin_init();

		$submit = function ( $secret, $action ) use ( $option ) {
			update_option(
				$option,
				array(
					'client_secret'        => $secret,
					'client_secret_action' => $action,
				)
			);
			return get_option( $option )['client_secret'];
		};

		$this->assertSame( 'first-secret', $submit( 'first-secret', 'keep' ) );
		$this->assertSame( 'first-secret', $submit( '', 'keep' ) );
		$this->assertSame( 'second-secret', $submit( 'second-secret', 'keep' ) );
		$this->assertSame( '', $submit( '', 'remove' ) );

		// Other code can still clear the secret.
		$submit( 'third-secret', 'keep' );
		update_option( $option, array( 'client_secret' => '' ) );
		$this->assertSame( '', get_option( $option )['client_secret'] );
	}

	/**
	 * The URLs tab only shows addresses: saving never stores them as settings.
	 *
	 * @group SettingsPageTests
	 */
	public function test_settings_page_urls_are_not_saved() {
		$settings_page = $this->create_settings_page();
		$output        = $this->render_settings_page( $settings_page );

		$this->assertSame( 0, preg_match( '/name="[^"]*\\[(redirect_uri|post_logout_redirect|post_logout_redirect_woocommerce|backchannel_logout_url|login_link)\\]"/', $output ) );

		$saved = $settings_page->sanitize_settings( array( 'redirect_uri' => 'https://attacker.example/' ) );
		$this->assertArrayNotHasKey( 'redirect_uri', $saved );
	}

	/**
	 * A section another plugin adds to the page gets a tab of its own, so it doesn't disappear.
	 *
	 * @group SettingsPageTests
	 */
	public function test_settings_page_other_sections_get_a_tab() {
		$settings_page = $this->create_settings_page();
		add_settings_section( 'extra_settings', 'Extra Settings', '__return_false', 'openid-connect-generic-settings' );
		add_settings_field( 'extra_field', 'Extra Field', array( $this, 'print_extra_field' ), 'openid-connect-generic-settings', 'extra_settings' );

		$output = $this->render_settings_page( $settings_page );

		global $wp_settings_sections, $wp_settings_fields;
		unset( $wp_settings_sections['openid-connect-generic-settings'], $wp_settings_fields['openid-connect-generic-settings'] );

		$this->assertStringContainsString( 'data-oidc-tab="section-extra_settings">Extra Settings</a>', $output );
		$this->assertStringContainsString( 'id="extra_field"', $this->get_tab_panel( $output, 'section-extra_settings' ) );
	}

	/**
	 * A section with the same ID as a tab gets its own tab, and never replaces the tab or its settings.
	 *
	 * @group SettingsPageTests
	 */
	public function test_settings_page_section_cannot_replace_tab() {
		$settings_page = $this->create_settings_page();
		add_settings_section( 'connection', 'Other Connection', '__return_false', 'openid-connect-generic-settings' );
		add_settings_field( 'extra_field', 'Extra Field', array( $this, 'print_extra_field' ), 'openid-connect-generic-settings', 'connection' );

		$output = $this->render_settings_page( $settings_page );

		global $wp_settings_sections, $wp_settings_fields;
		unset( $wp_settings_sections['openid-connect-generic-settings'], $wp_settings_fields['openid-connect-generic-settings'] );

		$this->assertStringContainsString( 'id="client_id"', $this->get_tab_panel( $output, 'connection' ) );
		$this->assertStringContainsString( 'id="extra_field"', $this->get_tab_panel( $output, 'section-connection' ) );
	}

	/**
	 * Print the test's extra settings field.
	 *
	 * @return void
	 */
	public function print_extra_field() {
		echo '<input id="extra_field">';
	}

	/**
	 * A field a constant sets is disabled and says which constant sets it, from the same list the plugin reads (#721).
	 *
	 * @group SettingsPageTests
	 */
	public function test_fields_set_by_constants_say_so() {
		$settings      = new OpenID_Connect_Generic_Test_Settings_With_Constants(
			array(
				'OIDC_CLIENT_ID'       => 'constant-id',
				'OIDC_CLIENT_SECRET'   => 'constant-secret',
				'OIDC_ENFORCE_PRIVACY' => 1,
				'OIDC_LOGIN_TYPE'      => 'auto',
			)
		);
		$settings->login_button_icon = '';
		$settings_page               = new OpenID_Connect_Generic_Settings_Page( $settings, $this->createMock( OpenID_Connect_Generic_Option_Logger::class ) );
		$output                      = $this->render_settings_page( $settings_page );

		$this->assertSame( 1, preg_match( '/<input type="text"\s+id="client_id"[^>]*\sdisabled[^>]*>/', $output ) );
		$this->assertSame( 1, preg_match( '/<input type="checkbox"\s+id="enforce_privacy"[^>]*disabled="disabled"/', $output ) );
		$this->assertSame( 1, preg_match( '/<select[^>]*id="login_type"[^>]*\sdisabled/', $output ) );
		foreach ( array( 'OIDC_CLIENT_ID', 'OIDC_CLIENT_SECRET', 'OIDC_ENFORCE_PRIVACY', 'OIDC_LOGIN_TYPE' ) as $constant ) {
			$this->assertStringContainsString( 'Set by the <code>' . $constant . '</code> constant.', $output );
		}
		$this->assertStringNotContainsString( 'constant-secret', $output );

		// Settings no constant sets stay editable.
		$this->assertSame( 0, preg_match( '/<input type="text"\s+id="scope"[^>]*\sdisabled/', $output ) );
		$this->assertStringNotContainsString( 'OIDC_CLIENT_SCOPE', $output );
	}

	/**
	 * Every setting on the page can be set by a constant, except the two that turn off security checks (#517).
	 *
	 * @group SettingsPageTests
	 */
	public function test_every_setting_has_a_constant() {
		$settings_page = $this->create_settings_page();
		$fields        = new ReflectionProperty( OpenID_Connect_Generic_Settings_Page::class, 'settings_fields' );
		$fields->setAccessible( true );
		$constants = ( new OpenID_Connect_Generic_Option_Settings( array() ) )->get_constants();

		$this->assertSame( array( 'no_sslverify', 'allow_internal_idp' ), array_keys( array_diff_key( $fields->getValue( $settings_page ), $constants ) ) );
	}

	/**
	 * The Help panel lists every constant, the values it takes and which are set, never their values (#721).
	 *
	 * @group SettingsPageTests
	 */
	public function test_help_panel_lists_constants() {
		$settings      = new OpenID_Connect_Generic_Test_Settings_With_Constants(
			array(
				'OIDC_CLIENT_ID'     => 'constant-id',
				'OIDC_CLIENT_SECRET' => 'constant-secret',
			)
		);
		$settings_page = new OpenID_Connect_Generic_Settings_Page( $settings, $this->createMock( OpenID_Connect_Generic_Option_Logger::class ) );
		$help          = $settings_page->get_constants_help();

		foreach ( $settings->get_constants() as $constant ) {
			$this->assertStringContainsString( '<code>' . $constant . '</code>', $help );
		}
		$this->assertStringContainsString( '<code>OIDC_HIDE_DISCOVERY_IMPORT</code>', $help );

		$this->assertSame( 1, preg_match( '#<code>OIDC_CLIENT_ID</code></td>\s*<td>Client ID</td>\s*<td>Text</td>\s*<td>Yes</td>#', $help ) );
		$this->assertSame( 1, preg_match( '#<code>OIDC_CLIENT_SCOPE</code></td>.*?<td>&mdash;</td>#s', $help ) );
		$this->assertSame( 1, preg_match( '#<code>OIDC_ENFORCE_PRIVACY</code></td>\s*<td>[^<]+</td>\s*<td>1 or 0</td>#', $help ) );
		$this->assertSame( 1, preg_match( '~<code>OIDC_LOGIN_TYPE</code></td>\s*<td>[^<]+</td>\s*<td>One of <code>\'button\'</code>, <code>\'auto\'</code>~', $help ) );

		$this->assertStringNotContainsString( 'constant-id', $help );
		$this->assertStringNotContainsString( 'constant-secret', $help );
	}

	/**
	 * Saving the page keeps the stored value of settings a constant sets, whatever the form sends (#721).
	 *
	 * @group SettingsPageTests
	 */
	public function test_saving_keeps_stored_values_for_constants() {
		$option = OpenID_Connect_Generic_Option_Settings::OPTION_NAME;
		update_option(
			$option,
			array(
				'client_id'       => 'stored-id',
				'enforce_privacy' => '0',
			)
		);

		$settings      = new OpenID_Connect_Generic_Test_Settings_With_Constants(
			array(
				'OIDC_CLIENT_ID'       => 'constant-id',
				'OIDC_ENFORCE_PRIVACY' => 1,
				'OIDC_CLIENT_SECRET'   => 'constant-secret',
			)
		);
		$settings_page = new OpenID_Connect_Generic_Settings_Page( $settings, $this->createMock( OpenID_Connect_Generic_Option_Logger::class ) );

		// A disabled text field isn't submitted, and a disabled checkbox's hidden field sends the constant's value.
		$saved = $settings_page->sanitize_settings(
			array(
				'enforce_privacy' => '1',
				'scope'           => 'openid email',
			)
		);

		$this->assertSame( 'stored-id', $saved['client_id'] );
		$this->assertSame( '0', $saved['enforce_privacy'] );
		$this->assertArrayNotHasKey( 'client_secret', $saved );
		$this->assertSame( 'openid email', $saved['scope'] );

		delete_option( $option );
	}

	/**
	 * Helper to create settings page instance.
	 *
	 * @param array $values      Saved settings values.
	 * @param bool  $woocommerce Whether WooCommerce is active.
	 *
	 * @return OpenID_Connect_Generic_Settings_Page
	 */
	private function create_settings_page( $values = array(), $woocommerce = true ) {
		$settings = new OpenID_Connect_Generic_Option_Settings( array() );
		foreach ( $values as $key => $value ) {
			$settings->{ $key } = $value;
		}
		$logger = $this->createMock( OpenID_Connect_Generic_Option_Logger::class );
		return new class( $woocommerce, $settings, $logger ) extends OpenID_Connect_Generic_Settings_Page {
			/**
			 * Whether WooCommerce is treated as active.
			 *
			 * @var bool
			 */
			private $woocommerce;

			/**
			 * Set whether WooCommerce is active before the fields, which depend on it, are built.
			 *
			 * @param bool                                   $woocommerce Whether WooCommerce is active.
			 * @param OpenID_Connect_Generic_Option_Settings $settings    The plugin settings.
			 * @param OpenID_Connect_Generic_Option_Logger   $logger      The plugin logger.
			 */
			public function __construct( $woocommerce, $settings, $logger ) {
				$this->woocommerce = $woocommerce;
				parent::__construct( $settings, $logger );
			}

			/**
			 * Whether WooCommerce is active.
			 *
			 * @return bool
			 */
			protected function is_woocommerce_active() {
				return $this->woocommerce;
			}

			/**
			 * WooCommerce's My Account page.
			 *
			 * @return string
			 */
			protected function get_woocommerce_my_account_url() {
				return home_url( '/my-account/' );
			}
		};
	}

	/**
	 * Test that ticked roles are saved, unknown values are dropped, and no ticks saves none.
	 *
	 * @group SettingsPageTests
	 */
	public function test_sanitize_settings_saves_ticked_roles() {
		$settings_page = $this->create_settings_page();

		$saved = $settings_page->sanitize_settings( array( 'password_login_roles' => array( 'editor', 'not-a-role' ) ) );
		$this->assertSame( array( 'editor' ), $saved['password_login_roles'] );

		// Unticked checkboxes are not submitted at all.
		$saved = $settings_page->sanitize_settings( array() );
		$this->assertSame( array(), $saved['password_login_roles'] );

		$saved = $settings_page->sanitize_settings( array( 'password_login_roles' => array( OpenID_Connect_Generic_Login_Form::NO_ROLE ) ) );
		$this->assertSame( array( OpenID_Connect_Generic_Login_Form::NO_ROLE ), $saved['password_login_roles'] );
	}

	/**
	 * Test that the roles checkboxes are grouped in a fieldset and include users with no role.
	 *
	 * @group SettingsPageTests
	 */
	public function test_do_checkboxes_renders_roles_in_a_fieldset() {
		$settings_page = $this->create_settings_page();
		$fields        = $this->call_private_method( $settings_page, 'get_settings_fields' );
		$field         = $fields['password_login_roles'];
		$field['key']  = 'password_login_roles';
		$field['name'] = 'openid_connect_generic_settings[password_login_roles]';

		ob_start();
		$settings_page->do_checkboxes( $field );
		$output = ob_get_clean();

		$this->assertMatchesRegularExpression( '/<fieldset>\s*<legend class="screen-reader-text"><span>Roles Allowed to Use a Password<\/span><\/legend>/', $output );
		$this->assertStringContainsString( 'name="openid_connect_generic_settings[password_login_roles][]"', $output );
		$this->assertStringContainsString( 'value="editor"', $output );
		$this->assertStringContainsString( 'Editor', $output );
		$this->assertStringContainsString( 'value="' . OpenID_Connect_Generic_Login_Form::NO_ROLE . '"', $output );
		$this->assertStringContainsString( 'Users with no role', $output );
	}

	/**
	 * Test that the roles saved on the settings page are the roles loaded back.
	 *
	 * @group SettingsPageTests
	 */
	public function test_saved_roles_load_back_unchanged() {
		$defaults = array( 'password_login_roles' => array( 'subscriber', 'customer' ) );

		foreach ( array( array( 'editor' ), array(), array( 'administrator', 'subscriber' ) ) as $ticked ) {
			$saved = $this->create_settings_page()->sanitize_settings( array( 'password_login_roles' => $ticked ) );
			update_option( OpenID_Connect_Generic_Option_Settings::OPTION_NAME, $saved );

			$settings = new OpenID_Connect_Generic_Option_Settings( $defaults );
			$this->assertSame( $ticked, $settings->password_login_roles );
		}
	}

	/**
	 * Without WooCommerce, WooCommerce Login isn't shown, but its saved value is still submitted so saving keeps it.
	 *
	 * @group SettingsPageTests
	 */
	public function test_woocommerce_login_hidden_without_woocommerce() {
		$settings_page = $this->create_settings_page( array( 'woocommerce_login' => 'end' ), false );
		$output        = $this->render_settings_page( $settings_page );
		$settings      = new OpenID_Connect_Generic_Option_Settings( array() );

		$form = substr( $output, strpos( $output, 'action="options.php"' ) );
		$form = substr( $form, 0, strpos( $form, '</form>' ) );
		$this->assertStringNotContainsString( 'id="woocommerce_login"', $form );
		$this->assertStringNotContainsString( 'WooCommerce Login', $form );
		$this->assertStringContainsString( '<input type="hidden" name="' . esc_attr( $settings->get_option_name() ) . '[woocommerce_login]" value="end">', $form );
	}

	/**
	 * Test that an array posted for a text field isn't saved as an array.
	 *
	 * @group SettingsPageTests
	 */
	public function test_sanitize_settings_ignores_arrays_for_text_fields() {
		$saved = $this->create_settings_page()->sanitize_settings( array( 'client_id' => array( 'x' ) ) );

		$this->assertSame( '', $saved['client_id'] );
	}
	/**
	 * Test that WooCommerce Login is locked and shows the constant's value when OIDC_WOOCOMMERCE_LOGIN is set.
	 *
	 * @group SettingsPageTests
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_woocommerce_login_field_locked_by_constant() {
		update_option( OpenID_Connect_Generic_Option_Settings::OPTION_NAME, array( 'woocommerce_login' => 'end' ) );
		define( 'OIDC_WOOCOMMERCE_LOGIN', 'auto' );

		$settings_page = $this->create_settings_page();
		$fields        = $this->call_private_method( $settings_page, 'get_settings_fields' );
		$field         = $fields['woocommerce_login'];
		$field['key']  = 'woocommerce_login';
		$field['name'] = 'openid_connect_generic_settings[woocommerce_login]';
		$this->assertTrue( $field['disabled'] );

		ob_start();
		$settings_page->do_select( $field );
		$output = ob_get_clean();

		$this->assertMatchesRegularExpression( '/<select\s[^>]*name="openid_connect_generic_settings\[woocommerce_login\]"\s+disabled\s*>/', $output );
		$this->assertMatchesRegularExpression( '/<option value="auto"\s+selected=\'selected\'>/', $output );
	}

	/**
	 * Test that the discovery document import is shown by default.
	 *
	 * @group SettingsPageTests
	 */
	public function test_discovery_import_shown_by_default() {
		$output = $this->render_settings_page( $this->create_settings_page() );

		$this->assertStringContainsString( 'oidc_discovery_url', $output );
	}

	/**
	 * Test that OIDC_HIDE_DISCOVERY_IMPORT hides the discovery document import and ignores a posted import.
	 *
	 * @group SettingsPageTests
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_discovery_import_hidden_by_constant() {
		define( 'OIDC_HIDE_DISCOVERY_IMPORT', true );
		$requested = false;
		add_filter(
			'pre_http_request',
			function ( $response ) use ( &$requested ) {
				$requested = true;
				return $response;
			}
		);
		$_POST['oidc_discovery_submit'] = '1';
		$_POST['oidc_discovery_nonce']  = wp_create_nonce( 'oidc_discovery_import' );
		$_POST['oidc_discovery_url']    = 'https://idp.example.com/.well-known/openid-configuration';

		$output = $this->render_settings_page( $this->create_settings_page() );
		unset( $_POST['oidc_discovery_submit'], $_POST['oidc_discovery_nonce'], $_POST['oidc_discovery_url'] );

		$this->assertStringNotContainsString( 'oidc_discovery_url', $output );
		$this->assertStringNotContainsString( 'Importing a discovery document', $output );
		$this->assertFalse( $requested, 'A posted discovery import is ignored.' );
	}

	/**
	 * Test that the openid-connect-generic-show-discovery-import filter hides the discovery document import.
	 *
	 * @group SettingsPageTests
	 */
	public function test_discovery_import_hidden_by_filter() {
		add_filter( 'openid-connect-generic-show-discovery-import', '__return_false' );
		$output = $this->render_settings_page( $this->create_settings_page() );
		remove_filter( 'openid-connect-generic-show-discovery-import', '__return_false' );

		$this->assertStringNotContainsString( 'oidc_discovery_url', $output );
	}

	/**
	 * Test that the fields for the newer OIDC_* constants are locked when their constants are set.
	 *
	 * @group SettingsPageTests
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_newer_constants_lock_their_fields() {
		$constants = array(
			'login_button_text'      => 'OIDC_LOGIN_BUTTON_TEXT',
			'login_button_icon'      => 'OIDC_LOGIN_BUTTON_ICON',
			'alternate_redirect_uri' => 'OIDC_ALTERNATE_REDIRECT_URI',
			'identity_key'           => 'OIDC_IDENTITY_KEY',
			'identify_with_username' => 'OIDC_IDENTIFY_WITH_USERNAME',
			'email_format'           => 'OIDC_EMAIL_FORMAT',
			'nickname_key'           => 'OIDC_NICKNAME_KEY',
			'displayname_format'     => 'OIDC_DISPLAYNAME_FORMAT',
		);
		define( 'OIDC_LOGIN_BUTTON_TEXT', 'Login with SSO' );
		define( 'OIDC_LOGIN_BUTTON_ICON', 'https://example.com/sso.svg' );
		define( 'OIDC_ALTERNATE_REDIRECT_URI', 0 );
		define( 'OIDC_IDENTITY_KEY', 'unique_name' );
		define( 'OIDC_IDENTIFY_WITH_USERNAME', 1 );
		define( 'OIDC_EMAIL_FORMAT', '{unique_name}' );
		define( 'OIDC_NICKNAME_KEY', 'name' );
		define( 'OIDC_DISPLAYNAME_FORMAT', '{name}' );

		$fields = $this->call_private_method( $this->create_settings_page(), 'get_settings_fields' );

		foreach ( $constants as $key => $constant ) {
			$this->assertTrue( $fields[ $key ]['disabled'], "{$key} is locked." );
			$this->assertSame( $constant, $fields[ $key ]['constant'] );
		}
	}

	/**
	 * The discovery import's messages show on the page, since WordPress prints its settings notices before the import runs.
	 *
	 * @group SettingsPageTests
	 */
	public function test_discovery_import_messages_are_shown() {
		$settings_page = $this->create_settings_page();
		$GLOBALS['plugin_page'] = 'openid-connect-generic-settings';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$settings_page->admin_init();
		$_POST['oidc_discovery_submit'] = '1';
		$_POST['oidc_discovery_url'] = '';
		$_POST['oidc_discovery_nonce'] = wp_create_nonce( 'oidc_discovery_import' );

		ob_start();
		$settings_page->settings_page();
		$output = ob_get_clean();
		unset( $_POST['oidc_discovery_submit'], $_POST['oidc_discovery_url'], $_POST['oidc_discovery_nonce'] );

		$this->assertSame( 1, substr_count( $output, 'Please enter a discovery URL.' ) );
	}


	/**
	 * Fields other plugins add through the settings fields filter still render in the form and save,
	 * both in one of the plugin's sections and in a section of their own.
	 *
	 * @group SettingsPageTests
	 */
	public function test_fields_added_by_filter_render_and_save() {
		$add_fields = function ( $fields ) {
			$fields['extra_in_users'] = array(
				'title'       => 'Extra in Users',
				'description' => 'Added by another plugin.',
				'type'        => 'text',
				'section'     => 'user_settings',
			);
			$fields['extra_own_section'] = array(
				'title'       => 'Extra in its own section',
				'description' => 'Added by another plugin.',
				'type'        => 'text',
				'section'     => 'extra_section',
			);
			return $fields;
		};
		add_filter( 'openid-connect-generic-settings-fields', $add_fields );
		add_settings_section( 'extra_section', 'Extra Section', '__return_null', 'openid-connect-generic-settings' );

		$settings_page = $this->create_settings_page();
		$output = $this->render_settings_page( $settings_page );
		$saved = $settings_page->sanitize_settings(
			array(
				'extra_in_users' => 'kept',
				'extra_own_section' => 'also kept',
			)
		);

		remove_filter( 'openid-connect-generic-settings-fields', $add_fields );
		global $wp_settings_sections;
		unset( $wp_settings_sections['openid-connect-generic-settings']['extra_section'] );

		$this->assertStringContainsString( 'id="extra_in_users"', $this->get_tab_panel( $output, 'users' ) );
		$this->assertStringContainsString( 'data-oidc-tab="section-extra_section"', $output );

		$form = substr( $output, strpos( $output, 'action="options.php"' ) );
		$form = substr( $form, 0, strpos( $form, '</form>' ) );
		$this->assertStringContainsString( 'id="extra_own_section"', $form );

		$this->assertSame( 'kept', $saved['extra_in_users'] );
		$this->assertSame( 'also kept', $saved['extra_own_section'] );
	}

	/**
	 * The URLs are only worked out when the settings page loads, not on every admin request.
	 *
	 * @group SettingsPageTests
	 */
	public function test_url_fields_are_added_only_when_the_settings_page_loads() {
		global $wp_settings_fields;
		$wp_settings_fields = array();
		$settings_page = $this->create_settings_page();

		$settings_page->admin_init();
		$this->assertArrayNotHasKey( 'url_settings', $wp_settings_fields['openid-connect-generic-settings'] ?? array() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'dashboard' );
		$settings_page->admin_menu();
		do_action( 'load-' . get_plugin_page_hookname( 'openid-connect-generic-settings', 'options-general.php' ) );
		set_current_screen( 'front' );

		$this->assertArrayHasKey( 'redirect_uri', $wp_settings_fields['openid-connect-generic-settings']['url_settings'] );
	}
}
