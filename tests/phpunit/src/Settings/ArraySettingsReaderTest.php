<?php
/**
 * Tests for the settings reader over fixed values.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Tests\Settings;

use OpenIdConnectGeneric\Settings\ArraySettingsReader;
use WP_UnitTestCase;

/**
 * Array settings reader test case.
 */
class ArraySettingsReaderTest extends WP_UnitTestCase {

	/**
	 * Values read back as given; unknown keys read as null and aren't present.
	 */
	public function test_get_and_has(): void {
		$reader = new ArraySettingsReader(
			[
				'set'  => 'value',
				'null' => null,
			]
		);

		$this->assertSame( 'value', $reader->get( 'set' ) );
		$this->assertNull( $reader->get( 'unknown' ) );
		$this->assertTrue( $reader->has( 'null' ) );
		$this->assertFalse( $reader->has( 'unknown' ) );
	}
}
