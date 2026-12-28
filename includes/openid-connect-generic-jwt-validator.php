<?php
/**
 * JWT validation and verification class.
 *
 * @package   OpenID_Connect_Generic
 * @category  Authentication
 * @author    Jonathan Daggerhart <jonathan@daggerhart.com>
 * @copyright 2015-2020 daggerhart
 * @license   http://www.gnu.org/licenses/gpl-2.0.txt GPL-2.0+
 */

defined( 'ABSPATH' ) || exit;

use OpenIdConnectGeneric\Vendor\Firebase\JWT\JWT;
use OpenIdConnectGeneric\Vendor\Firebase\JWT\JWK;
use OpenIdConnectGeneric\Vendor\Firebase\JWT\Key;

/**
 * OpenID_Connect_Generic_JWT_Validator class.
 *
 * Handles JWT signature verification and claim validation using JWKS.
 *
 * @package  OpenID_Connect_Generic
 * @category Authentication
 */
class OpenID_Connect_Generic_JWT_Validator {

	/**
	 * Seconds of clock difference allowed between this server and the IDP when checking token times.
	 *
	 * @var int
	 */
	const ALLOWED_CLOCK_SKEW = 60;

	/**
	 * Seconds to wait before fetching the JWKS again after the first failure. Doubles with each failure.
	 *
	 * @var int
	 */
	const RETRY_MIN_DELAY = 300;

	/**
	 * Longest wait, in seconds, before fetching the JWKS again after failures.
	 *
	 * @var int
	 */
	const RETRY_MAX_DELAY = 3600;

	/**
	 * Seconds to wait before fetching the JWKS again after a failure, while no keys are stored.
	 *
	 * Logins fail until a fetch succeeds, so retry soon.
	 *
	 * @var int
	 */
	const NO_KEYS_RETRY_DELAY = 60;

	/**
	 * Longest wait, in seconds, that an IDP's Retry-After header can ask for.
	 *
	 * @var int
	 */
	const RETRY_AFTER_MAX = 86400;

	/**
	 * Fewest seconds between fetches of the JWKS for a key that isn't cached,
	 * and the shortest cache lifetime an IDP's Cache-Control max-age can set.
	 *
	 * @var int
	 */
	const REFRESH_MIN_INTERVAL = 300;

	/**
	 * Longest cache lifetime, in seconds, that an IDP's Cache-Control max-age can set.
	 *
	 * @var int
	 */
	const REFRESH_MAX_INTERVAL = 86400;

	/**
	 * How much of a failed JWKS response body to log, in bytes.
	 *
	 * @var int
	 */
	const LOGGED_BODY_LENGTH = 1024;

	/**
	 * The JWKS endpoint URL.
	 *
	 * @var string
	 */
	private $jwks_uri;

	/**
	 * The expected client ID (audience).
	 *
	 * @var string
	 */
	private $client_id;

	/**
	 * The expected issuer.
	 *
	 * @var string
	 */
	private $issuer;

	/**
	 * JWKS cache TTL in seconds.
	 *
	 * @var int
	 */
	private $cache_ttl;

	/**
	 * Allow HTTP requests to internal/private network endpoints.
	 *
	 * @var bool
	 */
	private $allow_internal_idp;

	/**
	 * Logger instance.
	 *
	 * @var OpenID_Connect_Generic_Option_Logger
	 */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param string                               $jwks_uri           The JWKS endpoint URL.
	 * @param string                               $client_id          The client ID for audience validation.
	 * @param string                               $issuer             The expected issuer.
	 * @param int                                  $cache_ttl          JWKS cache TTL in seconds.
	 * @param bool                                 $allow_internal_idp Allow internal/private network endpoints.
	 * @param OpenID_Connect_Generic_Option_Logger $logger             Logger instance.
	 */
	public function __construct( $jwks_uri, $client_id, $issuer, $cache_ttl, $allow_internal_idp, $logger ) {
		$this->jwks_uri           = $jwks_uri;
		$this->client_id          = $client_id;
		$this->issuer             = $issuer;
		$this->cache_ttl          = $cache_ttl;
		$this->allow_internal_idp = $allow_internal_idp;
		$this->logger             = $logger;
	}

	/**
	 * Make a safe HTTP GET request with optional internal endpoint support.
	 *
	 * By default, uses wp_safe_remote_get() which blocks requests to internal/private
	 * networks (SSRF protection). If allow_internal_idp is enabled, uses wp_remote_get()
	 * to allow connections to localhost and private network identity providers.
	 *
	 * @param string $url  The URL to request.
	 * @param array  $args Optional. Request arguments.
	 *
	 * @return array|WP_Error Response array or WP_Error on failure.
	 */
	private function http_get( $url, $args = array() ) {
		if ( $this->allow_internal_idp ) {
			return wp_remote_get( $url, $args );
		}
		return wp_safe_remote_get( $url, $args );
	}

	/**
	 * Fetch the JWKS, from the cache while it is fresh.
	 *
	 * The last keys fetched successfully are kept, and used when a refresh fails.
	 * After a failed fetch, the next one waits: RETRY_MIN_DELAY at first, doubling
	 * with each failure up to RETRY_MAX_DELAY. A longer Retry-After from the IDP
	 * extends the wait, up to RETRY_AFTER_MAX.
	 *
	 * @param bool $refresh       Fetch again before the cache expires, as when the token's key isn't cached.
	 *                            At most once per REFRESH_MIN_INTERVAL.
	 * @param bool $require_fresh Never return keys past their cache lifetime, even when they can't be fetched again.
	 *
	 * @return array|WP_Error The JWKS array, or WP_Error when no keys are available.
	 */
	private function fetch_jwks( $refresh = false, $require_fresh = false ) {
		$state = $this->get_jwks_state();
		$now = time();
		$has_keys = ! empty( $state['jwks'] );

		if ( $has_keys ) {
			$fresh = 0 === $state['expires'] || $now < $state['expires'];
			if ( $refresh ? $now - $state['fetched'] < self::REFRESH_MIN_INTERVAL : $fresh ) {
				return $this->get_stored_jwks( $state, $now, $require_fresh );
			}
		}

		if ( $now < $state['retry_at'] ) {
			if ( $has_keys ) {
				return $this->get_stored_jwks( $state, $now, $require_fresh );
			}

			$this->logger->log(
				sprintf( 'JWKS unavailable, next retry at %s.', wp_date( 'Y-m-d H:i', $state['retry_at'] ) ),
				'jwks-fetch-failed'
			);
			return new WP_Error(
				'jwks-fetch-failed',
				__( 'Failed to fetch JWKS from identity provider.', 'daggerhart-openid-connect-generic' )
			);
		}

		$result = $this->request_jwks();

		if ( is_wp_error( $result ) ) {
			// Another request may have stored new keys while this one waited for the IDP.
			$latest = $this->get_jwks_state( true );
			if ( $latest['fetched'] > $state['fetched'] && ! empty( $latest['jwks'] ) ) {
				return $this->get_stored_jwks( $latest, $now, $require_fresh );
			}

			++$latest['failures'];
			$keys_stored = ! empty( $latest['jwks'] );
			if ( $keys_stored ) {
				$delay = min( self::RETRY_MIN_DELAY * ( 2 ** min( $latest['failures'] - 1, 10 ) ), self::RETRY_MAX_DELAY );
				$retry_after_max = self::RETRY_AFTER_MAX;
			} else {
				$delay = self::NO_KEYS_RETRY_DELAY;
				$retry_after_max = self::RETRY_MAX_DELAY;
			}
			$error_data = $result->get_error_data();
			if ( is_array( $error_data ) && ! empty( $error_data['retry_after'] ) ) {
				$delay = max( $delay, min( (int) $error_data['retry_after'], $retry_after_max ) );
			}
			$latest['retry_at'] = $now + $delay;
			$this->save_jwks_state( $latest );

			return ! empty( $latest['jwks'] ) ? $this->get_stored_jwks( $latest, $now, $require_fresh ) : $result;
		}

		// The IDP's max-age, within our bounds, wins over the setting. A TTL of 0 or less in the setting never expires.
		if ( null !== $result['max_age'] ) {
			$expires = $now + max( self::REFRESH_MIN_INTERVAL, min( $result['max_age'], self::REFRESH_MAX_INTERVAL ) );
		} elseif ( (int) $this->cache_ttl > 0 ) {
			$expires = $now + (int) $this->cache_ttl;
		} else {
			$expires = 0;
		}

		$this->save_jwks_state(
			array(
				'jwks'     => $result['jwks'],
				'fetched'  => $now,
				'expires'  => $expires,
				'failures' => 0,
				'retry_at' => 0,
			)
		);

		return $result['jwks'];
	}

	/**
	 * The stored keys, unless only keys within their cache lifetime may be used and these have expired.
	 *
	 * @param array $state         The stored JWKS state.
	 * @param int   $now           The current time.
	 * @param bool  $require_fresh Refuse keys past their cache lifetime.
	 *
	 * @return array|WP_Error The JWKS array, or WP_Error when the keys have expired.
	 */
	private function get_stored_jwks( $state, $now, $require_fresh ) {
		$fresh = 0 === $state['expires'] || $now < $state['expires'];
		if ( $require_fresh && ! $fresh ) {
			$error = new WP_Error(
				'jwks-keys-expired',
				__( 'The identity provider\'s keys have expired and could not be fetched again.', 'daggerhart-openid-connect-generic' )
			);
			$this->logger->log( $error, 'jwks-keys-expired' );
			return $error;
		}

		return $state['jwks'];
	}

	/**
	 * Request the JWKS from the IDP.
	 *
	 * @return array|WP_Error The JWKS and the response's Cache-Control max-age (or null),
	 *                        or WP_Error with the Retry-After delay in its data.
	 */
	private function request_jwks() {
		$response = $this->http_get( $this->jwks_uri, array( 'timeout' => 10 ) );

		if ( is_wp_error( $response ) ) {
			$this->logger->log( $response, 'jwks-fetch-failed' );
			return new WP_Error(
				'jwks-fetch-failed',
				__( 'Failed to fetch JWKS from identity provider.', 'daggerhart-openid-connect-generic' ),
				array( 'retry_after' => null )
			);
		}

		$response_code = wp_remote_retrieve_response_code( $response );
		if ( 200 !== $response_code ) {
			$error = new WP_Error(
				'jwks-fetch-failed',
				sprintf(
					/* translators: %d is the HTTP response code */
					__( 'JWKS endpoint returned HTTP %d', 'daggerhart-openid-connect-generic' ),
					$response_code
				),
				array( 'retry_after' => $this->get_retry_after( $response ) )
			);
			$this->logger->log( $this->describe_failed_response( $error, $response ), 'jwks-fetch-failed' );
			return $error;
		}

		$jwks = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $jwks ) || ! $this->has_usable_key( $jwks ) ) {
			$error = new WP_Error(
				'jwks-invalid-format',
				__( 'Invalid JWKS format received from identity provider.', 'daggerhart-openid-connect-generic' ),
				array( 'retry_after' => null )
			);
			$this->logger->log( $this->describe_failed_response( $error, $response ), 'jwks-invalid-format' );
			return $error;
		}

		return array(
			'jwks'    => $jwks,
			'max_age' => $this->get_max_age( $response ),
		);
	}

	/**
	 * Check whether a JWKS holds at least one key that can verify signatures.
	 *
	 * A response without one must not replace the last good keys.
	 *
	 * @param array $jwks The JWKS array.
	 *
	 * @return bool
	 */
	private function has_usable_key( $jwks ) {
		// Keys without "alg" get one from the token later, so any algorithm will do here.
		$jwks = $this->enrich_jwks_with_alg( $jwks, '' );
		$skipped = array();

		try {
			$this->parse_key_set( $jwks, $skipped );
		} catch ( Throwable $e ) {
			return false;
		}

		return true;
	}

	/**
	 * Describe a failed JWKS response for the log.
	 *
	 * @param WP_Error $error    The error.
	 * @param array    $response The HTTP response.
	 *
	 * @return array The error message, status, caching headers and the start of the body.
	 */
	private function describe_failed_response( $error, $response ) {
		// A space before each tag keeps the text of adjacent elements apart.
		$body = wp_strip_all_tags( str_replace( '<', ' <', wp_remote_retrieve_body( $response ) ) );
		$body = trim( preg_replace( '/\s+/', ' ', $body ) );

		return array(
			'message'       => $error->get_error_message(),
			'status'        => wp_remote_retrieve_response_code( $response ),
			'content_type'  => wp_remote_retrieve_header( $response, 'content-type' ),
			'retry_after'   => wp_remote_retrieve_header( $response, 'retry-after' ),
			'cache_control' => wp_remote_retrieve_header( $response, 'cache-control' ),
			'body'          => $this->cut_text( $body, self::LOGGED_BODY_LENGTH ),
		);
	}

	/**
	 * Cut text to a number of bytes without splitting a UTF-8 character.
	 *
	 * Does without mb_strcut(), because mbstring is optional and WordPress has no fallback for it.
	 *
	 * @param string $text   The text.
	 * @param int    $length The most bytes to keep.
	 *
	 * @return string
	 */
	private function cut_text( $text, $length ) {
		if ( strlen( $text ) <= $length ) {
			return $text;
		}

		// Drop a character that lost its last bytes.
		return (string) preg_replace( '/(?:[\xC0-\xDF]|[\xE0-\xEF][\x80-\xBF]?|[\xF0-\xF7][\x80-\xBF]{0,2})\z/', '', substr( $text, 0, $length ) );
	}

	/**
	 * Get the Cache-Control max-age of a response.
	 *
	 * @param array $response The HTTP response.
	 *
	 * @return int|null Seconds, or null when the response has none.
	 */
	private function get_max_age( $response ) {
		$cache_control = wp_remote_retrieve_header( $response, 'cache-control' );
		if ( is_array( $cache_control ) ) {
			$cache_control = implode( ',', $cache_control );
		}

		if ( preg_match( '/(?:^|,)\s*max-age\s*=\s*"?(\d+)"?\s*(?:,|$)/i', (string) $cache_control, $matches ) ) {
			return (int) $matches[1];
		}

		return null;
	}

	/**
	 * Get the Retry-After delay of a response.
	 *
	 * @param array $response The HTTP response.
	 *
	 * @return int|null Seconds, or null when the response has none.
	 */
	private function get_retry_after( $response ) {
		$retry_after = wp_remote_retrieve_header( $response, 'retry-after' );
		if ( is_array( $retry_after ) ) {
			$retry_after = reset( $retry_after );
		}
		$retry_after = trim( (string) $retry_after );

		if ( '' === $retry_after ) {
			return null;
		}

		if ( ctype_digit( $retry_after ) ) {
			return (int) $retry_after;
		}

		// Only the HTTP date format (RFC 9110 section 5.6.7), not relative text such as "tomorrow".
		$retry_at = DateTime::createFromFormat( 'D, d M Y H:i:s \G\M\T', $retry_after, new DateTimeZone( 'UTC' ) );
		if ( false === $retry_at ) {
			return null;
		}

		return max( 0, $retry_at->getTimestamp() - time() );
	}

	/**
	 * Get the stored JWKS state for this JWKS URI.
	 *
	 * @param bool $reload Read the database again instead of this request's cache.
	 *
	 * @return array{jwks: array|null, fetched: int, expires: int, failures: int, retry_at: int}
	 */
	private function get_jwks_state( $reload = false ) {
		$option_name = $this->get_jwks_option_name();
		if ( $reload ) {
			wp_cache_delete( $option_name, 'options' );
			// An option missing earlier in this request is also remembered in "notoptions".
			$notoptions = wp_cache_get( 'notoptions', 'options' );
			if ( is_array( $notoptions ) && isset( $notoptions[ $option_name ] ) ) {
				unset( $notoptions[ $option_name ] );
				wp_cache_set( 'notoptions', $notoptions, 'options' );
			}
		}

		$state = get_option( $option_name, false );
		if ( false === $state ) {
			$state = $this->migrate_legacy_jwks();
		}
		if ( ! is_array( $state ) ) {
			$state = array();
		}

		return array(
			'jwks'     => isset( $state['jwks'] ) && is_array( $state['jwks'] ) ? $state['jwks'] : null,
			'fetched'  => isset( $state['fetched'] ) ? (int) $state['fetched'] : 0,
			'expires'  => isset( $state['expires'] ) ? (int) $state['expires'] : 0,
			'failures' => isset( $state['failures'] ) ? (int) $state['failures'] : 0,
			'retry_at' => isset( $state['retry_at'] ) ? (int) $state['retry_at'] : 0,
		);
	}

	/**
	 * Move keys cached by earlier versions in a transient into the JWKS state.
	 *
	 * They count as expired, so they're only used when a fresh fetch fails.
	 *
	 * @return array The JWKS state, empty when there was nothing to move.
	 */
	private function migrate_legacy_jwks() {
		$transient_name = 'openid_connect_jwks_' . md5( $this->jwks_uri );
		$legacy_jwks = get_transient( $transient_name );
		if ( false === $legacy_jwks ) {
			return array();
		}

		delete_transient( $transient_name );
		if ( ! is_array( $legacy_jwks ) || ! $this->has_usable_key( $legacy_jwks ) ) {
			return array();
		}

		$state = array(
			'jwks'     => $legacy_jwks,
			'fetched'  => 0,
			'expires'  => 1,
			'failures' => 0,
			'retry_at' => 0,
		);
		$this->save_jwks_state( $state );

		return $state;
	}

	/**
	 * Let the next login fetch the JWKS at once, for every JWKS URI, keeping any stored keys.
	 *
	 * Called when the plugin settings are saved, as an admin does after fixing a failing fetch.
	 *
	 * @return void
	 */
	public static function reset_retry_waits() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Option names vary by JWKS URI.
		$option_names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'openid_connect_generic_jwks_' ) . '%' ) );

		foreach ( $option_names as $option_name ) {
			$state = get_option( $option_name );
			if ( is_array( $state ) && ( ! empty( $state['failures'] ) || ! empty( $state['retry_at'] ) ) ) {
				$state['failures'] = 0;
				$state['retry_at'] = 0;
				update_option( $option_name, $state, false );
			}
		}
	}

	/**
	 * Store the JWKS state for this JWKS URI.
	 *
	 * @param array $state The JWKS state.
	 *
	 * @return void
	 */
	private function save_jwks_state( $state ) {
		update_option( $this->get_jwks_option_name(), $state, false );
	}

	/**
	 * Get the name of the option holding the JWKS state for this JWKS URI.
	 *
	 * @return string
	 */
	private function get_jwks_option_name() {
		return 'openid_connect_generic_jwks_' . md5( $this->jwks_uri );
	}

	/**
	 * Check a token's issuer against the expected issuer.
	 *
	 * An expected issuer containing `{tenantid}` (Microsoft Entra multitenant
	 * discovery documents) matches when the placeholder is replaced with the
	 * token's `tid` claim, which must be a GUID.
	 *
	 * @param mixed  $iss             The token's iss claim.
	 * @param string $expected_issuer The expected issuer.
	 * @param mixed  $tid             The token's tid claim, if any.
	 *
	 * @return bool
	 */
	public static function issuer_matches( $iss, $expected_issuer, $tid = null ) {
		if ( ! is_string( $iss ) || ! is_string( $expected_issuer ) ) {
			return false;
		}

		if ( false !== strpos( $expected_issuer, '{tenantid}' ) ) {
			if ( ! is_string( $tid ) || ! preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $tid ) ) {
				return false;
			}
			$expected_issuer = str_replace( '{tenantid}', $tid, $expected_issuer );
		}

		return rtrim( $iss, '/' ) === rtrim( $expected_issuer, '/' );
	}

	/**
	 * Validate JWT claims.
	 *
	 * @param object $decoded_jwt The decoded JWT payload.
	 * @param bool   $require_sub Whether the token must have a subject claim.
	 *
	 * @return true|WP_Error True if valid, WP_Error on failure.
	 */
	private function validate_jwt_claims( $decoded_jwt, $require_sub = true ) {
		// Validate subject (sub) claim.
		if ( $require_sub && ( ! isset( $decoded_jwt->sub ) || empty( $decoded_jwt->sub ) ) ) {
			return new WP_Error(
				'missing-sub',
				__( 'Token missing subject claim.', 'daggerhart-openid-connect-generic' )
			);
		}

		// Validate expiration (exp) claim - JWT library already validates this, but double-check.
		if ( ! isset( $decoded_jwt->exp ) ) {
			return new WP_Error(
				'missing-exp',
				__( 'Token missing expiration claim.', 'daggerhart-openid-connect-generic' )
			);
		}

		// Validate issued at (iat) claim.
		if ( ! isset( $decoded_jwt->iat ) ) {
			return new WP_Error(
				'missing-iat',
				__( 'Token missing issued at claim.', 'daggerhart-openid-connect-generic' )
			);
		}

		// Validate audience (aud) claim.
		if ( ! isset( $decoded_jwt->aud ) ) {
			return new WP_Error(
				'missing-aud',
				__( 'Token missing audience claim.', 'daggerhart-openid-connect-generic' )
			);
		}

		// Audience can be string or array.
		$aud = $decoded_jwt->aud;
		$audience_valid = false;

		if ( is_array( $aud ) ) {
			$audience_valid = in_array( $this->client_id, $aud, true );
		} elseif ( is_string( $aud ) ) {
			$audience_valid = ( $aud === $this->client_id );
		}

		if ( ! $audience_valid ) {
			return new WP_Error(
				'invalid-aud',
				__( 'Token audience does not match client.', 'daggerhart-openid-connect-generic' )
			);
		}

		// Validate issuer (iss) claim if configured.
		if ( ! empty( $this->issuer ) ) {
			if ( ! isset( $decoded_jwt->iss ) ) {
				return new WP_Error(
					'missing-iss',
					__( 'Token missing issuer claim.', 'daggerhart-openid-connect-generic' )
				);
			}

			$tid = isset( $decoded_jwt->tid ) ? $decoded_jwt->tid : null;
			if ( ! self::issuer_matches( $decoded_jwt->iss, $this->issuer, $tid ) ) {
				$this->logger->log(
					sprintf(
						'Issuer mismatch - Expected: "%s", Received: "%s". Configure the correct issuer in Settings > OpenID Connect Client > Issuer field, or via the OIDC_ISSUER constant.',
						$this->issuer,
						$decoded_jwt->iss
					),
					'issuer-mismatch'
				);
				return new WP_Error(
					'invalid-iss',
					__( 'Token issuer does not match expected issuer.', 'daggerhart-openid-connect-generic' )
				);
			}
		}

		return true;
	}

	/**
	 * Extract the algorithm from JWT header.
	 *
	 * @param string $id_token The JWT ID token.
	 *
	 * @return string|null The algorithm from JWT header or null if not found.
	 */
	private function get_jwt_header_alg( $id_token ) {
		$header = $this->get_jwt_header( $id_token );

		return isset( $header['alg'] ) ? $header['alg'] : null;
	}

	/**
	 * Extract the key ID from JWT header.
	 *
	 * @param string $id_token The JWT ID token.
	 *
	 * @return string|null The key ID from JWT header or null if not found.
	 */
	private function get_jwt_header_kid( $id_token ) {
		$header = $this->get_jwt_header( $id_token );

		return isset( $header['kid'] ) ? $header['kid'] : null;
	}

	/**
	 * Decode the JWT header.
	 *
	 * @param string $id_token The JWT ID token.
	 *
	 * @return array|null The decoded JWT header or null if it could not be decoded.
	 */
	private function get_jwt_header( $id_token ) {
		$token_parts = explode( '.', $id_token );
		if ( count( $token_parts ) < 2 ) {
			return null;
		}

		$header_base64 = $token_parts[0];
		$header_json = JWT::urlsafeB64Decode( $header_base64 );
		$header = json_decode( $header_json, true );

		return is_array( $header ) ? $header : null;
	}

	/**
	 * Enrich JWKS with algorithm from JWT header if missing.
	 *
	 * Some identity providers (like Microsoft Entra ID) return JWKs without
	 * the "alg" parameter. This method adds an algorithm to each key that's
	 * missing it, ensuring compatibility with the Firebase JWT library which
	 * requires "alg" to be present.
	 *
	 * The JWT header's algorithm is only used when it belongs to the key's
	 * type, so a key is only ever used with its own kind of algorithm. Keys of
	 * other types are left without an "alg", and parsing the key set skips them.
	 *
	 * @param array  $jwks The JWKS array with keys.
	 * @param string $jwt  The JWT.
	 *
	 * @return array The enriched JWKS array.
	 */
	private function enrich_jwks_with_alg( $jwks, $jwt ) {
		if ( ! isset( $jwks['keys'] ) || ! is_array( $jwks['keys'] ) ) {
			return $jwks;
		}

		$jwt_alg = $this->get_jwt_header_alg( $jwt );

		foreach ( $jwks['keys'] as $index => $key ) {
			if ( ! is_array( $key ) || isset( $key['alg'] ) ) {
				continue;
			}

			$algs = $this->get_algs_for_key( $key );
			if ( empty( $algs ) ) {
				continue;
			}

			// Use the JWT header's algorithm if it fits this key, otherwise the key type's default.
			$jwks['keys'][ $index ]['alg'] = in_array( $jwt_alg, $algs, true ) ? $jwt_alg : $algs[0];
		}

		return $jwks;
	}

	/**
	 * The signature algorithms the JWT library can use with a JWK, by its key type, default first.
	 *
	 * @param array $key The JWK.
	 *
	 * @return string[] The algorithms, or an empty array for unsupported key types.
	 */
	private function get_algs_for_key( $key ) {
		switch ( $key['kty'] ?? '' ) {
			case 'RSA':
				// PS256 needs phpseclib, which isn't bundled.
				return array( 'RS256', 'RS384', 'RS512' );

			case 'EC':
				$curve_algs = array(
					'P-256' => 'ES256',
					'secp256k1' => 'ES256K',
					'P-384' => 'ES384',
				);
				$crv = $key['crv'] ?? '';
				return is_string( $crv ) && isset( $curve_algs[ $crv ] ) ? array( $curve_algs[ $crv ] ) : array();

			case 'OKP':
				return array( 'EdDSA' );

			default:
				return array();
		}
	}

	/**
	 * Parse the JWKS into keys, skipping keys that can't verify signatures.
	 *
	 * A JWKS may also hold encryption keys, or keys the JWT library doesn't
	 * support (such as EC P-521). Skip those instead of failing the whole set.
	 *
	 * @param array $jwks    The JWKS array with keys.
	 * @param array $skipped Set to the reason for each skipped key, by key ID.
	 *
	 * @return array<string, Key> The usable keys, by key ID.
	 *
	 * @throws UnexpectedValueException When the JWKS holds no usable key.
	 */
	private function parse_key_set( $jwks, &$skipped ) {
		$keys = array();
		$skipped = array();

		if ( empty( $jwks['keys'] ) || ! is_array( $jwks['keys'] ) ) {
			throw new UnexpectedValueException( 'JWK Set did not contain any keys' );
		}

		foreach ( $jwks['keys'] as $index => $jwk ) {
			$kid = is_array( $jwk ) && isset( $jwk['kid'] ) && is_scalar( $jwk['kid'] ) ? (string) $jwk['kid'] : (string) $index;

			if ( ! is_array( $jwk ) ) {
				$skipped[ $kid ] = 'not a JSON object';
				continue;
			}

			// Only signature keys verify signatures (RFC 7517 section 4.2).
			if ( isset( $jwk['use'] ) && 'sig' !== $jwk['use'] ) {
				$skipped[ $kid ] = 'not a signature key';
				continue;
			}

			// Keys of a supported type got an algorithm in enrich_jwks_with_alg().
			if ( ! isset( $jwk['alg'] ) ) {
				$skipped[ $kid ] = 'unsupported key type or curve';
				continue;
			}

			try {
				$key = JWK::parseKey( $jwk );
			} catch ( Throwable $e ) {
				$skipped[ $kid ] = $e->getMessage();
				continue;
			}

			// The JWT library returns no key for key types and curves it doesn't support.
			if ( null === $key ) {
				$skipped[ $kid ] = 'unsupported key type or curve';
				continue;
			}

			$keys[ $kid ] = $key;
		}

		if ( empty( $keys ) ) {
			throw new UnexpectedValueException( 'No usable keys found in JWK Set' );
		}

		return $keys;
	}

	/**
	 * Check whether a JWKS has a key with the given key ID.
	 *
	 * @param array  $jwks The JWKS array with keys.
	 * @param string $kid  The key ID.
	 *
	 * @return bool
	 */
	private function jwks_has_kid( $jwks, $kid ) {
		if ( empty( $jwks['keys'] ) || ! is_array( $jwks['keys'] ) ) {
			return false;
		}

		foreach ( $jwks['keys'] as $jwk ) {
			if ( is_array( $jwk ) && isset( $jwk['kid'] ) && is_scalar( $jwk['kid'] ) && (string) $jwk['kid'] === $kid ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Say why the token's key is unusable, instead of reporting an unknown "kid".
	 *
	 * @param mixed              $token_kid    The "kid" from the token header.
	 * @param array<string, Key> $keys         The usable keys, by key ID.
	 * @param array              $skipped_keys The reason for each skipped key, by key ID.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the token names a skipped key.
	 */
	private function check_token_key_was_not_skipped( $token_kid, $keys, $skipped_keys ) {
		if ( is_string( $token_kid ) && ! isset( $keys[ $token_kid ] ) && isset( $skipped_keys[ $token_kid ] ) ) {
			throw new UnexpectedValueException(
				sprintf( 'the token is signed with key "%s", which can\'t be used: %s', esc_html( $token_kid ), esc_html( $skipped_keys[ $token_kid ] ) )
			);
		}
	}

	/**
	 * Validate and verify an ID token.
	 *
	 * @param string $id_token The JWT ID token to validate.
	 *
	 * @return array|WP_Error Array of claims if valid, WP_Error on failure.
	 */
	public function validate_id_token( $id_token ) {
		$decoded_jwt = $this->decode_jwt( $id_token );
		if ( is_wp_error( $decoded_jwt ) ) {
			return $decoded_jwt;
		}

		// Validate additional claims.
		$claims_valid = $this->validate_jwt_claims( $decoded_jwt );
		if ( is_wp_error( $claims_valid ) ) {
			$this->logger->log( $claims_valid, 'jwt-claims-invalid' );
			return $claims_valid;
		}

		// Convert stdClass to array for consistency with existing code.
		return json_decode( json_encode( $decoded_jwt ), true );
	}

	/**
	 * Validate and verify a back-channel logout token.
	 *
	 * A logout token arrives directly from the IDP, not over the plugin's own
	 * TLS connection to it, so its signature is its only protection: it is only
	 * verified with keys within their cache lifetime.
	 *
	 * @see https://openid.net/specs/openid-connect-backchannel-1_0.html#Validation
	 *
	 * @param string $logout_token The JWT logout token to validate.
	 *
	 * @return array|WP_Error Array of claims if valid, WP_Error on failure.
	 */
	public function validate_logout_token( $logout_token ) {
		// Anyone can send a logout token, so refuse one that isn't shaped like a JWT before fetching keys.
		$header = is_string( $logout_token ) && 3 === count( explode( '.', $logout_token ) ) ? $this->get_jwt_header( $logout_token ) : null;
		if ( ! isset( $header['alg'] ) || ! is_string( $header['alg'] ) ) {
			$error = new WP_Error( 'invalid-logout-token', __( 'Logout token is not a signed JWT.', 'daggerhart-openid-connect-generic' ) );
			$this->logger->log( $error, 'logout-token-invalid' );
			return $error;
		}

		// The spec requires checking the issuer, so a logout token needs one to check against.
		if ( empty( $this->issuer ) ) {
			$error = new WP_Error( 'issuer-not-configured', __( 'Logout tokens need an issuer to check against. Set the Issuer setting.', 'daggerhart-openid-connect-generic' ) );
			$this->logger->log( $error, 'logout-token-invalid' );
			return $error;
		}

		$decoded_jwt = $this->decode_jwt( $logout_token, true );
		if ( is_wp_error( $decoded_jwt ) ) {
			return $decoded_jwt;
		}

		// A logout token may identify the user by sub, sid or both.
		$claims_valid = $this->validate_jwt_claims( $decoded_jwt, false );
		if ( ! is_wp_error( $claims_valid ) ) {
			$claims_valid = $this->validate_logout_token_claims( $decoded_jwt );
		}
		if ( is_wp_error( $claims_valid ) ) {
			$this->logger->log( $claims_valid, 'logout-token-invalid' );
			return $claims_valid;
		}

		return json_decode( json_encode( $decoded_jwt ), true );
	}

	/**
	 * Validate the claims specific to a back-channel logout token.
	 *
	 * @param object $decoded_jwt The decoded JWT payload.
	 *
	 * @return true|WP_Error True if valid, WP_Error on failure.
	 */
	private function validate_logout_token_claims( $decoded_jwt ) {
		$logout_event = 'http://schemas.openid.net/event/backchannel-logout';
		if ( ! isset( $decoded_jwt->events ) || ! is_object( $decoded_jwt->events ) || ! isset( $decoded_jwt->events->{ $logout_event } ) || ! is_object( $decoded_jwt->events->{ $logout_event } ) ) {
			return new WP_Error( 'missing-logout-event', __( 'Logout token missing back-channel logout event.', 'daggerhart-openid-connect-generic' ) );
		}

		if ( empty( $decoded_jwt->sub ) && empty( $decoded_jwt->sid ) ) {
			return new WP_Error( 'missing-sub-and-sid', __( 'Logout token missing both subject and session ID claims.', 'daggerhart-openid-connect-generic' ) );
		}

		// Like ID tokens, the sub must be a string or an integer.
		if ( isset( $decoded_jwt->sub ) && ! is_string( $decoded_jwt->sub ) && ! is_int( $decoded_jwt->sub ) ) {
			return new WP_Error( 'invalid-sub', __( 'Logout token subject claim must be a string or integer.', 'daggerhart-openid-connect-generic' ) );
		}

		if ( isset( $decoded_jwt->sid ) && ! is_string( $decoded_jwt->sid ) ) {
			return new WP_Error( 'invalid-sid', __( 'Logout token session ID claim must be a string.', 'daggerhart-openid-connect-generic' ) );
		}

		if ( isset( $decoded_jwt->nonce ) ) {
			return new WP_Error( 'unexpected-nonce', __( 'Logout token must not contain a nonce claim.', 'daggerhart-openid-connect-generic' ) );
		}

		if ( empty( $decoded_jwt->jti ) || ! is_string( $decoded_jwt->jti ) ) {
			return new WP_Error( 'missing-jti', __( 'Logout token missing JWT ID claim.', 'daggerhart-openid-connect-generic' ) );
		}

		return true;
	}

	/**
	 * Verify a JWT's signature against the JWKS and decode it.
	 *
	 * @param string $jwt                The JWT to verify.
	 * @param bool   $require_fresh_keys Only use keys within their cache lifetime.
	 *
	 * @return object|WP_Error The decoded JWT payload, WP_Error on failure.
	 */
	private function decode_jwt( $jwt, $require_fresh_keys = false ) {
		// Check if JWKS URI is configured.
		if ( empty( $this->jwks_uri ) ) {
			$error = new WP_Error(
				'jwks-not-configured',
				__( 'JWKS URI not configured. JWT signature verification requires JWKS endpoint.', 'daggerhart-openid-connect-generic' )
			);
			$this->logger->log( $error, 'jwks-not-configured' );
			return $error;
		}

		// Fetch JWKS.
		$jwks = $this->fetch_jwks( false, $require_fresh_keys );
		if ( is_wp_error( $jwks ) ) {
			return $jwks;
		}

		// The IDP may have rotated its keys since they were cached.
		$token_kid = $this->get_jwt_header_kid( $jwt );
		if ( is_string( $token_kid ) && ! $this->jwks_has_kid( $jwks, $token_kid ) ) {
			$jwks = $this->fetch_jwks( true, $require_fresh_keys );
			if ( is_wp_error( $jwks ) ) {
				return $jwks;
			}
		}

		// Enrich JWKS with algorithm from JWT header if keys are missing "alg".
		// This ensures compatibility with providers like Microsoft Entra ID that
		// don't include "alg" in their JWKS.
		$jwks = $this->enrich_jwks_with_alg( $jwks, $jwt );

		// Verify JWT signature and decode.
		try {
			// Parse JWKS into Key objects.
			$skipped_keys = array();
			$keys = $this->parse_key_set( $jwks, $skipped_keys );

			$this->check_token_key_was_not_skipped( $token_kid, $keys, $skipped_keys );

			// OpenID Connect Core 1.0 section 10.1 only requires a "kid" in the
			// JWT header when the JWKS holds more than one key, so verify a token
			// without one against the only key.
			if ( 1 === count( $keys ) && null === $token_kid ) {
				$keys = reset( $keys );
			}

			// Decode and verify JWT signature.
			// The JWT library will automatically validate exp, nbf, and signature.
			// JWT::$leeway is shared with other code using the library, so restore it afterwards.
			$previous_leeway = JWT::$leeway;
			JWT::$leeway = max( (int) $previous_leeway, self::ALLOWED_CLOCK_SKEW );
			try {
				return JWT::decode( $jwt, $keys );
			} finally {
				JWT::$leeway = $previous_leeway;
			}
		} catch ( Throwable $e ) {
			$error = new WP_Error(
				'jwt-verification-failed',
				sprintf(
					/* translators: %s is the error message */
					__( 'JWT verification failed: %s', 'daggerhart-openid-connect-generic' ),
					$e->getMessage()
				)
			);
			$this->logger->log( $error, 'jwt-verification-failed' );
			return $error;
		}
	}
}
