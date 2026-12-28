<?php
/**
 * Tests for privacy mode's settings.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Tests\PrivateSite;

use OpenID_Connect_Generic_Option_Settings;
use OpenIdConnectGeneric\PrivateSite\PrivateSiteSettings;
use OpenIdConnectGeneric\Settings\LegacySettingsReader;
use WP_UnitTestCase;

/**
 * Privacy mode settings test case.
 */
class PrivateSiteSettingsTest extends WP_UnitTestCase {

	/**
	 * Privacy mode is on for any truthy setting and off otherwise, as the 3.x settings stored it.
	 *
	 * @dataProvider enforce_privacy_values
	 *
	 * @param array<string, mixed> $values   The settings values.
	 * @param bool                 $expected Whether privacy mode is on.
	 */
	public function test_is_enabled( array $values, bool $expected ): void {
		$object = new OpenID_Connect_Generic_Option_Settings( $values );
		$settings = new PrivateSiteSettings( new LegacySettingsReader( fn () => $object ) );

		$this->assertSame( $expected, $settings->isEnabled() );
	}

	/**
	 * Stored values of enforce_privacy.
	 *
	 * @return array<string, array{array<string, mixed>, bool}>
	 */
	public function enforce_privacy_values(): array {
		return [
			'missing'    => [ [], false ],
			'zero'       => [ [ 'enforce_privacy' => 0 ], false ],
			'string 0'   => [ [ 'enforce_privacy' => '0' ], false ],
			'empty'      => [ [ 'enforce_privacy' => '' ], false ],
			'one'        => [ [ 'enforce_privacy' => 1 ], true ],
			'string 1'   => [ [ 'enforce_privacy' => '1' ], true ],
			'true'       => [ [ 'enforce_privacy' => true ], true ],
		];
	}
}
