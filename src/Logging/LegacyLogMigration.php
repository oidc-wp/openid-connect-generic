<?php
/**
 * Legacy log migration.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Logging;

/**
 * Moves the logs sites kept in an option before 3.13.0 into the log table, once, when the table is installed.
 *
 * @internal
 * @transitional Only sites upgrading from before 3.13.0 need it; removable once those can't upgrade directly (4.0 at the earliest).
 */
final class LegacyLogMigration {

	/**
	 * The option the logs were kept in before the table.
	 */
	public const LEGACY_OPTION = 'openid-connect-generic-logs';

	/**
	 * Move the logs kept in the legacy option into the table, oldest first, then delete the option.
	 *
	 * Entries that aren't arrays are skipped, and an option that isn't a list is dropped. Entries the table refuses are left in the option rather than deleted; they are tried again only when a later schema version runs the migration again.
	 *
	 * @param LogRepository $repository Where the entries go.
	 *
	 * @return int How many entries were moved.
	 */
	public function run( LogRepository $repository ): int {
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
			$stored = $repository->insert(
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
}
