<?php
/**
 * Tests for the move of logs from before the log table.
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
 * Legacy log migration test case.
 */
class LegacyLogMigrationTest extends WP_UnitTestCase {

	/**
	 * Where entries are stored.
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
	 * Logs from the legacy option move into the table, oldest first, and the option is deleted.
	 */
	public function test_migrates_legacy_option(): void {
		update_option(
			LegacyLogMigration::LEGACY_OPTION,
			[
				[
					'type'            => 'old',
					'time'            => 1600000000,
					'user_ID'         => 3,
					'uri'             => '/old',
					'data'            => [ 'kept' => true ],
					'processing_time' => 2,
				],
				'not an entry',
				[ 'data' => 'missing fields' ],
				[
					'type' => 'newer',
					'time' => 1600000100,
					'data' => 'newer',
				],
			],
			false
		);

		$this->assertSame( 3, ( new LegacyLogMigration() )->run( $this->repository ) );
		$this->assertNull( get_option( LegacyLogMigration::LEGACY_OPTION, null ) );

		[ $old, $missing, $newer ] = $this->repository->find( new LogQuery( newestFirst: false ) );
		$this->assertSame( [ 'old', 1600000000, 3, '/old', [ 'kept' => true ], 2.0 ], [ $old->type, $old->time, $old->userId, $old->uri, $old->data, $old->processingTime ] );
		$this->assertSame( [ '', 0, 0, '', 'missing fields', null ], [ $missing->type, $missing->time, $missing->userId, $missing->uri, $missing->data, $missing->processingTime ] );
		$this->assertSame( 'newer', $newer->data );
	}

	/**
	 * Entries the table refuses stay in the legacy option, so nothing is lost.
	 */
	public function test_refused_legacy_entries_stay_in_option(): void {
		update_option(
			LegacyLogMigration::LEGACY_OPTION,
			[
				[ 'data' => 'moves' ],
				[ 'data' => 'refuse-me' ],
			],
			false
		);
		$table = $this->repository->tableName();
		$refuse = fn ( $query ) => str_contains( (string) $query, "INSERT INTO `{$table}`" ) && str_contains( (string) $query, 'refuse-me' ) ? '' : $query;
		add_filter( 'query', $refuse );

		try {
			$this->assertSame( 1, ( new LegacyLogMigration() )->run( $this->repository ) );
		} finally {
			remove_filter( 'query', $refuse );
		}

		$this->assertSame( [ [ 'data' => 'refuse-me' ] ], get_option( LegacyLogMigration::LEGACY_OPTION ) );
		$this->assertSame( [ 'moves' ], $this->data( new LogQuery() ) );
	}

	/**
	 * A legacy option that isn't a list is dropped, and no option means nothing to move.
	 */
	public function test_malformed_or_missing_legacy_option(): void {
		$this->assertSame( 0, ( new LegacyLogMigration() )->run( $this->repository ) );

		update_option( LegacyLogMigration::LEGACY_OPTION, 'corrupted', false );
		$this->assertSame( 0, ( new LegacyLogMigration() )->run( $this->repository ) );
		$this->assertNull( get_option( LegacyLogMigration::LEGACY_OPTION, null ) );
		$this->assertSame( 0, $this->repository->count( new LogQuery() ) );
	}

	/**
	 * Entries move under the type names used since 3.13.0; the type that covered three user events is split by its message, and entries that only recorded an action firing are dropped.
	 */
	public function test_migration_renames_old_types(): void {
		$legacy = [];
		foreach ( LegacyLogMigration::RENAMED_TYPES as $old => $new ) {
			$legacy[] = [
				'type' => $old,
				'time' => 1600000000,
				'data' => $old,
			];
		}
		$legacy[] = [
			'type' => 'OpenID_Connect_Generic_Client_Wrapper::create_new_user',
			'time' => 1600000000,
			'data' => 'New user created: someone (3)',
		];
		$legacy[] = [
			'type' => 'OpenID_Connect_Generic_Client_Wrapper::create_new_user',
			'time' => 1600000000,
			'data' => 'Existing user updated: someone (3)',
		];
		$legacy[] = [
			'type' => 'OpenID_Connect_Generic_Client_Wrapper::create_new_user',
			'time' => 1600000000,
			'data' => 'Existing user (3) not linked: its stored value differs from the claim.',
		];
		$legacy[] = [
			'type' => 'do_action',
			'time' => 1600000000,
			'data' => 'openid-connect-generic-user-logged-in',
		];
		$legacy[] = [
			'type' => 'invalid_grant',
			'time' => 1600000000,
			'data' => 'kept as the provider named it',
		];
		update_option( LegacyLogMigration::LEGACY_OPTION, $legacy, false );

		$moved = ( new LegacyLogMigration() )->run( $this->repository );

		$types = array_map( fn ( LogEntry $entry ) => $entry->type, $this->repository->find( new LogQuery( newestFirst: false ) ) );
		$this->assertSame( count( $legacy ) - 1, $moved );
		$this->assertSame(
			array_merge( array_values( LegacyLogMigration::RENAMED_TYPES ), [ 'user-created', 'user-updated', 'user-link-mismatch', 'invalid_grant' ] ),
			$types
		);
		$this->assertNull( get_option( LegacyLogMigration::LEGACY_OPTION, null ) );
	}
}
