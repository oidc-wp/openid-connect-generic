<?php
/**
 * Logs list table.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Admin;

use OpenIdConnectGeneric\Logging\LogEntry;
use OpenIdConnectGeneric\Logging\LogQuery;
use OpenIdConnectGeneric\Logging\LogRepository;
use OpenIdConnectGeneric\View\Renderer;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Shows one page of log entries at a time, filtered and searched from the request, so large logs stay readable.
 *
 * WP_List_Table prints cells from the strings its column methods return, so small cells are built here, escaped, and the details cell comes from a template.
 *
 * @internal
 */
final class LogsListTable extends \WP_List_Table {

	/**
	 * The request argument that filters by type.
	 */
	public const TYPE_ARG = 'log_type';

	/**
	 * The request argument that filters by user.
	 */
	public const USER_ARG = 'log_user';

	/**
	 * Data text up to this many characters, on one line, is shown without a disclosure.
	 */
	private const INLINE_TEXT_LENGTH = 80;

	/**
	 * Set up the table.
	 *
	 * @param LogRepository $repository Where the entries are stored.
	 * @param Renderer      $renderer   Renders the details cell.
	 * @param int           $perPage    How many entries a page shows.
	 * @param string        $screen     The admin screen the table is on.
	 */
	public function __construct( private LogRepository $repository, private Renderer $renderer, private int $perPage, string $screen ) {
		parent::__construct(
			[
				'singular' => 'log',
				'plural'   => 'logs',
				'ajax'     => false,
				'screen'   => $screen,
			]
		);
	}

	/**
	 * Turn the request's filters, search, sort order and page into a query, ignoring values that can't be valid.
	 *
	 * @param array<string, mixed> $request The request arguments, unslashed.
	 * @param int                  $perPage How many entries a page shows.
	 */
	public static function queryFromRequest( array $request, int $perPage ): LogQuery {
		$type = isset( $request[ self::TYPE_ARG ] ) && is_string( $request[ self::TYPE_ARG ] ) ? sanitize_text_field( $request[ self::TYPE_ARG ] ) : '';
		$user = isset( $request[ self::USER_ARG ] ) && is_string( $request[ self::USER_ARG ] ) && ctype_digit( $request[ self::USER_ARG ] ) ? (int) $request[ self::USER_ARG ] : null;
		// Not sanitize_text_field(): it strips percent-encoded octets, which logged addresses are full of. The term is only ever a prepared LIKE value.
		$search = isset( $request['s'] ) && is_string( $request['s'] ) ? trim( $request['s'] ) : '';
		$page = isset( $request['paged'] ) && is_scalar( $request['paged'] ) ? max( 1, absint( $request['paged'] ) ) : 1;
		// As core's column headers read it: a sorted column is ascending unless the order says desc; without one, the newest come first.
		$oldestFirst = ( $request['orderby'] ?? null ) === 'log_time' && ( $request['order'] ?? '' ) !== 'desc';

		return new LogQuery(
			type: $type === '' ? null : $type,
			userId: $user,
			search: $search === '' ? null : $search,
			page: $page,
			perPage: max( 1, $perPage ),
			newestFirst: ! $oldestFirst,
		);
	}

	/**
	 * Load the page of entries the request asks for.
	 */
	public function prepare_items(): void {
		// Read-only filters and paging, like core's list tables.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$query = self::queryFromRequest( wp_unslash( $_GET ), $this->perPage );

		$total = $this->repository->count( $query );

		// Filtering from a later page submits that page number too; show the last page there is rather than an empty one. Core redirects instead, but only before output starts.
		$lastPage = max( 1, (int) ceil( $total / $query->perPage ) );
		if ( $query->page > $lastPage ) {
			$query = new LogQuery( $query->type, $query->userId, $query->search, $lastPage, $query->perPage, $query->newestFirst );
		}

		$this->_column_headers = [ $this->get_columns(), [], $this->get_sortable_columns(), 'log_time' ];
		$this->items = $this->repository->find( $query );
		$this->set_pagination_args(
			[
				'total_items' => $total,
				'per_page'    => $query->perPage,
			]
		);
	}

	/**
	 * The table's columns, few and narrow, so the details column has room for the logged data.
	 *
	 * @return array<string, string>
	 */
	public function get_columns(): array {
		return [
			'log_time' => __( 'Log Time', 'daggerhart-openid-connect-generic' ),
			'type'     => __( 'Type', 'daggerhart-openid-connect-generic' ),
			'user'     => __( 'User', 'daggerhart-openid-connect-generic' ),
			'details'  => __( 'Details', 'daggerhart-openid-connect-generic' ),
		];
	}

	/**
	 * Only the log time sorts: newest first until the user picks otherwise.
	 *
	 * @return array<string, array<int, mixed>>
	 */
	protected function get_sortable_columns(): array {
		return [
			'log_time' => [ 'log_time', true, '', '', 'desc' ],
		];
	}

	/**
	 * The message shown when no entry matches.
	 */
	public function no_items(): void {
		esc_html_e( 'No log entries found.', 'daggerhart-openid-connect-generic' );
	}

	/**
	 * When the entry was logged, short in the site's timezone, with the full date and time on hover.
	 *
	 * @param LogEntry $item The entry.
	 */
	public function column_log_time( LogEntry $item ): string {
		/* translators: Short date and time format for log entries, see https://www.php.net/manual/datetime.format.php */
		$short = wp_date( __( 'Y-m-d H:i', 'daggerhart-openid-connect-generic' ), $item->time );
		/* translators: Full date and time format for log entries, shown on hover, see https://www.php.net/manual/datetime.format.php */
		$full = wp_date( __( 'l, F j, Y H:i:s T', 'daggerhart-openid-connect-generic' ), $item->time );

		return sprintf(
			'<time datetime="%s" title="%s">%s</time>',
			esc_attr( gmdate( 'c', $item->time ) ),
			esc_attr( is_string( $full ) ? $full : '' ),
			esc_html( is_string( $short ) ? $short : '' )
		);
	}

	/**
	 * The entry's type.
	 *
	 * @param LogEntry $item The entry.
	 */
	public function column_type( LogEntry $item ): string {
		return '<code>' . esc_html( $item->type ) . '</code>';
	}

	/**
	 * Who the entry was logged for, linked to their profile when they still exist.
	 *
	 * @param LogEntry $item The entry.
	 */
	public function column_user( LogEntry $item ): string {
		if ( $item->userId === 0 ) {
			return '<em class="openid-connect-generic--log-visitor">' . esc_html__( 'Visitor', 'daggerhart-openid-connect-generic' ) . '</em>';
		}

		$user = get_userdata( $item->userId );
		if ( ! $user ) {
			/* translators: %d: the ID of a user who no longer exists. */
			return esc_html( sprintf( __( 'Deleted user #%d', 'daggerhart-openid-connect-generic' ), $item->userId ) );
		}

		$link = get_edit_user_link( $user->ID );
		if ( $link === '' ) {
			return esc_html( $user->user_login );
		}

		return sprintf( '<a href="%s">%s</a>', esc_url( $link ), esc_html( $user->user_login ) );
	}

	/**
	 * The request, response time and data of an entry, from its template.
	 *
	 * @param LogEntry $item The entry.
	 */
	public function column_details( LogEntry $item ): string {
		return $this->renderer->render( 'Admin/logs-details', $this->detailsContext( $item ) );
	}

	/**
	 * The details template's values: the URI split into its path and query pairs, the response time when measured, and the data described and printed.
	 *
	 * @param LogEntry $item The entry.
	 *
	 * @return array{uri_path: string, uri_query: list<array{key: string, value: string}>, response_time: string|null, data_inline: string|null, data_description: string, data_body: string, data_url: string|null, data_query: list<array{key: string, value: string}>}
	 */
	public function detailsContext( LogEntry $item ): array {
		[ $path, $query ] = array_pad( explode( '?', $item->uri, 2 ), 2, '' );

		$responseTime = null;
		if ( $item->processingTime !== null ) {
			/* translators: %s: a number of seconds. */
			$responseTime = sprintf( __( '%s sec', 'daggerhart-openid-connect-generic' ), number_format_i18n( $item->processingTime, 3 ) );
		}

		return array_merge(
			[
				'uri_path'      => $path,
				'uri_query'     => $this->queryPairs( $query ),
				'response_time' => $responseTime,
			],
			$this->describeData( $item->data )
		);
	}

	/**
	 * A query string's keys and values, decoded, in the order and repetition they were sent.
	 *
	 * Split by hand: parse_str() nests bracketed keys into arrays and keeps only the last of repeated keys.
	 *
	 * @param string $query The query string, without the question mark.
	 *
	 * @return list<array{key: string, value: string}>
	 */
	private function queryPairs( string $query ): array {
		$pairs = [];
		foreach ( explode( '&', $query ) as $pair ) {
			if ( $pair === '' ) {
				continue;
			}
			[ $key, $value ] = array_pad( explode( '=', $pair, 2 ), 2, '' );
			$pairs[] = [
				'key'   => $this->decode( $key ),
				'value' => $this->decode( $value ),
			];
		}

		return $pairs;
	}

	/**
	 * A query string part as it was meant, or as sent when it doesn't decode to UTF-8 text, which escaping would turn into nothing.
	 *
	 * @param string $part The encoded key or value.
	 */
	private function decode( string $part ): string {
		$decoded = urldecode( $part );

		return mb_check_encoding( $decoded, 'UTF-8' ) ? $decoded : $part;
	}

	/**
	 * How the data is shown: short values inline, a URL with a query like the URI, anything longer as a description that opens to the full value.
	 *
	 * @param mixed $data The logged data.
	 *
	 * @return array{data_inline: string|null, data_description: string, data_body: string, data_url: string|null, data_query: list<array{key: string, value: string}>}
	 */
	private function describeData( mixed $data ): array {
		if ( is_string( $data ) && $this->isUrlWithQuery( $data ) ) {
			[ $base, $query ] = explode( '?', $data, 2 );

			return [
				'data_inline'      => null,
				'data_description' => '',
				'data_body'        => '',
				'data_url'         => $base,
				'data_query'       => $this->queryPairs( $query ),
			];
		}

		if ( is_string( $data ) ) {
			if ( mb_strlen( $data ) <= self::INLINE_TEXT_LENGTH && ! preg_match( '/[\r\n]/', $data ) ) {
				return $this->inlineData( $data );
			}

			return [
				'data_inline'      => null,
				/* translators: %s: a number of characters. */
				'data_description' => sprintf( _n( 'text, %s character', 'text, %s characters', mb_strlen( $data ), 'daggerhart-openid-connect-generic' ), number_format_i18n( mb_strlen( $data ) ) ),
				'data_body'        => $data,
				'data_url'         => null,
				'data_query'       => [],
			];
		}

		if ( ! is_array( $data ) ) {
			return $this->inlineData( (string) wp_json_encode( $data ) );
		}

		if ( $data === [] ) {
			return $this->inlineData( '[]' );
		}

		$count = count( $data );
		$description = array_is_list( $data )
			/* translators: %s: a number of items. */
			? sprintf( _n( 'list, %s item', 'list, %s items', $count, 'daggerhart-openid-connect-generic' ), number_format_i18n( $count ) )
			/* translators: %s: a number of keys. */
			: sprintf( _n( 'object, %s key', 'object, %s keys', $count, 'daggerhart-openid-connect-generic' ), number_format_i18n( $count ) );

		return [
			'data_inline'      => null,
			'data_description' => $description,
			'data_body'        => (string) wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
			'data_url'         => null,
			'data_query'       => [],
		];
	}

	/**
	 * Data shown in full on its line.
	 *
	 * @param string $text The data as text.
	 *
	 * @return array{data_inline: string, data_description: string, data_body: string, data_url: null, data_query: array{}}
	 */
	private function inlineData( string $text ): array {
		return [
			'data_inline'      => $text,
			'data_description' => '',
			'data_body'        => '',
			'data_url'         => null,
			'data_query'       => [],
		];
	}

	/**
	 * Whether the text is a single web address with a query, which reads better split into its parts.
	 *
	 * @param string $text The text.
	 */
	private function isUrlWithQuery( string $text ): bool {
		if ( preg_match( '/\s/', $text ) || ! str_contains( $text, '?' ) ) {
			return false;
		}

		$parts = wp_parse_url( $text );

		return is_array( $parts ) && isset( $parts['host'], $parts['query'] ) && in_array( strtolower( $parts['scheme'] ?? '' ), [ 'http', 'https' ], true );
	}

	/**
	 * The type and user filters, above the table.
	 *
	 * @param string $which Which side of the table, top or bottom.
	 */
	protected function extra_tablenav( $which ): void {
		if ( $which !== 'top' ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$query = self::queryFromRequest( wp_unslash( $_GET ), $this->perPage );
		$userIds = $this->repository->userIds();
		// One query for every user the filter names, instead of one each.
		cache_users( array_filter( $userIds ) );
		?>
		<div class="alignleft actions">
			<label class="screen-reader-text" for="openid-connect-generic-log-type"><?php esc_html_e( 'Filter by type', 'daggerhart-openid-connect-generic' ); ?></label>
			<select name="<?php echo esc_attr( self::TYPE_ARG ); ?>" id="openid-connect-generic-log-type">
				<option value=""><?php esc_html_e( 'All types', 'daggerhart-openid-connect-generic' ); ?></option>
				<?php foreach ( $this->repository->types() as $type ) : ?>
					<option value="<?php echo esc_attr( $type ); ?>" <?php selected( $query->type, $type ); ?>><?php echo esc_html( $type ); ?></option>
				<?php endforeach; ?>
			</select>
			<label class="screen-reader-text" for="openid-connect-generic-log-user"><?php esc_html_e( 'Filter by user', 'daggerhart-openid-connect-generic' ); ?></label>
			<select name="<?php echo esc_attr( self::USER_ARG ); ?>" id="openid-connect-generic-log-user">
				<option value=""><?php esc_html_e( 'All users', 'daggerhart-openid-connect-generic' ); ?></option>
				<?php foreach ( $userIds as $userId ) : ?>
					<option value="<?php echo esc_attr( (string) $userId ); ?>" <?php selected( $query->userId, $userId ); ?>><?php echo esc_html( $this->userLabel( $userId ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<?php submit_button( __( 'Filter', 'daggerhart-openid-connect-generic' ), '', 'filter_action', false ); ?>
		</div>
		<?php
	}

	/**
	 * A user's name in the user filter.
	 *
	 * @param int $userId The user, or 0 for visitors.
	 */
	private function userLabel( int $userId ): string {
		if ( $userId === 0 ) {
			return __( 'Visitors', 'daggerhart-openid-connect-generic' );
		}

		$user = get_userdata( $userId );

		/* translators: %d: the ID of a user who no longer exists. */
		return $user ? $user->user_login : sprintf( __( 'Deleted user #%d', 'daggerhart-openid-connect-generic' ), $userId );
	}
}
