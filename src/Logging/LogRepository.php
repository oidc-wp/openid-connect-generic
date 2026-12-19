<?php
/**
 * Log storage.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Logging;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The log has its own table, which only this class reads and writes.

/**
 * Stores log entries in the plugin's own table, one per site, so logs can be paged and searched without loading them all.
 *
 * @internal
 */
final class LogRepository {

	/**
	 * Set up the repository.
	 *
	 * @param \wpdb     $wpdb   The site's database.
	 * @param LogSchema $schema The table's schema, checked the first time the table is used.
	 */
	public function __construct( private \wpdb $wpdb, private LogSchema $schema ) {
	}

	/**
	 * The table's name on the current site.
	 */
	public function tableName(): string {
		return $this->schema->tableName();
	}

	/**
	 * Make sure the current site's table is at this code's schema, for the request's first use of it.
	 */
	public function ensureSchema(): void {
		$this->schema->ensure( $this );
	}

	/**
	 * Store an entry.
	 *
	 * @param LogEntry $entry The entry.
	 *
	 * @return bool Whether it was stored.
	 */
	public function insert( LogEntry $entry ): bool {
		if ( ! $this->schema->ensureOnce( $this ) ) {
			return false;
		}

		$values = [
			'created' => gmdate( 'Y-m-d H:i:s', $entry->time ),
			'type'    => $this->fit( 'type', $entry->type ),
			'user_id' => max( 0, $entry->userId ),
			'uri'     => $this->fit( 'uri', $entry->uri ),
			'data'    => $this->encode( $entry->data ),
		];
		$formats = [ '%s', '%s', '%d', '%s', '%s' ];
		if ( $entry->processingTime !== null && is_finite( $entry->processingTime ) ) {
			// As a string, so the database keeps every digit instead of %f's six decimals.
			$values['processing_time'] = (string) $entry->processingTime;
			$formats[] = '%s';
		}

		$stored = (bool) $this->wpdb->insert( $this->tableName(), $values, $formats );
		if ( ! $stored ) {
			$this->schema->recheck();
		}

		return $stored;
	}

	/**
	 * Shorten a value to its column and drop characters the column's charset can't hold, which would make the database refuse the whole entry.
	 *
	 * @param string $column The column.
	 * @param string $value  The value.
	 */
	private function fit( string $column, string $value ): string {
		$fitted = $this->wpdb->strip_invalid_text_for_column( $this->tableName(), $column, $value );

		return is_string( $fitted ) ? $fitted : $value;
	}

	/**
	 * Keep only the newest entries.
	 *
	 * @param int $keep How many to keep; zero or less removes every entry.
	 */
	public function prune( int $keep ): void {
		if ( ! $this->schema->ensureOnce( $this ) ) {
			return;
		}

		if ( $keep <= 0 ) {
			$this->clear();
			return;
		}

		$wpdb = $this->wpdb;
		$table = $this->tableName();
		$oldestKept = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i ORDER BY id DESC LIMIT 1 OFFSET %d', $table, $keep - 1 ) );
		if ( $oldestKept === null ) {
			return;
		}

		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id < %d', $table, (int) $oldestKept ) );
	}

	/**
	 * Read a page of entries.
	 *
	 * @param LogQuery $query Which entries, and which page of them.
	 *
	 * @return LogEntry[]
	 */
	public function find( LogQuery $query ): array {
		if ( ! $this->schema->ensureOnce( $this ) ) {
			return [];
		}

		if ( $query->perPage <= 0 ) {
			return [];
		}

		[ $where, $args ] = $this->where( $query );
		$order = $query->newestFirst ? 'DESC' : 'ASC';
		$args[] = $query->perPage;
		$args[] = ( max( 1, $query->page ) - 1 ) * $query->perPage;

		$wpdb = $this->wpdb;

		// The WHERE clause and order are built from fixed strings; every value is a placeholder.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE {$where} ORDER BY id {$order} LIMIT %d OFFSET %d", ...$args ) );

		return array_map( [ $this, 'toEntry' ], is_array( $rows ) ? $rows : [] );
	}

	/**
	 * Count the entries a query matches, across all pages.
	 *
	 * @param LogQuery $query Which entries.
	 */
	public function count( LogQuery $query ): int {
		if ( ! $this->schema->ensureOnce( $this ) ) {
			return 0;
		}

		[ $where, $args ] = $this->where( $query );

		$wpdb = $this->wpdb;

		// The WHERE clause is built from fixed strings; every value is a placeholder.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$where}", ...$args ) );
	}

	/**
	 * The types of the stored entries, for filtering by type.
	 *
	 * @return string[]
	 */
	public function types(): array {
		if ( ! $this->schema->ensureOnce( $this ) ) {
			return [];
		}

		$wpdb = $this->wpdb;

		return array_map( 'strval', $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT type FROM %i ORDER BY type', $this->tableName() ) ) );
	}

	/**
	 * The users of the stored entries, 0 being visitors, for filtering by user.
	 *
	 * @return int[]
	 */
	public function userIds(): array {
		if ( ! $this->schema->ensureOnce( $this ) ) {
			return [];
		}

		$wpdb = $this->wpdb;

		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT user_id FROM %i ORDER BY user_id', $this->tableName() ) ) );
	}

	/**
	 * Remove every entry.
	 */
	public function clear(): void {
		if ( ! $this->schema->ensureOnce( $this ) ) {
			return;
		}

		$wpdb = $this->wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $this->tableName() ) );
	}

	/**
	 * The WHERE clause and its values for a query's filters, starting with the table name for %i.
	 *
	 * @param LogQuery $query The query.
	 *
	 * @return array{0: string, 1: list<mixed>}
	 */
	private function where( LogQuery $query ): array {
		$clauses = [ '1=1' ];
		$args = [ $this->tableName() ];

		if ( $query->type !== null ) {
			$clauses[] = 'type = %s';
			$args[] = $query->type;
		}
		if ( $query->userId !== null ) {
			$clauses[] = 'user_id = %d';
			$args[] = $query->userId;
		}
		if ( $query->search !== null && $query->search !== '' ) {
			// Addresses are stored percent-encoded, so a search for text as the Logs page shows it also matches its encoded form.
			$terms = array_unique( [ $query->search, rawurlencode( $query->search ) ] );
			$matches = [];
			foreach ( $terms as $term ) {
				$like = '%' . $this->wpdb->esc_like( $term ) . '%';
				$matches[] = 'data LIKE %s OR uri LIKE %s';
				$args[] = $like;
				$args[] = $like;
			}
			$clauses[] = '( ' . implode( ' OR ', $matches ) . ' )';
		}

		return [ implode( ' AND ', $clauses ), $args ];
	}

	/**
	 * Store any value as JSON, falling back to its printed form when it can't be encoded.
	 *
	 * @param mixed $data The logged data.
	 */
	private function encode( mixed $data ): string {
		// Unescaped, so a search for a URL or accented text matches the stored data.
		$json = wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( ! is_string( $json ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r -- The printed form is what the logs page shows.
			$json = (string) wp_json_encode( print_r( $data, true ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		}

		// A table whose charset can't hold some characters gets them escaped instead, rather than refusing the entry.
		if ( $this->fit( 'data', $json ) !== $json ) {
			$json = (string) wp_json_encode( json_decode( $json, true ), JSON_UNESCAPED_SLASHES );
		}

		return $json;
	}

	/**
	 * Turn a stored row into an entry.
	 *
	 * @param object $row The row.
	 */
	private function toEntry( object $row ): LogEntry {
		$data = json_decode( (string) $row->data, true );
		if ( json_last_error() !== JSON_ERROR_NONE ) {
			$data = (string) $row->data;
		}

		return new LogEntry(
			(string) $row->type,
			(int) strtotime( $row->created . ' UTC' ),
			(int) $row->user_id,
			(string) $row->uri,
			$data,
			$row->processing_time === null ? null : (float) $row->processing_time,
			(int) $row->id,
		);
	}
}
