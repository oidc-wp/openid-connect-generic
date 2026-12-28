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
use OpenIdConnectGeneric\View\Renderer;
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
	 * The request URI before the test, restored after it.
	 *
	 * @var mixed
	 */
	private mixed $requestUri;

	/**
	 * Start each test with an empty log and no request arguments.
	 */
	public function set_up(): void {
		parent::set_up();
		$this->requestUri = $_SERVER['REQUEST_URI'] ?? '';
		$this->repository = OpenID_Connect_Generic::container()->get( LogRepository::class );
		$this->repository->clear();
		$_GET = [];
	}

	/**
	 * Clear the request arguments a test set.
	 */
	public function tear_down(): void {
		$_GET = [];
		$_REQUEST = [];
		$_SERVER['REQUEST_URI'] = $this->requestUri;
		parent::tear_down();
	}

	/**
	 * A table over the plugin's log storage.
	 *
	 * @param int $perPage How many entries a page shows.
	 */
	private function table( int $perPage = 20 ): LogsListTable {
		return new LogsListTable( $this->repository, OpenID_Connect_Generic::container()->get( Renderer::class ), $perPage, 'settings_page_openid-connect-generic-logs' );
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
			'negative user'            => [ [ 'log_user' => '-1' ], new LogQuery( userId: -1, perPage: 10 ) ],
			'unknown login'            => [ [ 'log_user' => '7abc' ], new LogQuery( userId: -1, perPage: 10 ) ],
			'blank user'               => [ [ 'log_user' => '  ' ], new LogQuery( perPage: 10 ) ],
			'search'                   => [ [ 's' => '  state  ' ], new LogQuery( search: 'state', perPage: 10 ) ],
			'encoded search'           => [ [ 's' => 'redirect_uri=https%3A%2F%2Fexample.com' ], new LogQuery( search: 'redirect_uri=https%3A%2F%2Fexample.com', perPage: 10 ) ],
			'blank search'             => [ [ 's' => '   ' ], new LogQuery( perPage: 10 ) ],
			'page'                     => [ [ 'paged' => '3' ], new LogQuery( page: 3, perPage: 10 ) ],
			'page zero'                => [ [ 'paged' => '0' ], new LogQuery( perPage: 10 ) ],
			'oldest first'             => [ [ 'orderby' => 'log_time', 'order' => 'asc' ], new LogQuery( perPage: 10, newestFirst: false ) ],
			'order without orderby'    => [ [ 'order' => 'asc' ], new LogQuery( perPage: 10 ) ],
			'orderby without order'    => [ [ 'orderby' => 'log_time' ], new LogQuery( perPage: 10, newestFirst: false ) ],
			'newest first'             => [ [ 'orderby' => 'log_time', 'order' => 'desc' ], new LogQuery( perPage: 10 ) ],
			'unknown order'            => [ [ 'orderby' => 'log_time', 'order' => 'sideways' ], new LogQuery( perPage: 10, newestFirst: false ) ],
			'other column'             => [ [ 'orderby' => 'type', 'order' => 'asc' ], new LogQuery( perPage: 10 ) ],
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
		$admin = self::factory()->user->create( [ 'role' => 'administrator' ] );
		// On multisite only super admins can edit other users, which the profile link needs.
		if ( is_multisite() ) {
			grant_super_admin( $admin );
		}
		wp_set_current_user( $admin );
		$userId = self::factory()->user->create( [ 'user_login' => 'logged.user' ] );
		$table = $this->table();

		$this->assertStringStartsWith( '<em class="openid-connect-generic--log-visitor">Visitor</em><div class="row-actions">', $table->column_user( new LogEntry( 'x', 0, 0, '/', '' ) ) );
		$this->assertStringStartsWith(
			'<a href="' . esc_url( get_edit_user_link( $userId ) ) . '">logged.user</a><div class="row-actions">',
			$table->column_user( new LogEntry( 'x', 0, $userId, '/', '' ) )
		);
		$this->assertStringStartsWith( 'Deleted user #999999<div class="row-actions">', $table->column_user( new LogEntry( 'x', 0, 999999, '/', '' ) ) );
	}

	/**
	 * A user who can't edit the logged user sees the name without a link.
	 */
	public function test_user_column_without_edit_access(): void {
		wp_set_current_user( 0 );
		$userId = self::factory()->user->create( [ 'user_login' => 'plain' ] );

		$this->assertStringStartsWith( 'plain<div class="row-actions">', $this->table()->column_user( new LogEntry( 'x', 0, $userId, '/', '' ) ) );
	}

	/**
	 * The type is code, escaped.
	 */
	public function test_type_column_is_escaped(): void {
		$this->assertSame( '<code>&lt;b&gt;type&lt;/b&gt;</code>', $this->table()->column_type( new LogEntry( '<b>type</b>', 0, 0, '/', '' ) ) );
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
	 * The URI splits into its path and its query pairs, decoded, in order, with repeated and bracketed keys kept as sent.
	 */
	public function test_details_split_uri(): void {
		$context = $this->table()->detailsContext( new LogEntry( 'x', 0, 0, '/wp-login.php?a=1&settings%5Btype%5D=button&a=2&empty=&flag&&b=x+y%26z', '' ) );

		$this->assertSame( '/wp-login.php', $context['uri_path'] );
		$this->assertSame(
			[
				[
					'key'   => 'a',
					'value' => '1',
				],
				[
					'key'   => 'settings[type]',
					'value' => 'button',
				],
				[
					'key'   => 'a',
					'value' => '2',
				],
				[
					'key'   => 'empty',
					'value' => '',
				],
				[
					'key'   => 'flag',
					'value' => '',
				],
				[
					'key'   => 'b',
					'value' => 'x y&z',
				],
			],
			$context['uri_query']
		);

		$context = $this->table()->detailsContext( new LogEntry( 'x', 0, 0, '/plain', '' ) );
		$this->assertSame( '/plain', $context['uri_path'] );
		$this->assertSame( [], $context['uri_query'] );
	}

	/**
	 * A query value that doesn't decode to UTF-8 text is shown as sent, not blank.
	 */
	public function test_details_keep_undecodable_values(): void {
		$context = $this->table()->detailsContext( new LogEntry( 'x', 0, 0, '/?name=caf%E9&ok=caf%C3%A9', '' ) );

		$this->assertSame( [ 'name' => 'caf%E9', 'ok' => 'café' ], array_column( $context['uri_query'], 'value', 'key' ) );
	}

	/**
	 * A page past the end of the results, as filtering from a later page asks for, shows the last page instead of nothing.
	 */
	public function test_page_past_the_end_shows_last_page(): void {
		foreach ( [ 'a', 'b', 'c' ] as $data ) {
			$this->repository->insert( new LogEntry( 'error', 1700000000, 0, '/', $data ) );
		}
		$_GET = [ 'paged' => '5' ];
		$_REQUEST = $_GET;

		$table = $this->table( 2 );
		$table->prepare_items();

		$this->assertSame( [ 'a' ], array_map( fn ( LogEntry $entry ) => $entry->data, $table->items ) );
		$this->assertSame( 2, $table->get_pagenum() );
	}

	/**
	 * The user filter looks its users up in one query.
	 */
	public function test_user_filter_primes_users(): void {
		$ids = self::factory()->user->create_many( 3 );
		foreach ( $ids as $id ) {
			$this->repository->insert( new LogEntry( 'login', 1700000000, $id, '/', '' ) );
			wp_cache_delete( $id, 'users' );
		}
		$table = $this->table();
		$table->prepare_items();

		$queries = $GLOBALS['wpdb']->num_queries;
		ob_start();
		$table->display();
		ob_end_clean();
		$this->assertLessThanOrEqual( 6, $GLOBALS['wpdb']->num_queries - $queries, 'Users are fetched together, not one query each.' );
	}

	/**
	 * The response time shows in seconds when measured.
	 */
	public function test_details_response_time(): void {
		$this->assertSame( '0.250 sec', $this->table()->detailsContext( new LogEntry( 'x', 0, 0, '/', '', 0.25 ) )['response_time'] );
		$this->assertNull( $this->table()->detailsContext( new LogEntry( 'x', 0, 0, '/', '' ) )['response_time'] );
	}

	/**
	 * Data and how it is described and shown.
	 *
	 * @return array<string, array{0: mixed, 1: string|null, 2: string, 3: string}>
	 */
	public function dataProvider(): array {
		$long = str_repeat( 'a', 81 );

		return [
			'short text'     => [ 'invalid state', 'invalid state', '', '' ],
			'text at limit'  => [ str_repeat( 'é', 80 ), str_repeat( 'é', 80 ), '', '' ],
			'long text'      => [ $long, null, 'text, 81 characters', $long ],
			'multiline text' => [ "one\ntwo", null, 'text, 7 characters', "one\ntwo" ],
			'true'           => [ true, 'true', '', '' ],
			'number'         => [ 42, '42', '', '' ],
			'null'           => [ null, 'null', '', '' ],
			'empty array'    => [ [], '[]', '', '' ],
			'list'           => [ [ 'a', 'b' ], null, 'list, 2 items', "[\n    \"a\",\n    \"b\"\n]" ],
			'URL with query' => [ 'https://idp.example.com/auth?client_id=wp', null, '', '' ],
			'short URL'      => [ 'https://idp.example.com/auth', 'https://idp.example.com/auth', '', '' ],
			'not a web URL'  => [ 'ftp://idp.example.com/x?' . str_repeat( 'a', 80 ), null, 'text, 104 characters', 'ftp://idp.example.com/x?' . str_repeat( 'a', 80 ) ],
			'URL in text'    => [ 'see https://idp.example.com/auth?a=1', 'see https://idp.example.com/auth?a=1', '', '' ],
			'object'         => [ [ 'url' => 'https://idp.example.com/é' ], null, 'object, 1 key', "{\n    \"url\": \"https://idp.example.com/é\"\n}" ],
		];
	}

	/**
	 * Short data shows on its line; longer text, lists and objects get a description and open to the text or pretty-printed JSON.
	 *
	 * @dataProvider dataProvider
	 *
	 * @param mixed       $data        The logged data.
	 * @param string|null $inline      The data shown on its line, or null.
	 * @param string      $description The description.
	 * @param string      $body        The full data.
	 */
	public function test_details_describe_data( mixed $data, ?string $inline, string $description, string $body ): void {
		$context = $this->table()->detailsContext( new LogEntry( 'x', 0, 0, '/', $data ) );

		$this->assertSame( $inline, $context['data_inline'] );
		$this->assertSame( $description, $context['data_description'] );
		$this->assertSame( $body, $context['data_body'] );
	}

	/**
	 * Data that is a web address with a query splits like the URI.
	 */
	public function test_details_split_url_data(): void {
		$context = $this->table()->detailsContext( new LogEntry( 'x', 0, 0, '/', 'https://idp.example.com/auth?response_type=code&scope=openid%20email&redirect_uri=https%3A%2F%2Fsite.example.com%2Fcb' ) );

		$this->assertSame( 'https://idp.example.com/auth', $context['data_url'] );
		$this->assertSame(
			[ 'response_type' => 'code', 'scope' => 'openid email', 'redirect_uri' => 'https://site.example.com/cb' ],
			array_column( $context['data_query'], 'value', 'key' )
		);

		$cell = $this->table()->column_details( new LogEntry( 'x', 0, 0, '/', 'https://idp.example.com/auth?a=<b>' ) );
		$this->assertMatchesRegularExpression( '#Data:</span> <code>https://idp.example.com/auth\?</code></summary>#', $cell );
		$this->assertMatchesRegularExpression( '#<dt>a</dt>\s*<dd>&lt;b&gt;</dd>#', $cell );

		$this->assertNull( $this->table()->detailsContext( new LogEntry( 'x', 0, 0, '/', 'short' ) )['data_url'] );
	}

	/**
	 * The response time comes first in the details, before the URI and data.
	 */
	public function test_details_start_with_response_time(): void {
		$cell = $this->table()->column_details( new LogEntry( 'x', 0, 0, '/plain', 'short', 0.25 ) );

		$this->assertLessThan( strpos( $cell, 'URI:' ), strpos( $cell, 'Response time:' ) );
		$this->assertLessThan( strpos( $cell, 'Data:' ), strpos( $cell, 'URI:' ) );
	}

	/**
	 * The details cell labels each line the same way, opens the URI to its query and the data to its full value, and escapes everything.
	 */
	public function test_details_column(): void {
		$cell = $this->table()->column_details( new LogEntry( 'x', 0, 0, '/cb?code=<x>', [ 'k' => '<script>' ], 0.25 ) );

		$this->assertSame( 3, substr_count( $cell, '<span class="openid-connect-generic--log-label">' ) );
		$this->assertMatchesRegularExpression( '#<summary><span class="openid-connect-generic--log-label">URI:</span> <code>/cb\?</code></summary>#', $cell );
		$this->assertMatchesRegularExpression( '#<dt>code</dt>\s*<dd>&lt;x&gt;</dd>#', $cell );
		$this->assertStringContainsString( 'Response time:</span> 0.250 sec', $cell );
		$this->assertStringContainsString( 'Data:</span> <span class="openid-connect-generic--log-description">object, 1 key</span>', $cell );
		$this->assertStringContainsString( '&quot;k&quot;: &quot;&lt;script&gt;&quot;', $cell );
		$this->assertStringNotContainsString( '<script>', $cell );
		$this->assertStringNotContainsString( '<x>', $cell );

		$cell = $this->table()->column_details( new LogEntry( 'x', 0, 0, '/plain', 'short' ) );
		$this->assertStringNotContainsString( '<details', $cell );
		$this->assertStringNotContainsString( 'Response time', $cell );
		$this->assertStringContainsString( 'URI:</span> <code>/plain</code>', $cell );
		$this->assertStringContainsString( 'Data:</span> short', $cell );
	}

	/**
	 * The log time sorts, newest first until another order is picked, and the header shows the order in use.
	 */
	public function test_log_time_sorts(): void {
		$this->repository->insert( new LogEntry( 'x', 1700000000, 0, '/', 'older' ) );
		$this->repository->insert( new LogEntry( 'x', 1700000001, 0, '/', 'newer' ) );
		set_current_screen( 'settings_page_openid-connect-generic-logs' );

		$table = $this->table();
		$table->prepare_items();
		$this->assertSame( [ 'newer', 'older' ], array_map( fn ( LogEntry $entry ) => $entry->data, $table->items ) );
		ob_start();
		$table->print_column_headers();
		$this->assertMatchesRegularExpression( '#id=\'log_time\' class=\'[^\']*sorted desc#', (string) ob_get_clean() );

		$_GET = [
			'orderby' => 'log_time',
			'order'   => 'asc',
		];
		$_SERVER['REQUEST_URI'] = '/wp-admin/options-general.php?page=openid-connect-generic-logs&orderby=log_time&order=asc';
		$table = $this->table();
		$table->prepare_items();
		$this->assertSame( [ 'older', 'newer' ], array_map( fn ( LogEntry $entry ) => $entry->data, $table->items ) );
		ob_start();
		$table->print_column_headers();
		$this->assertMatchesRegularExpression( '#id=\'log_time\' class=\'[^\']*sorted asc#', (string) ob_get_clean() );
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
	 * The user filter takes an ID, 0 for visitors, a login or an email; text that names no user matches nothing.
	 */
	public function test_user_filter(): void {
		$userId = self::factory()->user->create(
			[
				'user_login' => 'someone',
				'user_email' => 'someone@example.com',
			]
		);

		$this->assertSame( $userId, LogsListTable::userFilter( (string) $userId ) );
		$this->assertSame( 0, LogsListTable::userFilter( '0' ) );
		$this->assertSame( $userId, LogsListTable::userFilter( ' someone ' ) );
		$this->assertSame( $userId, LogsListTable::userFilter( 'someone@example.com' ) );
		$this->assertSame( -1, LogsListTable::userFilter( 'nobody' ) );
		$this->assertNull( LogsListTable::userFilter( '' ) );
	}

	/**
	 * A user filter that names no user says so instead of the usual empty message.
	 */
	public function test_unmatched_user_message(): void {
		$this->repository->insert( new LogEntry( 'login', 0, 0, '/', '' ) );
		$_GET = [ 'log_user' => 'no<body>' ];

		$table = $this->table();
		$table->prepare_items();
		ob_start();
		$table->no_items();

		$this->assertSame( [], $table->items );
		$this->assertSame( 'No user matches &quot;no&lt;body&gt;&quot;.', ob_get_clean() );
	}

	/**
	 * Each row can narrow the table to its user, keeping the other filters and starting from the first page; the action is left out when the table already shows only that user.
	 */
	public function test_only_this_user_action(): void {
		$_SERVER['REQUEST_URI'] = '/wp-admin/options-general.php?page=openid-connect-generic-logs&log_type=error&paged=3';
		$_GET = [
			'page'     => 'openid-connect-generic-logs',
			'log_type' => 'error',
			'paged'    => '3',
		];

		$cell = $this->table()->column_user( new LogEntry( 'x', 0, 7, '/', '' ) );
		$this->assertStringContainsString( '<div class="row-actions"><a href="/wp-admin/options-general.php?page=openid-connect-generic-logs&#038;log_type=error&#038;log_user=7">Only this user</a></div>', $cell );
		$this->assertStringContainsString( '>Only visitors</a>', $this->table()->column_user( new LogEntry( 'x', 0, 0, '/', '' ) ) );

		$_GET['log_user'] = '7';
		$this->assertStringNotContainsString( 'row-actions', $this->table()->column_user( new LogEntry( 'x', 0, 7, '/', '' ) ) );
	}

	/**
	 * The user list puts visitors first, then users by name in natural order.
	 */
	public function test_user_list_order(): void {
		// Lowercase, because multisite lowercases logins when users are created.
		foreach ( [ 'zed', 'user10', 'amy', 'user9' ] as $login ) {
			$this->repository->insert( new LogEntry( 'login', 0, self::factory()->user->create( [ 'user_login' => $login ] ), '/', '' ) );
		}
		$this->repository->insert( new LogEntry( 'login', 0, 0, '/', '' ) );

		$table = $this->table();
		$table->prepare_items();
		ob_start();
		$table->display();
		preg_match( '#<select name="log_user".*?</select>#s', (string) ob_get_clean(), $select );
		preg_match_all( '#<option[^>]*>([^<]*)</option>#', $select[0], $labels );

		$this->assertSame( [ 'All users', 'Visitors', 'amy', 'user9', 'user10', 'zed' ], $labels[1] );
	}

	/**
	 * Above the list limit, the user filter is a text field holding what was typed.
	 */
	public function test_user_text_field_above_limit(): void {
		for ( $userId = 1; $userId <= LogsListTable::USER_SELECT_LIMIT + 1; $userId++ ) {
			$this->repository->insert( new LogEntry( 'login', 0, $userId, '/', '' ) );
		}
		$_GET = [ 'log_user' => 'some"one' ];

		$table = $this->table();
		$table->prepare_items();
		ob_start();
		$table->display();
		$output = (string) ob_get_clean();

		$this->assertStringNotContainsString( '<select name="log_user"', $output );
		$this->assertStringContainsString( '<input type="search" name="log_user" id="openid-connect-generic-log-user" value="some&quot;one" placeholder="Login, email or ID">', $output );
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
