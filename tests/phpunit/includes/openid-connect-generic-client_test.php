<?php
/**
 * Class OpenID_Connect_Generic_Client_Test
 *
 * @package   OpenID_Connect_Generic
 */

/**
 * Plugin OIDC/oAuth client class test case.
 */
class OpenID_Connect_Generic_Client_Test extends WP_UnitTestCase {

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
	 * Test plugin get_redirect_uri() method.
	 *
	 * @group ClientTests
	 */
	public function test_plugin_client_get_redirect_uri() {

		$this->assertTrue( true, 'Needs Unit Tests.' );

	}

	/**
	 * An error response is always reported as text, because some providers send `error` as an object.
	 *
	 * @dataProvider token_error_provider
	 *
	 * @group ClientTests
	 *
	 * @param string     $body    The token response's body.
	 * @param string|int $code    The expected error code.
	 * @param string     $message The expected error message.
	 */
	public function test_token_response_errors_are_text( $body, $code, $message ) {
		$result = $this->create_client()->get_token_response( array( 'body' => $body ) );

		$this->assertWPError( $result );
		$this->assertSame( $code, $result->get_error_code() );
		$this->assertSame( $message, $result->get_error_message() );
		$this->assertSame( array( 'body' => $body ), $result->get_error_data(), 'The log gets the whole response.' );
	}

	/**
	 * Token responses that report an error.
	 *
	 * @return array
	 */
	public function token_error_provider() {
		return array(
			'standard'                 => array( '{"error":"invalid_grant","error_description":"Token is not active"}', 'invalid_grant', 'Token is not active' ),
			'no description'           => array( '{"error":"invalid_grant"}', 'invalid_grant', 'invalid_grant' ),
			'error is an object'       => array( '{"error":{"code":400,"message":"Bad"}}', 'invalid-token', 'Invalid token.' ),
			'object and a description' => array( '{"error":{"code":400},"error_description":"Bad request"}', 'invalid-token', 'Bad request' ),
			'error is a number'        => array( '{"error":400}', 400, '400' ),
			'description is an object' => array( '{"error":"invalid_grant","error_description":{"a":1}}', 'invalid_grant', 'invalid_grant' ),
			'error is empty'           => array( '{"error":"","error_description":"Bad request"}', 'invalid-token', 'Bad request' ),
			'not an object'            => array( '"nope"', 'invalid-token', 'Invalid token.' ),
		);
	}

	/**
	 * Without a JWKS URI the ID token is read without a signature check, and the log explains what that relies on (#739).
	 *
	 * @group ClientTests
	 */
	public function test_empty_jwks_uri_relies_on_https_and_is_logged() {
		$logger = $this->createMock( OpenID_Connect_Generic_Option_Logger::class );
		$logger->expects( $this->once() )->method( 'log' )->with(
			$this->logicalAnd( $this->stringContains( 'signatures are not verified' ), $this->stringContains( 'HTTPS connection to the token endpoint' ) ),
			'jwks-not-configured-insecure'
		);
		$token = 'header.' . rtrim( strtr( base64_encode( '{"sub":"123"}' ), '+/', '-_' ), '=' ) . '.signature';

		$claim = $this->create_client( array(), $logger )->get_id_token_claim( array( 'id_token' => $token ) );

		$this->assertSame( array( 'sub' => '123' ), $claim );
	}

	/**
	 * With a JWKS URI whose keys can't be fetched, the login fails instead of skipping the signature check (#739).
	 *
	 * @group ClientTests
	 */
	public function test_unreachable_jwks_uri_never_skips_the_signature_check() {
		$unreachable = static function () {
			return new WP_Error( 'http_request_failed', 'Timed out' );
		};
		$header = rtrim( strtr( base64_encode( '{"alg":"RS256","kid":"a"}' ), '+/', '-_' ), '=' );
		$claims = rtrim( strtr( base64_encode( '{"sub":"123"}' ), '+/', '-_' ), '=' );

		add_filter( 'pre_http_request', $unreachable );
		$claim = $this->create_client( array( 'endpoint_jwks' => 'https://example.com/unreachable-jwks.json' ) )->get_id_token_claim( array( 'id_token' => $header . '.' . $claims . '.c2ln' ) );
		remove_filter( 'pre_http_request', $unreachable );

		$this->assertWPError( $claim );
	}

	/**
	 * An error in the user claim is always reported as text too.
	 *
	 * @group ClientTests
	 */
	public function test_user_claim_errors_are_text() {
		$client = $this->create_client();

		$standard = $client->validate_user_claim( array( 'error' => 'invalid_token', 'error_description' => 'Expired' ), array( 'sub' => '1' ) );
		$this->assertSame( 'invalid-user-claim-invalid_token', $standard->get_error_code() );
		$this->assertSame( 'Expired', $standard->get_error_message() );

		$description = $client->validate_user_claim( array( 'error' => 'invalid_token', 'error_description' => array( 'a' => 1 ) ), array( 'sub' => '1' ) );
		$this->assertSame( 'invalid-user-claim-invalid_token', $description->get_error_code() );
		$this->assertSame( 'Error from the IDP.', $description->get_error_message() );

		$claim = array( 'error' => array( 'code' => 401 ), 'error_description' => array( 'a' => 1 ) );
		$malformed = $client->validate_user_claim( $claim, array( 'sub' => '1' ) );
		$this->assertSame( 'invalid-user-claim', $malformed->get_error_code() );
		$this->assertSame( 'Error from the IDP.', $malformed->get_error_message() );
		$this->assertSame( $claim, $malformed->get_error_data(), 'The log gets the whole claim.' );
	}

	/**
	 * Test get_issuer_from_endpoint extracts base URL correctly.
	 *
	 * @dataProvider issuer_extraction_provider
	 * @group ClientTests
	 * @group IssuerValidation
	 *
	 * @param string $endpoint_url    The endpoint URL to test.
	 * @param string $expected_issuer The expected extracted issuer.
	 */
	public function test_get_issuer_from_endpoint( $endpoint_url, $expected_issuer ) {
		$client = $this->create_client();
		$actual = $client->get_issuer_from_endpoint( $endpoint_url );
		$this->assertEquals( $expected_issuer, $actual );
	}

	/**
	 * Data provider for issuer extraction tests.
	 *
	 * @return array Test cases with endpoint URLs and expected issuers.
	 */
	public function issuer_extraction_provider() {
		return array(
			'auth0_authorize'         => array(
				'https://dev-test.us.auth0.com/authorize',
				'https://dev-test.us.auth0.com',
			),
			'keycloak_with_path'      => array(
				'https://auth.example.com/realms/myrealm/protocol/openid-connect/auth',
				'https://auth.example.com',
			),
			'okta_with_path'          => array(
				'https://dev-123456.okta.com/oauth2/default/v1/authorize',
				'https://dev-123456.okta.com',
			),
			'with_non_standard_port'  => array(
				'https://localhost:8443/oauth/authorize',
				'https://localhost:8443',
			),
			'with_standard_https_port' => array(
				'https://example.com:443/authorize',
				'https://example.com',
			),
			'with_standard_http_port' => array(
				'http://example.com:80/authorize',
				'http://example.com',
			),
			'already_base_url'        => array(
				'https://example.com/',
				'https://example.com',
			),
			'no_trailing_slash'       => array(
				'https://example.com',
				'https://example.com',
			),
			'azure_ad'                => array(
				'https://login.microsoftonline.com/common/oauth2/v2.0/authorize',
				'https://login.microsoftonline.com',
			),
		);
	}

	/**
	 * Test validate_id_token_claim accepts matching issuer.
	 *
	 * @group ClientTests
	 * @group IssuerValidation
	 */
	public function test_validate_id_token_claim_with_matching_issuer() {
		$client = $this->create_client(
			array(
				'endpoint_login' => 'https://example.com/authorize',
				'client_id'      => 'test_client',
			)
		);

		$id_token_claim = array(
			'sub' => 'user123',
			'iss' => 'https://example.com',  // Matches derived issuer.
			'aud' => 'test_client',
			'exp' => time() + 3600,
			'iat' => time(),
		);

		$result = $client->validate_id_token_claim( $id_token_claim );
		$this->assertTrue( $result );
	}

	/**
	 * Test validate_id_token_claim rejects mismatched issuer.
	 *
	 * @group ClientTests
	 * @group IssuerValidation
	 */
	public function test_validate_id_token_claim_with_wrong_issuer() {
		$client = $this->create_client(
			array(
				'endpoint_login' => 'https://example.com/authorize',
				'client_id'      => 'test_client',
			)
		);

		$id_token_claim = array(
			'sub' => 'user123',
			'iss' => 'https://evil.com',  // Wrong issuer.
			'aud' => 'test_client',
			'exp' => time() + 3600,
			'iat' => time(),
		);

		$result = $client->validate_id_token_claim( $id_token_claim );
		$this->assertWPError( $result );
		$this->assertEquals( 'invalid-iss', $result->get_error_code() );
	}

	/**
	 * Test validate_id_token_claim with Auth0 style issuer.
	 * Note: Auth0 includes trailing slash in issuer, validation should handle both with/without.
	 *
	 * @group ClientTests
	 * @group IssuerValidation
	 */
	public function test_validate_id_token_claim_auth0_format() {
		$client = $this->create_client(
			array(
				'endpoint_login' => 'https://dev-emypzqmunz78not4.us.auth0.com/authorize',
				'client_id'      => 'test_client',
			)
		);

		$id_token_claim = array(
			'sub' => 'auth0|123456',
			'iss' => 'https://dev-emypzqmunz78not4.us.auth0.com/',  // Auth0 includes trailing slash in actual tokens.
			'aud' => 'test_client',
			'exp' => time() + 3600,
			'iat' => time(),
		);

		$result = $client->validate_id_token_claim( $id_token_claim );
		$this->assertTrue( $result );
	}

	/**
	 * Test validate_id_token_claim rejects expired token.
	 *
	 * @group ClientTests
	 * @group IssuerValidation
	 */
	public function test_validate_id_token_claim_rejects_expired() {
		$client = $this->create_client(
			array(
				'endpoint_login' => 'https://example.com/authorize',
				'client_id'      => 'test_client',
			)
		);

		$id_token_claim = array(
			'sub' => 'user123',
			'iss' => 'https://example.com',
			'aud' => 'test_client',
			'exp' => time() - 3600,  // Expired 1 hour ago.
			'iat' => time() - 7200,
		);

		$result = $client->validate_id_token_claim( $id_token_claim );
		$this->assertWPError( $result );
		$this->assertEquals( 'token-expired', $result->get_error_code() );
	}

	/**
	 * Test validate_id_token_claim allows a token that expired within the allowed clock skew.
	 *
	 * @group ClientTests
	 */
	public function test_validate_id_token_claim_allows_clock_skew() {
		$client = $this->create_client(
			array(
				'endpoint_login' => 'https://example.com/authorize',
				'client_id'      => 'test_client',
			)
		);

		$id_token_claim = array(
			'sub' => 'user123',
			'iss' => 'https://example.com',
			'aud' => 'test_client',
			'exp' => time() - 30,
			'iat' => time() - 3600,
		);
		$this->assertTrue( $client->validate_id_token_claim( $id_token_claim ) );

		$id_token_claim['exp'] = time() - 300;
		$result = $client->validate_id_token_claim( $id_token_claim );
		$this->assertWPError( $result );
		$this->assertSame( 'token-expired', $result->get_error_code() );
	}

	/**
	 * Test validate_id_token_claim rejects wrong audience.
	 *
	 * @group ClientTests
	 * @group IssuerValidation
	 */
	public function test_validate_id_token_claim_rejects_wrong_audience() {
		$client = $this->create_client(
			array(
				'endpoint_login' => 'https://example.com/authorize',
				'client_id'      => 'test_client',
			)
		);

		$id_token_claim = array(
			'sub' => 'user123',
			'iss' => 'https://example.com',
			'aud' => 'wrong_client',  // Wrong audience.
			'exp' => time() + 3600,
			'iat' => time(),
		);

		$result = $client->validate_id_token_claim( $id_token_claim );
		$this->assertWPError( $result );
		$this->assertEquals( 'invalid-aud', $result->get_error_code() );
	}

	/**
	 * Test validate_id_token_claim accepts audience as array.
	 *
	 * @group ClientTests
	 * @group IssuerValidation
	 */
	public function test_validate_id_token_claim_with_audience_array() {
		$client = $this->create_client(
			array(
				'endpoint_login' => 'https://example.com/authorize',
				'client_id'      => 'test_client',
			)
		);

		$id_token_claim = array(
			'sub' => 'user123',
			'iss' => 'https://example.com',
			'aud' => array( 'test_client', 'other_client' ),  // Audience as array.
			'exp' => time() + 3600,
			'iat' => time(),
		);

		$result = $client->validate_id_token_claim( $id_token_claim );
		$this->assertTrue( $result );
	}

	/**
	 * Test validate_id_token_claim uses configured issuer over derived issuer.
	 *
	 * @group ClientTests
	 * @group IssuerValidation
	 */
	public function test_validate_id_token_claim_with_explicit_issuer() {
		$client = $this->create_client(
			array(
				'endpoint_login' => 'https://login.example.com/authorize',
				'issuer'         => 'https://issuer.example.com', // Explicit issuer differs from login endpoint.
				'client_id'      => 'test_client',
			)
		);

		$id_token_claim = array(
			'sub' => 'user123',
			'iss' => 'https://issuer.example.com',  // Matches configured issuer, not derived from endpoint_login.
			'aud' => 'test_client',
			'exp' => time() + 3600,
			'iat' => time(),
		);

		$result = $client->validate_id_token_claim( $id_token_claim );
		$this->assertTrue( $result );
	}

	/**
	 * Test validate_id_token_claim with the Entra multitenant {tenantid} issuer.
	 *
	 * @group ClientTests
	 * @group IssuerValidation
	 */
	public function test_validate_id_token_claim_with_tenantid_issuer() {
		$client = $this->create_client(
			array(
				'endpoint_login' => 'https://login.microsoftonline.com/organizations/oauth2/v2.0/authorize',
				'issuer'         => 'https://login.microsoftonline.com/{tenantid}/v2.0',
			)
		);

		$tid = '72f988bf-86f1-41af-91ab-2d7cd011db47';
		$id_token_claim = array(
			'sub' => 'user123',
			'iss' => "https://login.microsoftonline.com/$tid/v2.0",
			'tid' => $tid,
			'aud' => 'test_client',
			'exp' => time() + 3600,
			'iat' => time(),
		);

		$this->assertTrue( $client->validate_id_token_claim( $id_token_claim ) );

		$id_token_claim['tid'] = '9188040d-6c67-4c5b-b112-36a304b66dad';
		$result = $client->validate_id_token_claim( $id_token_claim );
		$this->assertWPError( $result );
		$this->assertSame( 'invalid-iss', $result->get_error_code() );

		unset( $id_token_claim['tid'] );
		$result = $client->validate_id_token_claim( $id_token_claim );
		$this->assertWPError( $result );
		$this->assertSame( 'invalid-iss', $result->get_error_code() );
	}

	/**
	 * Test validate_user_claim compares the userinfo sub with the id_token sub.
	 *
	 * @group ClientTests
	 *
	 * @dataProvider user_claim_sub_provider
	 *
	 * @param array $user_claim     The userinfo claims.
	 * @param array $id_token_claim The id_token claims.
	 * @param bool  $valid          Whether the claims should match.
	 */
	public function test_validate_user_claim_sub( $user_claim, $id_token_claim, $valid ) {
		$client = $this->create_client();
		$result = $client->validate_user_claim( $user_claim, $id_token_claim );

		if ( $valid ) {
			$this->assertTrue( $result );
		} else {
			$this->assertWPError( $result );
			$this->assertSame( 'incorrect-user-claim', $result->get_error_code() );
		}
	}

	/**
	 * Data provider for test_validate_user_claim_sub.
	 *
	 * @return array
	 */
	public function user_claim_sub_provider() {
		return array(
			'same string'                => array( array( 'sub' => 'abc' ), array( 'sub' => 'abc' ), true ),
			'integer userinfo sub'       => array( array( 'sub' => 35 ), array( 'sub' => '35' ), true ),
			'integer id_token sub'       => array( array( 'sub' => '35' ), array( 'sub' => 35 ), true ),
			'same integer'               => array( array( 'sub' => 35 ), array( 'sub' => 35 ), true ),
			'different strings'          => array( array( 'sub' => 'abc' ), array( 'sub' => 'xyz' ), false ),
			'different integers'         => array( array( 'sub' => 36 ), array( 'sub' => '35' ), false ),
			'leading zero'               => array( array( 'sub' => 35 ), array( 'sub' => '035' ), false ),
			'different case'             => array( array( 'sub' => 'ABC' ), array( 'sub' => 'abc' ), false ),
			'userinfo sub missing'       => array( array(), array( 'sub' => 'abc' ), false ),
			'id_token sub missing'       => array( array( 'sub' => 'abc' ), array(), false ),
			'both empty strings'         => array( array( 'sub' => '' ), array( 'sub' => '' ), false ),
			'both null'                  => array( array( 'sub' => null ), array( 'sub' => null ), false ),
			'boolean true and "1"'       => array( array( 'sub' => true ), array( 'sub' => '1' ), false ),
			'both false'                 => array( array( 'sub' => false ), array( 'sub' => false ), false ),
			'float userinfo sub'         => array( array( 'sub' => 35.0 ), array( 'sub' => '35' ), false ),
			'array userinfo sub'         => array( array( 'sub' => array( 'abc' ) ), array( 'sub' => 'abc' ), false ),
			'both arrays'                => array( array( 'sub' => array( 'abc' ) ), array( 'sub' => array( 'abc' ) ), false ),
		);
	}

	/**
	 * Helper to create client instance for testing.
	 *
	 * @param array $settings Optional settings to override defaults.
	 *
	 * @return OpenID_Connect_Generic_Client
	 */
	private function create_client( $settings = array(), $logger = null ) {
		$default_settings = array(
			'client_id'          => 'test_client',
			'client_secret'      => 'test_secret',
			'scope'              => 'openid email profile',
			'endpoint_login'     => 'https://example.com/authorize',
			'endpoint_userinfo'  => '',
			'endpoint_token'     => 'https://example.com/token',
			'redirect_uri'       => 'https://example.com/callback',
			'acr_values'         => '',
			'endpoint_jwks'      => '',
			'issuer'             => '',
			'jwks_cache_ttl'     => 3600,
			'state_time_limit'   => 180,
			'allow_internal_idp' => false,
		);

		$merged = array_merge( $default_settings, $settings );

		if ( null === $logger ) {
			$logger = $this->createMock( OpenID_Connect_Generic_Option_Logger::class );
		}

		return new OpenID_Connect_Generic_Client(
			$merged['client_id'],
			$merged['client_secret'],
			$merged['scope'],
			$merged['endpoint_login'],
			$merged['endpoint_userinfo'],
			$merged['endpoint_token'],
			$merged['redirect_uri'],
			$merged['acr_values'],
			$merged['endpoint_jwks'],
			$merged['issuer'],
			$merged['jwks_cache_ttl'],
			$merged['state_time_limit'],
			$merged['allow_internal_idp'],
			$logger
		);
	}

	/**
	 * Create a client whose header and cookie output can be controlled.
	 *
	 * @param bool                                      $headers_sent Whether headers count as already sent.
	 * @param OpenID_Connect_Generic_Option_Logger|null $logger       Logger, or null for a mock.
	 *
	 * @return OpenID_Connect_Generic_Client
	 */
	private function create_browser_client( bool $headers_sent = false, $logger = null ): OpenID_Connect_Generic_Client {
		if ( null === $logger ) {
			$logger = $this->createMock( OpenID_Connect_Generic_Option_Logger::class );
		}

		return new class( $headers_sent, $logger ) extends OpenID_Connect_Generic_Client {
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
	}

	/**
	 * Start a login in the current browser and return its state.
	 *
	 * @param OpenID_Connect_Generic_Client $client The client.
	 *
	 * @return string
	 */
	private function start_bound_state( OpenID_Connect_Generic_Client $client ): string {
		$state = $client->new_state( home_url() );
		$client->bind_state( $state, $client->ensure_browser_id() );

		return $state;
	}

	/**
	 * Clear the browser cookie after each state test.
	 *
	 * @return void
	 */
	private function clear_browser_cookie(): void {
		unset( $_COOKIE[ OpenID_Connect_Generic_Client::BROWSER_COOKIE ] );
	}

	/**
	 * A state is accepted once, in the browser that started the login.
	 *
	 * @group ClientTests
	 * @group StateTests
	 */
	public function test_check_state_accepts_state_once_in_starting_browser() {
		$this->clear_browser_cookie();
		$client = $this->create_browser_client();
		$state = $this->start_bound_state( $client );

		$this->assertTrue( $client->check_state( $state ), 'The starting browser should be accepted.' );
		$this->assertFalse( $client->check_state( $state ), 'A state should only be accepted once.' );

		$this->clear_browser_cookie();
	}

	/**
	 * A state returned in a different browser is refused.
	 *
	 * @group ClientTests
	 * @group StateTests
	 */
	public function test_check_state_refuses_other_browser() {
		$this->clear_browser_cookie();
		$client = $this->create_browser_client();
		$state = $this->start_bound_state( $client );

		$_COOKIE[ OpenID_Connect_Generic_Client::BROWSER_COOKIE ] = str_repeat( 'a', 32 );
		$this->assertFalse( $client->check_state( $state ), 'Another browser should be refused.' );

		$this->clear_browser_cookie();
		$this->assertFalse( $client->check_state( $state ), 'A browser without the cookie should be refused.' );
	}

	/**
	 * A state that was never linked to a browser is refused.
	 *
	 * @group ClientTests
	 * @group StateTests
	 */
	public function test_check_state_refuses_unbound_state() {
		$this->clear_browser_cookie();
		$client = $this->create_browser_client();
		$client->ensure_browser_id();
		$state = $client->new_state( home_url() );

		$this->assertFalse( $client->check_state( $state ) );

		$this->clear_browser_cookie();
	}

	/**
	 * Malformed state values are refused without touching storage.
	 *
	 * @group ClientTests
	 * @group StateTests
	 */
	public function test_check_state_refuses_malformed_state() {
		$client = $this->create_browser_client();

		$this->assertFalse( $client->check_state( '../etc' ) );
		$this->assertFalse( $client->check_state( array( 'a' ) ) );
	}

	/**
	 * The default browser cookie name uses the `wordpress_` prefix that managed hosts pass to PHP.
	 *
	 * @group ClientTests
	 * @group StateTests
	 */
	public function test_browser_cookie_name_default() {
		$client = $this->create_browser_client();

		$this->assertSame( 'wordpress_openid_connect_generic_browser', $client->get_browser_cookie_name() );
		$this->assertMatchesRegularExpression( '/^wordpress_[A-Za-z0-9_]+$/', $client->get_browser_cookie_name() );
	}

	/**
	 * The browser cookie name can be changed with a filter, and the login uses the new name.
	 *
	 * @group ClientTests
	 * @group StateTests
	 */
	public function test_browser_cookie_name_filter() {
		$filter = function () {
			return 'custom_oidc_browser';
		};
		add_filter( 'openid-connect-generic-browser-cookie-name', $filter );

		$client = $this->create_browser_client();
		$state = $this->start_bound_state( $client );

		$this->assertSame( 'custom_oidc_browser', $client->get_browser_cookie_name() );
		$this->assertArrayHasKey( 'custom_oidc_browser', $_COOKIE );
		$this->assertArrayNotHasKey( OpenID_Connect_Generic_Client::BROWSER_COOKIE, $_COOKIE );
		$this->assertTrue( $client->check_state( $state ) );

		unset( $_COOKIE['custom_oidc_browser'] );
		remove_filter( 'openid-connect-generic-browser-cookie-name', $filter );
	}

	/**
	 * Invalid filtered cookie names fall back to the default.
	 *
	 * @dataProvider invalid_browser_cookie_name_provider
	 * @group ClientTests
	 * @group StateTests
	 *
	 * @param mixed $name The filtered name.
	 */
	public function test_browser_cookie_name_invalid_filter( $name ) {
		$filter = function () use ( $name ) {
			return $name;
		};
		add_filter( 'openid-connect-generic-browser-cookie-name', $filter );

		$client = $this->create_browser_client();
		$this->assertSame( OpenID_Connect_Generic_Client::BROWSER_COOKIE, $client->get_browser_cookie_name() );

		remove_filter( 'openid-connect-generic-browser-cookie-name', $filter );
	}

	/**
	 * Invalid cookie names.
	 *
	 * @return array
	 */
	public function invalid_browser_cookie_name_provider() {
		return array(
			'empty'     => array( '' ),
			'space'     => array( 'has space' ),
			'dot'       => array( 'has.dot' ),
			'semicolon' => array( 'a;b' ),
			'array'     => array( array( 'a' ) ),
		);
	}

	/**
	 * A failed state check logs which part of the check failed.
	 *
	 * @dataProvider failed_state_reason_provider
	 * @group ClientTests
	 * @group StateTests
	 *
	 * @param string $scenario The failure to set up.
	 * @param string $reason   The expected log message.
	 */
	public function test_check_state_logs_failure_reason( $scenario, $reason ) {
		$this->clear_browser_cookie();
		$logger = $this->createMock( OpenID_Connect_Generic_Option_Logger::class );
		$logger->expects( $this->once() )
			->method( 'log' )
			->with( $reason, 'invalid-state' );

		$client = $this->create_browser_client( false, $logger );
		$state = $client->new_state( home_url() );

		if ( 'missing-state' === $scenario ) {
			$state = str_repeat( 'c', 32 );
		} elseif ( 'missing-cookie' === $scenario ) {
			$client->bind_state( $state, $client->ensure_browser_id() );
			$this->clear_browser_cookie();
		} elseif ( 'other-browser' === $scenario ) {
			$client->bind_state( $state, $client->ensure_browser_id() );
			$_COOKIE[ OpenID_Connect_Generic_Client::BROWSER_COOKIE ] = str_repeat( 'a', 32 );
		}

		$this->assertFalse( $client->check_state( $state ) );

		$this->clear_browser_cookie();
	}

	/**
	 * State check failures and their log messages.
	 *
	 * @return array
	 */
	public function failed_state_reason_provider() {
		return array(
			'state not found'      => array( 'missing-state', 'State not found or expired.' ),
			'state not bound'      => array( 'unbound', 'State is not linked to a browser.' ),
			'browser cookie lost'  => array( 'missing-cookie', 'Browser cookie missing from the request.' ),
			'other browser cookie' => array( 'other-browser', 'Browser cookie does not match the state.' ),
		);
	}

	/**
	 * The browser cookie is created only while headers can still be sent, and reused after.
	 *
	 * @group ClientTests
	 * @group StateTests
	 */
	public function test_ensure_browser_id() {
		$this->clear_browser_cookie();

		$this->assertSame( '', $this->create_browser_client( true )->ensure_browser_id(), 'No cookie can be set after headers are sent.' );

		$browser_id = $this->create_browser_client()->ensure_browser_id();
		$this->assertMatchesRegularExpression( '/^[a-f0-9]{32}$/', $browser_id );
		$this->assertSame( $browser_id, $this->create_browser_client( true )->ensure_browser_id(), 'An existing cookie should be reused.' );

		$this->clear_browser_cookie();
	}

	/**
	 * Deleting a state removes everything stored with it.
	 *
	 * @group ClientTests
	 * @group StateTests
	 */
	public function test_delete_state() {
		$this->clear_browser_cookie();
		$client = $this->create_browser_client();
		$state = $this->start_bound_state( $client );
		$client->set_state_url( $state, 'https://idp.example.com/authorize' );

		$client->delete_state( $state );

		$this->assertFalse( get_transient( 'openid-connect-generic-state--' . $state ) );
		$this->assertFalse( $client->is_state_bound( $state ) );
		$this->assertSame( '', $client->get_state_url( $state ) );

		$this->clear_browser_cookie();
	}

	/**
	 * The id_token nonce must match the one sent for the state.
	 *
	 * @group ClientTests
	 * @group StateTests
	 */
	public function test_validate_id_token_nonce() {
		$client = $this->create_browser_client();
		$state = $client->new_state( home_url() );
		$nonce = $client->new_nonce( $state );

		$this->assertTrue( $client->validate_id_token_nonce( array( 'nonce' => $nonce ), $state ), 'A matching nonce should be accepted.' );

		$mismatch = $client->validate_id_token_nonce( array( 'nonce' => str_repeat( 'd', 32 ) ), $state );
		$this->assertWPError( $mismatch, 'A different nonce should be refused.' );
		$this->assertSame( 'invalid-nonce', $mismatch->get_error_code() );

		$this->assertWPError( $client->validate_id_token_nonce( array( 'nonce' => array( $nonce ) ), $state ), 'A non-string nonce should be refused.' );

		$other_state = $client->new_state( home_url() );
		$this->assertWPError( $client->validate_id_token_nonce( array( 'nonce' => $nonce ), $other_state ), 'A nonce from another login should be refused.' );

		$client->delete_state( $state );
		$this->assertWPError( $client->validate_id_token_nonce( array( 'nonce' => $nonce ), $state ), 'A nonce should not outlive its state.' );
	}

	/**
	 * An id_token without a nonce claim is allowed for IDPs that do not return it.
	 *
	 * @group ClientTests
	 * @group StateTests
	 */
	public function test_validate_id_token_nonce_allows_missing_claim() {
		$client = $this->create_browser_client();
		$state = $client->new_state( home_url() );
		$client->new_nonce( $state );

		$this->assertTrue( $client->validate_id_token_nonce( array( 'sub' => 'user' ), $state ) );
	}

	/**
	 * The token request doesn't send scope, and a filter can add it back for providers that need it.
	 *
	 * @group ClientTests
	 */
	public function test_token_request_omits_scope() {
		$client = $this->create_client( array( 'scope' => 'openid email profile' ) );

		$sent_body = null;
		$capture = static function ( $request, $operation ) use ( &$sent_body ) {
			if ( 'get-authentication-token' === $operation ) {
				$sent_body = $request['body'];
			}
			return $request;
		};
		$respond = static function () {
			return array(
				'headers'  => array(),
				'body'     => '{}',
				'response' => array( 'code' => 200, 'message' => 'OK' ),
				'cookies'  => array(),
			);
		};
		add_filter( 'openid-connect-generic-alter-request', $capture, 10, 2 );
		add_filter( 'pre_http_request', $respond );

		$this->assertSame( 'openid email profile', $client->get_scope() );

		$client->request_authentication_token( 'auth-code' );
		$this->assertArrayNotHasKey( 'scope', $sent_body );
		$this->assertSame( 'authorization_code', $sent_body['grant_type'] );

		$add_scope = static function ( $request, $operation ) {
			if ( 'get-authentication-token' === $operation ) {
				$request['body']['scope'] = 'openid email profile';
			}
			return $request;
		};
		add_filter( 'openid-connect-generic-alter-request', $add_scope, 5, 2 );
		$client->request_authentication_token( 'auth-code' );
		$this->assertSame( 'openid email profile', $sent_body['scope'] );

		remove_filter( 'openid-connect-generic-alter-request', $add_scope, 5 );
		remove_filter( 'openid-connect-generic-alter-request', $capture, 10 );
		remove_filter( 'pre_http_request', $respond );
	}

	/**
	 * The code challenge is the S256 hash of the stored verifier, and the verifier is sent with the token request.
	 *
	 * @group ClientTests
	 * @group StateTests
	 */
	public function test_pkce_code_challenge_and_token_request() {
		$client = $this->create_browser_client();
		$state = $client->new_state( home_url() );

		$challenge = $client->new_code_challenge( $state );
		$verifier = $client->get_code_verifier( $state );

		$this->assertMatchesRegularExpression( '/^[A-Za-z0-9._~-]{43,128}$/', $verifier, 'The verifier should meet the RFC 7636 format.' );
		$this->assertSame( rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ), $challenge );

		$sent_body = null;
		$capture = static function ( $request, $operation ) use ( &$sent_body ) {
			if ( 'get-authentication-token' === $operation ) {
				$sent_body = $request['body'];
			}
			return $request;
		};
		$respond = static function () {
			return array(
				'headers'  => array(),
				'body'     => '{}',
				'response' => array( 'code' => 200, 'message' => 'OK' ),
				'cookies'  => array(),
			);
		};
		add_filter( 'openid-connect-generic-alter-request', $capture, 10, 2 );
		add_filter( 'pre_http_request', $respond );

		$client->request_authentication_token( 'auth-code', $verifier );
		$this->assertSame( $verifier, $sent_body['code_verifier'] );

		$client->request_authentication_token( 'auth-code' );
		$this->assertArrayNotHasKey( 'code_verifier', $sent_body, 'No verifier should be sent when PKCE was not used.' );

		remove_filter( 'openid-connect-generic-alter-request', $capture, 10 );
		remove_filter( 'pre_http_request', $respond );

		$client->delete_state( $state );
		$this->assertSame( '', $client->get_code_verifier( $state ) );
	}

	/**
	 * The token and userinfo requests send a Host header with the port when the endpoint has a non-default one.
	 *
	 * @group ClientTests
	 * @dataProvider host_header_provider
	 *
	 * @param string $endpoint      The endpoint URL used for both requests.
	 * @param string $expected_host The expected Host header.
	 */
	public function test_requests_send_host_header_with_port( $endpoint, $expected_host ) {
		$client = $this->create_client(
			array(
				'endpoint_token'    => $endpoint,
				'endpoint_userinfo' => $endpoint,
			)
		);

		$sent_hosts = array();
		$respond = static function ( $preempt, $args ) use ( &$sent_hosts ) {
			$sent_hosts[] = $args['headers']['Host'];
			return array(
				'headers'  => array(),
				'body'     => '{}',
				'response' => array( 'code' => 200, 'message' => 'OK' ),
				'cookies'  => array(),
			);
		};
		add_filter( 'pre_http_request', $respond, 10, 2 );

		$client->request_authentication_token( 'auth-code' );
		$client->request_userinfo( 'access-token' );

		remove_filter( 'pre_http_request', $respond, 10 );

		$this->assertSame( array( $expected_host, $expected_host ), $sent_hosts );
	}

	/**
	 * A filter can still replace the token request's Host header.
	 *
	 * @group ClientTests
	 */
	public function test_token_request_host_header_can_be_filtered() {
		$client = $this->create_client( array( 'endpoint_token' => 'http://idp.internal:9000/token' ) );

		$set_host = static function ( $request, $operation ) {
			if ( 'get-authentication-token' === $operation ) {
				$request['headers']['Host'] = 'idp.example.com';
			}
			return $request;
		};
		$sent_host = null;
		$respond = static function ( $preempt, $args ) use ( &$sent_host ) {
			$sent_host = $args['headers']['Host'];
			return array(
				'headers'  => array(),
				'body'     => '{}',
				'response' => array( 'code' => 200, 'message' => 'OK' ),
				'cookies'  => array(),
			);
		};
		add_filter( 'openid-connect-generic-alter-request', $set_host, 10, 2 );
		add_filter( 'pre_http_request', $respond, 10, 2 );

		$client->request_authentication_token( 'auth-code' );

		remove_filter( 'openid-connect-generic-alter-request', $set_host, 10 );
		remove_filter( 'pre_http_request', $respond, 10 );

		$this->assertSame( 'idp.example.com', $sent_host );
	}

	/**
	 * Data provider for Host header tests.
	 *
	 * @return array Test cases with endpoint URLs and expected Host headers.
	 */
	public function host_header_provider() {
		return array(
			'no_port'                  => array( 'https://idp.example.com/token', 'idp.example.com' ),
			'non_standard_http_port'   => array( 'http://host.docker.internal:9000/application/o/token/', 'host.docker.internal:9000' ),
			'non_standard_https_port'  => array( 'https://idp.example.com:8443/token', 'idp.example.com:8443' ),
			'standard_https_port'      => array( 'https://idp.example.com:443/token', 'idp.example.com' ),
			'standard_http_port'       => array( 'http://idp.example.com:80/token', 'idp.example.com' ),
			'https_on_http_port'       => array( 'https://idp.example.com:80/token', 'idp.example.com:80' ),
		);
	}

}
