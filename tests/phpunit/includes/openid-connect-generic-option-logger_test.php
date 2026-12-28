<?php
/**
 * Class OpenID_Connect_Generic_Option_Logger_Test
 *
 * @package   OpenID_Connect_Generic
 */

/**
 * Plugin logging class test case.
 */
class OpenID_Connect_Generic_Option_Logger_Test extends WP_UnitTestCase {

	/**
	 * @var OpenID_Connect_Generic_Option_Logger $logger
	 */
	private  $logger;

	/**
	 * Test case setup method.
	 *
	 * @return void
	 */
	public function setUp(): void {

		parent::setUp();

		// Building the logger outside the plugin is deprecated; this suite does it on purpose.
		$this->setExpectedDeprecated( 'OpenID_Connect_Generic_Option_Logger' );

		// Initialize a logger instance with some testable defaults.
		$this->logger = new OpenID_Connect_Generic_Option_Logger( null, true, 2 );

	}

	/**
	 * Test case cleanup method.
	 *
	 * @return void
	 */
	public function tearDown(): void {

		// Make sure we cleanup any test log entries.
		$this->logger->clear_logs();

		// Clean-up the logger instance.
		unset( $this->logger );

		parent::tearDown();

	}

	/**
	 * Test logger has an OpenID_Connect_Generic_Option_Logger_Test $default_message_type property.
	 *
	 * @group LoggerTests
	 */
	public function test_logger_has_default_message_type_propery() {

		$this->assertObjectHasProperty( 'default_message_type', $this->logger, 'OpenID_Connect_Generic_Option_Logger has a $default_message_type property.' );

	}

	/**
	 * Test logger has an OpenID_Connect_Generic_Option_Logger_Test $log_limit property.
	 *
	 * @group LoggerTests
	 */
	public function test_logger_has_log_limit_propery() {

		$this->assertObjectHasProperty( 'log_limit', $this->logger, 'OpenID_Connect_Generic_Option_Logger has a $log_limit property.' );

	}

	/**
	 * Test logger has an OpenID_Connect_Generic_Option_Logger_Test $logging_enabled property.
	 *
	 * @group LoggerTests
	 */
	public function test_logger_has_logging_enabled_propery() {

		$this->assertObjectHasProperty( 'logging_enabled', $this->logger, 'OpenID_Connect_Generic_Option_Logger has a $logging_enabled property.' );

	}

	/**
	 * Test logger has an OpenID_Connect_Generic_Option_Logger_Test $logs property.
	 *
	 * @group LoggerTests
	 */
	public function test_logger_has_logs_propery() {

		$this->assertObjectHasProperty( 'logs', $this->logger, 'OpenID_Connect_Generic_Option_Logger_Test has a $logs property.' );

	}

	/**
	 * Test plugin logger get_option_name() method.
	 *
	 * @group LoggerTests
	 */
	public function test_plugin_logger_get_option_name() {

		$this->setExpectedDeprecated( 'OpenID_Connect_Generic_Option_Logger::get_option_name' );
		$expected_option_name = 'openid-connect-generic-logs';
		$this->assertEquals( $expected_option_name, $this->logger->get_option_name(), 'OpenID_Connect_Generic_Option_Logger has a correct OPTION_NAME.' );

	}

	/**
	 * Test plugin logger upkeep_logs() method.
	 *
	 * @group LoggerTests
	 */
	public function test_plugin_logger_upkeep_logs() {

		$type            = 'test';
		$time            = time();
		$user_ID         = 0;
		$request_uri     = 'https://domain.tld';
		$data            = 'test';
		$processing_time = 100;

		// Construct a test message.
		$message = array(
			'type'            => $type,
			'time'            => $time,
			'user_ID'         => $user_ID,
			'uri'             => $request_uri,
			'data'            => $data,
			'processing_time' => $processing_time,
		);

		$this->logger->log( $type, $data, $processing_time, $time, $user_ID, $request_uri );
		$logs = $this->logger->get_logs();

		$this->assertIsArray( $logs, 'OpenID_Connect_Generic_Option_Logger logs is an array.' );
		$this->assertNonEmptyMultidimensionalArray( $logs, 'OpenID_Connect_Generic_Option_Logger logs is a populated multidimensional array of log entries.' );
		$this->assertEqualSets( $message, $logs[0], 'OpenID_Connect_Generic_Option_Logger first log entry message matches the created test log message.' );
		$this->assertArrayHasKey( 'type', $logs[0], 'OpenID_Connect_Generic_Option_Logger log message has a "type" attribute.' );
		$this->assertArrayHasKey( 'time', $logs[0], 'OpenID_Connect_Generic_Option_Logger log message has a "time" attribute.' );
		$this->assertArrayHasKey( 'user_ID', $logs[0], 'OpenID_Connect_Generic_Option_Logger log message has a "user_ID" attribute.' );
		$this->assertArrayHasKey( 'uri', $logs[0], 'OpenID_Connect_Generic_Option_Logger log message has a "uri" attribute.' );
		$this->assertArrayHasKey( 'data', $logs[0], 'OpenID_Connect_Generic_Option_Logger log message has a "data" attribute.' );
		$this->assertArrayHasKey( 'processing_time', $logs[0], 'OpenID_Connect_Generic_Option_Logger log message has a "processing_time" attribute.' );

	}

	/**
	 * Test nothing is logged while logging is disabled.
	 *
	 * @group LoggerTests
	 */
	public function test_log_disabled_writes_nothing() {

		$logger = new OpenID_Connect_Generic_Option_Logger( null, false, 2 );

		$this->assertFalse( $logger->log( 'ignored' ) );
		$this->assertSame( array(), $this->logger->get_logs() );

	}

	/**
	 * Test a written entry is reported as saved.
	 *
	 * @group LoggerTests
	 */
	public function test_log_returns_true_when_written() {

		$this->assertTrue( $this->logger->log( 'saved' ) );

	}

	/**
	 * Test the log keeps only the newest entries, up to the limit, oldest first.
	 *
	 * @group LoggerTests
	 */
	public function test_log_keeps_newest_entries_at_limit() {

		$this->logger->log( 'first' );
		$this->logger->log( 'second' );
		$this->logger->log( 'third' );

		$this->assertSame( array( 'second', 'third' ), wp_list_pluck( $this->logger->get_logs(), 'data' ) );

	}

	/**
	 * Test a logger with a lower limit returns only the newest entries already stored.
	 *
	 * @group LoggerTests
	 */
	public function test_get_logs_applies_limit_to_stored_entries() {

		$this->logger->log( 'first' );
		$this->logger->log( 'second' );

		$smaller = new OpenID_Connect_Generic_Option_Logger( null, true, 1 );

		$this->assertSame( array( 'second' ), wp_list_pluck( $smaller->get_logs(), 'data' ) );

	}

	/**
	 * Test how an entry's type is chosen.
	 *
	 * @group LoggerTests
	 */
	public function test_log_type_rules() {

		$this->logger->log( 'default type' );
		$this->logger->log( array( 'type' => 'from-data', 'detail' => 'kept' ) );
		$logs = $this->logger->get_logs();
		$this->assertSame( 'none', $logs[0]['type'], 'The default type is used when none is given.' );
		$this->assertSame( 'from-data', $logs[1]['type'], 'A type in the data is used and removed from it.' );
		$this->assertSame( array( 'detail' => 'kept' ), $logs[1]['data'] );

		$this->logger->log( new WP_Error( 'error-code', 'Error message' ) );
		$this->logger->log( array( 'type' => 'ignored', 'detail' => 'kept' ), 'explicit' );
		$logs = $this->logger->get_logs();
		$this->assertSame( 'error-code', $logs[0]['type'], 'An error uses its code as the type.' );
		$this->assertSame( 'Error message', $logs[0]['data'], 'An error is logged as its message.' );
		$this->assertSame( 'explicit', $logs[1]['type'], 'An explicit type wins.' );
		$this->assertSame( array( 'type' => 'ignored', 'detail' => 'kept' ), $logs[1]['data'], 'With an explicit type, the data is kept as given.' );

		$typed = new OpenID_Connect_Generic_Option_Logger( 'error', true, 2 );
		$typed->log( 'typed' );
		$this->assertSame( 'error', $typed->get_logs()[1]['type'], 'The logger\'s default type is used.' );

	}

	/**
	 * Test the time, user and request URI an entry gets when they aren't given.
	 *
	 * @group LoggerTests
	 */
	public function test_log_fills_in_time_user_and_uri() {

		$user = self::factory()->user->create();
		wp_set_current_user( $user );
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : null;
		$_SERVER['REQUEST_URI'] = '/callback?code=secret-code&state=abc';
		$before = time();

		try {
			$this->logger->log( 'filled in', null, 0.25 );
			unset( $_SERVER['REQUEST_URI'] );
			$this->logger->log( 'no request' );
		} finally {
			// Later tests read the request URI.
			if ( is_null( $request_uri ) ) {
				unset( $_SERVER['REQUEST_URI'] );
			} else {
				$_SERVER['REQUEST_URI'] = $request_uri;
			}
		}

		$logs = $this->logger->get_logs();
		$this->assertGreaterThanOrEqual( $before, $logs[0]['time'] );
		$this->assertLessThanOrEqual( time(), $logs[0]['time'] );
		$this->assertSame( $user, $logs[0]['user_ID'] );
		$this->assertSame( '/callback?code=&state=abc', $logs[0]['uri'], 'The authorization code is removed from the URI.' );
		$this->assertSame( 0.25, $logs[0]['processing_time'] );
		$this->assertSame( 'Unknown', $logs[1]['uri'] );
		$this->assertNull( $logs[1]['processing_time'] );

	}

	/**
	 * Test clearing the logs removes every entry.
	 *
	 * @group LoggerTests
	 */
	public function test_clear_logs_removes_entries() {

		$this->logger->log( 'to clear' );
		$this->logger->clear_logs();

		$this->assertSame( array(), $this->logger->get_logs() );

	}

	/**
	 * Test the logs table lists entries newest first, escaped.
	 *
	 * @group LoggerTests
	 */
	public function test_get_logs_table_lists_newest_first_escaped() {

		$this->setExpectedDeprecated( 'OpenID_Connect_Generic_Option_Logger::get_logs_table' );
		$this->logger->log( 'older entry', 'older-type' );
		$this->logger->log( '<script>newer</script>', 'newer-type' );

		$table = $this->logger->get_logs_table();

		$this->assertStringContainsString( 'id="logger-table"', $table );
		$this->assertLessThan( strpos( $table, 'older-type' ), strpos( $table, 'newer-type' ) );
		$this->assertStringContainsString( '&lt;script&gt;newer&lt;/script&gt;', $table );
		$this->assertStringNotContainsString( '<script>newer', $table );

	}

	/**
	 * The plugin's own logger takes verbose logging as its fifth argument; other loggers leave routine events out.
	 *
	 * @group LoggerTests
	 */
	public function test_verbose_logging_argument() {
		$quiet = new OpenID_Connect_Generic_Option_Logger( 'error', true, 10, true );
		$this->assertFalse( $quiet->log( 'routine', 'token-request' ) );

		$verbose = new OpenID_Connect_Generic_Option_Logger( 'error', true, 10, true, true );
		$this->assertTrue( $verbose->log( 'routine', 'token-request' ) );
	}
}
