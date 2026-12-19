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
	public const SCHEMA_VERSION = '2';

	/**
	 * The option holding the schema version installed on this site.
	 */
	public const SCHEMA_OPTION = 'openid-connect-generic-log-schema';

	/**
	 * The option the logs were kept in before the table, moved into it once.
	 */
	public const LEGACY_OPTION = 'openid-connect-generic-logs';

	/**
	 * The option that marks a schema install in progress, so only one request migrates the legacy logs.
	 */
	public const LOCK_OPTION = 'openid-connect-generic-log-schema-lock';

	/**
	 * The transient that holds off another install after one failed to create the table.
	 */
	public const RETRY_TRANSIENT = 'openid-connect-generic-log-schema-retry';

	/**
	 * Seconds after which a lock left by a request that never finished is taken over.
	 */
	private const LOCK_TIMEOUT = 600;

	/**
	 * The table prefixes whose schema this request has already checked, so sites switched to with switch_to_blog() get theirs too.
	 *
	 * @var array<string, true>
	 */
	private array $checked = [];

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
		$this->checked[ $this->wpdb->prefix ] = true;

		if ( get_option( self::SCHEMA_OPTION ) === self::SCHEMA_VERSION || get_transient( self::RETRY_TRANSIENT ) ) {
			return;
		}

		if ( ! $this->lock() ) {
			return;
		}

		try {
			$this->installSchema();

			// Without the table, keep the legacy logs and try again later, not on every request.
			if ( ! $this->tableExists() ) {
				set_transient( self::RETRY_TRANSIENT, 1, HOUR_IN_SECONDS );
				return;
			}

			$this->migrateLegacyOption();
			update_option( self::SCHEMA_OPTION, self::SCHEMA_VERSION, true );
		} finally {
			$this->unlock();
		}
	}

	/**
	 * Claim the schema install for this request, or take over a lock left by one that never finished.
	 *
	 * Written straight to the options table: add_option() reports success to concurrent requests.
	 *
	 * @return bool Whether this request holds the lock.
	 */
	private function lock(): bool {
		$wpdb = $this->wpdb;
		$now = time();

		if ( $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", self::LOCK_OPTION, (string) $now ) ) === 1 ) {
			return true;
		}

		$lockedAt = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK_OPTION ) );
		if ( $lockedAt === null || $now - (int) $lockedAt < self::LOCK_TIMEOUT ) {
			return false;
		}

		// Only one request can replace the stale value it read.
		return $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", (string) $now, self::LOCK_OPTION, $lockedAt ) ) === 1;
	}

	/**
	 * Release the schema install lock.
	 */
	private function unlock(): void {
		$wpdb = $this->wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s", self::LOCK_OPTION ) );
	}

	/**
	 * Check the schema the first time the current site's table is used in a request, for sites that log before init or through switch_to_blog().
	 */
	private function ensureSchemaOnce(): void {
		if ( ! isset( $this->checked[ $this->wpdb->prefix ] ) ) {
			$this->ensureSchema();
		}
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
  processing_time double DEFAULT NULL,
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

		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );

		// Table names may come back in another case on servers that store them in lowercase.
		return is_string( $found ) && strcasecmp( $found, $table ) === 0;
	}

	/**
	 * Move the logs kept in the legacy option into the table, oldest first, then delete the option.
	 *
	 * Entries that aren't arrays are skipped, and an option that isn't a list is dropped. Entries the table refuses stay in the option, so nothing is lost.
	 *
	 * @return int How many entries were moved.
	 */
	public function migrateLegacyOption(): int {
		$legacy = get_option( self::LEGACY_OPTION, null );
		if ( $legacy === null ) {
			return 0;
		}

		$moved = 0;
		$refused = [];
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
			} else {
				$refused[] = $entry;
			}
		}

		if ( $refused === [] ) {
			delete_option( self::LEGACY_OPTION );
		} else {
			update_option( self::LEGACY_OPTION, $refused, false );
		}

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
		$this->ensureSchemaOnce();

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

		return (bool) $this->wpdb->insert( $this->tableName(), $values, $formats );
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
		$this->ensureSchemaOnce();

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
		$this->ensureSchemaOnce();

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
		$this->ensureSchemaOnce();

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
		$this->ensureSchemaOnce();

		$wpdb = $this->wpdb;

		return array_map( 'strval', $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT type FROM %i ORDER BY type', $this->tableName() ) ) );
	}

	/**
	 * Remove every entry.
	 */
	public function clear(): void {
		$this->ensureSchemaOnce();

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
