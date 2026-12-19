<?php
/**
 * Log table schema.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Logging;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Creates the log table, and locks its install in the options table.

/**
 * Keeps each site's log table at the schema this code expects, installing it once per schema version, one request at a time.
 *
 * @internal
 */
final class LogSchema {

	/**
	 * The table's schema version; raise it whenever the CREATE TABLE statement changes.
	 */
	public const SCHEMA_VERSION = '2';

	/**
	 * The option holding the schema version installed on this site.
	 */
	public const SCHEMA_OPTION = 'openid-connect-generic-log-schema';

	/**
	 * The option that marks a schema install in progress, so only one request installs and migrates.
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
	 * Whether each site's table can be used, by table prefix, once this request has checked it, so sites switched to with switch_to_blog() get theirs too.
	 *
	 * @var array<string, bool>
	 */
	private array $available = [];

	/**
	 * The value this request wrote to the install lock, so it only ever releases its own lock.
	 *
	 * @var string|null
	 */
	private ?string $lockValue = null;

	/**
	 * Set up the schema.
	 *
	 * @param \wpdb              $wpdb      The site's database.
	 * @param LegacyLogMigration $migration The one-time move of logs from before the table.
	 */
	public function __construct( private \wpdb $wpdb, private LegacyLogMigration $migration ) {
	}

	/**
	 * The table's name on the current site.
	 */
	public function tableName(): string {
		return $this->wpdb->prefix . 'openid_connect_generic_logs';
	}

	/**
	 * Create or update the table when the site's schema is older than this code, then move any logs from before the table into it.
	 *
	 * Cheap when the schema is current: one autoloaded option read.
	 *
	 * @param LogRepository $repository Where the legacy logs are moved.
	 *
	 * @return bool Whether the table can be used.
	 */
	public function ensure( LogRepository $repository ): bool {
		$prefix = $this->wpdb->prefix;
		// Unusable until shown otherwise, which also stops the migration's inserts from checking again.
		$this->available[ $prefix ] = false;

		if ( get_option( self::SCHEMA_OPTION ) === self::SCHEMA_VERSION ) {
			$this->available[ $prefix ] = true;
			return true;
		}

		// After a failed install, leave the table alone until the back-off ends.
		if ( get_transient( self::RETRY_TRANSIENT ) ) {
			return false;
		}

		// Another request is installing; use the table only if it is already there.
		if ( ! $this->lock() ) {
			$this->available[ $prefix ] = $this->tableExists();
			return $this->available[ $prefix ];
		}

		try {
			$this->install();

			// Without the table, keep the legacy logs and try again later, not on every request.
			if ( ! $this->tableExists() ) {
				set_transient( self::RETRY_TRANSIENT, 1, HOUR_IN_SECONDS );
				return false;
			}

			$this->available[ $prefix ] = true;
			$this->migration->run( $repository );
			update_option( self::SCHEMA_OPTION, self::SCHEMA_VERSION, true );
		} finally {
			$this->unlock();
		}

		return true;
	}

	/**
	 * Check the schema the first time the current site's table is used in a request, for code that logs before init or through switch_to_blog().
	 *
	 * @param LogRepository $repository Where the legacy logs are moved.
	 *
	 * @return bool Whether the table can be used.
	 */
	public function ensureOnce( LogRepository $repository ): bool {
		return $this->available[ $this->wpdb->prefix ] ?? $this->ensure( $repository );
	}

	/**
	 * After a write fails, find out whether the table has gone (a dropped table, a partial database copy), and if so have the next request install it again.
	 */
	public function recheck(): void {
		if ( $this->tableExists() ) {
			return;
		}

		$this->available[ $this->wpdb->prefix ] = false;
		delete_option( self::SCHEMA_OPTION );
	}

	/**
	 * Create the table, or bring it up to this schema.
	 */
	public function install(): void {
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
	 * Claim the schema install for this request, or take over a lock left by one that never finished.
	 *
	 * Written straight to the options table: add_option() reports success to concurrent requests.
	 *
	 * @return bool Whether this request holds the lock.
	 */
	private function lock(): bool {
		$wpdb = $this->wpdb;
		$now = time();
		// Unique to this request, so a request that took over a stale lock can't have it released by the original holder.
		$value = $now . ':' . wp_generate_uuid4();

		if ( $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", self::LOCK_OPTION, $value ) ) === 1 ) {
			$this->lockValue = $value;
			return true;
		}

		$lockedAt = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK_OPTION ) );
		if ( $lockedAt === null || $now - (int) $lockedAt < self::LOCK_TIMEOUT ) {
			return false;
		}

		// Only one request can replace the stale value it read.
		if ( $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $value, self::LOCK_OPTION, $lockedAt ) ) !== 1 ) {
			return false;
		}

		$this->lockValue = $value;
		return true;
	}

	/**
	 * Release the schema install lock.
	 */
	private function unlock(): void {
		if ( $this->lockValue === null ) {
			return;
		}

		$wpdb = $this->wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", self::LOCK_OPTION, $this->lockValue ) );
		$this->lockValue = null;
	}
}
