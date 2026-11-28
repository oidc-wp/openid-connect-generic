<?php
/**
 * Class OpenID_Connect_Generic_Login_Form_Test
 *
 * @package   OpenID_Connect_Generic
 */

/**
 * Plugin login form and login button handling class test case.
 */
class OpenID_Connect_Generic_Login_Form_Test extends WP_UnitTestCase {

	/**
	 * Test case setup method.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();
		// Clear any registered shortcodes before each test.
		remove_all_shortcodes();
	}

	/**
	 * Test case cleanup method.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		parent::tearDown();
		remove_all_filters( 'openid-connect-generic-login-button-text' );
		// Printed styles are remembered; start each test with a fresh registry.
		$GLOBALS['wp_styles'] = null;
	}

	/**
	 * Create a test settings stub with specific values.
	 *
	 * @param array $values Settings values to set.
	 * @return object Settings stub.
	 */
	private function create_settings_stub( $values = array() ) {
		$defaults = array(
			'endpoint_login'   => 'https://idp.example.com/authorize',
			'scope'            => 'openid email',
			'client_id'        => 'test-client-id',
			'acr_values'       => '',
			'login_type'       => 'button',
		);

		$settings = array_merge( $defaults, $values );

		// Create anonymous class that acts like the settings object.
		return new class($settings) {
			private $values;

			public function __construct( $values ) {
				$this->values = $values;
			}

			public function __get( $key ) {
				return $this->values[ $key ] ?? null;
			}

			public function __set( $key, $value ) {
				$this->values[ $key ] = $value;
			}
		};
	}

	/**
	 * Test that shortcode is registered during plugin initialization.
	 *
	 * @group LoginFormTests
	 */
	public function test_shortcode_is_registered() {
		$settings = $this->createMock( OpenID_Connect_Generic_Option_Settings::class );
		$settings->login_type = 'button';

		$client_wrapper = $this->createMock( OpenID_Connect_Generic_Client_Wrapper::class );
		$client = $this->createMock( OpenID_Connect_Generic_Client::class );

		// Register should add the shortcode.
		OpenID_Connect_Generic_Login_Form::register( $settings, $client_wrapper, $client );

		$this->assertTrue( shortcode_exists( 'openid_connect_generic_login_button' ) );
	}

	/**
	 * Test that shortcode attributes are passed to authentication URL builder.
	 *
	 * @group LoginFormTests
	 */
	public function test_shortcode_attributes_passed_to_authentication_url() {
		$settings = $this->create_settings_stub( array(
			'endpoint_login' => 'https://idp.example.com/authorize',
			'scope'          => 'openid email',
			'client_id'      => 'default-client-id',
		) );

		$client = $this->createMock( OpenID_Connect_Generic_Client::class );
		$client->method( 'get_redirect_uri' )->willReturn( 'https://site.example.com/callback' );

		$client_wrapper = $this->createMock( OpenID_Connect_Generic_Client_Wrapper::class );
		$client_wrapper->method( 'get_redirect_to' )->willReturn( '/dashboard' );

		// Critical: Verify get_authentication_url is called with merged attributes.
		$client_wrapper->expects( $this->once() )
			->method( 'get_authentication_url' )
			->with( $this->callback( function( $atts ) {
				// Verify custom attributes override defaults.
				// Note: button_text is NOT passed to get_authentication_url, only used for rendering.
				return $atts['client_id'] === 'custom-client-id'
					&& $atts['scope'] === 'openid profile'
					&& $atts['endpoint_login'] === 'https://idp.example.com/authorize'
					&& $atts['redirect_uri'] === 'https://site.example.com/callback'
					&& $atts['redirect_to'] === '/dashboard';
			} ) )
			->willReturn( 'https://idp.example.com/authorize?client_id=custom-client-id' );

		OpenID_Connect_Generic_Login_Form::register( $settings, $client_wrapper, $client );

		// Execute shortcode with custom attributes.
		do_shortcode( '[openid_connect_generic_login_button button_text="Custom Login" client_id="custom-client-id" scope="openid profile"]' );
	}

	/**
	 * Test that custom button text from shortcode attribute is rendered.
	 *
	 * @group LoginFormTests
	 */
	public function test_custom_button_text_renders_in_output() {
		$settings = $this->createMock( OpenID_Connect_Generic_Option_Settings::class );
		$settings->endpoint_login = 'https://idp.example.com/authorize';
		$settings->scope = 'openid';
		$settings->client_id = 'test-client';
		$settings->acr_values = '';
		$settings->login_type = 'button';

		$client = $this->createMock( OpenID_Connect_Generic_Client::class );
		$client->method( 'get_redirect_uri' )->willReturn( 'https://site.example.com/callback' );

		$client_wrapper = $this->createMock( OpenID_Connect_Generic_Client_Wrapper::class );
		$client_wrapper->method( 'get_redirect_to' )->willReturn( '' );
		$client_wrapper->method( 'get_authentication_url' )->willReturn( 'https://idp.example.com/authorize' );

		OpenID_Connect_Generic_Login_Form::register( $settings, $client_wrapper, $client );

		$output = do_shortcode( '[openid_connect_generic_login_button button_text="Sign In With SSO"]' );

		$this->assertStringContainsString( 'Sign In With SSO', $output );
		$this->assertStringNotContainsString( 'Login with OpenID Connect', $output );
	}

	/**
	 * Test XSS protection on button text.
	 *
	 * @group LoginFormTests
	 */
	public function test_button_text_xss_protection() {
		$settings = $this->createMock( OpenID_Connect_Generic_Option_Settings::class );
		$settings->endpoint_login = 'https://idp.example.com/authorize';
		$settings->scope = 'openid';
		$settings->client_id = 'test-client';
		$settings->acr_values = '';
		$settings->login_type = 'button';

		$client = $this->createMock( OpenID_Connect_Generic_Client::class );
		$client->method( 'get_redirect_uri' )->willReturn( 'https://site.example.com/callback' );

		$client_wrapper = $this->createMock( OpenID_Connect_Generic_Client_Wrapper::class );
		$client_wrapper->method( 'get_redirect_to' )->willReturn( '' );
		$client_wrapper->method( 'get_authentication_url' )->willReturn( 'https://idp.example.com/authorize' );

		OpenID_Connect_Generic_Login_Form::register( $settings, $client_wrapper, $client );

		$output = do_shortcode( '[openid_connect_generic_login_button button_text="<script>alert(1)</script>Click"]' );

		// Malicious script tag should be escaped.
		$this->assertStringNotContainsString( '<script>', $output );
		$this->assertStringContainsString( '&lt;script&gt;', $output );
		$this->assertStringContainsString( 'Click', $output );
	}

	/**
	 * Test that authentication URL is escaped in HTML output.
	 *
	 * @group LoginFormTests
	 */
	public function test_authentication_url_escaping() {
		$settings = $this->createMock( OpenID_Connect_Generic_Option_Settings::class );
		$settings->endpoint_login = 'https://idp.example.com/authorize';
		$settings->scope = 'openid';
		$settings->client_id = 'test-client';
		$settings->acr_values = '';
		$settings->login_type = 'button';

		$client = $this->createMock( OpenID_Connect_Generic_Client::class );
		$client->method( 'get_redirect_uri' )->willReturn( 'https://site.example.com/callback' );

		$client_wrapper = $this->createMock( OpenID_Connect_Generic_Client_Wrapper::class );
		$client_wrapper->method( 'get_redirect_to' )->willReturn( '' );
		$client_wrapper->method( 'get_authentication_url' )
			->willReturn( 'https://idp.example.com/authorize?client_id=test&redirect_uri=https://site.example.com/callback&scope=openid' );

		OpenID_Connect_Generic_Login_Form::register( $settings, $client_wrapper, $client );

		$output = do_shortcode( '[openid_connect_generic_login_button]' );

		// Extract the href value.
		preg_match( '/href="([^"]+)"/', $output, $matches );
		$this->assertNotEmpty( $matches, 'href attribute should be present' );

		$href_value = $matches[1];

		// The URL is escaped for an HTML attribute: no bare ampersands.
		$this->assertStringContainsString( 'https://idp.example.com/authorize', $href_value );
		$this->assertStringContainsString( 'client_id=test&#038;redirect_uri=', $href_value );
		$this->assertDoesNotMatchRegularExpression( '/&(?!#038;)/', $href_value );
	}

	/**
	 * Test that button text filter is applied correctly.
	 *
	 * @group LoginFormTests
	 */
	public function test_button_text_filter_is_applied() {
		$settings = $this->createMock( OpenID_Connect_Generic_Option_Settings::class );
		$settings->endpoint_login = 'https://idp.example.com/authorize';
		$settings->scope = 'openid';
		$settings->client_id = 'test-client';
		$settings->acr_values = '';
		$settings->login_type = 'button';

		$client = $this->createMock( OpenID_Connect_Generic_Client::class );
		$client->method( 'get_redirect_uri' )->willReturn( 'https://site.example.com/callback' );

		$client_wrapper = $this->createMock( OpenID_Connect_Generic_Client_Wrapper::class );
		$client_wrapper->method( 'get_redirect_to' )->willReturn( '' );
		$client_wrapper->method( 'get_authentication_url' )->willReturn( 'https://idp.example.com/authorize' );

		// Add filter that should modify button text.
		add_filter( 'openid-connect-generic-login-button-text', function( $text ) {
			return 'Filtered: ' . $text;
		} );

		OpenID_Connect_Generic_Login_Form::register( $settings, $client_wrapper, $client );

		$output = do_shortcode( '[openid_connect_generic_login_button button_text="Original Text"]' );

		$this->assertStringContainsString( 'Filtered: Original Text', $output );
		$this->assertStringNotContainsString( '>Original Text<', $output );
	}

	/**
	 * Test button renders with valid HTML structure.
	 *
	 * @group LoginFormTests
	 */
	public function test_button_html_structure() {
		$settings = $this->createMock( OpenID_Connect_Generic_Option_Settings::class );
		$settings->endpoint_login = 'https://idp.example.com/authorize';
		$settings->scope = 'openid';
		$settings->client_id = 'test-client';
		$settings->acr_values = '';
		$settings->login_type = 'button';

		$client = $this->createMock( OpenID_Connect_Generic_Client::class );
		$client->method( 'get_redirect_uri' )->willReturn( 'https://site.example.com/callback' );

		$client_wrapper = $this->createMock( OpenID_Connect_Generic_Client_Wrapper::class );
		$client_wrapper->method( 'get_redirect_to' )->willReturn( '' );
		$client_wrapper->method( 'get_authentication_url' )->willReturn( 'https://idp.example.com/authorize' );

		OpenID_Connect_Generic_Login_Form::register( $settings, $client_wrapper, $client );

		$output = do_shortcode( '[openid_connect_generic_login_button]' );

		// Verify essential HTML structure.
		$this->assertMatchesRegularExpression( '/<div[^>]*class="[^"]*openid-connect-login-button[^"]*"/', $output, 'Should have wrapper div with class' );
		$this->assertMatchesRegularExpression( '/<a[^>]*class="[^"]*button button-large[^"]*"/', $output, 'Should have link with button classes' );
		$this->assertMatchesRegularExpression( '/<a[^>]*href="https:\/\/[^"]+"/', $output, 'Should have href with https URL' );
	}

	/**
	 * Test that default settings are used when no shortcode attributes provided.
	 *
	 * @group LoginFormTests
	 */
	public function test_defaults_from_settings_are_used() {
		$settings = $this->create_settings_stub( array(
			'endpoint_login' => 'https://default-idp.example.com/authorize',
			'scope'          => 'openid email profile',
			'client_id'      => 'default-client-123',
			'acr_values'     => 'test-acr',
		) );

		$client = $this->createMock( OpenID_Connect_Generic_Client::class );
		$client->method( 'get_redirect_uri' )->willReturn( 'https://site.example.com/wp-admin' );

		$client_wrapper = $this->createMock( OpenID_Connect_Generic_Client_Wrapper::class );
		$client_wrapper->method( 'get_redirect_to' )->willReturn( '/wp-admin/profile.php' );

		// Verify defaults from settings are passed.
		$client_wrapper->expects( $this->once() )
			->method( 'get_authentication_url' )
			->with( $this->callback( function( $atts ) {
				return $atts['endpoint_login'] === 'https://default-idp.example.com/authorize'
					&& $atts['scope'] === 'openid email profile'
					&& $atts['client_id'] === 'default-client-123'
					&& $atts['redirect_uri'] === 'https://site.example.com/wp-admin'
					&& $atts['redirect_to'] === '/wp-admin/profile.php'
					&& $atts['acr_values'] === 'test-acr';
			} ) )
			->willReturn( 'https://default-idp.example.com/authorize' );

		OpenID_Connect_Generic_Login_Form::register( $settings, $client_wrapper, $client );

		do_shortcode( '[openid_connect_generic_login_button]' );
	}

	/**
	 * Test that the button icon from settings is rendered before the text.
	 *
	 * @group LoginFormTests
	 */
	public function test_button_icon_from_settings_renders_in_output() {
		$settings = $this->create_settings_stub( array(
			'login_button_icon' => 'https://site.example.com/icon.svg',
		) );

		$client = $this->createMock( OpenID_Connect_Generic_Client::class );
		$client->method( 'get_redirect_uri' )->willReturn( 'https://site.example.com/callback' );

		$client_wrapper = $this->createMock( OpenID_Connect_Generic_Client_Wrapper::class );
		$client_wrapper->method( 'get_redirect_to' )->willReturn( '' );
		$client_wrapper->method( 'get_authentication_url' )->willReturn( 'https://idp.example.com/authorize' );

		// Only the plugin's footer output is under test; core's wp_footer callbacks emit deprecation notices.
		remove_all_actions( 'wp_footer' );
		OpenID_Connect_Generic_Login_Form::register( $settings, $client_wrapper, $client );

		$output = do_shortcode( '[openid_connect_generic_login_button button_text="Sign In"]' );

		$this->assertMatchesRegularExpression( '/<a[^>]*><span class="openid-connect-login-button-icon" aria-hidden="true"><\/span>Sign In<\/a>/', $output );

		ob_start();
		do_action( 'wp_footer' );
		$styles = ob_get_clean();

		$this->assertStringContainsString( 'mask:url("https://site.example.com/icon.svg") center/contain no-repeat', $styles );
		$this->assertStringContainsString( 'background-color:currentColor', $styles );
	}

	/**
	 * Test that no icon is rendered when none is configured.
	 *
	 * @group LoginFormTests
	 */
	public function test_no_button_icon_by_default() {
		$settings = $this->create_settings_stub();

		$client = $this->createMock( OpenID_Connect_Generic_Client::class );
		$client->method( 'get_redirect_uri' )->willReturn( 'https://site.example.com/callback' );

		$client_wrapper = $this->createMock( OpenID_Connect_Generic_Client_Wrapper::class );
		$client_wrapper->method( 'get_redirect_to' )->willReturn( '' );
		$client_wrapper->method( 'get_authentication_url' )->willReturn( 'https://idp.example.com/authorize' );

		// Only the plugin's footer output is under test; core's wp_footer callbacks emit deprecation notices.
		remove_all_actions( 'wp_footer' );
		OpenID_Connect_Generic_Login_Form::register( $settings, $client_wrapper, $client );

		$output = do_shortcode( '[openid_connect_generic_login_button]' );

		$this->assertStringNotContainsString( 'openid-connect-login-button-icon', $output );

		ob_start();
		do_action( 'wp_footer' );
		$this->assertStringNotContainsString( 'openid-connect-login-button-icon', ob_get_clean() );
	}

	/**
	 * Test that the button icon URL cannot break out of the CSS.
	 *
	 * @group LoginFormTests
	 */
	public function test_button_icon_url_escaping() {
		$settings = $this->create_settings_stub( array(
			'login_button_icon' => 'https://site.example.com/x.svg");}body{display:none',
		) );

		$client = $this->createMock( OpenID_Connect_Generic_Client::class );
		$client->method( 'get_redirect_uri' )->willReturn( 'https://site.example.com/callback' );

		$client_wrapper = $this->createMock( OpenID_Connect_Generic_Client_Wrapper::class );
		$client_wrapper->method( 'get_redirect_to' )->willReturn( '' );
		$client_wrapper->method( 'get_authentication_url' )->willReturn( 'https://idp.example.com/authorize' );

		// Only the plugin's footer output is under test; core's wp_footer callbacks emit deprecation notices.
		remove_all_actions( 'wp_footer' );
		OpenID_Connect_Generic_Login_Form::register( $settings, $client_wrapper, $client );

		do_shortcode( '[openid_connect_generic_login_button]' );

		ob_start();
		do_action( 'wp_footer' );
		$styles = ob_get_clean();

		// Quotes are removed from the URL, so it cannot break out of the CSS url() value.
		$this->assertStringNotContainsString( '");}', $styles );
	}

	/**
	 * Test where the login button appears for each login type.
	 *
	 * @group LoginFormTests
	 *
	 * @dataProvider login_type_provider
	 *
	 * @param string $login_type        The login type setting.
	 * @param bool   $button_on_login   Whether wp-login.php shows the button.
	 */
	public function test_login_type_controls_login_page_button( $login_type, $button_on_login ) {
		$settings = $this->create_settings_stub( array( 'login_type' => $login_type ) );

		$client = $this->createMock( OpenID_Connect_Generic_Client::class );
		$client->method( 'get_redirect_uri' )->willReturn( 'https://site.example.com/callback' );

		$client_wrapper = $this->createMock( OpenID_Connect_Generic_Client_Wrapper::class );
		$client_wrapper->method( 'get_redirect_to' )->willReturn( '' );
		$client_wrapper->method( 'get_authentication_url' )->willReturn( 'https://idp.example.com/authorize' );

		$login_form = new OpenID_Connect_Generic_Login_Form( $settings, $client_wrapper, $client );

		$login_page = $login_form->handle_login_page( '' );
		if ( $button_on_login ) {
			$this->assertStringContainsString( 'openid-connect-login-button', $login_page );
		} else {
			$this->assertStringNotContainsString( 'openid-connect-login-button', $login_page );
		}

		// The shortcode button works for every login type.
		$this->assertStringContainsString( 'openid-connect-login-button', $login_form->make_login_button() );
	}

	/**
	 * Data provider for test_login_type_controls_login_page_button.
	 *
	 * @return array
	 */
	public function login_type_provider() {
		return array(
			'button'    => array( 'button', true ),
			'shortcode' => array( 'shortcode', false ),
		);
	}

	/**
	 * Test that register() instantiates the class it is called on, so a
	 * subclass can change the login form without re-registering its hooks.
	 *
	 * @group LoginFormTests
	 */
	public function test_register_instantiates_subclass() {
		$settings = $this->create_settings_stub();
		$client_wrapper = $this->createMock( OpenID_Connect_Generic_Client_Wrapper::class );
		$client = $this->createMock( OpenID_Connect_Generic_Client::class );

		OpenID_Connect_Generic_Login_Form_Test_Subclass::register( $settings, $client_wrapper, $client );

		global $shortcode_tags;
		$callback = $shortcode_tags['openid_connect_generic_login_button'];
		$this->assertInstanceOf( OpenID_Connect_Generic_Login_Form_Test_Subclass::class, $callback[0] );
		$this->assertSame( 'subclass button', do_shortcode( '[openid_connect_generic_login_button]' ) );
	}

	/**
	 * Test that remove_login_form() prints a script that removes the login form.
	 *
	 * @group LoginFormTests
	 */
	public function test_remove_login_form_prints_script() {
		$login_form = new OpenID_Connect_Generic_Login_Form(
			$this->create_settings_stub(),
			$this->createMock( OpenID_Connect_Generic_Client_Wrapper::class ),
			$this->createMock( OpenID_Connect_Generic_Client::class )
		);

		ob_start();
		$login_form->remove_login_form();
		$output = ob_get_clean();

		$this->assertMatchesRegularExpression( '/^<script[^>]*>.*getElementById\("user_login"\)\.form.*<\/script>\s*$/s', $output );
	}

}

/**
 * A login form subclass, as a plugin extending this one would write it.
 */
class OpenID_Connect_Generic_Login_Form_Test_Subclass extends OpenID_Connect_Generic_Login_Form {

	/**
	 * Replace the login button.
	 *
	 * @param array $atts Shortcode attributes.
	 *
	 * @return string
	 */
	public function make_login_button( $atts = array() ) {
		return 'subclass button';
	}
}
