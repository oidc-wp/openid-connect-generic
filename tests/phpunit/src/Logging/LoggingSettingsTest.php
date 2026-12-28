<?php
/**
 * Tests for the logging settings.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Tests\Logging;

use OpenIdConnectGeneric\Logging\LoggingSettings;
use OpenIdConnectGeneric\Settings\ArraySettingsReader;
use WP_UnitTestCase;

/**
 * Logging settings test case.
 */
class LoggingSettingsTest extends WP_UnitTestCase {

	/**
	 * Logging is on for any truthy setting.
	 */
	public function test_is_enabled(): void {
		$this->assertTrue( ( new LoggingSettings( new ArraySettingsReader( [ 'enable_logging' => '1' ] ) ) )->isEnabled() );
		$this->assertFalse( ( new LoggingSettings( new ArraySettingsReader( [ 'enable_logging' => 0 ] ) ) )->isEnabled() );
		$this->assertFalse( ( new LoggingSettings( new ArraySettingsReader( [] ) ) )->isEnabled() );
	}

	/**
	 * The limit is a number, 10000 when it isn't set.
	 */
	public function test_limit(): void {
		$this->assertSame( 25, ( new LoggingSettings( new ArraySettingsReader( [ 'log_limit' => '25' ] ) ) )->limit() );
		$this->assertSame( 0, ( new LoggingSettings( new ArraySettingsReader( [ 'log_limit' => 0 ] ) ) )->limit() );
		$this->assertSame( 10000, ( new LoggingSettings( new ArraySettingsReader( [] ) ) )->limit() );
	}

	/**
	 * Verbose logging is off unless set.
	 */
	public function test_is_verbose(): void {
		$this->assertTrue( ( new LoggingSettings( new ArraySettingsReader( [ 'verbose_logging' => '1' ] ) ) )->isVerbose() );
		$this->assertFalse( ( new LoggingSettings( new ArraySettingsReader( [ 'verbose_logging' => 0 ] ) ) )->isVerbose() );
		$this->assertFalse( ( new LoggingSettings( new ArraySettingsReader( [] ) ) )->isVerbose() );
	}
}
