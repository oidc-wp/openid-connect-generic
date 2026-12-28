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
	 * Read one of the plugin's asset files, so tests can check the rules it ships.
	 *
	 * @param string $path Path under assets/.
	 * @return string
	 */
	private function read_asset( $path ) {
		return (string) file_get_contents( dirname( __DIR__, 3 ) . '/assets/' . $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file in a test.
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

			public function __isset( $key ) {
				return isset( $this->values[ $key ] );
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
		$client_wrapper->method( 'sanitize_shortcode_atts' )->willReturnArgument( 0 );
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
		$client_wrapper->method( 'sanitize_shortcode_atts' )->willReturnArgument( 0 );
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
		$client_wrapper->method( 'sanitize_shortcode_atts' )->willReturnArgument( 0 );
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
		$client_wrapper->method( 'sanitize_shortcode_atts' )->willReturnArgument( 0 );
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
		$client_wrapper->method( 'sanitize_shortcode_atts' )->willReturnArgument( 0 );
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
		$client_wrapper->method( 'sanitize_shortcode_atts' )->willReturnArgument( 0 );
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
		$client_wrapper->method( 'sanitize_shortcode_atts' )->willReturnArgument( 0 );
		$client_wrapper->method( 'get_redirect_to' )->willReturn( '' );
		$client_wrapper->method( 'get_authentication_url' )->willReturn( 'https://idp.example.com/authorize' );

		OpenID_Connect_Generic_Login_Form::register( $settings, $client_wrapper, $client );

		$output = do_shortcode( '[openid_connect_generic_login_button]' );

		// Verify essential HTML structure.
		$this->assertMatchesRegularExpression( '/<div[^>]*class="[^"]*openid-connect-login-button[^"]*"/', $output, 'Should have wrapper div with class' );
		$this->assertStringContainsString( 'class="openid-connect-generic--login-button openid-connect-login-button"', $output, 'Wrapper keeps the deprecated class next to the new one' );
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
		$client_wrapper->method( 'sanitize_shortcode_atts' )->willReturnArgument( 0 );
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
		$client_wrapper->method( 'sanitize_shortcode_atts' )->willReturnArgument( 0 );
		$client_wrapper->method( 'get_redirect_to' )->willReturn( '' );
		$client_wrapper->method( 'get_authentication_url' )->willReturn( 'https://idp.example.com/authorize' );

		// Only the plugin's footer output is under test; core's wp_footer callbacks emit deprecation notices.
		remove_all_actions( 'wp_footer' );
		OpenID_Connect_Generic_Login_Form::register( $settings, $client_wrapper, $client );

		$output = do_shortcode( '[openid_connect_generic_login_button button_text="Sign In"]' );

		$this->assertMatchesRegularExpression( '/<a[^>]*><span class="openid-connect-generic--login-button-icon openid-connect-login-button-icon" aria-hidden="true"><\/span>Sign In<\/a>/', $output );

		ob_start();
		do_action( 'wp_footer' );
		$styles = ob_get_clean();

		$this->assertStringContainsString( 'mask:url("https://site.example.com/icon.svg") center/contain no-repeat', $styles );
		$this->assertMatchesRegularExpression( '/<link[^>]+id=[\'"]daggerhart-openid-connect-generic-login-button-icon-css[\'"][^>]+assets\/css\/login-button-icon\.css/', $styles, 'Static icon styles load from the stylesheet' );
		$css = $this->read_asset( 'css/login-button-icon.css' );
		$this->assertStringContainsString( 'background-color: currentColor', $css );
		$this->assertMatchesRegularExpression( '/\.openid-connect-login-button-icon,\s*(\/\*[^*]*\*\/\s*)?\.openid-connect-generic--login-button-icon \{/', $css, 'Deprecated class keeps the icon styles' );
		$this->assertStringContainsString( '.openid-connect-login-button-icon,.openid-connect-generic--login-button-icon{-webkit-mask:', $styles, 'Deprecated class keeps the icon mask' );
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
		$client_wrapper->method( 'sanitize_shortcode_atts' )->willReturnArgument( 0 );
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
		$client_wrapper->method( 'sanitize_shortcode_atts' )->willReturnArgument( 0 );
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
		$client_wrapper->method( 'sanitize_shortcode_atts' )->willReturnArgument( 0 );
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
	 * Create a login form instance for testing its methods directly.
	 *
	 * @param array $values Settings values to set.
	 * @return OpenID_Connect_Generic_Login_Form
	 */
	private function create_login_form( $values = array() ) {
		return new OpenID_Connect_Generic_Login_Form(
			$this->create_settings_stub( $values ),
			$this->createMock( OpenID_Connect_Generic_Client_Wrapper::class ),
			$this->createMock( OpenID_Connect_Generic_Client::class )
		);
	}

	/**
	 * Test that password logins are not filtered by default.
	 *
	 * @group LoginFormTests
	 */
	public function test_password_login_allowed_by_default() {
		OpenID_Connect_Generic_Login_Form::register(
			$this->create_settings_stub(),
			$this->createMock( OpenID_Connect_Generic_Client_Wrapper::class ),
			$this->createMock( OpenID_Connect_Generic_Client::class )
		);

		$callbacks = $GLOBALS['wp_filter']['authenticate']->callbacks[30] ?? array();
		$this->assertStringNotContainsString( 'block_password_login', implode( ',', array_keys( $callbacks ) ) );
	}

	/**
	 * Test that roles not allowed a password are blocked, using the button text.
	 *
	 * @group LoginFormTests
	 */
	public function test_password_login_blocked_for_roles() {
		$login_form = $this->create_login_form(
			array(
				'password_login'       => 'roles',
				'password_login_roles' => array( 'subscriber', 'customer' ),
				'login_button_text'    => 'Log in with SSO',
			)
		);
		$editor     = self::factory()->user->create_and_get( array( 'role' => 'editor' ) );
		$subscriber = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );

		$result = $login_form->block_password_login( $editor );
		$this->assertWPError( $result );
		$this->assertSame( 'password-login-blocked', $result->get_error_code() );
		$this->assertStringContainsString( '"Log in with SSO"', $result->get_error_message() );

		$this->assertSame( $subscriber, $login_form->block_password_login( $subscriber ) );
	}

	/**
	 * Test that only users linked to the identity provider are blocked.
	 *
	 * @group LoginFormTests
	 */
	public function test_password_login_blocked_for_linked_users() {
		$login_form = $this->create_login_form( array( 'password_login' => 'linked' ) );
		$linked     = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		$unlinked   = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );
		update_user_option( $linked->ID, 'openid-connect-generic-subject-identity', 'idp-user-1', true );

		$this->assertWPError( $login_form->block_password_login( $linked ) );
		$this->assertSame( $unlinked, $login_form->block_password_login( $unlinked ) );
	}

	/**
	 * Test that failed logins are passed through unchanged, unless they name a blocked user.
	 *
	 * @group LoginFormTests
	 */
	public function test_password_login_passes_through_errors() {
		$login_form = $this->create_login_form(
			array(
				'password_login'       => 'roles',
				'password_login_roles' => array( 'subscriber' ),
			)
		);
		$error      = new WP_Error( 'incorrect_password', 'Wrong password.' );
		$editor     = self::factory()->user->create_and_get( array( 'role' => 'editor' ) );
		$subscriber = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );

		$this->assertSame( $error, $login_form->block_password_login( $error ) );
		$this->assertSame( $error, $login_form->block_password_login( $error, $subscriber->user_login ) );
		$this->assertSame( $error, $login_form->block_password_login( $error, 'no-such-user' ) );
		$this->assertNull( $login_form->block_password_login( null ) );

		// A blocked user gets the same answer whether or not the password was right.
		$result = $login_form->block_password_login( $error, $editor->user_login );
		$this->assertWPError( $result );
		$this->assertSame( 'password-login-blocked', $result->get_error_code() );
	}

	/**
	 * Test that a blocked user gets the same error for a right and a wrong password,
	 * by user name and by email, so the error doesn't confirm a guessed password.
	 *
	 * @group LoginFormTests
	 */
	public function test_password_login_hides_whether_the_password_was_right() {
		OpenID_Connect_Generic_Login_Form::register(
			$this->create_settings_stub(
				array(
					'password_login'       => 'roles',
					'password_login_roles' => array( 'subscriber' ),
				)
			),
			$this->createMock( OpenID_Connect_Generic_Client_Wrapper::class ),
			$this->createMock( OpenID_Connect_Generic_Client::class )
		);
		$admin = self::factory()->user->create_and_get(
			array(
				'role'       => 'administrator',
				'user_pass'  => 'real-password',
				'user_email' => 'blocked-admin@example.com',
			)
		);

		$right = wp_authenticate( $admin->user_login, 'real-password' );
		$this->assertWPError( $right );
		$this->assertSame( 'password-login-blocked', $right->get_error_code() );

		foreach ( array( $admin->user_login, $admin->user_email ) as $username ) {
			foreach ( array( 'real-password', 'wrong-password' ) as $password ) {
				$result = wp_authenticate( $username, $password );
				$this->assertWPError( $result, "$username / $password" );
				$this->assertSame( $right->get_error_codes(), $result->get_error_codes(), "$username / $password" );
				$this->assertSame( $right->get_error_message(), $result->get_error_message(), "$username / $password" );
			}
		}
	}

	/**
	 * Test that users who may use a password, and unknown users, still get WordPress's own errors.
	 *
	 * @group LoginFormTests
	 */
	public function test_password_login_keeps_errors_for_other_users() {
		OpenID_Connect_Generic_Login_Form::register(
			$this->create_settings_stub(
				array(
					'password_login'       => 'roles',
					'password_login_roles' => array( 'subscriber' ),
				)
			),
			$this->createMock( OpenID_Connect_Generic_Client_Wrapper::class ),
			$this->createMock( OpenID_Connect_Generic_Client::class )
		);
		$subscriber = self::factory()->user->create_and_get(
			array(
				'role'      => 'subscriber',
				'user_pass' => 'real-password',
			)
		);

		$this->assertSame( 'incorrect_password', wp_authenticate( $subscriber->user_login, 'wrong-password' )->get_error_code() );
		$this->assertSame( 'invalid_username', wp_authenticate( 'no-such-user', 'wrong-password' )->get_error_code() );
		$this->assertSame( 'invalid_email', wp_authenticate( 'no-such-user@example.com', 'wrong-password' )->get_error_code() );
		$this->assertSame( $subscriber->ID, wp_authenticate( $subscriber->user_login, 'real-password' )->ID );
	}

	/**
	 * Register the login form with password logins blocked for every role but subscriber,
	 * and allow Application Passwords on this request as if it were an API request.
	 *
	 * @return void
	 */
	private function register_password_login_with_application_passwords() {
		add_filter( 'wp_is_application_passwords_available', '__return_true' );
		add_filter( 'application_password_is_api_request', '__return_true' );

		OpenID_Connect_Generic_Login_Form::register(
			$this->create_settings_stub(
				array(
					'password_login'       => 'roles',
					'password_login_roles' => array( 'subscriber' ),
				)
			),
			$this->createMock( OpenID_Connect_Generic_Client_Wrapper::class ),
			$this->createMock( OpenID_Connect_Generic_Client::class )
		);
	}

	/**
	 * Create a user with a known password and an Application Password.
	 *
	 * @param string $role The user's role.
	 *
	 * @return array The user, and their Application Password.
	 */
	private function create_user_with_application_password( $role ) {
		$user = self::factory()->user->create_and_get(
			array(
				'role'      => $role,
				'user_pass' => 'real-password',
			)
		);

		list( $application_password ) = WP_Application_Passwords::create_new_application_password( $user->ID, array( 'name' => 'Test' ) );

		return array( $user, $application_password );
	}

	/**
	 * Test that a blocked user can still use their own Application Password.
	 *
	 * @group LoginFormTests
	 */
	public function test_password_login_allows_application_passwords() {
		$this->register_password_login_with_application_passwords();
		list( $admin, $application_password ) = $this->create_user_with_application_password( 'administrator' );

		$this->assertWPError( wp_authenticate( $admin->user_login, 'real-password' ) );

		$result = wp_authenticate( $admin->user_login, $application_password );
		$this->assertInstanceOf( WP_User::class, $result );
		$this->assertSame( $admin->ID, $result->ID );
	}

	/**
	 * Test that one user's Application Password login doesn't let a later password login
	 * in the same request skip the block, as with XML-RPC system.multicall.
	 *
	 * @group LoginFormTests
	 */
	public function test_password_login_application_password_exemption_is_per_login() {
		$this->register_password_login_with_application_passwords();
		list( $subscriber, $subscriber_application_password ) = $this->create_user_with_application_password( 'subscriber' );
		list( $admin, $admin_application_password )           = $this->create_user_with_application_password( 'administrator' );

		// Another user's Application Password login first.
		$this->assertInstanceOf( WP_User::class, wp_authenticate( $subscriber->user_login, $subscriber_application_password ) );
		$result = wp_authenticate( $admin->user_login, 'real-password' );
		$this->assertWPError( $result );
		$this->assertSame( 'password-login-blocked', $result->get_error_code() );

		// The blocked user's own Application Password login first.
		$this->assertInstanceOf( WP_User::class, wp_authenticate( $admin->user_login, $admin_application_password ) );
		$this->assertWPError( wp_authenticate( $admin->user_login, 'real-password' ) );
	}

	/**
	 * Test that ticking a role allows it to use a password, and no ticked roles blocks everyone.
	 *
	 * @group LoginFormTests
	 */
	public function test_password_login_allowed_roles_are_configurable() {
		$editor = self::factory()->user->create_and_get( array( 'role' => 'editor' ) );

		$allow_editors = $this->create_login_form(
			array(
				'password_login'       => 'roles',
				'password_login_roles' => array( 'subscriber', 'editor' ),
			)
		);
		$this->assertSame( $editor, $allow_editors->block_password_login( $editor ) );

		$allow_none = $this->create_login_form(
			array(
				'password_login'       => 'roles',
				'password_login_roles' => array(),
			)
		);
		$this->assertWPError( $allow_none->block_password_login( $editor ) );
	}

	/**
	 * Test that users with no role are blocked unless "Users with no role" is ticked.
	 *
	 * @group LoginFormTests
	 */
	public function test_password_login_users_with_no_role() {
		$no_role = self::factory()->user->create_and_get( array( 'role' => '' ) );
		$this->assertSame( array(), $no_role->roles );

		$block_no_role = $this->create_login_form(
			array(
				'password_login'       => 'roles',
				'password_login_roles' => array( 'subscriber' ),
			)
		);
		$this->assertWPError( $block_no_role->block_password_login( $no_role ) );
		$this->assertWPError( $block_no_role->block_password_reset( true, $no_role->ID ) );

		$allow_no_role = $this->create_login_form(
			array(
				'password_login'       => 'roles',
				'password_login_roles' => array( 'subscriber', OpenID_Connect_Generic_Login_Form::NO_ROLE ),
			)
		);
		$this->assertSame( $no_role, $allow_no_role->block_password_login( $no_role ) );
	}

	/**
	 * Test that password resets are left alone by default.
	 *
	 * @group LoginFormTests
	 */
	public function test_password_reset_allowed_by_default() {
		OpenID_Connect_Generic_Login_Form::register(
			$this->create_settings_stub(),
			$this->createMock( OpenID_Connect_Generic_Client_Wrapper::class ),
			$this->createMock( OpenID_Connect_Generic_Client::class )
		);
		$editor = self::factory()->user->create_and_get( array( 'role' => 'editor' ) );

		$this->assertIsString( get_password_reset_key( $editor ) );
	}

	/**
	 * Test that users who can't log in with a password can't reset it either.
	 *
	 * @group LoginFormTests
	 */
	public function test_password_reset_blocked_for_roles() {
		OpenID_Connect_Generic_Login_Form::register(
			$this->create_settings_stub(
				array(
					'password_login'       => 'roles',
					'password_login_roles' => array( 'subscriber' ),
					'login_button_text'    => 'Log in with SSO',
				)
			),
			$this->createMock( OpenID_Connect_Generic_Client_Wrapper::class ),
			$this->createMock( OpenID_Connect_Generic_Client::class )
		);
		$editor     = self::factory()->user->create_and_get( array( 'role' => 'editor' ) );
		$subscriber = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );

		$result = get_password_reset_key( $editor );
		$this->assertWPError( $result );
		$this->assertSame( 'password-reset-blocked', $result->get_error_code() );
		$this->assertStringContainsString( '"Log in with SSO"', $result->get_error_message() );

		$this->assertIsString( get_password_reset_key( $subscriber ) );
	}

	/**
	 * Test that only users linked to the identity provider can't reset their password.
	 *
	 * @group LoginFormTests
	 */
	public function test_password_reset_blocked_for_linked_users() {
		$login_form = $this->create_login_form( array( 'password_login' => 'linked' ) );
		$linked     = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		$unlinked   = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );
		update_user_option( $linked->ID, 'openid-connect-generic-subject-identity', 'idp-user-1', true );

		$this->assertWPError( $login_form->block_password_reset( true, $linked->ID ) );
		$this->assertTrue( $login_form->block_password_reset( true, $unlinked->ID ) );
	}

	/**
	 * Test that a password reset already refused by WordPress or another plugin stays refused.
	 *
	 * @group LoginFormTests
	 */
	public function test_password_reset_passes_through_earlier_refusals() {
		$login_form = $this->create_login_form(
			array(
				'password_login'       => 'roles',
				'password_login_roles' => array(),
			)
		);
		$editor     = self::factory()->user->create_and_get( array( 'role' => 'editor' ) );
		$error      = new WP_Error( 'no_password_reset', 'Not allowed.' );

		$this->assertFalse( $login_form->block_password_reset( false, $editor->ID ) );
		$this->assertSame( $error, $login_form->block_password_reset( $error, $editor->ID ) );
		$this->assertTrue( $login_form->block_password_reset( true, 0 ) );
	}

	/**
	 * Test that an unknown Password Login value, such as a typo in OIDC_PASSWORD_LOGIN, blocks nobody.
	 *
	 * @group LoginFormTests
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_password_login_unknown_value_blocks_nobody() {
		define( 'OIDC_PASSWORD_LOGIN', 'Roles' );
		$settings = new OpenID_Connect_Generic_Option_Settings(
			array(
				'password_login'       => '',
				'password_login_roles' => array( 'subscriber' ),
			)
		);
		$this->assertSame( 'Roles', $settings->password_login );

		OpenID_Connect_Generic_Login_Form::register(
			$settings,
			$this->createMock( OpenID_Connect_Generic_Client_Wrapper::class ),
			$this->createMock( OpenID_Connect_Generic_Client::class )
		);
		$callbacks = $GLOBALS['wp_filter']['authenticate']->callbacks[30] ?? array();
		$this->assertStringNotContainsString( 'block_password_login', implode( ',', array_keys( $callbacks ) ) );

		$editor = self::factory()->user->create_and_get(
			array(
				'role'      => 'editor',
				'user_pass' => 'real-password',
			)
		);

		$this->assertInstanceOf( WP_User::class, wp_authenticate( $editor->user_login, 'real-password' ) );
		$this->assertIsString( get_password_reset_key( $editor ) );

		// Calling the checks directly with an unknown value blocks nobody either.
		$login_form = $this->create_login_form(
			array(
				'password_login'       => 'Roles',
				'password_login_roles' => array(),
			)
		);
		$this->assertSame( $editor, $login_form->block_password_login( $editor ) );
		$this->assertTrue( $login_form->block_password_reset( true, $editor->ID ) );
	}
	/**
	 * Test that the login button is added to the top of the WooCommerce login form.
	 *
	 * @group LoginFormTests
	 */
	public function test_woocommerce_login_at_start() {
		$settings = $this->create_settings_stub( array(
			'woocommerce_login' => 'start',
		) );

		OpenID_Connect_Generic_Login_Form::register( $settings, $this->create_woocommerce_client_wrapper(), $this->createMock( OpenID_Connect_Generic_Client::class ) );

		ob_start();
		do_action( 'woocommerce_login_form_start' );
		$output = ob_get_clean();

		$this->assertStringContainsString( 'openid-connect-login-button', $output );
		$this->assertStringContainsString( 'class="openid-connect-generic--woocommerce-login', $output, 'Targetable WooCommerce class' );
		$this->assertMatchesRegularExpression( '/openid-connect-login-button.*openid-connect-generic--login-divider/s', $output, 'Divider should be under the button' );
		$this->assertFalse( has_action( 'woocommerce_login_form_end' ) );
	}

	/**
	 * Test that the login button is added to the bottom of the WooCommerce login form.
	 *
	 * @group LoginFormTests
	 */
	public function test_woocommerce_login_at_end() {
		$settings = $this->create_settings_stub( array(
			'woocommerce_login' => 'end',
			'login_button_icon' => '',
		) );

		// Only the plugin's footer output is under test; core's wp_footer callbacks emit deprecation notices.
		remove_all_actions( 'wp_footer' );
		OpenID_Connect_Generic_Login_Form::register( $settings, $this->create_woocommerce_client_wrapper(), $this->createMock( OpenID_Connect_Generic_Client::class ) );

		ob_start();
		do_action( 'woocommerce_login_form_end' );
		$output = ob_get_clean();

		$this->assertStringContainsString( 'openid-connect-login-button', $output );
		$this->assertStringContainsString( 'class="openid-connect-generic--woocommerce-login', $output, 'Targetable WooCommerce class' );
		$this->assertMatchesRegularExpression( '/openid-connect-generic--login-divider.*openid-connect-login-button/s', $output, 'Divider should be above the button' );

		ob_start();
		do_action( 'wp_footer' );
		$styles = ob_get_clean();
		$css = $this->read_asset( 'css/login-woocommerce.css' );
		$this->assertStringContainsString( '.openid-connect-generic--login-divider', $css );
		$this->assertStringContainsString( ':where(.openid-connect-generic--woocommerce-login) :where(.button)', $css, 'Default button styles' );
		// WordPress versions differ in how they quote the attribute.
		$this->assertMatchesRegularExpression( '/<link[^>]+id=[\'"]daggerhart-openid-connect-generic-login-woocommerce-css[\'"][^>]+assets\/css\/login-woocommerce\.css/', $styles, 'Printed through the styles API' );
		$this->assertFalse( has_action( 'woocommerce_login_form_start' ) );
	}

	/**
	 * Test that WooCommerce auto login redirects My Account instead of adding the button.
	 *
	 * @group LoginFormTests
	 */
	public function test_woocommerce_auto_login_registers_redirect_instead_of_button() {
		$settings = $this->create_settings_stub( array(
			'woocommerce_login' => 'auto',
		) );

		OpenID_Connect_Generic_Login_Form::register( $settings, $this->create_woocommerce_client_wrapper(), $this->createMock( OpenID_Connect_Generic_Client::class ) );

		$this->assertNotFalse( has_action( 'template_redirect' ) );
		$this->assertNotFalse( has_filter( 'woocommerce_logout_default_redirect_url' ) );
		$this->assertFalse( has_action( 'woocommerce_login_form_start' ) );
		$this->assertFalse( has_action( 'woocommerce_login_form_end' ) );
	}

	/**
	 * Test that the login button is not added to the WooCommerce login form by default.
	 *
	 * @group LoginFormTests
	 */
	public function test_no_woocommerce_login_by_default() {
		$settings = $this->create_settings_stub( array(
			'woocommerce_login' => '',
		) );

		OpenID_Connect_Generic_Login_Form::register( $settings, $this->create_woocommerce_client_wrapper(), $this->createMock( OpenID_Connect_Generic_Client::class ) );

		$this->assertFalse( has_action( 'woocommerce_login_form_start' ) );
		$this->assertFalse( has_action( 'woocommerce_login_form_end' ) );
	}

	/**
	 * Define test versions of the WooCommerce functions the plugin uses.
	 *
	 * WooCommerce isn't loaded in the tests, so tests that call this run in a separate
	 * process. Each function reads its answer from $GLOBALS['oidc_test_woocommerce'].
	 *
	 * @param array $values The page the test is on: 'account_page' (bool) and 'endpoint' (string).
	 *
	 * @return void
	 */
	private function define_woocommerce_functions( $values = array() ) {
		$GLOBALS['oidc_test_woocommerce'] = array_merge(
			array(
				'account_page' => true,
				'endpoint'     => '',
			),
			$values
		);

		if ( ! function_exists( 'is_account_page' ) ) {
			/**
			 * Test version of WooCommerce's is_account_page().
			 *
			 * @return bool
			 */
			function is_account_page() {
				return $GLOBALS['oidc_test_woocommerce']['account_page'];
			}
		}

		if ( ! function_exists( 'is_wc_endpoint_url' ) ) {
			/**
			 * Test version of WooCommerce's is_wc_endpoint_url().
			 *
			 * @param string|false $endpoint The endpoint to check.
			 *
			 * @return bool
			 */
			function is_wc_endpoint_url( $endpoint = false ) {
				return $endpoint === $GLOBALS['oidc_test_woocommerce']['endpoint'];
			}
		}

		if ( ! function_exists( 'wc_get_page_permalink' ) ) {
			/**
			 * Test version of WooCommerce's wc_get_page_permalink().
			 *
			 * @param string $page The page slug.
			 *
			 * @return string
			 */
			function wc_get_page_permalink( $page ) {
				return 'myaccount' === $page ? home_url( '/my-account/' ) : home_url( '/' );
			}
		}

		if ( ! function_exists( 'wc_get_checkout_url' ) ) {
			/**
			 * Test version of WooCommerce's wc_get_checkout_url().
			 *
			 * @return string
			 */
			function wc_get_checkout_url() {
				return home_url( '/checkout/' );
			}
		}
	}

	/**
	 * Create a client wrapper whose login URL shows the page the user returns to.
	 *
	 * @return OpenID_Connect_Generic_Client_Wrapper
	 */
	private function create_woocommerce_client_wrapper() {
		$client_wrapper = $this->createMock( OpenID_Connect_Generic_Client_Wrapper::class );
		$client_wrapper->method( 'sanitize_shortcode_atts' )->willReturnArgument( 0 );
		$client_wrapper->method( 'get_redirect_to' )->willReturn( '' );
		$client_wrapper->method( 'get_authentication_url' )->willReturnCallback(
			function ( $atts = array() ) {
				return 'https://idp.example.com/authorize?redirect_to=' . rawurlencode( $atts['redirect_to'] ?? '' );
			}
		);
		return $client_wrapper;
	}

	/**
	 * Create a login form with WooCommerce Auto Login.
	 *
	 * @return OpenID_Connect_Generic_Login_Form
	 */
	private function create_woocommerce_auto_login_form() {
		return new OpenID_Connect_Generic_Login_Form(
			$this->create_settings_stub( array( 'woocommerce_login' => 'auto' ) ),
			$this->create_woocommerce_client_wrapper(),
			$this->createMock( OpenID_Connect_Generic_Client::class )
		);
	}

	/**
	 * Run the WooCommerce Auto Login redirect and return where it redirected to, or null.
	 *
	 * @param OpenID_Connect_Generic_Login_Form $login_form The login form.
	 *
	 * @return string|null
	 */
	private function get_woocommerce_auto_redirect( $login_form ) {
		// Stop at the redirect, before the exit.
		$stop = function ( $location ) {
			throw new RuntimeException( $location );
		};
		add_filter( 'wp_redirect', $stop );

		try {
			$login_form->handle_redirect_woocommerce_auto();
			return null;
		} catch ( RuntimeException $redirect ) {
			return $redirect->getMessage();
		} finally {
			remove_filter( 'wp_redirect', $stop );
		}
	}

	/**
	 * Test that a logged out visit to My Account goes to the identity provider and back to My Account.
	 *
	 * @group LoginFormTests
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_woocommerce_auto_login_redirects_my_account() {
		$this->define_woocommerce_functions();
		$_SERVER['REQUEST_METHOD'] = 'GET';

		$this->assertSame(
			'https://idp.example.com/authorize?redirect_to=' . rawurlencode( home_url( '/my-account/' ) ),
			$this->get_woocommerce_auto_redirect( $this->create_woocommerce_auto_login_form() )
		);
	}

	/**
	 * Test that WooCommerce Auto Login leaves other pages, lost password, form posts and logged in users alone.
	 *
	 * @group LoginFormTests
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_woocommerce_auto_login_does_not_redirect() {
		$this->define_woocommerce_functions();
		$login_form = $this->create_woocommerce_auto_login_form();
		$_SERVER['REQUEST_METHOD'] = 'GET';

		$GLOBALS['oidc_test_woocommerce']['account_page'] = false;
		$this->assertNull( $this->get_woocommerce_auto_redirect( $login_form ), 'Other pages' );
		$GLOBALS['oidc_test_woocommerce']['account_page'] = true;

		$GLOBALS['oidc_test_woocommerce']['endpoint'] = 'lost-password';
		$this->assertNull( $this->get_woocommerce_auto_redirect( $login_form ), 'Lost password' );
		$GLOBALS['oidc_test_woocommerce']['endpoint'] = '';

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$this->assertNull( $this->get_woocommerce_auto_redirect( $login_form ), 'Form posts' );
		$_SERVER['REQUEST_METHOD'] = 'GET';

		wp_set_current_user( self::factory()->user->create() );
		$this->assertNull( $this->get_woocommerce_auto_redirect( $login_form ), 'Logged in users' );
	}

	/**
	 * Test that logging out of My Account with WooCommerce Auto Login goes to the home page.
	 *
	 * @group LoginFormTests
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_woocommerce_auto_login_logout_goes_home() {
		$this->define_woocommerce_functions();
		$login_form = $this->create_woocommerce_auto_login_form();

		$this->assertSame( home_url( '/' ), $login_form->woocommerce_logout_redirect_url( home_url( '/my-account/' ) ) );
		$this->assertSame( home_url( '/shop/' ), $login_form->woocommerce_logout_redirect_url( home_url( '/shop/' ) ), 'Other logout redirects are left alone' );
	}

	/**
	 * Test that WooCommerce Auto Login shows only the login button on checkout, returning to checkout.
	 *
	 * @group LoginFormTests
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_woocommerce_auto_login_checkout_shows_button_only() {
		$this->define_woocommerce_functions();
		update_option( 'woocommerce_enable_checkout_login_reminder', 'yes' );
		OpenID_Connect_Generic_Login_Form::register(
			$this->create_settings_stub( array( 'woocommerce_login' => 'auto' ) ),
			$this->create_woocommerce_client_wrapper(),
			$this->createMock( OpenID_Connect_Generic_Client::class )
		);

		// WooCommerce's checkout login form, which the button replaces.
		add_action( 'woocommerce_before_checkout_form', 'woocommerce_checkout_login_form', 10 );
		if ( ! function_exists( 'woocommerce_checkout_login_form' ) ) {
			/**
			 * Test version of WooCommerce's checkout login form.
			 *
			 * @return void
			 */
			function woocommerce_checkout_login_form() {
				echo '<form class="woocommerce-form-login">';
			}
		}

		ob_start();
		do_action( 'woocommerce_before_checkout_form' );
		$output = ob_get_clean();

		$this->assertStringContainsString( 'openid-connect-login-button', $output );
		$this->assertStringContainsString( 'class="openid-connect-generic--woocommerce-login', $output, 'Targetable WooCommerce class' );
		$this->assertStringContainsString( rawurlencode( home_url( '/checkout/' ) ), $output, 'Returns to checkout' );
		$this->assertStringNotContainsString( 'woocommerce-form-login', $output, 'No username or password fields' );

		// Without WooCommerce's checkout login reminder, neither the form nor the button is shown.
		update_option( 'woocommerce_enable_checkout_login_reminder', 'no' );
		add_action( 'woocommerce_before_checkout_form', 'woocommerce_checkout_login_form', 10 );
		ob_start();
		do_action( 'woocommerce_before_checkout_form' );
		$this->assertSame( '', ob_get_clean() );
	}

	/**
	 * Test that WooCommerce Auto Login returns to the redirect_to the checkout block's "Log in" link sets.
	 *
	 * @group LoginFormTests
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_woocommerce_auto_login_honours_redirect_to() {
		$this->define_woocommerce_functions();
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_GET['redirect_to']       = home_url( '/checkout/' );

		$this->assertSame(
			'https://idp.example.com/authorize?redirect_to=' . rawurlencode( home_url( '/checkout/' ) ),
			$this->get_woocommerce_auto_redirect( $this->create_woocommerce_auto_login_form() )
		);
	}

	/**
	 * Test that WooCommerce Auto Login returns to the My Account endpoint that was asked for.
	 *
	 * An off-site redirect_to is ignored.
	 *
	 * @group LoginFormTests
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_woocommerce_auto_login_returns_to_requested_endpoint() {
		global $wp;

		$this->define_woocommerce_functions( array( 'endpoint' => 'view-order' ) );
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_GET                      = array(
			'redirect_to' => 'https://evil.example.com/',
			'utm_source'  => 'order email',
		);
		$wp->request               = 'my-account/view-order/123';

		$this->assertSame(
			'https://idp.example.com/authorize?redirect_to=' . rawurlencode( home_url( '/my-account/view-order/123/?utm_source=order+email' ) ),
			$this->get_woocommerce_auto_redirect( $this->create_woocommerce_auto_login_form() )
		);
	}

	/**
	 * Test that a checkout page left behind by a deactivated WooCommerce still renders.
	 *
	 * @group LoginFormTests
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_checkout_block_is_unchanged_without_woocommerce() {
		$this->assertFalse( function_exists( 'wc_get_checkout_url' ), 'WooCommerce is not loaded' );
		update_option( 'woocommerce_enable_checkout_login_reminder', 'yes' );
		OpenID_Connect_Generic_Login_Form::register(
			$this->create_settings_stub( array( 'woocommerce_login' => 'auto' ) ),
			$this->create_woocommerce_client_wrapper(),
			$this->createMock( OpenID_Connect_Generic_Client::class )
		);
		$block = '<div class="wp-block-woocommerce-checkout"></div>';

		$this->assertSame( $block, apply_filters( 'render_block_woocommerce/checkout', $block ) );
	}

	/**
	 * Test that WooCommerce Auto Login adds the login button above the checkout block.
	 *
	 * @group LoginFormTests
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_woocommerce_auto_login_checkout_block_shows_button() {
		$this->define_woocommerce_functions();
		update_option( 'woocommerce_enable_checkout_login_reminder', 'yes' );
		// Only the plugin's footer output is under test; core's wp_footer callbacks emit deprecation notices.
		remove_all_actions( 'wp_footer' );
		OpenID_Connect_Generic_Login_Form::register(
			$this->create_settings_stub(
				array(
					'woocommerce_login' => 'auto',
					'login_button_icon' => '',
				)
			),
			$this->create_woocommerce_client_wrapper(),
			$this->createMock( OpenID_Connect_Generic_Client::class )
		);
		$block = '<div class="wp-block-woocommerce-checkout"></div>';

		$output = apply_filters( 'render_block_woocommerce/checkout', $block );

		$this->assertMatchesRegularExpression( '/openid-connect-login-button.*wp-block-woocommerce-checkout/s', $output, 'Button above the block' );
		$this->assertStringContainsString( 'class="openid-connect-generic--woocommerce-login', $output, 'Targetable WooCommerce class' );
		$this->assertStringContainsString( rawurlencode( home_url( '/checkout/' ) ), $output, 'Returns to checkout' );

		ob_start();
		do_action( 'wp_footer' );
		$styles = ob_get_clean();
		$css = $this->read_asset( 'css/login-woocommerce.css' );
		$this->assertStringContainsString( ':where(.openid-connect-generic--woocommerce-login) :where(.button)', $css, 'Default button styles' );
		// WordPress versions differ in how they quote the attribute.
		$this->assertMatchesRegularExpression( '/<link[^>]+id=[\'"]daggerhart-openid-connect-generic-login-woocommerce-css[\'"][^>]+assets\/css\/login-woocommerce\.css/', $styles, 'Printed through the styles API' );
		$this->assertMatchesRegularExpression( '/\.openid-connect-generic--checkout-login \.openid-connect-generic--login-button \{\s*text-align: left !important;/', $css, 'Checkout button left aligned' );

		// Without WooCommerce's checkout login reminder, the block is unchanged.
		update_option( 'woocommerce_enable_checkout_login_reminder', 'no' );
		$this->assertSame( $block, apply_filters( 'render_block_woocommerce/checkout', $block ) );

		// Logged in users see the block unchanged.
		update_option( 'woocommerce_enable_checkout_login_reminder', 'yes' );
		wp_set_current_user( self::factory()->user->create() );
		$this->assertSame( $block, apply_filters( 'render_block_woocommerce/checkout', $block ) );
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
		$client_wrapper->method( 'sanitize_shortcode_atts' )->willReturnArgument( 0 );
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

	/**
	 * Create a login form whose button can render, with a fixed authentication URL.
	 *
	 * @param array $values Settings values to set.
	 * @return OpenID_Connect_Generic_Login_Form
	 */
	private function create_button_login_form( $values = array() ) {
		$client = $this->createMock( OpenID_Connect_Generic_Client::class );
		$client->method( 'get_redirect_uri' )->willReturn( 'https://site.example.com/callback' );

		$client_wrapper = $this->createMock( OpenID_Connect_Generic_Client_Wrapper::class );
		$client_wrapper->method( 'sanitize_shortcode_atts' )->willReturnArgument( 0 );
		$client_wrapper->method( 'get_redirect_to' )->willReturn( '' );
		$client_wrapper->method( 'get_authentication_url' )->willReturn( 'https://idp.example.com/authorize' );

		return new OpenID_Connect_Generic_Login_Form( $this->create_settings_stub( $values ), $client_wrapper, $client );
	}

	/**
	 * Add a button text filter that records what it receives and returns its own text.
	 *
	 * @param array $received Collects the arguments of each call.
	 * @return void
	 */
	private function filter_button_text( &$received ) {
		add_filter(
			'openid-connect-generic-login-button-text',
			function () use ( &$received ) {
				$received[] = func_get_args();
				return 'Filtered button text';
			},
			10,
			5
		);
	}

	/**
	 * Test the shortcode passes its button_text attribute, and only that, to the button text filter.
	 *
	 * @group LoginFormTests
	 */
	public function test_button_text_filter_receives_shortcode_text() {
		$received = array();
		$this->filter_button_text( $received );
		OpenID_Connect_Generic_Login_Form::register( $this->create_settings_stub(), $this->create_woocommerce_client_wrapper(), $this->createMock( OpenID_Connect_Generic_Client::class ) );

		$output = do_shortcode( '[openid_connect_generic_login_button button_text="Shortcode text"]' );

		$this->assertSame( array( array( 'Shortcode text' ) ), $received );
		$this->assertStringContainsString( '>Filtered button text</a>', $output );
	}

	/**
	 * Test the button text filter receives the setting's text when the shortcode has no button_text.
	 *
	 * @group LoginFormTests
	 */
	public function test_button_text_filter_receives_setting_text() {
		$received = array();
		$this->filter_button_text( $received );
		OpenID_Connect_Generic_Login_Form::register( $this->create_settings_stub( array( 'login_button_text' => 'Setting text' ) ), $this->create_woocommerce_client_wrapper(), $this->createMock( OpenID_Connect_Generic_Client::class ) );

		do_shortcode( '[openid_connect_generic_login_button]' );

		$this->assertSame( array( array( 'Setting text' ) ), $received );
	}

	/**
	 * An expired session is shown as information, with the plugin's own text, and other codes as errors (#320).
	 *
	 * @testWith ["button"]
	 *           ["auto"]
	 *
	 * @group LoginFormTests
	 *
	 * @param string $login_type The login type setting.
	 */
	public function test_login_page_explains_expired_session( $login_type ) {
		$login_form = $this->create_button_login_form( array( 'login_type' => $login_type ) );
		$_GET['message'] = 'Text from the address';

		$_GET['login-error'] = 'session-expired';
		$expired = $login_form->handle_login_page( '' );
		$_GET['login-error'] = 'invalid_grant';
		$error = $login_form->handle_login_page( '' );
		unset( $_GET['login-error'], $_GET['message'] );

		$this->assertStringContainsString( 'Your session has expired. Please log in again.', $expired );
		$this->assertStringNotContainsString( 'ERROR', $expired );
		$this->assertStringNotContainsString( 'session-expired', $expired );
		$this->assertStringNotContainsString( 'Text from the address', $expired );
		$this->assertStringContainsString( 'openid-connect-login-button', $expired, 'The login button is still shown.' );

		$this->assertStringContainsString( 'ERROR (invalid_grant)', $error );
		$this->assertStringContainsString( 'Text from the address', $error );
	}

	/**
	 * Test the button text filter's result is the button text on the wp-login.php form.
	 *
	 * @group LoginFormTests
	 */
	public function test_button_text_filter_applies_to_login_page() {
		$received = array();
		$this->filter_button_text( $received );
		$login_form = $this->create_button_login_form( array( 'login_button_text' => 'Setting text' ) );

		$output = $login_form->handle_login_page( '' );

		$this->assertSame( array( array( 'Setting text' ) ), $received );
		$this->assertStringContainsString( '>Filtered button text</a>', $output );
	}

	/**
	 * Test the button text filter's result is the button text in the WooCommerce login form.
	 *
	 * @group LoginFormTests
	 */
	public function test_button_text_filter_applies_to_woocommerce_login() {
		$received = array();
		$this->filter_button_text( $received );
		$settings = $this->create_settings_stub( array( 'woocommerce_login' => 'start', 'login_button_text' => 'Setting text' ) );
		OpenID_Connect_Generic_Login_Form::register( $settings, $this->create_woocommerce_client_wrapper(), $this->createMock( OpenID_Connect_Generic_Client::class ) );

		ob_start();
		do_action( 'woocommerce_login_form_start' );
		$output = ob_get_clean();

		$this->assertSame( array( array( 'Setting text' ) ), $received );
		$this->assertStringContainsString( '>Filtered button text</a>', $output );
	}

	/**
	 * Test the exact button markup, with and without an icon, so moving it into a template can be checked byte for byte.
	 *
	 * @group LoginFormTests
	 */
	public function test_button_markup_is_unchanged() {
		$login_form = $this->create_button_login_form( array( 'login_button_text' => 'Log <in> & "go"' ) );

		$this->assertSame(
			'<div class="openid-connect-generic--login-button openid-connect-login-button" style="margin: 1em 0; text-align: center;">' . "\n" .
			"\t" . '<a class="button button-large" rel="nofollow" href="https://idp.example.com/authorize">Log &lt;in&gt; &amp; &quot;go&quot;</a>' . "\n" .
			'</div>',
			$login_form->make_login_button()
		);

		$login_form = $this->create_button_login_form( array( 'login_button_icon' => 'https://site.example.com/icon.svg' ) );

		$this->assertSame(
			'<div class="openid-connect-generic--login-button openid-connect-login-button" style="margin: 1em 0; text-align: center;">' . "\n" .
			"\t" . '<a class="button button-large" rel="nofollow" href="https://idp.example.com/authorize"><span class="openid-connect-generic--login-button-icon openid-connect-login-button-icon" aria-hidden="true"></span>Login with OpenID Connect</a>' . "\n" .
			'</div>',
			$login_form->make_login_button()
		);
	}

	/**
	 * Register the login form and render the shortcode with the given attributes.
	 *
	 * @param string $attributes Shortcode attributes, as written in content.
	 * @return string
	 */
	private function render_shortcode( $attributes = '' ) {
		OpenID_Connect_Generic_Login_Form::register( $this->create_settings_stub(), $this->create_woocommerce_client_wrapper(), $this->createMock( OpenID_Connect_Generic_Client::class ) );
		return do_shortcode( '[openid_connect_generic_login_button' . $attributes . ']' );
	}

	/**
	 * Test the shortcode shows the button to logged out visitors by default.
	 *
	 * @group LoginFormTests
	 */
	public function test_shortcode_shows_button_to_logged_out_visitors() {
		wp_set_current_user( 0 );

		$this->assertStringContainsString( 'openid-connect-login-button', $this->render_shortcode() );
		$this->assertStringContainsString( 'openid-connect-login-button', $this->render_shortcode( ' show_to="everyone"' ) );
	}

	/**
	 * Test the shortcode hides the button from logged in users by default, and the button text filter doesn't run.
	 *
	 * @group LoginFormTests
	 */
	public function test_shortcode_hides_button_from_logged_in_users_by_default() {
		wp_set_current_user( self::factory()->user->create() );
		$received = array();
		$this->filter_button_text( $received );

		$this->assertSame( '', $this->render_shortcode() );
		$this->assertSame( '', $this->render_shortcode( ' show_to="logged-out"' ) );
		$this->assertSame( '', $this->render_shortcode( ' show_to="Logged-Out"' ), 'Letter case is ignored' );
		$this->assertSame( '', $this->render_shortcode( ' show_to=" logged-out "' ), 'Surrounding spaces are ignored' );
		$this->assertSame( array(), $received, 'Nothing is rendered, so the button text is not filtered.' );
	}

	/**
	 * Test show_to="everyone" shows the button to logged in users.
	 *
	 * @group LoginFormTests
	 */
	public function test_shortcode_show_to_everyone_shows_button_to_logged_in_users() {
		wp_set_current_user( self::factory()->user->create() );

		$this->assertStringContainsString( 'openid-connect-login-button', $this->render_shortcode( ' show_to="everyone"' ) );
	}

	/**
	 * Test an unknown show_to value shows the button, so a typo never hides it.
	 *
	 * @group LoginFormTests
	 */
	public function test_shortcode_unknown_show_to_shows_button() {
		wp_set_current_user( self::factory()->user->create() );

		$this->assertStringContainsString( 'openid-connect-login-button', $this->render_shortcode( ' show_to="logged_out"' ) );
		$this->assertStringContainsString( 'openid-connect-login-button', $this->render_shortcode( ' show_to=""' ) );
	}

	/**
	 * Test show_to applies to the shortcode only: the other placements and direct calls still render for logged in users.
	 *
	 * @group LoginFormTests
	 */
	public function test_show_to_applies_to_shortcode_only() {
		wp_set_current_user( self::factory()->user->create() );
		$login_form = $this->create_button_login_form();

		$this->assertStringContainsString( 'openid-connect-login-button', $login_form->make_login_button(), 'Direct calls' );
		$this->assertStringContainsString( 'openid-connect-login-button', $login_form->handle_login_page( '' ), 'wp-login.php' );

		ob_start();
		$login_form->print_login_button();
		$this->assertStringContainsString( 'openid-connect-login-button', ob_get_clean(), 'WooCommerce' );
	}

	/**
	 * Test the shortcode attributes filter can show the button to logged in users on every shortcode, and sees the shortcode's default.
	 *
	 * @group LoginFormTests
	 */
	public function test_shortcode_attributes_filter_can_set_show_to() {
		wp_set_current_user( self::factory()->user->create() );
		$seen = array();
		$callback = function ( $out ) use ( &$seen ) {
			$seen[] = $out['show_to'];
			$out['show_to'] = 'everyone';
			return $out;
		};
		add_filter( 'shortcode_atts_openid_connect_generic_login_button', $callback );

		$this->assertStringContainsString( 'openid-connect-login-button', $this->render_shortcode() );
		$this->assertStringContainsString( 'openid-connect-login-button', $this->render_shortcode( ' show_to="logged-out"' ) );
		$this->assertSame( array( 'logged-out', 'logged-out' ), $seen );

		remove_filter( 'shortcode_atts_openid_connect_generic_login_button', $callback );
	}

	/**
	 * Test the shortcode attributes filter runs once per shortcode.
	 *
	 * @group LoginFormTests
	 */
	public function test_shortcode_attributes_filter_runs_once() {
		$calls = 0;
		$callback = function ( $out ) use ( &$calls ) {
			$calls++;
			return $out;
		};
		add_filter( 'shortcode_atts_openid_connect_generic_login_button', $callback );

		$this->render_shortcode();

		$this->assertSame( 1, $calls );
		remove_filter( 'shortcode_atts_openid_connect_generic_login_button', $callback );
	}

	/**
	 * Test a subclass that replaces make_login_button() decides visibility itself, as it decides the rest of the button.
	 *
	 * @group LoginFormTests
	 */
	public function test_subclass_button_replaces_show_to() {
		wp_set_current_user( self::factory()->user->create() );
		OpenID_Connect_Generic_Login_Form_Test_Subclass::register( $this->create_settings_stub(), $this->createMock( OpenID_Connect_Generic_Client_Wrapper::class ), $this->createMock( OpenID_Connect_Generic_Client::class ) );

		$this->assertSame( 'subclass button', do_shortcode( '[openid_connect_generic_login_button]' ) );
	}

	/**
	 * Test a button text filter that returns a non-string still renders, as text.
	 *
	 * @group LoginFormTests
	 */
	public function test_button_text_filter_non_string_result() {
		$login_form = $this->create_button_login_form();

		add_filter( 'openid-connect-generic-login-button-text', fn () => 42 );
		$this->assertStringContainsString( '">42</a>', $login_form->make_login_button() );
		remove_all_filters( 'openid-connect-generic-login-button-text' );

		add_filter( 'openid-connect-generic-login-button-text', '__return_null' );
		$this->assertStringContainsString( '"></a>', $login_form->make_login_button() );
	}

	/**
	 * Run the Auto Login redirect for a request, and report what it did.
	 *
	 * @param array  $settings Settings values.
	 * @param array  $get      The request's query arguments.
	 * @param array  $post     The request's form fields.
	 * @param string $pagenow  The WordPress screen being requested.
	 *
	 * @return string The identity provider URL it redirected to, 'form-removed' when it hid the login form, or 'none'.
	 */
	private function run_auto_login_redirect( $settings, $get = array(), $post = array(), $pagenow = 'wp-login.php' ) {
		$client_wrapper = $this->createMock( OpenID_Connect_Generic_Client_Wrapper::class );
		$client_wrapper->method( 'get_authentication_url' )->willReturn( 'https://idp.example.com/authorize' );
		$login_form = new OpenID_Connect_Generic_Login_Form( $this->create_settings_stub( $settings ), $client_wrapper, $this->createMock( OpenID_Connect_Generic_Client::class ) );

		$saved = array( $GLOBALS['pagenow'] ?? null, $_GET, $_POST );
		$GLOBALS['pagenow'] = $pagenow;
		$_GET = $get;
		$_POST = $post;

		// Stop at the redirect, before the exit.
		$stop = function ( $location ) {
			throw new RuntimeException( $location );
		};
		add_filter( 'wp_redirect', $stop );

		try {
			$login_form->handle_redirect_login_type_auto();
			return false !== has_action( 'login_footer', array( $login_form, 'remove_login_form' ) ) ? 'form-removed' : 'none';
		} catch ( RuntimeException $redirect ) {
			return $redirect->getMessage();
		} finally {
			remove_filter( 'wp_redirect', $stop );
			list( $GLOBALS['pagenow'], $_GET, $_POST ) = $saved;
			if ( null === $GLOBALS['pagenow'] ) {
				unset( $GLOBALS['pagenow'] );
			}
		}
	}

	/**
	 * Requests and what the Auto Login redirect does with each.
	 *
	 * @return array
	 */
	public function auto_login_redirect_provider() {
		$idp = 'https://idp.example.com/authorize';
		$auto = array( 'login_type' => 'auto' );
		$button = array( 'login_type' => 'button' );

		return array(
			'auto, login screen'                  => array( $auto, array(), array(), 'wp-login.php', $idp ),
			'auto, action login'                  => array( $auto, array( 'action' => 'login' ), array(), 'wp-login.php', $idp ),
			'auto, lost password'                 => array( $auto, array( 'action' => 'lostpassword' ), array(), 'wp-login.php', $idp ),
			'auto, reset password'                => array( $auto, array( 'action' => 'rp' ), array(), 'wp-login.php', $idp ),
			'auto, another plugin action'         => array( $auto, array( 'action' => 'validate_2fa' ), array(), 'wp-login.php', $idp ),
			'auto, logout'                        => array( $auto, array( 'action' => 'logout' ), array(), 'wp-login.php', 'none' ),
			'auto, post password'                 => array( $auto, array( 'action' => 'postpass' ), array(), 'wp-login.php', 'none' ),
			'auto, login form submit'             => array( $auto, array(), array( 'wp-submit' => 'Log In' ), 'wp-login.php', 'none' ),
			'auto, login error'                   => array( $auto, array( 'login-error' => 'bad' ), array(), 'wp-login.php', 'form-removed' ),
			'auto, stored state start'            => array( $auto, array( OpenID_Connect_Generic_Client_Wrapper::LOGIN_START_QUERY_VAR => 'abc' ), array(), 'wp-login.php', 'none' ),
			'auto, another screen'                => array( $auto, array(), array(), 'index.php', 'none' ),
			'button, login screen'                => array( $button, array(), array(), 'wp-login.php', 'none' ),
			'button, force redirect'              => array( $button, array( 'force_redirect' => '1' ), array(), 'wp-login.php', $idp ),
			'button, force redirect, logout'      => array( $button, array( 'force_redirect' => '1', 'action' => 'logout' ), array(), 'wp-login.php', 'none' ),
			'button, force redirect, login error' => array( $button, array( 'force_redirect' => '1', 'login-error' => 'bad' ), array(), 'wp-login.php', 'form-removed' ),
			'auto, empty action'                  => array( $auto, array( 'action' => '' ), array(), 'wp-login.php', $idp ),
			'auto, action array'                  => array( $auto, array( 'action' => array( 'logout' ) ), array(), 'wp-login.php', $idp ),
			'auto, force redirect'                => array( $auto, array( 'force_redirect' => '1' ), array(), 'wp-login.php', $idp ),
			'auto, logout with login error'       => array( $auto, array( 'action' => 'logout', 'login-error' => 'bad' ), array(), 'wp-login.php', 'none' ),
			'auto, action form submit'            => array( $auto, array( 'action' => 'resetpass' ), array( 'wp-submit' => 'Save Password' ), 'wp-login.php', 'none' ),
			'auto, check email'                   => array( $auto, array( 'checkemail' => 'confirm' ), array(), 'wp-login.php', $idp ),
			'auto, reset key'                     => array( $auto, array( 'action' => 'rp', 'key' => 'abc', 'login' => 'admin' ), array(), 'wp-login.php', $idp ),
			'auto, logout with check email'       => array( $auto, array( 'action' => 'logout', 'checkemail' => 'confirm' ), array(), 'wp-login.php', 'none' ),
			'auto, logout with reset key'         => array( $auto, array( 'action' => 'logout', 'key' => 'abc' ), array(), 'wp-login.php', 'none' ),
		);
	}

	/**
	 * Test which requests Auto Login sends to the identity provider.
	 *
	 * @group LoginFormTests
	 *
	 * @dataProvider auto_login_redirect_provider
	 *
	 * @param array  $settings Settings values.
	 * @param array  $get      The request's query arguments.
	 * @param array  $post     The request's form fields.
	 * @param string $pagenow  The WordPress screen being requested.
	 * @param string $expected What the redirect does.
	 */
	public function test_auto_login_redirect( $settings, $get, $post, $pagenow, $expected ) {
		$this->assertSame( $expected, $this->run_auto_login_redirect( $settings, $get, $post, $pagenow ) );
	}

	/**
	 * Test the skip actions filter lets other wp-login.php screens work under Auto Login and Force Redirect.
	 *
	 * @group LoginFormTests
	 */
	public function test_auto_login_skip_actions_filter_adds_actions() {
		$received = null;
		$callback = function ( $actions ) use ( &$received ) {
			$received = $actions;
			$actions[] = 'lostpassword';
			$actions[] = 'validate_2fa';
			return $actions;
		};
		add_filter( 'openid-connect-generic-auto-login-skip-actions', $callback );

		$auto = array( 'login_type' => 'auto' );
		$this->assertSame( 'none', $this->run_auto_login_redirect( $auto, array( 'action' => 'validate_2fa' ) ) );
		$this->assertSame( array( 'logout', 'postpass' ), $received );
		$this->assertSame( 'none', $this->run_auto_login_redirect( $auto, array( 'action' => 'lostpassword' ) ) );
		$this->assertSame( 'none', $this->run_auto_login_redirect( array( 'login_type' => 'button' ), array( 'force_redirect' => '1', 'action' => 'validate_2fa' ) ) );

		// Actions it doesn't add are still sent to the identity provider.
		$this->assertSame( 'https://idp.example.com/authorize', $this->run_auto_login_redirect( $auto, array( 'action' => 'rp' ) ) );
		$this->assertSame( 'https://idp.example.com/authorize', $this->run_auto_login_redirect( $auto ) );

		remove_filter( 'openid-connect-generic-auto-login-skip-actions', $callback );
	}

	/**
	 * Test the skip actions filter matches the screen WordPress shows, not only the action in the address.
	 *
	 * @group LoginFormTests
	 */
	public function test_auto_login_skip_actions_match_resolved_action() {
		$listed = array();
		$callback = function ( $actions ) use ( &$listed ) {
			return array_merge( $actions, $listed );
		};
		add_filter( 'openid-connect-generic-auto-login-skip-actions', $callback );
		$auto = array( 'login_type' => 'auto' );
		$idp = 'https://idp.example.com/authorize';

		// The "Check your email" screen has no action in its address.
		$listed = array( 'checkemail' );
		$this->assertSame( 'none', $this->run_auto_login_redirect( $auto, array( 'checkemail' => 'confirm' ) ) );
		$this->assertSame( 'none', $this->run_auto_login_redirect( $auto, array( 'action' => 'lostpassword', 'checkemail' => 'confirm' ) ) );

		// The reset link from the email shows the reset password screen.
		$reset_link = array( 'action' => 'rp', 'key' => 'abc', 'login' => 'admin' );
		$listed = array( 'resetpass' );
		$this->assertSame( 'none', $this->run_auto_login_redirect( $auto, $reset_link ) );
		$listed = array( 'rp' );
		$this->assertSame( 'none', $this->run_auto_login_redirect( $auto, $reset_link ) );

		// Screens that aren't listed are still sent to the identity provider.
		$listed = array( 'lostpassword' );
		$this->assertSame( $idp, $this->run_auto_login_redirect( $auto, array( 'checkemail' => 'confirm' ) ) );
		$this->assertSame( $idp, $this->run_auto_login_redirect( $auto, $reset_link ) );

		// A checkemail argument wins over a reset key, as in WordPress.
		$listed = array( 'resetpass' );
		$this->assertSame( $idp, $this->run_auto_login_redirect( $auto, array( 'key' => 'abc', 'checkemail' => 'confirm' ) ) );
		$listed = array( 'checkemail' );
		$this->assertSame( 'none', $this->run_auto_login_redirect( $auto, array( 'key' => 'abc', 'checkemail' => 'confirm' ) ) );

		// Array values count as present, as in WordPress.
		$listed = array( 'resetpass' );
		$this->assertSame( 'none', $this->run_auto_login_redirect( $auto, array( 'key' => array( 'abc' ) ) ) );

		// Force Redirect uses the same list.
		$listed = array( 'checkemail' );
		$this->assertSame( 'none', $this->run_auto_login_redirect( array( 'login_type' => 'button' ), array( 'force_redirect' => '1', 'checkemail' => 'confirm' ) ) );

		// Names WordPress handles as one screen match each other, so a whole reset works with either name listed.
		$listed = array( 'resetpass' );
		$this->assertSame( 'none', $this->run_auto_login_redirect( $auto, array( 'action' => 'rp' ) ) );
		$listed = array( 'rp' );
		$this->assertSame( 'none', $this->run_auto_login_redirect( $auto, array( 'action' => 'resetpass' ) ) );
		$this->assertSame( 'none', $this->run_auto_login_redirect( $auto, array( 'key' => 'abc' ) ) );
		$listed = array( 'retrievepassword' );
		$this->assertSame( 'none', $this->run_auto_login_redirect( $auto, array( 'action' => 'lostpassword' ) ) );
		$listed = array( 'lostpassword' );
		$this->assertSame( 'none', $this->run_auto_login_redirect( $auto, array( 'action' => 'retrievepassword' ) ) );
		$this->assertSame( $idp, $this->run_auto_login_redirect( $auto, array( 'action' => 'rp' ) ) );

		// An action WordPress doesn't know is matched by its own name, not as the login screen.
		$listed = array( 'login' );
		$this->assertSame( $idp, $this->run_auto_login_redirect( $auto, array( 'action' => 'sso-bypass' ) ) );

		remove_filter( 'openid-connect-generic-auto-login-skip-actions', $callback );
	}

	/**
	 * Test a site that keeps the lost password screen under Auto Login still can't reset a password that Password Login blocks.
	 *
	 * @group LoginFormTests
	 */
	public function test_auto_login_skip_actions_keeps_password_reset_block() {
		$callback = function ( $actions ) {
			$actions[] = 'lostpassword';
			return $actions;
		};
		add_filter( 'openid-connect-generic-auto-login-skip-actions', $callback );

		$settings = array(
			'login_type'           => 'auto',
			'password_login'       => 'roles',
			'password_login_roles' => array( 'subscriber' ),
		);
		$this->assertSame( 'none', $this->run_auto_login_redirect( $settings, array( 'action' => 'lostpassword' ) ) );

		$editor = self::factory()->user->create_and_get( array( 'role' => 'editor' ) );
		$refused = $this->create_login_form( $settings )->block_password_reset( true, $editor->ID );
		$this->assertWPError( $refused );
		$this->assertSame( 'password-reset-blocked', $refused->get_error_code() );

		remove_filter( 'openid-connect-generic-auto-login-skip-actions', $callback );
	}

	/**
	 * Test the skip actions filter can't send logout or post password requests to the identity provider.
	 *
	 * @group LoginFormTests
	 */
	public function test_auto_login_skip_actions_filter_keeps_built_in_actions() {
		add_filter( 'openid-connect-generic-auto-login-skip-actions', '__return_empty_array' );

		$auto = array( 'login_type' => 'auto' );
		$this->assertSame( 'none', $this->run_auto_login_redirect( $auto, array( 'action' => 'logout' ) ) );
		$this->assertSame( 'none', $this->run_auto_login_redirect( $auto, array( 'action' => 'postpass' ) ) );

		remove_filter( 'openid-connect-generic-auto-login-skip-actions', '__return_empty_array' );
	}

	/**
	 * Test a skip actions filter that returns something other than an array is ignored.
	 *
	 * @group LoginFormTests
	 */
	public function test_auto_login_skip_actions_filter_ignores_non_array() {
		$callback = fn () => 'validate_2fa';
		add_filter( 'openid-connect-generic-auto-login-skip-actions', $callback );

		$auto = array( 'login_type' => 'auto' );
		$this->assertSame( 'https://idp.example.com/authorize', $this->run_auto_login_redirect( $auto, array( 'action' => 'validate_2fa' ) ) );
		$this->assertSame( 'none', $this->run_auto_login_redirect( $auto, array( 'action' => 'logout' ) ) );

		remove_filter( 'openid-connect-generic-auto-login-skip-actions', $callback );
	}

	/**
	 * Test the skip actions filter runs only on wp-login.php requests with an action, reset key or checkemail, under Auto Login or Force Redirect.
	 *
	 * @group LoginFormTests
	 */
	public function test_auto_login_skip_actions_filter_runs_only_when_needed() {
		$calls = 0;
		$callback = function ( $actions ) use ( &$calls ) {
			++$calls;
			return $actions;
		};
		add_filter( 'openid-connect-generic-auto-login-skip-actions', $callback );

		$this->run_auto_login_redirect( array( 'login_type' => 'auto' ) );
		$this->run_auto_login_redirect( array( 'login_type' => 'button' ), array( 'action' => 'validate_2fa' ) );
		$this->run_auto_login_redirect( array( 'login_type' => 'auto' ), array( 'action' => 'validate_2fa' ), array(), 'index.php' );
		$this->assertSame( 0, $calls );

		$this->run_auto_login_redirect( array( 'login_type' => 'auto' ), array( 'action' => 'validate_2fa' ) );
		$this->assertSame( 1, $calls );

		// It runs for a reset key or "Check your email" address without an action.
		$this->run_auto_login_redirect( array( 'login_type' => 'auto' ), array( 'checkemail' => 'confirm' ) );
		$this->run_auto_login_redirect( array( 'login_type' => 'auto' ), array( 'key' => 'abc' ) );
		$this->assertSame( 3, $calls );

		// It also runs for form submits with an action, which aren't redirected either way.
		$this->run_auto_login_redirect( array( 'login_type' => 'auto' ), array( 'action' => 'resetpass' ), array( 'wp-submit' => 'Save Password' ) );
		$this->assertSame( 4, $calls );

		remove_filter( 'openid-connect-generic-auto-login-skip-actions', $callback );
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
