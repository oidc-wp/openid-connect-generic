<?php
/**
 * Plugin OIDC/oAuth client warpper class.
 *
 * @package   OpenID_Connect_Generic
 * @category  Authentication
 * @author    Jonathan Daggerhart <jonathan@daggerhart.com>
 * @copyright 2015-2020 daggerhart
 * @license   http://www.gnu.org/licenses/gpl-2.0.txt GPL-2.0+
 */

defined( 'ABSPATH' ) || exit;

/**
 * OpenID_Connect_Generic_Client_Wrapper class.
 *
 * Plugin OIDC/oAuth client wrapper class.
 *
 * @package  OpenID_Connect_Generic
 * @category Authentication
 *
 * @phpstan-consistent-constructor
 */
class OpenID_Connect_Generic_Client_Wrapper {

	/**
	 * The user redirect cookie key.
	 *
	 * @deprecated Redirection should be done via state transient and not cookies.
	 *
	 * @var string
	 */
	const COOKIE_REDIRECT_KEY = 'openid-connect-generic-redirect';

	/**
	 * The login page's error code for a session the identity provider has ended.
	 *
	 * @var string
	 */
	const SESSION_EXPIRED_ERROR_CODE = 'session-expired';

	/**
	 * Login page query argument that starts a login for a stored state.
	 *
	 * @var string
	 */
	const LOGIN_START_QUERY_VAR = 'openid-connect-generic-start';

	/**
	 * The token refresh info cookie key.
	 *
	 * @var string
	 */
	const COOKIE_TOKEN_REFRESH_KEY = 'openid-connect-generic-refresh';

	/**
	 * The ID of the user who logged out in this request, for the WooCommerce logout redirect.
	 *
	 * @var int
	 */
	private $logged_out_user_id = 0;

	/**
	 * The session key for the identity provider's session ID (sid), used by back-channel logout.
	 *
	 * @var string
	 */
	const SESSION_ID_KEY = 'openid-connect-generic-sid';

	/**
	 * The client object instance.
	 *
	 * @var OpenID_Connect_Generic_Client
	 */
	protected $client;

	/**
	 * The settings object instance.
	 *
	 * @var OpenID_Connect_Generic_Option_Settings
	 */
	protected $settings;

	/**
	 * The logger object instance.
	 *
	 * @var OpenID_Connect_Generic_Option_Logger
	 */
	protected $logger;

	/**
	 * The return error onject.
	 *
	 * @example WP_Error if there was a problem, or false if no error
	 *
	 * @var bool|WP_Error
	 */
	private $error = false;

	/**
	 * Inject necessary objects and services into the client.
	 *
	 * @param OpenID_Connect_Generic_Client          $client   A plugin client object instance.
	 * @param OpenID_Connect_Generic_Option_Settings $settings A plugin settings object instance.
	 * @param OpenID_Connect_Generic_Option_Logger   $logger   A plugin logger object instance.
	 */
	public function __construct( OpenID_Connect_Generic_Client $client, OpenID_Connect_Generic_Option_Settings $settings, OpenID_Connect_Generic_Option_Logger $logger ) {
		$this->client = $client;
		$this->settings = $settings;
		$this->logger = $logger;
	}

	/**
	 * Hook the client into WordPress.
	 *
	 * @param \OpenID_Connect_Generic_Client          $client   The plugin client instance.
	 * @param \OpenID_Connect_Generic_Option_Settings $settings The plugin settings instance.
	 * @param \OpenID_Connect_Generic_Option_Logger   $logger   The plugin logger instance.
	 *
	 * @return \OpenID_Connect_Generic_Client_Wrapper
	 */
	public static function register( OpenID_Connect_Generic_Client $client, OpenID_Connect_Generic_Option_Settings $settings, OpenID_Connect_Generic_Option_Logger $logger ) {
		$client_wrapper  = new static( $client, $settings, $logger );

		// Integrated logout.
		if ( $settings->endpoint_end_session ) {
			add_filter( 'allowed_redirect_hosts', array( $client_wrapper, 'update_allowed_redirect_hosts' ), 99, 1 );
			add_filter( 'logout_redirect', array( $client_wrapper, 'get_end_session_logout_redirect_url' ), 99, 3 );

			// WooCommerce logs out with wp_logout() and its own redirect, which skips logout_redirect.
			add_action( 'wp_logout', array( $client_wrapper, 'remember_logged_out_user' ) );
			add_filter( 'woocommerce_logout_default_redirect_url', array( $client_wrapper, 'get_woocommerce_end_session_logout_redirect_url' ), 99 );
		}

		// Alter the requests according to settings.
		add_filter( 'openid-connect-generic-alter-request', array( $client_wrapper, 'alter_request' ), 10, 2 );

		// Ensure tokens are refreshed before they expire.
		// Priority 11 runs after the default priority-10 init callbacks, ensuring
		// session and auth state are fully initialised before checking token freshness.
		if ( $settings->token_refresh_enable ) {
			add_action( 'init', array( $client_wrapper, 'ensure_tokens_still_fresh' ), 11 );
		}

		if ( is_admin() ) {
			/*
			 * Use the ajax url to handle processing authorization without any html output
			 * this callback will occur when then IDP returns with an authenticated value
			 */
			add_action( 'wp_ajax_openid-connect-authorize', array( $client_wrapper, 'authentication_request_callback' ) );
			add_action( 'wp_ajax_nopriv_openid-connect-authorize', array( $client_wrapper, 'authentication_request_callback' ) );

			// Back-channel logout requests sent server to server by the identity provider.
			if ( $settings->backchannel_logout ) {
				add_action( 'wp_ajax_openid-connect-backchannel-logout', array( $client_wrapper, 'backchannel_logout_request_callback' ) );
				add_action( 'wp_ajax_nopriv_openid-connect-backchannel-logout', array( $client_wrapper, 'backchannel_logout_request_callback' ) );
			}
		}

		add_action( 'login_init', array( $client_wrapper, 'handle_login_init' ), 1 );

		if ( $settings->alternate_redirect_uri ) {
			// Provide an alternate route for authentication_request_callback.
			add_rewrite_rule( '^openid-connect-authorize/?', 'index.php?openid-connect-authorize=1', 'top' );
			add_rewrite_tag( '%openid-connect-authorize%', '1' );
			add_action( 'parse_request', array( $client_wrapper, 'alternate_redirect_uri_parse_request' ) );
		}

		return $client_wrapper;
	}

	/**
	 * Implements WordPress parse_request action.
	 *
	 * @param WP_Query $query The WordPress query object.
	 *
	 * @return void
	 */
	public function alternate_redirect_uri_parse_request( $query ) {
		if ( isset( $query->query_vars['openid-connect-authorize'] ) &&
			 '1' === $query->query_vars['openid-connect-authorize'] ) {
			$this->authentication_request_callback();
			exit;
		}
	}

	/**
	 * Get the client login redirect.
	 *
	 * @return string
	 */
	public function get_redirect_to() {
		/*
		 * @var WP $wp
		 */
		global $wp;

		if ( isset( $GLOBALS['pagenow'] ) && 'wp-login.php' == $GLOBALS['pagenow'] && isset( $_GET['action'] ) && 'logout' === $_GET['action'] ) {
			return '';
		}

		// Default redirect to the homepage.
		$redirect_url = home_url();

		// If using the login form, default redirect to the admin dashboard.
		if ( isset( $GLOBALS['pagenow'] ) && 'wp-login.php' == $GLOBALS['pagenow'] ) {
			$redirect_url = admin_url();
		}

		// Honor Core WordPress & other plugin redirects.
		if ( isset( $_REQUEST['redirect_to'] ) && is_string( $_REQUEST['redirect_to'] ) ) {
			$redirect_url = esc_url_raw( wp_unslash( $_REQUEST['redirect_to'] ) );
		}

		// Capture the current URL if set to redirect back to origin page.
		if ( $this->settings->redirect_user_back ) {
			if ( ! empty( $wp->query_string ) ) {
				$redirect_url = home_url( '?' . $wp->query_string );
			}
			if ( ! empty( $wp->request ) ) {
				$redirect_url = home_url( add_query_arg( array() ) );
				// @phpstan-ignore-next-line
				if ( $wp->did_permalink ) {
					$redirect_url = home_url( add_query_arg( $_GET, trailingslashit( $wp->request ) ) );
				}
			}
		}

		// This hook is being deprecated with the move away from cookies.
		$redirect_url = apply_filters_deprecated(
			'openid-connect-generic-cookie-redirect-url',
			array( $redirect_url ),
			'3.8.2',
			'openid-connect-generic-client-redirect-to'
		);

		// This is the new hook to use with the transients version of redirection.
		return apply_filters( 'openid-connect-generic-client-redirect-to', $redirect_url );
	}

	/**
	 * Create a single use authentication url
	 *
	 * @param array<string> $atts An optional array of override/feature attributes.
	 *
	 * @return string
	 */
	public function get_authentication_url( $atts = array() ) {
		return $this->build_authentication_url( $this->get_login_atts( $atts ) );
	}

	/**
	 * Keep the attributes typed into a login shortcode to ones that can complete a login.
	 *
	 * The client ID and redirect URI are dropped, since the token request always uses the
	 * settings. A login endpoint is kept only as a plain URL on the configured IDP, without the
	 * plugin's own query arguments. Values set by the shortcode attribute filters are not
	 * affected, because those run afterwards.
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes ('' when there are none).
	 *
	 * @return array<string, mixed>
	 */
	public function sanitize_shortcode_atts( $atts ) {
		$atts = is_array( $atts ) ? $atts : array();
		unset( $atts['client_id'], $atts['redirect_uri'] );

		if ( ! isset( $atts['endpoint_login'] ) || $atts['endpoint_login'] === $this->settings->endpoint_login ) {
			return $atts;
		}

		if ( is_string( $atts['endpoint_login'] ) && $this->is_configured_idp_url( $atts['endpoint_login'] ) ) {
			$atts['endpoint_login'] = $this->remove_protected_query_args( $atts['endpoint_login'] );
		} else {
			$this->logger->log( 'The endpoint_login attribute can\'t be used: it must be a plain URL on the Login Endpoint URL\'s scheme, host and port. The Login Endpoint URL is used.', 'shortcode-endpoint-ignored' );
			unset( $atts['endpoint_login'] );
		}

		return $atts;
	}

	/**
	 * The login URL attributes, with the settings for those not given.
	 *
	 * @param array<string>|string $atts Shortcode attributes ('' when there are none).
	 *
	 * @return array<string, mixed>
	 */
	private function get_login_atts( $atts ) {
		return shortcode_atts(
			array(
				'endpoint_login' => $this->settings->endpoint_login,
				'scope' => $this->settings->scope,
				'client_id' => $this->settings->client_id,
				'redirect_uri' => $this->client->get_redirect_uri(),
				'redirect_to' => $this->get_redirect_to(),
				'acr_values' => $this->settings->acr_values,
			),
			$atts,
			'openid_connect_generic_auth_url'
		);
	}

	/**
	 * Whether a URL is on the configured IDP: the Login Endpoint URL's scheme, host and port.
	 *
	 * @param string $url The URL.
	 *
	 * @return bool
	 */
	private function is_configured_idp_url( $url ) {
		// A URL that escaping would change can be read differently by browsers, such as a backslash before an "@".
		if ( ! is_string( $url ) || esc_url_raw( $url ) !== $url ) {
			return false;
		}

		$url = wp_parse_url( $url );
		$configured = wp_parse_url( (string) $this->settings->endpoint_login );
		if ( ! is_array( $url ) || ! is_array( $configured ) || empty( $url['host'] ) || empty( $configured['host'] ) || isset( $url['user'] ) || isset( $url['pass'] ) ) {
			return false;
		}

		$scheme = isset( $url['scheme'] ) ? strtolower( $url['scheme'] ) : '';
		$default_port = 'http' === $scheme ? 80 : 443;

		return isset( $configured['scheme'] )
			&& strtolower( $configured['scheme'] ) === $scheme
			&& strtolower( $configured['host'] ) === strtolower( $url['host'] )
			&& ( isset( $configured['port'] ) ? $configured['port'] : $default_port ) === ( isset( $url['port'] ) ? $url['port'] : $default_port );
	}

	/**
	 * Remove the query arguments the plugin sets itself from a login endpoint, and its fragment.
	 *
	 * @param string $url The login endpoint.
	 *
	 * @return string
	 */
	private function remove_protected_query_args( $url ) {
		$url = (string) strtok( $url, '#' );
		$parts = explode( '?', $url, 2 );
		if ( ! isset( $parts[1] ) ) {
			return $parts[0];
		}

		// Read the pairs as written, so names, repeats and order reach the IDP unchanged.
		// Arguments that replace the whole request are removed too.
		$protected = array_map( 'strtolower', array_merge( $this->get_protected_query_args(), array( 'request', 'request_uri', 'response_mode', 'claims', 'registration', 'resource' ) ) );
		$kept = array();
		foreach ( explode( '&', $parts[1] ) as $pair ) {
			// Some servers also split on ";", so every name in the pair is checked.
			$names = array();
			foreach ( explode( ';', $pair ) as $piece ) {
				$names[] = $this->normalize_query_arg_name( explode( '=', $piece, 2 )[0] );
			}
			if ( '' !== $pair && empty( array_intersect( $names, $protected ) ) ) {
				$kept[] = $pair;
			}
		}

		return empty( $kept ) ? $parts[0] : $parts[0] . '?' . implode( '&', $kept );
	}

	/**
	 * A query argument name as a server would read it, to compare with the plugin's own.
	 *
	 * Follows PHP, which many servers resemble: decoded, leading spaces dropped, cut at "[" or a
	 * null byte, and spaces, dots and "+" read as underscores.
	 *
	 * @param string $name The name as written.
	 *
	 * @return string
	 */
	private function normalize_query_arg_name( $name ) {
		$name = ltrim( rawurldecode( str_replace( '+', ' ', $name ) ) );
		$name = strtok( $name, "[\0" );

		return strtolower( strtr( (string) $name, ' .', '__' ) );
	}

	/**
	 * Build the IDP URL for a login, creating its state.
	 *
	 * @param array<string, mixed> $atts The login URL attributes.
	 *
	 * @return string
	 */
	private function build_authentication_url( $atts ) {

		// Validate the redirect to value to prevent a redirection attack.
		if ( ! empty( $atts['redirect_to'] ) ) {
			$atts['redirect_to'] = wp_validate_redirect( $atts['redirect_to'], home_url() );
		}

		$separator = '?';
		if ( stripos( $atts['endpoint_login'], '?' ) !== false ) {
			$separator = '&';
		}

		$state = $this->client->new_state( $atts['redirect_to'] );
		$nonce = $this->client->new_nonce( $state );

		$url_format = '%1$s%2$sresponse_type=code&scope=%3$s&client_id=%4$s&state=%5$s&redirect_uri=%6$s&nonce=%8$s';
		if ( ! empty( $atts['acr_values'] ) ) {
			$url_format .= '&acr_values=%7$s';
		}

		if ( ! empty( $this->settings->enable_pkce ) ) {
			$url_format .= '&code_challenge=%9$s&code_challenge_method=S256';
		}

		$url = sprintf(
			$url_format,
			$atts['endpoint_login'],
			$separator,
			rawurlencode( $atts['scope'] ),
			rawurlencode( $atts['client_id'] ),
			$state,
			rawurlencode( $atts['redirect_uri'] ),
			rawurlencode( $atts['acr_values'] ),
			$nonce,
			! empty( $this->settings->enable_pkce ) ? $this->client->new_code_challenge( $state ) : ''
		);

		$url = apply_filters( 'openid-connect-generic-auth-url', $url );
		$url = esc_url_raw( $url );
		$this->logger->log( $url, 'authentication-url-built' );

		$browser_id = $this->client->ensure_browser_id();
		if ( ! empty( $browser_id ) ) {
			$this->client->bind_state( $state, $browser_id );
			return $url;
		}

		// Too late to set the browser cookie, so start the login through the login page.
		$this->client->set_state_url( $state, $url );
		return add_query_arg( self::LOGIN_START_QUERY_VAR, $state, wp_login_url() );
	}

	/**
	 * Set the browser cookie on the login page, and start logins that could not set it earlier.
	 *
	 * @return void
	 */
	public function handle_login_init() {
		$browser_id = $this->client->ensure_browser_id();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The state is the request token.
		if ( empty( $_GET[ self::LOGIN_START_QUERY_VAR ] ) || ! is_string( $_GET[ self::LOGIN_START_QUERY_VAR ] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The state is the request token.
		$state = sanitize_text_field( wp_unslash( $_GET[ self::LOGIN_START_QUERY_VAR ] ) );
		$url = preg_match( '/^[a-f0-9]{32}$/', $state ) ? $this->client->get_state_url( $state ) : '';
		$bound_elsewhere = $this->client->is_state_bound( $state ) && ! $this->client->is_state_bound_to_browser( $state );

		if ( empty( $url ) || empty( $browser_id ) || $bound_elsewhere ) {
			$this->error_redirect( new WP_Error( 'invalid-state', __( 'Invalid state.', 'daggerhart-openid-connect-generic' ) ) );
		}

		if ( ! $this->client->is_state_bound( $state ) ) {
			$this->client->bind_state( $state, $browser_id );
		}

		wp_redirect( $this->add_passthrough_query_args( $url ) );
		exit;
	}

	/**
	 * Query arguments of the authorization request that only the plugin sets.
	 *
	 * @return string[]
	 */
	private function get_protected_query_args() {
		return array( self::LOGIN_START_QUERY_VAR, 'redirect_to', 'state', 'nonce', 'redirect_uri', 'client_id', 'response_type', 'scope', 'acr_values', 'code_challenge', 'code_challenge_method' );
	}

	/**
	 * Pass extra query arguments from the login start request on to the IDP.
	 *
	 * Arguments the plugin sets itself are never overridden.
	 *
	 * @param string $url The authorization URL.
	 *
	 * @return string
	 */
	private function add_passthrough_query_args( $url ) {
		$protected = $this->get_protected_query_args();
		$existing = array();
		$query = wp_parse_url( $url, PHP_URL_QUERY );
		if ( is_string( $query ) ) {
			parse_str( $query, $existing );
		}

		$extra = array();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Values are only forwarded to the IDP.
		foreach ( $_GET as $key => $value ) {
			if ( ! is_string( $key ) || ! is_string( $value ) || in_array( $key, $protected, true ) || array_key_exists( $key, $existing ) ) {
				continue;
			}
			$extra[ rawurlencode( $key ) ] = rawurlencode( wp_unslash( $value ) );
		}

		return empty( $extra ) ? $url : add_query_arg( $extra, $url );
	}

	/**
	 * Handle retrieval and validation of refresh_token.
	 *
	 * @return void
	 */
	public function ensure_tokens_still_fresh() {
		if ( ! is_user_logged_in() ) {
			return;
		}

		$user_id = wp_get_current_user()->ID;
		$last_token_response = get_user_option( 'openid-connect-generic-last-token-response', $user_id );

		if ( false === $last_token_response ) {
			$last_token_response = get_user_meta(
				$user_id,
				'openid-connect-generic-last-token-response',
				true
			);
		}

		if ( ! empty( $last_token_response['expires_in'] ) && ! empty( $last_token_response['time'] ) ) {
			/*
			 * @var int $expiration_time
			 */
			$expiration_time = intval( $last_token_response['time'] ) + intval( $last_token_response['expires_in'] );
			if ( time() < $expiration_time ) {
				// Access token is not expired so don't attempt to refresh.
				return;
			}
		}

		$manager = WP_Session_Tokens::get_instance( $user_id );
		$token = wp_get_session_token();
		$session = $manager->get( $token );

		if ( ! isset( $session[ self::COOKIE_TOKEN_REFRESH_KEY ] ) ) {
			// Not an OpenID-based session.
			return;
		}

		$refresh_token_info = $session[ self::COOKIE_TOKEN_REFRESH_KEY ];

		$refresh_token = $refresh_token_info['refresh_token'] ?? null;
		if ( empty( $refresh_token ) ) {
			// No valid refresh token.
			return;
		}

		$token_result = $this->client->request_new_tokens( $refresh_token );

		if ( is_wp_error( $token_result ) ) {
			wp_logout();
			$this->error_redirect( $token_result );
		}

		$token_response = $this->client->get_token_response( $token_result );
		if ( is_wp_error( $token_response ) ) {
			wp_logout();

			// The identity provider's answer when a refresh token expired or its session ended, which isn't the user's mistake.
			if ( 'invalid_grant' === $token_response->get_error_code() ) {
				$this->logger->log( $token_response );
				$token_response = new WP_Error( self::SESSION_EXPIRED_ERROR_CODE, __( 'Your session has expired. Please log in again.', 'daggerhart-openid-connect-generic' ) );
			}

			$this->error_redirect( $token_response );
		}

		// Capture the time so that access token expiration can be calculated later.
		$token_response['time'] = time();

		// A refresh response may leave out the ID token (OpenID Connect Core 1.0 section 12.2).
		// Keep the current one, which logging out sends to the identity provider as id_token_hint.
		if ( empty( $token_response['id_token'] ) && is_array( $last_token_response ) && ! empty( $last_token_response['id_token'] ) ) {
			$token_response['id_token'] = $last_token_response['id_token'];
		}

		update_user_option( $user_id, 'openid-connect-generic-last-token-response', $token_response );
		$this->save_refresh_token( $manager, $token, $token_response );
	}

	/**
	 * Handle errors by redirecting the user to the login form along with an
	 * error code
	 *
	 * @param WP_Error $error A WordPress error object.
	 *
	 * @return void
	 */
	public function error_redirect( $error ) {
		// The identity provider's own error is already in the log for an expired session.
		if ( self::SESSION_EXPIRED_ERROR_CODE !== $error->get_error_code() ) {
			$this->logger->log( $error );
		}

		// Redirect user back to login page.
		wp_redirect(
			add_query_arg(
				array(
					'login-error' => urlencode( $error->get_error_code() ),
					'message' => urlencode( $error->get_error_message() ),
				),
				wp_login_url()
			)
		);
		exit;
	}

	/**
	 * Get the current error state.
	 *
	 * @return bool|WP_Error
	 */
	public function get_error() {
		return $this->error;
	}

	/**
	 * Add the end_session endpoint to WordPress core's whitelist of redirect hosts.
	 *
	 * @param array<string> $allowed The allowed redirect host names.
	 *
	 * @return array<string>|bool
	 */
	public function update_allowed_redirect_hosts( $allowed ) {
		$host = wp_parse_url( $this->settings->endpoint_end_session, PHP_URL_HOST );
		if ( ! $host ) {
			return false;
		}

		$allowed[] = $host;
		return $allowed;
	}

	/**
	 * Remember the user who logged out, so the WooCommerce logout redirect can end their session.
	 *
	 * @param int $user_id The ID of the user who logged out.
	 *
	 * @return void
	 */
	public function remember_logged_out_user( $user_id ) {
		$this->logged_out_user_id = (int) $user_id;
	}

	/**
	 * Implements filter woocommerce_logout_default_redirect_url.
	 *
	 * After a WooCommerce logout, sends the user to the identity provider's end session
	 * endpoint, like a WordPress logout. WooCommerce also uses this filter to build its
	 * logout links, so the URL is only changed once a user has logged out.
	 *
	 * @param string $redirect_url The URL WooCommerce redirects to after logging out.
	 *
	 * @return string
	 */
	public function get_woocommerce_end_session_logout_redirect_url( $redirect_url ) {
		$user = get_userdata( $this->logged_out_user_id );
		if ( ! $user ) {
			return $redirect_url;
		}

		return $this->get_end_session_logout_redirect_url( $redirect_url, $redirect_url, $user );
	}

	/**
	 * Handle the logout redirect for end_session endpoint.
	 *
	 * @param string  $redirect_url          The requested redirect URL.
	 * @param string  $requested_redirect_to The user login source URL, or configured user redirect URL.
	 * @param WP_User $user                  The logged in user object.
	 *
	 * @return string
	 */
	public function get_end_session_logout_redirect_url( $redirect_url, $requested_redirect_to, $user ) {
		$url = $this->settings->endpoint_end_session;
		$query = wp_parse_url( $url, PHP_URL_QUERY );
		$url .= $query ? '&' : '?';

		// Prevent redirect back to the IDP when logging out in auto mode.
		if ( 'auto' === $this->settings->login_type && strpos( $redirect_url, 'wp-login.php?loggedout=true' ) ) {
			// By default redirect back to the site home.
			$redirect_url = home_url();
		}

		$token_response = get_user_option( 'openid-connect-generic-last-token-response', $user->ID );
		if ( ! $token_response ) {
			// Happens if non-openid login was used.
			return $redirect_url;
		} else if ( ! wp_parse_url( $redirect_url, PHP_URL_HOST ) ) {
			// Convert to absolute url if needed, site_url() to be friendly with non-standard (Bedrock) layout.
			$redirect_url = site_url( $redirect_url );
		}

		$claim = get_user_option( 'openid-connect-generic-last-id-token-claim', $user->ID );

		if ( isset( $claim['iss'] ) && 'https://accounts.google.com' == $claim['iss'] ) {
			/*
			 * Google revoke endpoint
			 * 1. expects the *access_token* to be passed as "token"
			 * 2. does not support redirection (post_logout_redirect_uri)
			 * So just redirect to regular WP logout URL.
			 * (we would *not* disconnect the user from any Google service even
			 * if he was initially disconnected to them)
			 */
			return $redirect_url;
		} else {
			return $url . sprintf( 'id_token_hint=%s&post_logout_redirect_uri=%s', $token_response['id_token'], urlencode( $redirect_url ) );
		}
	}

	/**
	 * Modify outgoing requests according to settings.
	 *
	 * @param array<mixed> $request   The outgoing request array.
	 * @param string       $operation The request operation name.
	 *
	 * @return mixed
	 */
	public function alter_request( $request, $operation ) {
		if ( ! empty( $this->settings->http_request_timeout ) ) {
			$request['timeout'] = intval( $this->settings->http_request_timeout );
		}

		// Only allow SSL bypass in local development environments.
		if ( $this->settings->no_sslverify && self::is_ssl_verify_bypass_allowed( wp_get_environment_type(), defined( 'WP_DEBUG' ) && WP_DEBUG === true ) ) {

			$request['sslverify'] = false;

			// Log warning every time this is used.
			$this->logger->log(
				'SSL verification disabled - ONLY for development. NEVER use in production!',
				'ssl-bypass-warning'
			);
		}

		return $request;
	}

	/**
	 * Whether the Disable SSL Verify setting may take effect.
	 *
	 * Only in local development: WP_DEBUG on and the environment type "local".
	 * wp_get_environment_type() treats a missing or unknown type as production.
	 *
	 * @param string $environment_type The environment type, from wp_get_environment_type().
	 * @param bool   $debug            Whether WP_DEBUG is on.
	 *
	 * @return bool
	 */
	private static function is_ssl_verify_bypass_allowed( $environment_type, $debug ) {
		return $debug && 'local' === $environment_type;
	}

	/**
	 * Control the authentication and subsequent authorization of the user when
	 * returning from the IDP.
	 *
	 * @return void
	 */
	public function authentication_request_callback() {
		$client = $this->client;

		// Start the authentication flow.
		$authentication_request = $client->validate_authentication_request( $_GET );

		if ( is_wp_error( $authentication_request ) ) {
			// Check if this is a retryable IDP error (e.g. Safari ITP causing
			// Keycloak session cookies to be blocked on cross-site navigation).
			$retryable_idp_errors = array(
				'temporarily_unavailable',
				'authentication_expired',
				'login_required',
			);

			$error_code = $authentication_request->get_error_code();
			$is_retryable = in_array( $error_code, $retryable_idp_errors, true );
			$already_retried = isset( $_GET['openid-connect-generic-retry'] );

			if ( $is_retryable && ! $already_retried ) {
				// Log the original error before retrying.
				$this->logger->log( $authentication_request, 'authentication-retry' );
				$this->logger->log( "Retrying authentication due to IDP error: {$error_code}", 'authentication-retry' );

				// Build a fresh authentication URL and append a retry flag
				// to prevent infinite redirect loops (max 1 retry).
				$auth_url = $this->get_authentication_url();
				$auth_url = add_query_arg( 'openid-connect-generic-retry', '1', $auth_url );

				wp_redirect( $auth_url );
				exit;
			}

			$this->error_redirect( $authentication_request );
		}

		// Retrieve the authentication code from the authentication request.
		$code = $client->get_authentication_code( $authentication_request );

		if ( is_wp_error( $code ) ) {
			$this->error_redirect( $code );
		}

		// Retrieve the authentication state from the authentication request.
		$state = $client->get_authentication_state( $authentication_request );

		if ( is_wp_error( $state ) ) {
			$this->error_redirect( $state );
		}

		// Attempting to exchange an authorization code for an authentication token.
		$token_result = $client->request_authentication_token( $code, $client->get_code_verifier( $state ) );

		if ( is_wp_error( $token_result ) ) {
			$this->error_redirect( $token_result );
		}

		// Get the decoded response from the authentication request result.
		$token_response = $client->get_token_response( $token_result );

		// Allow for other plugins to alter data before validation.
		$token_response = apply_filters( 'openid-connect-modify-token-response-before-validation', $token_response );

		if ( is_wp_error( $token_response ) ) {
			$this->error_redirect( $token_response );
		}

		// Ensure the that response contains required information.
		$valid = $client->validate_token_response( $token_response );

		if ( is_wp_error( $valid ) ) {
			$this->error_redirect( $valid );
		}

		/**
		 * The id_token is used to identify the authenticated user, e.g. for SSO.
		 * The access_token must be used to prove access rights to protected
		 * resources e.g. for the userinfo endpoint
		 */
		$id_token_claim = $client->get_id_token_claim( $token_response );

		// Allow for other plugins to alter data before validation.
		$id_token_claim = apply_filters( 'openid-connect-modify-id-token-claim-before-validation', $id_token_claim );

		if ( is_wp_error( $id_token_claim ) ) {
			$this->error_redirect( $id_token_claim );
		}

		// Validate our id_token has required values.
		$valid = $client->validate_id_token_claim( $id_token_claim );

		if ( is_wp_error( $valid ) ) {
			$this->error_redirect( $valid );
		}

		// Validate the id_token belongs to the login this browser started.
		$valid = $client->validate_id_token_nonce( $id_token_claim, $state );

		if ( is_wp_error( $valid ) ) {
			$this->error_redirect( $valid );
		}

		// If userinfo endpoint is set, exchange the token_response for a user_claim.
		if ( ! empty( $this->settings->endpoint_userinfo ) && isset( $token_response['access_token'] ) ) {
			$user_claim = $client->get_user_claim( $token_response );
		} else {
			$user_claim = $id_token_claim;
		}

		if ( is_wp_error( $user_claim ) ) {
			$this->error_redirect( $user_claim );
		}

		// Validate our user_claim has required values.
		$valid = $client->validate_user_claim( $user_claim, $id_token_claim );

		if ( is_wp_error( $valid ) ) {
			$this->error_redirect( $valid );
		}

		/**
		 * End authorization
		 * -
		 * Request is authenticated and authorized - start user handling
		 */
		$subject_identity = $client->get_subject_identity( $id_token_claim );
		$user = $this->get_user_by_identity( $subject_identity );

		// A pre-existing IDP mapped user wasn't found.
		if ( ! $user ) {
			// If linking existing users or creating new ones call the `create_new_user` method which handles both cases.
			if ( $this->settings->link_existing_users || $this->settings->create_if_does_not_exist ) {
				$user = $this->create_new_user( $subject_identity, $user_claim );
				if ( is_wp_error( $user ) ) {
					$this->error_redirect( $user );
				}
			} else {
				$this->error_redirect( new WP_Error( 'identity-not-map-existing-user', __( 'User identity is not linked to an existing WordPress user.', 'daggerhart-openid-connect-generic' ), $user_claim ) );
			}
		}

		// Validate the found / created user.
		$valid = $this->validate_user( $user );

		if ( is_wp_error( $valid ) ) {
			$this->error_redirect( $valid );
		}

		// Login the found / created user.
		$start_time = microtime( true );
		$this->login_user( $user, $token_response, $id_token_claim, $user_claim, $subject_identity );
		$end_time = microtime( true );
		// Log our success.
		$this->logger->log( "Successful login for: {$user->user_login} ({$user->ID})", 'login-success', $end_time - $start_time );

		// Allow plugins / themes to take action once a user is logged in.
		do_action( 'openid-connect-generic-user-logged-in', $user );

		// Default redirect to the homepage.
		$redirect_url = home_url();
		// Redirect user according to redirect set in state.
		$state_object = get_transient( 'openid-connect-generic-state--' . $state );
		// Get the redirect URL stored with the corresponding authentication request state.
		if ( ! empty( $state_object ) && ! empty( $state_object[ $state ] ) && ! empty( $state_object[ $state ]['redirect_to'] ) ) {
			$redirect_url = $state_object[ $state ]['redirect_to'];
		}

		// Provide backwards compatibility for customization using the deprecated cookie method.
		if ( ! empty( $_COOKIE[ self::COOKIE_REDIRECT_KEY ] ) ) {
			$redirect_url = wp_validate_redirect(
				esc_url_raw( wp_unslash( $_COOKIE[ self::COOKIE_REDIRECT_KEY ] ) ),
				home_url()
			);
		}

		// Only do redirect-user-back action hook when the plugin is configured for it.
		if ( $this->settings->redirect_user_back ) {
			do_action( 'openid-connect-generic-redirect-user-back', $redirect_url, $user );
		}

		$client->delete_state( $state );

		wp_redirect( $redirect_url );

		exit;
	}

	/**
	 * Validate the potential WP_User.
	 *
	 * @param WP_User|WP_Error|false $user The user object.
	 *
	 * @return true|WP_Error
	 */
	public function validate_user( $user ) {
		// Ensure the found user is a real WP_User.
		if ( ! is_a( $user, 'WP_User' ) || ! $user->exists() ) {
			return new WP_Error( 'invalid-user', __( 'Invalid user.', 'daggerhart-openid-connect-generic' ), $user );
		}

		return true;
	}

	/**
	 * Refresh user claim.
	 *
	 * @param WP_User $user             The user object.
	 * @param array   $token_response   The token response.
	 *
	 * @return WP_Error|array
	 */
	public function refresh_user_claim( $user, $token_response ) {
		$client = $this->client;

		/**
		 * The id_token is used to identify the authenticated user, e.g. for SSO.
		 * The access_token must be used to prove access rights to protected
		 * resources e.g. for the userinfo endpoint
		 */
		$id_token_claim = $client->get_id_token_claim( $token_response );

		// Allow for other plugins to alter data before validation.
		$id_token_claim = apply_filters( 'openid-connect-modify-id-token-claim-before-validation', $id_token_claim );

		if ( is_wp_error( $id_token_claim ) ) {
			return $id_token_claim;
		}

		// Validate our id_token has required values.
		$valid = $client->validate_id_token_claim( $id_token_claim );

		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		// If userinfo endpoint is set, exchange the token_response for a user_claim.
		if ( ! empty( $this->settings->endpoint_userinfo ) && isset( $token_response['access_token'] ) ) {
			$user_claim = $client->get_user_claim( $token_response );
		} else {
			$user_claim = $id_token_claim;
		}

		if ( is_wp_error( $user_claim ) ) {
			return $user_claim;
		}

		// Validate our user_claim has required values.
		$valid = $client->validate_user_claim( $user_claim, $id_token_claim );

		if ( is_wp_error( $valid ) ) {
			$this->error_redirect( $valid );
			return $valid;
		}

		// Store the tokens for future reference.
		update_user_option( $user->ID, 'openid-connect-generic-last-token-response', $token_response );
		update_user_option( $user->ID, 'openid-connect-generic-last-id-token-claim', $id_token_claim );
		update_user_option( $user->ID, 'openid-connect-generic-last-user-claim', $user_claim );

		return $user_claim;
	}

	/**
	 * Record user meta data, and provide an authorization cookie.
	 *
	 * @param WP_User $user             The user object.
	 * @param array   $token_response   The token response.
	 * @param array   $id_token_claim   The ID token claim.
	 * @param array   $user_claim       The authenticated user claim.
	 * @param string  $subject_identity The subject identity from the IDP.
	 *
	 * @return void
	 */
	public function login_user( $user, $token_response, $id_token_claim, $user_claim, $subject_identity ): void {
		// Capture the time so that access token expiration can be calculated later.
		$token_response['time'] = time();

		// Store the tokens for future reference.
		update_user_option( $user->ID, 'openid-connect-generic-last-token-response', $token_response );
		update_user_option( $user->ID, 'openid-connect-generic-last-id-token-claim', $id_token_claim );
		update_user_option( $user->ID, 'openid-connect-generic-last-user-claim', $user_claim );
		// Allow plugins / themes to take action using current claims on existing user (e.g. update role).
		do_action( 'openid-connect-generic-update-user-using-current-claim', $user, $user_claim );

		// Determine the amount of days before the cookie expires.
		$remember_me = apply_filters( 'openid-connect-generic-remember-me', false, $user, $token_response, $id_token_claim, $user_claim, $subject_identity );
		$wp_expiration_days = $remember_me ? 14 : 2;

		// Create the WP session, so we know its token.
		$expiration = time() + apply_filters( 'auth_cookie_expiration', $wp_expiration_days * DAY_IN_SECONDS, $user->ID, $remember_me );
		$manager = WP_Session_Tokens::get_instance( $user->ID );
		$token = $manager->create( $expiration );

		// Save the refresh token in the session.
		$this->save_refresh_token( $manager, $token, $token_response );

		// Save the identity provider's session ID, so back-channel logout can end this session.
		if ( ! empty( $id_token_claim['sid'] ) ) {
			$session = $manager->get( $token );
			$session[ self::SESSION_ID_KEY ] = $id_token_claim['sid'];
			$manager->update( $token, $session );
		}

		// you did great, have a cookie!
		wp_set_auth_cookie( $user->ID, $remember_me, '', $token );
		do_action( 'wp_login', $user->user_login, $user );
	}

	/**
	 * Save refresh token to WP session tokens
	 *
	 * @param WP_Session_Tokens   $manager        A user session tokens manager.
	 * @param string              $token          The current users session token.
	 * @param array|WP_Error|null $token_response The authentication token response.
	 */
	public function save_refresh_token( $manager, $token, $token_response ): void {
		if ( ! $this->settings->token_refresh_enable ) {
			return;
		}

		// A refresh response may leave out the refresh token, in which case the
		// current one stays valid (RFC 6749 section 6). Keep it.
		if ( empty( $token_response['refresh_token'] ) ) {
			return;
		}

		$session = $manager->get( $token );

		$session[ self::COOKIE_TOKEN_REFRESH_KEY ] = array(
			'refresh_token' => $token_response['refresh_token'] ?? false,
		);

		$manager->update( $token, $session );
		return;
	}

	/**
	 * Handle a back-channel logout request from the identity provider.
	 *
	 * Replies 200 when the logout token is valid and 400 when it isn't.
	 *
	 * @see https://openid.net/specs/openid-connect-backchannel-1_0.html#BCRequest
	 *
	 * @return void
	 */
	public function backchannel_logout_request_callback() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The logout token is a signed JWT, verified before use.
		$logout_token = isset( $_POST['logout_token'] ) && is_string( $_POST['logout_token'] ) ? sanitize_text_field( wp_unslash( $_POST['logout_token'] ) ) : '';

		list( $status, $body ) = $this->get_backchannel_logout_response( $logout_token );

		nocache_headers();
		wp_send_json( $body, $status );
	}

	/**
	 * Process a back-channel logout token and build the response.
	 *
	 * Anyone can call the endpoint, so an invalid token gets a generic error;
	 * the reason is only logged.
	 *
	 * @param string $logout_token The JWT logout token.
	 *
	 * @return array The HTTP status code and the JSON body.
	 */
	public function get_backchannel_logout_response( $logout_token ) {
		$result = $this->backchannel_logout( $logout_token );

		if ( is_wp_error( $result ) ) {
			$this->logger->log( $result, 'backchannel-logout-failed' );
			return array(
				400,
				array(
					'error'             => 'invalid_request',
					'error_description' => __( 'The logout token is invalid.', 'daggerhart-openid-connect-generic' ),
				),
			);
		}

		return array( 200, array() );
	}

	/**
	 * End the WordPress sessions named by a back-channel logout token.
	 *
	 * With a sid, only the matching sessions are ended, and a sid that matches no
	 * session ends nothing: that session has already ended. With only a sub, all
	 * of that user's sessions are ended.
	 *
	 * @param string $logout_token The JWT logout token.
	 *
	 * @return true|WP_Error True when the token is valid, WP_Error otherwise.
	 */
	public function backchannel_logout( $logout_token ) {
		$claims = $this->client->validate_logout_token( $logout_token );
		if ( is_wp_error( $claims ) ) {
			return $claims;
		}

		// Reject a logout token that has already been used.
		$replay_key = 'openid-connect-generic-logout-' . md5( $claims['jti'] );
		if ( get_transient( $replay_key ) ) {
			return new WP_Error( 'logout-token-replayed', __( 'Logout token has already been used.', 'daggerhart-openid-connect-generic' ) );
		}
		// Remember it for as long as it could still be accepted, which includes the allowed clock skew.
		set_transient( $replay_key, 1, max( MINUTE_IN_SECONDS, intval( $claims['exp'] ?? 0 ) - time() + OpenID_Connect_Generic_JWT_Validator::ALLOWED_CLOCK_SKEW ) );

		$sid  = $claims['sid'] ?? '';
		$user = ! empty( $claims['sub'] ) ? $this->get_user_by_identity( (string) $claims['sub'] ) : $this->get_user_by_session_id( $sid );

		// A user who isn't on this site has nothing to log out of.
		if ( ! $user ) {
			return true;
		}

		$manager = WP_Session_Tokens::get_instance( $user->ID );
		if ( ! $sid ) {
			$manager->destroy_all();
		} elseif ( $manager instanceof WP_User_Meta_Session_Tokens ) {
			if ( ! $this->destroy_session_by_id( $user->ID, $sid ) ) {
				return true;
			}
		} else {
			// Sessions kept outside user meta can't be searched by sid, so end them all.
			$manager->destroy_all();
		}

		$this->logger->log( "Back-channel logout for: {$user->user_login} (ID: {$user->ID})", 'backchannel-logout-success' );

		/**
		 * Fires after a back-channel logout has ended a user's sessions.
		 *
		 * @param WP_User $user   The user who was logged out.
		 * @param array   $claims The logout token claims.
		 */
		do_action( 'openid-connect-generic-backchannel-logout', $user, $claims );

		return true;
	}

	/**
	 * Find the user with a session started by the given identity provider session ID.
	 *
	 * The text search can also match other session data, such as a user agent
	 * containing the sid, so each candidate is checked for an exact match.
	 *
	 * @param string $sid The identity provider's session ID.
	 *
	 * @return false|WP_User
	 */
	private function get_user_by_session_id( $sid ) {
		if ( empty( $sid ) ) {
			return false;
		}

		$user_ids = get_users(
			array(
				'fields'     => 'ID',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Only runs for logout tokens without a sub.
				'meta_query' => array(
					array(
						'key'     => 'session_tokens',
						'value'   => '"' . $sid . '"',
						'compare' => 'LIKE',
					),
				),
			)
		);

		foreach ( $user_ids as $user_id ) {
			if ( $this->user_has_session_id( (int) $user_id, $sid ) ) {
				return get_user_by( 'id', (int) $user_id );
			}
		}

		return false;
	}

	/**
	 * Check whether one of the user's sessions was started by the given identity provider session ID.
	 *
	 * @param int    $user_id The user ID.
	 * @param string $sid     The identity provider's session ID.
	 *
	 * @return bool
	 */
	private function user_has_session_id( $user_id, $sid ) {
		$sessions = get_user_meta( $user_id, 'session_tokens', true );
		if ( ! is_array( $sessions ) ) {
			return false;
		}

		foreach ( $sessions as $session ) {
			if ( is_array( $session ) && $this->session_has_id( $session, $sid ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Check whether a session was started by the given identity provider session ID.
	 *
	 * Compared as strings, since the sid is stored as it came in the ID token.
	 *
	 * @param array  $session The session data.
	 * @param string $sid     The identity provider's session ID.
	 *
	 * @return bool
	 */
	private function session_has_id( $session, $sid ) {
		return isset( $session[ self::SESSION_ID_KEY ] ) && is_scalar( $session[ self::SESSION_ID_KEY ] ) && (string) $session[ self::SESSION_ID_KEY ] === $sid;
	}

	/**
	 * End only the user's sessions that were started by the given identity provider session ID.
	 *
	 * @param int    $user_id The user ID.
	 * @param string $sid     The identity provider's session ID.
	 *
	 * @return bool Whether a matching session was found and ended.
	 */
	private function destroy_session_by_id( $user_id, $sid ) {
		$sessions = get_user_meta( $user_id, 'session_tokens', true );
		if ( ! is_array( $sessions ) ) {
			return false;
		}

		$remaining = array_filter(
			$sessions,
			function ( $session ) use ( $sid ) {
				return ! is_array( $session ) || ! $this->session_has_id( $session, $sid );
			}
		);
		if ( count( $remaining ) === count( $sessions ) ) {
			return false;
		}

		update_user_meta( $user_id, 'session_tokens', $remaining );
		return true;
	}

	/**
	 * Get the user that has meta data matching a
	 *
	 * @param string $subject_identity The IDP identity of the user.
	 *
	 * @return false|WP_User
	 */
	public function get_user_by_identity( $subject_identity ) {
		global $wpdb;

		// Look for user by their openid-connect-generic-subject-identity value.
		$user_query = new WP_User_Query(
			array(
				'meta_query' => array(
					'relation' => 'OR',
					array(
						'key'   => 'openid-connect-generic-subject-identity',
						'value' => $subject_identity,
					),
					array(
						'key'   => $wpdb->get_blog_prefix() . 'openid-connect-generic-subject-identity',
						'value' => $subject_identity,
					),
				),
				// Override the default blog_id (get_current_blog_id) to find users on different sites of a multisite install.
				'blog_id' => 0,
			)
		);

		// Return the first user whose stored identity is the same string.
		foreach ( $user_query->get_results() as $user ) {
			$stored_identities = array_merge(
				get_user_meta( $user->ID, 'openid-connect-generic-subject-identity', false ),
				get_user_meta( $user->ID, $wpdb->get_blog_prefix() . 'openid-connect-generic-subject-identity', false )
			);
			if ( in_array( strval( $subject_identity ), array_map( 'strval', $stored_identities ), true ) ) {
				return $user;
			}
		}

		if ( $user_query->get_total() > 0 ) {
			$this->logger->log( 'No user has exactly this subject identity; users with a similar one were ignored.', 'user-identity-near-match' );
		}

		return false;
	}

	/**
	 * Get the user name the IDP provides, before it is sanitized.
	 *
	 * @param array $user_claim The IDP authenticated user claim data.
	 *
	 * @return mixed The claim value, or an empty string when there is none.
	 */
	private function get_desired_username_from_claim( $user_claim ) {

		// @var string $desired_username
		$desired_username = '';

		// Allow settings to take first stab at username.
		if ( ! empty( $this->settings->identity_key ) && isset( $user_claim[ $this->settings->identity_key ] ) ) {
			$desired_username = $user_claim[ $this->settings->identity_key ];
		}
		if ( empty( $desired_username ) && isset( $user_claim['preferred_username'] ) && ! empty( $user_claim['preferred_username'] ) ) {
			$desired_username = $user_claim['preferred_username'];
		}
		if ( empty( $desired_username ) && isset( $user_claim['name'] ) && ! empty( $user_claim['name'] ) ) {
			$desired_username = $user_claim['name'];
		}
		if ( empty( $desired_username ) && isset( $user_claim['email'] ) && ! empty( $user_claim['email'] ) ) {
			$tmp = explode( '@', $user_claim['email'] );
			$desired_username = $tmp[0];
		}

		return $desired_username;
	}

	/**
	 * Avoid user_login collisions by incrementing.
	 *
	 * @param array $user_claim The IDP authenticated user claim data.
	 *
	 * @return string|WP_Error
	 */
	private function get_username_from_claim( $user_claim ) {

		$desired_username = $this->get_desired_username_from_claim( $user_claim );
		if ( empty( $desired_username ) ) {
			// Nothing to build a name from.
			return new WP_Error( 'no-username', __( 'No appropriate username found.', 'daggerhart-openid-connect-generic' ), $user_claim );
		}

		// Don't use the full email address for a username.
		$_desired_username = explode( '@', $desired_username );
		$desired_username = $_desired_username[0];
		// Use WordPress Core to sanitize the IDP username.
		$sanitized_username = sanitize_user( $desired_username, true );
		if ( empty( $sanitized_username ) ) {
			// translators: %1$s is the santitized version of the username from the IDP.
			return new WP_Error( 'username-sanitization-failed', sprintf( __( 'Username %1$s could not be sanitized.', 'daggerhart-openid-connect-generic' ), $desired_username ), $desired_username );
		}

		return $sanitized_username;
	}

	/**
	 * Get a nickname.
	 *
	 * @param array $user_claim The IDP authenticated user claim data.
	 *
	 * @return string|WP_Error|null
	 */
	private function get_nickname_from_claim( $user_claim ) {
		$desired_nickname = null;
		// Allow settings to take first stab at nickname.
		if ( ! empty( $this->settings->nickname_key ) && isset( $user_claim[ $this->settings->nickname_key ] ) ) {
			$desired_nickname = $user_claim[ $this->settings->nickname_key ];
		}

		if ( empty( $desired_nickname ) ) {
			// translators: %1$s is the configured User Claim nickname key.
			return new WP_Error( 'no-nickname', sprintf( __( 'No nickname found in user claim using key: %1$s.', 'daggerhart-openid-connect-generic' ), $this->settings->nickname_key ), $this->settings->nickname_key );
		}

		return $desired_nickname;
	}

	/**
	 * Checks if $claimname is in the body or _claim_names of the userinfo.
	 * If yes, returns the claim value. Otherwise, returns false.
	 *
	 * @param string $claimname the claim name to look for.
	 * @param array  $userinfo the JSON to look in.
	 * @param string $claimvalue the source claim value ( from the body of the JWT of the claim source).
	 * @return true|false
	 */
	private function get_claim( $claimname, $userinfo, &$claimvalue ) {
		/**
		 * If we find a simple claim, return it.
		 */
		if ( array_key_exists( $claimname, $userinfo ) ) {
			$claimvalue = $userinfo[ $claimname ];
			return true;
		}
		/**
		 * If there are no aggregated claims, it is over.
		 */
		if ( ! array_key_exists( '_claim_names', $userinfo ) ||
			! array_key_exists( '_claim_sources', $userinfo ) ) {
			return false;
		}
		$claim_src_ptr = $userinfo['_claim_names'];
		if ( ! isset( $claim_src_ptr ) ) {
			return false;
		}
		/**
		 * No reference found
		 */
		if ( ! array_key_exists( $claimname, $claim_src_ptr ) ) {
			return false;
		}
		$src_name = $claim_src_ptr[ $claimname ];
		// Reference found, but no corresponding JWT. This is a malformed userinfo.
		if ( ! array_key_exists( $src_name, $userinfo['_claim_sources'] ) ) {
			return false;
		}
		$src = $userinfo['_claim_sources'][ $src_name ];
		// Source claim is not a JWT. Abort.
		if ( ! array_key_exists( 'JWT', $src ) ) {
			return false;
		}
		/**
		 * Extract claim from JWT with signature verification.
		 */
		$jwt = $src['JWT'];

		// Check if JWKS endpoint is configured for JWT signature verification.
		if ( ! empty( $this->settings->endpoint_jwks ) ) {
			// Use configured issuer if provided, otherwise derive from endpoint_login.
			$issuer = ! empty( $this->settings->issuer ) ?
				$this->settings->issuer :
				( ! empty( $this->settings->endpoint_login ) ? $this->client->get_issuer_from_endpoint( $this->settings->endpoint_login ) : '' );

			// Use JWT validator for secure signature verification.
			$jwt_validator = new OpenID_Connect_Generic_JWT_Validator(
				$this->settings->endpoint_jwks,
				$this->settings->client_id,
				$issuer,
				$this->settings->jwks_cache_ttl,
				$this->settings->allow_internal_idp,
				$this->logger
			);

			// Validate JWT signature and claims.
			$body_json = $jwt_validator->validate_id_token( $jwt );

			if ( is_wp_error( $body_json ) ) {
				$this->logger->log( $body_json, 'aggregated-claim-jwt-validation-failed' );
				return false;
			}

			if ( ! array_key_exists( $claimname, $body_json ) ) {
				return false;
			}
			$claimvalue = $body_json[ $claimname ];
			return true;
		}

		$this->logger->log(
			'SECURITY WARNING: JWKS endpoint not configured. Aggregated claim JWT signatures are NOT being verified. This is a security vulnerability. Configure the JWKS endpoint to secure aggregated claims.',
			'aggregated-jwt-not-verified'
		);

		// Legacy JWT decoding without signature verification (INSECURE).
		list ( $header, $body, $rest ) = explode( '.', $jwt, 3 );
		$body_str = base64_decode( $body, false );
		if ( ! $body_str ) {
			return false;
		}
		$body_json = json_decode( $body_str, true );
		if ( ! isset( $body_json ) ) {
			return false;
		}
		if ( ! array_key_exists( $claimname, $body_json ) ) {
			return false;
		}
		$claimvalue = $body_json[ $claimname ];
		return true;
	}


	/**
	 * Build a string from the user claim according to the specified format.
	 *
	 * @param string $format               The format format of the user identity.
	 * @param array  $user_claim           The authorized user claim.
	 * @param bool   $error_on_missing_key Whether to return and error on a missing key.
	 *
	 * @return string|WP_Error
	 */
	private function format_string_with_claim( $format, $user_claim, $error_on_missing_key = false ) {
		$matches = null;
		$string = '';
		$info = '';
		$i = 0;
		if ( preg_match_all( '/\{[^}]*\}/u', $format, $matches, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $matches[0] as $match ) {
				$key = substr( $match[0], 1, -1 );
				$string .= substr( $format, $i, $match[1] - $i );
				$found = $this->get_claim( $key, $user_claim, $info );
				// A multivalued claim, such as Azure AD B2C's "emails", gives its first value.
				if ( $found && is_array( $info ) ) {
					$info = array_is_list( $info ) ? reset( $info ) : null;
					$found = is_string( $info );
				}
				if ( ! $found ) {
					if ( $error_on_missing_key ) {
						return new WP_Error(
							'incomplete-user-claim',
							__( 'User claim incomplete.', 'daggerhart-openid-connect-generic' ),
							array(
								'message'    => 'Unable to find key: ' . $key . ' in user_claim',
								'hint'       => 'Verify OpenID Scope includes a scope with the attributes you need',
								'user_claim' => $user_claim,
								'format'     => $format,
							)
						);
					}
				} else {
					$string .= $info;
				}
				$i = $match[1] + strlen( $match[0] );
			}
		}
		$string .= substr( $format, $i );
		return $string;
	}

	/**
	 * Get a displayname.
	 *
	 * @param array $user_claim           The authorized user claim.
	 * @param bool  $error_on_missing_key Whether to return and error on a missing key.
	 *
	 * @return string|null|WP_Error
	 */
	private function get_displayname_from_claim( $user_claim, $error_on_missing_key = false ) {
		if ( ! empty( $this->settings->displayname_format ) ) {
			return $this->format_string_with_claim( $this->settings->displayname_format, $user_claim, $error_on_missing_key );
		}
		return null;
	}

	/**
	 * Get an email.
	 *
	 * @param array $user_claim           The authorized user claim.
	 * @param bool  $error_on_missing_key Whether to return and error on a missing key.
	 *
	 * @return string|null|WP_Error
	 */
	private function get_email_from_claim( $user_claim, $error_on_missing_key = false ) {
		if ( ! empty( $this->settings->email_format ) ) {
			return $this->format_string_with_claim( $this->settings->email_format, $user_claim, $error_on_missing_key );
		}
		return null;
	}

	/**
	 * Create a new user from details in a user_claim.
	 *
	 * @param string $subject_identity The authenticated user's identity with the IDP.
	 * @param array  $user_claim       The authorized user claim.
	 *
	 * @return \WP_Error | \WP_User
	 */
	public function create_new_user( $subject_identity, $user_claim ) {
		$start_time = microtime( true );
		$user_claim = apply_filters( 'openid-connect-generic-alter-user-claim', $user_claim );

		// Default username & email to the subject identity.
		$username       = $subject_identity;
		$email          = $subject_identity;
		$nickname       = $subject_identity;
		$displayname    = $subject_identity;
		$values_missing = false;

		// Allow claim details to determine username, email, nickname and displayname.
		$_email = $this->get_email_from_claim( $user_claim, true );
		if ( is_wp_error( $_email ) || empty( $_email ) ) {
			$values_missing = true;
		} else {
			$email = $_email;
		}

		$_username = $this->get_username_from_claim( $user_claim );
		if ( is_wp_error( $_username ) || empty( $_username ) ) {
			$values_missing = true;
		} else {
			$username = $_username;
		}

		$_nickname = $this->get_nickname_from_claim( $user_claim );
		if ( is_wp_error( $_nickname ) || empty( $_nickname ) ) {
			$values_missing = true;
		} else {
			$nickname = $_nickname;
		}

		$_displayname = $this->get_displayname_from_claim( $user_claim, true );
		if ( is_wp_error( $_displayname ) || empty( $_displayname ) ) {
			$values_missing = true;
		} else {
			$displayname = $_displayname;
		}

		// Attempt another request for userinfo if some values are missing.
		if ( $values_missing && isset( $user_claim['access_token'] ) && ! empty( $this->settings->endpoint_userinfo ) ) {
			$user_claim_result = $this->client->request_userinfo( $user_claim['access_token'] );

			// Make sure we didn't get an error.
			if ( is_wp_error( $user_claim_result ) ) {
				return new WP_Error( 'bad-user-claim-result', __( 'Bad user claim result.', 'daggerhart-openid-connect-generic' ), $user_claim_result );
			}

			$user_claim = json_decode( $user_claim_result['body'], true );
		}

		$_email = $this->get_email_from_claim( $user_claim, true );
		if ( is_wp_error( $_email ) ) {
			return $_email;
		}
		// Use the email address from the latest userinfo request if not empty.
		if ( ! empty( $_email ) ) {
			$email = $_email;
		}

		$_username = $this->get_username_from_claim( $user_claim );
		if ( is_wp_error( $_username ) ) {
			return $_username;
		}
		// Use the username from the latest userinfo request if not empty.
		if ( ! empty( $_username ) ) {
			$username = $_username;
		}

		$_nickname = $this->get_nickname_from_claim( $user_claim );
		if ( is_wp_error( $_nickname ) ) {
			return $_nickname;
		}
		// Use the username as the nickname if the userinfo request nickname is empty.
		if ( empty( $_nickname ) ) {
			$nickname = $username;
		}

		$_displayname = $this->get_displayname_from_claim( $user_claim, true );
		if ( is_wp_error( $_displayname ) ) {
			return $_displayname;
		}
		// Use the nickname as the displayname if the userinfo request displayname is empty.
		if ( empty( $_displayname ) ) {
			$displayname = $nickname;
		}

		// Before trying to create the user, first check if a matching user exists.
		if ( $this->settings->link_existing_users ) {
			$uid = null;
			$claimed_value = '';
			$stored_value = '';
			if ( $this->settings->identify_with_username ) {
				$uid = username_exists( $username );
				if ( ! empty( $uid ) ) {
					// Compare the user name before it is sanitized, without any email domain.
					$desired_username = $this->get_desired_username_from_claim( $user_claim );
					$claimed_value = is_scalar( $desired_username ) ? explode( '@', (string) $desired_username )[0] : '';
					$stored_value = get_userdata( $uid )->user_login;
				}
			} else {
				$uid = email_exists( $email );
				if ( ! empty( $uid ) ) {
					$claimed_value = trim( $email );
					$stored_value = get_userdata( $uid )->user_email;
				}
			}
			if ( ! empty( $uid ) ) {
				// The matched user must have this same value, ignoring ASCII letter case.
				if ( $this->lowercase_ascii( $claimed_value ) !== $this->lowercase_ascii( $stored_value ) ) {
					$this->logger->log( "Existing user ($uid) not linked: its stored value differs from the claim.", 'user-link-mismatch' );
					return new WP_Error( 'link-user-mismatch', __( 'Your login could not be linked to an existing account. Contact the site administrator.', 'daggerhart-openid-connect-generic' ), $user_claim );
				}

				$can_link = $this->validate_existing_user_link( $uid, $subject_identity, $user_claim );
				if ( is_wp_error( $can_link ) ) {
					return $can_link;
				}

				$user = $this->update_existing_user( $uid, $subject_identity );
				do_action( 'openid-connect-generic-update-user-using-current-claim', $user, $user_claim );
				$end_time = microtime( true );
				$this->logger->log( "Existing user updated: {$user->user_login} ($uid)", 'user-updated', $end_time - $start_time );
				return $user;
			}
		}

		/**
		 * Allow other plugins / themes to determine authorization of new accounts
		 * based on the returned user claim.
		 */
		$create_user = apply_filters( 'openid-connect-generic-user-creation-test', $this->settings->create_if_does_not_exist, $user_claim );

		if ( ! $create_user ) {
			return new WP_Error( 'cannot-authorize', __( 'Can not authorize.', 'daggerhart-openid-connect-generic' ), $create_user );
		}

		// Copy the username for incrementing.
		$_username = $username;
		// Ensure prevention of linking usernames & collisions by incrementing the username if it exists.
		// @example Original user gets "name", second user gets "name2", etc.
		$count = 1;
		while ( username_exists( $username ) ) {
			$count++;
			$username = $_username . $count;
		}

		$user_data = array(
			'user_login' => $username,
			'user_pass' => wp_generate_password( 32, true, true ),
			'user_email' => $email,
			'display_name' => $displayname,
			'nickname' => $nickname,
			'first_name' => isset( $user_claim['given_name'] ) ? $user_claim['given_name'] : '',
			'last_name' => isset( $user_claim['family_name'] ) ? $user_claim['family_name'] : '',
		);
		$user_data = apply_filters( 'openid-connect-generic-alter-user-data', $user_data, $user_claim );

		// Create the new user.
		$uid = wp_insert_user( $user_data );

		// Make sure we didn't fail in creating the user.
		if ( is_wp_error( $uid ) ) {
			return new WP_Error( 'failed-user-creation', __( 'Failed user creation.', 'daggerhart-openid-connect-generic' ), $uid );
		}

		// Retrieve our new user.
		$user = get_user_by( 'id', $uid );

		// Save some meta data about this new user for the future.
		update_user_option( $user->ID, 'openid-connect-generic-subject-identity', (string) $subject_identity, true );

		// Log the results.
		$end_time = microtime( true );
		$this->logger->log( "New user created: {$user->user_login} ($uid)", 'user-created', $end_time - $start_time );

		// Allow plugins / themes to take action on new user creation.
		do_action( 'openid-connect-generic-user-create', $user, $user_claim );

		return $user;
	}

	/**
	 * Update an existing user with OpenID Connect meta data
	 *
	 * @param int    $uid              The WordPress User ID.
	 * @param string $subject_identity The subject identity from the IDP.
	 *
	 * @return WP_Error|WP_User
	 */
	public function update_existing_user( $uid, $subject_identity ) {
		// Add the OpenID Connect meta data.
		update_user_option( $uid, 'openid-connect-generic-subject-identity', strval( $subject_identity ), true );

		// Allow plugins / themes to take action on user update.
		do_action( 'openid-connect-generic-user-update', $uid );

		// Return our updated user.
		return get_user_by( 'id', $uid );
	}

	/**
	 * Check whether an existing WordPress user may be linked to the authenticated IDP identity.
	 *
	 * Matching by email requires the IDP to confirm the email is verified, unless the
	 * site opts in to linking without verification. The confirmation only counts for
	 * the address in the email claim. Matching by user name always
	 * requires that opt-in. A user already linked to a different IDP identity is
	 * never linked to another one.
	 *
	 * @param int                  $uid              The matched WordPress user ID.
	 * @param string               $subject_identity The authenticated user's identity with the IDP.
	 * @param array<string, mixed> $user_claim       The authorized user claim.
	 *
	 * @return true|WP_Error
	 */
	public function validate_existing_user_link( $uid, $subject_identity, $user_claim ) {
		$email_verified = $this->get_email_verified_from_claim( $user_claim );
		$by_username = ! empty( $this->settings->identify_with_username );
		$error_message = __( 'Your login could not be linked to an existing account. Contact the site administrator.', 'daggerhart-openid-connect-generic' );

		// email_verified is about the email claim, so it only counts when that is the linked address.
		if ( ! $by_username && true === $email_verified ) {
			$linked_email = $this->get_email_from_claim( $user_claim );
			$claim_email = isset( $user_claim['email'] ) ? $user_claim['email'] : '';
			if (
				! is_string( $linked_email ) ||
				! is_string( $claim_email ) ||
				'' === trim( $claim_email ) ||
				$this->lowercase_ascii( trim( $linked_email ) ) !== $this->lowercase_ascii( trim( $claim_email ) )
			) {
				$email_verified = null;
			}
		}

		if ( ! $by_username && false === $email_verified ) {
			return new WP_Error( 'link-email-not-verified', $error_message, $user_claim );
		}

		if ( ( $by_username || null === $email_verified ) && empty( $this->settings->link_unverified_users ) ) {
			return new WP_Error( 'link-requires-verified-email', $error_message, $user_claim );
		}

		$existing_identity = get_user_option( 'openid-connect-generic-subject-identity', $uid );
		if ( ! empty( $existing_identity ) && strval( $existing_identity ) !== strval( $subject_identity ) ) {
			return new WP_Error( 'link-identity-mismatch', $error_message, $user_claim );
		}

		return true;
	}

	/**
	 * Lowercase the letters A to Z only.
	 *
	 * Used in place of strtolower(), which follows the locale before PHP 8.2.
	 *
	 * @param string $value The text to lowercase.
	 *
	 * @return string
	 */
	private function lowercase_ascii( $value ) {
		return strtr( $value, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz' );
	}

	/**
	 * Read the email_verified claim.
	 *
	 * @param array<string, mixed> $user_claim The authorized user claim.
	 *
	 * @return bool|null True or false when the IDP states it, null when absent or unrecognized.
	 */
	private function get_email_verified_from_claim( $user_claim ) {
		if ( ! isset( $user_claim['email_verified'] ) ) {
			return null;
		}

		// Some IDPs (e.g. AWS Cognito) send the value as a string.
		$value = $user_claim['email_verified'];
		if ( true === $value || 'true' === $value ) {
			return true;
		}
		if ( false === $value || 'false' === $value ) {
			return false;
		}

		return null;
	}
}
