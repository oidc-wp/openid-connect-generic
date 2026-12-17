<?php
/**
 * Test the OpenID_Connect_Generic_JWT_Validator class.
 *
 * @package OpenID_Connect_Generic
 */

use Firebase\JWT\JWT;
use Firebase\JWT\Key;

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
		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) use ( $jwks_uri, $responses ) {
				if ( $url !== $jwks_uri ) {
					return $preempt;
				}
				$response = $responses[ min( $this->jwks_requests, count( $responses ) - 1 ) ];
				++$this->jwks_requests;
				return $response;
			},
			10,
			3
		);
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
			'unsupported curve' => array( 'p521', 'unsupported EC curve' ),
			'encryption key' => array( 'enc', 'not a signature key' ),
		);
	}

	/**
	 * Build an unusable JWK.
	 *
	 * @param string $type p521 or enc.
	 * @param string $kid  The key ID.
	 *
	 * @return array The JWK.
	 */
	private function create_unusable_jwk( $type, $kid ) {
		if ( 'p521' === $type ) {
			return $this->create_p521_jwk( $kid );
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
	 * A JWKS without any usable key fails.
	 */
	public function test_jwt_validation_fails_without_usable_keys() {
		$jwks = array( 'keys' => array( $this->create_p521_jwk( 'test-key-id' ) ) );

		$validator = $this->create_validator_with_mocked_jwks( $jwks );
		$result = $validator->validate_id_token( $this->create_jwt_token( $this->create_valid_payload() ) );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'jwt-verification-failed', $result->get_error_code() );
		$this->assertStringContainsString( 'No usable keys', $result->get_error_message() );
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
	 * The response's Cache-Control max-age wins over the cache TTL setting.
	 */
	public function test_jwks_cache_honors_max_age() {
		$jwks_uri = 'https://example.com/jwks';
		$this->mock_jwks_responses( $jwks_uri, array( $this->jwks_response( $this->create_jwks(), 200, array( 'Cache-Control' => 'public, max-age=0, must-revalidate' ) ) ) );
		$validator = $this->create_validator( $jwks_uri );

		$this->assertIsArray( $validator->validate_id_token( $this->create_jwt_token( $this->create_valid_payload() ) ) );
		$this->assertIsArray( $validator->validate_id_token( $this->create_jwt_token( $this->create_valid_payload() ) ) );

		$this->assertSame( 2, $this->jwks_requests, 'max-age=0 should not be cached' );
	}

	/**
	 * When a refresh fails, the last keys fetched successfully are still used.
	 */
	public function test_jwks_keeps_last_good_keys_when_refresh_fails() {
		$jwks_uri = 'https://example.com/jwks';
		$this->mock_jwks_responses(
			$jwks_uri,
			array(
				$this->jwks_response( $this->create_jwks(), 200, array( 'Cache-Control' => 'max-age=0' ) ),
				$this->jwks_response( 'Forbidden', 403 ),
			)
		);
		$validator = $this->create_validator( $jwks_uri );

		$this->assertIsArray( $validator->validate_id_token( $this->create_jwt_token( $this->create_valid_payload() ) ) );
		$result = $validator->validate_id_token( $this->create_jwt_token( $this->create_valid_payload() ) );

		$this->assertSame( 2, $this->jwks_requests );
		$this->assertIsArray( $result, 'The last good keys should still verify the token' );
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
		$this->assertEqualsWithDelta( time() + OpenID_Connect_Generic_JWT_Validator::RETRY_MIN_DELAY, $state['retry_at'], 5 );
	}

	/**
	 * The retry delay doubles with each failure, up to the maximum.
	 */
	public function test_jwks_retry_delay_doubles() {
		$jwks_uri = 'https://example.com/jwks';
		$option_name = 'openid_connect_generic_jwks_' . md5( $jwks_uri );
		$this->mock_jwks_responses( $jwks_uri, array( $this->jwks_response( 'Server error', 500 ) ) );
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
	 * @param string $retry_after    The Retry-After header, or "HTTP date" for a date $expected_delay from now.
	 * @param int    $expected_delay The expected delay in seconds.
	 */
	public function test_jwks_retry_after_sets_delay( $retry_after, $expected_delay ) {
		$jwks_uri = 'https://example.com/jwks';
		if ( 'HTTP date' === $retry_after ) {
			$retry_after = gmdate( 'D, d M Y H:i:s \G\M\T', time() + $expected_delay );
		}
		$this->mock_jwks_responses( $jwks_uri, array( $this->jwks_response( 'Slow down', 429, array( 'Retry-After' => $retry_after ) ) ) );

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
			'seconds' => array( '120', 120 ),
			'HTTP date' => array( 'HTTP date', 1800 ),
			'capped at a day' => array( '999999', DAY_IN_SECONDS ),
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
}
