<?php
/**
 * Tests for the log table schema.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Tests\Logging;

use OpenIdConnectGeneric\Logging\LegacyLogMigration;
use OpenIdConnectGeneric\Logging\LogEntry;
use OpenIdConnectGeneric\Logging\LogQuery;
use OpenIdConnectGeneric\Logging\LogRepository;
use OpenIdConnectGeneric\Logging\LogSchema;
use WP_UnitTestCase;

/**
 * Log schema test case.
 */
class LogSchemaTest extends WP_UnitTestCase {

	/**
	 * Where entries are stored.
	 *
	 * @var LogRepository
	 */
	private LogRepository $repository;

	/**
	 * Start each test with an empty log.
	 */
	public function set_up(): void {
		parent::set_up();
		$this->repository = new LogRepository( $GLOBALS['wpdb'], new LogSchema( $GLOBALS['wpdb'], new LegacyLogMigration() ) );
		$this->repository->clear();
	}

	/**
	 * The data of the entries a query finds.
	 *
	 * @param LogQuery $query The query.
	 *
	 * @return list<mixed>
	 */
	private function data( LogQuery $query ): array {
		return array_map( fn ( LogEntry $entry ) => $entry->data, $this->repository->find( $query ) );
	}

	/**
	 * A schema for the test site's table.
	 */
	private function schema(): LogSchema {
		return new LogSchema( $GLOBALS['wpdb'], new LegacyLogMigration() );
	}

	/**
	 * The schema is installed, and legacy logs moved, once per schema version.
	 */
	public function test_ensure_schema_runs_once_per_version(): void {
		$this->assertTrue( $this->schema()->tableExists() );
		$this->assertSame( LogSchema::SCHEMA_VERSION, get_option( LogSchema::SCHEMA_OPTION ), 'The plugin installed the schema when it loaded.' );

		update_option( LegacyLogMigration::LEGACY_OPTION, [ [ 'data' => 'legacy' ] ], false );
		$this->repository->ensureSchema();
		$this->assertNotNull( get_option( LegacyLogMigration::LEGACY_OPTION, null ), 'A current schema does nothing.' );

		delete_option( LogSchema::SCHEMA_OPTION );
		$this->repository->ensureSchema();
		$this->assertSame( LogSchema::SCHEMA_VERSION, get_option( LogSchema::SCHEMA_OPTION ) );
		$this->assertNull( get_option( LegacyLogMigration::LEGACY_OPTION, null ) );
		$this->assertSame( [ 'legacy' ], $this->data( new LogQuery() ) );
	}

	/**
	 * Hold the install lock as if another request had taken it at the given time.
	 *
	 * @param int $at When the lock was taken.
	 */
	private function holdLock( int $at ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", LogSchema::LOCK_OPTION, (string) $at ) );
	}

	/**
	 * While another request installs the schema, this one leaves the legacy logs alone; a lock left too long is taken over.
	 */
	public function test_install_lock(): void {
		delete_option( LogSchema::SCHEMA_OPTION );
		update_option( LegacyLogMigration::LEGACY_OPTION, [ [ 'data' => 'legacy' ] ], false );

		$this->holdLock( time() );
		$this->repository->ensureSchema();
		$this->assertFalse( get_option( LogSchema::SCHEMA_OPTION ) );
		$this->assertNotNull( get_option( LegacyLogMigration::LEGACY_OPTION, null ), 'Another request holds the lock.' );

		global $wpdb;
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s", (string) ( time() - 3600 ), LogSchema::LOCK_OPTION ) );
		$this->repository->ensureSchema();
		$this->assertSame( LogSchema::SCHEMA_VERSION, get_option( LogSchema::SCHEMA_OPTION ), 'A stale lock is taken over.' );
		$this->assertSame( [ 'legacy' ], $this->data( new LogQuery() ) );
		$this->assertNull( $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", LogSchema::LOCK_OPTION ) ), 'The lock is released.' );
	}

	/**
	 * When the table can't be created, the legacy logs are kept and the install waits before trying again.
	 */
	public function test_missing_table_keeps_legacy_logs_and_backs_off(): void {
		delete_option( LogSchema::SCHEMA_OPTION );
		update_option( LegacyLogMigration::LEGACY_OPTION, [ [ 'data' => 'legacy' ] ], false );
		// The test suite creates tables as temporary ones, which SHOW TABLES doesn't list, so this table never appears.
		$database = clone $GLOBALS['wpdb'];
		$database->prefix = 'wptests_nolog_';
		$repository = new LogRepository( $database, new LogSchema( $database, new LegacyLogMigration() ) );

		$repository->ensureSchema();

		$this->assertFalse( get_option( LogSchema::SCHEMA_OPTION ) );
		$this->assertNotNull( get_option( LegacyLogMigration::LEGACY_OPTION, null ) );
		$this->assertNotFalse( get_transient( LogSchema::RETRY_TRANSIENT ) );
	}

	/**
	 * The schema is checked the first time the table is used in a request, for logging before init or on another site.
	 */
	public function test_first_use_checks_schema(): void {
		delete_option( LogSchema::SCHEMA_OPTION );

		( new LogRepository( $GLOBALS['wpdb'], new LogSchema( $GLOBALS['wpdb'], new LegacyLogMigration() ) ) )->insert( new LogEntry( 'early', 1700000000, 0, '/', 'x' ) );

		$this->assertSame( LogSchema::SCHEMA_VERSION, get_option( LogSchema::SCHEMA_OPTION ) );
	}

	/**
	 * A database whose table is under a prefix of its own, with errors kept out of the test output.
	 *
	 * @param string $prefix The table prefix.
	 */
	private function database( string $prefix ): \wpdb {
		$database = clone $GLOBALS['wpdb'];
		$database->prefix = $prefix;
		$database->suppress_errors( true );
		return $database;
	}

	/**
	 * Count the queries run while a callback runs that mention the given text.
	 *
	 * @param string   $text     The text.
	 * @param callable $callback The callback.
	 */
	private function countQueries( string $text, callable $callback ): int {
		$count = 0;
		$spy = function ( $query ) use ( $text, &$count ) {
			if ( str_contains( (string) $query, $text ) ) {
				++$count;
			}
			return $query;
		};
		add_filter( 'query', $spy );

		try {
			$callback();
		} finally {
			remove_filter( 'query', $spy );
		}

		return $count;
	}

	/**
	 * While the back-off holds after a failed install, nothing tries to install again or touch the missing table.
	 */
	public function test_back_off_is_honoured(): void {
		delete_option( LogSchema::SCHEMA_OPTION );
		set_transient( LogSchema::RETRY_TRANSIENT, 1, HOUR_IN_SECONDS );
		$database = $this->database( 'wptests_backoff_' );
		$repository = new LogRepository( $database, new LogSchema( $database, new LegacyLogMigration() ) );

		$queries = $this->countQueries(
			'wptests_backoff_',
			function () use ( $repository ) {
				$repository->ensureSchema();
				$this->assertFalse( $repository->insert( new LogEntry( 'skipped', 1700000000, 0, '/', 'x' ) ) );
				$this->assertSame( [], $repository->find( new LogQuery() ) );
				$this->assertSame( 0, $repository->count( new LogQuery() ) );
			}
		);

		$this->assertSame( 0, $queries );
	}

	/**
	 * The schema is checked once per site in a request, and again for another site.
	 */
	public function test_checked_once_per_site(): void {
		$reads = 0;
		$count = function ( $value ) use ( &$reads ) {
			++$reads;
			return $value;
		};
		add_filter( 'pre_option_' . LogSchema::SCHEMA_OPTION, $count );
		$database = $this->database( $GLOBALS['wpdb']->prefix );
		$repository = new LogRepository( $database, new LogSchema( $database, new LegacyLogMigration() ) );

		$repository->find( new LogQuery() );
		$repository->count( new LogQuery() );
		$this->assertSame( 1, $reads );

		$database->prefix = 'wptests_other_';
		$repository->find( new LogQuery() );
		$this->assertSame( 2, $reads, 'Another site, as after switch_to_blog(), is checked too.' );
	}

	/**
	 * When the table has gone although the schema option says it's installed, a failed write has the next request install it again.
	 */
	public function test_missing_table_is_reinstalled_after_failed_write(): void {
		$this->assertSame( LogSchema::SCHEMA_VERSION, get_option( LogSchema::SCHEMA_OPTION ) );
		$database = $this->database( 'wptests_gone_' );
		$repository = new LogRepository( $database, new LogSchema( $database, new LegacyLogMigration() ) );

		$this->assertFalse( $repository->insert( new LogEntry( 'lost', 1700000000, 0, '/', 'x' ) ) );

		$this->assertFalse( get_option( LogSchema::SCHEMA_OPTION ) );
	}

	/**
	 * A request releases only its own lock, so a request that took over a stale lock keeps it.
	 */
	public function test_releases_only_its_own_lock(): void {
		global $wpdb;
		delete_option( LogSchema::SCHEMA_OPTION );
		// Another request takes the lock over while this one is migrating.
		$takeOver = function ( $value ) use ( $wpdb ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s", 'taken-over', LogSchema::LOCK_OPTION ) );
			return $value;
		};
		add_filter( 'pre_option_' . LegacyLogMigration::LEGACY_OPTION, $takeOver );

		$this->schema()->ensure( $this->repository );

		$this->assertSame( 'taken-over', $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", LogSchema::LOCK_OPTION ) ) );
	}
}
