<?php
/**
 * Tests for the log storage.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Tests\Logging;

use OpenIdConnectGeneric\Logging\LogEntry;
use OpenIdConnectGeneric\Logging\LogQuery;
use OpenIdConnectGeneric\Logging\LogRepository;
use WP_UnitTestCase;

/**
 * Log repository test case.
 */
class LogRepositoryTest extends WP_UnitTestCase {

	/**
	 * The repository under test.
	 *
	 * @var LogRepository
	 */
	private LogRepository $repository;

	/**
	 * Start each test with an empty log.
	 */
	public function set_up(): void {
		parent::set_up();
		$this->repository = new LogRepository( $GLOBALS['wpdb'] );
		$this->repository->clear();
	}

	/**
	 * Store an entry with the given type, user and data.
	 *
	 * @param string $type   The type.
	 * @param mixed  $data   The data.
	 * @param int    $userId The user.
	 * @param string $uri    The URI.
	 */
	private function store( string $type, mixed $data, int $userId = 0, string $uri = '/' ): void {
		$this->assertTrue( $this->repository->insert( new LogEntry( $type, 1700000000, $userId, $uri, $data ) ) );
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
	 * A stored entry reads back with the same values; objects come back as arrays, because data is stored as JSON.
	 */
	public function test_entry_round_trip(): void {
		$this->repository->insert( new LogEntry( 'login', 1700000000, 7, '/callback?state=x', [ 'claim' => 'value' ], 0.5 ) );
		$this->repository->insert( new LogEntry( 'object', 1700000001, 0, '/', (object) [ 'key' => 'value' ] ) );

		[ $object, $login ] = $this->repository->find( new LogQuery() );

		$this->assertSame( 'login', $login->type );
		$this->assertSame( 1700000000, $login->time );
		$this->assertSame( 7, $login->userId );
		$this->assertSame( '/callback?state=x', $login->uri );
		$this->assertSame( [ 'claim' => 'value' ], $login->data );
		$this->assertSame( 0.5, $login->processingTime );
		$this->assertIsInt( $login->id );
		$this->assertSame( [ 'key' => 'value' ], $object->data );
		$this->assertNull( $object->processingTime );
	}

	/**
	 * Data JSON can't encode is stored in its printed form instead of being lost.
	 */
	public function test_unencodable_data_is_stored_printed(): void {
		$this->store( 'odd', [ 'value' => INF ] );

		$data = $this->data( new LogQuery() )[0];

		$this->assertIsString( $data );
		$this->assertStringContainsString( '[value] => INF', $data );
	}

	/**
	 * Stored data that isn't JSON reads back as the stored text.
	 */
	public function test_non_json_data_reads_as_text(): void {
		$GLOBALS['wpdb']->insert(
			$this->repository->tableName(),
			[
				'created' => '2024-01-01 00:00:00',
				'type'    => 'raw',
				'user_id' => 0,
				'uri'     => '/',
				'data'    => 'not json {',
			]
		);

		$this->assertSame( [ 'not json {' ], $this->data( new LogQuery() ) );
	}

	/**
	 * URLs and accented text in the data can be searched as they were logged.
	 */
	public function test_search_matches_urls_and_accents(): void {
		$this->store( 'test', [ 'issuer' => 'https://idp.example.com/realms/a' ] );
		$this->store( 'test', 'café' );

		$this->assertCount( 1, $this->data( new LogQuery( search: 'https://idp.example.com/realms' ) ) );
		$this->assertSame( [ 'café' ], $this->data( new LogQuery( search: 'café' ) ) );
	}

	/**
	 * Processing times keep their precision, and values the database can't store are dropped.
	 */
	public function test_processing_time_precision(): void {
		$this->repository->insert( new LogEntry( 'precise', 1700000000, 0, '/', 'x', 0.123456789 ) );
		$this->repository->insert( new LogEntry( 'infinite', 1700000001, 0, '/', 'y', INF ) );

		[ $infinite, $precise ] = $this->repository->find( new LogQuery() );

		$this->assertSame( 0.123456789, $precise->processingTime );
		$this->assertNull( $infinite->processingTime );
	}

	/**
	 * Values longer than their column are shortened rather than refused.
	 */
	public function test_long_type_is_shortened(): void {
		$this->assertTrue( $this->repository->insert( new LogEntry( str_repeat( 't', 300 ), 1700000000, 0, '/', 'x' ) ) );

		$this->assertSame( 191, strlen( $this->repository->find( new LogQuery() )[0]->type ) );
	}

	/**
	 * Entries come newest first by default, or oldest first, a page at a time.
	 */
	public function test_find_orders_and_pages(): void {
		foreach ( [ 'a', 'b', 'c', 'd', 'e' ] as $data ) {
			$this->store( 'test', $data );
		}

		$this->assertSame( [ 'e', 'd' ], $this->data( new LogQuery( perPage: 2 ) ) );
		$this->assertSame( [ 'c', 'b' ], $this->data( new LogQuery( page: 2, perPage: 2 ) ) );
		$this->assertSame( [ 'a' ], $this->data( new LogQuery( page: 3, perPage: 2 ) ) );
		$this->assertSame( [ 'e', 'd' ], $this->data( new LogQuery( page: 0, perPage: 2 ) ), 'Pages start at 1.' );
		$this->assertSame( [ 'a', 'b' ], $this->data( new LogQuery( perPage: 2, newestFirst: false ) ) );
		$this->assertSame( [], $this->data( new LogQuery( perPage: 0 ) ) );
	}

	/**
	 * Filters by type, user and text narrow both the entries and the count.
	 */
	public function test_filters_and_count(): void {
		$this->store( 'login', 'alice logged in', 1, '/one' );
		$this->store( 'error', 'bad state', 2, '/two' );
		$this->store( 'login', 'bob logged in', 2, '/three' );
		$this->store( 'error', '100% literal', 0, '/four' );

		$this->assertSame( [ 'bob logged in', 'alice logged in' ], $this->data( new LogQuery( type: 'login' ) ) );
		$this->assertSame( [ 'bob logged in', 'bad state' ], $this->data( new LogQuery( userId: 2 ) ) );
		$this->assertSame( [ 'bob logged in' ], $this->data( new LogQuery( type: 'login', userId: 2 ) ) );
		$this->assertSame( [ 'alice logged in' ], $this->data( new LogQuery( search: 'alice' ) ) );
		$this->assertSame( [ 'bad state' ], $this->data( new LogQuery( search: '/two' ) ), 'Search covers the URI.' );
		$this->assertSame( [ '100% literal' ], $this->data( new LogQuery( search: '0%' ) ), 'Wildcards in the search are taken literally.' );

		$this->assertSame( 4, $this->repository->count( new LogQuery() ) );
		$this->assertSame( 2, $this->repository->count( new LogQuery( type: 'error', perPage: 1 ) ), 'The count ignores paging.' );
		$this->assertSame( [ 'error', 'login' ], $this->repository->types() );
	}

	/**
	 * SQL wildcards in a search match only themselves.
	 */
	public function test_search_wildcards_are_literal(): void {
		$this->store( 'test', 'abc' );
		$this->store( 'test', 'a_c' );
		$this->store( 'test', 'x%y' );
		$this->store( 'test', 'xzy' );

		$this->assertSame( [ 'a_c' ], $this->data( new LogQuery( search: 'a_c' ) ) );
		$this->assertSame( [ 'x%y' ], $this->data( new LogQuery( search: 'x%y' ) ) );
	}

	/**
	 * Pruning keeps only the newest entries, and zero keeps none.
	 */
	public function test_prune_keeps_newest(): void {
		foreach ( [ 'a', 'b', 'c' ] as $data ) {
			$this->store( 'test', $data );
		}

		$this->repository->prune( 5 );
		$this->assertSame( 3, $this->repository->count( new LogQuery() ), 'Fewer entries than the limit are all kept.' );

		$this->repository->prune( 2 );
		$this->assertSame( [ 'c', 'b' ], $this->data( new LogQuery() ) );

		$this->repository->prune( 0 );
		$this->assertSame( 0, $this->repository->count( new LogQuery() ) );
	}

	/**
	 * Clearing removes every entry.
	 */
	public function test_clear(): void {
		$this->store( 'test', 'a' );
		$this->repository->clear();

		$this->assertSame( 0, $this->repository->count( new LogQuery() ) );
	}

	/**
	 * Logs from the legacy option move into the table, oldest first, and the option is deleted.
	 */
	public function test_migrates_legacy_option(): void {
		update_option(
			LogRepository::LEGACY_OPTION,
			[
				[
					'type'            => 'old',
					'time'            => 1600000000,
					'user_ID'         => 3,
					'uri'             => '/old',
					'data'            => [ 'kept' => true ],
					'processing_time' => 2,
				],
				'not an entry',
				[ 'data' => 'missing fields' ],
				[
					'type' => 'newer',
					'time' => 1600000100,
					'data' => 'newer',
				],
			],
			false
		);

		$this->assertSame( 3, $this->repository->migrateLegacyOption() );
		$this->assertNull( get_option( LogRepository::LEGACY_OPTION, null ) );

		[ $old, $missing, $newer ] = $this->repository->find( new LogQuery( newestFirst: false ) );
		$this->assertSame( [ 'old', 1600000000, 3, '/old', [ 'kept' => true ], 2.0 ], [ $old->type, $old->time, $old->userId, $old->uri, $old->data, $old->processingTime ] );
		$this->assertSame( [ '', 0, 0, '', 'missing fields', null ], [ $missing->type, $missing->time, $missing->userId, $missing->uri, $missing->data, $missing->processingTime ] );
		$this->assertSame( 'newer', $newer->data );
	}

	/**
	 * Entries the table refuses stay in the legacy option, so nothing is lost.
	 */
	public function test_refused_legacy_entries_stay_in_option(): void {
		update_option(
			LogRepository::LEGACY_OPTION,
			[
				[ 'data' => 'moves' ],
				[ 'data' => 'refuse-me' ],
			],
			false
		);
		$table = $this->repository->tableName();
		$refuse = fn ( $query ) => str_contains( (string) $query, "INSERT INTO `{$table}`" ) && str_contains( (string) $query, 'refuse-me' ) ? '' : $query;
		add_filter( 'query', $refuse );

		try {
			$this->assertSame( 1, $this->repository->migrateLegacyOption() );
		} finally {
			remove_filter( 'query', $refuse );
		}

		$this->assertSame( [ [ 'data' => 'refuse-me' ] ], get_option( LogRepository::LEGACY_OPTION ) );
		$this->assertSame( [ 'moves' ], $this->data( new LogQuery() ) );
	}

	/**
	 * A legacy option that isn't a list is dropped, and no option means nothing to move.
	 */
	public function test_malformed_or_missing_legacy_option(): void {
		$this->assertSame( 0, $this->repository->migrateLegacyOption() );

		update_option( LogRepository::LEGACY_OPTION, 'corrupted', false );
		$this->assertSame( 0, $this->repository->migrateLegacyOption() );
		$this->assertNull( get_option( LogRepository::LEGACY_OPTION, null ) );
		$this->assertSame( 0, $this->repository->count( new LogQuery() ) );
	}

	/**
	 * The schema is installed, and legacy logs moved, once per schema version.
	 */
	public function test_ensure_schema_runs_once_per_version(): void {
		$this->assertTrue( $this->repository->tableExists() );
		$this->assertSame( LogRepository::SCHEMA_VERSION, get_option( LogRepository::SCHEMA_OPTION ), 'The plugin installed the schema when it loaded.' );

		update_option( LogRepository::LEGACY_OPTION, [ [ 'data' => 'legacy' ] ], false );
		$this->repository->ensureSchema();
		$this->assertNotNull( get_option( LogRepository::LEGACY_OPTION, null ), 'A current schema does nothing.' );

		delete_option( LogRepository::SCHEMA_OPTION );
		$this->repository->ensureSchema();
		$this->assertSame( LogRepository::SCHEMA_VERSION, get_option( LogRepository::SCHEMA_OPTION ) );
		$this->assertNull( get_option( LogRepository::LEGACY_OPTION, null ) );
		$this->assertSame( [ 'legacy' ], $this->data( new LogQuery() ) );
	}

	/**
	 * Hold the install lock as if another request had taken it at the given time.
	 *
	 * @param int $at When the lock was taken.
	 */
	private function holdLock( int $at ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", LogRepository::LOCK_OPTION, (string) $at ) );
	}

	/**
	 * While another request installs the schema, this one leaves the legacy logs alone; a lock left too long is taken over.
	 */
	public function test_install_lock(): void {
		delete_option( LogRepository::SCHEMA_OPTION );
		update_option( LogRepository::LEGACY_OPTION, [ [ 'data' => 'legacy' ] ], false );

		$this->holdLock( time() );
		$this->repository->ensureSchema();
		$this->assertFalse( get_option( LogRepository::SCHEMA_OPTION ) );
		$this->assertNotNull( get_option( LogRepository::LEGACY_OPTION, null ), 'Another request holds the lock.' );

		global $wpdb;
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s", (string) ( time() - 3600 ), LogRepository::LOCK_OPTION ) );
		$this->repository->ensureSchema();
		$this->assertSame( LogRepository::SCHEMA_VERSION, get_option( LogRepository::SCHEMA_OPTION ), 'A stale lock is taken over.' );
		$this->assertSame( [ 'legacy' ], $this->data( new LogQuery() ) );
		$this->assertNull( $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", LogRepository::LOCK_OPTION ) ), 'The lock is released.' );
	}

	/**
	 * When the table can't be created, the legacy logs are kept and the install waits before trying again.
	 */
	public function test_missing_table_keeps_legacy_logs_and_backs_off(): void {
		delete_option( LogRepository::SCHEMA_OPTION );
		update_option( LogRepository::LEGACY_OPTION, [ [ 'data' => 'legacy' ] ], false );
		// The test suite creates tables as temporary ones, which SHOW TABLES doesn't list, so this table never appears.
		$database = clone $GLOBALS['wpdb'];
		$database->prefix = 'wptests_nolog_';
		$repository = new LogRepository( $database );

		$repository->ensureSchema();

		$this->assertFalse( get_option( LogRepository::SCHEMA_OPTION ) );
		$this->assertNotNull( get_option( LogRepository::LEGACY_OPTION, null ) );
		$this->assertNotFalse( get_transient( LogRepository::RETRY_TRANSIENT ) );
	}

	/**
	 * The schema is checked the first time the table is used in a request, for logging before init or on another site.
	 */
	public function test_first_use_checks_schema(): void {
		delete_option( LogRepository::SCHEMA_OPTION );

		( new LogRepository( $GLOBALS['wpdb'] ) )->insert( new LogEntry( 'early', 1700000000, 0, '/', 'x' ) );

		$this->assertSame( LogRepository::SCHEMA_VERSION, get_option( LogRepository::SCHEMA_OPTION ) );
	}
}
