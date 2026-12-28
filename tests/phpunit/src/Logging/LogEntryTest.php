<?php
/**
 * Tests for log entries.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Tests\Logging;

use OpenIdConnectGeneric\Logging\LogEntry;
use WP_UnitTestCase;

/**
 * Log entry test case.
 */
class LogEntryTest extends WP_UnitTestCase {

	/**
	 * An entry converts to the array shape the 3.x logger returned.
	 */
	public function test_legacy_array(): void {
		$entry = new LogEntry( 'type', 1700000000, 5, '/uri', [ 'a' => 1 ], 0.5, 9 );

		$this->assertSame(
			[
				'type'            => 'type',
				'time'            => 1700000000,
				'user_ID'         => 5,
				'uri'             => '/uri',
				'data'            => [ 'a' => 1 ],
				'processing_time' => 0.5,
			],
			$entry->toLegacyArray()
		);
	}
}
