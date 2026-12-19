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

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Shows one page of log entries at a time, filtered and searched from the request, so large logs stay readable.
 *
 * WP_List_Table prints cells from the strings its column methods return, so each cell's small markup is built here, escaped.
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
	 * Set up the table.
	 *
	 * @param LogRepository $repository Where the entries are stored.
	 * @param int           $perPage    How many entries a page shows.
	 * @param string        $screen     The admin screen the table is on.
	 */
	public function __construct( private LogRepository $repository, private int $perPage, string $screen ) {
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
	 * Turn the request's filters, search and page into a query, ignoring values that can't be valid.
	 *
	 * @param array<string, mixed> $request The request arguments, unslashed.
	 * @param int                  $perPage How many entries a page shows.
	 */
	public static function queryFromRequest( array $request, int $perPage ): LogQuery {
		$type = isset( $request[ self::TYPE_ARG ] ) && is_string( $request[ self::TYPE_ARG ] ) ? sanitize_text_field( $request[ self::TYPE_ARG ] ) : '';
		$user = isset( $request[ self::USER_ARG ] ) && is_string( $request[ self::USER_ARG ] ) && ctype_digit( $request[ self::USER_ARG ] ) ? (int) $request[ self::USER_ARG ] : null;
		$search = isset( $request['s'] ) && is_string( $request['s'] ) ? trim( sanitize_text_field( $request['s'] ) ) : '';
		$page = isset( $request['paged'] ) && is_scalar( $request['paged'] ) ? max( 1, absint( $request['paged'] ) ) : 1;

		return new LogQuery(
			type: $type === '' ? null : $type,
			userId: $user,
			search: $search === '' ? null : $search,
			page: $page,
			perPage: max( 1, $perPage ),
		);
	}

	/**
	 * Load the page of entries the request asks for.
	 */
	public function prepare_items(): void {
		// Read-only filters and paging, like core's list tables.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$query = self::queryFromRequest( wp_unslash( $_GET ), $this->perPage );

		$this->_column_headers = [ $this->get_columns(), [], [], 'log_time' ];
		$this->items = $this->repository->find( $query );
		$this->set_pagination_args(
			[
				'total_items' => $this->repository->count( $query ),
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
		return esc_html( $item->type );
	}

	/**
	 * Who the entry was logged for, linked to their profile when they still exist.
	 *
	 * @param LogEntry $item The entry.
	 */
	public function column_user( LogEntry $item ): string {
		if ( $item->userId === 0 ) {
			return esc_html__( 'Visitor', 'daggerhart-openid-connect-generic' );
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
	 * The request the entry was logged in and how long it took, labelled, then the logged data collapsed behind a one-line summary so rows stay short.
	 *
	 * The URI is text, not a link: callback URLs aren't safe to follow again.
	 *
	 * @param LogEntry $item The entry.
	 */
	public function column_details( LogEntry $item ): string {
		$lines = sprintf(
			'<div class="openid-connect-generic--log-uri"><strong>%s</strong> <code>%s</code></div>',
			esc_html__( 'URI:', 'daggerhart-openid-connect-generic' ),
			esc_html( $item->uri )
		);
		if ( $item->processingTime !== null ) {
			$lines .= sprintf(
				'<div class="openid-connect-generic--log-response-time"><strong>%s</strong> %s</div>',
				esc_html__( 'Response time:', 'daggerhart-openid-connect-generic' ),
				/* translators: %s: a number of seconds. */
				esc_html( sprintf( __( '%s sec', 'daggerhart-openid-connect-generic' ), number_format_i18n( $item->processingTime, 3 ) ) )
			);
		}

		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r -- Shows the data as the settings page always did.
		$printed = is_string( $item->data ) ? $item->data : print_r( $item->data, true );
		$oneLine = trim( (string) preg_replace( '/\s+/u', ' ', $printed ) );
		$summary = mb_strlen( $oneLine ) > 80 ? mb_substr( $oneLine, 0, 80 ) . '…' : $oneLine;

		return $lines . sprintf(
			'<details class="openid-connect-generic--log-data"><summary>%s</summary><pre>%s</pre></details>',
			esc_html( $summary ),
			esc_html( $printed )
		);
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
				<?php foreach ( $this->repository->userIds() as $userId ) : ?>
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
