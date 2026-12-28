<?php
/**
 * Tests for the login button settings.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Tests\Login;

use OpenID_Connect_Generic_Option_Settings;
use OpenIdConnectGeneric\Container\Container;
use OpenIdConnectGeneric\Login\LoginButtonSettings;
use OpenIdConnectGeneric\Login\LoginServiceProvider;
use OpenIdConnectGeneric\Settings\LegacySettingsReader;
use OpenIdConnectGeneric\Settings\SettingsReaderInterface;
use WP_UnitTestCase;

/**
 * Login button settings test case.
 */
class LoginButtonSettingsTest extends WP_UnitTestCase {

	/**
	 * Build the settings over the given values.
	 *
	 * @param array<string, mixed> $values The settings values.
	 */
	private function settings( array $values ): LoginButtonSettings {
		$object = new OpenID_Connect_Generic_Option_Settings( $values );
		return new LoginButtonSettings( new LegacySettingsReader( fn () => $object ) );
	}

	/**
	 * The admin's button text is used as it is.
	 */
	public function test_button_text_from_setting(): void {
		$this->assertSame( ' Sign in ', $this->settings( [ 'login_button_text' => ' Sign in ' ] )->buttonText() );
	}

	/**
	 * Blank or missing text falls back to the default text.
	 *
	 * @dataProvider blank_texts
	 *
	 * @param array<string, mixed> $values The settings values.
	 */
	public function test_blank_button_text_uses_default( array $values ): void {
		$this->assertSame( 'Login with OpenID Connect', $this->settings( $values )->buttonText() );
	}

	/**
	 * Settings whose button text counts as blank.
	 *
	 * @return array<string, array{array<string, mixed>}>
	 */
	public function blank_texts(): array {
		return [
			'missing' => [ [] ],
			'empty'   => [ [ 'login_button_text' => '' ] ],
			'spaces'  => [ [ 'login_button_text' => '   ' ] ],
			'null'    => [ [ 'login_button_text' => null ] ],
		];
	}

	/**
	 * The icon URL comes from the setting, and is empty when there is none.
	 */
	public function test_icon_url(): void {
		$this->assertSame( 'https://site.example.com/icon.svg', $this->settings( [ 'login_button_icon' => 'https://site.example.com/icon.svg' ] )->iconUrl() );
		$this->assertSame( '', $this->settings( [] )->iconUrl() );
	}

	/**
	 * The login provider registers the settings over the container's settings reader.
	 */
	public function test_provider_registers_settings(): void {
		$object = new OpenID_Connect_Generic_Option_Settings( [ 'login_button_text' => 'Registered' ] );
		$container = new Container();
		$container->set( SettingsReaderInterface::class, fn () => new LegacySettingsReader( fn () => $object ) );

		( new LoginServiceProvider() )->register( $container );

		$this->assertSame( 'Registered', $container->get( LoginButtonSettings::class )->buttonText() );
	}
}
