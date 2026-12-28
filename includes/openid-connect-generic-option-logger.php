<?php
/**
 * Plugin logging class.
 *
 * @package   OpenID_Connect_Generic
 * @category  Logging
 * @author    Jonathan Daggerhart <jonathan@daggerhart.com>
 * @copyright 2015-2023 daggerhart
 * @license   http://www.gnu.org/licenses/gpl-2.0.txt GPL-2.0+
 */

defined( 'ABSPATH' ) || exit;

/**
 * OpenID_Connect_Generic_Option_Logger class.
 *
 * Records log messages, now in the plugin's log table, through the src/ logger.
 *
 * @deprecated 3.13.0 Removed in 4.0.0. The plugin's own logger stays available to its classes; code that builds its own logger should stop doing so.
 *
 * @package  OpenID_Connect_Generic
 * @category Logging
 */
class OpenID_Connect_Generic_Option_Logger {

	/**
	 * Thw WordPress option name/key.
	 *
	 * @deprecated 3.13.0 Removed in 4.0.0. Logs are kept in a database table; this option only holds logs not yet moved into it.
	 *
	 * @var string
	 */
	const OPTION_NAME = 'openid-connect-generic-logs';

	/**
	 * The default message type.
	 *
	 * @var string
	 */
	protected $default_message_type = 'none';

	/**
	 * The number of items to keep in the log.
	 *
	 * @var int
	 */
	protected $log_limit = 10000;

	/**
	 * Whether routine events are logged too.
	 *
	 * @var bool
	 */
	protected $verbose_logging = false;

	/**
	 * Whether or not logging is enabled.
	 *
	 * @var bool
	 */
	protected $logging_enabled = true;

	/**
	 * No longer used: logs are read from the log table each time.
	 *
	 * @var array
	 */
	protected $logs;

	/**
	 * Setup the logger according to the needs of the instance.
	 *
	 * @param string|null    $default_message_type The log message type.
	 * @param bool|TRUE|null $logging_enabled      Whether logging is enabled.
	 * @param int|null       $log_limit            The log entry limit.
	 * @param bool           $plugin_internal      Whether the plugin itself builds the logger, which raises no deprecation notice.
	 * @param bool|null      $verbose_logging      Whether routine events are logged too.
	 */
	public function __construct( $default_message_type = null, $logging_enabled = null, $log_limit = null, $plugin_internal = false, $verbose_logging = null ) {
		if ( ! $plugin_internal ) {
			_deprecated_class( __CLASS__, '3.13.0' );
		}
		if ( ! is_null( $default_message_type ) ) {
			$this->default_message_type = $default_message_type;
		}
		if ( ! is_null( $logging_enabled ) ) {
			$this->logging_enabled = boolval( $logging_enabled );
		}
		if ( ! is_null( $log_limit ) ) {
			$this->log_limit = intval( $log_limit );
		}
		if ( ! is_null( $verbose_logging ) ) {
			$this->verbose_logging = boolval( $verbose_logging );
		}
	}

	/**
	 * Save an array of data to the logs.
	 *
	 * @param string|array<string, string>|WP_Error $data            The log message data.
	 * @param string|null                           $type            The log message type.
	 * @param float|null                            $processing_time Optional event processing time.
	 * @param int|null                              $time            The log message timestamp (default: time()).
	 * @param int|null                              $user_ID         The current WordPress user ID (default: get_current_user_id()).
	 * @param string|null                           $request_uri     The related HTTP request URI (default: $_SERVER['REQUEST_URI']|'Unknown').
	 *
	 * @return bool
	 */
	public function log( $data, $type = null, $processing_time = null, $time = null, $user_ID = null, $request_uri = null ) {
		return $this->get_logger()->log( $data, ...$this->normalize_arguments( $type, $processing_time, $time, $user_ID, $request_uri ) );
	}

	/**
	 * Retrieve all log messages.
	 *
	 * @return array
	 */
	public function get_logs() {
		if ( $this->log_limit <= 0 ) {
			return array();
		}

		$entries = $this->get_repository()->find( new \OpenIdConnectGeneric\Logging\LogQuery( null, null, null, 1, $this->log_limit ) );

		return array_map(
			function ( $entry ) {
				return $entry->toLegacyArray();
			},
			array_reverse( $entries )
		);
	}

	/**
	 * Get the name of the option where this log is stored.
	 *
	 * @deprecated 3.13.0 Removed in 4.0.0. Logs are kept in a database table.
	 *
	 * @return string
	 */
	public function get_option_name() {
		_deprecated_function( __METHOD__, '3.13.0' );
		return self::OPTION_NAME;
	}

	/**
	 * Create a message array containing the data and other information.
	 *
	 * @param string|array<string, string>|WP_Error $data            The log message data.
	 * @param string|null                           $type            The log message type.
	 * @param float|null                            $processing_time Optional event processing time.
	 * @param int|null                              $time            The log message timestamp (default: time()).
	 * @param int|null                              $user_ID         The current WordPress user ID (default: get_current_user_id()).
	 * @param string|null                           $request_uri     The related HTTP request URI (default: $_SERVER['REQUEST_URI']|'Unknown').
	 *
	 * @return array
	 */
	protected function make_message( $data, $type, $processing_time, $time, $user_ID, $request_uri ) {
		return $this->get_logger()->entry( $data, ...$this->normalize_arguments( $type, $processing_time, $time, $user_ID, $request_uri ) )->toLegacyArray();
	}

	/**
	 * Keep the log count under the limit.
	 *
	 * @param array $logs The plugin logs.
	 *
	 * @return array
	 */
	protected function upkeep_logs( $logs ) {
		$items_to_remove = is_array( $logs ) ?
			count( $logs ) - $this->log_limit :
			0;

		if ( $items_to_remove > 0 ) {
			// Only keep the last $log_limit messages from the end.
			$logs = array_slice( $logs, $items_to_remove );
		}

		return $logs;
	}

	/**
	 * Replace the stored log messages with these.
	 *
	 * @param array $logs The array of log messages.
	 *
	 * @return bool
	 */
	protected function save_logs( $logs ) {
		$repository = $this->get_repository();
		$repository->clear();

		$saved = true;
		foreach ( is_array( $logs ) ? $logs : array() as $log ) {
			$saved = $repository->insert( $this->get_logger()->entry( $log['data'] ?? '', ...$this->normalize_arguments( $log['type'] ?? null, $log['processing_time'] ?? null, $log['time'] ?? null, $log['user_ID'] ?? null, $log['uri'] ?? null ) ) ) && $saved;
		}

		return $saved;
	}

	/**
	 * Clear all log messages.
	 *
	 * @return void
	 */
	public function clear_logs() {
		$this->get_repository()->clear();
	}

	/**
	 * The src/ logger, built with this logger's own settings, so loggers built with their own arguments keep them.
	 *
	 * @return \OpenIdConnectGeneric\Logging\Logger
	 */
	private function get_logger() {
		return new \OpenIdConnectGeneric\Logging\Logger(
			$this->get_repository(),
			new \OpenIdConnectGeneric\Logging\LoggingSettings(
				new \OpenIdConnectGeneric\Settings\ArraySettingsReader(
					array(
						'enable_logging'  => $this->logging_enabled,
						'log_limit'       => $this->log_limit,
						'verbose_logging' => $this->verbose_logging,
					)
				)
			),
			(string) $this->default_message_type
		);
	}

	/**
	 * The plugin's log storage, from the container on first use, because the plugin builds its logger before the container exists.
	 *
	 * @return \OpenIdConnectGeneric\Logging\LogRepository
	 */
	private function get_repository() {
		return OpenID_Connect_Generic::container()->get( \OpenIdConnectGeneric\Logging\LogRepository::class );
	}

	/**
	 * Give the src/ logger the types it takes from the loosely typed arguments this class has always accepted.
	 *
	 * @param mixed $type            The log message type.
	 * @param mixed $processing_time The event processing time.
	 * @param mixed $time            The log message timestamp.
	 * @param mixed $user_ID         The WordPress user ID.
	 * @param mixed $request_uri     The related HTTP request URI.
	 *
	 * @return array{0: string|null, 1: float|null, 2: int|null, 3: int|null, 4: string|null}
	 */
	private function normalize_arguments( $type, $processing_time, $time, $user_ID, $request_uri ) {
		return array(
			( ! empty( $type ) && is_scalar( $type ) ) ? (string) $type : null,
			is_numeric( $processing_time ) ? (float) $processing_time : null,
			is_numeric( $time ) ? (int) $time : null,
			is_null( $user_ID ) ? null : intval( $user_ID ),
			( ! empty( $request_uri ) && is_scalar( $request_uri ) ) ? (string) $request_uri : null,
		);
	}

	/**
	 * Get a simple html table of all the logs.
	 *
	 * @deprecated 3.13.0 Removed in 4.0.0. Logs are shown on their own admin page, Settings > OpenID Connect Client > Logs.
	 *
	 * @param array $logs The array of log messages.
	 *
	 * @return string
	 */
	public function get_logs_table( $logs = array() ) {
		_deprecated_function( __METHOD__, '3.13.0' );

		if ( empty( $logs ) ) {
			$logs = $this->get_logs();
		}
		$logs = array_reverse( $logs );

		ob_start();
		?>
		<table id="logger-table" class="wp-list-table widefat fixed striped posts">
			<thead>
				<th class="col-details"><?php esc_html_e( 'Details', 'daggerhart-openid-connect-generic' ); ?></th>
				<th class="col-data"><?php esc_html_e( 'Data', 'daggerhart-openid-connect-generic' ); ?></th>
			</thead>
			<tbody>
			<?php foreach ( $logs as $log ) { ?>
				<tr>
					<td class="col-details">
						<div>
							<label><?php esc_html_e( 'Date', 'daggerhart-openid-connect-generic' ); ?></label>
							<?php print esc_html( ! empty( $log['time'] ) ? gmdate( 'Y-m-d H:i:s', $log['time'] ) : '' ); ?>
						</div>
						<div>
							<label><?php esc_html_e( 'Type', 'daggerhart-openid-connect-generic' ); ?></label>
							<?php print esc_html( ! empty( $log['type'] ) ? $log['type'] : '' ); ?>
						</div>
						<div>
							<label><?php esc_html_e( 'User', 'daggerhart-openid-connect-generic' ); ?>: </label>
							<?php print esc_html( ( get_userdata( $log['user_ID'] ) ) ? get_userdata( $log['user_ID'] )->user_login : '0' ); ?>
						</div>
						<div>
							<label><?php esc_html_e( 'URI ', 'daggerhart-openid-connect-generic' ); ?>: </label>
							<?php print esc_url( ! empty( $log['uri'] ) ? $log['uri'] : '' ); ?>
						</div>
						<div>
							<label><?php esc_html_e( 'Response&nbsp;Time&nbsp;(sec)', 'daggerhart-openid-connect-generic' ); ?></label>
							<?php print esc_html( ! empty( $log['processing_time'] ) ? $log['processing_time'] : 0 ); ?>
						</div>
					</td>
					<td class="col-data">
						<?php $log_data = ! empty( $log['data'] ) ? print_r( $log['data'], true ) : ''; ?>
						<pre><?php print esc_html( $log_data ); ?></pre>
					</td>
				</tr>
			<?php } ?>
			</tbody>
		</table>
		<?php
		$output = ob_get_clean();

		return $output;
	}
}
