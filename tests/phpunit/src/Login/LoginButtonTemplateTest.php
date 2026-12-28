<?php
/**
 * Tests for the login button template.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Tests\Login;

use OpenID_Connect_Generic;
use OpenIdConnectGeneric\View\Renderer;
use WP_UnitTestCase;

/**
 * Login button template test case.
 */
class LoginButtonTemplateTest extends WP_UnitTestCase {

	/**
	 * Render the login button template through the plugin's renderer.
	 *
	 * @param array<string, mixed> $context The template's values.
	 */
	private function render( array $context ): string {
		return OpenID_Connect_Generic::container()->get( Renderer::class )->render( 'Login/login-button', $context );
	}

	/**
	 * Without an icon, the button is the link and its escaped text.
	 */
	public function test_button_without_icon(): void {
		$this->assertSame(
			'<div class="openid-connect-generic--login-button openid-connect-login-button" style="margin: 1em 0; text-align: center;">' . "\n"
			. "\t" . '<a class="button button-large" rel="nofollow" href="https://idp.example.com/authorize?a=1&#038;b=2">Log &lt;in&gt;</a>' . "\n"
			. '</div>',
			$this->render(
				[
					'url'       => 'https://idp.example.com/authorize?a=1&b=2',
					'text'      => 'Log <in>',
					'show_icon' => false,
				]
			)
		);
	}

	/**
	 * With an icon, the icon's span comes before the text, keeping the deprecated class beside the new one.
	 */
	public function test_button_with_icon(): void {
		$this->assertSame(
			'<div class="openid-connect-generic--login-button openid-connect-login-button" style="margin: 1em 0; text-align: center;">' . "\n"
			. "\t" . '<a class="button button-large" rel="nofollow" href="https://idp.example.com/authorize"><span class="openid-connect-generic--login-button-icon openid-connect-login-button-icon" aria-hidden="true"></span>Log in</a>' . "\n"
			. '</div>',
			$this->render(
				[
					'url'       => 'https://idp.example.com/authorize',
					'text'      => 'Log in',
					'show_icon' => true,
				]
			)
		);
	}

	/**
	 * A URL with an unsafe scheme is removed rather than printed.
	 */
	public function test_unsafe_url_is_dropped(): void {
		$this->assertStringContainsString(
			'href="">',
			$this->render(
				[
					'url'       => 'javascript:alert(1)',
					'text'      => 'Log in',
					'show_icon' => false,
				]
			)
		);
	}
}
