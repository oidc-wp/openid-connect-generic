<?php
/**
 * Class OpenID_Connect_Generic_Client_Wrapper_Test
 *
 * @package   OpenID_Connect_Generic
 */

/**
 * Plugin OIDC/oAuth client wrapper class test case.
 */
class OpenID_Connect_Generic_Client_Wrapper_Test extends WP_UnitTestCase {

	/**
	 * @var OpenID_Connect_Generic_Client_Wrapper
	 */
	private $client_wrapper;

	/**
	 * @var WP_User_Meta_Session_Tokens
	 */
	private $manager;

	/**
	 * Test case setup method.
	 *
	 * @return void
	 */
	public function setUp(): void {

		parent::setUp();

		remove_all_filters( 'session_token_manager' );
		$user_id        = self::factory()->user->create();
		$this->manager  = WP_Session_Tokens::get_instance( $user_id );

		$this->client_wrapper = OpenID_Connect_Generic::instance()->client_wrapper;

	}

	/**
	 * Test case cleanup method.
	 *
	 * @return void
	 */
	public function tearDown(): void {

		unset( $this->client_wrapper );

		parent::tearDown();

	}

	/**
	 * Test plugin alternate_redirect_uri_parse_request() method.
	 *
	 * @group ClientWrapperTests
	 */
	public function test_plugin_client_wrapper_alternate_redirect_uri_parse_request() {

		$this->assertTrue( true, 'Needs Unit Tests.' );

	}

	/**
	 * Test that get_redirect_to() ignores a non-string redirect_to request value
	 * instead of passing an array to esc_url_raw().
	 *
	 * @group ClientWrapperTests
	 */
	public function test_get_redirect_to_ignores_array_request_value() {

		$_REQUEST['redirect_to'] = array( '' );

		$redirect_url = $this->client_wrapper->get_redirect_to();

		$this->assertIsString( $redirect_url, 'A non-string redirect_to should not produce a non-string result' );

		unset( $_REQUEST['redirect_to'] );

	}

	/**
	 * Test if by using the remember-me filter, the user session expiration
	 * is set to 14 days, which is the default of WordPress
	 *
	 * @group ClientWrapperTests
	 */
	public function test_plugin_client_wrapper_remember_me() {
		// Set the remember me option to true
		add_filter( 'openid-connect-generic-remember-me', '__return_true' );

		// Create a user and log in using the login function of the client wrapper
		$user = $this->factory()->user->create_and_get( array( 'user_login' => 'test-remember-me-user' ) );
		$this->client_wrapper->login_user( $user, array(
			'expires_in' => 5 * MINUTE_IN_SECONDS,
		), array(), array(), '' );

		// Retrieve the session tokens
		$manager = WP_Session_Tokens::get_instance( $user->ID );
		$token = $manager->get_all()[0];

		// Assert if the token is set to expire in 14 days, with some timing margin
		$this->assertGreaterThan( time() + 13 * DAY_IN_SECONDS, $token['expiration'] );
		$this->assertLessThan( time() + 15 * DAY_IN_SECONDS, $token['expiration'] );

		// Cleanup
		remove_filter( 'openid-connect-generic-remember-me', '__return_true' );
		$manager->destroy_all();
		wp_clear_auth_cookie();
	}

	/**
	 * Test proper handling of saving refresh tokens.
	 *
	 * @group ClientWrapperTests
	 */
	public function test_save_refresh_token() {
		$expiration 				= time() + DAY_IN_SECONDS;
		$token 							= $this->manager->create( $expiration );
		$token_response 		= array(
			"access_token"  => "TlBN45jURg",
			"token_type"    => "Bearer",
			"refresh_token" => "9yNOxJtZa5",
			"expires_in"    => 3600, // Expiration time of the Access Token in seconds since the response was generated. OPTIONAL.
		);

		$this->client_wrapper->save_refresh_token( $this->manager, $token, $token_response );
		$session = $this->manager->get( $token );

		$this->assertArrayHasKey( $this->client_wrapper::COOKIE_TOKEN_REFRESH_KEY, $session, "Session token is missing expected key!"	);
		$this->assertArrayHasKey( 'refresh_token', $session[ $this->client_wrapper::COOKIE_TOKEN_REFRESH_KEY ], "Refresh token is missing key!" );

		$this->manager->destroy( $token );
	}

	/**
	 * A token response without a refresh token keeps the stored one, and a new one replaces it.
	 *
	 * @group ClientWrapperTests
	 * @group TokenRefreshTests
	 * @dataProvider refresh_token_response_provider
	 *
	 * @param array  $token_response The token response from the refresh request.
	 * @param string $expected       The refresh token expected in the session afterwards.
	 */
	public function test_save_refresh_token_after_refresh( $token_response, $expected ) {
		$token = $this->manager->create( time() + DAY_IN_SECONDS );
		$this->client_wrapper->save_refresh_token(
			$this->manager,
			$token,
			array(
				'access_token'  => 'first-access-token',
				'refresh_token' => 'first-refresh-token',
			)
		);

		$this->client_wrapper->save_refresh_token( $this->manager, $token, $token_response );
		$session = $this->manager->get( $token );

		$this->assertSame( $expected, $session[ $this->client_wrapper::COOKIE_TOKEN_REFRESH_KEY ]['refresh_token'] );

		$this->manager->destroy( $token );
	}

	/**
	 * Data provider for refresh token responses.
	 *
	 * @return array Token responses and the refresh token expected in the session.
	 */
	public function refresh_token_response_provider() {
		return array(
			'no_refresh_token'    => array( array( 'access_token' => 'second-access-token' ), 'first-refresh-token' ),
			'empty_refresh_token' => array(
				array(
					'access_token'  => 'second-access-token',
					'refresh_token' => '',
				),
				'first-refresh-token',
			),
			'new_refresh_token'   => array(
				array(
					'access_token'  => 'second-access-token',
					'refresh_token' => 'second-refresh-token',
				),
				'second-refresh-token',
			),
		);
	}

	/**
	 * A refresh whose response has no refresh token keeps the stored one for the next refresh.
	 *
	 * @group ClientWrapperTests
	 * @group TokenRefreshTests
	 */
	public function test_ensure_tokens_still_fresh_keeps_refresh_token_when_none_returned() {
		$user = $this->factory()->user->create_and_get();
		wp_set_current_user( $user->ID );

		$manager = WP_Session_Tokens::get_instance( $user->ID );
		$session_token = $manager->create( time() + DAY_IN_SECONDS );
		$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( $user->ID, time() + DAY_IN_SECONDS, 'logged_in', $session_token );

		$session = $manager->get( $session_token );
		$session[ OpenID_Connect_Generic_Client_Wrapper::COOKIE_TOKEN_REFRESH_KEY ] = array(
			'refresh_token' => 'long_lived_refresh_token',
		);
		$manager->update( $session_token, $session );

		update_user_option(
			$user->ID,
			'openid-connect-generic-last-token-response',
			array(
				'access_token' => 'expired_token',
				'expires_in'   => 3600,
				'time'         => time() - 7200,
			)
		);

		// The IDP returns a new access token without a new refresh token.
		$client = $this->createMock( OpenID_Connect_Generic_Client::class );
		$client->expects( $this->once() )
			->method( 'request_new_tokens' )
			->with( 'long_lived_refresh_token' )
			->willReturn( array( 'body' => '' ) );
		$client->method( 'get_token_response' )
			->willReturn(
				array(
					'access_token' => 'new_token',
					'expires_in'   => 3600,
				)
			);

		$settings = new OpenID_Connect_Generic_Option_Settings( array( 'token_refresh_enable' => 1 ) );
		$logger = $this->createMock( OpenID_Connect_Generic_Option_Logger::class );
		$client_wrapper = new OpenID_Connect_Generic_Client_Wrapper( $client, $settings, $logger );

		$client_wrapper->ensure_tokens_still_fresh();

		$session = $manager->get( $session_token );
		$this->assertSame(
			'long_lived_refresh_token',
			$session[ OpenID_Connect_Generic_Client_Wrapper::COOKIE_TOKEN_REFRESH_KEY ]['refresh_token'],
			'The stored refresh token should be kept for the next refresh'
		);

		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		wp_set_current_user( 0 );
		$manager->destroy_all();
	}

	/**
	 * A refresh whose response has no ID token keeps the stored one, so logging out still sends it as id_token_hint.
	 *
	 * @group ClientWrapperTests
	 * @group TokenRefreshTests
	 * @dataProvider refresh_id_token_response_provider
	 *
	 * @param array  $token_response The token response from the refresh request.
	 * @param string $expected       The ID token expected in the stored token response afterwards.
	 */
	public function test_ensure_tokens_still_fresh_keeps_id_token_when_none_returned( $token_response, $expected ) {
		$user = $this->factory()->user->create_and_get();
		wp_set_current_user( $user->ID );

		$manager = WP_Session_Tokens::get_instance( $user->ID );
		$session_token = $manager->create( time() + DAY_IN_SECONDS );
		$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( $user->ID, time() + DAY_IN_SECONDS, 'logged_in', $session_token );

		$session = $manager->get( $session_token );
		$session[ OpenID_Connect_Generic_Client_Wrapper::COOKIE_TOKEN_REFRESH_KEY ] = array(
			'refresh_token' => 'refresh-token',
		);
		$manager->update( $session_token, $session );

		update_user_option(
			$user->ID,
			'openid-connect-generic-last-token-response',
			array(
				'access_token' => 'expired-access-token',
				'id_token'     => 'login-id-token',
				'expires_in'   => 3600,
				'time'         => time() - 7200,
			)
		);

		$client = $this->createMock( OpenID_Connect_Generic_Client::class );
		$client->method( 'request_new_tokens' )->willReturn( array( 'body' => '' ) );
		$client->method( 'get_token_response' )->willReturn( $token_response );

		$settings = new OpenID_Connect_Generic_Option_Settings(
			array(
				'token_refresh_enable' => 1,
				'endpoint_end_session' => 'https://idp.example.com/logout',
			)
		);
		$logger = $this->createMock( OpenID_Connect_Generic_Option_Logger::class );
		$client_wrapper = new OpenID_Connect_Generic_Client_Wrapper( $client, $settings, $logger );

		$client_wrapper->ensure_tokens_still_fresh();

		$stored = get_user_option( 'openid-connect-generic-last-token-response', $user->ID );
		$this->assertSame( 'new-access-token', $stored['access_token'] );
		$this->assertSame( $expected, $stored['id_token'] );

		$redirect_url = home_url( '/' );
		$this->assertSame(
			'https://idp.example.com/logout?id_token_hint=' . $expected . '&post_logout_redirect_uri=' . rawurlencode( $redirect_url ),
			$client_wrapper->get_end_session_logout_redirect_url( $redirect_url, $redirect_url, $user )
		);

		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		wp_set_current_user( 0 );
		$manager->destroy_all();
	}

	/**
	 * Data provider for the ID token in refresh token responses.
	 *
	 * @return array Token responses and the ID token expected to be stored.
	 */
	public function refresh_id_token_response_provider() {
		return array(
			'no_id_token'    => array(
				array(
					'access_token' => 'new-access-token',
					'expires_in'   => 3600,
				),
				'login-id-token',
			),
			'empty_id_token' => array(
				array(
					'access_token' => 'new-access-token',
					'expires_in'   => 3600,
					'id_token'     => '',
				),
				'login-id-token',
			),
			'new_id_token'   => array(
				array(
					'access_token' => 'new-access-token',
					'expires_in'   => 3600,
					'id_token'     => 'refreshed-id-token',
				),
				'refreshed-id-token',
			),
		);
	}

	/**
	 * Test that ensure_tokens_still_fresh is hooked to init when token refresh is enabled.
	 *
	 * This test would have caught the bug where the method existed but was never hooked.
	 *
	 * @group ClientWrapperTests
	 * @group TokenRefreshTests
	 */
	public function test_token_refresh_hook_registered_when_enabled() {
		// Clean slate - remove all init hooks.
		remove_all_actions( 'init' );

		// Create settings with token refresh enabled.
		$settings = new OpenID_Connect_Generic_Option_Settings(
			array(
				'token_refresh_enable' => 1,
			)
		);

		$client = $this->createMock( OpenID_Connect_Generic_Client::class );
		$logger = $this->createMock( OpenID_Connect_Generic_Option_Logger::class );

		// Register the client wrapper.
		$client_wrapper = OpenID_Connect_Generic_Client_Wrapper::register( $client, $settings, $logger );

		// Verify the hook is registered.
		$this->assertGreaterThan(
			0,
			has_action( 'init', array( $client_wrapper, 'ensure_tokens_still_fresh' ) ),
			'ensure_tokens_still_fresh should be hooked to init when token_refresh_enable is true'
		);
	}

	/**
	 * Test that ensure_tokens_still_fresh is NOT hooked when token refresh is disabled.
	 *
	 * @group ClientWrapperTests
	 * @group TokenRefreshTests
	 */
	public function test_token_refresh_hook_not_registered_when_disabled() {
		// Clean slate.
		remove_all_actions( 'init' );

		// Create settings with token refresh DISABLED.
		$settings = new OpenID_Connect_Generic_Option_Settings(
			array(
				'token_refresh_enable' => 0,
			)
		);

		$client = $this->createMock( OpenID_Connect_Generic_Client::class );
		$logger = $this->createMock( OpenID_Connect_Generic_Option_Logger::class );

		// Register the client wrapper.
		$client_wrapper = OpenID_Connect_Generic_Client_Wrapper::register( $client, $settings, $logger );

		// Verify the hook is NOT registered.
		$this->assertFalse(
			has_action( 'init', array( $client_wrapper, 'ensure_tokens_still_fresh' ) ),
			'ensure_tokens_still_fresh should NOT be hooked to init when token_refresh_enable is false'
		);
	}

	/**
	 * Test that ensure_tokens_still_fresh method refreshes expired tokens.
	 *
	 * This tests the core logic of token refresh - not the hook registration.
	 *
	 * @group ClientWrapperTests
	 * @group TokenRefreshTests
	 */
	public function test_ensure_tokens_still_fresh_refreshes_expired_tokens() {
		// Create a logged-in user with expired token.
		$user = $this->factory()->user->create_and_get();
		wp_set_current_user( $user->ID );

		// Create a real session by logging in the user.
		$manager = WP_Session_Tokens::get_instance( $user->ID );
		$session_token = $manager->create( time() + DAY_IN_SECONDS );

		// Set the session token as current BEFORE setting up the refresh token.
		$_COOKIE[LOGGED_IN_COOKIE] = wp_generate_auth_cookie( $user->ID, time() + DAY_IN_SECONDS, 'logged_in', $session_token );

		// Now add refresh token to the session.
		$session = $manager->get( $session_token );
		$session[ OpenID_Connect_Generic_Client_Wrapper::COOKIE_TOKEN_REFRESH_KEY ] = array(
			'refresh_token' => 'valid_refresh_token',
		);
		$manager->update( $session_token, $session );

		// Set expired token in user option.
		$expired_token_response = array(
			'access_token'  => 'expired_token',
			'expires_in'    => 3600,
			'time'          => time() - 7200, // Expired 2 hours ago.
			'refresh_token' => 'valid_refresh_token',
		);
		update_user_option( $user->ID, 'openid-connect-generic-last-token-response', $expired_token_response );

		// Mock the client to expect token refresh.
		$client = $this->createMock( OpenID_Connect_Generic_Client::class );
		$client->expects( $this->once() )
			->method( 'request_new_tokens' )
			->with( 'valid_refresh_token' )
			->willReturn( array(
				'body' => json_encode( array(
					'access_token'  => 'new_token',
					'expires_in'    => 3600,
					'refresh_token' => 'new_refresh_token',
					'id_token'      => 'new_id_token',
				) ),
			) );

		$client->method( 'get_token_response' )
			->willReturn( array(
				'access_token'  => 'new_token',
				'expires_in'    => 3600,
				'refresh_token' => 'new_refresh_token',
				'id_token'      => 'new_id_token',
			) );

		$settings = new OpenID_Connect_Generic_Option_Settings(
			array(
				'token_refresh_enable' => 1,
			)
		);

		$logger = $this->createMock( OpenID_Connect_Generic_Option_Logger::class );

		// Create wrapper directly (not using register to avoid init hook complications).
		$client_wrapper = new OpenID_Connect_Generic_Client_Wrapper( $client, $settings, $logger );

		// Call the method directly - this proves the logic works.
		$client_wrapper->ensure_tokens_still_fresh();

		// Verify new token was saved.
		$updated_token = get_user_option( 'openid-connect-generic-last-token-response', $user->ID );
		$this->assertEquals( 'new_token', $updated_token['access_token'], 'Token should have been refreshed' );

		// Cleanup.
		unset( $_COOKIE[LOGGED_IN_COOKIE] );
		wp_set_current_user( 0 );
		$manager->destroy_all();
	}

	/**
	 * A failed refresh logs the user out: an ended session is explained, and anything else is an error (#320).
	 *
	 * @dataProvider failed_refresh_provider
	 *
	 * @group ClientWrapperTests
	 * @group TokenRefreshTests
	 *
	 * @param array|WP_Error $response         The identity provider's response to the refresh.
	 * @param string         $expected_code    The error code the login page gets.
	 * @param string         $expected_message The message the login page gets.
	 * @param string         $logged_code      The error code that is logged.
	 */
	public function test_failed_refresh_sends_user_to_login_page( $response, $expected_code, $expected_message, $logged_code ) {
		$user_id = self::factory()->user->create();
		wp_set_current_user( $user_id );
		$manager = WP_Session_Tokens::get_instance( $user_id );
		$token   = $manager->create( time() + DAY_IN_SECONDS );
		$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( $user_id, time() + DAY_IN_SECONDS, 'logged_in', $token );

		$session = $manager->get( $token );
		$session[ OpenID_Connect_Generic_Client_Wrapper::COOKIE_TOKEN_REFRESH_KEY ] = array( 'refresh_token' => 'ended' );
		$manager->update( $token, $session );

		$client = $this->createPartialMock( OpenID_Connect_Generic_Client::class, array( 'request_new_tokens' ) );
		$client->method( 'request_new_tokens' )->willReturn( $response );

		$logged = array();
		$logger = $this->createMock( OpenID_Connect_Generic_Option_Logger::class );
		$logger->method( 'log' )->willReturnCallback(
			function ( $data ) use ( &$logged ) {
				$logged[] = $data->get_error_code();
				return true;
			}
		);

		// Extensions override error_redirect(), for example to use their own login page, so every failure goes through it.
		$wrapper = new class( $client, new OpenID_Connect_Generic_Option_Settings( array() ), $logger ) extends OpenID_Connect_Generic_Client_Wrapper {
			/**
			 * The error codes passed to error_redirect().
			 *
			 * @var array
			 */
			public $redirected = array();

			/**
			 * Record the error, then redirect as usual.
			 *
			 * @param WP_Error $error The error.
			 *
			 * @return void
			 */
			public function error_redirect( $error ) {
				$this->redirected[] = $error->get_error_code();
				parent::error_redirect( $error );
			}
		};
		$capture = static function ( $location ) {
			throw new RuntimeException( $location );
		};
		add_filter( 'wp_redirect', $capture );
		add_filter( 'send_auth_cookies', '__return_false' );

		$location = '';
		try {
			$wrapper->ensure_tokens_still_fresh();
		} catch ( RuntimeException $redirect ) {
			$location = $redirect->getMessage();
		} finally {
			remove_filter( 'wp_redirect', $capture );
			remove_filter( 'send_auth_cookies', '__return_false' );
			unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		}

		wp_parse_str( (string) wp_parse_url( $location, PHP_URL_QUERY ), $query );
		$this->assertStringStartsWith( wp_login_url(), $location );
		$this->assertSame( $expected_code, $query['login-error'] );
		$this->assertSame( $expected_message, $query['message'] );
		$this->assertSame( array( $expected_code ), $wrapper->redirected );
		$this->assertSame( array( $logged_code ), $logged, 'The original error is logged once.' );
		$this->assertFalse( is_user_logged_in() );
		$this->assertNull( $manager->get( $token ), 'The session is ended.' );
	}

	/**
	 * Responses to a refresh that fails, and what the login page and the log get.
	 *
	 * @return array
	 */
	public function failed_refresh_provider(): array {
		$body = static function ( $data ) {
			return array( 'body' => is_string( $data ) ? $data : wp_json_encode( $data ) );
		};
		return array(
			'session ended'        => array(
				$body( array( 'error' => 'invalid_grant', 'error_description' => 'Token is not active' ) ),
				'session-expired',
				'Your session has expired. Please log in again.',
				'invalid_grant',
			),
			'wrong client secret'  => array(
				$body( array( 'error' => 'invalid_client', 'error_description' => 'Invalid client credentials' ) ),
				'invalid_client',
				'Invalid client credentials',
				'invalid_client',
			),
			'unreadable response'  => array( $body( '<html>' ), 'invalid-token', 'Invalid token.', 'invalid-token' ),
			'provider unreachable' => array( new WP_Error( 'http_request_failed', 'Timed out' ), 'http_request_failed', 'Timed out', 'http_request_failed' ),
		);
	}

	/**
	 * The login page gets the whole error, whatever is in the error or already in the page's address.
	 *
	 * @dataProvider error_redirect_provider
	 *
	 * @group ClientWrapperTests
	 *
	 * @param string $login_url The site's login page address.
	 * @param string $code      The error code.
	 * @param array  $expected  The query arguments the login page gets.
	 */
	public function test_error_redirect_keeps_login_page_address_intact( $login_url, $code, $expected ) {
		$wrapper = new OpenID_Connect_Generic_Client_Wrapper(
			$this->createMock( OpenID_Connect_Generic_Client::class ),
			new OpenID_Connect_Generic_Option_Settings( array() ),
			$this->createMock( OpenID_Connect_Generic_Option_Logger::class )
		);
		$use_login_url = static function () use ( $login_url ) {
			return $login_url;
		};
		$capture = static function ( $location ) {
			throw new RuntimeException( $location );
		};
		add_filter( 'login_url', $use_login_url );
		add_filter( 'wp_redirect', $capture );

		$location = '';
		try {
			$wrapper->error_redirect( new WP_Error( $code, 'Bad & wrong: 100% + #1' ) );
		} catch ( RuntimeException $redirect ) {
			$location = $redirect->getMessage();
		} finally {
			remove_filter( 'login_url', $use_login_url );
			remove_filter( 'wp_redirect', $capture );
		}

		wp_parse_str( (string) wp_parse_url( $location, PHP_URL_QUERY ), $query );
		$this->assertStringStartsWith( 'https://example.com/wp-login.php?', $location );
		$this->assertSame( $expected + array( 'message' => 'Bad & wrong: 100% + #1' ), $query );
		$this->assertStringEndsWith( '&message=Bad+%26+wrong%3A+100%25+%2B+%231', $location );
	}

	/**
	 * Login page addresses and error codes, and the query arguments the login page gets.
	 *
	 * @return array
	 */
	public function error_redirect_provider(): array {
		$url = 'https://example.com/wp-login.php';
		return array(
			'plain address'             => array( $url, 'invalid_client', array( 'login-error' => 'invalid_client' ) ),
			'address with a query'      => array( $url . '?lang=fr', 'invalid_client', array( 'lang' => 'fr', 'login-error' => 'invalid_client' ) ),
			'address with an encoded query' => array(
				$url . '?redirect_to=https%3A%2F%2Fexample.com%2Fa%3Fb%3D1%26c%3D2',
				'invalid_client',
				array( 'redirect_to' => 'https://example.com/a?b=1&c=2', 'login-error' => 'invalid_client' ),
			),
			'code with URL characters'  => array( $url, 'a&b#c', array( 'login-error' => 'a&b#c' ) ),
		);
	}

	/**
	 * Test that ensure_tokens_still_fresh does nothing when user not logged in.
	 *
	 * @group ClientWrapperTests
	 * @group TokenRefreshTests
	 */
	public function test_ensure_tokens_still_fresh_skips_when_not_logged_in() {
		// Ensure no user is logged in.
		wp_set_current_user( 0 );

		// Mock client that should NOT be called.
		$client = $this->createMock( OpenID_Connect_Generic_Client::class );
		$client->expects( $this->never() )
			->method( 'request_new_tokens' );

		$settings = new OpenID_Connect_Generic_Option_Settings(
			array(
				'token_refresh_enable' => 1,
			)
		);

		$logger = $this->createMock( OpenID_Connect_Generic_Option_Logger::class );
		$client_wrapper = new OpenID_Connect_Generic_Client_Wrapper( $client, $settings, $logger );

		// Should return early without calling client.
		$client_wrapper->ensure_tokens_still_fresh();
	}

	/**
	 * Test that ensure_tokens_still_fresh skips refresh when token not expired.
	 *
	 * @group ClientWrapperTests
	 * @group TokenRefreshTests
	 */
	public function test_ensure_tokens_still_fresh_skips_when_token_not_expired() {
		// Create logged-in user with VALID token.
		$user = $this->factory()->user->create_and_get();
		wp_set_current_user( $user->ID );

		// Set non-expired token.
		$valid_token_response = array(
			'access_token'  => 'valid_token',
			'expires_in'    => 3600,
			'time'          => time(), // Just created, not expired.
			'refresh_token' => 'refresh_token',
		);
		update_user_option( $user->ID, 'openid-connect-generic-last-token-response', $valid_token_response );

		// Mock client that should NOT be called.
		$client = $this->createMock( OpenID_Connect_Generic_Client::class );
		$client->expects( $this->never() )
			->method( 'request_new_tokens' );

		$settings = new OpenID_Connect_Generic_Option_Settings(
			array(
				'token_refresh_enable' => 1,
			)
		);

		$logger = $this->createMock( OpenID_Connect_Generic_Option_Logger::class );
		$client_wrapper = new OpenID_Connect_Generic_Client_Wrapper( $client, $settings, $logger );

		// Should return early since token is still valid.
		$client_wrapper->ensure_tokens_still_fresh();

		// Cleanup.
		wp_set_current_user( 0 );
	}

	/**
	 * Test backward compatibility: ensure_tokens_still_fresh can read old user_meta data.
	 *
	 * This tests the fallback from get_user_option to get_user_meta for existing installations.
	 *
	 * @group ClientWrapperTests
	 * @group TokenRefreshTests
	 * @group BackwardCompatibility
	 */
	public function test_ensure_tokens_still_fresh_backward_compatibility_with_user_meta() {
		// Create a logged-in user.
		$user = $this->factory()->user->create_and_get();
		wp_set_current_user( $user->ID );

		// Create a real session.
		$manager = WP_Session_Tokens::get_instance( $user->ID );
		$session_token = $manager->create( time() + DAY_IN_SECONDS );

		// Set the session token as current.
		$_COOKIE[LOGGED_IN_COOKIE] = wp_generate_auth_cookie( $user->ID, time() + DAY_IN_SECONDS, 'logged_in', $session_token );

		// Add refresh token to the session.
		$session = $manager->get( $session_token );
		$session[ OpenID_Connect_Generic_Client_Wrapper::COOKIE_TOKEN_REFRESH_KEY ] = array(
			'refresh_token' => 'old_refresh_token',
		);
		$manager->update( $session_token, $session );

		// Store expired token using OLD user_meta function (simulating legacy data).
		$expired_token_response = array(
			'access_token'  => 'old_expired_token',
			'expires_in'    => 3600,
			'time'          => time() - 7200, // Expired 2 hours ago.
			'refresh_token' => 'old_refresh_token',
		);
		update_user_meta( $user->ID, 'openid-connect-generic-last-token-response', $expired_token_response );

		// Mock the client to expect token refresh.
		$client = $this->createMock( OpenID_Connect_Generic_Client::class );
		$client->expects( $this->once() )
			->method( 'request_new_tokens' )
			->with( 'old_refresh_token' )
			->willReturn( array(
				'body' => json_encode( array(
					'access_token'  => 'new_token_from_old_meta',
					'expires_in'    => 3600,
					'refresh_token' => 'new_refresh_token',
					'id_token'      => 'new_id_token',
				) ),
			) );

		$client->method( 'get_token_response' )
			->willReturn( array(
				'access_token'  => 'new_token_from_old_meta',
				'expires_in'    => 3600,
				'refresh_token' => 'new_refresh_token',
				'id_token'      => 'new_id_token',
			) );

		$settings = new OpenID_Connect_Generic_Option_Settings(
			array(
				'token_refresh_enable' => 1,
			)
		);

		$logger = $this->createMock( OpenID_Connect_Generic_Option_Logger::class );
		$client_wrapper = new OpenID_Connect_Generic_Client_Wrapper( $client, $settings, $logger );

		// Call the method - should read from old user_meta and update to user_option.
		$client_wrapper->ensure_tokens_still_fresh();

		// Verify new token was saved using user_option.
		$updated_token = get_user_option( 'openid-connect-generic-last-token-response', $user->ID );
		$this->assertEquals( 'new_token_from_old_meta', $updated_token['access_token'], 'Token should have been refreshed and migrated from user_meta to user_option' );

		// Cleanup.
		unset( $_COOKIE[LOGGED_IN_COOKIE] );
		wp_set_current_user( 0 );
		$manager->destroy_all();
	}

	/**
	 * Test that the first request after login does not refresh the new tokens.
	 *
	 * @group ClientWrapperTests
	 * @group TokenRefreshTests
	 */
	public function test_ensure_tokens_still_fresh_skips_right_after_login() {
		$user = $this->factory()->user->create_and_get();

		$client = $this->createMock( OpenID_Connect_Generic_Client::class );
		$client->expects( $this->never() )->method( 'request_new_tokens' );

		$settings = new OpenID_Connect_Generic_Option_Settings(
			array(
				'token_refresh_enable' => 1,
			)
		);
		$logger = $this->createMock( OpenID_Connect_Generic_Option_Logger::class );
		$client_wrapper = new OpenID_Connect_Generic_Client_Wrapper( $client, $settings, $logger );

		// Make the session cookie set by login_user() visible to the next "request".
		$capture_cookie = function ( $cookie ) {
			$_COOKIE[ LOGGED_IN_COOKIE ] = $cookie;
		};
		add_action( 'set_logged_in_cookie', $capture_cookie );

		// A token response as the IDP returns it: no 'time' key.
		$client_wrapper->login_user(
			$user,
			array(
				'access_token'  => 'fresh_access_token',
				'expires_in'    => 300,
				'refresh_token' => 'fresh_refresh_token',
				'id_token'      => 'fresh_id_token',
			),
			array( 'sub' => 'test_subject' ),
			array( 'sub' => 'test_subject' ),
			'test_subject'
		);

		$stored_token = get_user_option( 'openid-connect-generic-last-token-response', $user->ID );
		$this->assertArrayHasKey( 'time', $stored_token, 'login_user() should record when the tokens were received' );
		$this->assertEqualsWithDelta( time(), $stored_token['time'], 5 );

		wp_set_current_user( $user->ID );
		$client_wrapper->ensure_tokens_still_fresh();

		// Cleanup.
		remove_action( 'set_logged_in_cookie', $capture_cookie );
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		wp_set_current_user( 0 );
		WP_Session_Tokens::get_instance( $user->ID )->destroy_all();
	}

	/**
	 * Test that login_user stores tokens and claims using user_option.
	 *
	 * @group ClientWrapperTests
	 * @group UserOptionTests
	 */
	public function test_login_user_stores_tokens_with_user_option() {
		$user = $this->factory()->user->create_and_get();

		$token_response = array(
			'access_token'  => 'test_access_token',
			'expires_in'    => 3600,
			'refresh_token' => 'test_refresh_token',
			'id_token'      => 'test_id_token',
		);

		$id_token_claim = array(
			'sub' => 'test_subject',
			'iss' => 'https://example.com',
		);

		$user_claim = array(
			'email' => 'test@example.com',
			'name'  => 'Test User',
		);

		$this->client_wrapper->login_user( $user, $token_response, $id_token_claim, $user_claim, 'test_subject' );

		// Verify token response was stored with user_option.
		$stored_token = get_user_option( 'openid-connect-generic-last-token-response', $user->ID );
		$this->assertEquals( 'test_access_token', $stored_token['access_token'], 'Token response should be stored with user_option' );

		// Verify id_token claim was stored with user_option.
		$stored_id_claim = get_user_option( 'openid-connect-generic-last-id-token-claim', $user->ID );
		$this->assertEquals( 'test_subject', $stored_id_claim['sub'], 'ID token claim should be stored with user_option' );

		// Verify user claim was stored with user_option.
		$stored_user_claim = get_user_option( 'openid-connect-generic-last-user-claim', $user->ID );
		$this->assertEquals( 'test@example.com', $stored_user_claim['email'], 'User claim should be stored with user_option' );

		// Cleanup session.
		$manager = WP_Session_Tokens::get_instance( $user->ID );
		$manager->destroy_all();
		wp_clear_auth_cookie();
	}

	/**
	 * Test that create_new_user stores subject identity as global user option.
	 *
	 * @group ClientWrapperTests
	 * @group UserOptionTests
	 */
	public function test_create_new_user_stores_subject_identity_globally() {
		$client = $this->createMock( OpenID_Connect_Generic_Client::class );
		$settings = new OpenID_Connect_Generic_Option_Settings(
			array(
				'create_if_does_not_exist' => true,
				'identity_key'             => 'preferred_username',
				'nickname_key'             => 'nickname',
				'email_format'             => '{email}',
				'displayname_format'       => '{name}',
			)
		);
		$logger = $this->createMock( OpenID_Connect_Generic_Option_Logger::class );

		$client_wrapper = new OpenID_Connect_Generic_Client_Wrapper( $client, $settings, $logger );

		$subject_identity = 'test_subject_123';
		$user_claim = array(
			'email'              => 'newuser@example.com',
			'preferred_username' => 'newuser',
			'nickname'           => 'New',
			'name'               => 'New User',
		);

		$user = $client_wrapper->create_new_user( $subject_identity, $user_claim );

		$this->assertInstanceOf( 'WP_User', $user, 'Should create a new user' );

		// Verify subject identity is stored with global = true.
		$stored_subject = get_user_option( 'openid-connect-generic-subject-identity', $user->ID );
		$this->assertEquals( $subject_identity, $stored_subject, 'Subject identity should be stored as user option' );

		// In a multisite environment, the global parameter would make this accessible across sites.
		// We're testing that the function is called correctly.
	}

	/**
	 * Claim values used in Email Formatting and Display Name Formatting.
	 *
	 * @return array<string, array{0: mixed, 1: string|null}>
	 */
	public function formatted_claim_value_provider(): array {
		return array(
			'string' => array( 'b2c@example.com', 'b2c@example.com' ),
			'list' => array( array( 'b2c@example.com', 'other@example.com' ), 'b2c@example.com' ),
			'empty list' => array( array(), null ),
			'list of lists' => array( array( array( 'b2c@example.com' ) ), null ),
			'object' => array( array( 'primary' => 'b2c@example.com' ), null ),
		);
	}

	/**
	 * A list claim, such as Azure AD B2C's "emails", formats as its first value; other arrays count as missing.
	 *
	 * @dataProvider formatted_claim_value_provider
	 * @group ClientWrapperTests
	 *
	 * @param mixed       $claim_value The value of the claim used in both formats.
	 * @param string|null $expected    The expected email and display name, or null for an incomplete claim.
	 */
	public function test_create_new_user_formats_list_claim_as_first_value( $claim_value, ?string $expected ) {
		$settings = new OpenID_Connect_Generic_Option_Settings(
			array(
				'create_if_does_not_exist' => true,
				'identity_key'             => 'preferred_username',
				'nickname_key'             => 'preferred_username',
				'email_format'             => '{emails}',
				'displayname_format'       => '{emails}',
			)
		);
		$client_wrapper = new OpenID_Connect_Generic_Client_Wrapper(
			$this->createMock( OpenID_Connect_Generic_Client::class ),
			$settings,
			$this->createMock( OpenID_Connect_Generic_Option_Logger::class )
		);
		$user_claim = array(
			'emails'             => $claim_value,
			'preferred_username' => 'b2c-user',
		);

		$result = $client_wrapper->create_new_user( 'b2c-subject', $user_claim );

		if ( null === $expected ) {
			$this->assertWPError( $result );
			$this->assertSame( 'incomplete-user-claim', $result->get_error_code() );
		} else {
			$this->assertInstanceOf( WP_User::class, $result );
			$this->assertSame( $expected, $result->user_email );
			$this->assertSame( $expected, $result->display_name );
		}
	}

	/**
	 * Test that update_existing_user stores subject identity as global user option.
	 *
	 * @group ClientWrapperTests
	 * @group UserOptionTests
	 */
	public function test_update_existing_user_stores_subject_identity_globally() {
		$user = $this->factory()->user->create_and_get();

		$subject_identity = 'updated_subject_456';

		$updated_user = $this->client_wrapper->update_existing_user( $user->ID, $subject_identity );

		$this->assertInstanceOf( 'WP_User', $updated_user, 'Should return updated user' );
		$this->assertEquals( $user->ID, $updated_user->ID, 'Should be the same user' );

		// Verify subject identity is stored with global = true.
		$stored_subject = get_user_option( 'openid-connect-generic-subject-identity', $user->ID );
		$this->assertEquals( $subject_identity, $stored_subject, 'Subject identity should be stored as user option' );
	}

	/**
	 * Build a client wrapper whose client can be told headers are already sent.
	 *
	 * @param bool $headers_sent Whether headers count as already sent.
	 *
	 * @return array{0: OpenID_Connect_Generic_Client_Wrapper, 1: OpenID_Connect_Generic_Client}
	 */
	private function create_login_start_wrapper( bool $headers_sent, bool $enable_pkce = false ): array {
		$logger = $this->createMock( OpenID_Connect_Generic_Option_Logger::class );
		$client = new class( $headers_sent, $logger ) extends OpenID_Connect_Generic_Client {
			/**
			 * @var bool
			 */
			public $sent;

			/**
			 * @param bool                                 $headers_sent Whether headers count as already sent.
			 * @param OpenID_Connect_Generic_Option_Logger $logger       Logger.
			 */
			public function __construct( bool $headers_sent, $logger ) {
				$this->sent = $headers_sent;
				parent::__construct( 'test_client', 'test_secret', 'openid', 'https://idp.example.com/authorize', '', 'https://idp.example.com/token', 'https://example.com/callback', '', '', '', 3600, 180, false, $logger );
			}

			protected function headers_sent() {
				return $this->sent;
			}

			protected function send_browser_cookie( $browser_id ) {
			}
		};
		$settings = new OpenID_Connect_Generic_Option_Settings(
			array(
				'endpoint_login'   => 'https://idp.example.com/authorize',
				'scope'            => 'openid',
				'client_id'        => 'test_client',
				'acr_values'       => '',
				'state_time_limit' => 180,
				'enable_pkce'      => $enable_pkce ? 1 : 0,
			)
		);

		return array( new OpenID_Connect_Generic_Client_Wrapper( $client, $settings, $logger ), $client );
	}

	/**
	 * Run handle_login_init() and return where it redirected.
	 *
	 * @param OpenID_Connect_Generic_Client_Wrapper $wrapper The client wrapper.
	 *
	 * @return string
	 */
	private function capture_login_init_redirect( OpenID_Connect_Generic_Client_Wrapper $wrapper ): string {
		$capture = static function ( $location ) {
			throw new RuntimeException( $location );
		};
		add_filter( 'wp_redirect', $capture );

		try {
			$wrapper->handle_login_init();
			return '';
		} catch ( RuntimeException $redirect ) {
			return $redirect->getMessage();
		} finally {
			remove_filter( 'wp_redirect', $capture );
		}
	}

	/**
	 * Get the state query argument from a URL.
	 *
	 * @param string $url The URL.
	 * @param string $key The query argument.
	 *
	 * @return string
	 */
	private function get_query_arg( string $url, string $key ): string {
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );

		return isset( $query[ $key ] ) ? $query[ $key ] : '';
	}

	/**
	 * When the cookie can be set, the IDP URL is returned and its state linked to the browser.
	 *
	 * @group ClientWrapperTests
	 * @group StateTests
	 */
	public function test_get_authentication_url_links_state_to_browser() {
		unset( $_COOKIE[ OpenID_Connect_Generic_Client::BROWSER_COOKIE ] );
		list( $wrapper, $client ) = $this->create_login_start_wrapper( false );

		$url = $wrapper->get_authentication_url();
		$state = $this->get_query_arg( $url, 'state' );

		$this->assertStringStartsWith( 'https://idp.example.com/authorize?', $url );
		$this->assertTrue( $client->is_state_bound_to_browser( $state ) );
		$this->assertTrue( $client->validate_id_token_nonce( array( 'nonce' => $this->get_query_arg( $url, 'nonce' ) ), $state ), 'The URL should carry the nonce stored for its state.' );

		unset( $_COOKIE[ OpenID_Connect_Generic_Client::BROWSER_COOKIE ] );
	}

	/**
	 * With PKCE on, the URL carries the S256 challenge for the stored verifier; with it off, neither exists.
	 *
	 * @group ClientWrapperTests
	 * @group StateTests
	 */
	public function test_get_authentication_url_pkce() {
		unset( $_COOKIE[ OpenID_Connect_Generic_Client::BROWSER_COOKIE ] );

		list( $wrapper, $client ) = $this->create_login_start_wrapper( false, true );
		$url = $wrapper->get_authentication_url();
		$verifier = $client->get_code_verifier( $this->get_query_arg( $url, 'state' ) );
		$this->assertNotSame( '', $verifier );
		$this->assertSame( rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ), $this->get_query_arg( $url, 'code_challenge' ) );
		$this->assertSame( 'S256', $this->get_query_arg( $url, 'code_challenge_method' ) );

		list( $wrapper, $client ) = $this->create_login_start_wrapper( false, false );
		$url = $wrapper->get_authentication_url();
		$this->assertSame( '', $this->get_query_arg( $url, 'code_challenge' ) );
		$this->assertSame( '', $client->get_code_verifier( $this->get_query_arg( $url, 'state' ) ) );

		unset( $_COOKIE[ OpenID_Connect_Generic_Client::BROWSER_COOKIE ] );
	}

	/**
	 * An existing cookie links the state even after headers are sent.
	 *
	 * @group ClientWrapperTests
	 * @group StateTests
	 */
	public function test_get_authentication_url_uses_existing_cookie_after_headers_sent() {
		$_COOKIE[ OpenID_Connect_Generic_Client::BROWSER_COOKIE ] = str_repeat( 'b', 32 );
		list( $wrapper, $client ) = $this->create_login_start_wrapper( true );

		$url = $wrapper->get_authentication_url();

		$this->assertStringStartsWith( 'https://idp.example.com/authorize?', $url );
		$this->assertTrue( $client->is_state_bound_to_browser( $this->get_query_arg( $url, 'state' ) ) );

		unset( $_COOKIE[ OpenID_Connect_Generic_Client::BROWSER_COOKIE ] );
	}

	/**
	 * Without a cookie and with headers sent, the login starts through the login page,
	 * which links the state and continues to the IDP URL built by the filters at render time.
	 *
	 * @group ClientWrapperTests
	 * @group StateTests
	 */
	public function test_login_start_links_state_and_redirects_to_filtered_url() {
		unset( $_COOKIE[ OpenID_Connect_Generic_Client::BROWSER_COOKIE ] );
		list( $render_wrapper ) = $this->create_login_start_wrapper( true );

		$add_hint = static function ( $url ) {
			return add_query_arg( 'kc_idp_hint', 'render-time', $url );
		};
		add_filter( 'openid-connect-generic-auth-url', $add_hint );
		$start_url = $render_wrapper->get_authentication_url();
		remove_filter( 'openid-connect-generic-auth-url', $add_hint );

		$this->assertStringStartsWith( wp_login_url(), $start_url );
		$state = $this->get_query_arg( $start_url, OpenID_Connect_Generic_Client_Wrapper::LOGIN_START_QUERY_VAR );

		list( $login_wrapper, $login_client ) = $this->create_login_start_wrapper( false );
		$_GET = array(
			OpenID_Connect_Generic_Client_Wrapper::LOGIN_START_QUERY_VAR => $state,
			'login_hint' => 'user@example.com',
			'state'      => 'attacker-state',
			'client_id'  => 'attacker-client',
			'acr_values' => 'none',
		);
		$redirect = $this->capture_login_init_redirect( $login_wrapper );
		$_GET = array();

		$this->assertStringStartsWith( 'https://idp.example.com/authorize?', $redirect );
		$this->assertSame( $state, $this->get_query_arg( $redirect, 'state' ), 'The plugin state must not be overridden.' );
		$this->assertSame( 'test_client', $this->get_query_arg( $redirect, 'client_id' ), 'The client ID must not be overridden.' );
		$this->assertSame( '', $this->get_query_arg( $redirect, 'acr_values' ), 'acr_values comes only from the settings or the shortcode.' );
		$this->assertSame( 'render-time', $this->get_query_arg( $redirect, 'kc_idp_hint' ), 'Render-time filters should still apply.' );
		$this->assertSame( 'user@example.com', $this->get_query_arg( $redirect, 'login_hint' ), 'Extra arguments should pass through.' );
		$this->assertTrue( $login_client->is_state_bound_to_browser( $state ) );

		unset( $_COOKIE[ OpenID_Connect_Generic_Client::BROWSER_COOKIE ] );
	}

	/**
	 * A login start link already used by another browser is refused.
	 *
	 * @group ClientWrapperTests
	 * @group StateTests
	 */
	public function test_login_start_refuses_state_linked_to_other_browser() {
		unset( $_COOKIE[ OpenID_Connect_Generic_Client::BROWSER_COOKIE ] );
		list( $render_wrapper, $client ) = $this->create_login_start_wrapper( true );
		$state = $this->get_query_arg( $render_wrapper->get_authentication_url(), OpenID_Connect_Generic_Client_Wrapper::LOGIN_START_QUERY_VAR );
		$client->bind_state( $state, str_repeat( 'c', 32 ) );

		list( $login_wrapper ) = $this->create_login_start_wrapper( false );
		$_GET = array( OpenID_Connect_Generic_Client_Wrapper::LOGIN_START_QUERY_VAR => $state );
		$redirect = $this->capture_login_init_redirect( $login_wrapper );
		$_GET = array();

		$this->assertStringContainsString( 'login-error=invalid-state', $redirect );

		unset( $_COOKIE[ OpenID_Connect_Generic_Client::BROWSER_COOKIE ] );
	}

	/**
	 * The login page sets the browser cookie and does nothing else without a start argument.
	 *
	 * @group ClientWrapperTests
	 * @group StateTests
	 */
	public function test_login_init_sets_browser_cookie() {
		unset( $_COOKIE[ OpenID_Connect_Generic_Client::BROWSER_COOKIE ] );
		list( $wrapper, $client ) = $this->create_login_start_wrapper( false );
		$_GET = array();

		$this->assertSame( '', $this->capture_login_init_redirect( $wrapper ) );
		$this->assertNotSame( '', $client->get_browser_id() );

		unset( $_COOKIE[ OpenID_Connect_Generic_Client::BROWSER_COOKIE ] );
	}

	/**
	 * Build a client wrapper with existing-user linking enabled.
	 *
	 * @param bool   $link_unverified_users  Whether linking without a verified email is allowed.
	 * @param bool   $identify_with_username Whether users are matched by user name.
	 * @param string $email_format           The Email Formatting setting.
	 *
	 * @return OpenID_Connect_Generic_Client_Wrapper
	 */
	private function create_linking_client_wrapper( bool $link_unverified_users, bool $identify_with_username = false, string $email_format = '{email}' ): OpenID_Connect_Generic_Client_Wrapper {
		$settings = new OpenID_Connect_Generic_Option_Settings(
			array(
				'link_existing_users'      => 1,
				'link_unverified_users'    => $link_unverified_users ? 1 : 0,
				'identify_with_username'   => $identify_with_username,
				'create_if_does_not_exist' => 0,
				'identity_key'             => 'preferred_username',
				'nickname_key'             => 'preferred_username',
				'email_format'             => $email_format,
				'displayname_format'       => '',
			)
		);

		return new OpenID_Connect_Generic_Client_Wrapper(
			$this->createMock( OpenID_Connect_Generic_Client::class ),
			$settings,
			$this->createMock( OpenID_Connect_Generic_Option_Logger::class )
		);
	}

	/**
	 * Scenarios for linking an existing user by email.
	 *
	 * @return array<string, array{0: mixed, 1: bool, 2: string|null}>
	 */
	public function link_by_email_provider(): array {
		return array(
			'verified'                       => array( true, false, null ),
			'verified as string'             => array( 'true', false, null ),
			'not verified'                   => array( false, false, 'link-email-not-verified' ),
			'not verified with opt-in'       => array( false, true, 'link-email-not-verified' ),
			'not verified as string'         => array( 'false', true, 'link-email-not-verified' ),
			'claim missing'                  => array( null, false, 'link-requires-verified-email' ),
			'claim missing with opt-in'      => array( null, true, null ),
			'claim unrecognized'             => array( 'yes', false, 'link-requires-verified-email' ),
			'claim unrecognized with opt-in' => array( 'yes', true, null ),
		);
	}

	/**
	 * Linking by email follows the email_verified claim and the opt-in setting.
	 *
	 * @dataProvider link_by_email_provider
	 * @group ClientWrapperTests
	 *
	 * @param mixed       $email_verified        The email_verified claim value, or null to omit it.
	 * @param bool        $link_unverified_users Whether linking without a verified email is allowed.
	 * @param string|null $expected_error        Expected WP_Error code, or null when the user should be linked.
	 */
	public function test_link_existing_user_by_email( $email_verified, bool $link_unverified_users, ?string $expected_error ) {
		$user_id = self::factory()->user->create( array( 'user_email' => 'linked@example.com' ) );
		$user_claim = array(
			'email'              => 'linked@example.com',
			'preferred_username' => 'idp-user',
		);
		if ( null !== $email_verified ) {
			$user_claim['email_verified'] = $email_verified;
		}

		$result = $this->create_linking_client_wrapper( $link_unverified_users )->create_new_user( 'new-subject', $user_claim );

		if ( null === $expected_error ) {
			$this->assertInstanceOf( WP_User::class, $result );
			$this->assertSame( $user_id, $result->ID );
			$this->assertSame( 'new-subject', get_user_option( 'openid-connect-generic-subject-identity', $user_id ) );
		} else {
			$this->assertWPError( $result );
			$this->assertSame( $expected_error, $result->get_error_code() );
			$this->assertFalse( get_user_option( 'openid-connect-generic-subject-identity', $user_id ) );
		}
	}

	/**
	 * Email formats, email claims and settings for linking with email_verified true.
	 *
	 * @return array<string, array{0: string, 1: string, 2: bool, 3: string|null}>
	 */
	public function link_by_formatted_email_provider(): array {
		return array(
			'format gives the email claim'               => array( '{upn}', 'linked@example.com', false, null ),
			'format gives the email claim in other case' => array( '{upn}', 'Linked@Example.com', false, null ),
			'format gives another address'               => array( '{upn}', 'other@example.com', false, 'link-requires-verified-email' ),
			'format gives another address, with opt-in'  => array( '{upn}', 'other@example.com', true, null ),
			'format builds the address from a name'      => array( '{preferred_username}@example.com', 'other@example.com', false, 'link-requires-verified-email' ),
		);
	}

	/**
	 * A true email_verified claim only counts when the linked address is the email claim.
	 *
	 * @dataProvider link_by_formatted_email_provider
	 * @group ClientWrapperTests
	 *
	 * @param string      $email_format          The Email Formatting setting.
	 * @param string      $email_claim           The email claim.
	 * @param bool        $link_unverified_users Whether linking without a verified email is allowed.
	 * @param string|null $expected_error        Expected WP_Error code, or null when the user should be linked.
	 */
	public function test_link_existing_user_by_formatted_email( string $email_format, string $email_claim, bool $link_unverified_users, ?string $expected_error ) {
		$user_id = self::factory()->user->create( array( 'user_email' => 'linked@example.com' ) );
		$user_claim = array(
			'email'              => $email_claim,
			'email_verified'     => true,
			'upn'                => 'linked@example.com',
			'preferred_username' => 'linked',
		);

		$result = $this->create_linking_client_wrapper( $link_unverified_users, false, $email_format )->create_new_user( 'new-subject', $user_claim );

		if ( null === $expected_error ) {
			$this->assertInstanceOf( WP_User::class, $result );
			$this->assertSame( $user_id, $result->ID );
		} else {
			$this->assertWPError( $result );
			$this->assertSame( $expected_error, $result->get_error_code() );
			$this->assertFalse( get_user_option( 'openid-connect-generic-subject-identity', $user_id ) );
		}
	}

	/**
	 * A true email_verified doesn't cover an address taken from a list claim, so linking by it requires the opt-in.
	 *
	 * @group ClientWrapperTests
	 */
	public function test_link_existing_user_by_list_claim_email_requires_opt_in() {
		$user_id = self::factory()->user->create( array( 'user_email' => 'linked@example.com' ) );
		$user_claim = array(
			'emails'             => array( 'linked@example.com', 'other@example.com' ),
			'email_verified'     => true,
			'preferred_username' => 'linked',
		);

		$refused = $this->create_linking_client_wrapper( false, false, '{emails}' )->create_new_user( 'new-subject', $user_claim );
		$this->assertWPError( $refused );
		$this->assertSame( 'link-requires-verified-email', $refused->get_error_code() );

		$linked = $this->create_linking_client_wrapper( true, false, '{emails}' )->create_new_user( 'new-subject', $user_claim );
		$this->assertInstanceOf( WP_User::class, $linked );
		$this->assertSame( $user_id, $linked->ID );
	}

	/**
	 * Linking by user name requires the opt-in setting, whatever the email claim says.
	 *
	 * @group ClientWrapperTests
	 */
	public function test_link_existing_user_by_username_requires_opt_in() {
		$user_id = self::factory()->user->create( array( 'user_login' => 'idp-user' ) );
		$user_claim = array(
			'email'              => 'someone@example.com',
			'email_verified'     => true,
			'preferred_username' => 'idp-user',
		);

		$refused = $this->create_linking_client_wrapper( false, true )->create_new_user( 'new-subject', $user_claim );
		$this->assertWPError( $refused );
		$this->assertSame( 'link-requires-verified-email', $refused->get_error_code() );

		$linked = $this->create_linking_client_wrapper( true, true )->create_new_user( 'new-subject', $user_claim );
		$this->assertInstanceOf( WP_User::class, $linked );
		$this->assertSame( $user_id, $linked->ID );
	}

	/**
	 * A user linked to another identity keeps that link, whatever the email claim says.
	 *
	 * @dataProvider existing_link_email_provider
	 * @group ClientWrapperTests
	 *
	 * @param mixed $email_verified        The email_verified claim value, or null to omit it.
	 * @param bool  $link_unverified_users Whether linking without a verified email is allowed.
	 */
	public function test_link_existing_user_keeps_existing_identity( $email_verified, bool $link_unverified_users ) {
		$user_id = self::factory()->user->create( array( 'user_email' => 'linked@example.com' ) );
		update_user_option( $user_id, 'openid-connect-generic-subject-identity', 'original-subject', true );
		$user_claim = array(
			'email'              => 'linked@example.com',
			'preferred_username' => 'idp-user',
		);
		if ( null !== $email_verified ) {
			$user_claim['email_verified'] = $email_verified;
		}

		$result = $this->create_linking_client_wrapper( $link_unverified_users )->create_new_user( 'new-subject', $user_claim );

		$this->assertWPError( $result );
		$this->assertSame( 'link-identity-mismatch', $result->get_error_code() );
		$this->assertSame( 'original-subject', get_user_option( 'openid-connect-generic-subject-identity', $user_id ) );
	}

	/**
	 * Email claim scenarios for a user that is already linked.
	 *
	 * @return array<string, array{0: mixed, 1: bool}>
	 */
	public function existing_link_email_provider(): array {
		return array(
			'verified'                  => array( true, false ),
			'verified with opt-in'      => array( true, true ),
			'claim missing with opt-in' => array( null, true ),
		);
	}

	/**
	 * A login with the identity already stored on the user still links.
	 *
	 * @group ClientWrapperTests
	 */
	public function test_link_existing_user_with_same_identity() {
		$user_id = self::factory()->user->create( array( 'user_email' => 'linked@example.com' ) );
		update_user_option( $user_id, 'openid-connect-generic-subject-identity', 'original-subject', true );
		$user_claim = array(
			'email'              => 'linked@example.com',
			'email_verified'     => true,
			'preferred_username' => 'idp-user',
		);

		$result = $this->create_linking_client_wrapper( false )->create_new_user( 'original-subject', $user_claim );

		$this->assertInstanceOf( WP_User::class, $result );
		$this->assertSame( $user_id, $result->ID );
	}

	/**
	 * With user creation also on, a login matching a user linked to another identity
	 * is refused rather than given a new account.
	 *
	 * @group ClientWrapperTests
	 */
	public function test_link_existing_user_with_creation_keeps_existing_identity() {
		$user_id = self::factory()->user->create( array( 'user_email' => 'linked@example.com' ) );
		update_user_option( $user_id, 'openid-connect-generic-subject-identity', 'original-subject', true );
		$wrapper = $this->create_linking_client_wrapper( false );
		$settings = new ReflectionProperty( OpenID_Connect_Generic_Client_Wrapper::class, 'settings' );
		$settings->setAccessible( true );
		$settings->getValue( $wrapper )->create_if_does_not_exist = 1;

		$result = $wrapper->create_new_user(
			'new-subject',
			array(
				'email'              => 'linked@example.com',
				'email_verified'     => true,
				'preferred_username' => 'idp-user',
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'original-subject', get_user_option( 'openid-connect-generic-subject-identity', $user_id ) );
		$this->assertSame( 1, count( get_users( array( 'search' => 'linked@example.com', 'search_columns' => array( 'user_email' ) ) ) ) );
	}

	/**
	 * Linking by user name never replaces an existing link to another identity.
	 *
	 * @group ClientWrapperTests
	 */
	public function test_link_existing_user_by_username_never_replaces_identity() {
		$user_id = self::factory()->user->create( array( 'user_login' => 'idp-user' ) );
		update_user_option( $user_id, 'openid-connect-generic-subject-identity', 'original-subject', true );
		$user_claim = array(
			'email'              => 'someone@example.com',
			'email_verified'     => true,
			'preferred_username' => 'idp-user',
		);

		$result = $this->create_linking_client_wrapper( true, true )->create_new_user( 'new-subject', $user_claim );

		$this->assertWPError( $result );
		$this->assertSame( 'link-identity-mismatch', $result->get_error_code() );
		$this->assertSame( 'original-subject', get_user_option( 'openid-connect-generic-subject-identity', $user_id ) );
	}

	/**
	 * Email claims compared with a user whose email is linked@example.com.
	 *
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public function link_by_email_address_provider(): array {
		return array(
			'same address'                  => array( 'linked@example.com', true ),
			'different letter case'         => array( 'Linked@Example.COM', true ),
			'surrounding space'             => array( ' linked@example.com ', true ),
			'accented letter in domain'     => array( 'linked@exämple.com', false ),
			'accented letter in local part' => array( 'línked@example.com', false ),
		);
	}

	/**
	 * Linking by email requires the claim to be the user's own address.
	 *
	 * @dataProvider link_by_email_address_provider
	 * @group ClientWrapperTests
	 *
	 * @param string $claim_email The email claim.
	 * @param bool   $links       Whether the user should be linked.
	 */
	public function test_link_existing_user_by_email_requires_same_address( string $claim_email, bool $links ) {
		$user_id = self::factory()->user->create( array( 'user_email' => 'linked@example.com' ) );
		$user_claim = array(
			'email'              => $claim_email,
			'email_verified'     => true,
			'preferred_username' => 'idp-user',
		);

		$result = $this->create_linking_client_wrapper( false )->create_new_user( 'new-subject', $user_claim );

		if ( $links ) {
			$this->assertInstanceOf( WP_User::class, $result );
			$this->assertSame( $user_id, $result->ID );
		} else {
			$this->assertWPError( $result );
			$this->assertSame( 'link-user-mismatch', $result->get_error_code() );
			$this->assertFalse( get_user_option( 'openid-connect-generic-subject-identity', $user_id ) );
		}
	}

	/**
	 * Linking by user name still matches a user name that differs in letter case.
	 *
	 * @group ClientWrapperTests
	 */
	public function test_link_existing_user_by_username_ignores_letter_case() {
		$user_id = self::factory()->user->create( array( 'user_login' => 'idp-user' ) );
		$user_claim = array(
			'email'              => 'someone@example.com',
			'email_verified'     => true,
			'preferred_username' => 'IDP-User',
		);

		$result = $this->create_linking_client_wrapper( true, true )->create_new_user( 'new-subject', $user_claim );

		$this->assertInstanceOf( WP_User::class, $result );
		$this->assertSame( $user_id, $result->ID );
	}

	/**
	 * User name claims compared with a user whose user name is idp-user.
	 *
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public function link_by_username_provider(): array {
		return array(
			'same name'             => array( 'idp-user', true ),
			'different letter case' => array( 'Idp-User', true ),
			'accented letter'       => array( 'ídp-user', false ),
			'extra character'       => array( 'idp-user!', false ),
			'surrounding space'     => array( ' idp-user', false ),
			'email-style name'      => array( 'idp-user@example.com', true ),
			'email-style, different letter case' => array( 'Idp-User@example.com', true ),
			'email-style, accented letter' => array( 'ídp-user@example.com', false ),
			'email-style, extra character' => array( 'idp-user!@example.com', false ),
		);
	}

	/**
	 * Linking by user name requires the claim, without any email domain, to be the user's own user name.
	 *
	 * @dataProvider link_by_username_provider
	 * @group ClientWrapperTests
	 *
	 * @param string $claim_username The user name claim.
	 * @param bool   $links          Whether the user should be linked.
	 */
	public function test_link_existing_user_by_username_requires_same_name( string $claim_username, bool $links ) {
		$user_id = self::factory()->user->create( array( 'user_login' => 'idp-user' ) );
		$user_claim = array(
			'email'              => 'someone@example.com',
			'email_verified'     => true,
			'preferred_username' => $claim_username,
		);

		$result = $this->create_linking_client_wrapper( true, true )->create_new_user( 'new-subject', $user_claim );

		if ( $links ) {
			$this->assertInstanceOf( WP_User::class, $result );
			$this->assertSame( $user_id, $result->ID );
		} else {
			$this->assertWPError( $result );
			$this->assertSame( 'link-user-mismatch', $result->get_error_code() );
			$this->assertFalse( get_user_option( 'openid-connect-generic-subject-identity', $user_id ) );
		}
	}

	/**
	 * Identities looked up for a user whose stored identity is subject-abc.
	 *
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public function user_by_identity_provider(): array {
		return array(
			'same identity'         => array( 'subject-abc', true ),
			'different letter case' => array( 'Subject-ABC', false ),
			'accented letter'       => array( 'subject-äbc', false ),
		);
	}

	/**
	 * A user is found by identity only when the stored identity is the same string.
	 *
	 * @dataProvider user_by_identity_provider
	 * @group ClientWrapperTests
	 *
	 * @param string $subject_identity The identity to look up.
	 * @param bool   $found            Whether the user should be found.
	 */
	public function test_get_user_by_identity_requires_same_identity( string $subject_identity, bool $found ) {
		$user_id = self::factory()->user->create();
		update_user_option( $user_id, 'openid-connect-generic-subject-identity', 'subject-abc', true );

		$result = $this->client_wrapper->get_user_by_identity( $subject_identity );

		if ( $found ) {
			$this->assertInstanceOf( WP_User::class, $result );
			$this->assertSame( $user_id, $result->ID );
		} else {
			$this->assertFalse( $result );
		}
	}

	/**
	 * A user is found by an identity stored with the blog prefix.
	 *
	 * @group ClientWrapperTests
	 */
	public function test_get_user_by_identity_finds_blog_prefixed_identity() {
		$user_id = self::factory()->user->create();
		update_user_option( $user_id, 'openid-connect-generic-subject-identity', 'subject-abc' );

		$result = $this->client_wrapper->get_user_by_identity( 'subject-abc' );

		$this->assertInstanceOf( WP_User::class, $result );
		$this->assertSame( $user_id, $result->ID );
	}

	/**
	 * Of two users with similar identities, the one with the same identity is found.
	 *
	 * @group ClientWrapperTests
	 */
	public function test_get_user_by_identity_picks_same_identity_among_similar() {
		$other_id = self::factory()->user->create();
		update_user_option( $other_id, 'openid-connect-generic-subject-identity', 'Subject-ABC', true );
		$user_id = self::factory()->user->create();
		update_user_option( $user_id, 'openid-connect-generic-subject-identity', 'subject-abc', true );

		$this->assertSame( $user_id, $this->client_wrapper->get_user_by_identity( 'subject-abc' )->ID );
		$this->assertSame( $other_id, $this->client_wrapper->get_user_by_identity( 'Subject-ABC' )->ID );
	}

	/**
	 * Test that refresh_user_claim stores updated claims using user_option.
	 *
	 * @group ClientWrapperTests
	 * @group UserOptionTests
	 */
	public function test_refresh_user_claim_stores_with_user_option() {
		$user = $this->factory()->user->create_and_get();

		$token_response = array(
			'access_token'  => 'refreshed_access_token',
			'expires_in'    => 3600,
			'id_token'      => 'refreshed_id_token',
		);

		// Mock the client methods.
		$client = $this->createMock( OpenID_Connect_Generic_Client::class );

		$id_token_claim = array(
			'sub' => 'test_subject',
			'iss' => 'https://example.com',
			'aud' => 'test_client',
			'exp' => time() + 3600,
		);

		$user_claim = array(
			'sub'   => 'test_subject',
			'email' => 'refreshed@example.com',
			'name'  => 'Refreshed User',
		);

		$client->method( 'get_id_token_claim' )
			->willReturn( $id_token_claim );

		$client->method( 'validate_id_token_claim' )
			->willReturn( true );

		$client->method( 'get_user_claim' )
			->willReturn( $user_claim );

		$client->method( 'validate_user_claim' )
			->willReturn( true );

		$settings = new OpenID_Connect_Generic_Option_Settings(
			array(
				'endpoint_userinfo' => 'https://example.com/userinfo',
			)
		);

		$logger = $this->createMock( OpenID_Connect_Generic_Option_Logger::class );
		$client_wrapper = new OpenID_Connect_Generic_Client_Wrapper( $client, $settings, $logger );

		$result = $client_wrapper->refresh_user_claim( $user, $token_response );

		$this->assertIsArray( $result, 'Should return user claim array' );

		// Verify all three values are stored with user_option.
		$stored_token = get_user_option( 'openid-connect-generic-last-token-response', $user->ID );
		$this->assertEquals( 'refreshed_access_token', $stored_token['access_token'], 'Refreshed token should be stored with user_option' );

		$stored_id_claim = get_user_option( 'openid-connect-generic-last-id-token-claim', $user->ID );
		$this->assertEquals( 'test_subject', $stored_id_claim['sub'], 'Refreshed ID claim should be stored with user_option' );

		$stored_user_claim = get_user_option( 'openid-connect-generic-last-user-claim', $user->ID );
		$this->assertEquals( 'refreshed@example.com', $stored_user_claim['email'], 'Refreshed user claim should be stored with user_option' );
	}

	/**
	 * Create a client wrapper whose client returns the given logout token claims.
	 *
	 * @param array|WP_Error $claims The claims, or error, the logout token validates to.
	 *
	 * @return OpenID_Connect_Generic_Client_Wrapper
	 */
	private function create_backchannel_wrapper( $claims ) {
		$client = $this->createMock( OpenID_Connect_Generic_Client::class );
		$client->method( 'validate_logout_token' )->willReturn( $claims );

		return new OpenID_Connect_Generic_Client_Wrapper(
			$client,
			new OpenID_Connect_Generic_Option_Settings( array( 'backchannel_logout' => 1 ) ),
			new OpenID_Connect_Generic_Option_Logger( 'error', false, 10, true )
		);
	}

	/**
	 * Create a user linked to the identity provider, with two sessions from different IDP sessions.
	 *
	 * @return array The user ID and the session manager.
	 */
	private function create_linked_user_with_sessions() {
		$user_id = self::factory()->user->create();
		update_user_option( $user_id, 'openid-connect-generic-subject-identity', 'idp-user-1', true );

		$manager = WP_Session_Tokens::get_instance( $user_id );
		foreach ( array( 'sid-one', 'sid-two' ) as $sid ) {
			$token   = $manager->create( time() + HOUR_IN_SECONDS );
			$session = $manager->get( $token );
			$session[ OpenID_Connect_Generic_Client_Wrapper::SESSION_ID_KEY ] = $sid;
			$manager->update( $token, $session );
		}

		return array( $user_id, $manager );
	}

	/**
	 * Test that a logout token with a sid ends only that session.
	 *
	 * @group ClientWrapperTests
	 */
	public function test_backchannel_logout_with_sid_ends_only_that_session() {
		list( $user_id, $manager ) = $this->create_linked_user_with_sessions();
		$claims = array(
			'jti' => 'jti-sid',
			'exp' => time() + 300,
			'sub' => 'idp-user-1',
			'sid' => 'sid-one',
		);

		$this->assertTrue( $this->create_backchannel_wrapper( $claims )->backchannel_logout( 'token' ) );

		$remaining = array_column( $manager->get_all(), OpenID_Connect_Generic_Client_Wrapper::SESSION_ID_KEY );
		$this->assertSame( array( 'sid-two' ), $remaining );
	}

	/**
	 * Test that a logout token with only a sub ends all the user's sessions, and fires the action.
	 *
	 * @group ClientWrapperTests
	 */
	public function test_backchannel_logout_with_sub_ends_all_sessions() {
		list( $user_id, $manager ) = $this->create_linked_user_with_sessions();
		$claims = array(
			'jti' => 'jti-sub',
			'exp' => time() + 300,
			'sub' => 'idp-user-1',
		);

		$logged_out = 0;
		add_action(
			'openid-connect-generic-backchannel-logout',
			function ( $user ) use ( &$logged_out ) {
				$logged_out = $user->ID;
			}
		);

		$this->assertTrue( $this->create_backchannel_wrapper( $claims )->backchannel_logout( 'token' ) );
		$this->assertSame( array(), $manager->get_all() );
		$this->assertSame( $user_id, $logged_out );
	}

	/**
	 * Test that an integer sub in a logout token matches the user, like an ID token's sub.
	 *
	 * @group ClientWrapperTests
	 */
	public function test_backchannel_logout_with_integer_sub() {
		$user_id = self::factory()->user->create();
		update_user_option( $user_id, 'openid-connect-generic-subject-identity', '12345', true );
		$manager = WP_Session_Tokens::get_instance( $user_id );
		$manager->create( time() + HOUR_IN_SECONDS );
		$claims = array(
			'jti' => 'jti-int-sub',
			'exp' => time() + 300,
			'sub' => 12345,
		);

		$this->assertTrue( $this->create_backchannel_wrapper( $claims )->backchannel_logout( 'token' ) );
		$this->assertSame( array(), $manager->get_all() );
	}

	/**
	 * Test that a logout token with only a sid finds the user by their session.
	 *
	 * @group ClientWrapperTests
	 */
	public function test_backchannel_logout_with_only_sid_finds_the_user() {
		list( $user_id, $manager ) = $this->create_linked_user_with_sessions();
		$claims = array(
			'jti' => 'jti-sid-only',
			'exp' => time() + 300,
			'sid' => 'sid-two',
		);

		$this->assertTrue( $this->create_backchannel_wrapper( $claims )->backchannel_logout( 'token' ) );

		$remaining = array_column( $manager->get_all(), OpenID_Connect_Generic_Client_Wrapper::SESSION_ID_KEY );
		$this->assertSame( array( 'sid-one' ), $remaining );
	}

	/**
	 * Test that a sid only token which matches no session exactly ends nothing.
	 *
	 * The user is found with a text search of their sessions, so the sid could match
	 * other text in them, like the "login" key every session has.
	 *
	 * @group ClientWrapperTests
	 */
	public function test_backchannel_logout_with_only_sid_never_ends_other_sessions() {
		list( $user_id, $manager ) = $this->create_linked_user_with_sessions();
		$claims = array(
			'jti' => 'jti-sid-partial',
			'exp' => time() + 300,
			'sid' => 'login',
		);

		$this->assertTrue( $this->create_backchannel_wrapper( $claims )->backchannel_logout( 'token' ) );
		$this->assertCount( 2, $manager->get_all() );
	}

	/**
	 * Test that a reused logout token and an invalid token are rejected.
	 *
	 * @group ClientWrapperTests
	 */
	public function test_backchannel_logout_rejects_replayed_and_invalid_tokens() {
		$claims  = array(
			'jti' => 'jti-replay',
			'exp' => time() + 300,
			'sub' => 'nobody-here',
		);
		$wrapper = $this->create_backchannel_wrapper( $claims );

		// An unknown user is still a valid logout, with nothing to end.
		$this->assertTrue( $wrapper->backchannel_logout( 'token' ) );
		$this->assertSame( 'logout-token-replayed', $wrapper->backchannel_logout( 'token' )->get_error_code() );

		$invalid = $this->create_backchannel_wrapper( new WP_Error( 'jwt-verification-failed', 'Bad signature.' ) );
		$this->assertSame( 'jwt-verification-failed', $invalid->backchannel_logout( 'token' )->get_error_code() );
	}

	/**
	 * Test that the sid from the ID token is saved in the WordPress session at login.
	 *
	 * @group ClientWrapperTests
	 */
	public function test_login_user_saves_the_identity_provider_session_id() {
		$user = self::factory()->user->create_and_get();

		$this->client_wrapper->login_user( $user, array( 'expires_in' => 3600 ), array( 'sid' => 'sid-at-login' ), array(), 'idp-user-2' );

		$sessions = WP_Session_Tokens::get_instance( $user->ID )->get_all();
		$this->assertSame( 'sid-at-login', end( $sessions )[ OpenID_Connect_Generic_Client_Wrapper::SESSION_ID_KEY ] );
	}

	/**
	 * Test that a sid with database wildcards can't match another user's sessions.
	 *
	 * @group ClientWrapperTests
	 */
	public function test_backchannel_logout_sid_wildcards_match_nobody() {
		list( $user_id, $manager ) = $this->create_linked_user_with_sessions();

		foreach ( array( '%', 'sid-%', 'sid-___', '_' ) as $i => $sid ) {
			$claims = array(
				'jti' => 'jti-wildcard-' . $i,
				'exp' => time() + 300,
				'sid' => $sid,
			);
			$this->assertTrue( $this->create_backchannel_wrapper( $claims )->backchannel_logout( 'token' ) );
		}

		$this->assertCount( 2, $manager->get_all(), 'No session should be ended by a wildcard sid' );
	}

	/**
	 * Test that a sid only logout finds the user whose session has that sid, even when another user's session data contains it.
	 *
	 * @group ClientWrapperTests
	 */
	public function test_backchannel_logout_with_only_sid_skips_users_whose_sessions_only_contain_it() {
		// A user listed first whose session's user agent contains the sid in quotes.
		$other_id = self::factory()->user->create( array( 'user_login' => 'aaa-other' ) );
		$other_manager = WP_Session_Tokens::get_instance( $other_id );
		$other_token = $other_manager->create( time() + HOUR_IN_SECONDS );
		$other_session = $other_manager->get( $other_token );
		$other_session['ua'] = 'x"sid-two"y';
		$other_manager->update( $other_token, $other_session );

		list( $user_id, $manager ) = $this->create_linked_user_with_sessions();
		$claims = array(
			'jti' => 'jti-sid-in-ua',
			'exp' => time() + 300,
			'sid' => 'sid-two',
		);

		$this->assertTrue( $this->create_backchannel_wrapper( $claims )->backchannel_logout( 'token' ) );

		$remaining = array_column( $manager->get_all(), OpenID_Connect_Generic_Client_Wrapper::SESSION_ID_KEY );
		$this->assertSame( array( 'sid-one' ), $remaining );
		$this->assertCount( 1, $other_manager->get_all() );
	}

	/**
	 * Test that a used logout token is remembered for as long as it could still be accepted, including clock skew.
	 *
	 * @group ClientWrapperTests
	 */
	public function test_backchannel_logout_remembers_tokens_through_clock_skew() {
		$claims = array(
			'jti' => 'jti-skew',
			'exp' => time() + 300,
			'sub' => 'nobody-here',
		);

		$this->assertTrue( $this->create_backchannel_wrapper( $claims )->backchannel_logout( 'token' ) );

		$timeout = (int) get_option( '_transient_timeout_openid-connect-generic-logout-' . md5( 'jti-skew' ) );
		$this->assertGreaterThanOrEqual( time() + 300 + OpenID_Connect_Generic_JWT_Validator::ALLOWED_CLOCK_SKEW - 5, $timeout );
	}

	/**
	 * Test that a valid logout token gets a 200 response, and an invalid one a 400 without details.
	 *
	 * @group ClientWrapperTests
	 */
	public function test_backchannel_logout_callback_responses() {
		list( $status, $body ) = $this->create_backchannel_wrapper(
			array(
				'jti' => 'jti-callback',
				'exp' => time() + 300,
				'sub' => 'nobody-here',
			)
		)->get_backchannel_logout_response( 'token' );
		$this->assertSame( 200, $status );
		$this->assertSame( array(), $body );

		list( $status, $body ) = $this->create_backchannel_wrapper( new WP_Error( 'jwks-keys-expired', 'Internal detail.' ) )->get_backchannel_logout_response( 'token' );
		$this->assertSame( 400, $status );
		$this->assertSame( 'invalid_request', $body['error'] );
		$this->assertStringNotContainsString( 'Internal detail', wp_json_encode( $body ) );
	}

	/**
	 * Test that a logout token with a sub and a sid that matches no session ends nothing.
	 *
	 * @group ClientWrapperTests
	 */
	public function test_backchannel_logout_with_sub_and_unknown_sid_ends_nothing() {
		list( $user_id, $manager ) = $this->create_linked_user_with_sessions();
		$manager->create( time() + HOUR_IN_SECONDS );
		$claims = array(
			'jti' => 'jti-unknown-sid',
			'exp' => time() + 300,
			'sub' => 'idp-user-1',
			'sid' => 'sid-gone',
		);

		$this->assertTrue( $this->create_backchannel_wrapper( $claims )->backchannel_logout( 'token' ) );
		$this->assertCount( 3, $manager->get_all() );
	}

	/**
	 * Test that a sid saved as a number at login matches the same sid as a string in a logout token.
	 *
	 * @group ClientWrapperTests
	 */
	public function test_backchannel_logout_matches_a_sid_saved_as_a_number() {
		list( $user_id, $manager ) = $this->create_linked_user_with_sessions();
		$token = $manager->create( time() + HOUR_IN_SECONDS );
		$session = $manager->get( $token );
		$session[ OpenID_Connect_Generic_Client_Wrapper::SESSION_ID_KEY ] = 12345;
		$manager->update( $token, $session );
		$claims = array(
			'jti' => 'jti-numeric-sid',
			'exp' => time() + 300,
			'sub' => 'idp-user-1',
			'sid' => '12345',
		);

		$this->assertTrue( $this->create_backchannel_wrapper( $claims )->backchannel_logout( 'token' ) );

		$remaining = array_column( $manager->get_all(), OpenID_Connect_Generic_Client_Wrapper::SESSION_ID_KEY );
		$this->assertSame( array( 'sid-one', 'sid-two' ), $remaining );
	}

	/**
	 * Test that the back-channel logout endpoint is only registered when the setting is on.
	 *
	 * @group ClientWrapperTests
	 */
	public function test_backchannel_logout_endpoint_follows_the_setting() {
		set_current_screen( 'dashboard' );
		$client = $this->createMock( OpenID_Connect_Generic_Client::class );
		$logger = $this->createMock( OpenID_Connect_Generic_Option_Logger::class );

		foreach ( array( 0, 1 ) as $enabled ) {
			remove_all_actions( 'wp_ajax_nopriv_openid-connect-backchannel-logout' );
			remove_all_actions( 'wp_ajax_openid-connect-backchannel-logout' );
			$settings = new OpenID_Connect_Generic_Option_Settings( array( 'backchannel_logout' => $enabled ) );

			OpenID_Connect_Generic_Client_Wrapper::register( $client, $settings, $logger );

			$this->assertSame( (bool) $enabled, has_action( 'wp_ajax_nopriv_openid-connect-backchannel-logout' ), "nopriv, setting $enabled" );
			$this->assertSame( (bool) $enabled, has_action( 'wp_ajax_openid-connect-backchannel-logout' ), "logged in, setting $enabled" );
		}

		set_current_screen( 'front' );
	}
	/**
	 * Register a client wrapper with an end session endpoint, on its own hooks.
	 *
	 * @return void
	 */
	private function register_wrapper_with_end_session() {
		remove_all_actions( 'wp_logout' );
		remove_all_filters( 'woocommerce_logout_default_redirect_url' );
		remove_all_filters( 'logout_redirect' );

		OpenID_Connect_Generic_Client_Wrapper::register(
			$this->createMock( OpenID_Connect_Generic_Client::class ),
			new OpenID_Connect_Generic_Option_Settings( array( 'endpoint_end_session' => 'https://idp.example.com/logout' ) ),
			$this->createMock( OpenID_Connect_Generic_Option_Logger::class )
		);
	}

	/**
	 * Test that a WooCommerce logout sends the user to the end session endpoint.
	 *
	 * WooCommerce logs out with wp_logout() and redirects itself, so the logout_redirect
	 * filter never runs.
	 *
	 * @group ClientWrapperTests
	 */
	public function test_woocommerce_logout_redirects_to_end_session() {
		$this->register_wrapper_with_end_session();
		$user_id = self::factory()->user->create();
		update_user_option( $user_id, 'openid-connect-generic-last-token-response', array( 'id_token' => 'id-token-1' ) );
		$account = home_url( '/my-account/' );

		// Logout links built before logging out are left alone.
		$this->assertSame( $account, apply_filters( 'woocommerce_logout_default_redirect_url', $account ) );

		do_action( 'wp_logout', $user_id );

		$this->assertSame(
			'https://idp.example.com/logout?id_token_hint=id-token-1&post_logout_redirect_uri=' . rawurlencode( $account ),
			apply_filters( 'woocommerce_logout_default_redirect_url', $account )
		);
	}

	/**
	 * Test that a WooCommerce logout by a user who didn't log in with OpenID Connect is left alone.
	 *
	 * @group ClientWrapperTests
	 */
	public function test_woocommerce_logout_without_openid_connect_login_is_unchanged() {
		$this->register_wrapper_with_end_session();
		$user_id = self::factory()->user->create();
		$account = home_url( '/my-account/' );

		do_action( 'wp_logout', $user_id );

		$this->assertSame( $account, apply_filters( 'woocommerce_logout_default_redirect_url', $account ) );
	}

	/**
	 * Test that Disable SSL Verify only takes effect in local development.
	 *
	 * @group ClientWrapperTests
	 * @dataProvider ssl_verify_bypass_provider
	 *
	 * @param string $environment_type The environment type.
	 * @param bool   $debug            Whether WP_DEBUG is on.
	 * @param bool   $expected         Whether the setting takes effect.
	 */
	public function test_ssl_verify_bypass_only_in_local_development( $environment_type, $debug, $expected ) {
		$allowed = new ReflectionMethod( OpenID_Connect_Generic_Client_Wrapper::class, 'is_ssl_verify_bypass_allowed' );
		$allowed->setAccessible( true );

		$this->assertSame( $expected, $allowed->invoke( null, $environment_type, $debug ) );
	}

	/**
	 * Environment types and debug modes, and whether Disable SSL Verify takes effect.
	 *
	 * @return array
	 */
	public function ssl_verify_bypass_provider() {
		return array(
			'local with debug'       => array( 'local', true, true ),
			'local without debug'    => array( 'local', false, false ),
			'development with debug' => array( 'development', true, false ),
			'staging with debug'     => array( 'staging', true, false ),
			'production with debug'  => array( 'production', true, false ),
		);
	}

	/**
	 * Test that outgoing requests keep TLS verification outside local development.
	 *
	 * The test site has no environment type set, so WordPress treats it as production.
	 *
	 * @group ClientWrapperTests
	 */
	public function test_alter_request_keeps_ssl_verify_outside_local_development() {
		if ( 'local' === wp_get_environment_type() ) {
			$this->markTestSkipped( 'The test site is a local environment.' );
		}

		$wrapper = new OpenID_Connect_Generic_Client_Wrapper(
			$this->createMock( OpenID_Connect_Generic_Client::class ),
			new OpenID_Connect_Generic_Option_Settings( array( 'no_sslverify' => 1 ) ),
			$this->createMock( OpenID_Connect_Generic_Option_Logger::class )
		);

		$request = $wrapper->alter_request( array(), 'get-authentication-token' );

		$this->assertArrayNotHasKey( 'sslverify', $request );
	}
}
