<?php
/**
 * Tests for the logs list table.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Tests\Admin;

use OpenID_Connect_Generic;
use OpenIdConnectGeneric\Admin\LogsListTable;
use OpenIdConnectGeneric\Logging\LogEntry;
use OpenIdConnectGeneric\Logging\LogQuery;
use OpenIdConnectGeneric\Logging\LogRepository;
use WP_UnitTestCase;

/**
 * Logs list table test case.
 */
class LogsListTableTest extends WP_UnitTestCase {

	/**
	 * The plugin's log storage.
	 *
	 * @var LogRepository
	 */
	private LogRepository $repository;

	/**
	 * Start each test with an empty log and no request arguments.
	 */
	public function set_up(): void {
		parent::set_up();
		$this->repository = OpenID_Connect_Generic::container()->get( LogRepository::class );
		$this->repository->clear();
		$_GET = [];
	}

	/**
	 * Clear the request arguments a test set.
	 */
	public function tear_down(): void {
		$_GET = [];
		parent::tear_down();
	}

	/**
	 * A table over the plugin's log storage.
	 *
	 * @param int $perPage How many entries a page shows.
	 */
	private function table( int $perPage = 20 ): LogsListTable {
		return new LogsListTable( $this->repository, $perPage, 'settings_page_openid-connect-generic-logs' );
	}

	/**
	 * Request arguments and the query they make.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: LogQuery}>
	 */
	public function requestProvider(): array {
		return [
			'nothing'                  => [ [], new LogQuery( perPage: 10 ) ],
			'type'                     => [ [ 'log_type' => 'error' ], new LogQuery( type: 'error', perPage: 10 ) ],
			'empty type'               => [ [ 'log_type' => '' ], new LogQuery( perPage: 10 ) ],
			'type with markup'         => [ [ 'log_type' => '<b>error</b>' ], new LogQuery( type: 'error', perPage: 10 ) ],
			'user'                     => [ [ 'log_user' => '7' ], new LogQuery( userId: 7, perPage: 10 ) ],
			'visitors'                 => [ [ 'log_user' => '0' ], new LogQuery( userId: 0, perPage: 10 ) ],
			'empty user'               => [ [ 'log_user' => '' ], new LogQuery( perPage: 10 ) ],
			'negative user'            => [ [ 'log_user' => '-1' ], new LogQuery( perPage: 10 ) ],
			'user that is not a number' => [ [ 'log_user' => '7abc' ], new LogQuery( perPage: 10 ) ],
			'search'                   => [ [ 's' => '  state  ' ], new LogQuery( search: 'state', perPage: 10 ) ],
			'blank search'             => [ [ 's' => '   ' ], new LogQuery( perPage: 10 ) ],
			'page'                     => [ [ 'paged' => '3' ], new LogQuery( page: 3, perPage: 10 ) ],
			'page zero'                => [ [ 'paged' => '0' ], new LogQuery( perPage: 10 ) ],
			'arrays are ignored'       => [ [ 'log_type' => [ 'x' ], 'log_user' => [ '1' ], 's' => [ 'y' ], 'paged' => [ '2' ] ], new LogQuery( perPage: 10 ) ],
		];
	}

	/**
	 * The request's filters, search and page become the query, and values that can't be valid are dropped.
	 *
	 * @dataProvider requestProvider
	 *
	 * @param array<string, mixed> $request  The request arguments.
	 * @param LogQuery             $expected The query.
	 */
	public function test_query_from_request( array $request, LogQuery $expected ): void {
		$this->assertEquals( $expected, LogsListTable::queryFromRequest( $request, 10 ) );
	}

	/**
	 * A per page of zero or less still shows entries.
	 */
	public function test_query_shows_at_least_one_per_page(): void {
		$this->assertSame( 1, LogsListTable::queryFromRequest( [], 0 )->perPage );
	}

	/**
	 * The rows are the repository's entries for the request, and paging counts every match.
	 */
	public function test_rows_come_from_the_repository(): void {
		foreach ( [ 'a', 'b', 'c' ] as $data ) {
			$this->repository->insert( new LogEntry( 'error', 1700000000, 0, '/', $data ) );
		}
		$this->repository->insert( new LogEntry( 'login', 1700000000, 0, '/', 'other' ) );
		$_GET = [
			'log_type' => 'error',
			'paged'    => '2',
		];

		$table = $this->table( 2 );
		$table->prepare_items();

		$this->assertSame( [ 'a' ], array_map( fn ( LogEntry $entry ) => $entry->data, $table->items ) );
		$this->assertSame( 3, $table->get_pagination_arg( 'total_items' ) );
		$this->assertSame( 2, $table->get_pagination_arg( 'total_pages' ) );
	}

	/**
	 * The user column names visitors, links users to their profile and names deleted users.
	 */
	public function test_user_column(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$userId = self::factory()->user->create( [ 'user_login' => 'logged.user' ] );
		$table = $this->table();

		$this->assertSame( 'Visitor', $table->column_user( new LogEntry( 'x', 0, 0, '/', '' ) ) );
		$this->assertSame(
			'<a href="' . esc_url( get_edit_user_link( $userId ) ) . '">logged.user</a>',
			$table->column_user( new LogEntry( 'x', 0, $userId, '/', '' ) )
		);
		$this->assertSame( 'Deleted user #999999', $table->column_user( new LogEntry( 'x', 0, 999999, '/', '' ) ) );
	}

	/**
	 * A user who can't edit the logged user sees the name without a link.
	 */
	public function test_user_column_without_edit_access(): void {
		wp_set_current_user( 0 );
		$userId = self::factory()->user->create( [ 'user_login' => 'plain' ] );

		$this->assertSame( 'plain', $this->table()->column_user( new LogEntry( 'x', 0, $userId, '/', '' ) ) );
	}

	/**
	 * The type is escaped.
	 */
	public function test_type_column_is_escaped(): void {
		$this->assertSame( '&lt;b&gt;type&lt;/b&gt;', $this->table()->column_type( new LogEntry( '<b>type</b>', 0, 0, '/', '' ) ) );
	}

	/**
	 * The log time is short, in the site's timezone, with the full date and time on hover.
	 */
	public function test_log_time_column(): void {
		update_option( 'timezone_string', 'Europe/Berlin' );

		$this->assertSame(
			'<time datetime="2023-11-14T22:13:20+00:00" title="Tuesday, November 14, 2023 23:13:20 CET">2023-11-14 23:13</time>',
			$this->table()->column_log_time( new LogEntry( 'x', 1700000000, 0, '/', '' ) )
		);
	}

	/**
	 * The details start with the labelled URI, as text, and the response time when measured, then the data collapsed behind a summary, all escaped.
	 */
	public function test_details_column(): void {
		$table = $this->table();

		$this->assertSame(
			'<div class="openid-connect-generic--log-uri"><strong>URI:</strong> <code>/callback?code=&lt;x&gt;</code></div>'
			. '<div class="openid-connect-generic--log-response-time"><strong>Response time:</strong> 0.250 sec</div>'
			. '<details class="openid-connect-generic--log-data"><summary>&lt;script&gt;x&lt;/script&gt;</summary><pre>&lt;script&gt;x&lt;/script&gt;</pre></details>',
			$table->column_details( new LogEntry( 'x', 0, 0, '/callback?code=<x>', '<script>x</script>', 0.25 ) )
		);

		$cell = $table->column_details( new LogEntry( 'x', 0, 0, '/', [ 'claim' => str_repeat( 'a', 100 ) ] ) );
		$this->assertStringNotContainsString( 'Response time', $cell, 'No response time when it wasn\'t measured.' );
		$this->assertMatchesRegularExpression( '#<summary>Array \( \[claim\] =&gt; a+…</summary>#u', $cell );
		$this->assertStringContainsString( '[claim] =&gt; ' . str_repeat( 'a', 100 ), $cell );
	}

	/**
	 * The table has four columns, the log time first, so it stays the visible one on small screens.
	 */
	public function test_columns(): void {
		$table = $this->table();
		$table->prepare_items();

		$this->assertSame( [ 'log_time', 'type', 'user', 'details' ], array_keys( $table->get_columns() ) );
		$this->assertSame( 'log_time', $table->get_column_info()[3] );
	}

	/**
	 * The filters list the stored types and users, with the request's choices selected.
	 */
	public function test_filters_list_stored_types_and_users(): void {
		$userId = self::factory()->user->create( [ 'user_login' => 'filtered' ] );
		$this->repository->insert( new LogEntry( 'error', 0, 0, '/', '' ) );
		$this->repository->insert( new LogEntry( 'login', 0, $userId, '/', '' ) );
		$_GET = [
			'log_type' => 'login',
			'log_user' => (string) $userId,
		];

		$table = $this->table();
		$table->prepare_items();
		ob_start();
		$table->display();
		$output = (string) ob_get_clean();

		$this->assertMatchesRegularExpression( '#<option value="error"\s*>error</option>#', $output );
		$this->assertMatchesRegularExpression( "#<option value=\"login\" +selected='selected'>login</option>#", $output );
		$this->assertMatchesRegularExpression( '#<option value="0"\s*>Visitors</option>#', $output );
		$this->assertMatchesRegularExpression( "#<option value=\"{$userId}\" +selected='selected'>filtered</option>#", $output );
	}
}
