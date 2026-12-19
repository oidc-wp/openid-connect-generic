<?php
/**
 * Tests for the log storage.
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
		$this->repository = new LogRepository( $GLOBALS['wpdb'], new LogSchema( $GLOBALS['wpdb'], new LegacyLogMigration() ) );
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
		$this->store( 'login', 'redirect', 0, '/cb?redirect_to=https%3A%2F%2Fsite.example.com%2Fwp-admin%2F' );
		$this->assertSame( [ 'redirect' ], $this->data( new LogQuery( search: 'https://site.example.com/wp-admin/' ) ), 'A search as shown also finds its encoded form.' );
		$this->assertSame( [ 'redirect' ], $this->data( new LogQuery( search: 'https%3A%2F%2Fsite' ) ), 'An encoded search finds itself.' );

		$this->assertSame( 5, $this->repository->count( new LogQuery() ) );
		$this->assertSame( 2, $this->repository->count( new LogQuery( type: 'error', perPage: 1 ) ), 'The count ignores paging.' );
		$this->assertSame( [ 'error', 'login' ], $this->repository->types() );
		$this->assertSame( 1, $this->repository->count( new LogQuery( search: 'https://site.example.com/wp-admin/' ) ) );
		$this->assertSame( [ 0, 1, 2 ], $this->repository->userIds() );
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
	 * On a table whose charset can't hold some characters, the data is stored escaped and still reads back as logged.
	 */
	public function test_data_escaped_for_narrow_charset(): void {
		$database = clone $GLOBALS['wpdb'];
		$database->prefix = 'wptests_utf8_';
		$table = $database->prefix . 'openid_connect_generic_logs';
		// The test suite makes this a temporary table.
		$database->query( "CREATE TABLE {$table} ( id bigint(20) unsigned NOT NULL AUTO_INCREMENT, created datetime NOT NULL, type varchar(191) NOT NULL DEFAULT '', user_id bigint(20) unsigned NOT NULL DEFAULT 0, uri text NOT NULL, data longtext NOT NULL, processing_time double DEFAULT NULL, PRIMARY KEY  (id) ) DEFAULT CHARSET=utf8mb3" );
		$repository = new LogRepository( $database, new LogSchema( $database, new LegacyLogMigration() ) );

		$this->assertTrue( $repository->insert( new LogEntry( 'wide', 1700000000, 0, '/', [ 'text' => "smile \u{1F600} café" ] ) ) );

		$this->assertSame( [ 'text' => "smile \u{1F600} café" ], $repository->find( new LogQuery() )[0]->data );
		$this->assertStringContainsString( '\\ud83d', (string) $database->get_var( "SELECT data FROM {$table}" ) );
	}
}
