<?php
/**
 * Class OpenID_Connect_Generic_Login_Link_Test
 *
 * @package   OpenID_Connect_Generic
 */

/**
 * The contract of the hooks that shape a login link, from the page that shows it to the IDP.
 *
 * Each test follows a link the way a visitor would and checks where it ends, so it holds
 * whether the state is created when the page renders or when the link is clicked.
 */
class OpenID_Connect_Generic_Login_Link_Test extends WP_UnitTestCase {

	/**
	 * The IDP's authorization endpoint in these tests.
	 *
	 * @var string
	 */
	const ENDPOINT = 'https://idp.example.com/authorize';

	/**
	 * The plugin's own client wrapper, put back after each test.
	 *
	 * @var OpenID_Connect_Generic_Client_Wrapper
	 */
	private $plugin_wrapper;

	/**
	 * Test case setup method.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();

		unset( $_COOKIE[ OpenID_Connect_Generic_Client::BROWSER_COOKIE ] );
		$_GET = array();
		$this->plugin_wrapper = OpenID_Connect_Generic::instance()->client_wrapper;
	}

	/**
	 * Test case cleanup method.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		OpenID_Connect_Generic::instance()->client_wrapper = $this->plugin_wrapper;
		unset( $_COOKIE[ OpenID_Connect_Generic_Client::BROWSER_COOKIE ] );
		$_GET = array();

		parent::tearDown();
	}

	/**
	 * Build a client wrapper, client and settings that can set the browser cookie.
	 *
	 * @param array<string, mixed> $values Settings values to change.
	 *
	 * @return array{0: OpenID_Connect_Generic_Client_Wrapper, 1: OpenID_Connect_Generic_Client, 2: OpenID_Connect_Generic_Option_Settings}
	 */
	private function create_wrapper( array $values = array() ): array {
		$settings = new OpenID_Connect_Generic_Option_Settings(
			array_merge(
				array(
					'endpoint_login'         => self::ENDPOINT,
					'scope'                  => 'openid',
					'client_id'              => 'test_client',
					'acr_values'             => '',
					'state_time_limit'       => 180,
					'enable_pkce'            => 0,
					'login_type'             => 'button',
					'redirect_user_back'     => 0,
					'alternate_redirect_uri' => 0,
				),
				$values
			)
		);
		$logger = $this->createMock( OpenID_Connect_Generic_Option_Logger::class );
		$client = new class( $settings, $logger ) extends OpenID_Connect_Generic_Client {
			/**
			 * Whether headers count as already sent.
			 *
			 * @var bool
			 */
			public $sent = false;

			/**
			 * @param OpenID_Connect_Generic_Option_Settings $settings Settings.
			 * @param OpenID_Connect_Generic_Option_Logger   $logger   Logger.
			 */
			public function __construct( $settings, $logger ) {
				parent::__construct( $settings->client_id, 'test_secret', $settings->scope, $settings->endpoint_login, '', 'https://idp.example.com/token', 'https://example.com/callback', $settings->acr_values, '', '', 3600, 180, false, $logger );
			}

			protected function headers_sent() {
				return $this->sent;
			}

			protected function send_browser_cookie( $browser_id ) {
			}
		};

		return array( new OpenID_Connect_Generic_Client_Wrapper( $client, $settings, $logger ), $client, $settings );
	}

	/**
	 * Get the href of the first link in some HTML.
	 *
	 * @param string $html The HTML.
	 *
	 * @return string
	 */
	private function get_href( string $html ): string {
		$this->assertSame( 1, preg_match( '/href="([^"]+)"/', $html, $matches ), 'The output should contain a link.' );

		return html_entity_decode( $matches[1] );
	}

	/**
	 * Follow a login link the way a visitor would, and return the IDP URL it ends at.
	 *
	 * A link straight to the IDP host is the end. A link to the site is requested through the
	 * login page handler, which redirects to the IDP.
	 *
	 * @param string                                $url     The link.
	 * @param OpenID_Connect_Generic_Client_Wrapper $wrapper The client wrapper handling the click.
	 *
	 * @return string
	 */
	private function follow( string $url, OpenID_Connect_Generic_Client_Wrapper $wrapper ): string {
		if ( 'idp.example.com' === wp_parse_url( $url, PHP_URL_HOST ) ) {
			return $url;
		}

		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		$_GET = $query;
		$_REQUEST = $query;

		$capture = static function ( $location ) {
			throw new RuntimeException( $location );
		};
		add_filter( 'wp_redirect', $capture );

		try {
			$wrapper->handle_login_init();
			$this->fail( 'Following the link should redirect.' );
		} catch ( RuntimeException $redirect ) {
			return $redirect->getMessage();
		} finally {
			remove_filter( 'wp_redirect', $capture );
			$_GET = array();
			$_REQUEST = array();
		}
	}

	/**
	 * Get a query argument from a URL.
	 *
	 * @param string $url The URL.
	 * @param string $key The query argument.
	 *
	 * @return string
	 */
	private function get_query_arg( string $url, string $key ): string {
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );

		return isset( $query[ $key ] ) && is_string( $query[ $key ] ) ? $query[ $key ] : '';
	}

	/**
	 * Get the value stored for the state in an IDP URL.
	 *
	 * @param string $url The IDP URL.
	 *
	 * @return array<string, mixed>
	 */
	private function get_state_value( string $url ): array {
		$state = $this->get_query_arg( $url, 'state' );
		$value = get_transient( 'openid-connect-generic-state--' . $state );
		$this->assertIsArray( $value, 'The IDP URL should carry a stored state.' );

		return $value[ $state ];
	}

	/**
	 * Render the login button.
	 *
	 * @param OpenID_Connect_Generic_Client_Wrapper  $wrapper  The client wrapper.
	 * @param OpenID_Connect_Generic_Client          $client   The client.
	 * @param OpenID_Connect_Generic_Option_Settings $settings The settings.
	 * @param array<string, string>                  $atts     Shortcode attributes.
	 *
	 * @return string The button's link.
	 */
	private function render_button( $wrapper, $client, $settings, array $atts = array() ): string {
		$login_form = new OpenID_Connect_Generic_Login_Form( $settings, $wrapper, $client );

		return $this->get_href( $login_form->make_login_button( $atts ) );
	}

	/**
	 * Render the auth URL shortcode.
	 *
	 * @param OpenID_Connect_Generic_Client_Wrapper $wrapper The client wrapper.
	 * @param array<string, string>|string          $atts    Shortcode attributes.
	 *
	 * @return string The shortcode's URL.
	 */
	private function render_auth_url( $wrapper, $atts = '' ): string {
		OpenID_Connect_Generic::instance()->client_wrapper = $wrapper;

		return html_entity_decode( OpenID_Connect_Generic::instance()->make_auth_url( $atts ) );
	}

	/**
	 * The auth URL filter gets the IDP URL with its state, and visitors go where it returns.
	 *
	 * @group LoginLinkTests
	 */
	public function test_auth_url_filter_decides_where_the_button_sends_visitors() {
		list( $wrapper, $client, $settings ) = $this->create_wrapper();
		$received = array();
		$filter = static function ( $url ) use ( &$received ) {
			$received[] = $url;
			return add_query_arg( 'kc_idp_hint', 'github', $url );
		};
		add_filter( 'openid-connect-generic-auth-url', $filter, 10, 5 );

		$idp_url = $this->follow( $this->render_button( $wrapper, $client, $settings ), $wrapper );
		remove_filter( 'openid-connect-generic-auth-url', $filter, 10 );

		$this->assertCount( 1, $received, 'The filter should run once per login.' );
		$this->assertStringStartsWith( self::ENDPOINT . '?', $received[0] );
		$this->assertSame( $this->get_query_arg( $idp_url, 'state' ), $this->get_query_arg( $received[0], 'state' ), 'The filter should get the URL carrying the login state.' );
		$this->assertSame( 'github', $this->get_query_arg( $idp_url, 'kc_idp_hint' ) );
	}

	/**
	 * The auth URL filter applies to the auth URL shortcode too.
	 *
	 * @group LoginLinkTests
	 */
	public function test_auth_url_filter_decides_where_the_auth_url_shortcode_sends_visitors() {
		list( $wrapper ) = $this->create_wrapper();
		$filter = static function ( $url ) {
			return add_query_arg( 'kc_idp_hint', 'github', $url );
		};
		add_filter( 'openid-connect-generic-auth-url', $filter );

		$idp_url = $this->follow( $this->render_auth_url( $wrapper ), $wrapper );
		remove_filter( 'openid-connect-generic-auth-url', $filter );

		$this->assertSame( 'github', $this->get_query_arg( $idp_url, 'kc_idp_hint' ) );
		$this->get_state_value( $idp_url );
	}

	/**
	 * Data added through the new state value filter is stored with the state visitors take to the IDP.
	 *
	 * @group LoginLinkTests
	 */
	public function test_new_state_value_filter_is_stored_with_the_state() {
		list( $wrapper, $client, $settings ) = $this->create_wrapper();
		$received_client = null;
		$filter = static function ( $value, $state_client ) use ( &$received_client ) {
			$received_client = $state_client;
			$state = (string) key( $value );
			$value[ $state ]['site_data'] = 'kept';
			return $value;
		};
		add_filter( 'openid-connect-generic-new-state-value', $filter, 10, 2 );

		$idp_url = $this->follow( $this->render_button( $wrapper, $client, $settings ), $wrapper );
		remove_filter( 'openid-connect-generic-new-state-value', $filter, 10 );

		$this->assertSame( 'kept', $this->get_state_value( $idp_url )['site_data'] );
		$this->assertSame( $client, $received_client, 'The filter should get the client.' );
	}

	/**
	 * The redirect-to filter decides where the visitor lands after logging in through the button.
	 *
	 * @group LoginLinkTests
	 */
	public function test_redirect_to_filter_sets_where_the_button_login_lands() {
		list( $wrapper, $client, $settings ) = $this->create_wrapper();
		$filter = static function () {
			return home_url( '/filtered/' );
		};
		add_filter( 'openid-connect-generic-client-redirect-to', $filter );

		$button = $this->render_button( $wrapper, $client, $settings );
		remove_filter( 'openid-connect-generic-client-redirect-to', $filter );
		$idp_url = $this->follow( $button, $wrapper );

		$this->assertSame( home_url( '/filtered/' ), $this->get_state_value( $idp_url )['redirect_to'] );
	}

	/**
	 * The button's redirect_to attribute decides where the visitor lands.
	 *
	 * @group LoginLinkTests
	 */
	public function test_button_redirect_to_attribute_sets_where_the_login_lands() {
		list( $wrapper, $client, $settings ) = $this->create_wrapper();

		$idp_url = $this->follow( $this->render_button( $wrapper, $client, $settings, array( 'redirect_to' => home_url( '/members/' ) ) ), $wrapper );

		$this->assertSame( home_url( '/members/' ), $this->get_state_value( $idp_url )['redirect_to'] );
	}

	/**
	 * The auth URL shortcode's redirect_to attribute decides where the visitor lands.
	 *
	 * @group LoginLinkTests
	 */
	public function test_auth_url_redirect_to_attribute_sets_where_the_login_lands() {
		list( $wrapper ) = $this->create_wrapper();

		$idp_url = $this->follow( $this->render_auth_url( $wrapper, array( 'redirect_to' => home_url( '/members/' ) ) ), $wrapper );

		$this->assertSame( home_url( '/members/' ), $this->get_state_value( $idp_url )['redirect_to'] );
	}

	/**
	 * A redirect_to on another site is replaced with the home page.
	 *
	 * @group LoginLinkTests
	 */
	public function test_redirect_to_another_site_is_not_kept() {
		list( $wrapper, $client, $settings ) = $this->create_wrapper();

		$idp_url = $this->follow( $this->render_button( $wrapper, $client, $settings, array( 'redirect_to' => 'https://elsewhere.example.org/' ) ), $wrapper );

		$this->assertSame( home_url(), $this->get_state_value( $idp_url )['redirect_to'] );
	}

	/**
	 * The auth URL shortcode attributes filter runs for the auth URL shortcode, and its values take effect.
	 *
	 * @group LoginLinkTests
	 */
	public function test_auth_url_attributes_filter_applies_to_the_auth_url_shortcode() {
		list( $wrapper ) = $this->create_wrapper();
		$filter = static function ( $atts ) {
			$atts['redirect_to'] = home_url( '/from-filter/' );
			return $atts;
		};
		add_filter( 'shortcode_atts_openid_connect_generic_auth_url', $filter );

		$link = $this->render_auth_url( $wrapper );
		remove_filter( 'shortcode_atts_openid_connect_generic_auth_url', $filter );
		$idp_url = $this->follow( $link, $wrapper );

		$this->assertSame( home_url( '/from-filter/' ), $this->get_state_value( $idp_url )['redirect_to'] );
	}

	/**
	 * The auth URL shortcode attributes filter also runs for the login button, and its values take effect.
	 *
	 * @group LoginLinkTests
	 */
	public function test_auth_url_attributes_filter_applies_to_the_button() {
		list( $wrapper, $client, $settings ) = $this->create_wrapper();
		$filter = static function ( $atts ) {
			$atts['redirect_to'] = home_url( '/from-filter/' );
			return $atts;
		};
		add_filter( 'shortcode_atts_openid_connect_generic_auth_url', $filter );

		$link = $this->render_button( $wrapper, $client, $settings );
		remove_filter( 'shortcode_atts_openid_connect_generic_auth_url', $filter );
		$idp_url = $this->follow( $link, $wrapper );

		$this->assertSame( home_url( '/from-filter/' ), $this->get_state_value( $idp_url )['redirect_to'] );
	}

	/**
	 * The button's attributes filter can change the scope the visitor asks the IDP for.
	 *
	 * @group LoginLinkTests
	 */
	public function test_button_attributes_filter_sets_the_scope() {
		list( $wrapper, $client, $settings ) = $this->create_wrapper();
		$filter = static function ( $atts ) {
			$atts['scope'] = 'openid email groups';
			return $atts;
		};
		add_filter( 'shortcode_atts_openid_connect_generic_login_button', $filter );

		$link = $this->render_button( $wrapper, $client, $settings );
		remove_filter( 'shortcode_atts_openid_connect_generic_login_button', $filter );
		$idp_url = $this->follow( $link, $wrapper );

		$this->assertSame( 'openid email groups', $this->get_query_arg( $idp_url, 'scope' ) );
	}

	/**
	 * The button's scope and acr_values attributes reach the IDP.
	 *
	 * @group LoginLinkTests
	 */
	public function test_button_scope_and_acr_values_attributes_reach_the_idp() {
		list( $wrapper, $client, $settings ) = $this->create_wrapper();

		$link = $this->render_button(
			$wrapper,
			$client,
			$settings,
			array(
				'scope'      => 'openid profile',
				'acr_values' => 'mfa',
			)
		);
		$idp_url = $this->follow( $link, $wrapper );

		$this->assertSame( 'openid profile', $this->get_query_arg( $idp_url, 'scope' ) );
		$this->assertSame( 'mfa', $this->get_query_arg( $idp_url, 'acr_values' ) );
	}

	/**
	 * An endpoint_login on the configured IDP, such as a sign-up page, is where the button sends visitors.
	 *
	 * @group LoginLinkTests
	 */
	public function test_button_endpoint_login_on_the_same_idp_is_used() {
		list( $wrapper, $client, $settings ) = $this->create_wrapper();

		$link = $this->render_button( $wrapper, $client, $settings, array( 'endpoint_login' => 'https://idp.example.com/registrations' ) );
		$idp_url = $this->follow( $link, $wrapper );

		$this->assertStringStartsWith( 'https://idp.example.com/registrations?', $idp_url );
		$this->assertSame( 'test_client', $this->get_query_arg( $idp_url, 'client_id' ) );
	}

	/**
	 * The function keeps returning the IDP URL, for programmatic redirects.
	 *
	 * @group LoginLinkTests
	 */
	public function test_function_returns_the_idp_url() {
		list( $wrapper ) = $this->create_wrapper();
		OpenID_Connect_Generic::instance()->client_wrapper = $wrapper;

		$url = oidcg_get_authentication_url();

		$this->assertStringStartsWith( self::ENDPOINT . '?', $url );
		$this->get_state_value( $url );
	}

	/**
	 * Build a client wrapper whose log types are recorded.
	 *
	 * @param array<string, mixed> $values Settings values to change.
	 * @param array<int, mixed>    $logged The logged types, filled in as the wrapper logs.
	 *
	 * @return array{0: OpenID_Connect_Generic_Client_Wrapper, 1: OpenID_Connect_Generic_Client, 2: OpenID_Connect_Generic_Option_Settings}
	 */
	private function create_logging_wrapper( array $values, array &$logged ): array {
		list( , $client, $settings ) = $this->create_wrapper( $values );
		$logger = $this->getMockBuilder( OpenID_Connect_Generic_Option_Logger::class )->disableOriginalConstructor()->getMock();
		$logger->method( 'log' )->willReturnCallback(
			static function ( $data, $type = null ) use ( &$logged ) {
				$logged[] = $type;
				return true;
			}
		);

		return array( new OpenID_Connect_Generic_Client_Wrapper( $client, $settings, $logger ), $client, $settings );
	}

	/**
	 * The client ID and redirect URI attributes are ignored by both shortcodes: the token request always uses the settings.
	 *
	 * @group LoginLinkTests
	 */
	public function test_client_id_and_redirect_uri_attributes_are_ignored() {
		list( $wrapper, $client, $settings ) = $this->create_wrapper();
		$atts = array(
			'client_id'    => 'other_client',
			'redirect_uri' => 'https://elsewhere.example.org/callback',
		);

		foreach ( array( $this->render_button( $wrapper, $client, $settings, $atts ), $this->render_auth_url( $wrapper, $atts ) ) as $link ) {
			$idp_url = $this->follow( $link, $wrapper );
			$this->assertSame( 'test_client', $this->get_query_arg( $idp_url, 'client_id' ) );
			$this->assertSame( 'https://example.com/callback', $this->get_query_arg( $idp_url, 'redirect_uri' ) );
		}
	}

	/**
	 * Code that calls get_authentication_url() directly still chooses its own attributes.
	 *
	 * @group LoginLinkTests
	 */
	public function test_get_authentication_url_keeps_its_attributes() {
		list( $wrapper ) = $this->create_wrapper();

		$url = $wrapper->get_authentication_url(
			array(
				'client_id'      => 'other_client',
				'endpoint_login' => 'https://other-idp.example.net/authorize',
			)
		);

		$this->assertStringStartsWith( 'https://other-idp.example.net/authorize?', $url );
		$this->assertSame( 'other_client', $this->get_query_arg( $url, 'client_id' ) );
	}

	/**
	 * An endpoint_login that isn't on the configured IDP is ignored by both shortcodes, and logged.
	 *
	 * @dataProvider provide_other_idp_endpoints
	 *
	 * @param string $endpoint The endpoint_login attribute.
	 *
	 * @group LoginLinkTests
	 */
	public function test_endpoint_login_on_another_host_is_ignored( string $endpoint ) {
		$logged = array();
		list( $wrapper, $client, $settings ) = $this->create_logging_wrapper( array(), $logged );
		$atts = array( 'endpoint_login' => $endpoint );

		$this->assertStringStartsWith( self::ENDPOINT . '?', $this->render_button( $wrapper, $client, $settings, $atts ) );
		$this->assertStringStartsWith( self::ENDPOINT . '?', $this->render_auth_url( $wrapper, $atts ) );
		$this->assertSame( array( 'shortcode-endpoint-ignored', 'shortcode-endpoint-ignored' ), array_values( array_intersect( $logged, array( 'shortcode-endpoint-ignored' ) ) ) );
	}

	/**
	 * Endpoints that aren't on the configured IDP.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function provide_other_idp_endpoints(): array {
		return array(
			'other host'        => array( 'https://elsewhere.example.org/authorize' ),
			'subdomain'         => array( 'https://evil.idp.example.com/authorize' ),
			'plain http'        => array( 'http://idp.example.com/authorize' ),
			'other port'        => array( 'https://idp.example.com:8443/authorize' ),
			'relative'          => array( '/authorize' ),
			'protocol-relative' => array( '//elsewhere.example.org/authorize' ),
			'user name'         => array( 'https://elsewhere.example.org@idp.example.com/authorize' ),
			'user and password' => array( 'https://user:pass@idp.example.com/authorize' ),
			'backslash'         => array( 'https://elsewhere.example.org\\@idp.example.com/authorize' ),
			'tab'               => array( "https://elsewhere.example.org\t@idp.example.com/authorize" ),
			'trailing dot'      => array( 'https://idp.example.com./authorize' ),
			'changed by escaping' => array( 'https://idp.example.com/authorize?prompt=select account' ),
		);
	}

	/**
	 * The host check accepts the same host written differently.
	 *
	 * @group LoginLinkTests
	 */
	public function test_endpoint_login_accepts_the_same_host_written_differently() {
		list( $wrapper, $client, $settings ) = $this->create_wrapper();

		$url = $this->render_button( $wrapper, $client, $settings, array( 'endpoint_login' => 'https://IDP.example.com:443/registrations' ) );

		$this->assertStringStartsWith( 'https://IDP.example.com:443/registrations?', $url );
	}

	/**
	 * An endpoint_login's query keeps its own arguments as written, without the plugin's or ones that replace the request.
	 *
	 * @group LoginLinkTests
	 */
	public function test_endpoint_login_query_is_kept_as_written() {
		list( $wrapper, $client, $settings ) = $this->create_wrapper();

		$url = $this->render_button( $wrapper, $client, $settings, array( 'endpoint_login' => self::ENDPOINT . '?kc_idp_hint=github&a.b=1&r=1&r=2&Scope=admin&CLIENT_ID=x&x=1;state=evil&request_uri=https://elsewhere.example.org/r&response_mode=fragment&request=x&claims=x&registration=x&resource=x&request.uri=x&request%20uri=x&request+uri=x&%20request_uri=x&request_uri%5B%5D=x&client%5Fid=x#frag' ) );

		$this->assertStringStartsWith( self::ENDPOINT . '?kc_idp_hint=github&a.b=1&r=1&r=2&response_type=code', $url );
		$this->assertSame( 1, substr_count( $url, 'client_id=' ) + substr_count( $url, 'CLIENT_ID=' ) );
		$this->assertSame( 'test_client', $this->get_query_arg( $url, 'client_id' ) );
		$this->assertSame( 'openid', $this->get_query_arg( $url, 'scope' ) );
		$this->assertStringNotContainsString( 'Scope=', $url );
		$this->assertStringNotContainsString( 'state=evil', $url );
		$this->assertStringNotContainsString( 'request_uri=', $url );
		$this->assertStringNotContainsString( 'response_mode=', $url );
		foreach ( array( 'request=', 'claims=', 'registration=', 'resource=', 'request.uri=', 'request%20uri=', 'request+uri=', '%20request_uri=', 'request_uri%5B%5D=', 'client%5Fid=', '#frag' ) as $removed ) {
			$this->assertStringNotContainsString( $removed, $url );
		}
	}

	/**
	 * A Login Endpoint URL with its own query, such as a user flow, keeps one well-formed query.
	 *
	 * @group LoginLinkTests
	 */
	public function test_login_endpoint_setting_with_a_query() {
		list( $wrapper, $client, $settings ) = $this->create_wrapper( array( 'endpoint_login' => self::ENDPOINT . '?p=signin' ) );

		$url = $this->render_button( $wrapper, $client, $settings, array( 'endpoint_login' => 'https://idp.example.com/registrations' ) );

		$this->assertStringStartsWith( 'https://idp.example.com/registrations?response_type=code', $url );
		$this->assertSame( 1, substr_count( $url, '?' ) );
		$this->assertSame( 'test_client', $this->get_query_arg( $url, 'client_id' ) );
	}

	/**
	 * An endpoint_login on the configured IDP works in the auth URL shortcode too.
	 *
	 * @group LoginLinkTests
	 */
	public function test_auth_url_endpoint_login_on_the_same_idp_is_used() {
		list( $wrapper ) = $this->create_wrapper();

		$url = $this->render_auth_url( $wrapper, array( 'endpoint_login' => 'https://idp.example.com/registrations?kc_locale=en' ) );

		$this->assertStringStartsWith( 'https://idp.example.com/registrations?kc_locale=en&response_type=code', $url );
		$this->assertSame( 'test_client', $this->get_query_arg( $url, 'client_id' ) );
	}

	/**
	 * Values set by the shortcode attribute filters, which are site code, are used as before.
	 *
	 * @group LoginLinkTests
	 */
	public function test_attribute_filters_still_set_any_value() {
		list( $wrapper, $client, $settings ) = $this->create_wrapper();
		$filter = static function ( $atts ) {
			$atts['client_id'] = 'filtered_client';
			$atts['endpoint_login'] = 'https://tenant2.example.net/authorize';
			return $atts;
		};
		add_filter( 'shortcode_atts_openid_connect_generic_auth_url', $filter );

		$button = $this->render_button( $wrapper, $client, $settings );
		$auth_url = $this->render_auth_url( $wrapper );
		remove_filter( 'shortcode_atts_openid_connect_generic_auth_url', $filter );

		foreach ( array( $button, $auth_url ) as $url ) {
			$this->assertStringStartsWith( 'https://tenant2.example.net/authorize?', $url );
			$this->assertSame( 'filtered_client', $this->get_query_arg( $url, 'client_id' ) );
		}
	}

	/**
	 * A button rendered after headers are sent starts its login through the login page, with its endpoint kept.
	 *
	 * @group LoginLinkTests
	 */
	public function test_button_rendered_after_headers_sent_keeps_its_endpoint() {
		list( $wrapper, $client, $settings ) = $this->create_wrapper();
		$client->sent = true;

		$link = $this->render_button(
			$wrapper,
			$client,
			$settings,
			array(
				'endpoint_login' => 'https://idp.example.com/registrations',
				'client_id'      => 'other_client',
			)
		);
		$client->sent = false;
		$idp_url = $this->follow( $link, $wrapper );

		$this->assertStringStartsWith( wp_login_url(), $link );
		$this->assertStringStartsWith( 'https://idp.example.com/registrations?', $idp_url );
		$this->assertSame( 'test_client', $this->get_query_arg( $idp_url, 'client_id' ) );
	}

	/**
	 * A Login Endpoint URL setting with its own query is used as written by get_authentication_url().
	 *
	 * @group LoginLinkTests
	 */
	public function test_get_authentication_url_with_a_login_endpoint_query() {
		list( $wrapper ) = $this->create_wrapper( array( 'endpoint_login' => self::ENDPOINT . '?p=signin&scope=legacy' ) );

		$url = $wrapper->get_authentication_url();

		$this->assertStringStartsWith( self::ENDPOINT . '?p=signin&scope=legacy&response_type=code', $url );
		$this->assertSame( 1, substr_count( $url, '?' ) );
	}
}
