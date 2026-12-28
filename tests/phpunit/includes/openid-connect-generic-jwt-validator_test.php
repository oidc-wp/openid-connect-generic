<?php
/**
 * Test the OpenID_Connect_Generic_JWT_Validator class.
 *
 * @package OpenID_Connect_Generic
 */

use OpenIdConnectGeneric\Vendor\Firebase\JWT\JWK;
use OpenIdConnectGeneric\Vendor\Firebase\JWT\JWT;
use OpenIdConnectGeneric\Vendor\Firebase\JWT\Key;

/**
 * Class OpenID_Connect_Generic_JWT_Validator_Test
 *
 * Tests for the JWT validation functionality, particularly for compatibility
 * with identity providers like Microsoft Entra ID that don't include "alg"
 * in their JWKS responses.
 */
class OpenID_Connect_Generic_JWT_Validator_Test extends WP_UnitTestCase {

	/**
	 * The JWT validator instance.
	 *
	 * @var OpenID_Connect_Generic_JWT_Validator
	 */
	private $validator;

	/**
	 * Mock logger instance.
	 *
	 * @var OpenID_Connect_Generic_Option_Logger
	 */
	private $logger;

	/**
	 * RSA private key for signing test tokens.
	 *
	 * @var resource|OpenSSLAsymmetricKey
	 */
	private $private_key;

	/**
	 * RSA public key for verifying test tokens.
	 *
	 * @var resource|OpenSSLAsymmetricKey
	 */
	private $public_key;

	/**
	 * Set up test environment before each test.
	 */
	public function setUp(): void {
		parent::setUp();

		// Generate RSA key pair for testing.
		$config = array(
			'private_key_bits' => 2048,
			'private_key_type' => OPENSSL_KEYTYPE_RSA,
		);

		$res = openssl_pkey_new( $config );
		openssl_pkey_export( $res, $private_key_pem );
		$this->private_key = openssl_pkey_get_private( $private_key_pem );

		$public_key_details = openssl_pkey_get_details( $res );
		$this->public_key = openssl_pkey_get_public( $public_key_details['key'] );

		// Create a mock logger.
		$this->logger = $this->getMockBuilder( OpenID_Connect_Generic_Option_Logger::class )
			->disableOriginalConstructor()
			->getMock();
	}

	/**
	 * Number of requests to the mocked JWKS URI.
	 *
	 * @var int
	 */
	private $jwks_requests = 0;

	/**
	 * The pre_http_request filter mocking the JWKS URI.
	 *
	 * @var callable|null
	 */
	private $jwks_mock = null;

	/**
	 * Clean up after each test.
	 */
	public function tearDown(): void {
		parent::tearDown();

		// Clean up stored JWKS that might have been set.
		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'openid_connect_generic_jwks_%'" );
		wp_cache_flush();
	}

	/**
	 * Helper method to create a JWT token.
	 *
	 * @param array  $payload The JWT payload.
	 * @param string $alg The algorithm to use (default: RS256).
	 * @param string $kid The key ID to include in the header (default: test-key-id).
	 *
	 * @return string The encoded JWT token.
	 */
	private function create_jwt_token( $payload, $alg = 'RS256', $kid = 'test-key-id' ) {
		return JWT::encode( $payload, $this->private_key, $alg, $kid );
	}

	/**
	 * Helper method to create a JWKS array from the public key.
	 *
	 * @param bool $include_alg Whether to include the "alg" parameter.
	 * @param bool $include_kid Whether to include the "kid" parameter.
	 *
	 * @return array The JWKS array.
	 */
	private function create_jwks( $include_alg = true, $include_kid = true ) {
		$key_details = openssl_pkey_get_details( $this->public_key );

		$jwk = array(
			'kty' => 'RSA',
			'use' => 'sig',
			'kid' => 'test-key-id',
			'n'   => rtrim( str_replace( array( '+', '/' ), array( '-', '_' ), base64_encode( $key_details['rsa']['n'] ) ), '=' ),
			'e'   => rtrim( str_replace( array( '+', '/' ), array( '-', '_' ), base64_encode( $key_details['rsa']['e'] ) ), '=' ),
		);

		// Conditionally include the "alg" parameter.
		if ( $include_alg ) {
			$jwk['alg'] = 'RS256';
		}

		// Conditionally leave out the "kid" parameter.
		if ( ! $include_kid ) {
			unset( $jwk['kid'] );
		}

		return array(
			'keys' => array( $jwk ),
		);
	}

	/**
	 * Helper method to create a validator instance with mocked HTTP responses.
	 *
	 * @param array  $jwks The JWKS to return.
	 * @param string $jwks_uri The JWKS URI.
	 * @param string $issuer The expected issuer.
	 *
	 * @return OpenID_Connect_Generic_JWT_Validator
	 */
	private function create_validator_with_mocked_jwks( $jwks, $jwks_uri = 'https://example.com/jwks', $issuer = 'https://example.com' ) {
		$this->mock_jwks_responses( $jwks_uri, array( $this->jwks_response( $jwks ) ) );

		return $this->create_validator( $jwks_uri, $issuer );
	}

	/**
	 * Helper method to create a validator.
	 *
	 * @param string $jwks_uri  The JWKS URI.
	 * @param string $issuer    The expected issuer.
	 * @param int    $cache_ttl The JWKS cache TTL.
	 *
	 * @return OpenID_Connect_Generic_JWT_Validator
	 */
	private function create_validator( $jwks_uri = 'https://example.com/jwks', $issuer = 'https://example.com', $cache_ttl = 3600 ) {
		return new OpenID_Connect_Generic_JWT_Validator(
			$jwks_uri,
			'test-client-id',
			$issuer,
			$cache_ttl,
			false,
			$this->logger
		);
	}

	/**
	 * Answer requests to the JWKS URI with the given responses, in order. The last one repeats.
	 *
	 * Each request is counted in $this->jwks_requests.
	 *
	 * @param string $jwks_uri  The JWKS URI.
	 * @param array  $responses HTTP response arrays or WP_Error objects.
	 *
	 * @return void
	 */
	private function mock_jwks_responses( $jwks_uri, $responses ) {
		$this->jwks_requests = 0;
		// Replace an earlier mock instead of stacking a second one.
		if ( null !== $this->jwks_mock ) {
			remove_filter( 'pre_http_request', $this->jwks_mock, 10 );
		}
		$this->jwks_mock = function ( $preempt, $args, $url ) use ( $jwks_uri, $responses ) {
				if ( $url !== $jwks_uri ) {
					return $preempt;
				}
				$response = $responses[ min( $this->jwks_requests, count( $responses ) - 1 ) ];
				++$this->jwks_requests;
				return $response;
		};
		add_filter( 'pre_http_request', $this->jwks_mock, 10, 3 );
	}

	/**
	 * Build an HTTP response array.
	 *
	 * @param array|string $body    The JWKS array, or a raw body.
	 * @param int          $code    The status code.
	 * @param array        $headers The response headers.
	 *
	 * @return array
	 */
	private function jwks_response( $body, $code = 200, $headers = array() ) {
		return array(
			'headers'  => new WpOrg\Requests\Utility\CaseInsensitiveDictionary( $headers ),
			'body'     => is_array( $body ) ? wp_json_encode( $body ) : $body,
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * Test that JWT validation works with JWKS that includes "alg" parameter.
	 */
	public function test_jwt_validation_with_alg_in_jwks() {
		$now = time();
		$payload = array(
			'iss' => 'https://example.com',
			'sub' => 'user123',
			'aud' => 'test-client-id',
			'exp' => $now + 3600,
			'iat' => $now,
		);

		$id_token = $this->create_jwt_token( $payload );
		$jwks = $this->create_jwks( true ); // Include "alg" parameter.

		$validator = $this->create_validator_with_mocked_jwks( $jwks );
		$result = $validator->validate_id_token( $id_token );

		if ( is_wp_error( $result ) ) {
			$this->fail( 'Validation should succeed with alg in JWKS. Error: ' . $result->get_error_message() );
		}

		$this->assertIsArray( $result );
		$this->assertEquals( 'user123', $result['sub'] );
		$this->assertEquals( 'test-client-id', $result['aud'] );
	}

	/**
	 * Test that JWT validation works with JWKS WITHOUT "alg" parameter (Microsoft Entra ID scenario).
	 *
	 * This is the main test for the bug fix.
	 */
	public function test_jwt_validation_without_alg_in_jwks() {
		$now = time();
		$payload = array(
			'iss' => 'https://example.com',
			'sub' => 'user123',
			'aud' => 'test-client-id',
			'exp' => $now + 3600,
			'iat' => $now,
		);

		$id_token = $this->create_jwt_token( $payload );
		$jwks = $this->create_jwks( false ); // Do NOT include "alg" parameter (simulates Entra ID).

		$validator = $this->create_validator_with_mocked_jwks( $jwks );
		$result = $validator->validate_id_token( $id_token );

		if ( is_wp_error( $result ) ) {
			$this->fail( 'Validation should succeed even without alg in JWKS. Error: ' . $result->get_error_message() );
		}

		$this->assertIsArray( $result );
		$this->assertEquals( 'user123', $result['sub'] );
		$this->assertEquals( 'test-client-id', $result['aud'] );
	}

	/**
	 * Test that a token without "kid" validates against a JWKS with a single key without "kid".
	 */
	public function test_jwt_validation_without_kid_with_single_key() {
		$now = time();
		$payload = array(
			'iss' => 'https://example.com',
			'sub' => 'user123',
			'aud' => 'test-client-id',
			'exp' => $now + 3600,
			'iat' => $now,
		);

		$id_token = $this->create_jwt_token( $payload, 'RS256', null );
		$jwks = $this->create_jwks( true, false );

		$validator = $this->create_validator_with_mocked_jwks( $jwks );
		$result = $validator->validate_id_token( $id_token );

		if ( is_wp_error( $result ) ) {
			$this->fail( 'Validation should succeed without kid and a single key. Error: ' . $result->get_error_message() );
		}

		$this->assertSame( 'user123', $result['sub'] );
	}

	/**
	 * Test that a token without "kid" validates against a JWKS with a single key that has a "kid".
	 */
	public function test_jwt_validation_without_kid_in_token_with_single_key() {
		$now = time();
		$payload = array(
			'iss' => 'https://example.com',
			'sub' => 'user123',
			'aud' => 'test-client-id',
			'exp' => $now + 3600,
			'iat' => $now,
		);

		$id_token = $this->create_jwt_token( $payload, 'RS256', null );
		$jwks = $this->create_jwks( false );

		$validator = $this->create_validator_with_mocked_jwks( $jwks );
		$result = $validator->validate_id_token( $id_token );

		if ( is_wp_error( $result ) ) {
			$this->fail( 'Validation should succeed without kid in the token and a single key. Error: ' . $result->get_error_message() );
		}

		$this->assertSame( 'user123', $result['sub'] );
	}

	/**
	 * Test that a token without "kid" signed by another key fails against a JWKS with a single key.
	 */
	public function test_jwt_validation_without_kid_fails_with_wrong_signature() {
		$now = time();
		$payload = array(
			'iss' => 'https://example.com',
			'sub' => 'user123',
			'aud' => 'test-client-id',
			'exp' => $now + 3600,
			'iat' => $now,
		);

		$other_key = openssl_pkey_new(
			array(
				'private_key_bits' => 2048,
				'private_key_type' => OPENSSL_KEYTYPE_RSA,
			)
		);
		$id_token = JWT::encode( $payload, $other_key, 'RS256' );
		$jwks = $this->create_jwks( true, false );

		$validator = $this->create_validator_with_mocked_jwks( $jwks );
		$result = $validator->validate_id_token( $id_token );

		$this->assertInstanceOf( WP_Error::class, $result, 'Should fail with a signature from another key' );
		$this->assertSame( 'jwt-verification-failed', $result->get_error_code() );
	}

	/**
	 * Test that a token without "kid" fails against a JWKS with more than one key.
	 */
	public function test_jwt_validation_without_kid_fails_with_multiple_keys() {
		$now = time();
		$payload = array(
			'iss' => 'https://example.com',
			'sub' => 'user123',
			'aud' => 'test-client-id',
			'exp' => $now + 3600,
			'iat' => $now,
		);

		$id_token = $this->create_jwt_token( $payload, 'RS256', null );
		$jwks = $this->create_jwks( true );
		$jwks['keys'][] = array_merge( $jwks['keys'][0], array( 'kid' => 'other-key-id' ) );

		$validator = $this->create_validator_with_mocked_jwks( $jwks );
		$result = $validator->validate_id_token( $id_token );

		$this->assertInstanceOf( WP_Error::class, $result, 'Should fail without kid when the JWKS has more than one key' );
		$this->assertSame( 'jwt-verification-failed', $result->get_error_code() );
	}

	/**
	 * Build a claims payload that passes claim validation.
	 *
	 * @return array The JWT payload.
	 */
	private function create_valid_payload() {
		$now = time();
		return array(
			'iss' => 'https://example.com',
			'sub' => 'user123',
			'aud' => 'test-client-id',
			'exp' => $now + 3600,
			'iat' => $now,
		);
	}

	/**
	 * A JWK with a curve the JWT library doesn't support.
	 *
	 * @param string $kid The key ID.
	 *
	 * @return array The JWK.
	 */
	private function create_p521_jwk( $kid ) {
		return array(
			'kty' => 'EC',
			'crv' => 'P-521',
			'alg' => 'ES512',
			'use' => 'sig',
			'kid' => $kid,
			'x' => 'AHKZLLOsCOzz5cY97ewNUajB957y-C-U88c3v13nmGZx6sYl_oJXu9A5RkTKqjqvjyekWF-7ytDyRXYgCF5cj0Kt',
			'y' => 'AdymlHvOiLxXkEhayXQnNCvDX4h9htZaCJN34kfmC6pV5OhQHiraVySsUdaQkAgDPrwQrJmbnX9cwlGfP-HqHZR1',
		);
	}

	/**
	 * Unusable keys elsewhere in the JWKS don't stop the token's own key from verifying it.
	 *
	 * @dataProvider unusable_jwk_provider
	 *
	 * @param string $unusable_key Which unusable key to add to the JWKS.
	 */
	public function test_jwt_validation_skips_unusable_keys( $unusable_key ) {
		$jwks = $this->create_jwks();
		$jwks['keys'][] = $this->create_unusable_jwk( $unusable_key, 'other-key-id' );

		$validator = $this->create_validator_with_mocked_jwks( $jwks );
		$result = $validator->validate_id_token( $this->create_jwt_token( $this->create_valid_payload() ) );

		if ( is_wp_error( $result ) ) {
			$this->fail( 'Validation should skip the unusable key. Error: ' . $result->get_error_message() );
		}

		$this->assertSame( 'user123', $result['sub'] );
	}

	/**
	 * A token signed with an unusable key fails with the reason.
	 *
	 * @dataProvider unusable_jwk_provider
	 *
	 * @param string $unusable_key    Which unusable key the token's "kid" names.
	 * @param string $expected_reason Text expected in the error message.
	 */
	public function test_jwt_validation_reports_unusable_token_key( $unusable_key, $expected_reason ) {
		$jwks = $this->create_jwks();
		$jwks['keys'][] = $this->create_unusable_jwk( $unusable_key, 'unusable-key-id' );

		$validator = $this->create_validator_with_mocked_jwks( $jwks );
		$result = $validator->validate_id_token( $this->create_jwt_token( $this->create_valid_payload(), 'RS256', 'unusable-key-id' ) );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'jwt-verification-failed', $result->get_error_code() );
		$this->assertStringContainsString( 'unusable-key-id', $result->get_error_message() );
		$this->assertStringContainsString( $expected_reason, $result->get_error_message() );
	}

	/**
	 * Unusable keys and the reason reported for each.
	 *
	 * @return array Key names and expected reasons.
	 */
	public function unusable_jwk_provider() {
		return array(
			'unsupported curve' => array( 'p521', 'unsupported key type or curve' ),
			'unsupported curve without alg' => array( 'p521-no-alg', 'unsupported key type or curve' ),
			'symmetric key without alg' => array( 'oct-no-alg', 'unsupported key type or curve' ),
			'encryption key' => array( 'enc', 'not a signature key' ),
		);
	}

	/**
	 * Build an unusable JWK.
	 *
	 * @param string $type p521, p521-no-alg, oct-no-alg or enc.
	 * @param string $kid  The key ID.
	 *
	 * @return array The JWK.
	 */
	private function create_unusable_jwk( $type, $kid ) {
		if ( 'p521' === $type ) {
			return $this->create_p521_jwk( $kid );
		}

		if ( 'p521-no-alg' === $type ) {
			$jwk = $this->create_p521_jwk( $kid );
			unset( $jwk['alg'] );
			return $jwk;
		}

		if ( 'oct-no-alg' === $type ) {
			return array(
				'kty' => 'oct',
				'kid' => $kid,
				'k' => 'c2VjcmV0',
			);
		}

		$jwk = $this->create_jwks()['keys'][0];
		$jwk['use'] = 'enc';
		$jwk['kid'] = $kid;
		return $jwk;
	}

	/**
	 * A token without "kid" verifies when the JWKS has one signature key and only unusable keys besides.
	 */
	public function test_jwt_validation_without_kid_with_one_usable_key() {
		$jwks = $this->create_jwks();
		$jwks['keys'][] = $this->create_p521_jwk( 'p521-key-id' );
		$jwks['keys'][] = $this->create_unusable_jwk( 'enc', 'enc-key-id' );

		$validator = $this->create_validator_with_mocked_jwks( $jwks );
		$result = $validator->validate_id_token( $this->create_jwt_token( $this->create_valid_payload(), 'RS256', null ) );

		if ( is_wp_error( $result ) ) {
			$this->fail( 'Validation should use the only usable key. Error: ' . $result->get_error_message() );
		}

		$this->assertSame( 'user123', $result['sub'] );
	}

	/**
	 * A JWKS without any usable key counts as a failed fetch.
	 */
	public function test_jwt_validation_fails_without_usable_keys() {
		$jwks = array( 'keys' => array( $this->create_p521_jwk( 'test-key-id' ) ) );

		$validator = $this->create_validator_with_mocked_jwks( $jwks );
		$result = $validator->validate_id_token( $this->create_jwt_token( $this->create_valid_payload() ) );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'jwks-invalid-format', $result->get_error_code() );
		$this->assertSame( 1, $this->get_stored_jwks_state()['failures'] );
	}

	/**
	 * A response without usable keys doesn't replace the last good keys.
	 *
	 * @dataProvider unusable_jwks_body_provider
	 *
	 * @param array|string $body The response body.
	 */
	public function test_jwks_unusable_response_keeps_last_good_keys( $body ) {
		$jwks_uri = 'https://example.com/jwks';
		$this->mock_jwks_responses( $jwks_uri, array( $this->jwks_response( $this->create_jwks() ), $this->jwks_response( $body ) ) );
		$validator = $this->create_validator( $jwks_uri );

		$this->assertIsArray( $validator->validate_id_token( $this->create_jwt_token( $this->create_valid_payload() ) ) );
		$this->expire_stored_jwks();
		$result = $validator->validate_id_token( $this->create_jwt_token( $this->create_valid_payload() ) );

		$this->assertSame( 2, $this->jwks_requests );
		$this->assertIsArray( $result, 'The last good keys should still verify the token' );
		$state = $this->get_stored_jwks_state();
		$this->assertSame( 'test-key-id', $state['jwks']['keys'][0]['kid'] );
		$this->assertSame( 1, $state['failures'] );
	}

	/**
	 * JWKS responses without a usable key.
	 *
	 * @return array
	 */
	public function unusable_jwks_body_provider() {
		return array(
			'empty keys' => array( array( 'keys' => array() ) ),
			'null keys' => array( array( 'keys' => null ) ),
			'string keys' => array( array( 'keys' => 'x' ) ),
			'encryption keys only' => array(
				array(
					'keys' => array(
						array(
							'kty' => 'RSA',
							'use' => 'enc',
							'kid' => 'enc',
							'n' => 'x',
							'e' => 'AQAB',
						),
					),
				),
			),
			'not JSON' => array( '<html>Maintenance</html>' ),
			'string entry' => array( array( 'keys' => array( 'x' ) ) ),
			'number entry' => array( array( 'keys' => array( 5 ) ) ),
			'RSA modulus as an array' => array(
				array(
					'keys' => array(
						array(
							'kty' => 'RSA',
							'kid' => 'odd',
							'n' => array( 'a' ),
							'e' => 'AQAB',
						),
					),
				),
			),
		);
	}

	/**
	 * Get the stored JWKS state.
	 *
	 * @param string $jwks_uri The JWKS URI.
	 *
	 * @return array
	 */
	private function get_stored_jwks_state( $jwks_uri = 'https://example.com/jwks' ) {
		return get_option( 'openid_connect_generic_jwks_' . md5( $jwks_uri ) );
	}

	/**
	 * Make the stored JWKS expired.
	 *
	 * @param string $jwks_uri The JWKS URI.
	 *
	 * @return void
	 */
	private function expire_stored_jwks( $jwks_uri = 'https://example.com/jwks' ) {
		$state = $this->get_stored_jwks_state( $jwks_uri );
		$state['expires'] = time() - 1;
		update_option( 'openid_connect_generic_jwks_' . md5( $jwks_uri ), $state, false );
	}

	/**
	 * The JWKS is fetched once while the cache is fresh.
	 */
	public function test_jwks_is_cached() {
		$validator = $this->create_validator_with_mocked_jwks( $this->create_jwks() );

		$this->assertIsArray( $validator->validate_id_token( $this->create_jwt_token( $this->create_valid_payload() ) ) );
		$this->assertIsArray( $validator->validate_id_token( $this->create_jwt_token( $this->create_valid_payload() ) ) );

		$this->assertSame( 1, $this->jwks_requests );
	}

	/**
	 * The response's Cache-Control max-age, within bounds, wins over the cache TTL setting.
	 *
	 * @dataProvider max_age_provider
	 *
	 * @param string $cache_control    The Cache-Control header.
	 * @param int    $expected_seconds The expected cache lifetime.
	 */
	public function test_jwks_cache_honors_max_age( $cache_control, $expected_seconds ) {
		$jwks_uri = 'https://example.com/jwks';
		$this->mock_jwks_responses( $jwks_uri, array( $this->jwks_response( $this->create_jwks(), 200, array( 'Cache-Control' => $cache_control ) ) ) );
		$validator = $this->create_validator( $jwks_uri );

		$this->assertIsArray( $validator->validate_id_token( $this->create_jwt_token( $this->create_valid_payload() ) ) );
		$this->assertIsArray( $validator->validate_id_token( $this->create_jwt_token( $this->create_valid_payload() ) ) );

		$this->assertSame( 1, $this->jwks_requests );
		$this->assertEqualsWithDelta( time() + $expected_seconds, $this->get_stored_jwks_state()['expires'], 5 );
	}

	/**
	 * Cache-Control headers and the cache lifetime they set.
	 *
	 * @return array
	 */
	public function max_age_provider() {
		return array(
			'max-age within bounds' => array( 'public, max-age=7200, must-revalidate', 7200 ),
			'max-age=0 raised to the minimum' => array( 'max-age=0', OpenID_Connect_Generic_JWT_Validator::REFRESH_MIN_INTERVAL ),
			'huge max-age capped' => array( 'max-age=99999999999999999999', OpenID_Connect_Generic_JWT_Validator::REFRESH_MAX_INTERVAL ),
			'no max-age uses the setting' => array( 'no-cache', 3600 ),
		);
	}

	/**
	 * A cache TTL of 0 or less without max-age never expires.
	 */
	public function test_jwks_cache_ttl_zero_never_expires() {
		$jwks_uri = 'https://example.com/jwks';
		$this->mock_jwks_responses( $jwks_uri, array( $this->jwks_response( $this->create_jwks() ) ) );
		$validator = $this->create_validator( $jwks_uri, 'https://example.com', 0 );

		$this->assertIsArray( $validator->validate_id_token( $this->create_jwt_token( $this->create_valid_payload() ) ) );
		$this->assertIsArray( $validator->validate_id_token( $this->create_jwt_token( $this->create_valid_payload() ) ) );

		$this->assertSame( 1, $this->jwks_requests );
		$this->assertSame( 0, $this->get_stored_jwks_state()['expires'] );
	}

	/**
	 * When a refresh fails, the last keys fetched successfully are still used.
	 */
	public function test_jwks_keeps_last_good_keys_when_refresh_fails() {
		$jwks_uri = 'https://example.com/jwks';
		$this->mock_jwks_responses(
			$jwks_uri,
			array(
				$this->jwks_response( $this->create_jwks() ),
				$this->jwks_response( 'Forbidden', 403 ),
			)
		);
		$validator = $this->create_validator( $jwks_uri );

		$this->assertIsArray( $validator->validate_id_token( $this->create_jwt_token( $this->create_valid_payload() ) ) );
		$this->expire_stored_jwks();
		$result = $validator->validate_id_token( $this->create_jwt_token( $this->create_valid_payload() ) );

		$this->assertSame( 2, $this->jwks_requests );
		$this->assertIsArray( $result, 'The last good keys should still verify the token' );

		// During the backoff, the cached keys keep working without new requests.
		$this->assertIsArray( $validator->validate_id_token( $this->create_jwt_token( $this->create_valid_payload() ) ) );
		$this->assertSame( 2, $this->jwks_requests );
	}

	/**
	 * A transport error counts as a failed fetch.
	 */
	public function test_jwks_transport_error_backs_off() {
		$jwks_uri = 'https://example.com/jwks';
		$this->mock_jwks_responses( $jwks_uri, array( new WP_Error( 'http_request_failed', 'cURL error 28: timed out' ) ) );

		$result = $this->create_validator( $jwks_uri )->validate_id_token( $this->create_jwt_token( $this->create_valid_payload() ) );

		$this->assertSame( 'jwks-fetch-failed', $result->get_error_code() );
		$this->assertEqualsWithDelta( time() + OpenID_Connect_Generic_JWT_Validator::NO_KEYS_RETRY_DELAY, $this->get_stored_jwks_state()['retry_at'], 5 );
	}

	/**
	 * During the backoff without keys, a login logs when the next fetch is due.
	 */
	public function test_jwks_backoff_logs_next_retry() {
		$jwks_uri = 'https://example.com/jwks';
		$this->mock_jwks_responses( $jwks_uri, array( $this->jwks_response( 'Forbidden', 403 ) ) );
		$logged = array();
		$this->logger->method( 'log' )->willReturnCallback(
			function ( $data ) use ( &$logged ) {
				$logged[] = $data;
				return true;
			}
		);
		$validator = $this->create_validator( $jwks_uri );

		$validator->validate_id_token( $this->create_jwt_token( $this->create_valid_payload() ) );
		$validator->validate_id_token( $this->create_jwt_token( $this->create_valid_payload() ) );

		$retry_at = wp_date( 'Y-m-d H:i', $this->get_stored_jwks_state()['retry_at'] );
		$this->assertSame( "JWKS unavailable, next retry at {$retry_at}.", end( $logged ) );
		$this->assertSame( 1, $this->jwks_requests );
	}

	/**
	 * A failure doesn't overwrite keys another request stored while this one waited.
	 */
	public function test_jwks_failure_keeps_keys_first_stored_meanwhile() {
		$jwks_uri = 'https://example.com/jwks';
		$option_name = 'openid_connect_generic_jwks_' . md5( $jwks_uri );
		$jwks = $this->create_jwks();
		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) use ( $jwks_uri, $option_name, $jwks ) {
				global $wpdb;
				if ( $url !== $jwks_uri ) {
					return $preempt;
				}
				// Another request stores the first keys while this fetch fails. Write the row
				// directly, as another process would, so this request's caches still say "missing".
				$wpdb->insert(
					$wpdb->options,
					array(
						'option_name'  => $option_name,
						'option_value' => maybe_serialize(
							array(
								'jwks'     => $jwks,
								'fetched'  => time(),
								'expires'  => time() + 3600,
								'failures' => 0,
								'retry_at' => 0,
							)
						),
						'autoload'     => 'off',
					)
				);
				return $this->jwks_response( 'Timeout', 504 );
			},
			10,
			3
		);

		$result = $this->create_validator( $jwks_uri )->validate_id_token( $this->create_jwt_token( $this->create_valid_payload() ) );

		$this->assertIsArray( $result, 'The keys stored by the other request should verify the token' );
		wp_cache_delete( $option_name, 'options' );
		$state = get_option( $option_name );
		$this->assertSame( 0, $state['failures'] );
		$this->assertNotEmpty( $state['jwks'] );
	}

	/**
	 * Saving the settings lets the next login fetch at once, and keeps the stored keys.
	 */
	public function test_saving_settings_resets_retry_wait() {
		$jwks_uri = 'https://example.com/jwks';
		$option_name = 'openid_connect_generic_jwks_' . md5( $jwks_uri );
		$this->seed_expired_jwks( $jwks_uri );
		$state = get_option( $option_name );
		$state['failures'] = 3;
		$state['retry_at'] = time() + 1200;
		update_option( $option_name, $state, false );

		// The constructor replaces the plugin instance, so put the running one back afterwards.
		$previous = OpenID_Connect_Generic::instance();
		$plugin = new OpenID_Connect_Generic( new OpenID_Connect_Generic_Option_Settings( array() ), $this->logger );
		$instance = new ReflectionProperty( OpenID_Connect_Generic::class, '_instance' );
		$instance->setAccessible( true );
		$instance->setValue( null, $previous );

		$this->assertSame( array( 'saved' => 1 ), $plugin->reset_jwks_retry_wait( array( 'saved' => 1 ) ) );

		$state = get_option( $option_name );
		$this->assertSame( 0, $state['failures'] );
		$this->assertSame( 0, $state['retry_at'] );
		$this->assertSame( 'test-key-id', $state['jwks']['keys'][0]['kid'] );
	}

	/**
	 * Tokens that try to use the RSA public key as an HMAC secret, or no signature, are rejected.
	 *
	 * @dataProvider algorithm_confusion_provider
	 *
	 * @param string      $attack Which forged token to build.
	 * @param string|null $kid    The token's kid.
	 */
	public function test_jwt_validation_rejects_algorithm_confusion( $attack, $kid ) {
		$payload = $this->create_valid_payload();
		if ( 'hs256' === $attack ) {
			$public_pem = openssl_pkey_get_details( $this->public_key )['key'];
			$id_token = JWT::encode( $payload, $public_pem, 'HS256', $kid );
		} else {
			$header = array( 'alg' => 'none' );
			if ( null !== $kid ) {
				$header['kid'] = $kid;
			}
			$id_token = JWT::urlsafeB64Encode( wp_json_encode( $header ) ) . '.' . JWT::urlsafeB64Encode( wp_json_encode( $payload ) ) . '.';
		}

		// Without "alg" in the JWKS, the token header's algorithm is the one that reaches the key.
		$validator = $this->create_validator_with_mocked_jwks( $this->create_jwks( false ) );
		$result = $validator->validate_id_token( $id_token );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'jwt-verification-failed', $result->get_error_code() );
	}

	/**
	 * Forged tokens for the algorithm confusion test.
	 *
	 * @return array
	 */
	public function algorithm_confusion_provider() {
		return array(
			'HS256 with kid' => array( 'hs256', 'test-key-id' ),
			'HS256 without kid' => array( 'hs256', null ),
			'none with kid' => array( 'none', 'test-key-id' ),
			'none without kid' => array( 'none', null ),
		);
	}

	/**
	 * A failure doesn't overwrite keys another request stored while this one waited.
	 */
	public function test_jwks_failure_keeps_keys_stored_meanwhile() {
		$jwks_uri = 'https://example.com/jwks';
		$option_name = 'openid_connect_generic_jwks_' . md5( $jwks_uri );
		$jwks = $this->create_jwks();
		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) use ( $jwks_uri, $option_name, $jwks ) {
				if ( $url !== $jwks_uri ) {
					return $preempt;
				}
				// Another request stores new keys while this fetch fails.
				update_option(
					$option_name,
					array(
						'jwks'     => $jwks,
						'fetched'  => time(),
						'expires'  => time() + 3600,
						'failures' => 0,
						'retry_at' => 0,
					),
					false
				);
				wp_cache_delete( $option_name, 'options' );
				return $this->jwks_response( 'Timeout', 504 );
			},
			10,
			3
		);

		$result = $this->create_validator( $jwks_uri )->validate_id_token( $this->create_jwt_token( $this->create_valid_payload() ) );

		$this->assertIsArray( $result, 'The keys stored by the other request should verify the token' );
		$state = get_option( $option_name );
		$this->assertSame( 0, $state['failures'] );
		$this->assertSame( 0, $state['retry_at'] );
	}

	/**
	 * When the refetch for an unknown key fails, the cached keys are still used.
	 */
	public function test_jwks_failed_refetch_for_unknown_kid_keeps_cached_keys() {
		$jwks_uri = 'https://example.com/jwks';
		$this->mock_jwks_responses( $jwks_uri, array( $this->jwks_response( $this->create_jwks() ), $this->jwks_response( 'Forbidden', 403 ) ) );
		$validator = $this->create_validator( $jwks_uri );
		$this->assertIsArray( $validator->validate_id_token( $this->create_jwt_token( $this->create_valid_payload() ) ) );
		$state = $this->get_stored_jwks_state();
		$state['fetched'] -= OpenID_Connect_Generic_JWT_Validator::REFRESH_MIN_INTERVAL;
		update_option( 'openid_connect_generic_jwks_' . md5( $jwks_uri ), $state, false );

		$unknown = $validator->validate_id_token( $this->create_jwt_token( $this->create_valid_payload(), 'RS256', 'unknown-key-id' ) );
		$known = $validator->validate_id_token( $this->create_jwt_token( $this->create_valid_payload() ) );

		$this->assertSame( 'jwt-verification-failed', $unknown->get_error_code() );
		$this->assertIsArray( $known, 'The cached keys should still verify tokens' );
		$this->assertSame( 2, $this->jwks_requests );
	}

	/**
	 * Keys cached in the transient by earlier versions are used when the first fetch fails, and the transient is removed.
	 */
	public function test_jwks_migrates_legacy_transient() {
		$jwks_uri = 'https://example.com/jwks';
		$transient_name = 'openid_connect_jwks_' . md5( $jwks_uri );
		set_transient( $transient_name, $this->create_jwks(), 3600 );
		$this->mock_jwks_responses( $jwks_uri, array( $this->jwks_response( 'Forbidden', 403 ) ) );

		$result = $this->create_validator( $jwks_uri )->validate_id_token( $this->create_jwt_token( $this->create_valid_payload() ) );

		$this->assertIsArray( $result, 'The migrated keys should verify the token' );
		$this->assertSame( 1, $this->jwks_requests, 'The migrated keys count as expired, so a fresh fetch is tried' );
		$this->assertFalse( get_transient( $transient_name ) );
		$this->assertSame( 'test-key-id', $this->get_stored_jwks_state()['jwks']['keys'][0]['kid'] );
	}

	/**
	 * After a failed fetch, logins don't fetch again until the retry delay passes.
	 */
	public function test_jwks_fetch_backs_off_after_failure() {
		$jwks_uri = 'https://example.com/jwks';
		$this->mock_jwks_responses( $jwks_uri, array( $this->jwks_response( 'Forbidden', 403 ) ) );
		$validator = $this->create_validator( $jwks_uri );

		$first = $validator->validate_id_token( $this->create_jwt_token( $this->create_valid_payload() ) );
		$second = $validator->validate_id_token( $this->create_jwt_token( $this->create_valid_payload() ) );

		$this->assertSame( 1, $this->jwks_requests );
		$this->assertSame( 'jwks-fetch-failed', $first->get_error_code() );
		$this->assertSame( 'jwks-fetch-failed', $second->get_error_code() );

		$state = get_option( 'openid_connect_generic_jwks_' . md5( $jwks_uri ) );
		$this->assertEqualsWithDelta( time() + OpenID_Connect_Generic_JWT_Validator::NO_KEYS_RETRY_DELAY, $state['retry_at'], 5 );
	}

	/**
	 * Store expired keys, as left by an earlier successful fetch.
	 *
	 * @param string $jwks_uri The JWKS URI.
	 *
	 * @return void
	 */
	private function seed_expired_jwks( $jwks_uri = 'https://example.com/jwks' ) {
		update_option(
			'openid_connect_generic_jwks_' . md5( $jwks_uri ),
			array(
				'jwks'     => $this->create_jwks(),
				'fetched'  => time() - 7200,
				'expires'  => time() - 3600,
				'failures' => 0,
				'retry_at' => 0,
			),
			false
		);
	}

	/**
	 * The retry delay doubles with each failure, up to the maximum, while keys are stored.
	 */
	public function test_jwks_retry_delay_doubles() {
		$jwks_uri = 'https://example.com/jwks';
		$option_name = 'openid_connect_generic_jwks_' . md5( $jwks_uri );
		$this->mock_jwks_responses( $jwks_uri, array( $this->jwks_response( 'Server error', 500 ) ) );
		$this->seed_expired_jwks( $jwks_uri );
		$validator = $this->create_validator( $jwks_uri );

		foreach ( array( 300, 600, 1200, 2400, 3600, 3600 ) as $expected_delay ) {
			// Let the previous delay pass.
			$state = get_option( $option_name, array() );
			$state['retry_at'] = 0;
			update_option( $option_name, $state, false );

			$validator->validate_id_token( $this->create_jwt_token( $this->create_valid_payload() ) );

			$state = get_option( $option_name );
			$this->assertEqualsWithDelta( time() + $expected_delay, $state['retry_at'], 5 );
		}
	}

	/**
	 * Retry-After sets the retry delay, in seconds or as an HTTP date.
	 *
	 * @dataProvider retry_after_provider
	 *
	 * @param string|array $retry_after    The Retry-After header, or "HTTP date" for a date $expected_delay from now.
	 * @param bool         $keys_stored    Whether keys from an earlier fetch are stored.
	 * @param int          $expected_delay The expected delay in seconds.
	 */
	public function test_jwks_retry_after_sets_delay( $retry_after, $keys_stored, $expected_delay ) {
		$jwks_uri = 'https://example.com/jwks';
		if ( 'HTTP date' === $retry_after ) {
			$retry_after = gmdate( 'D, d M Y H:i:s \G\M\T', time() + $expected_delay );
		}
		$this->mock_jwks_responses( $jwks_uri, array( $this->jwks_response( 'Slow down', 429, array( 'Retry-After' => $retry_after ) ) ) );
		if ( $keys_stored ) {
			$this->seed_expired_jwks( $jwks_uri );
		}

		$this->create_validator( $jwks_uri )->validate_id_token( $this->create_jwt_token( $this->create_valid_payload() ) );

		$state = get_option( 'openid_connect_generic_jwks_' . md5( $jwks_uri ) );
		$this->assertEqualsWithDelta( time() + $expected_delay, $state['retry_at'], 5 );
	}

	/**
	 * Retry-After headers and the delays they set.
	 *
	 * @return array
	 */
	public function retry_after_provider() {
		return array(
			'keys: seconds longer than the step' => array( '1800', true, 1800 ),
			'keys: seconds shorter than the step' => array( '120', true, OpenID_Connect_Generic_JWT_Validator::RETRY_MIN_DELAY ),
			'keys: HTTP date' => array( 'HTTP date', true, 1800 ),
			'keys: capped at a day' => array( '999999', true, DAY_IN_SECONDS ),
			'keys: relative text ignored' => array( 'tomorrow', true, OpenID_Connect_Generic_JWT_Validator::RETRY_MIN_DELAY ),
			'keys: duplicate headers' => array( array( '7200', '7200' ), true, 7200 ),
			'no keys: seconds longer than the wait' => array( '120', false, 120 ),
			'no keys: capped at an hour' => array( '999999', false, HOUR_IN_SECONDS ),
			'no keys: relative text ignored' => array( 'tomorrow', false, OpenID_Connect_Generic_JWT_Validator::NO_KEYS_RETRY_DELAY ),
		);
	}

	/**
	 * A token signed with a key that isn't cached fetches the JWKS again, at most once per interval.
	 */
	public function test_jwks_refetched_for_unknown_kid() {
		$jwks_uri = 'https://example.com/jwks';
		$old_jwks = $this->create_jwks();
		$old_jwks['keys'][0]['kid'] = 'old-key-id';
		$this->mock_jwks_responses( $jwks_uri, array( $this->jwks_response( $old_jwks ), $this->jwks_response( $this->create_jwks() ) ) );
		$validator = $this->create_validator( $jwks_uri );

		// Cache the old keys, then pretend they were fetched before the refetch interval.
		$this->assertIsArray( $validator->validate_id_token( $this->create_jwt_token( $this->create_valid_payload(), 'RS256', 'old-key-id' ) ) );
		$option_name = 'openid_connect_generic_jwks_' . md5( $jwks_uri );
		$state = get_option( $option_name );
		$state['fetched'] -= OpenID_Connect_Generic_JWT_Validator::REFRESH_MIN_INTERVAL;
		update_option( $option_name, $state, false );

		$rotated = $validator->validate_id_token( $this->create_jwt_token( $this->create_valid_payload() ) );
		$this->assertIsArray( $rotated, 'The rotated key should be fetched' );
		$this->assertSame( 2, $this->jwks_requests );

		// Another unknown key right after a fetch doesn't fetch again.
		$unknown = $validator->validate_id_token( $this->create_jwt_token( $this->create_valid_payload(), 'RS256', 'unknown-key-id' ) );
		$this->assertSame( 'jwt-verification-failed', $unknown->get_error_code() );
		$this->assertSame( 2, $this->jwks_requests );
	}

	/**
	 * Bodies whose character at the 1024 byte limit is split, or ends right at it.
	 *
	 * @return array
	 */
	public function multibyte_bodies() {
		return array(
			'2 bytes, split after 1' => array( 1023, 'é', 1023 ),
			'3 bytes, split after 2' => array( 1022, '…', 1022 ),
			'4 bytes, split after 3' => array( 1021, '😀', 1021 ),
			'3 bytes, ends at the limit' => array( 1021, '…', 1024 ),
			'4 bytes, ends at the limit' => array( 1020, '😀', 1024 ),
		);
	}

	/**
	 * Cutting the logged body never splits a multibyte character, so the log entry still prints.
	 *
	 * @dataProvider multibyte_bodies
	 *
	 * @param int    $before    How many single-byte characters come first.
	 * @param string $character The character at the limit.
	 * @param int    $expected  The bytes kept.
	 */
	public function test_jwks_fetch_failure_log_keeps_multibyte_text_intact( $before, $character, $expected ) {
		$jwks_uri = 'https://example.com/jwks';
		$this->mock_jwks_responses( $jwks_uri, array( $this->jwks_response( str_repeat( 'a', $before ) . $character . 'bbb', 403 ) ) );
		$logged = array();
		$this->logger->method( 'log' )->willReturnCallback(
			function ( $data ) use ( &$logged ) {
				$logged[] = $data;
				return true;
			}
		);

		$this->create_validator( $jwks_uri )->validate_id_token( $this->create_jwt_token( $this->create_valid_payload() ) );

		$this->assertSame( $expected, strlen( $logged[0]['body'] ) );
		$this->assertTrue( mb_check_encoding( $logged[0]['body'], 'UTF-8' ) );
		$this->assertNotSame( '', esc_html( print_r( $logged[0], true ) ) );
	}

	/**
	 * A failed fetch logs the status, caching headers and the start of the body without markup.
	 */
	public function test_jwks_fetch_failure_is_logged() {
		$jwks_uri = 'https://example.com/jwks';
		$body = '<html><body><h1>403.</h1><p>' . str_repeat( 'Forbidden ', 200 ) . '</p></body></html>';
		$this->mock_jwks_responses(
			$jwks_uri,
			array(
				$this->jwks_response(
					$body,
					403,
					array(
						'Content-Type' => 'text/html; charset=UTF-8',
						'Retry-After' => '60',
						'Cache-Control' => 'private',
					)
				),
			)
		);

		$logged = array();
		$this->logger->method( 'log' )->willReturnCallback(
			function ( $data, $type ) use ( &$logged ) {
				$logged[] = array( $data, $type );
				return true;
			}
		);

		$this->create_validator( $jwks_uri )->validate_id_token( $this->create_jwt_token( $this->create_valid_payload() ) );

		$this->assertSame( 'jwks-fetch-failed', $logged[0][1] );
		$entry = $logged[0][0];
		$this->assertSame( 403, $entry['status'] );
		$this->assertSame( 'text/html; charset=UTF-8', $entry['content_type'] );
		$this->assertSame( '60', $entry['retry_after'] );
		$this->assertSame( 'private', $entry['cache_control'] );
		$this->assertStringStartsWith( '403. Forbidden', $entry['body'] );
		$this->assertStringNotContainsString( '<', $entry['body'] );
		$this->assertSame( OpenID_Connect_Generic_JWT_Validator::LOGGED_BODY_LENGTH, strlen( $entry['body'] ) );
	}

	/**
	 * Test that validation fails with an expired token.
	 */
	public function test_jwt_validation_fails_with_expired_token() {
		$payload = array(
			'iss' => 'https://example.com',
			'sub' => 'user123',
			'aud' => 'test-client-id',
			'exp' => time() - 3600, // Expired 1 hour ago.
			'iat' => time() - 7200,
		);

		$id_token = $this->create_jwt_token( $payload );
		$jwks = $this->create_jwks( false ); // Without "alg" to test the fix.

		$validator = $this->create_validator_with_mocked_jwks( $jwks );
		$result = $validator->validate_id_token( $id_token );

		$this->assertInstanceOf( WP_Error::class, $result, 'Should fail with expired token' );
		$this->assertEquals( 'jwt-verification-failed', $result->get_error_code() );
	}

	/**
	 * Test that validation fails with wrong audience.
	 */
	public function test_jwt_validation_fails_with_wrong_audience() {
		$now = time();
		$payload = array(
			'iss' => 'https://example.com',
			'sub' => 'user123',
			'aud' => 'wrong-client-id', // Wrong audience.
			'exp' => $now + 3600,
			'iat' => $now,
		);

		$id_token = $this->create_jwt_token( $payload );
		$jwks = $this->create_jwks( false ); // Without "alg" to test the fix.

		$validator = $this->create_validator_with_mocked_jwks( $jwks );
		$result = $validator->validate_id_token( $id_token );

		$this->assertInstanceOf( WP_Error::class, $result, 'Should fail with wrong audience' );
		$this->assertEquals( 'invalid-aud', $result->get_error_code() );
	}

	/**
	 * Test that validation fails with wrong issuer.
	 */
	public function test_jwt_validation_fails_with_wrong_issuer() {
		$now = time();
		$payload = array(
			'iss' => 'https://wrong-issuer.com', // Wrong issuer.
			'sub' => 'user123',
			'aud' => 'test-client-id',
			'exp' => $now + 3600,
			'iat' => $now,
		);

		$id_token = $this->create_jwt_token( $payload );
		$jwks = $this->create_jwks( false ); // Without "alg" to test the fix.

		$validator = $this->create_validator_with_mocked_jwks( $jwks );
		$result = $validator->validate_id_token( $id_token );

		$this->assertInstanceOf( WP_Error::class, $result, 'Should fail with wrong issuer' );
		$this->assertEquals( 'invalid-iss', $result->get_error_code() );
	}

	/**
	 * Test issuer matching, including the Entra {tenantid} placeholder.
	 *
	 * @dataProvider issuer_matches_provider
	 *
	 * @param mixed  $iss      The token's iss claim.
	 * @param string $expected The expected issuer.
	 * @param mixed  $tid      The token's tid claim.
	 * @param bool   $matches  Whether the issuer should match.
	 */
	public function test_issuer_matches( $iss, $expected, $tid, $matches ) {
		$this->assertSame( $matches, OpenID_Connect_Generic_JWT_Validator::issuer_matches( $iss, $expected, $tid ) );
	}

	/**
	 * Data provider for test_issuer_matches.
	 *
	 * @return array
	 */
	public function issuer_matches_provider() {
		$tenant = '72f988bf-86f1-41af-91ab-2d7cd011db47';
		$other = '9188040d-6c67-4c5b-b112-36a304b66dad';
		$template = 'https://login.microsoftonline.com/{tenantid}/v2.0';

		return array(
			'exact match'                   => array( 'https://example.com', 'https://example.com', null, true ),
			'trailing slash'                => array( 'https://example.com/', 'https://example.com', null, true ),
			'different issuer'              => array( 'https://evil.com', 'https://example.com', null, false ),
			'non-string iss'                => array( array( 'https://example.com' ), 'https://example.com', null, false ),
			'template, tid matches iss'     => array( "https://login.microsoftonline.com/$tenant/v2.0", $template, $tenant, true ),
			'template, uppercase tid'       => array( 'https://login.microsoftonline.com/' . strtoupper( $tenant ) . '/v2.0', $template, strtoupper( $tenant ), true ),
			'template, v1 issuer'           => array( "https://sts.windows.net/$tenant/", 'https://sts.windows.net/{tenantid}/', $tenant, true ),
			'template, tid differs'         => array( "https://login.microsoftonline.com/$tenant/v2.0", $template, $other, false ),
			'template, tid missing'         => array( "https://login.microsoftonline.com/$tenant/v2.0", $template, null, false ),
			'template, tid not a GUID'      => array( 'https://login.microsoftonline.com/evil/v2.0', $template, 'evil', false ),
			'template, tid with path'       => array( 'https://login.microsoftonline.com/x/y/v2.0', $template, 'x/y', false ),
			'template, tid not a string'    => array( "https://login.microsoftonline.com/$tenant/v2.0", $template, array( $tenant ), false ),
			'template, other host'          => array( "https://evil.com/$tenant/v2.0", $template, $tenant, false ),
			'template, literal placeholder' => array( $template, $template, null, false ),
			'no template ignores tid'       => array( "https://login.microsoftonline.com/$tenant/v2.0", "https://login.microsoftonline.com/$other/v2.0", $tenant, false ),
		);
	}

	/**
	 * Test that a signed token from any tenant passes with the {tenantid} issuer.
	 */
	public function test_jwt_validation_with_tenantid_issuer() {
		$now = time();
		$jwks = $this->create_jwks( false );
		$validator = $this->create_validator_with_mocked_jwks( $jwks, 'https://example.com/jwks', 'https://login.microsoftonline.com/{tenantid}/v2.0' );

		foreach ( array( '72f988bf-86f1-41af-91ab-2d7cd011db47', 'b5c2e8a4-1f3d-4e6a-9c7b-0d8e2f1a3b4c' ) as $tid ) {
			$payload = array(
				'iss' => "https://login.microsoftonline.com/$tid/v2.0",
				'tid' => $tid,
				'sub' => 'user123',
				'aud' => 'test-client-id',
				'exp' => $now + 3600,
				'iat' => $now,
			);

			$result = $validator->validate_id_token( $this->create_jwt_token( $payload ) );
			$this->assertIsArray( $result, "Token from tenant $tid should pass" );
		}

		$payload['tid'] = '72f988bf-86f1-41af-91ab-2d7cd011db47';
		$result = $validator->validate_id_token( $this->create_jwt_token( $payload ) );
		$this->assertWPError( $result );
		$this->assertSame( 'invalid-iss', $result->get_error_code() );
	}

	/**
	 * Token times within the allowed clock skew are accepted; times beyond it are rejected.
	 *
	 * @dataProvider clock_skew_provider
	 *
	 * @param array $times Time claims relative to now (seconds).
	 * @param bool  $valid Whether the token should validate.
	 */
	public function test_jwt_validation_allows_clock_skew( $times, $valid ) {
		$now = time();
		$payload = array(
			'iss' => 'https://example.com',
			'sub' => 'user123',
			'aud' => 'test-client-id',
			'exp' => $now + 3600,
			'iat' => $now,
		);
		foreach ( $times as $claim => $offset ) {
			$payload[ $claim ] = $now + $offset;
		}

		$validator = $this->create_validator_with_mocked_jwks( $this->create_jwks() );
		$result = $validator->validate_id_token( $this->create_jwt_token( $payload ) );

		if ( $valid ) {
			$this->assertIsArray( $result );
		} else {
			$this->assertWPError( $result );
			$this->assertSame( 'jwt-verification-failed', $result->get_error_code() );
		}

		// The library's shared leeway is restored for other code using it.
		$this->assertSame( 0, JWT::$leeway );
	}

	/**
	 * Data provider for test_jwt_validation_allows_clock_skew.
	 *
	 * @return array
	 */
	public function clock_skew_provider() {
		return array(
			'iat slightly in the future'   => array( array( 'iat' => 30 ), true ),
			'iat far in the future'        => array( array( 'iat' => 300 ), false ),
			'nbf slightly in the future'   => array( array( 'nbf' => 30 ), true ),
			'exp slightly in the past'     => array( array( 'exp' => -30, 'iat' => -3600 ), true ),
			'exp well in the past'         => array( array( 'exp' => -300, 'iat' => -3600 ), false ),
		);
	}

	/**
	 * Create a back-channel logout token payload, merging in the given claims.
	 *
	 * @param array $claims Claims to add or override. A null value removes the claim.
	 *
	 * @return array
	 */
	private function logout_token_payload( $claims = array() ) {
		$now     = time();
		$payload = array_merge(
			array(
				'iss'    => 'https://example.com',
				'aud'    => 'test-client-id',
				'iat'    => $now,
				'exp'    => $now + 300,
				'jti'    => 'logout-token-1',
				'sub'    => 'user123',
				'sid'    => 'session-abc',
				'events' => array( 'http://schemas.openid.net/event/backchannel-logout' => new stdClass() ),
			),
			$claims
		);
		return array_filter(
			$payload,
			function ( $value ) {
				return null !== $value;
			}
		);
	}

	/**
	 * Test that a valid logout token passes, including one with only a sid.
	 *
	 * @group JWTValidatorTests
	 */
	public function test_logout_token_validation_succeeds() {
		$validator = $this->create_validator_with_mocked_jwks( $this->create_jwks( true ) );

		$result = $validator->validate_logout_token( $this->create_jwt_token( $this->logout_token_payload() ) );
		$this->assertIsArray( $result );
		$this->assertSame( 'user123', $result['sub'] );
		$this->assertSame( 'session-abc', $result['sid'] );

		$sid_only = $validator->validate_logout_token( $this->create_jwt_token( $this->logout_token_payload( array( 'sub' => null ) ) ) );
		$this->assertIsArray( $sid_only );

		$int_sub = $validator->validate_logout_token( $this->create_jwt_token( $this->logout_token_payload( array( 'sub' => 12345 ) ) ) );
		$this->assertIsArray( $int_sub );
		$this->assertSame( 12345, $int_sub['sub'] );
	}

	/**
	 * Test that logout tokens breaking the back-channel logout rules are rejected.
	 *
	 * @group JWTValidatorTests
	 */
	public function test_logout_token_validation_rejects_invalid_tokens() {
		$validator = $this->create_validator_with_mocked_jwks( $this->create_jwks( true ) );

		$cases = array(
			'missing-logout-event' => array( 'events' => null ),
			'missing-sub-and-sid'  => array(
				'sub' => null,
				'sid' => null,
			),
			'unexpected-nonce'     => array( 'nonce' => 'abc' ),
			'missing-jti'          => array( 'jti' => null ),
			'invalid-sub'          => array( 'sub' => array( 'user123' ) ),
			'invalid-sid'          => array( 'sid' => 12345 ),
			'invalid-aud'          => array( 'aud' => 'another-client' ),
		);

		foreach ( $cases as $error_code => $claims ) {
			$result = $validator->validate_logout_token( $this->create_jwt_token( $this->logout_token_payload( $claims ) ) );
			$this->assertWPError( $result, $error_code );
			$this->assertSame( $error_code, $result->get_error_code() );
		}

		$jti_not_string = $validator->validate_logout_token( $this->create_jwt_token( $this->logout_token_payload( array( 'jti' => 12345 ) ) ) );
		$this->assertSame( 'missing-jti', $jti_not_string->get_error_code() );

		$this->assertWPError( $validator->validate_logout_token( '' ), 'an empty token must be rejected' );
	}

	/**
	 * Test that EC and OKP keys without an "alg" can't be used as an HMAC secret.
	 *
	 * Their public key material is a string, so an HS256 token signed with it would
	 * verify if the token's own algorithm were trusted.
	 *
	 * @group JWTValidatorTests
	 */
	public function test_jwks_without_alg_rejects_hmac_with_ec_and_okp_keys() {
		$b64 = function ( $value ) {
			return rtrim( strtr( base64_encode( $value ), '+/', '-_' ), '=' );
		};
		$body   = $b64( wp_json_encode( $this->logout_token_payload() ) );
		$header = $b64( wp_json_encode( array( 'alg' => 'HS256', 'typ' => 'JWT', 'kid' => 'test-key-id' ) ) );

		$ec_key     = openssl_pkey_new(
			array(
				'private_key_type' => OPENSSL_KEYTYPE_EC,
				'curve_name'       => 'prime256v1',
			)
		);
		$ec_details = openssl_pkey_get_details( $ec_key )['ec'];
		$ec_jwk     = array(
			'kty' => 'EC',
			'crv' => 'P-256',
			'kid' => 'test-key-id',
			// OpenSSL drops leading zero bytes; a JWK coordinate is always the curve's full length.
			'x'   => $b64( str_pad( $ec_details['x'], 32, "\0", STR_PAD_LEFT ) ),
			'y'   => $b64( str_pad( $ec_details['y'], 32, "\0", STR_PAD_LEFT ) ),
		);

		$okp_jwk = array(
			'kty' => 'OKP',
			'crv' => 'Ed25519',
			'kid' => 'test-key-id',
			'x'   => $b64( sodium_crypto_sign_publickey( sodium_crypto_sign_keypair() ) ),
		);

		foreach ( array( 'EC' => $ec_jwk, 'OKP' => $okp_jwk ) as $type => $jwk ) {
			// The key material php-jwt would use as the HMAC secret.
			$secret    = JWK::parseKey( $jwk + array( 'alg' => 'HS256' ) )->getKeyMaterial();
			$forged    = $header . '.' . $body . '.' . $b64( hash_hmac( 'sha256', $header . '.' . $body, $secret, true ) );
			$validator = $this->create_validator_with_mocked_jwks( array( 'keys' => array( $jwk ) ) );
			$result    = $validator->validate_logout_token( $forged );
			$this->assertWPError( $result, "HS256 with an $type public key must be rejected" );
			$this->assertSame( 'jwt-verification-failed', $result->get_error_code() );
		}

		// A real ES256 token still verifies against the EC key without an "alg".
		$validator = $this->create_validator_with_mocked_jwks( array( 'keys' => array( $ec_jwk ) ) );
		$es256     = JWT::encode( $this->logout_token_payload(), $ec_key, 'ES256', 'test-key-id' );
		$this->assertIsArray( $validator->validate_logout_token( $es256 ) );
	}

	/**
	 * Test that a logout token with a bad signature is rejected.
	 *
	 * @group JWTValidatorTests
	 */
	public function test_logout_token_validation_rejects_bad_signature() {
		$validator = $this->create_validator_with_mocked_jwks( $this->create_jwks( true ) );
		$token     = $this->create_jwt_token( $this->logout_token_payload() );

		// Swap in a different payload, keeping the original signature.
		$parts    = explode( '.', $token );
		$parts[1] = rtrim( strtr( base64_encode( wp_json_encode( $this->logout_token_payload( array( 'sub' => 'someone-else' ) ) ) ), '+/', '-_' ), '=' );

		$result = $validator->validate_logout_token( implode( '.', $parts ) );
		$this->assertWPError( $result );
		$this->assertSame( 'jwt-verification-failed', $result->get_error_code() );
	}

	/**
	 * Test that forged logout tokens are rejected: unsigned, wrongly signed, expired or from another issuer.
	 *
	 * @group JWTValidatorTests
	 */
	public function test_logout_token_validation_rejects_forged_tokens() {
		$b64 = function ( $value ) {
			return rtrim( strtr( base64_encode( $value ), '+/', '-_' ), '=' );
		};
		$body = $b64( wp_json_encode( $this->logout_token_payload() ) );

		foreach ( array( true, false ) as $jwks_has_alg ) {
			$validator = $this->create_validator_with_mocked_jwks( $this->create_jwks( $jwks_has_alg ) );

			// Unsigned token (alg none).
			$unsigned = $b64( wp_json_encode( array( 'alg' => 'none', 'typ' => 'JWT', 'kid' => 'test-key-id' ) ) ) . '.' . $body . '.';
			$this->assertSame( 'jwt-verification-failed', $validator->validate_logout_token( $unsigned )->get_error_code(), 'alg none must be rejected' );

			// Algorithm confusion: HS256 signed with the public RSA key as the secret.
			$public_pem = openssl_pkey_get_details( $this->public_key )['key'];
			$header     = $b64( wp_json_encode( array( 'alg' => 'HS256', 'typ' => 'JWT', 'kid' => 'test-key-id' ) ) );
			$confused   = $header . '.' . $body . '.' . $b64( hash_hmac( 'sha256', $header . '.' . $body, $public_pem, true ) );
			$this->assertSame( 'jwt-verification-failed', $validator->validate_logout_token( $confused )->get_error_code(), 'HS256 with the public key must be rejected' );
		}

		$validator = $this->create_validator_with_mocked_jwks( $this->create_jwks( true ) );

		// Correctly signed, but with someone else's key under the same key ID.
		$other_key = openssl_pkey_new(
			array(
				'private_key_bits' => 2048,
				'private_key_type' => OPENSSL_KEYTYPE_RSA,
			)
		);
		$other     = JWT::encode( $this->logout_token_payload(), $other_key, 'RS256', 'test-key-id' );
		$this->assertSame( 'jwt-verification-failed', $validator->validate_logout_token( $other )->get_error_code(), 'a token from another key must be rejected' );

		// Expired, and from another issuer.
		$expired = $this->create_jwt_token(
			$this->logout_token_payload(
				array(
					'iat' => time() - 600,
					'exp' => time() - 300,
				)
			)
		);
		$this->assertSame( 'jwt-verification-failed', $validator->validate_logout_token( $expired )->get_error_code(), 'an expired token must be rejected' );

		$wrong_issuer = $this->create_jwt_token( $this->logout_token_payload( array( 'iss' => 'https://attacker.example.com' ) ) );
		$this->assertSame( 'invalid-iss', $validator->validate_logout_token( $wrong_issuer )->get_error_code() );
	}

	/**
	 * A secp256k1 key without "alg" still verifies an ES256K token.
	 *
	 * @group JWTValidatorTests
	 */
	public function test_jwks_without_alg_accepts_es256k_with_secp256k1_key() {
		$b64 = function ( $value ) {
			return rtrim( strtr( base64_encode( $value ), '+/', '-_' ), '=' );
		};
		$key = openssl_pkey_new(
			array(
				'private_key_type' => OPENSSL_KEYTYPE_EC,
				'curve_name' => 'secp256k1',
			)
		);
		$details = openssl_pkey_get_details( $key )['ec'];
		$jwk = array(
			'kty' => 'EC',
			'crv' => 'secp256k1',
			'kid' => 'test-key-id',
			// OpenSSL drops leading zero bytes; a JWK coordinate is always the curve's full length.
			'x' => $b64( str_pad( $details['x'], 32, "\0", STR_PAD_LEFT ) ),
			'y' => $b64( str_pad( $details['y'], 32, "\0", STR_PAD_LEFT ) ),
		);

		$validator = $this->create_validator_with_mocked_jwks( array( 'keys' => array( $jwk ) ) );
		$token = JWT::encode( $this->create_valid_payload(), $key, 'ES256K', 'test-key-id' );

		$this->assertIsArray( $validator->validate_id_token( $token ) );
	}

	/**
	 * Expired keys are fetched again before a logout token is verified.
	 *
	 * @group JWTValidatorTests
	 */
	public function test_logout_token_refetches_expired_keys() {
		$validator = $this->create_validator_with_mocked_jwks( $this->create_jwks() );

		$this->assertIsArray( $validator->validate_logout_token( $this->create_jwt_token( $this->logout_token_payload() ) ) );
		$this->expire_stored_jwks();

		$this->assertIsArray( $validator->validate_logout_token( $this->create_jwt_token( $this->logout_token_payload() ) ) );
		$this->assertSame( 2, $this->jwks_requests );
	}

	/**
	 * A logout token is refused when expired keys can't be fetched again, while an ID token still uses them.
	 *
	 * @group JWTValidatorTests
	 */
	public function test_logout_token_refuses_expired_keys_when_refresh_fails() {
		$jwks_uri = 'https://example.com/jwks';
		$this->mock_jwks_responses(
			$jwks_uri,
			array(
				$this->jwks_response( $this->create_jwks() ),
				$this->jwks_response( 'Forbidden', 403 ),
			)
		);
		$validator = $this->create_validator( $jwks_uri );

		$this->assertIsArray( $validator->validate_logout_token( $this->create_jwt_token( $this->logout_token_payload() ) ) );
		$this->expire_stored_jwks();

		$result = $validator->validate_logout_token( $this->create_jwt_token( $this->logout_token_payload() ) );
		$this->assertWPError( $result );
		$this->assertSame( 'jwks-keys-expired', $result->get_error_code() );
		$this->assertSame( 2, $this->jwks_requests );

		// During the backoff, an ID token still verifies with the last good keys; a logout token doesn't, and no request is made.
		$this->assertIsArray( $validator->validate_id_token( $this->create_jwt_token( $this->create_valid_payload() ) ) );
		$this->assertSame( 'jwks-keys-expired', $validator->validate_logout_token( $this->create_jwt_token( $this->logout_token_payload() ) )->get_error_code() );
		$this->assertSame( 2, $this->jwks_requests );
	}

	/**
	 * With a cache TTL of 0, keys never expire, so logout tokens use them without fetching again.
	 *
	 * @group JWTValidatorTests
	 */
	public function test_logout_token_uses_keys_that_never_expire() {
		$jwks_uri = 'https://example.com/jwks';
		$this->mock_jwks_responses( $jwks_uri, array( $this->jwks_response( $this->create_jwks() ) ) );
		$validator = $this->create_validator( $jwks_uri, 'https://example.com', 0 );

		$this->assertIsArray( $validator->validate_logout_token( $this->create_jwt_token( $this->logout_token_payload() ) ) );
		$this->assertIsArray( $validator->validate_logout_token( $this->create_jwt_token( $this->logout_token_payload() ) ) );
		$this->assertSame( 1, $this->jwks_requests );
	}

	/**
	 * A logout token that isn't shaped like a JWT is refused before any keys are fetched.
	 *
	 * @group JWTValidatorTests
	 */
	public function test_malformed_logout_token_is_refused_without_fetching_keys() {
		$validator = $this->create_validator_with_mocked_jwks( $this->create_jwks() );

		foreach ( array( '', 'not-a-jwt', 'a.b.c', 'e30.e30.', 'eyJ0eXAiOiJKV1QifQ.e30.sig' ) as $token ) {
			$result = $validator->validate_logout_token( $token );
			$this->assertWPError( $result, $token );
			$this->assertSame( 'invalid-logout-token', $result->get_error_code(), $token );
		}

		$this->assertSame( 0, $this->jwks_requests );
	}

	/**
	 * A logout token is refused when no issuer is known to check it against.
	 *
	 * @group JWTValidatorTests
	 */
	public function test_logout_token_requires_a_known_issuer() {
		$validator = $this->create_validator_with_mocked_jwks( $this->create_jwks(), 'https://example.com/jwks', '' );

		$result = $validator->validate_logout_token( $this->create_jwt_token( $this->logout_token_payload( array( 'iss' => 'https://elsewhere.example.com' ) ) ) );
		$this->assertWPError( $result );
		$this->assertSame( 'issuer-not-configured', $result->get_error_code() );
	}

	/**
	 * The logout event must be a JSON object inside a JSON object.
	 *
	 * @group JWTValidatorTests
	 */
	public function test_logout_token_events_must_be_objects() {
		$validator = $this->create_validator_with_mocked_jwks( $this->create_jwks() );
		$event = 'http://schemas.openid.net/event/backchannel-logout';

		foreach ( array( 'event true' => array( $event => true ), 'event string' => array( $event => 'yes' ), 'events string' => $event ) as $label => $events ) {
			$result = $validator->validate_logout_token( $this->create_jwt_token( $this->logout_token_payload( array( 'events' => $events ) ) ) );
			$this->assertWPError( $result, $label );
			$this->assertSame( 'missing-logout-event', $result->get_error_code(), $label );
		}
	}

	/**
	 * An EC key without "alg" is only used with its own curve's algorithm.
	 *
	 * @group JWTValidatorTests
	 */
	public function test_jwks_without_alg_uses_only_the_curve_algorithm() {
		$b64 = function ( $value ) {
			return rtrim( strtr( base64_encode( $value ), '+/', '-_' ), '=' );
		};
		$key = openssl_pkey_new(
			array(
				'private_key_type' => OPENSSL_KEYTYPE_EC,
				'curve_name' => 'secp384r1',
			)
		);
		$details = openssl_pkey_get_details( $key )['ec'];
		$jwk = array(
			'kty' => 'EC',
			'crv' => 'P-384',
			'kid' => 'test-key-id',
			// OpenSSL drops leading zero bytes; a JWK coordinate is always the curve's full length.
			'x' => $b64( str_pad( $details['x'], 48, "\0", STR_PAD_LEFT ) ),
			'y' => $b64( str_pad( $details['y'], 48, "\0", STR_PAD_LEFT ) ),
		);
		$payload = $this->create_valid_payload();

		// Signed with the P-384 key, but with ES256, which the JWT library would accept for this key.
		$validator = $this->create_validator_with_mocked_jwks( array( 'keys' => array( $jwk ) ) );
		$result = $validator->validate_id_token( JWT::encode( $payload, $key, 'ES256', 'test-key-id' ) );

		$this->assertWPError( $result );
		$this->assertSame( 'jwt-verification-failed', $result->get_error_code() );

		// The curve's own algorithm verifies.
		$this->assertIsArray( $validator->validate_id_token( JWT::encode( $payload, $key, 'ES384', 'test-key-id' ) ) );
	}

	/**
	 * Another plugin's php-jwt, loaded first, isn't used to verify tokens.
	 *
	 * @group JWTValidatorTests
	 */
	public function test_validation_ignores_a_foreign_php_jwt() {
		$prefixed = new ReflectionClass( JWT::class );
		if ( JWT::class !== $prefixed->getName() ) {
			$this->markTestSkipped( 'The bundled php-jwt is an alias of the project\'s copy, as in a Composer install.' );
		}
		if ( ! class_exists( 'Firebase\\JWT\\JWT', false ) ) {
			require_once dirname( __DIR__ ) . '/fixtures/foreign-php-jwt.php';
		}

		$validator = $this->create_validator_with_mocked_jwks( $this->create_jwks() );
		$result = $validator->validate_id_token( $this->create_jwt_token( $this->create_valid_payload() ) );

		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		$this->assertSame( 'user123', $result['sub'] );
	}
}
