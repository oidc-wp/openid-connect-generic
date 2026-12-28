<?php
/**
 * Tests for the logger.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Tests\Logging;

use OpenIdConnectGeneric\Logging\LegacyLogMigration;
use OpenIdConnectGeneric\Logging\LogEntry;
use OpenIdConnectGeneric\Logging\Logger;
use OpenIdConnectGeneric\Logging\LoggingSettings;
use OpenIdConnectGeneric\Logging\LogQuery;
use OpenIdConnectGeneric\Logging\LogRepository;
use OpenIdConnectGeneric\Logging\LogSchema;
use OpenIdConnectGeneric\Settings\ArraySettingsReader;
use WP_Error;
use WP_UnitTestCase;

/**
 * Logger test case.
 */
class LoggerTest extends WP_UnitTestCase {

	/**
	 * Where the loggers under test store entries.
	 *
	 * @var LogRepository
	 */
	private LogRepository $repository;

	/**
	 * The request URI before a test changed it.
	 *
	 * @var mixed
	 */
	private mixed $requestUri;

	/**
	 * Start each test with an empty log.
	 */
	public function set_up(): void {
		parent::set_up();
		$this->repository = new LogRepository( $GLOBALS['wpdb'], new LogSchema( $GLOBALS['wpdb'], new LegacyLogMigration() ) );
		$this->repository->clear();
		$this->requestUri = $_SERVER['REQUEST_URI'] ?? null;
	}

	/**
	 * Put back the request URI, which later tests read.
	 */
	public function tear_down(): void {
		if ( $this->requestUri === null ) {
			unset( $_SERVER['REQUEST_URI'] );
		} else {
			$_SERVER['REQUEST_URI'] = $this->requestUri;
		}
		parent::tear_down();
	}

	/**
	 * Build a logger with the given settings.
	 *
	 * @param bool   $enabled     Whether logging is enabled.
	 * @param int    $limit       How many entries to keep.
	 * @param string $defaultType The default type.
	 * @param bool   $verbose     Whether routine events are logged too.
	 */
	private function logger( bool $enabled = true, int $limit = 10, string $defaultType = 'none', bool $verbose = false ): Logger {
		$settings = new LoggingSettings(
			new ArraySettingsReader(
				[
					'enable_logging'  => $enabled,
					'log_limit'       => $limit,
					'verbose_logging' => $verbose,
				]
			)
		);
		return new Logger( $this->repository, $settings, $defaultType );
	}

	/**
	 * The stored entries, oldest first.
	 *
	 * @return LogEntry[]
	 */
	private function stored(): array {
		return $this->repository->find( new LogQuery( newestFirst: false ) );
	}

	/**
	 * Nothing is stored while logging is disabled.
	 */
	public function test_disabled_logs_nothing(): void {
		$this->assertFalse( $this->logger( false )->log( 'ignored' ) );
		$this->assertSame( [], $this->stored() );
	}

	/**
	 * Logging stores the entry and keeps the log to its limit.
	 */
	public function test_log_stores_and_prunes(): void {
		$logger = $this->logger( true, 2 );

		$this->assertTrue( $logger->log( 'first' ) );
		$logger->log( 'second' );
		$logger->log( 'third' );

		$this->assertSame( [ 'second', 'third' ], array_map( fn ( LogEntry $entry ) => $entry->data, $this->stored() ) );
	}

	/**
	 * With a limit of zero, an entry is written and then pruned, as before.
	 */
	public function test_zero_limit_keeps_nothing(): void {
		$this->assertTrue( $this->logger( true, 0 )->log( 'gone' ) );
		$this->assertSame( [], $this->stored() );
	}

	/**
	 * How an entry's type is chosen.
	 */
	public function test_entry_type_rules(): void {
		$logger = $this->logger( true, 10, 'fallback' );

		$this->assertSame( 'fallback', $logger->entry( 'data' )->type );

		$fromData = $logger->entry( [ 'type' => 'from-data', 'detail' => 'kept' ] );
		$this->assertSame( 'from-data', $fromData->type );
		$this->assertSame( [ 'detail' => 'kept' ], $fromData->data );

		$error = $logger->entry( new WP_Error( 'error-code', 'Error message' ) );
		$this->assertSame( 'error-code', $error->type );
		$this->assertSame( 'Error message', $error->data );

		$explicit = $logger->entry( [ 'type' => 'ignored' ], 'explicit' );
		$this->assertSame( 'explicit', $explicit->type );
		$this->assertSame( [ 'type' => 'ignored' ], $explicit->data );
	}

	/**
	 * The time, user and request URI an entry gets when they aren't given.
	 */
	public function test_entry_fills_in_time_user_and_uri(): void {
		$user = self::factory()->user->create();
		wp_set_current_user( $user );
		$_SERVER['REQUEST_URI'] = '/callback?CODE=secret&state=abc';
		$before = time();

		$entry = $this->logger()->entry( 'data', null, 1.5 );

		$this->assertGreaterThanOrEqual( $before, $entry->time );
		$this->assertSame( $user, $entry->userId );
		$this->assertSame( '/callback?code=&state=abc', $entry->uri, 'The authorization code is removed, whatever its case.' );
		$this->assertSame( 1.5, $entry->processingTime );

		$given = $this->logger()->entry( 'data', null, null, 1600000000, 0, '/given' );
		$this->assertSame( [ 1600000000, 0, '/given' ], [ $given->time, $given->userId, $given->uri ] );

		unset( $_SERVER['REQUEST_URI'] );
		$this->assertSame( 'Unknown', $this->logger()->entry( 'data' )->uri );
	}

	/**
	 * Routine event types are stored only with verbose logging; other types are stored either way.
	 */
	public function test_verbose_types_need_verbose_logging(): void {
		$quiet = $this->logger();
		foreach ( Logger::VERBOSE_TYPES as $type ) {
			$this->assertFalse( $quiet->log( 'routine', $type ), "{$type} is skipped." );
		}
		$this->assertTrue( $quiet->log( 'kept', 'login-success' ) );
		$this->assertSame( [ 'login-success' ], array_map( fn ( LogEntry $entry ) => $entry->type, $this->stored() ) );

		$this->repository->clear();
		$verbose = $this->logger( verbose: true );
		foreach ( Logger::VERBOSE_TYPES as $type ) {
			$this->assertTrue( $verbose->log( 'routine', $type ), "{$type} is stored." );
		}
		$this->assertSame( Logger::VERBOSE_TYPES, array_map( fn ( LogEntry $entry ) => $entry->type, $this->stored() ) );
	}

	/**
	 * The verbose types are the routine and repeated events the plugin logs, by their current names.
	 */
	public function test_verbose_types(): void {
		$this->assertSame( [ 'authentication-url-built', 'shortcode-endpoint-ignored', 'token-request', 'token-refresh', 'userinfo-request' ], Logger::VERBOSE_TYPES );
	}
}
