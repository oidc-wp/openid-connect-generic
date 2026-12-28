<?php
/**
 * Plugin Admin settings page class.
 *
 * @package   OpenID_Connect_Generic
 * @category  Settings
 * @author    Jonathan Daggerhart <jonathan@daggerhart.com>
 * @copyright 2015-2023 daggerhart
 * @license   http://www.gnu.org/licenses/gpl-2.0.txt GPL-2.0+
 */

defined( 'ABSPATH' ) || exit;

/**
 * OpenID_Connect_Generic_Settings_Page class.
 *
 * Admin settings page.
 *
 * @package OpenID_Connect_Generic
 * @category  Settings
 *
 * @phpstan-consistent-constructor
 */
class OpenID_Connect_Generic_Settings_Page {

	/**
	 * Added to a secret's setting key to name the submitted value that says whether to keep or remove it.
	 *
	 * @var string
	 */
	const SECRET_ACTION_SUFFIX = '_action';

	/**
	 * The shortest secret whose last characters are shown.
	 *
	 * @var int
	 */
	const SECRET_HINT_MIN_LENGTH = 16;

	/**
	 * Local copy of the settings provided by the base plugin.
	 *
	 * @var OpenID_Connect_Generic_Option_Settings
	 */
	protected $settings;

	/**
	 * Instance of the plugin logger.
	 *
	 * @var OpenID_Connect_Generic_Option_Logger
	 */
	protected $logger;

	/**
	 * The controlled list of settings & associated defined during
	 * construction for i18n reasons.
	 *
	 * @var array
	 */
	protected $settings_fields = array();

	/**
	 * Options page slug.
	 *
	 * @var string
	 */
	protected $options_page_name = 'openid-connect-generic-settings';

	/**
	 * Options page settings group name.
	 *
	 * @var string
	 */
	protected $settings_field_group;

	/**
	 * Settings page class constructor.
	 *
	 * @param OpenID_Connect_Generic_Option_Settings $settings The plugin settings object.
	 * @param OpenID_Connect_Generic_Option_Logger   $logger   The plugin logging class object.
	 */
	public function __construct( OpenID_Connect_Generic_Option_Settings $settings, OpenID_Connect_Generic_Option_Logger $logger ) {

		$this->settings             = $settings;
		$this->logger               = $logger;
		$this->settings_field_group = $this->settings->get_option_name() . '-group';

		$fields = $this->get_settings_fields();

		// Some simple pre-processing.
		foreach ( $fields as $key => &$field ) {
			$field['key']  = $key;
			$field['name'] = $this->settings->get_option_name() . '[' . $key . ']';

			// Stays a secret even when a filter replaces its definition, so it's never printed.
			if ( 'client_secret' === $key ) {
				$field['secret'] = true;
			}
		}

		// Allow alterations of the fields.
		$this->settings_fields = $fields;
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
		if ( $this->settings->allow_internal_idp ) {
			return wp_remote_get( $url, $args );
		}
		return wp_safe_remote_get( $url, $args );
	}

	/**
	 * Hook the settings page into WordPress.
	 *
	 * @param OpenID_Connect_Generic_Option_Settings $settings A plugin settings object instance.
	 * @param OpenID_Connect_Generic_Option_Logger   $logger   A plugin logger object instance.
	 *
	 * @return void
	 */
	public static function register( OpenID_Connect_Generic_Option_Settings $settings, OpenID_Connect_Generic_Option_Logger $logger ) {
		$settings_page = new static( $settings, $logger );

		// Add our options page the the admin menu.
		add_action( 'admin_menu', array( $settings_page, 'admin_menu' ) );

		// Register our settings.
		add_action( 'admin_init', array( $settings_page, 'admin_init' ) );
	}

	/**
	 * Implements hook admin_menu to add our options/settings page to the
	 *  dashboard menu.
	 *
	 * @return void
	 */
	public function admin_menu() {
		$hook = add_options_page(
			__( 'OpenID Connect Client', 'daggerhart-openid-connect-generic' ),
			__( 'OpenID Connect Client', 'daggerhart-openid-connect-generic' ),
			'manage_options',
			$this->options_page_name,
			array( $this, 'settings_page' )
		);

		if ( $hook ) {
			add_action( 'load-' . $hook, array( $this, 'add_url_fields' ) );
			add_action( 'load-' . $hook, array( $this, 'add_help_tabs' ) );
		}
	}

	/**
	 * Add the settings page's tabs to the WordPress Help panel.
	 *
	 * @return void
	 */
	public function add_help_tabs() {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}

		$screen->add_help_tab(
			array(
				'id'      => 'oidc-constants',
				'title'   => __( 'Constants', 'daggerhart-openid-connect-generic' ),
				'content' => $this->get_constants_help(),
			)
		);
	}

	/**
	 * Get the Help panel's list of the constants that set settings.
	 *
	 * Says which constants this site defines, never their values.
	 *
	 * @return string HTML.
	 */
	public function get_constants_help() {
		$rows      = array();
		$constants = $this->settings->get_constants();

		// In the order the settings page shows them.
		foreach ( $this->settings_fields as $key => $field ) {
			if ( isset( $constants[ $key ] ) ) {
				$rows[] = array(
					'constant' => $constants[ $key ],
					'setting'  => $field['title'] ?? $key,
					'value'    => $this->describe_constant_value( $field ),
					'set'      => null !== $this->settings->get_constant( $key ),
				);
				unset( $constants[ $key ] );
			}
		}

		// Any a filter removed from the page.
		foreach ( $constants as $key => $constant ) {
			$rows[] = array(
				'constant' => $constant,
				'setting'  => $key,
				'value'    => '',
				'set'      => null !== $this->settings->get_constant( $key ),
			);
		}

		$rows[] = array(
			'constant' => 'OIDC_HIDE_DISCOVERY_IMPORT',
			'setting'  => __( 'Hide Import from Discovery Document', 'daggerhart-openid-connect-generic' ),
			'value'    => __( 'true or false', 'daggerhart-openid-connect-generic' ),
			'set'      => defined( 'OIDC_HIDE_DISCOVERY_IMPORT' ),
		);

		ob_start();
		?>
		<p>
			<?php
			echo wp_kses_post(
				sprintf(
					/* translators: %s: wp-config.php */
					__( 'Define these in %s to set a setting there instead of on this page. A setting set by a constant can\'t be changed here.', 'daggerhart-openid-connect-generic' ),
					'<code>wp-config.php</code>'
				)
			);
			?>
		</p>
		<div class="oidc-constants-help">
		<table class="widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Constant', 'daggerhart-openid-connect-generic' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Setting', 'daggerhart-openid-connect-generic' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Value', 'daggerhart-openid-connect-generic' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Set on this site', 'daggerhart-openid-connect-generic' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<tr>
						<td><code><?php echo esc_html( $row['constant'] ); ?></code></td>
						<td><?php echo esc_html( $row['setting'] ); ?></td>
						<td><?php echo wp_kses( $row['value'], array( 'code' => array() ) ); ?></td>
						<td><?php echo $row['set'] ? esc_html__( 'Yes', 'daggerhart-openid-connect-generic' ) : '&mdash;'; ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Describe the value a setting's constant takes, from the setting's field.
	 *
	 * @param array $field The setting's field.
	 *
	 * @return string HTML.
	 */
	private function describe_constant_value( $field ) {
		$codes = function ( $keys ) {
			return implode(
				', ',
				array_map(
					function ( $key ) {
						// The quotes stay outside esc_html(), whose escaping of ' differs between WordPress versions.
						return "<code>'" . esc_html( $key ) . "'</code>";
					},
					$keys
				)
			);
		};

		switch ( $field['type'] ?? 'text' ) {
			case 'checkbox':
				return __( '1 or 0', 'daggerhart-openid-connect-generic' );
			case 'number':
				return __( 'A number', 'daggerhart-openid-connect-generic' );
			case 'select':
				/* translators: %s: the allowed values. */
				return sprintf( __( 'One of %s', 'daggerhart-openid-connect-generic' ), $codes( array_keys( $field['options'] ?? array() ) ) );
			case 'checkboxes':
				/* translators: %s: the allowed values. */
				return sprintf( __( 'An array of any of %s', 'daggerhart-openid-connect-generic' ), $codes( array_keys( $field['options'] ?? array() ) ) );
			default:
				return __( 'Text', 'daggerhart-openid-connect-generic' );
		}
	}

	/**
	 * Implements hook admin_init to register our settings.
	 *
	 * @return void
	 */
	public function admin_init() {
		register_setting(
			$this->settings_field_group,
			$this->settings->get_option_name(),
			array(
				$this,
				'sanitize_settings',
			)
		);

		$sections = array(
			'client_settings'        => __( 'Client', 'daggerhart-openid-connect-generic' ),
			'endpoint_settings'      => __( 'Endpoints', 'daggerhart-openid-connect-generic' ),
			'url_settings'           => __( 'URLs', 'daggerhart-openid-connect-generic' ),
			'login_settings'         => __( 'Login', 'daggerhart-openid-connect-generic' ),
			'user_settings'          => __( 'Linking Users', 'daggerhart-openid-connect-generic' ),
			'profile_settings'       => __( 'Profile', 'daggerhart-openid-connect-generic' ),
			'session_settings'       => __( 'Sessions', 'daggerhart-openid-connect-generic' ),
			'authorization_settings' => __( 'Site Privacy', 'daggerhart-openid-connect-generic' ),
			'advanced_settings'      => __( 'Advanced', 'daggerhart-openid-connect-generic' ),
			'development_settings'   => __( 'Development', 'daggerhart-openid-connect-generic' ),
			'log_settings'           => __( 'Log Settings', 'daggerhart-openid-connect-generic' ),
		);

		foreach ( $sections as $section_id => $title ) {
			add_settings_section(
				$section_id,
				$title,
				array( $this, $section_id . '_description' ),
				$this->options_page_name
			);
		}

		// Preprocess fields and add them to the page.
		foreach ( $this->settings_fields as $key => $field ) {
			// Make sure each key exists in the settings array.
			if ( ! isset( $this->settings->{ $key } ) ) {
				$this->settings->{ $key } = null;
			}

			// Hidden settings are still submitted with the form, in settings_page(), so saving keeps them.
			if ( ! empty( $field['hidden'] ) ) {
				continue;
			}

			// Determine appropriate output callback.
			switch ( $field['type'] ) {
				case 'checkbox':
					$callback = 'do_checkbox';
					break;

				case 'select':
					$callback = 'do_select';
					break;

				case 'checkboxes':
					$callback = 'do_checkboxes';
					break;

				case 'text':
				default:
					$callback = 'do_text_field';
					break;
			}

			// Add the field.
			add_settings_field(
				$key,
				$field['title'],
				array( $this, $callback ),
				$this->options_page_name,
				$field['section'],
				$field
			);
		}
	}

	/**
	 * Add the URLs tab's addresses to the settings page, when the page loads.
	 *
	 * They are shown, not saved, so they're only worked out for the settings page itself.
	 *
	 * @return void
	 */
	public function add_url_fields() {
		foreach ( $this->get_urls() as $key => $url ) {
			add_settings_field(
				$key,
				$url['title'],
				array( $this, 'do_url' ),
				$this->options_page_name,
				'url_settings',
				array_merge(
					$url,
					array(
						'key'       => $key,
						'label_for' => $key,
					)
				)
			);
		}
	}

	/**
	 * Get the addresses to give the identity provider, or to link to.
	 *
	 * @return array Key => array( 'title', 'url', 'description' ).
	 */
	public function get_urls() {
		$urls = array(
			'redirect_uri' => array(
				'title'       => __( 'Redirect URI', 'daggerhart-openid-connect-generic' ),
				'url'         => OpenID_Connect_Generic::instance()->get_redirect_uri( $this->settings ),
				'description' => __( 'Give this to your identity provider as the redirect URI. It changes with Alternate Redirect URI on the Connection tab once saved.', 'daggerhart-openid-connect-generic' ),
			),
		);

		// Every address users can come back to after logging out, so identity providers that
		// only accept exact addresses can register each one.
		$post_logout = $this->get_post_logout_redirect_urls();
		foreach ( $post_logout as $key => $address ) {
			$urls[ $key ] = $address;
		}
		$last = array_key_last( $post_logout );
		$urls[ $last ]['description'] .= ' ' . sprintf(
			// translators: %s is the site address followed by a wildcard, such as https://example.com/*.
			__( 'A logout link with redirect_to sends users to that address instead. If your identity provider allows wildcards, you can register %s in place of these addresses.', 'daggerhart-openid-connect-generic' ),
			trailingslashit( home_url() ) . '*'
		);

		$urls['backchannel_logout_url'] = array(
			'title'       => __( 'Back-Channel Logout URL', 'daggerhart-openid-connect-generic' ),
			'url'         => admin_url( 'admin-ajax.php?action=openid-connect-backchannel-logout' ),
			'description' => __( 'Give this to your identity provider as the back-channel logout URL. It only works with Back-Channel Logout ticked on the Users tab.', 'daggerhart-openid-connect-generic' ),
		);
		$urls['login_link']             = array(
			'title'       => __( 'Login Link', 'daggerhart-openid-connect-generic' ),
			'url'         => add_query_arg( 'force_redirect', '1', wp_login_url() ),
			'description' => __( 'Starts a login with the identity provider from anywhere, for example a menu link or the identity provider\'s launch URL. Add redirect_to with a page\'s address to send users there afterwards.', 'daggerhart-openid-connect-generic' ),
		);

		return $urls;
	}

	/**
	 * Get the addresses users are sent to after logging out at the identity provider,
	 * for the saved settings, when the logout link doesn't give a redirect_to.
	 *
	 * Matches what get_end_session_logout_redirect_url() sends as the post_logout_redirect_uri:
	 * WordPress's own logout goes to the login page, or the home page with Auto Login, and
	 * WooCommerce's logout goes to My Account, or the home page with WooCommerce Auto Login.
	 *
	 * @return array Key => array( 'title', 'url', 'description' ).
	 */
	public function get_post_logout_redirect_urls() {
		if ( 'auto' === $this->settings->login_type ) {
			$wordpress = array(
				'url'         => home_url(),
				'description' => __( 'Where users go after logging out of WordPress. With Auto Login it is the home page.', 'daggerhart-openid-connect-generic' ),
			);
		} else {
			$wordpress = array(
				'url'         => add_query_arg(
					array(
						'loggedout' => 'true',
						'wp_lang'   => get_user_locale(),
					),
					wp_login_url()
				),
				'description' => __( 'Where users go after logging out of WordPress: the login page. wp_lang is each user\'s language, so register the address for each language your users have.', 'daggerhart-openid-connect-generic' ),
			);
		}

		$urls = array(
			'post_logout_redirect' => array_merge(
				array( 'title' => __( 'Post Logout Redirect URI', 'daggerhart-openid-connect-generic' ) ),
				$wordpress
			),
		);

		if ( $this->is_woocommerce_active() ) {
			$auto = 'auto' === $this->settings->woocommerce_login;

			$urls['post_logout_redirect_woocommerce'] = array(
				'title'       => __( 'WooCommerce Post Logout Redirect URI', 'daggerhart-openid-connect-generic' ),
				'url'         => $auto ? home_url( '/' ) : $this->get_woocommerce_my_account_url(),
				'description' => $auto
					? __( 'Where users go after logging out from WooCommerce\'s My Account page. With WooCommerce Auto Login it is the home page.', 'daggerhart-openid-connect-generic' )
					: __( 'Where users go after logging out from WooCommerce\'s My Account page: My Account.', 'daggerhart-openid-connect-generic' ),
			);
		}

		return $urls;
	}

	/**
	 * Output an address to copy.
	 *
	 * @param array $url The address, from get_urls().
	 *
	 * @return void
	 */
	public function do_url( $url ) {
		?>
		<span class="oidc-field-with-button">
			<input type="text" id="<?php print esc_attr( $url['key'] ); ?>" class="large-text code" readonly value="<?php print esc_attr( $url['url'] ); ?>">
			<button type="button"
				class="button oidc-copy-button"
				aria-controls="<?php print esc_attr( $url['key'] ); ?>"
				aria-label="<?php esc_attr_e( 'Copy to clipboard', 'daggerhart-openid-connect-generic' ); ?>"
				data-label-copied="<?php esc_attr_e( 'Copied', 'daggerhart-openid-connect-generic' ); ?>"
				hidden>
				<span class="dashicons dashicons-admin-page" aria-hidden="true"></span>
			</button>
		</span>
		<p class="description"><?php print esc_html( $url['description'] ); ?></p>
		<?php
	}

	/**
	 * The address of WooCommerce's My Account page.
	 *
	 * @return string
	 */
	protected function get_woocommerce_my_account_url() {
		return function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : home_url( '/' );
	}

	/**
	 * Whether WooCommerce is active, for the settings that only apply to it.
	 *
	 * @return bool
	 */
	protected function is_woocommerce_active() {
		return class_exists( 'WooCommerce' );
	}

	/**
	 * Get the plugin settings fields definition.
	 *
	 * @return array
	 */
	protected function get_settings_fields() {

		/**
		 * Simple settings fields have:
		 *
		 * - title
		 * - description
		 * - type ( checkbox | checkboxes | text | select )
		 * - example (optional example will appear beneath description and be wrapped in <code>)
		 *
		 * The section each one is shown in, and its order there, comes from get_field_layout().
		 * Fields added through the filter below give their own 'section'.
		 */
		$fields = array(
			'login_type'        => array(
				'title'       => __( 'Login Type', 'daggerhart-openid-connect-generic' ),
				'description' => __( 'Select how the client (login form) should provide login options.', 'daggerhart-openid-connect-generic' ),
				'type'        => 'select',
				'options'     => array(
					'button'    => __( 'OpenID Connect button on login form', 'daggerhart-openid-connect-generic' ),
					'auto'      => __( 'Auto Login - SSO', 'daggerhart-openid-connect-generic' ),
					'shortcode' => __( 'Shortcode Only', 'daggerhart-openid-connect-generic' ),
				),
			),
			'login_button_text' => array(
				'title'       => __( 'Login Button Text', 'daggerhart-openid-connect-generic' ),
				'description' => __( 'Customize the text shown on the OpenID Connect login button. Leave empty to use the default text.', 'daggerhart-openid-connect-generic' ),
				'example'     => 'Login with Single Sign-On',
				'type'        => 'text',
			),
			'login_button_icon' => array(
				'title'       => __( 'Login Button Icon', 'daggerhart-openid-connect-generic' ),
				'description' => __( 'URL of a PNG or SVG with a transparent background, shown before the text on the OpenID Connect login button. The icon is drawn in the button\'s text colour. Leave empty for no icon.', 'daggerhart-openid-connect-generic' ),
				'example'     => 'https://example.com/wp-content/uploads/sso-icon.svg',
				'type'        => 'text',
			),
			'woocommerce_login' => array(
				'title'       => __( 'WooCommerce Login', 'daggerhart-openid-connect-generic' ),
				'description' => __( 'Add the OpenID Connect login button to the WooCommerce login forms, or with Auto Login skip the My Account login form.', 'daggerhart-openid-connect-generic' ),
				'type'        => 'select',
				'options'     => array(
					''      => __( 'Do not add', 'daggerhart-openid-connect-generic' ),
					'start' => __( 'Top of the login form', 'daggerhart-openid-connect-generic' ),
					'end'   => __( 'Bottom of the login form', 'daggerhart-openid-connect-generic' ),
					'auto'  => __( 'Auto Login - SSO', 'daggerhart-openid-connect-generic' ),
				),
				'section'     => 'login_settings',
				// Without WooCommerce the setting does nothing, so it isn't shown.
				'hidden'      => ! $this->is_woocommerce_active(),
			),
			'client_id'         => array(
				'title'       => __( 'Client ID', 'daggerhart-openid-connect-generic' ),
				'description' => __( 'The ID this client will be recognized as when connecting the to Identity provider server.', 'daggerhart-openid-connect-generic' ),
				'example'     => 'my-wordpress-client-id',
				'type'        => 'text',
			),
			'client_secret'     => array(
				'title'       => __( 'Client Secret Key', 'daggerhart-openid-connect-generic' ),
				'description' => __( 'The secret your identity provider issued for this client. Once saved, it\'s never shown here.', 'daggerhart-openid-connect-generic' ),
				'type'        => 'text',
				'secret'      => true,
			),
			'scope'             => array(
				'title'       => __( 'OpenID Scope', 'daggerhart-openid-connect-generic' ),
				'description' => __( 'Space separated list of scopes this client should access.', 'daggerhart-openid-connect-generic' ),
				'example'     => 'email profile openid offline_access',
				'type'        => 'text',
			),
			'endpoint_login'    => array(
				'title'       => __( 'Login Endpoint URL', 'daggerhart-openid-connect-generic' ),
				'description' => __( 'Identify provider authorization endpoint.', 'daggerhart-openid-connect-generic' ),
				'example'     => 'https://example.com/oauth2/authorize',
				'type'        => 'text',
			),
			'endpoint_userinfo' => array(
				'title'       => __( 'Userinfo Endpoint URL', 'daggerhart-openid-connect-generic' ),
				'description' => __( 'Identify provider User information endpoint.', 'daggerhart-openid-connect-generic' ),
				'example'     => 'https://example.com/oauth2/UserInfo',
				'type'        => 'text',
			),
			'endpoint_token'    => array(
				'title'       => __( 'Token Validation Endpoint URL', 'daggerhart-openid-connect-generic' ),
				'description' => __( 'Identify provider token endpoint.', 'daggerhart-openid-connect-generic' ),
				'example'     => 'https://example.com/oauth2/token',
				'type'        => 'text',
			),
			'endpoint_end_session'    => array(
				'title'       => __( 'End Session Endpoint URL', 'daggerhart-openid-connect-generic' ),
				'description' => __( 'Identify provider logout endpoint.', 'daggerhart-openid-connect-generic' ),
				'example'     => 'https://example.com/oauth2/logout',
				'type'        => 'text',
			),
			'endpoint_jwks' => array(
				'title'       => __( 'JWKS URI', 'daggerhart-openid-connect-generic' ),
				'description' => __( 'Identity provider JWKS (JSON Web Key Set) endpoint for JWT signature verification. Usually found at /.well-known/jwks.json', 'daggerhart-openid-connect-generic' ),
				'example'     => 'https://example.com/.well-known/jwks.json',
				'type'        => 'text',
			),
			'issuer' => array(
				'title'       => __( 'Issuer', 'daggerhart-openid-connect-generic' ),
				'description' => __( 'Identity provider issuer URL for JWT validation. If not set, the issuer will be automatically derived from the Login Endpoint URL. Only configure this if your IDP uses a different issuer than the base URL of the login endpoint. For Microsoft Entra ID multitenant apps, use https://login.microsoftonline.com/{tenantid}/v2.0: {tenantid} is replaced with the tenant ID from each token.', 'daggerhart-openid-connect-generic' ),
				'example'     => 'https://example.com',
				'type'        => 'text',
			),
			'jwks_cache_ttl' => array(
				'title'       => __( 'JWKS Cache TTL (seconds)', 'daggerhart-openid-connect-generic' ),
				'description' => __( 'Time in seconds to cache JWKS keys when the identity provider\'s response has no Cache-Control max-age. Default: 3600 (1 hour)', 'daggerhart-openid-connect-generic' ),
				'example'     => 3600,
				'type'        => 'number',
			),
			'acr_values'    => array(
				'title'       => __( 'ACR values', 'daggerhart-openid-connect-generic' ),
				'description' => __( 'Use a specific defined authentication contract from the IDP - optional.', 'daggerhart-openid-connect-generic' ),
				'type'        => 'text',
			),
			'identity_key'     => array(
				'title'       => __( 'Username Key', 'daggerhart-openid-connect-generic' ),
				'description' => __( 'The claim used for the WordPress username of new users, and for matching existing users when Identify with User Name is on. The user\'s identity is always the sub claim.', 'daggerhart-openid-connect-generic' ),
				'example'     => 'preferred_username',
				'type'        => 'text',
			),
			'http_request_timeout'      => array(
				'title'       => __( 'HTTP Request Timeout', 'daggerhart-openid-connect-generic' ),
				'description' => __( 'Set the timeout for requests made to the IDP. Default value is 5.', 'daggerhart-openid-connect-generic' ),
				'example'     => 30,
				'type'        => 'text',
			),
			'enforce_privacy'   => array(
				'title'       => __( 'Enforce Privacy', 'daggerhart-openid-connect-generic' ),
				'label'       => __( 'Only show the site to logged in users', 'daggerhart-openid-connect-generic' ),
				'description' => __( 'A simple privacy option for sites with basic needs, not a security feature: don\'t rely on it to protect sensitive content. It doesn\'t cover uploaded files, WPGraphQL, or features other plugins offer to visitors who aren\'t logged in, such as forms. Sites that need more protection (or less) should use a dedicated plugin instead of this feature.', 'daggerhart-openid-connect-generic' ),
				'list_intro'  => __( 'For visitors who aren\'t logged in:', 'daggerhart-openid-connect-generic' ),
				'list'        => array(
					__( 'Pages and feeds send them to log in first.', 'daggerhart-openid-connect-generic' ),
					__( 'The REST API refuses their requests.', 'daggerhart-openid-connect-generic' ),
					__( 'They can\'t post comments, and pingbacks and trackbacks are turned off.', 'daggerhart-openid-connect-generic' ),
				),
				'type'        => 'checkbox',
			),
			'password_login'    => array(
				'title'       => __( 'Password Login', 'daggerhart-openid-connect-generic' ),
				'description' => __( 'Block password logins for some users, so they must log in with OpenID Connect. Application Passwords still work. Blocked users also can\'t reset their password, so new blocked users don\'t get the WordPress "set your password" email.', 'daggerhart-openid-connect-generic' ),
				'type'        => 'select',
				'options'     => array(
					''       => __( 'Allowed for everyone', 'daggerhart-openid-connect-generic' ),
					'linked' => __( 'Blocked for users linked to the identity provider', 'daggerhart-openid-connect-generic' ),
					'roles'  => __( 'Blocked except for the roles below', 'daggerhart-openid-connect-generic' ),
				),
				'section'     => 'authorization_settings',
			),
			'password_login_roles' => array(
				'title'       => __( 'Roles Allowed to Use a Password', 'daggerhart-openid-connect-generic' ),
				'description' => __( 'Used when Password Login is "Blocked except for the roles below". Roles added later are blocked until ticked here.', 'daggerhart-openid-connect-generic' ),
				'type'        => 'checkboxes',
				'options'     => array_map( 'translate_user_role', wp_roles()->get_names() ) + array(
					OpenID_Connect_Generic_Login_Form::NO_ROLE => __( 'Users with no role', 'daggerhart-openid-connect-generic' ),
				),
				'section'     => 'authorization_settings',
			),
			'alternate_redirect_uri'   => array(
				'title'       => __( 'Alternate Redirect URI', 'daggerhart-openid-connect-generic' ),
				'label'       => __( 'Use the alternate redirect URI', 'daggerhart-openid-connect-generic' ),
				'description' => __( 'Provide an alternative redirect route. Useful if your server is causing issues with the default admin-ajax method. You must flush rewrite rules after changing this setting. This can be done by saving the Permalinks settings page.', 'daggerhart-openid-connect-generic' ),
				'type'        => 'checkbox',
			),
			'nickname_key'     => array(
				'title'       => __( 'Nickname Key', 'daggerhart-openid-connect-generic' ),
				'description' => __( 'Where in the user claim array to find the user\'s nickname. Possible standard values: preferred_username, name, or sub.', 'daggerhart-openid-connect-generic' ),
				'example'     => 'preferred_username',
				'type'        => 'text',
			),
			'email_format'     => array(
				'title'       => __( 'Email Formatting', 'daggerhart-openid-connect-generic' ),
				'description' => __( 'String from which the user\'s email address is built. Specify "{email}" as long as the user claim contains an email claim.', 'daggerhart-openid-connect-generic' ),
				'example'     => '{email}',
				'type'        => 'text',
			),
			'displayname_format'     => array(
				'title'       => __( 'Display Name Formatting', 'daggerhart-openid-connect-generic' ),
				'description' => __( 'String from which the user\'s display name is built.', 'daggerhart-openid-connect-generic' ),
				'example'     => '{given_name} {family_name}',
				'type'        => 'text',
			),
			'identify_with_username'     => array(
				'title'       => __( 'Identify with User Name', 'daggerhart-openid-connect-generic' ),
				'label'       => __( 'Identify users by user name instead of email address', 'daggerhart-openid-connect-generic' ),
				'description' => __( 'If checked, the user\'s identity will be determined by the user name instead of the email address.', 'daggerhart-openid-connect-generic' ),
				'type'        => 'checkbox',
			),
			'state_time_limit'     => array(
				'title'       => __( 'State time limit', 'daggerhart-openid-connect-generic' ),
				'description' => __( 'State valid time in seconds. Defaults to 180', 'daggerhart-openid-connect-generic' ),
				'type'        => 'number',
			),
			'enable_pkce'   => array(
				'title'       => __( 'Use PKCE', 'daggerhart-openid-connect-generic' ),
				'label'       => __( 'Send a PKCE code challenge with each login', 'daggerhart-openid-connect-generic' ),
				'description' => __( 'Uses S256, as OAuth 2.0 security guidance recommends. Most IDPs support it. Turn it off only if your IDP rejects logins with it.', 'daggerhart-openid-connect-generic' ),
				'type'        => 'checkbox',
			),
			'token_refresh_enable'   => array(
				'title'       => __( 'Enable Refresh Token', 'daggerhart-openid-connect-generic' ),
				'label'       => __( 'Refresh access tokens', 'daggerhart-openid-connect-generic' ),
				'description' => __( 'If checked, support refresh tokens used to obtain access tokens from supported IDPs.', 'daggerhart-openid-connect-generic' ),
				'type'        => 'checkbox',
			),
			'no_sslverify'      => array(
				'title'       => __( 'Disable SSL Verify', 'daggerhart-openid-connect-generic' ),
				'label'       => __( 'Skip SSL certificate checks', 'daggerhart-openid-connect-generic' ),
				// translators: %1$s HTML tags for layout/styles (strong tag start with warning class), %2$s closing HTML tag for styles.
				'description' => sprintf( __( 'Do not require SSL verification during authorization. %1$sOnly works in local development (WP_DEBUG=true, WP_ENVIRONMENT_TYPE=local).%2$s This setting is automatically disabled in production. If you need this in production, fix your SSL certificates instead.', 'daggerhart-openid-connect-generic' ), '<br><strong class="oidc-warning">', '</strong>' ),
				'type'        => 'checkbox',
			),
			'allow_internal_idp'      => array(
				'title'       => __( 'Allow Internal IDP', 'daggerhart-openid-connect-generic' ),
				'label'       => __( 'Allow an identity provider on a private network', 'daggerhart-openid-connect-generic' ),
				// translators: %1$s HTML tags for layout/styles (strong tag start with warning class), %2$s closing HTML tag for styles.
				'description' => sprintf( __( 'Allow HTTP requests to internal/private network endpoints (localhost, 127.0.0.1, 10.x.x.x, 192.168.x.x, 172.16-31.x.x). %1$sOnly enable this for local development or corporate internal identity providers. Disabling SSRF protection can expose your server to security risks.%2$s', 'daggerhart-openid-connect-generic' ), '<br><strong class="oidc-warning">', '</strong>' ),
				'type'        => 'checkbox',
			),
			'link_existing_users'   => array(
				'title'       => __( 'Link Existing Users', 'daggerhart-openid-connect-generic' ),
				'label'       => __( 'Link to existing WordPress users', 'daggerhart-openid-connect-generic' ),
				'description' => __( 'If a WordPress account already exists with the same identity as a newly-authenticated user over OpenID Connect, login as that user instead of generating an error.', 'daggerhart-openid-connect-generic' ),
				'type'        => 'checkbox',
			),
			'link_unverified_users'   => array(
				'title'       => __( 'Link Users Without Verified Email', 'daggerhart-openid-connect-generic' ),
				'label'       => __( 'Link users whose email address isn\'t verified', 'daggerhart-openid-connect-generic' ),
				// translators: %1$s HTML tags for layout/styles (strong tag start with warning class), %2$s closing HTML tag for styles.
				'description' => sprintf( __( 'Allow Link Existing Users to link an account when the IDP does not confirm the email address is verified (for example, Microsoft Entra ID), or when Identify with User Name is checked. Accounts are never linked when the IDP says the email is not verified. %1$sOnly enable this if your IDP prevents people from using an email address or user name that belongs to someone else. Otherwise anyone at the IDP could log in as an existing WordPress user, including administrators.%2$s', 'daggerhart-openid-connect-generic' ), '<br><strong class="oidc-warning">', '</strong>' ),
				'type'        => 'checkbox',
			),
			'create_if_does_not_exist'   => array(
				'title'       => __( 'Create user if does not exist', 'daggerhart-openid-connect-generic' ),
				'label'       => __( 'Create a WordPress user for new identities', 'daggerhart-openid-connect-generic' ),
				'description' => __( 'If the user identity is not linked to an existing WordPress user, it is created. If this setting is not enabled, and if the user authenticates with an account which is not linked to an existing WordPress user, then the authentication will fail.', 'daggerhart-openid-connect-generic' ),
				'type'        => 'checkbox',
			),
			'redirect_user_back'   => array(
				'title'       => __( 'Redirect Back to Origin Page', 'daggerhart-openid-connect-generic' ),
				'label'       => __( 'Return users to the page they logged in from', 'daggerhart-openid-connect-generic' ),
				'description' => __( 'After a successful OpenID Connect authentication, this will redirect the user back to the page on which they clicked the OpenID Connect login button. This will cause the login process to proceed in a traditional WordPress fashion. For example, users logging in through the default wp-login.php page would end up on the WordPress Dashboard and users logging in through the WooCommerce "My Account" page would end up on their account page.', 'daggerhart-openid-connect-generic' ),
				'type'        => 'checkbox',
			),
			'backchannel_logout'   => array(
				'title'       => __( 'Back-Channel Logout', 'daggerhart-openid-connect-generic' ),
				'label'       => __( 'Log users out when the identity provider ends their session', 'daggerhart-openid-connect-generic' ),
				'description' => __( 'For example when they log out elsewhere or their account is disabled. Give the identity provider the Back-Channel Logout URL from the URLs tab.', 'daggerhart-openid-connect-generic' ),
				'type'        => 'checkbox',
				'section'     => 'session_settings',
			),
			'redirect_on_logout'   => array(
				'title'       => __( 'Redirect to the login screen when session is expired', 'daggerhart-openid-connect-generic' ),
				'label'       => __( 'Send users to the login page when their session expires', 'daggerhart-openid-connect-generic' ),
				'description' => __( 'When enabled, this will automatically redirect the user back to the WordPress login page if their access token has expired.', 'daggerhart-openid-connect-generic' ),
				'type'        => 'checkbox',
			),
			'enable_logging'    => array(
				'title'       => __( 'Enable Logging', 'daggerhart-openid-connect-generic' ),
				'label'       => __( 'Keep a debug log', 'daggerhart-openid-connect-generic' ),
				'description' => __( 'Very simple log messages for debugging purposes.', 'daggerhart-openid-connect-generic' ),
				'type'        => 'checkbox',
			),
			'log_limit'         => array(
				'title'       => __( 'Log Limit', 'daggerhart-openid-connect-generic' ),
				'description' => __( 'How many of the newest log entries to keep. Older entries are removed as new ones are added.', 'daggerhart-openid-connect-generic' ),
				'type'        => 'number',
			),
			'verbose_logging'   => array(
				'title'       => __( 'Verbose Logging', 'daggerhart-openid-connect-generic' ),
				'label'       => __( 'Also log routine events', 'daggerhart-openid-connect-generic' ),
				'description' => __( 'Adds an entry each time a login URL is built and for every token, token refresh and user info request. On a busy site these can fill the log and push out errors, so turn this on only while troubleshooting.', 'daggerhart-openid-connect-generic' ),
				'type'        => 'checkbox',
			),
		);

		// A setting an OIDC_* constant sets can't be changed here, so its field is disabled and says which constant sets it.
		foreach ( $fields as $key => $field ) {
			$constant = $this->settings->get_constant( $key );
			if ( null !== $constant ) {
				$fields[ $key ]['disabled'] = true;
				$fields[ $key ]['constant'] = $constant;
			}
		}

		return apply_filters( 'openid-connect-generic-settings-fields', $this->arrange_fields( $fields ) );
	}

	/**
	 * Get the settings section each of the plugin's settings is shown in, in the order they're shown.
	 *
	 * A setting listed here that the plugin doesn't have is skipped.
	 *
	 * @return array<string, string[]> Section ID => setting keys.
	 */
	public function get_field_layout() {
		return array(
			'client_settings'        => array( 'client_id', 'client_secret', 'scope', 'acr_values' ),
			'endpoint_settings'      => array( 'endpoint_login', 'endpoint_token', 'endpoint_userinfo', 'endpoint_end_session', 'endpoint_jwks', 'issuer', 'jwks_cache_ttl', 'alternate_redirect_uri' ),
			'login_settings'         => array( 'login_type', 'login_button_text', 'login_button_icon', 'woocommerce_login', 'password_login', 'password_login_roles' ),
			'user_settings'          => array( 'identity_key', 'identify_with_username', 'link_existing_users', 'link_unverified_users', 'create_if_does_not_exist' ),
			'profile_settings'       => array( 'nickname_key', 'email_format', 'displayname_format' ),
			'session_settings'       => array( 'redirect_user_back', 'token_refresh_enable', 'redirect_on_logout', 'backchannel_logout' ),
			'authorization_settings' => array( 'enforce_privacy' ),
			'advanced_settings'      => array( 'http_request_timeout', 'state_time_limit', 'enable_pkce' ),
			'development_settings'   => array( 'no_sslverify', 'allow_internal_idp' ),
			'log_settings'           => array( 'enable_logging', 'log_limit', 'verbose_logging' ),
		);
	}

	/**
	 * Put the settings in the section and order get_field_layout() gives them.
	 *
	 * Settings it doesn't list keep their own section and come after the rest.
	 *
	 * @param array $fields The settings fields, keyed by setting.
	 *
	 * @return array
	 */
	private function arrange_fields( $fields ) {
		$arranged = array();

		foreach ( $this->get_field_layout() as $section => $keys ) {
			foreach ( $keys as $key ) {
				if ( isset( $fields[ $key ] ) ) {
					$arranged[ $key ]            = $fields[ $key ];
					$arranged[ $key ]['section'] = $section;
				}
			}
		}

		return $arranged + $fields;
	}

	/**
	 * Sanitization callback for settings/option page.
	 *
	 * @param array $input The submitted settings values.
	 *
	 * @return array
	 */
	public function sanitize_settings( $input ) {
		$options = array();

		// Loop through settings fields to control what we're saving.
		foreach ( $this->settings_fields as $key => $field ) {
			if ( 'checkboxes' === $field['type'] ) {
				// Only keep values offered by the field. Unticked checkboxes are not submitted.
				$options[ $key ] = isset( $input[ $key ] ) && is_array( $input[ $key ] )
					? array_values( array_intersect( $input[ $key ], array_keys( $field['options'] ?? array() ) ) )
					: array();
			} elseif ( ! empty( $field['secret'] ) && isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ) {
				// Text sanitizing would change characters such as "%" and "<", and break logins without a warning.
				$options[ $key ] = trim( (string) $input[ $key ] );
			} elseif ( isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ) {
				$options[ $key ] = sanitize_text_field( trim( $input[ $key ] ) );
			} else {
				$options[ $key ] = '';
			}

			// The page never contains a saved secret, so an empty field means it wasn't changed.
			if ( ! empty( $field['secret'] ) && '' === $options[ $key ] && 'keep' === ( $input[ $key . self::SECRET_ACTION_SUFFIX ] ?? '' ) ) {
				$options[ $key ] = $this->settings->get_stored_values()[ $key ] ?? '';
			}
		}

		// Settings set by a constant aren't submitted, or are submitted with the constant's value.
		return $this->settings->keep_stored_values_for_constants( $options );
	}

	/**
	 * Get the tabs of the settings page, and the settings sections each one shows.
	 *
	 * Sections added to the page by other code each get a tab of their own.
	 *
	 * @return array Tab ID => array( 'title' => string, 'sections' => string[] ).
	 */
	public function get_tabs() {
		global $wp_settings_sections;

		$tabs = array(
			'connection' => array(
				'title'    => __( 'Connection', 'daggerhart-openid-connect-generic' ),
				'sections' => array( 'client_settings', 'endpoint_settings' ),
			),
			'urls'       => array(
				'title'    => __( 'URLs', 'daggerhart-openid-connect-generic' ),
				'sections' => array( 'url_settings' ),
			),
			'login'      => array(
				'title'    => __( 'Login', 'daggerhart-openid-connect-generic' ),
				'sections' => array( 'login_settings' ),
			),
			'users'      => array(
				'title'    => __( 'Users', 'daggerhart-openid-connect-generic' ),
				'sections' => array( 'user_settings', 'profile_settings', 'session_settings' ),
			),
			'privacy'    => array(
				'title'    => __( 'Site Privacy', 'daggerhart-openid-connect-generic' ),
				'sections' => array( 'authorization_settings' ),
			),
			'advanced'   => array(
				'title'    => __( 'Advanced', 'daggerhart-openid-connect-generic' ),
				'sections' => array( 'advanced_settings', 'development_settings' ),
			),
			'logs'       => array(
				'title'    => __( 'Logs', 'daggerhart-openid-connect-generic' ),
				'sections' => array( 'log_settings' ),
			),
		);

		$known_sections = array_merge( ...array_values( wp_list_pluck( $tabs, 'sections' ) ) );
		$page_sections  = isset( $wp_settings_sections[ $this->options_page_name ] ) ? (array) $wp_settings_sections[ $this->options_page_name ] : array();
		foreach ( $page_sections as $section_id => $section ) {
			if ( ! in_array( $section_id, $known_sections, true ) ) {
				// Prefixed, so a section can never replace one of the tabs above and leave its settings out of the form.
				$tabs[ 'section-' . sanitize_key( $section_id ) ] = array(
					'title'    => ! empty( $section['title'] ) ? $section['title'] : $section_id,
					'sections' => array( $section_id ),
				);
			}
		}

		return $tabs;
	}

	/**
	 * Output the options/settings page.
	 *
	 * Every tab is part of one form, because saving clears any setting that isn't submitted.
	 *
	 * @return void
	 */
	public function settings_page() {
		$show_discovery_import = $this->show_discovery_import();

		// Handle discovery form submission before any output.
		$discovery_submitted = $show_discovery_import && $this->handle_discovery_import();

		wp_enqueue_style( 'daggerhart-openid-connect-generic-admin-settings', plugin_dir_url( __DIR__ ) . 'assets/css/admin-settings.css', array(), OpenID_Connect_Generic::VERSION, 'all' );
		wp_enqueue_script( 'daggerhart-openid-connect-generic-admin-settings', plugin_dir_url( __DIR__ ) . 'assets/js/admin-settings.js', array(), OpenID_Connect_Generic::VERSION, true );
		$page_nav = OpenID_Connect_Generic::container()->get( \OpenIdConnectGeneric\Admin\PageNav::class );
		$page_nav->enqueueStyle();

		$tabs = $this->get_tabs();

		?>
		<div class="wrap oidc-settings">
			<h1><?php esc_html_e( 'OpenID Connect Client - Settings', 'daggerhart-openid-connect-generic' ); ?></h1>
			<?php
			$page_nav->display( 'settings' );

			// WordPress prints its settings notices before this page runs, so print the import's own.
			if ( $discovery_submitted ) {
				settings_errors( 'openid-connect-generic' );
			}
			?>

			<nav class="nav-tab-wrapper oidc-tabs" aria-label="<?php esc_attr_e( 'Settings sections', 'daggerhart-openid-connect-generic' ); ?>">
				<?php foreach ( $tabs as $tab_id => $tab ) : ?>
					<a href="#<?php print esc_attr( $tab_id ); ?>" class="nav-tab" data-oidc-tab="<?php print esc_attr( $tab_id ); ?>"><?php print esc_html( $tab['title'] ); ?></a>
				<?php endforeach; ?>
			</nav>

			<div class="oidc-tab-panel" data-oidc-tab-panel="connection">
				<?php
				// Outside the settings form: the discovery import is a form of its own, and the Redirect URI is never saved.
				if ( $show_discovery_import ) {
					$this->render_discovery_form();
				}
				$this->render_redirect_uri();
				?>
			</div>

			<form method="post" action="options.php" class="oidc-settings-form">
				<?php
				settings_fields( $this->settings_field_group );

				// Saving clears any setting that isn't submitted, so hidden ones are kept here.
				foreach ( $this->settings_fields as $key => $field ) {
					if ( ! empty( $field['hidden'] ) && ! empty( $field['secret'] ) ) {
						$this->do_keep_secret_input( $field );
					} elseif ( ! empty( $field['hidden'] ) ) {
						?>
						<input type="hidden" name="<?php print esc_attr( $field['name'] ); ?>" value="<?php print esc_attr( (string) $this->settings->{ $key } ); ?>">
						<?php
					}
				}

				foreach ( $tabs as $tab_id => $tab ) {
					?>
					<div class="oidc-tab-panel" id="oidc-tab-<?php print esc_attr( $tab_id ); ?>" data-oidc-tab-panel="<?php print esc_attr( $tab_id ); ?>">
						<?php
						if ( 'login' === $tab_id ) {
							print '<div class="oidc-login-settings"><div class="oidc-login-settings-fields">';
						}

						foreach ( $tab['sections'] as $section_id ) {
							$this->do_settings_section( $section_id );
						}

						if ( 'login' === $tab_id ) {
							?>
							<p class="description">
								<strong><?php esc_html_e( 'Login Button Shortcode', 'daggerhart-openid-connect-generic' ); ?></strong>
								<code>[openid_connect_generic_login_button]</code>
								<br>
								<?php
								printf(
									/* translators: %s: the shortcode attribute that shows the login button to logged in users. */
									esc_html__( 'Shown only to logged out visitors. Add %s to show it to logged in users too.', 'daggerhart-openid-connect-generic' ),
									'<code>show_to="everyone"</code>'
								);
								?>
							</p>
							<p class="description">
								<strong><?php esc_html_e( 'Authentication URL Shortcode', 'daggerhart-openid-connect-generic' ); ?></strong>
								<code>[openid_connect_generic_auth_url]</code>
							</p>
							</div>
							<?php
							$this->render_login_preview();
							print '</div>';
						}

						if ( 'logs' === $tab_id ) {
							?>
							<p>
								<a class="button" href="<?php print esc_url( \OpenIdConnectGeneric\Admin\LogsPage::url() ); ?>"><?php esc_html_e( 'View Logs', 'daggerhart-openid-connect-generic' ); ?></a>
							</p>
							<?php
						}
						?>
					</div>
					<?php
				}

				submit_button();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * Output one settings section of this page, as do_settings_sections() does for every section.
	 *
	 * @param string $section_id The settings section ID.
	 *
	 * @return void
	 */
	private function do_settings_section( $section_id ) {
		global $wp_settings_sections;

		if ( empty( $wp_settings_sections[ $this->options_page_name ][ $section_id ] ) ) {
			return;
		}

		$section = $wp_settings_sections[ $this->options_page_name ][ $section_id ];

		if ( ! empty( $section['title'] ) ) {
			print '<h2>' . esc_html( $section['title'] ) . '</h2>';
		}

		if ( ! empty( $section['callback'] ) ) {
			call_user_func( $section['callback'], $section );
		}

		print '<table class="form-table" role="presentation">';
		do_settings_fields( $this->options_page_name, $section_id );
		print '</table>';
	}

	/**
	 * Output the login button preview.
	 *
	 * It shows the real pages in a frame, with the login button settings from the form before they are saved.
	 *
	 * @return void
	 */
	private function render_login_preview() {
		$views = array(
			'login'     => __( 'Login page', 'daggerhart-openid-connect-generic' ),
			'myaccount' => __( 'WooCommerce My Account', 'daggerhart-openid-connect-generic' ),
			'shortcode' => __( 'Shortcode', 'daggerhart-openid-connect-generic' ),
		);

		$urls = array();
		foreach ( array_keys( $views ) as $view ) {
			$url = OpenID_Connect_Generic_Login_Preview::get_url( $view );
			if ( empty( $url ) ) {
				unset( $views[ $view ] );
				continue;
			}
			$urls[ $view ] = $url;
		}

		$myaccount_note = __( 'My Account as a logged out visitor sees it, in your theme. Checkout\'s Returning customer form shows the button the same way.', 'daggerhart-openid-connect-generic' );

		// Notes for each view, by the setting that decides what it shows.
		$notes = array(
			'login'     => array(
				'button'    => __( 'The button is shown above the login form.', 'daggerhart-openid-connect-generic' ),
				'auto'      => __( 'Auto Login sends visitors straight to the identity provider. This is the page they see after logging out.', 'daggerhart-openid-connect-generic' ),
				'shortcode' => __( 'Shortcode Only leaves the login page unchanged.', 'daggerhart-openid-connect-generic' ),
			),
			'myaccount' => array(
				''      => __( 'My Account is left unchanged.', 'daggerhart-openid-connect-generic' ),
				'start' => $myaccount_note,
				'end'   => $myaccount_note,
				'auto'  => __( 'Auto Login sends visitors straight to the identity provider, so they never see this form.', 'daggerhart-openid-connect-generic' ),
			),
			'shortcode' => array(
				'' => __( 'The shortcode\'s button, styled by your theme.', 'daggerhart-openid-connect-generic' ),
			),
			'no_dark'   => __( 'This page has no dark mode.', 'daggerhart-openid-connect-generic' ),
			'auto'      => __( 'Sent straight to the identity provider', 'daggerhart-openid-connect-generic' ),
		);
		?>
		<div class="postbox oidc-login-preview" data-oidc-preview-urls="<?php print esc_attr( wp_json_encode( $urls ) ); ?>" data-oidc-preview-notes="<?php print esc_attr( wp_json_encode( $notes ) ); ?>" data-oidc-preview-settings-var="<?php print esc_attr( OpenID_Connect_Generic_Login_Preview::SETTINGS_QUERY_VAR ); ?>">
			<div class="postbox-header">
				<h2><?php esc_html_e( 'Preview', 'daggerhart-openid-connect-generic' ); ?></h2>
			</div>
			<div class="oidc-login-preview-toolbar">
				<span class="button-group" role="group" aria-label="<?php esc_attr_e( 'Page to preview', 'daggerhart-openid-connect-generic' ); ?>">
					<?php foreach ( $views as $view => $label ) : ?>
						<button type="button" class="button" data-oidc-preview-view="<?php print esc_attr( $view ); ?>" aria-pressed="false"><?php print esc_html( $label ); ?></button>
					<?php endforeach; ?>
				</span>
				<span class="button-group" role="group" aria-label="<?php esc_attr_e( 'Colour scheme', 'daggerhart-openid-connect-generic' ); ?>">
					<button type="button" class="button" data-oidc-preview-scheme="light" aria-pressed="false"><?php esc_html_e( 'Light', 'daggerhart-openid-connect-generic' ); ?></button>
					<button type="button" class="button" data-oidc-preview-scheme="dark" aria-pressed="false"><?php esc_html_e( 'Dark', 'daggerhart-openid-connect-generic' ); ?></button>
				</span>
			</div>
			<div class="oidc-login-preview-frame">
				<?php // No scripts in the preview, so it can't take focus or act on the page. Same origin keeps the admin's cookie for the nonce check. ?>
				<iframe title="<?php esc_attr_e( 'Login button preview', 'daggerhart-openid-connect-generic' ); ?>" loading="lazy" tabindex="-1" sandbox="allow-same-origin"></iframe>
				<div class="oidc-login-preview-auto" hidden>
					<span class="dashicons dashicons-migrate" aria-hidden="true"></span>
					<strong></strong>
					<p></p>
				</div>
			</div>
			<p class="description oidc-login-preview-note"></p>
		</div>
		<?php
	}

	/**
	 * Output a standard text field.
	 *
	 * @param array $field The settings field definition array.
	 *
	 * @return void
	 */
	public function do_text_field( $field ) {
		if ( ! empty( $field['secret'] ) ) {
			$this->do_secret_field( $field );
			return;
		}
		?>
		<input type="<?php print esc_attr( $field['type'] ); ?>"
			id="<?php print esc_attr( $field['key'] ); ?>"
			class="large-text<?php echo ( ! empty( $field['disabled'] ) && boolval( $field['disabled'] ) === true ) ? ' disabled' : ''; ?>"
			name="<?php print esc_attr( $field['name'] ); ?>"
			<?php echo ( ! empty( $field['disabled'] ) && boolval( $field['disabled'] ) === true ) ? ' disabled' : ''; ?>
			value="<?php print esc_attr( $this->settings->{ $field['key'] } ); ?>">
		<?php
		$this->do_field_description( $field );
	}

	/**
	 * Output a field to set, replace or remove a secret, such as the Client Secret.
	 *
	 * The secret itself is never printed in the page, not even hidden, so nobody can read it there.
	 * The reveal button shows what is being entered, and only appears once something is.
	 * Password managers are told to leave it alone, so they don't offer to fill it in or save it as a login.
	 *
	 * @param array $field The settings field definition array.
	 *
	 * @return void
	 */
	public function do_secret_field( $field ) {
		if ( ! empty( $field['disabled'] ) && boolval( $field['disabled'] ) === true ) {
			// Show dots so it's clear a secret is set, using a stand-in rather than the secret.
			$is_set = '' !== (string) $this->settings->{ $field['key'] };
			?>
			<input type="password"
				id="<?php print esc_attr( $field['key'] ); ?>"
				class="large-text disabled"
				disabled
				autocomplete="off"
				aria-describedby="<?php print esc_attr( $field['key'] ); ?>-status"
				value="<?php print $is_set ? 'secret' : ''; ?>">
			<?php
			$this->do_secret_status( $field );
			// A disabled field isn't submitted, which must not clear a secret stored in the database.
			$this->do_keep_secret_input( $field );
			$this->do_field_description( $field );
			return;
		}
		?>
		<span class="oidc-field-with-button">
			<input type="password"
				id="<?php print esc_attr( $field['key'] ); ?>"
				class="large-text"
				name="<?php print esc_attr( $field['name'] ); ?>"
				autocomplete="new-password"
				data-1p-ignore="true"
				data-lpignore="true"
				data-bwignore="true"
				data-form-type="other"
				spellcheck="false"
				aria-describedby="<?php print esc_attr( $field['key'] ); ?>-status"
				value="">
			<button type="button"
				class="button oidc-secret-toggle"
				aria-controls="<?php print esc_attr( $field['key'] ); ?>"
				aria-pressed="false"
				aria-label="<?php esc_attr_e( 'Show what you entered', 'daggerhart-openid-connect-generic' ); ?>"
				data-label-show="<?php esc_attr_e( 'Show what you entered', 'daggerhart-openid-connect-generic' ); ?>"
				data-label-hide="<?php esc_attr_e( 'Hide what you entered', 'daggerhart-openid-connect-generic' ); ?>"
				hidden>
				<span class="dashicons dashicons-visibility" aria-hidden="true"></span>
			</button>
		</span>
		<?php
		$this->do_secret_status( $field );
		$this->do_keep_secret_input( $field );

		if ( '' !== (string) ( $this->settings->get_stored_values()[ $field['key'] ] ?? '' ) ) {
			?>
			<p>
				<label>
					<input type="checkbox" name="<?php print esc_attr( $this->get_secret_action_name( $field ) ); ?>" value="remove">
					<?php esc_html_e( 'Remove the saved secret', 'daggerhart-openid-connect-generic' ); ?>
				</label>
			</p>
			<?php
		}

		$this->do_field_description( $field );
	}

	/**
	 * Output whether a secret is set, with enough of it to tell which one it is.
	 *
	 * @param array $field The settings field definition array.
	 *
	 * @return void
	 */
	private function do_secret_status( $field ) {
		$hint = $this->get_secret_hint( (string) $this->settings->{ $field['key'] } );
		?>
		<p class="description" id="<?php print esc_attr( $field['key'] ); ?>-status">
			<strong><?php print esc_html( $hint ); ?></strong>
			<?php
			if ( empty( $field['disabled'] ) && '' !== (string) $this->settings->{ $field['key'] } ) {
				esc_html_e( 'Leave the field empty to keep it, or enter a new secret to replace it.', 'daggerhart-openid-connect-generic' );
			}
			?>
		</p>
		<?php
	}

	/**
	 * Describe a secret without giving it away.
	 *
	 * The last characters are left out of short secrets, where they would be too much of it.
	 *
	 * @param string $secret The secret.
	 *
	 * @return string
	 */
	private function get_secret_hint( $secret ) {
		$length = mb_strlen( $secret );

		if ( 0 === $length ) {
			return __( 'Not set.', 'daggerhart-openid-connect-generic' );
		}

		if ( $length < self::SECRET_HINT_MIN_LENGTH ) {
			return sprintf(
				/* translators: %d: number of characters in the secret */
				_n( 'Set: %d character.', 'Set: %d characters.', $length, 'daggerhart-openid-connect-generic' ),
				$length
			);
		}

		return sprintf(
			/* translators: 1: number of characters in the secret, 2: its last four characters */
			_n( 'Set: %1$d character, ends in …%2$s', 'Set: %1$d characters, ends in …%2$s', $length, 'daggerhart-openid-connect-generic' ),
			$length,
			mb_substr( $secret, -4 )
		);
	}

	/**
	 * Output the hidden input that tells an unchanged secret apart from one other code clears on purpose.
	 *
	 * @param array $field The settings field definition array.
	 *
	 * @return void
	 */
	private function do_keep_secret_input( $field ) {
		?>
		<input type="hidden" name="<?php print esc_attr( $this->get_secret_action_name( $field ) ); ?>" value="keep">
		<?php
	}

	/**
	 * Get the name of the inputs that say whether to keep or remove a saved secret.
	 *
	 * @param array $field The settings field definition array.
	 *
	 * @return string
	 */
	private function get_secret_action_name( $field ) {
		return $this->settings->get_option_name() . '[' . $field['key'] . self::SECRET_ACTION_SUFFIX . ']';
	}

	/**
	 * Output a checkbox for a boolean setting.
	 *  - hidden field is default value so we don't have to check isset() on save.
	 *
	 * @param array $field The settings field definition array.
	 *
	 * @return void
	 */
	public function do_checkbox( $field ) {
		$hidden_value = 0;
		if ( ! empty( $field['disabled'] ) && boolval( $field['disabled'] ) === true ) {
			$hidden_value = intval( $this->settings->{ $field['key'] } );
		}
		?>
		<input type="hidden" name="<?php print esc_attr( $field['name'] ); ?>" value="<?php print esc_attr( strval( $hidden_value ) ); ?>">
		<label for="<?php print esc_attr( $field['key'] ); ?>">
			<input type="checkbox"
				id="<?php print esc_attr( $field['key'] ); ?>"
				name="<?php print esc_attr( $field['name'] ); ?>"
				<?php echo ( ! empty( $field['disabled'] ) && boolval( $field['disabled'] ) === true ) ? ' disabled="disabled"' : ''; ?>
				value="1"
				<?php checked( $this->settings->{ $field['key'] }, 1 ); ?>>
			<?php print esc_html( $field['label'] ?? '' ); ?>
		</label>
		<?php
		$this->do_field_description( $field );
	}

	/**
	 * Output a select control.
	 *
	 * @param array $field The settings field definition array.
	 *
	 * @return void
	 */
	public function do_select( $field ) {
		$current_value = isset( $this->settings->{ $field['key'] } ) ? $this->settings->{ $field['key'] } : '';
		?>
		<select
			id="<?php print esc_attr( $field['key'] ); ?>"
			name="<?php print esc_attr( $field['name'] ); ?>"
			<?php echo ( ! empty( $field['disabled'] ) && boolval( $field['disabled'] ) === true ) ? ' disabled' : ''; ?>
			>
			<?php foreach ( $field['options'] as $value => $text ) : ?>
				<option value="<?php print esc_attr( $value ); ?>" <?php selected( $value, $current_value ); ?>><?php print esc_html( $text ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
		$this->do_field_description( $field );
	}

	/**
	 * Output a list of checkboxes, saved as an array of the ticked values.
	 *
	 * @param array $field The settings field definition array.
	 *
	 * @return void
	 */
	public function do_checkboxes( $field ) {
		$current_values = (array) $this->settings->{ $field['key'] };
		?>
		<fieldset>
			<legend class="screen-reader-text"><span><?php print esc_html( $field['title'] ); ?></span></legend>
			<?php foreach ( $field['options'] as $value => $text ) : ?>
				<label>
					<input type="checkbox"
						name="<?php print esc_attr( $field['name'] ); ?>[]"
						value="<?php print esc_attr( $value ); ?>"
						<?php checked( in_array( $value, $current_values, true ) ); ?>
						<?php disabled( ! empty( $field['disabled'] ) ); ?>>
					<?php print esc_html( $text ); ?>
				</label><br>
			<?php endforeach; ?>
		</fieldset>
		<?php
		$this->do_field_description( $field );
	}

	/**
	 * Output the field description, and example if present.
	 *
	 * A field's optional 'list' of plain text items is shown as a list after the description, below its optional plain text 'list_intro'; other items are skipped.
	 *
	 * @param array $field The settings field definition array.
	 *
	 * @return void
	 */
	public function do_field_description( $field ) {
		?>
		<p class="description">
			<?php print wp_kses_post( $field['description'] ); ?>
			<?php if ( isset( $field['example'] ) ) : ?>
				<br/><strong><?php esc_html_e( 'Example', 'daggerhart-openid-connect-generic' ); ?>: </strong>
				<code><?php print esc_html( $field['example'] ); ?></code>
			<?php endif; ?>
			<?php if ( ! empty( $field['constant'] ) ) : ?>
				<br/><strong class="oidc-constant">
					<?php
					print wp_kses_post(
						sprintf(
							// translators: %s is the name of a PHP constant, such as OIDC_CLIENT_ID.
							esc_html__( 'Set by the %s constant.', 'daggerhart-openid-connect-generic' ),
							'<code>' . esc_html( $field['constant'] ) . '</code>'
						)
					);
					?>
				</strong>
			<?php endif; ?>
		</p>
		<?php if ( ! empty( $field['list'] ) && is_array( $field['list'] ) ) : ?>
			<?php if ( ! empty( $field['list_intro'] ) && is_scalar( $field['list_intro'] ) ) : ?>
				<p class="description"><?php print esc_html( (string) $field['list_intro'] ); ?></p>
			<?php endif; ?>
			<ul class="description openid-connect-generic--field-list">
				<?php foreach ( $field['list'] as $item ) : ?>
					<?php if ( is_scalar( $item ) ) : ?>
						<li><?php print esc_html( (string) $item ); ?></li>
					<?php endif; ?>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<?php
	}

	/**
	 * Output the 'Login' plugin setting section description.
	 *
	 * @return void
	 */
	public function login_settings_description() {
		esc_html_e( 'How people log in, and how the login button looks.', 'daggerhart-openid-connect-generic' );
	}

	/**
	 * Output the 'Client' plugin setting section description.
	 *
	 * @return void
	 */
	public function client_settings_description() {
		esc_html_e( 'The details your identity provider gave this site when you registered it.', 'daggerhart-openid-connect-generic' );
	}

	/**
	 * Output the 'Linking Users' plugin setting section description.
	 *
	 * @return void
	 */
	public function user_settings_description() {
		esc_html_e( 'How identity provider accounts are matched to WordPress users, or created.', 'daggerhart-openid-connect-generic' );
	}

	/**
	 * Output the 'Endpoints' plugin setting section description.
	 *
	 * @return void
	 */
	public function endpoint_settings_description() {
		if ( $this->show_discovery_import() ) {
			esc_html_e( 'Where to reach your identity provider. Importing a discovery document fills these in.', 'daggerhart-openid-connect-generic' );
		} else {
			esc_html_e( 'Where to reach your identity provider.', 'daggerhart-openid-connect-generic' );
		}
	}

	/**
	 * Whether the settings page offers to import settings from a discovery document.
	 *
	 * Sites that set their endpoints with OIDC_* constants, or don't want admins changing them,
	 * can hide it by defining OIDC_HIDE_DISCOVERY_IMPORT as true, or with the
	 * 'openid-connect-generic-show-discovery-import' filter.
	 *
	 * @return bool
	 */
	public function show_discovery_import() {
		$show = ! ( defined( 'OIDC_HIDE_DISCOVERY_IMPORT' ) && boolval( constant( 'OIDC_HIDE_DISCOVERY_IMPORT' ) ) );

		/**
		 * Filter whether the settings page offers the discovery document import.
		 *
		 * @param bool $show True to show the import, false to hide it.
		 */
		return (bool) apply_filters( 'openid-connect-generic-show-discovery-import', $show );
	}

	/**
	 * Output the 'Advanced' plugin setting section description.
	 *
	 * @return void
	 */
	public function advanced_settings_description() {
		esc_html_e( 'Most sites can leave these as they are.', 'daggerhart-openid-connect-generic' );
	}

	/**
	 * Output the 'Development' plugin setting section description.
	 *
	 * @return void
	 */
	public function development_settings_description() {
		?>
		<div class="notice notice-warning inline">
			<p><?php esc_html_e( 'These settings are for local development only. Each one turns off a security check, so leave them off on a live site.', 'daggerhart-openid-connect-generic' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Output the 'Profile' plugin setting section description.
	 *
	 * @return void
	 */
	public function profile_settings_description() {
		esc_html_e( 'How details from the identity provider fill in the WordPress profile.', 'daggerhart-openid-connect-generic' );
	}

	/**
	 * Output the 'Sessions' plugin setting section description.
	 *
	 * @return void
	 */
	public function session_settings_description() {
		esc_html_e( 'Where users go after logging in, and how their sessions end.', 'daggerhart-openid-connect-generic' );
	}

	/**
	 * Output the 'Site Privacy' plugin setting section description.
	 *
	 * @return void
	 */
	public function authorization_settings_description() {
		esc_html_e( 'Who can see the site.', 'daggerhart-openid-connect-generic' );
	}

	/**
	 * Output the 'URLs' plugin setting section description.
	 *
	 * @return void
	 */
	public function url_settings_description() {
		esc_html_e( 'Addresses to give your identity provider, and to link to.', 'daggerhart-openid-connect-generic' );
	}

	/**
	 * Output the 'Log Settings' plugin setting section description.
	 *
	 * @return void
	 */
	public function log_settings_description() {
		esc_html_e( 'Log information about login attempts through OpenID Connect Generic.', 'daggerhart-openid-connect-generic' );
	}

	/**
	 * Fetch OpenID Connect discovery document from provider.
	 *
	 * @param string $discovery_url The discovery document URL (.well-known/openid-configuration).
	 *
	 * @return array|WP_Error Array of discovery data on success, WP_Error on failure.
	 */
	private function fetch_discovery_document( $discovery_url ) {
		// Validate URL is provided.
		if ( empty( $discovery_url ) ) {
			return new WP_Error(
				'empty-discovery-url',
				__( 'Please enter a discovery URL.', 'daggerhart-openid-connect-generic' )
			);
		}

		// Validate HTTPS in production.
		$parsed_url = wp_parse_url( $discovery_url );
		if ( ! $parsed_url || ! isset( $parsed_url['scheme'] ) ) {
			return new WP_Error(
				'invalid-discovery-url',
				__( 'Invalid discovery URL format.', 'daggerhart-openid-connect-generic' )
			);
		}

		// Require HTTPS except in local development.
		$is_local_dev = defined( 'WP_DEBUG' ) && WP_DEBUG === true &&
			( ! defined( 'WP_ENVIRONMENT_TYPE' ) || WP_ENVIRONMENT_TYPE === 'local' );

		if ( 'https' !== $parsed_url['scheme'] && ! $is_local_dev ) {
			return new WP_Error(
				'discovery-url-not-https',
				__( 'Discovery URL must use HTTPS in production environments.', 'daggerhart-openid-connect-generic' )
			);
		}

		// Fetch discovery document.
		$response = $this->http_get(
			$discovery_url,
			array(
				'timeout' => 10,
				'headers' => array(
					'Accept' => 'application/json',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'discovery-fetch-failed',
				sprintf(
					/* translators: %s: error message */
					__( 'Failed to fetch discovery document: %s', 'daggerhart-openid-connect-generic' ),
					$response->get_error_message()
				)
			);
		}

		$response_code = wp_remote_retrieve_response_code( $response );
		if ( 200 !== $response_code ) {
			return new WP_Error(
				'discovery-fetch-failed',
				sprintf(
					/* translators: %d: HTTP status code */
					__( 'Discovery document request returned HTTP %d.', 'daggerhart-openid-connect-generic' ),
					$response_code
				)
			);
		}

		// Parse JSON response.
		$body = wp_remote_retrieve_body( $response );
		$discovery = json_decode( $body, true );

		if ( null === $discovery || ! is_array( $discovery ) ) {
			return new WP_Error(
				'discovery-invalid-json',
				__( 'Discovery document is not valid JSON.', 'daggerhart-openid-connect-generic' )
			);
		}

		// Validate required fields are present.
		$required_fields = array( 'authorization_endpoint', 'token_endpoint', 'jwks_uri' );
		$missing_fields = array();

		foreach ( $required_fields as $field ) {
			if ( ! isset( $discovery[ $field ] ) || empty( $discovery[ $field ] ) ) {
				$missing_fields[] = $field;
			}
		}

		if ( ! empty( $missing_fields ) ) {
			return new WP_Error(
				'discovery-missing-fields',
				sprintf(
					/* translators: %s: comma-separated list of missing fields */
					__( 'Discovery document is missing required fields: %s', 'daggerhart-openid-connect-generic' ),
					implode( ', ', $missing_fields )
				)
			);
		}

		return $discovery;
	}

	/**
	 * Populate plugin settings from discovery document.
	 *
	 * Maps discovery document fields to plugin setting keys.
	 * Does not save to database - only updates in-memory values.
	 *
	 * A setting an OIDC_* constant sets is left alone, because its field can't be changed or saved.
	 *
	 * @param array $discovery The discovery document data.
	 *
	 * @return array{populated: string[], skipped: string[]} The setting keys that were populated, and the
	 *                                                         constants of those the document had a value for but were left alone.
	 */
	private function populate_settings_from_discovery( $discovery ) {
		$skipped          = array();
		$populated_fields = array();

		// Map discovery fields to plugin settings.
		$field_mapping = array(
			'authorization_endpoint' => 'endpoint_login',
			'token_endpoint'         => 'endpoint_token',
			'userinfo_endpoint'      => 'endpoint_userinfo',
			'jwks_uri'               => 'endpoint_jwks',
			'issuer'                 => 'issuer',
			'end_session_endpoint'   => 'endpoint_end_session',
		);

		foreach ( $field_mapping as $discovery_key => $setting_key ) {
			if ( isset( $discovery[ $discovery_key ] ) && ! empty( $discovery[ $discovery_key ] ) ) {
				$constant = $this->settings->get_constant( $setting_key );
				if ( null !== $constant ) {
					$skipped[] = $constant;
					continue;
				}
				// Update the setting value (not saved yet).
				$this->settings->{ $setting_key } = $discovery[ $discovery_key ];
				$populated_fields[] = $setting_key;
			}
		}

		return array(
			'populated' => $populated_fields,
			'skipped'   => $skipped,
		);
	}

	/**
	 * Handle discovery document import form submission.
	 *
	 * Checks if the discovery form was submitted, validates it,
	 * fetches the discovery document, and populates settings.
	 *
	 * @return bool Whether the import form was submitted.
	 */
	private function handle_discovery_import() {
		// Check if discovery form was submitted.
		if ( ! isset( $_POST['oidc_discovery_submit'] ) ) {
			return false;
		}

		// Verify nonce.
		if (
			! isset( $_POST['oidc_discovery_nonce'] ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['oidc_discovery_nonce'] ) ), 'oidc_discovery_import' )
		) {
			add_settings_error(
				'openid-connect-generic',
				'invalid-nonce',
				__( 'Security check failed. Please try again.', 'daggerhart-openid-connect-generic' ),
				'error'
			);
			return true;
		}

		// Get discovery URL from form.
		$discovery_url = isset( $_POST['oidc_discovery_url'] )
			? esc_url_raw( wp_unslash( $_POST['oidc_discovery_url'] ) )
			: '';

		// Fetch discovery document.
		$discovery = $this->fetch_discovery_document( $discovery_url );

		if ( is_wp_error( $discovery ) ) {
			add_settings_error(
				'openid-connect-generic',
				$discovery->get_error_code(),
				$discovery->get_error_message(),
				'error'
			);
			return true;
		}

		// Populate settings from discovery document.
		$result           = $this->populate_settings_from_discovery( $discovery );
		$populated_fields = $result['populated'];
		$skipped          = $result['skipped'];

		// Log the import.
		$this->logger->log(
			sprintf(
				'Configuration loaded from discovery URL: %s. Populated fields: %s. Skipped, set by constants: %s',
				$discovery_url,
				implode( ', ', $populated_fields ),
				$skipped ? implode( ', ', $skipped ) : 'none'
			),
			'discovery-import'
		);

		// Show success message.
		$field_count = count( $populated_fields );
		add_settings_error(
			'openid-connect-generic',
			'discovery-success',
			sprintf(
				/* translators: %d: number of fields populated */
				_n(
					'Configuration loaded successfully! %d field was populated. Review the settings below and click "Save Changes" to apply.',
					'Configuration loaded successfully! %d fields were populated. Review the settings below and click "Save Changes" to apply.',
					$field_count,
					'daggerhart-openid-connect-generic'
				),
				$field_count
			),
			'success'
		);

		if ( $skipped ) {
			add_settings_error(
				'openid-connect-generic',
				'discovery-skipped',
				sprintf(
					/* translators: %s: comma-separated list of constant names */
					__( 'Some settings weren\'t changed because constants set them: %s.', 'daggerhart-openid-connect-generic' ),
					implode( ', ', $skipped )
				),
				'warning'
			);
		}

		return true;
	}

	/**
	 * Render the Redirect URI to copy to the identity provider, on the Connection tab after Quick Setup.
	 *
	 * @return void
	 */
	private function render_redirect_uri() {
		$urls = $this->get_urls();
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row">
					<label for="connection_redirect_uri"><?php print esc_html( $urls['redirect_uri']['title'] ); ?></label>
				</th>
				<td>
					<?php
					$this->do_url(
						array_merge(
							$urls['redirect_uri'],
							array(
								'key'         => 'connection_redirect_uri',
								'description' => __( 'Give this to your identity provider as the redirect URI when you register this site.', 'daggerhart-openid-connect-generic' ),
							)
						)
					);
					?>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Render the discovery document import form.
	 *
	 * Outputs HTML form for importing configuration from discovery document.
	 * Collapsed by default if endpoint_login is already configured.
	 *
	 * @return void
	 */
	private function render_discovery_form() {
		// Auto-expand if plugin is not yet configured.
		$is_configured = ! empty( $this->settings->endpoint_login );
		$open_attribute = $is_configured ? '' : ' open';
		?>
		<details<?php echo esc_attr( $open_attribute ); ?> class="oidc-discovery-section">
			<summary class="oidc-discovery-summary">
				⚡ <?php esc_html_e( 'Quick Setup: Import from Discovery Document', 'daggerhart-openid-connect-generic' ); ?>
			</summary>
			<div class="notice notice-info inline oidc-discovery-content">
				<p>
					<?php esc_html_e( 'Auto-populate endpoint settings from your identity provider\'s OpenID Connect discovery document. After loading, review the populated fields below and click "Save Changes" to apply.', 'daggerhart-openid-connect-generic' ); ?>
				</p>
				<form method="post" action="">
					<?php wp_nonce_field( 'oidc_discovery_import', 'oidc_discovery_nonce' ); ?>
					<table class="form-table">
						<tr>
							<th scope="row">
								<label for="oidc_discovery_url">
									<?php esc_html_e( 'Discovery URL', 'daggerhart-openid-connect-generic' ); ?>
								</label>
							</th>
							<td>
								<input
									type="url"
									id="oidc_discovery_url"
									name="oidc_discovery_url"
									class="regular-text oidc-discovery-url-input"
									placeholder="https://your-idp.com/.well-known/openid-configuration"
								/>
								<p class="description">
									<?php esc_html_e( 'Enter your identity provider\'s OpenID Connect discovery endpoint URL.', 'daggerhart-openid-connect-generic' ); ?>
									<br>
									<strong><?php esc_html_e( 'Examples:', 'daggerhart-openid-connect-generic' ); ?></strong>
									<br>
									• Auth0: <code>https://{tenant}.{region}.auth0.com/.well-known/openid-configuration</code>
									<br>
									• Authentik: <code>https://{domain}/application/o/{application slug}/.well-known/openid-configuration</code>
									<br>
									• Keycloak: <code>https://{domain}/realms/{realm}/.well-known/openid-configuration</code>
									<br>
									• Okta: <code>https://{domain}/.well-known/openid-configuration</code>
								</p>
							</td>
						</tr>
					</table>
					<?php submit_button( __( 'Load Configuration', 'daggerhart-openid-connect-generic' ), 'secondary', 'oidc_discovery_submit', false ); ?>
				</form>
			</div>
		</details>
		<?php
	}
}
