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
use RuntimeException;
use WP_UnitTestCase;

/**
 * Privacy enforcer test case.
 */
class PrivacyEnforcerTest extends WP_UnitTestCase {

	/**
	 * Clean up the request.
	 */
	public function tear_down(): void {
		unset( $_GET['action'] );
		parent::tear_down();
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
	 * The login callback's ajax request is not redirected, so login can complete.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_allows_authorize_ajax_action(): void {
		define( 'DOING_AJAX', true );
		wp_set_current_user( 0 );
		$_GET['action'] = 'openid-connect-authorize';

		$this->assertNull( $this->redirect( $this->enforcer( true ) ) );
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
}
