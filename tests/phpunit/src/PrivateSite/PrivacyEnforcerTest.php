<?php
/**
 * Tests for privacy mode enforcement.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Tests\PrivateSite;

use OpenID_Connect_Generic_Option_Settings;
use OpenIdConnectGeneric\PrivateSite\PrivacyEnforcer;
use OpenIdConnectGeneric\PrivateSite\PrivateSiteSettings;
use OpenIdConnectGeneric\Settings\LegacySettingsReader;
use OpenID_Connect_Generic;
use ReflectionProperty;
use RuntimeException;
use WP_Application_Passwords;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

/**
 * Privacy enforcer test case.
 */
class PrivacyEnforcerTest extends WP_UnitTestCase {

	/**
	 * Clean up the request.
	 */
	public function tear_down(): void {
		unset( $_GET['action'], $_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW'] );
		if ( $this->runningPrivacy !== null ) {
			$this->runningSettings()->enforce_privacy = $this->runningPrivacy;
			$this->runningPrivacy = null;
		}
		parent::tear_down();
	}

	/**
	 * The running plugin's privacy setting before a test changed it.
	 *
	 * @var mixed
	 */
	private mixed $runningPrivacy = null;

	/**
	 * The running plugin's settings, which the hooked REST and XML-RPC callbacks read.
	 */
	private function runningSettings(): \OpenID_Connect_Generic_Option_Settings {
		$property = new ReflectionProperty( OpenID_Connect_Generic::class, 'settings' );
		$property->setAccessible( true );
		return $property->getValue( OpenID_Connect_Generic::instance() );
	}

	/**
	 * Turn privacy mode on or off for the running plugin, restored after the test.
	 *
	 * @param bool $enabled Whether privacy mode is on.
	 */
	private function setRunningPrivacy( bool $enabled ): void {
		$settings = $this->runningSettings();
		if ( $this->runningPrivacy === null ) {
			$this->runningPrivacy = $settings->enforce_privacy ?? 0;
		}
		$settings->enforce_privacy = $enabled ? 1 : 0;
	}

	/**
	 * Dispatch a REST request as the REST API would serve it.
	 *
	 * @param string $method The HTTP method.
	 * @param string $route  The route.
	 */
	private function dispatch( string $method, string $route ): WP_REST_Response {
		if ( ! defined( 'REST_REQUEST' ) ) {
			define( 'REST_REQUEST', true );
		}
		return rest_get_server()->dispatch( new WP_REST_Request( $method, $route ) );
	}

	/**
	 * Build an enforcer with privacy mode on or off.
	 *
	 * @param bool $enabled Whether privacy mode is on.
	 */
	private function enforcer( bool $enabled ): PrivacyEnforcer {
		$object = new OpenID_Connect_Generic_Option_Settings( [ 'enforce_privacy' => $enabled ? 1 : 0 ] );
		return new PrivacyEnforcer( new PrivateSiteSettings( new LegacySettingsReader( fn () => $object ) ) );
	}

	/**
	 * Run the redirect, stopping at the redirect before its exit.
	 *
	 * @param PrivacyEnforcer $enforcer The enforcer.
	 *
	 * @return string|null The redirect location, or null when there was no redirect.
	 */
	private function redirect( PrivacyEnforcer $enforcer ): ?string {
		$stop = function ( string $location ): void {
			throw new RuntimeException( $location );
		};
		add_filter( 'wp_redirect', $stop );

		try {
			$enforcer->redirectIfPrivate();
			return null;
		} catch ( RuntimeException $redirect ) {
			return $redirect->getMessage();
		} finally {
			remove_filter( 'wp_redirect', $stop );
		}
	}

	/**
	 * A logged out visitor of a private site goes to the login page.
	 */
	public function test_redirects_logged_out_visitor(): void {
		wp_set_current_user( 0 );

		$this->assertStringStartsWith( wp_login_url(), (string) $this->redirect( $this->enforcer( true ) ) );
	}

	/**
	 * A page the filter allows is public to logged out visitors, and other pages still go to the login page.
	 */
	public function test_filter_allows_page_publicly(): void {
		$public = self::factory()->post->create( [ 'post_type' => 'page' ] );
		$private = self::factory()->post->create( [ 'post_type' => 'page' ] );
		wp_set_current_user( 0 );
		$calls = 0;
		add_filter(
			'openid-connect-generic-private-site-allowed-public',
			function ( $allowed ) use ( $public, &$calls ) {
				++$calls;
				$this->assertFalse( $allowed );
				return is_page( $public );
			}
		);
		// go_to() unsets $pagenow, which later tests read.
		$pagenow = $GLOBALS['pagenow'] ?? null;

		try {
			$this->go_to( get_permalink( $public ) );
			$this->assertNull( $this->redirect( $this->enforcer( true ) ) );

			$this->go_to( get_permalink( $private ) );
			$this->assertNotNull( $this->redirect( $this->enforcer( true ) ) );
		} finally {
			$GLOBALS['pagenow'] = $pagenow;
		}

		$this->assertSame( 2, $calls );
	}

	/**
	 * Only true from the filter makes a request public; any other value keeps it private.
	 */
	public function test_filter_only_true_allows_publicly(): void {
		wp_set_current_user( 0 );
		$value = null;
		add_filter(
			'openid-connect-generic-private-site-allowed-public',
			function () use ( &$value ) {
				return $value;
			}
		);

		foreach ( [ 1, '1', 'true', [ 'yes' ], new \WP_Error( 'denied' ), null, false ] as $value ) {
			$this->assertNotNull( $this->redirect( $this->enforcer( true ) ), var_export( $value, true ) );
		}

		$value = true;
		$this->assertNull( $this->redirect( $this->enforcer( true ) ) );
	}

	/**
	 * The filter is only asked about requests that would go to the login page.
	 */
	public function test_filter_not_called_when_not_redirecting(): void {
		$calls = 0;
		add_filter(
			'openid-connect-generic-private-site-allowed-public',
			function ( $allowed ) use ( &$calls ) {
				++$calls;
				return $allowed;
			}
		);

		wp_set_current_user( 0 );
		$this->assertNull( $this->redirect( $this->enforcer( false ) ) );
		wp_set_current_user( self::factory()->user->create() );
		$this->assertNull( $this->redirect( $this->enforcer( true ) ) );

		$this->assertSame( 0, $calls );
	}

	/**
	 * A request the filter allows only skips the page redirect: comments, pings, trackbacks and the feed text stay private.
	 */
	public function test_allowed_request_only_skips_page_redirect(): void {
		$page = self::factory()->post->create(
			[
				'post_type'      => 'page',
				'comment_status' => 'open',
				'ping_status'    => 'open',
			]
		);
		wp_set_current_user( 0 );
		add_filter( 'openid-connect-generic-private-site-allowed-public', '__return_true' );
		$this->setRunningPrivacy( true );

		$this->assertFalse( comments_open( $page ) );
		$this->assertFalse( pings_open( $page ) );
		$this->assertSame( 'Private site', $this->enforcer( true )->feedContent( 'Secret' ) );
		$this->assertStringStartsWith( wp_login_url(), (string) $this->goToRedirect( add_query_arg( 'tb', '1', get_permalink( $page ) ) ) );

		// Without privacy mode, the page's own settings stand.
		$this->setRunningPrivacy( false );
		$this->assertTrue( comments_open( $page ) );
		$this->assertTrue( pings_open( $page ) );
	}

	/**
	 * The running plugin's redirect asks the filter on template_redirect, where conditional tags describe the request.
	 */
	public function test_running_redirect_applies_filter_on_template_redirect(): void {
		$public = self::factory()->post->create( [ 'post_type' => 'page' ] );
		$private = self::factory()->post->create( [ 'post_type' => 'page' ] );
		wp_set_current_user( 0 );
		$this->setRunningPrivacy( true );
		add_filter( 'openid-connect-generic-private-site-allowed-public', fn ( $allowed ) => is_page( $public ) ? true : $allowed );
		$stop = function ( string $location ): void {
			throw new RuntimeException( $location );
		};
		add_filter( 'wp_redirect', $stop );
		$pagenow = $GLOBALS['pagenow'] ?? null;

		try {
			$this->go_to( get_permalink( $public ) );
			do_action( 'template_redirect' );
			$this->addToAssertionCount( 1 );

			$this->go_to( get_permalink( $private ) );
			$this->expectException( RuntimeException::class );
			$this->expectExceptionMessageMatches( '/^' . preg_quote( wp_login_url(), '/' ) . '/' );
			do_action( 'template_redirect' );
		} finally {
			$GLOBALS['pagenow'] = $pagenow;
			$GLOBALS['wp_current_filter'] = [];
		}
	}

	/**
	 * A logged in user stays on a private site.
	 */
	public function test_leaves_logged_in_user(): void {
		wp_set_current_user( self::factory()->user->create() );

		$this->assertNull( $this->redirect( $this->enforcer( true ) ) );
	}

	/**
	 * Nobody is redirected when privacy mode is off.
	 */
	public function test_off_leaves_logged_out_visitor(): void {
		wp_set_current_user( 0 );

		$this->assertNull( $this->redirect( $this->enforcer( false ) ) );
	}

	/**
	 * The authorize action outside an ajax request is redirected.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_redirects_authorize_action_outside_ajax(): void {
		wp_set_current_user( 0 );
		$_GET['action'] = 'openid-connect-authorize';

		$this->assertNotNull( $this->redirect( $this->enforcer( true ) ) );
	}

	/**
	 * A front-end request is redirected whatever its action; the login callback's ajax requests never reach the redirect.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_redirects_front_end_request_with_authorize_action(): void {
		define( 'DOING_AJAX', true );
		wp_set_current_user( 0 );
		$_GET['action'] = 'openid-connect-authorize';

		$this->assertNotNull( $this->redirect( $this->enforcer( true ) ) );
	}

	/**
	 * Other ajax actions, ajax requests without an action and non-string actions are redirected.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_redirects_other_ajax_actions(): void {
		define( 'DOING_AJAX', true );
		wp_set_current_user( 0 );
		$enforcer = $this->enforcer( true );

		unset( $_GET['action'] );
		$this->assertNotNull( $this->redirect( $enforcer ) );

		$_GET['action'] = 'heartbeat';
		$this->assertNotNull( $this->redirect( $enforcer ) );

		$_GET['action'] = [ 'openid-connect-authorize' ];
		$this->assertNotNull( $this->redirect( $enforcer ) );
	}

	/**
	 * A false DOING_AJAX does not count as an ajax request.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_redirects_authorize_action_when_doing_ajax_false(): void {
		define( 'DOING_AJAX', false );
		wp_set_current_user( 0 );
		$_GET['action'] = 'openid-connect-authorize';

		$this->assertNotNull( $this->redirect( $this->enforcer( true ) ) );
	}

	/**
	 * A private site's feed content is hidden from logged out visitors.
	 */
	public function test_feed_content_hidden_from_logged_out_visitor(): void {
		wp_set_current_user( 0 );

		$this->assertSame( 'Private site', $this->enforcer( true )->feedContent( 'Secret' ) );
	}

	/**
	 * A private site's feed content is kept for logged in users.
	 */
	public function test_feed_content_kept_for_logged_in_user(): void {
		wp_set_current_user( self::factory()->user->create() );

		$this->assertSame( 'Secret', $this->enforcer( true )->feedContent( 'Secret' ) );
	}

	/**
	 * Feed content passes through unchanged, whatever its type, when privacy mode is off.
	 */
	public function test_feed_content_kept_when_off(): void {
		wp_set_current_user( 0 );
		$enforcer = $this->enforcer( false );

		$this->assertSame( 'Secret', $enforcer->feedContent( 'Secret' ) );
		$this->assertNull( $enforcer->feedContent( null ) );
	}

	/**
	 * The enforcer reads the setting when it runs, so a change after it was built takes effect.
	 */
	public function test_reads_setting_when_run(): void {
		wp_set_current_user( 0 );
		$object = new OpenID_Connect_Generic_Option_Settings( [ 'enforce_privacy' => 0 ] );
		$enforcer = new PrivacyEnforcer( new PrivateSiteSettings( new LegacySettingsReader( fn () => $object ) ) );

		$this->assertSame( 'Secret', $enforcer->feedContent( 'Secret' ) );

		$object->enforce_privacy = 1;

		$this->assertSame( 'Private site', $enforcer->feedContent( 'Secret' ) );
	}

	/**
	 * A logged out REST request to a private site is refused with 401.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_rest_refused_for_logged_out_visitor(): void {
		$this->setRunningPrivacy( true );
		wp_set_current_user( 0 );

		$response = $this->dispatch( 'GET', '/wp/v2/posts' );

		$this->assertSame( 401, $response->get_status() );
		$this->assertSame( 'rest_not_logged_in', $response->get_data()['code'] );
	}

	/**
	 * Logged in users, and nobody while privacy mode is off, are refused nothing.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_rest_allowed_for_logged_in_user_and_when_off(): void {
		$filtered = 0;
		add_filter(
			'openid-connect-generic-private-site-rest-allowed-public',
			function ( $public ) use ( &$filtered ) {
				++$filtered;
				return $public;
			}
		);
		$this->setRunningPrivacy( true );
		wp_set_current_user( self::factory()->user->create() );
		$this->assertSame( 200, $this->dispatch( 'GET', '/wp/v2/posts' )->get_status() );

		$this->setRunningPrivacy( false );
		wp_set_current_user( 0 );
		$this->assertSame( 200, $this->dispatch( 'GET', '/wp/v2/posts' )->get_status() );

		$this->assertSame( 0, $filtered, 'The filter only decides for requests that would be refused.' );
	}

	/**
	 * Calls to the REST filter with arguments other than a REST request are passed over.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_rest_passes_over_unexpected_arguments(): void {
		define( 'REST_REQUEST', true );
		wp_set_current_user( 0 );
		$enforcer = $this->enforcer( true );

		$this->assertNull( $enforcer->restPreDispatch( null ) );
		$this->assertNull( $enforcer->restPreDispatch( null, 'server', 'request' ) );
	}

	/**
	 * A request signed in with an application password counts as logged in.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_rest_allowed_with_application_password(): void {
		define( 'REST_REQUEST', true );
		add_filter( 'wp_is_application_passwords_available', '__return_true' );
		$this->setRunningPrivacy( true );
		$user = self::factory()->user->create_and_get();
		[ $password ] = WP_Application_Passwords::create_new_application_password( $user->ID, [ 'name' => 'Test' ] );
		$_SERVER['PHP_AUTH_USER'] = $user->user_login;
		$_SERVER['PHP_AUTH_PW'] = $password;

		// Let WordPress determine the user from the request, as it does for a real API request.
		$GLOBALS['current_user'] = null;

		$this->assertSame( $user->ID, get_current_user_id() );
		$this->assertSame( 200, $this->dispatch( 'GET', '/wp/v2/posts' )->get_status() );
	}

	/**
	 * A response an earlier callback already gave is kept.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_rest_keeps_earlier_result(): void {
		$this->setRunningPrivacy( true );
		wp_set_current_user( 0 );
		add_filter( 'rest_pre_dispatch', fn () => new WP_REST_Response( 'earlier', 200 ), -1 );

		$response = $this->dispatch( 'GET', '/wp/v2/posts' );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'earlier', $response->get_data() );
	}

	/**
	 * An empty value from an earlier callback, which WordPress treats as no response, does not let the request through.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_rest_refuses_after_empty_earlier_result(): void {
		$this->setRunningPrivacy( true );
		wp_set_current_user( 0 );
		add_filter( 'rest_pre_dispatch', '__return_false', -1 );

		$this->assertSame( 401, $this->dispatch( 'GET', '/wp/v2/posts' )->get_status() );
	}

	/**
	 * Preflight OPTIONS requests, which browsers send without credentials, are answered as usual.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_rest_answers_options_requests(): void {
		$this->setRunningPrivacy( true );
		wp_set_current_user( 0 );

		$response = $this->dispatch( 'OPTIONS', '/wp/v2/posts' );

		$this->assertSame( 200, $response->get_status() );
		$this->assertArrayHasKey( 'endpoints', $response->get_data() );
	}

	/**
	 * Only true from the filter makes a request public; any other value, truthy or not, keeps it private.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_rest_filter_only_true_keeps_request_public(): void {
		$this->setRunningPrivacy( true );
		wp_set_current_user( 0 );
		$value = null;
		add_filter(
			'openid-connect-generic-private-site-rest-allowed-public',
			function () use ( &$value ) {
				return $value;
			}
		);

		foreach ( [ 1, '1', 'true', 'false', [ 'yes' ], new \WP_Error( 'denied' ), null ] as $value ) {
			$this->assertSame( 401, $this->dispatch( 'GET', '/wp/v2/posts' )->get_status(), var_export( $value, true ) );
		}

		$value = true;
		$this->assertSame( 200, $this->dispatch( 'GET', '/wp/v2/posts' )->get_status() );
	}

	/**
	 * The REST filter's old name, never released, does nothing.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_rest_filter_old_name_does_nothing(): void {
		$this->setRunningPrivacy( true );
		wp_set_current_user( 0 );
		add_filter( 'openid-connect-generic-private-site-rest-is-public', '__return_true' );

		$this->assertSame( 401, $this->dispatch( 'GET', '/wp/v2/posts' )->get_status() );
	}

	/**
	 * The filter receives each request and can keep it public.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_rest_filter_keeps_request_public(): void {
		$this->setRunningPrivacy( true );
		wp_set_current_user( 0 );
		$received = [];
		add_filter(
			'openid-connect-generic-private-site-rest-allowed-public',
			function ( $public, $request ) use ( &$received ) {
				$received[] = [ $public, $request->get_method(), $request->get_route() ];
				return $request->get_route() === '/wp/v2/types';
			},
			10,
			2
		);

		$this->assertSame( 200, $this->dispatch( 'GET', '/wp/v2/types' )->get_status() );
		$this->assertSame( 401, $this->dispatch( 'GET', '/wp/v2/posts' )->get_status() );
		$this->assertSame( [ [ false, 'GET', '/wp/v2/types' ], [ false, 'GET', '/wp/v2/posts' ] ], $received );
	}

	/**
	 * Each request in a batch is checked, even when the batch route itself is kept public.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_rest_checks_each_batch_request(): void {
		$this->setRunningPrivacy( true );
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->dispatch( 'POST', '/batch/v1' )->get_status() );

		add_filter( 'openid-connect-generic-private-site-rest-allowed-public', fn ( $public, $request ) => $request->get_route() === '/batch/v1', 10, 2 );
		$request = new WP_REST_Request( 'POST', '/batch/v1' );
		$request->set_body_params(
			[
				'requests' => [
					[
						'method' => 'POST',
						'path'   => '/wp/v2/posts',
						'body'   => [ 'title' => 'Batched' ],
					],
				],
			]
		);

		$data = rest_get_server()->dispatch( $request )->get_data();

		$this->assertSame( 401, $data['responses'][0]['status'] );
		$this->assertSame( 'rest_not_logged_in', $data['responses'][0]['body']['code'] );
	}

	/**
	 * Responses embedded in a public response are checked on their own.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_rest_checks_embedded_requests(): void {
		$this->setRunningPrivacy( true );
		wp_set_current_user( 0 );
		self::factory()->post->create( [ 'post_author' => self::factory()->user->create() ] );
		add_filter( 'openid-connect-generic-private-site-rest-allowed-public', fn ( $public, $request ) => $request->get_route() === '/wp/v2/posts', 10, 2 );

		$response = $this->dispatch( 'GET', '/wp/v2/posts' );
		$data = rest_get_server()->response_to_data( $response, true );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'rest_not_logged_in', $data[0]['_embedded']['author'][0]['code'] );
	}

	/**
	 * PHP code that calls the REST API itself, outside a REST request, is not refused.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_rest_allows_internal_requests(): void {
		$this->setRunningPrivacy( true );
		wp_set_current_user( 0 );

		$this->assertFalse( wp_is_serving_rest_request() );
		$this->assertSame( 200, rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/posts' ) )->get_status() );
	}

	/**
	 * The plugin registers no REST routes: its login and back-channel logout endpoints are admin-ajax actions and a rewrite handled on parse_request, so refusing the REST API can't block them.
	 */
	public function test_plugin_has_no_rest_routes(): void {
		$routes = array_keys( rest_get_server()->get_routes() );

		$this->assertNotEmpty( $routes );
		foreach ( $routes as $route ) {
			$this->assertStringNotContainsString( 'openid-connect', $route );
			$this->assertStringNotContainsString( 'oidc', $route );
		}
	}

	/**
	 * The pingback methods are removed while privacy mode is on, and every other method is kept.
	 */
	public function test_xmlrpc_pingbacks_removed_when_private(): void {
		$methods = [
			'pingback.ping'                    => 'this:pingback_ping',
			'pingback.extensions.getPingbacks' => 'this:pingback_extensions_getPingbacks',
			'wp.getPosts'                      => 'this:wp_getPosts',
		];

		$this->assertSame( [ 'wp.getPosts' => 'this:wp_getPosts' ], $this->enforcer( true )->xmlrpcMethods( $methods ) );
		$this->assertSame( $methods, $this->enforcer( false )->xmlrpcMethods( $methods ) );
		$this->assertNull( $this->enforcer( true )->xmlrpcMethods( null ) );
	}

	/**
	 * The XML-RPC server offers no pingback methods while privacy mode is on.
	 */
	public function test_xmlrpc_server_without_pingbacks_when_private(): void {
		require_once ABSPATH . WPINC . '/class-IXR.php';
		require_once ABSPATH . WPINC . '/class-wp-xmlrpc-server.php';

		$this->setRunningPrivacy( true );
		$private = ( new \wp_xmlrpc_server() )->methods;
		$this->setRunningPrivacy( false );
		$public = ( new \wp_xmlrpc_server() )->methods;

		$this->assertArrayNotHasKey( 'pingback.ping', $private );
		$this->assertArrayNotHasKey( 'pingback.extensions.getPingbacks', $private );
		$this->assertArrayHasKey( 'wp.getPosts', $private );
		$this->assertArrayHasKey( 'pingback.ping', $public );
	}

	/**
	 * Comments and pings are closed to logged out visitors of a private site, and left as they are otherwise.
	 */
	public function test_comments_and_pings_closed_to_logged_out_visitor(): void {
		wp_set_current_user( 0 );
		$this->assertFalse( $this->enforcer( true )->commentsOpen( true ) );
		$this->assertFalse( $this->enforcer( true )->pingsOpen( true ) );
		$this->assertTrue( $this->enforcer( false )->commentsOpen( true ) );
		$this->assertTrue( $this->enforcer( false )->pingsOpen( true ) );

		wp_set_current_user( self::factory()->user->create() );
		$this->assertTrue( $this->enforcer( true )->commentsOpen( true ) );
		$this->assertTrue( $this->enforcer( true )->pingsOpen( true ) );
		$this->assertFalse( $this->enforcer( true )->commentsOpen( false ) );
	}

	/**
	 * A logged out visitor can't post a comment on a private site; WordPress refuses it before saving it.
	 */
	public function test_logged_out_comment_refused_when_private(): void {
		$post = self::factory()->post->create( [ 'comment_status' => 'open' ] );
		wp_set_current_user( 0 );
		$comment = [
			'comment_post_ID' => $post,
			'author'          => 'Visitor',
			'email'           => 'visitor@example.com',
			'comment'         => 'Hello',
		];

		$this->setRunningPrivacy( true );
		$this->assertFalse( comments_open( $post ) );
		$result = wp_handle_comment_submission( $comment );
		$this->assertWPError( $result );
		$this->assertSame( 'comment_closed', $result->get_error_code() );
		$this->assertSame( 0, (int) get_comments_number( $post ) );

		$this->setRunningPrivacy( true );
		wp_set_current_user( self::factory()->user->create() );
		$this->assertTrue( comments_open( $post ), 'Logged in users can still comment.' );

		$this->setRunningPrivacy( false );
		wp_set_current_user( 0 );
		$this->assertTrue( comments_open( $post ) );
	}

	/**
	 * Comments and pings stay closed on a private site even when other callbacks, at the usual priorities, opened them.
	 */
	public function test_comments_and_pings_closed_over_other_callbacks(): void {
		$post = self::factory()->post->create(
			[
				'comment_status' => 'closed',
				'ping_status'    => 'closed',
			]
		);
		wp_set_current_user( 0 );
		add_filter( 'pings_open', '__return_true', 999 );
		add_filter( 'comments_open', '__return_true', 999 );

		$this->setRunningPrivacy( true );
		$this->assertFalse( pings_open( $post ) );
		$this->assertFalse( comments_open( $post ) );

		// With privacy mode off, the other callbacks' answer stands.
		$this->setRunningPrivacy( false );
		$this->assertTrue( pings_open( $post ) );
		$this->assertTrue( comments_open( $post ) );
	}

	/**
	 * Run the request for a URL, stopping at a redirect before its exit.
	 *
	 * @param string $url The URL.
	 *
	 * @return string|null The redirect location, or null when there was no redirect.
	 */
	private function goToRedirect( string $url ): ?string {
		$stop = function ( string $location ): void {
			throw new RuntimeException( $location );
		};
		add_filter( 'wp_redirect', $stop );
		// go_to() unsets $pagenow, which later tests read.
		$pagenow = $GLOBALS['pagenow'] ?? null;

		try {
			$this->go_to( $url );
			return null;
		} catch ( RuntimeException $redirect ) {
			return $redirect->getMessage();
		} finally {
			remove_filter( 'wp_redirect', $stop );
			$GLOBALS['pagenow'] = $pagenow;
			// The redirect is stopped inside the wp action, which leaves it marked as running.
			$GLOBALS['wp_current_filter'] = [];
		}
	}

	/**
	 * A logged out trackback request on a private site goes to the login page instead of the post's permalink.
	 */
	public function test_trackback_request_redirects_to_login_when_private(): void {
		$post = self::factory()->post->create();
		wp_set_current_user( 0 );
		$trackback = add_query_arg( 'tb', '1', get_permalink( $post ) );

		$this->setRunningPrivacy( true );
		$this->assertStringStartsWith( wp_login_url(), (string) $this->goToRedirect( $trackback ) );
		$this->assertNull( $this->goToRedirect( get_permalink( $post ) ), 'Other requests are left to the page redirect.' );

		$this->setRunningPrivacy( false );
		$this->assertNull( $this->goToRedirect( $trackback ) );

		$this->setRunningPrivacy( true );
		wp_set_current_user( self::factory()->user->create() );
		$this->assertNull( $this->goToRedirect( $trackback ) );
	}
}
