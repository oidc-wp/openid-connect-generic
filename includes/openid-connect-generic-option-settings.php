<?php
/**
 * WordPress options handling class.
 *
 * @package   OpenID_Connect_Generic
 * @category  Settings
 * @author    Jonathan Daggerhart <jonathan@daggerhart.com>
 * @copyright 2015-2023 daggerhart
 * @license   http://www.gnu.org/licenses/gpl-2.0.txt GPL-2.0+
 */

defined( 'ABSPATH' ) || exit;

/**
 * OpenId_Connect_Generic_Option_Settings class.
 *
 * WordPress options handling.
 *
 * @package OpenID_Connect_Generic
 * @category  Settings
 *
 * Legacy Settings:
 *
 * @property string $ep_login    The login endpoint.
 * @property string $ep_token    The token endpoint.
 * @property string $ep_userinfo The userinfo endpoint.
 *
 * OAuth Client Settings:
 *
 * @property string $login_type           How the client (login form) should provide login options.
 * @property string $login_button_text    Customizable text for the OpenID Connect login button.
 * @property string $login_button_icon    URL of an image shown on the OpenID Connect login button.
 * @property string $woocommerce_login    Where to add the login button on WooCommerce login forms, or auto login.
 * @property string $client_id            The ID the client will be recognized as when connecting the to Identity provider server.
 * @property string $client_secret        The secret key the IDP server expects from the client.
 * @property string $scope                The list of scopes this client should access.
 * @property string $endpoint_login       The IDP authorization endpoint URL.
 * @property string $endpoint_userinfo    The IDP User information endpoint URL.
 * @property string $endpoint_token       The IDP token validation endpoint URL.
 * @property string $endpoint_end_session The IDP logout endpoint URL.
 * @property string $endpoint_jwks        The IDP JWKS endpoint URL for JWT signature verification.
 * @property string $issuer               The IDP issuer URL for JWT validation (optional - derived from endpoint_login if not set).
 * @property int    $jwks_cache_ttl       The JWKS cache TTL in seconds.
 * @property string $acr_values           The Authentication contract as defined on the IDP.
 *
 * Non-standard Settings:
 *
 * @property bool   $no_sslverify           The flag to enable/disable SSL verification during authorization.
 * @property int    $http_request_timeout   The timeout for requests made to the IDP. Default value is 5.
 * @property bool   $allow_internal_idp     The flag to allow HTTP requests to internal/private network endpoints. Default is false.
 * @property string $identity_key           The claim used for the WordPress username of new users (the Username Key setting).
 * @property string $nickname_key           The key in the user claim array to find the user's nickname.
 * @property string $email_format           The key(s) in the user claim array to formulate the user's email address.
 * @property string $displayname_format     The key(s) in the user claim array to formulate the user's display name.
 * @property bool   $identify_with_username The flag which indicates how the user's identity will be determined.
 * @property int    $state_time_limit       The valid time limit of the state, in seconds. Defaults to 180 seconds.
 *
 * Plugin Settings:
 *
 * @property bool $enforce_privacy          The flag to indicates whether a user us required to be authenticated to access the site.
 * @property string $password_login         Which users must log in with OpenID Connect instead of a password.
 * @property array  $password_login_roles   The roles still allowed to log in with a password.
 * @property bool $alternate_redirect_uri   The flag to indicate whether to use the alternative redirect URI.
 * @property bool $token_refresh_enable     The flag whether to support refresh tokens by IDPs.
 * @property bool $link_existing_users      The flag to indicate whether to link to existing WordPress-only accounts or greturn an error.
 * @property bool $link_unverified_users    The flag to allow linking existing accounts without a verified email, or by user name.
 * @property bool $enable_pkce              The flag to use PKCE (S256) in the authorization code flow.
 * @property bool $create_if_does_not_exist The flag to indicate whether to create new users or not.
 * @property bool $redirect_user_back       The flag to indicate whether to redirect the user back to the page on which they started.
 * @property bool $redirect_on_logout       The flag to indicate whether to redirect to the login screen on session expiration.
 * @property bool $backchannel_logout       The flag to enable back-channel logout requests from the IDP.
 * @property bool $enable_logging           The flag to enable/disable logging.
 * @property int  $log_limit                The maximum number of log entries to keep.
 * @property bool $verbose_logging          The flag to also log routine events.
 */
class OpenID_Connect_Generic_Option_Settings {

	/**
	 * WordPress option name/key.
	 *
	 * @var string
	 */
	const OPTION_NAME = 'openid_connect_generic_settings';

	/**
	 * Stored option values array.
	 *
	 * @var array<mixed>
	 */
	protected $values;

	/**
	 * Default plugin settings values.
	 *
	 * @var array<mixed>
	 */
	protected $default_settings;

	/**
	 * List of settings that can be defined by environment variables.
	 *
	 * @var array<string,string>
	 */
	protected $environment_settings = array(
		'client_id'                 => 'OIDC_CLIENT_ID',
		'client_secret'             => 'OIDC_CLIENT_SECRET',
		'endpoint_end_session'      => 'OIDC_ENDPOINT_LOGOUT_URL',
		'endpoint_login'            => 'OIDC_ENDPOINT_LOGIN_URL',
		'endpoint_token'            => 'OIDC_ENDPOINT_TOKEN_URL',
		'endpoint_userinfo'         => 'OIDC_ENDPOINT_USERINFO_URL',
		'endpoint_jwks'             => 'OIDC_ENDPOINT_JWKS_URL',
		'issuer'                    => 'OIDC_ISSUER',
		'login_type'                => 'OIDC_LOGIN_TYPE',
		'login_button_text'         => 'OIDC_LOGIN_BUTTON_TEXT',
		'login_button_icon'         => 'OIDC_LOGIN_BUTTON_ICON',
		'woocommerce_login'         => 'OIDC_WOOCOMMERCE_LOGIN',
		'scope'                     => 'OIDC_CLIENT_SCOPE',
		'create_if_does_not_exist'  => 'OIDC_CREATE_IF_DOES_NOT_EXIST',
		'enforce_privacy'           => 'OIDC_ENFORCE_PRIVACY',
		'password_login'            => 'OIDC_PASSWORD_LOGIN',
		'password_login_roles'      => 'OIDC_PASSWORD_LOGIN_ROLES',
		'link_existing_users'       => 'OIDC_LINK_EXISTING_USERS',
		'link_unverified_users'     => 'OIDC_LINK_UNVERIFIED_USERS',
		'enable_pkce'               => 'OIDC_ENABLE_PKCE',
		'redirect_on_logout'        => 'OIDC_REDIRECT_ON_LOGOUT',
		'backchannel_logout'        => 'OIDC_BACKCHANNEL_LOGOUT',
		'redirect_user_back'        => 'OIDC_REDIRECT_USER_BACK',
		'acr_values'                => 'OIDC_ACR_VALUES',
		'enable_logging'            => 'OIDC_ENABLE_LOGGING',
		'log_limit'                 => 'OIDC_LOG_LIMIT',
		'verbose_logging'           => 'OIDC_VERBOSE_LOGGING',
		'alternate_redirect_uri'    => 'OIDC_ALTERNATE_REDIRECT_URI',
		'identity_key'              => 'OIDC_IDENTITY_KEY',
		'identify_with_username'    => 'OIDC_IDENTIFY_WITH_USERNAME',
		'email_format'              => 'OIDC_EMAIL_FORMAT',
		'nickname_key'              => 'OIDC_NICKNAME_KEY',
		'displayname_format'        => 'OIDC_DISPLAYNAME_FORMAT',
		'jwks_cache_ttl'            => 'OIDC_JWKS_CACHE_TTL',
		'http_request_timeout'      => 'OIDC_HTTP_REQUEST_TIMEOUT',
		'state_time_limit'          => 'OIDC_STATE_TIME_LIMIT',
		'token_refresh_enable'      => 'OIDC_ENABLE_REFRESH_TOKEN',
		// Disable SSL Verify and Allow Internal IDP have no constant on purpose: they turn off security
		// checks, so they're only changed on the settings page, where admins can see them.
	);

	/**
	 * The class constructor.
	 *
	 * @param array<mixed> $default_settings  The default plugin settings values.
	 * @param bool         $granular_defaults The granular defaults.
	 */
	public function __construct( $default_settings = array(), $granular_defaults = true ) {
		$this->default_settings = $default_settings;
		$this->values = array();

		$this->values = (array) get_option( $this->get_option_name(), $this->default_settings );

		// For each defined environment variable/constant be sure the settings key is set.
		foreach ( $this->environment_settings as $key => $constant ) {
			if ( $this->is_constant_defined( $constant ) ) {
				$this->__set( $key, $this->get_constant_value( $constant ) );
			}
		}

		if ( $granular_defaults ) {
			// A saved list replaces its default list rather than being merged into it by position.
			$this->values = array_replace( $this->default_settings, $this->values );
		}
	}

	/**
	 * Magic getter for settings.
	 *
	 * @param string $key The array key/option name.
	 *
	 * @return mixed
	 */
	public function __get( $key ) {
		if ( isset( $this->values[ $key ] ) ) {
			return $this->values[ $key ];
		}
	}

	/**
	 * Magic setter for settings.
	 *
	 * @param string $key   The array key/option name.
	 * @param mixed  $value The option value.
	 *
	 * @return void
	 */
	public function __set( $key, $value ) {
		$this->values[ $key ] = $value;
	}

	/**
	 * Magic method to check is an attribute isset.
	 *
	 * @param string $key The array key/option name.
	 *
	 * @return bool
	 */
	public function __isset( $key ) {
		return isset( $this->values[ $key ] );
	}

	/**
	 * Magic method to clear an attribute.
	 *
	 * @param string $key The array key/option name.
	 *
	 * @return void
	 */
	public function __unset( $key ) {
		unset( $this->values[ $key ] );
	}

	/**
	 * Get the plugin settings array.
	 *
	 * @return array
	 */
	public function get_values() {
		return $this->values;
	}

	/**
	 * Get the plugin WordPress options name.
	 *
	 * @return string
	 */
	public function get_option_name() {
		return self::OPTION_NAME;
	}

	/**
	 * Get every setting that a constant can set, whether or not the constant is defined.
	 *
	 * @return array<string,string> Setting key => constant name.
	 */
	public function get_constants() {
		return $this->environment_settings;
	}

	/**
	 * Get the constant that sets a setting, if that constant is defined.
	 *
	 * @param string $key The setting key.
	 *
	 * @return string|null The constant's name, or null if no defined constant sets it.
	 */
	public function get_constant( $key ) {
		if ( isset( $this->environment_settings[ $key ] ) && $this->is_constant_defined( $this->environment_settings[ $key ] ) ) {
			return $this->environment_settings[ $key ];
		}
		return null;
	}

	/**
	 * Get the settings as stored in the database, without constants or defaults.
	 *
	 * @return array<mixed>
	 */
	public function get_stored_values() {
		return (array) get_option( $this->get_option_name(), array() );
	}

	/**
	 * Keep the stored value of each setting a constant sets, in place of the constant's value.
	 *
	 * The constant's value is never written to the database, and the stored value isn't cleared,
	 * so it's still there if the constant is removed.
	 *
	 * @param array<mixed> $values The settings to save.
	 *
	 * @return array<mixed>
	 */
	public function keep_stored_values_for_constants( $values ) {
		$stored = $this->get_stored_values();

		foreach ( array_keys( $this->environment_settings ) as $key ) {
			if ( null === $this->get_constant( $key ) ) {
				continue;
			}
			if ( array_key_exists( $key, $stored ) ) {
				$values[ $key ] = $stored[ $key ];
			} else {
				unset( $values[ $key ] );
			}
		}

		return $values;
	}

	/**
	 * Whether a constant is defined.
	 *
	 * @param string $constant The constant's name.
	 *
	 * @return bool
	 */
	protected function is_constant_defined( $constant ) {
		return defined( $constant );
	}

	/**
	 * Get a constant's value.
	 *
	 * @param string $constant The constant's name.
	 *
	 * @return mixed
	 */
	protected function get_constant_value( $constant ) {
		return constant( $constant );
	}

	/**
	 * Save the plugin options to the WordPress options table.
	 *
	 * @return void
	 */
	public function save() {
		update_option( $this->get_option_name(), $this->keep_stored_values_for_constants( $this->values ) );
	}
}
