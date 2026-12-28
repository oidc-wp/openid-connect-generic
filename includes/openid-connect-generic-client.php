<?php
/**
 * Plugin OIDC/oAuth client class.
 *
 * @package   OpenID_Connect_Generic
 * @category  Authentication
 * @author    Jonathan Daggerhart <jonathan@daggerhart.com>
 * @copyright 2015-2020 daggerhart
 * @license   http://www.gnu.org/licenses/gpl-2.0.txt GPL-2.0+
 */

defined( 'ABSPATH' ) || exit;

/**
 * OpenID_Connect_Generic_Client class.
 *
 * Plugin OIDC/oAuth client class.
 *
 * @package  OpenID_Connect_Generic
 * @category Authentication
 */
class OpenID_Connect_Generic_Client {

	/**
	 * The OIDC/oAuth client ID.
	 *
	 * @see OpenID_Connect_Generic_Option_Settings::client_id
	 *
	 * @var string
	 */
	private $client_id;

	/**
	 * The OIDC/oAuth client secret.
	 *
	 * @see OpenID_Connect_Generic_Option_Settings::client_secret
	 *
	 * @var string
	 */
	private $client_secret;

	/**
	 * The OIDC/oAuth scopes.
	 *
	 * @see OpenID_Connect_Generic_Option_Settings::scope
	 *
	 * @var string
	 */
	private $scope;

	/**
	 * The OIDC/oAuth authorization endpoint URL.
	 *
	 * @see OpenID_Connect_Generic_Option_Settings::endpoint_login
	 *
	 * @var string
	 */
	private $endpoint_login;

	/**
	 * The OIDC/oAuth User Information endpoint URL.
	 *
	 * @see OpenID_Connect_Generic_Option_Settings::endpoint_userinfo
	 *
	 * @var string
	 */
	private $endpoint_userinfo;

	/**
	 * The OIDC/oAuth token validation endpoint URL.
	 *
	 * @see OpenID_Connect_Generic_Option_Settings::endpoint_token
	 *
	 * @var string
	 */
	private $endpoint_token;

	/**
	 * The login flow "ajax" endpoint URI.
	 *
	 * @see OpenID_Connect_Generic_Option_Settings::redirect_uri
	 *
	 * @var string
	 */
	private $redirect_uri;

	/**
	 * The specifically requested authentication contract at the IDP
	 *
	 * @see OpenID_Connect_Generic_Option_Settings::acr_values
	 *
	 * @var string
	 */
	private $acr_values;

	/**
	 * The JWKS endpoint URL for JWT signature verification.
	 *
	 * @see OpenID_Connect_Generic_Option_Settings::endpoint_jwks
	 *
	 * @var string
	 */
	private $endpoint_jwks;

	/**
	 * The issuer URL for JWT validation.
	 *
	 * @see OpenID_Connect_Generic_Option_Settings::issuer
	 *
	 * @var string
	 */
	private $issuer;

	/**
	 * The JWKS cache TTL in seconds.
	 *
	 * @see OpenID_Connect_Generic_Option_Settings::jwks_cache_ttl
	 *
	 * @var int
	 */
	private $jwks_cache_ttl;

	/**
	 * The state time limit. States are only valid for 3 minutes.
	 *
	 * @see OpenID_Connect_Generic_Option_Settings::state_time_limit
	 *
	 * @var int
	 */
	private $state_time_limit = 180;

	/**
	 * Default name of the cookie that identifies the browser that started a login.
	 *
	 * Managed hosts such as WP Engine and Pantheon strip most cookies from cacheable requests,
	 * but pass cookies whose names start with `wordpress_` to PHP.
	 *
	 * @var string
	 */
	const BROWSER_COOKIE = 'wordpress_openid_connect_generic_browser';

	/**
	 * Allow HTTP requests to internal/private network endpoints.
	 *
	 * @see OpenID_Connect_Generic_Option_Settings::allow_internal_idp
	 *
	 * @var bool
	 */
	private $allow_internal_idp;

	/**
	 * The logger object instance.
	 *
	 * @var OpenID_Connect_Generic_Option_Logger
	 */
	private $logger;

	/**
	 * Client constructor.
	 *
	 * @param string                               $client_id          @see OpenID_Connect_Generic_Option_Settings::client_id for description.
	 * @param string                               $client_secret      @see OpenID_Connect_Generic_Option_Settings::client_secret for description.
	 * @param string                               $scope              @see OpenID_Connect_Generic_Option_Settings::scope for description.
	 * @param string                               $endpoint_login     @see OpenID_Connect_Generic_Option_Settings::endpoint_login for description.
	 * @param string                               $endpoint_userinfo  @see OpenID_Connect_Generic_Option_Settings::endpoint_userinfo for description.
	 * @param string                               $endpoint_token     @see OpenID_Connect_Generic_Option_Settings::endpoint_token for description.
	 * @param string                               $redirect_uri       @see OpenID_Connect_Generic_Option_Settings::redirect_uri for description.
	 * @param string                               $acr_values         @see OpenID_Connect_Generic_Option_Settings::acr_values for description.
	 * @param string                               $endpoint_jwks      @see OpenID_Connect_Generic_Option_Settings::endpoint_jwks for description.
	 * @param string                               $issuer             @see OpenID_Connect_Generic_Option_Settings::issuer for description.
	 * @param int                                  $jwks_cache_ttl     @see OpenID_Connect_Generic_Option_Settings::jwks_cache_ttl for description.
	 * @param int                                  $state_time_limit   @see OpenID_Connect_Generic_Option_Settings::state_time_limit for description.
	 * @param bool                                 $allow_internal_idp @see OpenID_Connect_Generic_Option_Settings::allow_internal_idp for description.
	 * @param OpenID_Connect_Generic_Option_Logger $logger             The plugin logging object instance.
	 */
	public function __construct( $client_id, $client_secret, $scope, $endpoint_login, $endpoint_userinfo, $endpoint_token, $redirect_uri, $acr_values, $endpoint_jwks, $issuer, $jwks_cache_ttl, $state_time_limit, $allow_internal_idp, $logger ) {
		$this->client_id = $client_id;
		$this->client_secret = $client_secret;
		$this->scope = $scope;
		$this->endpoint_login = $endpoint_login;
		$this->endpoint_userinfo = $endpoint_userinfo;
		$this->endpoint_token = $endpoint_token;
		$this->redirect_uri = $redirect_uri;
		$this->acr_values = $acr_values;
		$this->endpoint_jwks = $endpoint_jwks;
		$this->issuer = $issuer;
		$this->jwks_cache_ttl = $jwks_cache_ttl;
		$this->state_time_limit = $state_time_limit;
		$this->allow_internal_idp = $allow_internal_idp;
		$this->logger = $logger;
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
	 * Make a safe HTTP POST request with optional internal endpoint support.
	 *
	 * By default, uses wp_safe_remote_post() which blocks requests to internal/private
	 * networks (SSRF protection). If allow_internal_idp is enabled, uses wp_remote_post()
	 * to allow connections to localhost and private network identity providers.
	 *
	 * @param string $url  The URL to request.
	 * @param array  $args Optional. Request arguments.
	 *
	 * @return array|WP_Error Response array or WP_Error on failure.
	 */
	private function http_post( $url, $args = array() ) {
		if ( $this->allow_internal_idp ) {
			return wp_remote_post( $url, $args );
		}
		return wp_safe_remote_post( $url, $args );
	}

	/**
	 * Provides the configured Redirect URI supplied to the IDP.
	 *
	 * @return string
	 */
	public function get_redirect_uri() {
		return $this->redirect_uri;
	}

	/**
	 * Provide the configured IDP endpoint login URL.
	 *
	 * @return string
	 */
	public function get_endpoint_login_url() {
		return $this->endpoint_login;
	}

	/**
	 * Provide the configured scope requested from the IDP.
	 *
	 * @return string
	 */
	public function get_scope() {
		return $this->scope;
	}

	/**
	 * Validate the request for login authentication
	 *
	 * @param array<string> $request The authentication request results.
	 *
	 * @return array<string>|WP_Error
	 */
	public function validate_authentication_request( $request ) {
		// Look for an existing error of some kind.
		if ( isset( $request['error'] ) ) {
			$error_code = sanitize_text_field( $request['error'] );
			$error_message = 'An unknown error occurred.';

			// Use the IDP's error description if available for better diagnostics.
			if ( ! empty( $request['error_description'] ) ) {
				$error_message = sprintf(
					'IDP error %s: %s',
					$error_code,
					sanitize_text_field( $request['error_description'] )
				);
			}

			return new WP_Error( $error_code, $error_message, $request );
		}

		// Make sure we have a legitimate authentication code and valid state.
		if ( ! isset( $request['code'] ) ) {
			return new WP_Error( 'no-code', 'No authentication code present in the request.', $request );
		}

		// Check the client request state.
		if ( ! isset( $request['state'] ) ) {
			do_action( 'openid-connect-generic-no-state-provided' );
			return new WP_Error( 'missing-state', __( 'Missing state.', 'daggerhart-openid-connect-generic' ), $request );
		}

		if ( ! $this->check_state( $request['state'] ) ) {
			return new WP_Error( 'invalid-state', __( 'Invalid state.', 'daggerhart-openid-connect-generic' ), $request );
		}

		return $request;
	}

	/**
	 * Get the authorization code from the request
	 *
	 * @param array<string>|WP_Error $request The authentication request results.
	 *
	 * @return string|WP_Error
	 */
	public function get_authentication_code( $request ) {
		if ( ! isset( $request['code'] ) ) {
			return new WP_Error( 'missing-authentication-code', __( 'Missing authentication code.', 'daggerhart-openid-connect-generic' ), $request );
		}

		return $request['code'];
	}

	/**
	 * Using the authorization_code, request an authentication token from the IDP.
	 *
	 * @param string|WP_Error $code          The authorization code.
	 * @param string          $code_verifier The PKCE code verifier, if PKCE was used.
	 *
	 * @return array<mixed>|WP_Error
	 */
	public function request_authentication_token( $code, $code_verifier = '' ) {

		$request = array(
			'body' => array(
				'code'          => $code,
				'client_id'     => $this->client_id,
				'client_secret' => $this->client_secret,
				'redirect_uri'  => $this->redirect_uri,
				'grant_type'    => 'authorization_code',
			),
			// Add Host header - required for when the openid-connect endpoint is behind a reverse-proxy.
			'headers' => array( 'Host' => $this->get_host_header( $this->endpoint_token ) ),
		);

		if ( ! empty( $this->acr_values ) ) {
			$request['body'] += array( 'acr_values' => $this->acr_values );
		}

		if ( ! empty( $code_verifier ) ) {
			$request['body']['code_verifier'] = $code_verifier;
		}

		// Allow modifications to the request.
		$request = apply_filters( 'openid-connect-generic-alter-request', $request, 'get-authentication-token' );

		// Call the server and ask for a token.
		$start_time = microtime( true );
		$response   = $this->http_post( $this->endpoint_token, $request );
		$end_time   = microtime( true );
		$this->logger->log( $this->endpoint_token, 'token-request', $end_time - $start_time );

		if ( is_wp_error( $response ) ) {
			$response->add( 'request_authentication_token', __( 'Request for authentication token failed.', 'daggerhart-openid-connect-generic' ) );
		}

		return $response;
	}

	/**
	 * Using the refresh token, request new tokens from the idp
	 *
	 * @param string $refresh_token The refresh token previously obtained from token response.
	 *
	 * @return array|WP_Error
	 */
	public function request_new_tokens( $refresh_token ) {
		$request = array(
			'body' => array(
				'refresh_token' => $refresh_token,
				'client_id'     => $this->client_id,
				'client_secret' => $this->client_secret,
				'grant_type'    => 'refresh_token',
			),
		);

		// Allow modifications to the request.
		$request = apply_filters( 'openid-connect-generic-alter-request', $request, 'refresh-token' );

		// Call the server and ask for new tokens.
		$start_time = microtime( true );
		$response   = $this->http_post( $this->endpoint_token, $request );
		$end_time   = microtime( true );
		$this->logger->log( $this->endpoint_token, 'token-refresh', $end_time - $start_time );

		if ( is_wp_error( $response ) ) {
			$response->add( 'refresh_token', __( 'Refresh token failed.', 'daggerhart-openid-connect-generic' ) );
		}

		return $response;
	}

	/**
	 * Extract and decode the token body of a token response
	 *
	 * @param array<mixed>|WP_Error $token_result The token response.
	 *
	 * @return array<mixed>|WP_Error|null
	 */
	public function get_token_response( $token_result ) {
		if ( ! isset( $token_result['body'] ) ) {
			return new WP_Error( 'missing-token-body', __( 'Missing token body.', 'daggerhart-openid-connect-generic' ), $token_result );
		}

		// Extract the token response from token.
		$token_response = json_decode( $token_result['body'], true );

		// Check that the token response body was able to be parsed.
		if ( ! is_array( $token_response ) ) {
			return new WP_Error( 'invalid-token', __( 'Invalid token.', 'daggerhart-openid-connect-generic' ), $token_result );
		}

		if ( isset( $token_response['error'] ) ) {
			// The specification requires text, but some providers send an object. WP_Error discards everything when its code is empty.
			$has_error_code = is_scalar( $token_response['error'] ) && ! empty( $token_response['error'] );
			$error = $has_error_code ? (string) $token_response['error'] : 'invalid-token';
			$error_description = $has_error_code ? $error : __( 'Invalid token.', 'daggerhart-openid-connect-generic' );
			if ( isset( $token_response['error_description'] ) && is_scalar( $token_response['error_description'] ) ) {
				$error_description = (string) $token_response['error_description'];
			}
			return new WP_Error( $error, $error_description, $token_result );
		}

		return $token_response;
	}

	/**
	 * Exchange an access_token for a user_claim from the userinfo endpoint
	 *
	 * @param string $access_token The access token supplied from authentication user claim.
	 *
	 * @return array|WP_Error
	 */
	public function request_userinfo( $access_token ) {
		// Allow modifications to the request.
		$request = apply_filters( 'openid-connect-generic-alter-request', array(), 'get-userinfo' );

		/*
		 * Section 5.3.1 of the spec recommends sending the access token using the authorization header
		 * a filter may or may not have already added headers - make sure they exist then add the token.
		 */
		if ( ! array_key_exists( 'headers', $request ) || ! is_array( $request['headers'] ) ) {
			$request['headers'] = array();
		}

		$request['headers']['Authorization'] = 'Bearer ' . $access_token;

		// Add Host header - required for when the openid-connect endpoint is behind a reverse-proxy.
		$request['headers']['Host'] = $this->get_host_header( $this->endpoint_userinfo );

		// Attempt the request including the access token in the query string for backwards compatibility.
		$start_time = microtime( true );
		$response   = $this->http_get( $this->endpoint_userinfo, $request );

		// This endpoint can support GET or POST requests according to spec, but some IDPs only allow one.
		// If the GET request failed to produce valid json, attempt a POST request.
		// Spec: https://openid.net/specs/openid-connect-core-1_0.html#UserInfoRequest.
		if ( ! is_wp_error( $response ) && json_decode( $response['body'] ) === null ) {
			$response = $this->http_post( $this->endpoint_userinfo, $request );
		}

		$end_time = microtime( true );
		$this->logger->log( $this->endpoint_userinfo, 'userinfo-request', $end_time - $start_time );

		if ( is_wp_error( $response ) ) {
			$response->add( 'request_userinfo', __( 'Request for userinfo failed.', 'daggerhart-openid-connect-generic' ) );
		}

		return $response;
	}

	/**
	 * Build the Host header value for a request to an endpoint.
	 *
	 * The port is included when the URL has a non-default one, as RFC 9110 section 7.2 requires.
	 * Identity providers such as Authentik build the token issuer from this header.
	 *
	 * @param string $endpoint_url The endpoint URL.
	 *
	 * @return string The host, with ":port" when the port isn't the scheme's default.
	 */
	private function get_host_header( $endpoint_url ) {
		$parsed_url = wp_parse_url( $endpoint_url );

		if ( empty( $parsed_url['host'] ) ) {
			return '';
		}

		$host = $parsed_url['host'];

		if ( ! empty( $parsed_url['port'] ) ) {
			$default_ports = array(
				'http'  => 80,
				'https' => 443,
			);
			$scheme = isset( $parsed_url['scheme'] ) ? strtolower( $parsed_url['scheme'] ) : '';

			if ( ! isset( $default_ports[ $scheme ] ) || $default_ports[ $scheme ] !== $parsed_url['port'] ) {
				$host .= ':' . $parsed_url['port'];
			}
		}

		return $host;
	}

	/**
	 * Generate a new state, save it as a transient, and return the state hash.
	 *
	 * @param string $redirect_to The redirect URL to be used after IDP authentication.
	 *
	 * @return string
	 */
	public function new_state( $redirect_to ) {
		// New state with cryptographically secure random bytes.
		$state = bin2hex( random_bytes( 16 ) );
		$state_value = array(
			$state => array(
				'redirect_to' => $redirect_to,
			),
		);

		// Allow storing more data with the state. Eg. to identify user relationships.
		$state_value = apply_filters( 'openid-connect-generic-new-state-value', $state_value, $this );

		set_transient( 'openid-connect-generic-state--' . $state, $state_value, $this->state_time_limit );

		return $state;
	}

	/**
	 * Check the existence of a given state transient.
	 *
	 * @param string $state The state hash to validate.
	 *
	 * @return bool
	 */
	public function check_state( $state ) {

		if ( ! is_string( $state ) || ! preg_match( '/^[a-f0-9]{32}$/', $state ) ) {
			do_action( 'openid-connect-generic-state-not-found', $state );
			$this->logger->log( 'State is malformed.', 'invalid-state' );
			return false;
		}

		$state_found = true;

		if ( ! get_option( '_transient_openid-connect-generic-state--' . $state ) ) {
			do_action( 'openid-connect-generic-state-not-found', $state );
			$state_found = false;
		}

		$valid = get_transient( 'openid-connect-generic-state--' . $state );

		if ( ! $valid && $state_found ) {
			do_action( 'openid-connect-generic-state-expired', $state );
		}

		if ( ! $valid ) {
			$this->logger->log( 'State not found or expired.', 'invalid-state' );
			return false;
		}

		// The state must come back to the browser that started the login, and only once.
		$binding = get_transient( 'openid-connect-generic-state--' . $state . '--browser' );
		$browser_id = $this->get_browser_id();
		$reason = '';
		if ( empty( $binding ) ) {
			$reason = 'State is not linked to a browser.';
		} elseif ( empty( $browser_id ) ) {
			$reason = 'Browser cookie missing from the request.';
		} elseif ( ! hash_equals( $binding, $this->hash_browser_id( $browser_id ) ) ) {
			$reason = 'Browser cookie does not match the state.';
		}

		if ( ! empty( $reason ) ) {
			do_action( 'openid-connect-generic-state-not-found', $state );
			$this->logger->log( $reason, 'invalid-state' );
			return false;
		}

		delete_transient( 'openid-connect-generic-state--' . $state . '--browser' );

		return true;
	}

	/**
	 * Link a state to the browser that started the login.
	 *
	 * @param string $state      The state hash.
	 * @param string $browser_id The browser identifier from the browser cookie.
	 *
	 * @return void
	 */
	public function bind_state( $state, $browser_id ) {
		set_transient( 'openid-connect-generic-state--' . $state . '--browser', $this->hash_browser_id( $browser_id ), $this->state_time_limit );
	}

	/**
	 * Generate a nonce for a state and store it for checking against the id_token.
	 *
	 * @param string $state The state hash.
	 *
	 * @return string
	 */
	public function new_nonce( $state ) {
		$nonce = bin2hex( random_bytes( 16 ) );
		set_transient( 'openid-connect-generic-state--' . $state . '--nonce', $nonce, $this->state_time_limit );

		return $nonce;
	}

	/**
	 * Check the id_token nonce against the one sent for this state.
	 *
	 * A missing nonce claim is logged and allowed, for IDPs that do not return it.
	 *
	 * @param array<string, mixed> $id_token_claim The id_token claim.
	 * @param string               $state          The state hash.
	 *
	 * @return true|WP_Error
	 */
	public function validate_id_token_nonce( $id_token_claim, $state ) {
		if ( ! isset( $id_token_claim['nonce'] ) ) {
			$this->logger->log( 'The IDP did not return a nonce in the id_token.', 'missing-nonce' );
			return true;
		}

		$expected = get_transient( 'openid-connect-generic-state--' . $state . '--nonce' );
		if ( empty( $expected ) || ! is_string( $id_token_claim['nonce'] ) || ! hash_equals( $expected, $id_token_claim['nonce'] ) ) {
			return new WP_Error( 'invalid-nonce', __( 'Invalid nonce.', 'daggerhart-openid-connect-generic' ), $id_token_claim );
		}

		return true;
	}

	/**
	 * Generate a PKCE code verifier for a state and store it for the token request.
	 *
	 * @param string $state The state hash.
	 *
	 * @return string The S256 code challenge to send with the authorization request.
	 */
	public function new_code_challenge( $state ) {
		$code_verifier = bin2hex( random_bytes( 32 ) );
		set_transient( 'openid-connect-generic-state--' . $state . '--pkce', $code_verifier, $this->state_time_limit );

		return rtrim( strtr( base64_encode( hash( 'sha256', $code_verifier, true ) ), '+/', '-_' ), '=' );
	}

	/**
	 * Get the PKCE code verifier stored for a state.
	 *
	 * @param string $state The state hash.
	 *
	 * @return string Empty when PKCE was not used.
	 */
	public function get_code_verifier( $state ) {
		$code_verifier = get_transient( 'openid-connect-generic-state--' . $state . '--pkce' );

		return is_string( $code_verifier ) ? $code_verifier : '';
	}

	/**
	 * Store the authorization URL for a state that still needs linking to a browser.
	 *
	 * @param string $state The state hash.
	 * @param string $url   The authorization URL.
	 *
	 * @return void
	 */
	public function set_state_url( $state, $url ) {
		set_transient( 'openid-connect-generic-state--' . $state . '--url', $url, $this->state_time_limit );
	}

	/**
	 * Get the authorization URL stored for a state.
	 *
	 * @param string $state The state hash.
	 *
	 * @return string Empty when none is stored.
	 */
	public function get_state_url( $state ) {
		$url = get_transient( 'openid-connect-generic-state--' . $state . '--url' );

		return is_string( $url ) ? $url : '';
	}

	/**
	 * Whether a state has already been linked to a browser.
	 *
	 * @param string $state The state hash.
	 *
	 * @return bool
	 */
	public function is_state_bound( $state ) {
		return ! empty( get_transient( 'openid-connect-generic-state--' . $state . '--browser' ) );
	}

	/**
	 * Whether a state is linked to the current browser.
	 *
	 * @param string $state The state hash.
	 *
	 * @return bool
	 */
	public function is_state_bound_to_browser( $state ) {
		$binding = get_transient( 'openid-connect-generic-state--' . $state . '--browser' );
		$browser_id = $this->get_browser_id();

		return ! empty( $binding ) && ! empty( $browser_id ) && hash_equals( $binding, $this->hash_browser_id( $browser_id ) );
	}

	/**
	 * Remove a state and everything stored with it.
	 *
	 * @param string $state The state hash.
	 *
	 * @return void
	 */
	public function delete_state( $state ) {
		delete_transient( 'openid-connect-generic-state--' . $state );
		delete_transient( 'openid-connect-generic-state--' . $state . '--browser' );
		delete_transient( 'openid-connect-generic-state--' . $state . '--url' );
		delete_transient( 'openid-connect-generic-state--' . $state . '--nonce' );
		delete_transient( 'openid-connect-generic-state--' . $state . '--pkce' );
	}

	/**
	 * Get the name of the browser cookie.
	 *
	 * @return string
	 */
	public function get_browser_cookie_name() {
		/**
		 * Filters the name of the cookie that identifies the browser that started a login.
		 *
		 * @param string $name The cookie name.
		 */
		$name = apply_filters( 'openid-connect-generic-browser-cookie-name', self::BROWSER_COOKIE );

		return is_string( $name ) && preg_match( '/^[A-Za-z0-9_-]+$/', $name ) ? $name : self::BROWSER_COOKIE;
	}

	/**
	 * Get the browser identifier from the browser cookie.
	 *
	 * @return string Empty when the cookie is missing or malformed.
	 */
	public function get_browser_id() {
		$name = $this->get_browser_cookie_name();
		if ( empty( $_COOKIE[ $name ] ) || ! is_string( $_COOKIE[ $name ] ) ) {
			return '';
		}

		$browser_id = sanitize_text_field( wp_unslash( $_COOKIE[ $name ] ) );

		return preg_match( '/^[a-f0-9]{32}$/', $browser_id ) ? $browser_id : '';
	}

	/**
	 * Get the browser identifier, setting the browser cookie if it is missing and headers allow it.
	 *
	 * @return string Empty when there is no cookie and it can no longer be set.
	 */
	public function ensure_browser_id() {
		$browser_id = $this->get_browser_id();
		if ( ! empty( $browser_id ) ) {
			return $browser_id;
		}

		if ( $this->headers_sent() ) {
			return '';
		}

		$browser_id = bin2hex( random_bytes( 16 ) );
		$this->send_browser_cookie( $browser_id );
		$_COOKIE[ $this->get_browser_cookie_name() ] = $browser_id;

		return $browser_id;
	}

	/**
	 * Whether response headers have already been sent.
	 *
	 * @return bool
	 */
	protected function headers_sent() {
		return headers_sent();
	}

	/**
	 * Send the browser cookie.
	 *
	 * @param string $browser_id The browser identifier.
	 *
	 * @return void
	 */
	protected function send_browser_cookie( $browser_id ) {
		setcookie(
			$this->get_browser_cookie_name(),
			$browser_id,
			array(
				'expires'  => 0,
				'path'     => '/',
				'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}

	/**
	 * Hash a browser identifier for storage.
	 *
	 * @param string $browser_id The browser identifier.
	 *
	 * @return string
	 */
	private function hash_browser_id( $browser_id ) {
		return wp_hash( $browser_id );
	}

	/**
	 * Get the authorization state from the request
	 *
	 * @param array<string>|WP_Error $request The authentication request results.
	 *
	 * @return string|WP_Error
	 */
	public function get_authentication_state( $request ) {
		if ( ! isset( $request['state'] ) ) {
			return new WP_Error( 'missing-authentication-state', __( 'Missing authentication state.', 'daggerhart-openid-connect-generic' ), $request );
		}

		return $request['state'];
	}

	/**
	 * Ensure that the token meets basic requirements.
	 *
	 * @param array $token_response The token response.
	 *
	 * @return bool|WP_Error
	 */
	public function validate_token_response( $token_response ) {
		/*
		 * Ensure 2 specific items exist with the token response in order
		 * to proceed with confidence:  id_token and token_type == 'Bearer'
		 */
		if ( ! isset( $token_response['id_token'] ) ||
			 ! isset( $token_response['token_type'] ) || strcasecmp( $token_response['token_type'], 'Bearer' )
		) {
			return new WP_Error( 'invalid-token-response', 'Invalid token response', $token_response );
		}

		return true;
	}

	/**
	 * Extract and validate the id_token_claim from the token_response.
	 *
	 * @param array $token_response The token response.
	 *
	 * @return array|WP_Error
	 */
	public function get_id_token_claim( $token_response ) {
		// Validate there is an id_token.
		if ( ! isset( $token_response['id_token'] ) ) {
			return new WP_Error( 'no-identity-token', __( 'No identity token.', 'daggerhart-openid-connect-generic' ), $token_response );
		}

		// Check if JWKS endpoint is configured for JWT signature verification.
		if ( ! empty( $this->endpoint_jwks ) ) {
			// Validate JWT signature and claims.
			$id_token_claim = $this->get_jwt_validator()->validate_id_token( $token_response['id_token'] );

			if ( is_wp_error( $id_token_claim ) ) {
				$this->logger->log( $id_token_claim, 'jwt-validation-failed' );
				return $id_token_claim;
			}

			return $id_token_claim;
		}

		$this->logger->log(
			'No JWKS URI is set, so ID token signatures are not verified. The plugin relies on the HTTPS connection to the token endpoint instead, so that endpoint must use HTTPS. Setting the JWKS URI is recommended: Settings > OpenID Connect Client > Connection.',
			'jwks-not-configured-insecure'
		);

		// OpenID Connect Core 1.0, section 3.1.3.7, step 6: TLS to the token endpoint can stand in for the signature check.
		$tmp = explode( '.', $token_response['id_token'] );

		if ( ! isset( $tmp[1] ) ) {
			return new WP_Error( 'missing-identity-token', __( 'Missing identity token.', 'daggerhart-openid-connect-generic' ), $token_response );
		}

		// Extract the id_token's claims from the token (no signature verification).
		$id_token_claim = json_decode(
			base64_decode(
				str_replace( // Because token is encoded in base64 URL (and not just base64).
					array( '-', '_' ),
					array( '+', '/' ),
					$tmp[1]
				)
			),
			true
		);

		return $id_token_claim;
	}

	/**
	 * Get a JWT validator for the configured identity provider.
	 *
	 * @return OpenID_Connect_Generic_JWT_Validator
	 */
	private function get_jwt_validator() {
		// Use configured issuer if provided, otherwise derive from endpoint_login.
		$issuer = ! empty( $this->issuer )
			? $this->issuer
			: $this->get_issuer_from_endpoint( $this->endpoint_login );

		return new OpenID_Connect_Generic_JWT_Validator(
			$this->endpoint_jwks,
			$this->client_id,
			$issuer,
			$this->jwks_cache_ttl,
			$this->allow_internal_idp,
			$this->logger
		);
	}

	/**
	 * Validate a back-channel logout token from the identity provider.
	 *
	 * Unlike ID tokens there is no fallback without signature verification,
	 * so the JWKS endpoint must be configured.
	 *
	 * @param string $logout_token The JWT logout token.
	 *
	 * @return array|WP_Error The logout token claims, WP_Error on failure.
	 */
	public function validate_logout_token( $logout_token ) {
		return $this->get_jwt_validator()->validate_logout_token( $logout_token );
	}

	/**
	 * Extract issuer URL from endpoint URL.
	 *
	 * The issuer is typically the base URL (scheme + host + trailing slash).
	 *
	 * @param string $endpoint_url The full endpoint URL.
	 *
	 * @return string The issuer URL.
	 */
	public function get_issuer_from_endpoint( $endpoint_url ) {
		$parsed = wp_parse_url( $endpoint_url );

		if ( ! $parsed || ! isset( $parsed['scheme'] ) || ! isset( $parsed['host'] ) ) {
			return $endpoint_url;
		}

		$issuer = $parsed['scheme'] . '://' . $parsed['host'];

		// Add port if non-standard.
		if ( isset( $parsed['port'] ) ) {
			$default_ports = array(
				'http' => 80,
				'https' => 443,
			);
			if ( ! isset( $default_ports[ $parsed['scheme'] ] ) || $parsed['port'] != $default_ports[ $parsed['scheme'] ] ) {
				$issuer .= ':' . $parsed['port'];
			}
		}

		return $issuer;
	}

	/**
	 * Ensure the id_token_claim contains the required values.
	 *
	 * @param array $id_token_claim The ID token claim.
	 *
	 * @return bool|WP_Error
	 */
	public function validate_id_token_claim( $id_token_claim ) {
		if ( ! is_array( $id_token_claim ) ) {
			return new WP_Error( 'bad-id-token-claim', __( 'Bad ID token claim.', 'daggerhart-openid-connect-generic' ), $id_token_claim );
		}

		// Validate the identification data and its value.
		if ( ! isset( $id_token_claim['sub'] ) || empty( $id_token_claim['sub'] ) ) {
			return new WP_Error( 'no-subject-identity', __( 'No subject identity.', 'daggerhart-openid-connect-generic' ), $id_token_claim );
		}

		// Validate expiration claim.
		if ( ! isset( $id_token_claim['exp'] ) ) {
			return new WP_Error( 'missing-exp', __( 'Token missing expiration claim.', 'daggerhart-openid-connect-generic' ), $id_token_claim );
		}
		if ( time() - OpenID_Connect_Generic_JWT_Validator::ALLOWED_CLOCK_SKEW >= $id_token_claim['exp'] ) {
			return new WP_Error( 'token-expired', __( 'Token has expired.', 'daggerhart-openid-connect-generic' ), $id_token_claim );
		}

		// Validate issued at claim.
		if ( ! isset( $id_token_claim['iat'] ) ) {
			return new WP_Error( 'missing-iat', __( 'Token missing issued at claim.', 'daggerhart-openid-connect-generic' ), $id_token_claim );
		}

		// Validate audience claim matches client_id (can be string or array).
		if ( ! isset( $id_token_claim['aud'] ) ) {
			return new WP_Error( 'missing-aud', __( 'Token missing audience claim.', 'daggerhart-openid-connect-generic' ), $id_token_claim );
		}

		$aud = $id_token_claim['aud'];
		$audience_valid = false;

		if ( is_array( $aud ) ) {
			$audience_valid = in_array( $this->client_id, $aud, true );
		} elseif ( is_string( $aud ) ) {
			$audience_valid = ( $aud === $this->client_id );
		}

		if ( ! $audience_valid ) {
			return new WP_Error( 'invalid-aud', __( 'Token audience does not match client.', 'daggerhart-openid-connect-generic' ), $id_token_claim );
		}

		// Validate issuer claim if configured or endpoint_login is available.
		$expected_issuer = ! empty( $this->issuer ) ?
			$this->issuer :
			( ! empty( $this->endpoint_login ) ? $this->get_issuer_from_endpoint( $this->endpoint_login ) : '' );

		if ( ! empty( $expected_issuer ) ) {
			if ( ! isset( $id_token_claim['iss'] ) ) {
				return new WP_Error( 'missing-iss', __( 'Token missing issuer claim.', 'daggerhart-openid-connect-generic' ), $id_token_claim );
			}

			$tid = isset( $id_token_claim['tid'] ) ? $id_token_claim['tid'] : null;
			if ( ! OpenID_Connect_Generic_JWT_Validator::issuer_matches( $id_token_claim['iss'], $expected_issuer, $tid ) ) {
				$this->logger->log(
					sprintf(
						'Issuer mismatch - Expected: "%s", Received: "%s". Configure the correct issuer in Settings > OpenID Connect Client > Issuer field, or via the OIDC_ISSUER constant.',
						$expected_issuer,
						$id_token_claim['iss']
					),
					'issuer-mismatch'
				);
				return new WP_Error(
					'invalid-iss',
					sprintf(
						__( 'Token issuer does not match expected issuer.', 'daggerhart-openid-connect-generic' ),
					),
					$id_token_claim
				);
			}
		}

		// Validate acr values when the option is set in the configuration.
		if ( ! empty( $this->acr_values ) && isset( $id_token_claim['acr'] ) ) {
			if ( $this->acr_values != $id_token_claim['acr'] ) {
				return new WP_Error( 'no-match-acr', __( 'No matching acr values.', 'daggerhart-openid-connect-generic' ), $id_token_claim );
			}
		}

		return true;
	}

	/**
	 * Attempt to exchange the access_token for a user_claim.
	 *
	 * @param array $token_response The token response.
	 *
	 * @return array|WP_Error|null
	 */
	public function get_user_claim( $token_response ) {
		// Send a userinfo request to get user claim.
		$user_claim_result = $this->request_userinfo( $token_response['access_token'] );

		// Make sure we didn't get an error, and that the response body exists.
		if ( is_wp_error( $user_claim_result ) || ! isset( $user_claim_result['body'] ) ) {
			return new WP_Error( 'bad-claim', __( 'Bad user claim.', 'daggerhart-openid-connect-generic' ), $user_claim_result );
		}

		$user_claim = json_decode( $user_claim_result['body'], true );

		return $user_claim;
	}

	/**
	 * Make sure the user_claim has all required values, and that the subject
	 * identity matches of the id_token matches that of the user_claim.
	 *
	 * @param array $user_claim     The authenticated user claim.
	 * @param array $id_token_claim The ID token claim.
	 *
	 * @return bool|WP_Error
	 */
	public function validate_user_claim( $user_claim, $id_token_claim ) {
		// Validate the user claim.
		if ( ! is_array( $user_claim ) ) {
			return new WP_Error( 'invalid-user-claim', __( 'Invalid user claim.', 'daggerhart-openid-connect-generic' ), $user_claim );
		}

		// Allow for errors from the IDP.
		if ( isset( $user_claim['error'] ) ) {
			$message = __( 'Error from the IDP.', 'daggerhart-openid-connect-generic' );
			if ( ! empty( $user_claim['error_description'] ) && is_scalar( $user_claim['error_description'] ) ) {
				$message = (string) $user_claim['error_description'];
			}
			$code = is_scalar( $user_claim['error'] ) ? 'invalid-user-claim-' . $user_claim['error'] : 'invalid-user-claim';
			return new WP_Error( $code, $message, $user_claim );
		}

		// Make sure the id_token sub equals the user_claim sub, according to spec.
		$id_token_sub = $this->get_sub_as_string( $id_token_claim );
		if ( '' === $id_token_sub || $id_token_sub !== $this->get_sub_as_string( $user_claim ) ) {
			return new WP_Error( 'incorrect-user-claim', __( 'Incorrect user claim.', 'daggerhart-openid-connect-generic' ), func_get_args() );
		}

		// Allow for other plugins to alter the login success.
		$login_user = apply_filters( 'openid-connect-generic-user-login-test', true, $user_claim );

		if ( ! $login_user ) {
			return new WP_Error( 'unauthorized', __( 'Unauthorized access.', 'daggerhart-openid-connect-generic' ), $login_user );
		}

		return true;
	}

	/**
	 * Get a claim set's sub as a string.
	 *
	 * Some IDPs send a numeric sub as an integer in one response and a string
	 * in another. Any other type counts as missing.
	 *
	 * @param mixed $claim The claim set.
	 *
	 * @return string The sub, or an empty string if it is missing or not a string or integer.
	 */
	private function get_sub_as_string( $claim ) {
		if ( ! is_array( $claim ) || ! isset( $claim['sub'] ) ) {
			return '';
		}

		if ( is_int( $claim['sub'] ) ) {
			return (string) $claim['sub'];
		}

		return is_string( $claim['sub'] ) ? $claim['sub'] : '';
	}

	/**
	 * Retrieve the subject identity from the id_token.
	 *
	 * @param array $id_token_claim The ID token claim.
	 *
	 * @return mixed
	 */
	public function get_subject_identity( $id_token_claim ) {
		return $id_token_claim['sub'];
	}
}
