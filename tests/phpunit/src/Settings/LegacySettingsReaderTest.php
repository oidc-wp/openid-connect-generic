<?php
/**
 * Tests for the settings reader over the 3.x settings object.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Tests\Settings;

use OpenID_Connect_Generic_Option_Settings;
use OpenIdConnectGeneric\Settings\LegacySettingsReader;
use WP_UnitTestCase;

/**
 * Legacy settings reader test case.
 */
class LegacySettingsReaderTest extends WP_UnitTestCase {

	/**
	 * Build a settings object with the given defaults.
	 *
	 * @param array<string, mixed> $values The settings values.
	 */
	private function settings( array $values ): OpenID_Connect_Generic_Option_Settings {
		return new OpenID_Connect_Generic_Option_Settings( $values );
	}

	/**
	 * The reader returns the settings object's values.
	 */
	public function test_get_returns_current_values(): void {
		$settings = $this->settings( [ 'example_text' => 'value', 'example_number' => 5 ] );
		$reader = new LegacySettingsReader( fn () => $settings );

		$this->assertSame( 'value', $reader->get( 'example_text' ) );
		$this->assertSame( 5, $reader->get( 'example_number' ) );
	}

	/**
	 * A value changed on the object after the reader was built is what the reader returns, as when the login preview applies its values.
	 */
	public function test_get_reflects_a_change_in_place(): void {
		$settings = $this->settings( [ 'example_text' => 'saved' ] );
		$reader = new LegacySettingsReader( fn () => $settings );

		$settings->example_text = 'preview';

		$this->assertSame( 'preview', $reader->get( 'example_text' ) );
	}

	/**
	 * A replacement object returned by the closure is what the reader reads, as when the settings filter returns a new object.
	 */
	public function test_get_reflects_a_replaced_object(): void {
		$current = $this->settings( [ 'example_text' => 'original' ] );
		$reader = new LegacySettingsReader(
			function () use ( &$current ) {
				return $current;
			}
		);

		$this->assertSame( 'original', $reader->get( 'example_text' ) );

		$current = $this->settings( [ 'example_text' => 'filtered' ] );

		$this->assertSame( 'filtered', $reader->get( 'example_text' ) );
	}

	/**
	 * An unknown key reads as null and is reported as missing.
	 */
	public function test_unknown_key(): void {
		$reader = new LegacySettingsReader( fn () => $this->settings( [] ) );

		$this->assertNull( $reader->get( 'missing' ) );
		$this->assertFalse( $reader->has( 'missing' ) );
	}

	/**
	 * A key that exists with a null value is reported as present, so callers can tell it from an unknown key.
	 */
	public function test_has_known_keys_including_null_values(): void {
		$reader = new LegacySettingsReader( fn () => $this->settings( [ 'example_text' => 'value', 'example_null' => null ] ) );

		$this->assertTrue( $reader->has( 'example_text' ) );
		$this->assertTrue( $reader->has( 'example_null' ) );
		$this->assertNull( $reader->get( 'example_null' ) );
	}

	/**
	 * Settings added through the settings filter, outside the defaults, are readable.
	 */
	public function test_reads_keys_added_after_construction(): void {
		$settings = $this->settings( [] );
		$reader = new LegacySettingsReader( fn () => $settings );

		$settings->example_added = 'added';

		$this->assertTrue( $reader->has( 'example_added' ) );
		$this->assertSame( 'added', $reader->get( 'example_added' ) );
	}
}
