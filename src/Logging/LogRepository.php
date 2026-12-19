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
	 * The table's schema version; raise it whenever the CREATE TABLE statement changes.
	 */
	public const SCHEMA_VERSION = '1';

	/**
	 * The option holding the schema version installed on this site.
	 */
	public const SCHEMA_OPTION = 'openid-connect-generic-log-schema';

	/**
	 * The option the logs were kept in before the table, moved into it once.
	 */
	public const LEGACY_OPTION = 'openid-connect-generic-logs';

	/**
	 * Set up the repository.
	 *
	 * @param \wpdb $wpdb The site's database.
	 */
	public function __construct( private \wpdb $wpdb ) {
	}

	/**
	 * The table's name on the current site.
	 */
	public function tableName(): string {
		return $this->wpdb->prefix . 'openid_connect_generic_logs';
	}

	/**
	 * Create or update the table when the site's schema is older than this code, and move any logs from the legacy option into it.
	 *
	 * Cheap when the schema is current: one autoloaded option read.
	 */
	public function ensureSchema(): void {
		if ( get_option( self::SCHEMA_OPTION ) === self::SCHEMA_VERSION ) {
			return;
		}

		$this->installSchema();

		// Without the table, try again on a later request rather than lose the legacy logs.
		if ( ! $this->tableExists() ) {
			return;
		}

		$this->migrateLegacyOption();
		update_option( self::SCHEMA_OPTION, self::SCHEMA_VERSION, true );
	}

	/**
	 * Create the table, or bring it up to this schema.
	 */
	public function installSchema(): void {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table = $this->tableName();
		$charsetCollate = $this->wpdb->get_charset_collate();

		// dbDelta() needs this exact layout: two spaces after PRIMARY KEY, one field per line.
		dbDelta(
			"CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created datetime NOT NULL,
  type varchar(191) NOT NULL DEFAULT '',
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  uri text NOT NULL,
  data longtext NOT NULL,
  processing_time float DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY created (created),
  KEY type (type),
  KEY user_id (user_id)
) {$charsetCollate};"
		);
	}

	/**
	 * Whether the table exists on the current site.
	 */
	public function tableExists(): bool {
		$wpdb = $this->wpdb;
		$table = $this->tableName();

		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table;
	}

	/**
	 * Move the logs kept in the legacy option into the table, oldest first, then delete the option.
	 *
	 * Entries that aren't arrays are skipped, and an option that isn't a list is dropped.
	 *
	 * @return int How many entries were moved.
	 */
	public function migrateLegacyOption(): int {
		$legacy = get_option( self::LEGACY_OPTION, null );
		if ( $legacy === null ) {
			return 0;
		}

		$moved = 0;
		foreach ( is_array( $legacy ) ? $legacy : [] as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}

			$processingTime = $entry['processing_time'] ?? null;
			$stored = $this->insert(
				new LogEntry(
					is_scalar( $entry['type'] ?? null ) ? (string) $entry['type'] : '',
					is_numeric( $entry['time'] ?? null ) ? (int) $entry['time'] : 0,
					is_numeric( $entry['user_ID'] ?? null ) ? (int) $entry['user_ID'] : 0,
					is_scalar( $entry['uri'] ?? null ) ? (string) $entry['uri'] : '',
					$entry['data'] ?? '',
					is_numeric( $processingTime ) ? (float) $processingTime : null,
				)
			);
			if ( $stored ) {
				++$moved;
			}
		}

		delete_option( self::LEGACY_OPTION );

		return $moved;
	}

	/**
	 * Store an entry.
	 *
	 * @param LogEntry $entry The entry.
	 *
	 * @return bool Whether it was stored.
	 */
	public function insert( LogEntry $entry ): bool {
		$values = [
			'created' => gmdate( 'Y-m-d H:i:s', $entry->time ),
			'type'    => $entry->type,
			'user_id' => max( 0, $entry->userId ),
			'uri'     => $entry->uri,
			'data'    => $this->encode( $entry->data ),
		];
		$formats = [ '%s', '%s', '%d', '%s', '%s' ];
		if ( $entry->processingTime !== null ) {
			$values['processing_time'] = $entry->processingTime;
			$formats[] = '%f';
		}

		return (bool) $this->wpdb->insert( $this->tableName(), $values, $formats );
	}

	/**
	 * Keep only the newest entries.
	 *
	 * @param int $keep How many to keep; zero or less removes every entry.
	 */
	public function prune( int $keep ): void {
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
		$wpdb = $this->wpdb;

		return array_map( 'strval', $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT type FROM %i ORDER BY type', $this->tableName() ) ) );
	}

	/**
	 * Remove every entry.
	 */
	public function clear(): void {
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
			$like = '%' . $this->wpdb->esc_like( $query->search ) . '%';
			$clauses[] = '( data LIKE %s OR uri LIKE %s )';
			$args[] = $like;
			$args[] = $like;
		}

		return [ implode( ' AND ', $clauses ), $args ];
	}

	/**
	 * Store any value as JSON, falling back to its printed form when it can't be encoded.
	 *
	 * @param mixed $data The logged data.
	 */
	private function encode( mixed $data ): string {
		$json = wp_json_encode( $data );
		if ( is_string( $json ) ) {
			return $json;
		}

		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r -- The printed form is what the logs page shows.
		return (string) wp_json_encode( print_r( $data, true ) );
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
