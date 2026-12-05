<?php
/**
 * Login form and login button handling class.
 *
 * @package   OpenID_Connect_Generic
 * @category  Login
 * @author    Jonathan Daggerhart <jonathan@daggerhart.com>
 * @copyright 2015-2020 daggerhart
 * @license   http://www.gnu.org/licenses/gpl-2.0.txt GPL-2.0+
 */

defined( 'ABSPATH' ) || exit;

/**
 * OpenID_Connect_Generic_Login_Form class.
 *
 * Login form and login button handling.
 *
 * @package OpenID_Connect_Generic
 * @category  Login
 *
 * @phpstan-consistent-constructor
 */
class OpenID_Connect_Generic_Login_Form {

	/**
	 * Plugin settings object.
	 *
	 * @var OpenID_Connect_Generic_Option_Settings
	 */
	protected $settings;

	/**
	 * Plugin client wrapper instance.
	 *
	 * @var OpenID_Connect_Generic_Client_Wrapper
	 */
	protected $client_wrapper;

	/**
	 * The client object instance.
	 *
	 * @var OpenID_Connect_Generic_Client
	 */
	protected $client;

	/**
	 * Whether a login button with an icon has been made on this page.
	 *
	 * @var bool
	 */
	private $icon_used = false;

	/**
	 * The class constructor.
	 *
	 * @param OpenID_Connect_Generic_Option_Settings $settings       A plugin settings object instance.
	 * @param OpenID_Connect_Generic_Client_Wrapper  $client_wrapper A plugin client wrapper object instance.
	 * @param OpenID_Connect_Generic_Client          $client         A plugin client object instance.
	 */
	public function __construct( $settings, $client_wrapper, $client ) {
		$this->settings = $settings;
		$this->client_wrapper = $client_wrapper;
		$this->client = $client;
	}

	/**
	 * Create an instance of the OpenID_Connect_Generic_Login_Form class.
	 *
	 * @param OpenID_Connect_Generic_Option_Settings $settings       A plugin settings object instance.
	 * @param OpenID_Connect_Generic_Client_Wrapper  $client_wrapper A plugin client wrapper object instance.
	 * @param OpenID_Connect_Generic_Client          $client         A plugin client object instance.
	 *
	 * @return void
	 */
	public static function register( $settings, $client_wrapper, $client ) {
		$login_form = new static( $settings, $client_wrapper, $client );

		// Alter the login form as dictated by settings.
		add_filter( 'login_message', array( $login_form, 'handle_login_page' ), 99 );

		// Add a shortcode for the login button.
		add_shortcode( 'openid_connect_generic_login_button', array( $login_form, 'make_login_button' ) );

		// Print the CSS for the login button icon.
		add_action( 'wp_footer', array( $login_form, 'print_icon_styles' ) );
		add_action( 'login_footer', array( $login_form, 'print_icon_styles' ) );

		$login_form->handle_redirect_login_type_auto();
	}

	/**
	 * Auto Login redirect.
	 *
	 * @return void
	 */
	public function handle_redirect_login_type_auto() {

		if ( 'wp-login.php' == $GLOBALS['pagenow']
			&& ( 'auto' == $this->settings->login_type || ! empty( $_GET['force_redirect'] ) )
			// Don't send users to the IDP on logout or post password protected authentication.
			&& ( ! isset( $_GET['action'] ) || ! in_array( $_GET['action'], array( 'logout', 'postpass' ) ) )
			// Let a login started from a stored state continue to the IDP.
			&& ! isset( $_GET[ OpenID_Connect_Generic_Client_Wrapper::LOGIN_START_QUERY_VAR ] )
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WP Login Form doesn't have a nonce.
			&& ! isset( $_POST['wp-submit'] ) ) {
			if ( ! isset( $_GET['login-error'] ) ) {
				wp_redirect( $this->client_wrapper->get_authentication_url() );
				exit;
			} else {
				add_action( 'login_footer', array( $this, 'remove_login_form' ), 99 );
			}
		}
	}

	/**
	 * Implements filter login_message.
	 *
	 * @param string $message The text message to display on the login page.
	 *
	 * @return string
	 */
	public function handle_login_page( $message ) {

		if ( isset( $_GET['login-error'] ) ) {
			$error_message = ! empty( $_GET['message'] ) ? sanitize_text_field( wp_unslash( $_GET['message'] ) ) : 'Unknown error.';
			$message .= $this->make_error_output( sanitize_text_field( wp_unslash( $_GET['login-error'] ) ), $error_message );
		}

		// Login button is appended to existing messages in case of error.
		if ( 'shortcode' !== $this->settings->login_type ) {
			$message .= $this->make_login_button();
		}

		return $message;
	}

	/**
	 * Display an error message to the user.
	 *
	 * @param string $error_code    The error code.
	 * @param string $error_message The error message test.
	 *
	 * @return string
	 */
	public function make_error_output( $error_code, $error_message ) {

		ob_start();
		?>
		<div id="login_error"><?php // translators: %1$s is the error code from the IDP. ?>
			<strong><?php printf( esc_html__( 'ERROR (%1$s)', 'daggerhart-openid-connect-generic' ), esc_html( $error_code ) ); ?>: </strong>
			<?php print esc_html( $error_message ); ?>
		</div>
		<?php
		return wp_kses_post( ob_get_clean() );
	}

	/**
	 * Create a login button (link).
	 *
	 * @param array $atts Array of optional attributes to override login buton
	 * functionality when used by shortcode.
	 *
	 * @return string
	 */
	public function make_login_button( $atts = array() ) {

		// Use admin-configured button text, or fall back to default.
		$default_button_text = ! empty( trim( $this->settings->login_button_text ?? '' ) )
			? $this->settings->login_button_text
			: __( 'Login with OpenID Connect', 'daggerhart-openid-connect-generic' );

		$atts = shortcode_atts(
			array(
				'button_text' => $default_button_text,
				'endpoint_login' => $this->settings->endpoint_login,
				'scope' => $this->settings->scope,
				'client_id' => $this->settings->client_id,
				'redirect_uri' => $this->client->get_redirect_uri(),
				'redirect_to' => $this->client_wrapper->get_redirect_to(),
				'acr_values' => $this->settings->acr_values,
			),
			$atts,
			'openid_connect_generic_login_button'
		);

		$text = apply_filters( 'openid-connect-generic-login-button-text', $atts['button_text'] );
		$text = esc_html( $text );

		// The icon is drawn by print_icon_styles() in the button's text colour.
		$icon     = '';
		$icon_url = $this->settings->login_button_icon;
		if ( ! empty( $icon_url ) ) {
			$this->icon_used = true;
			$icon = '<span class="openid-connect-login-button-icon" aria-hidden="true"></span>';
		}

		$href = $this->client_wrapper->get_authentication_url(
			array(
				'endpoint_login' => $atts['endpoint_login'],
				'scope' => $atts['scope'],
				'client_id' => $atts['client_id'],
				'redirect_uri' => $atts['redirect_uri'],
				'redirect_to' => $atts['redirect_to'],
				'acr_values' => $atts['acr_values'],
			)
		);
		$href = esc_url( $href );

		$login_button = sprintf(
			'<div class="openid-connect-login-button" style="margin: 1em 0; text-align: center;">' . "\n" .
			"\t" . '<a class="button button-large" href="%1$s">%2$s%3$s</a>' . "\n" .
			'</div>',
			$href,
			$icon,
			$text
		);

		return $login_button;
	}

	/**
	 * Print the CSS that draws the login button icon in the button's text colour.
	 *
	 * @return void
	 */
	public function print_icon_styles() {
		// esc_url_raw() removes quotes and angle brackets, so the URL cannot break out of the CSS.
		$icon_url = esc_url_raw( $this->settings->login_button_icon );
		if ( ! $this->icon_used || empty( $icon_url ) ) {
			return;
		}
		$mask = 'url("' . $icon_url . '") center/contain no-repeat';

		// Printed through the styles API rather than a literal tag (WordPress.org plugin review).
		$handle = 'openid-connect-login-button-icon';
		wp_register_style( $handle, false, array(), OpenID_Connect_Generic::VERSION );
		wp_add_inline_style( $handle, '.openid-connect-login-button-icon{display:inline-block;width:1.6em;height:1.6em;margin-right:0.5em;vertical-align:middle;background-color:currentColor;-webkit-mask:' . $mask . ';mask:' . $mask . '}' );
		wp_print_styles( $handle );
	}

	/**
	 * Removes the login form from the HTML DOM
	 *
	 * @return void
	 */
	public function remove_login_form() {
		// Runs on login_footer after the footer scripts were printed, so the
		// script is printed directly, through the API rather than a literal tag.
		wp_print_inline_script_tag(
			'(function() {
				var loginForm = document.getElementById("user_login").form;
				var parent = loginForm.parentNode;
				parent.removeChild(loginForm);
			})();'
		);
	}
}
