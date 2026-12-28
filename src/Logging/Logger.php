<?php
/**
 * Logger.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Logging;

/**
 * Records events in the log table, keeping it to the configured number of entries.
 *
 * @internal
 */
final class Logger implements LoggerInterface {

	/**
	 * Types of routine or repeated events, written only with verbose logging, so they don't push errors out of the log on a busy site.
	 *
	 * @var string[]
	 */
	public const VERBOSE_TYPES = [
		'authentication-url-built',
		'shortcode-endpoint-ignored',
		'token-request',
		'token-refresh',
		'userinfo-request',
	];

	/**
	 * Set up the logger.
	 *
	 * @param LogRepository   $repository  Where entries are stored.
	 * @param LoggingSettings $settings    Whether to log, and how many entries to keep.
	 * @param string          $defaultType The type of entries that don't say what kind of event they are.
	 */
	public function __construct(
		private LogRepository $repository,
		private LoggingSettings $settings,
		private string $defaultType = 'none',
	) {
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param mixed       $data           What to record.
	 * @param string|null $type           What kind of event it is.
	 * @param float|null  $processingTime How long it took, in seconds.
	 * @param int|null    $time           When it happened.
	 * @param int|null    $userId         The user it happened to.
	 * @param string|null $requestUri     The request it happened in.
	 */
	public function log( mixed $data, ?string $type = null, ?float $processingTime = null, ?int $time = null, ?int $userId = null, ?string $requestUri = null ): bool {
		if ( ! $this->settings->isEnabled() ) {
			return false;
		}

		$entry = $this->entry( $data, $type, $processingTime, $time, $userId, $requestUri );
		if ( ! $this->settings->isVerbose() && in_array( $entry->type, self::VERBOSE_TYPES, true ) ) {
			return false;
		}

		$stored = $this->repository->insert( $entry );
		$this->repository->prune( $this->settings->limit() );

		return $stored;
	}

	/**
	 * Build the entry an event is recorded as, filling in what wasn't given.
	 *
	 * @param mixed       $data           What to record.
	 * @param string|null $type           What kind of event it is.
	 * @param float|null  $processingTime How long it took, in seconds.
	 * @param int|null    $time           When it happened.
	 * @param int|null    $userId         The user it happened to.
	 * @param string|null $requestUri     The request it happened in.
	 */
	public function entry( mixed $data, ?string $type = null, ?float $processingTime = null, ?int $time = null, ?int $userId = null, ?string $requestUri = null ): LogEntry {
		if ( empty( $type ) ) {
			$type = $this->defaultType;

			if ( is_array( $data ) && isset( $data['type'] ) ) {
				$type = is_scalar( $data['type'] ) ? (string) $data['type'] : $type;
				unset( $data['type'] );
			}

			if ( is_wp_error( $data ) ) {
				$type = (string) $data->get_error_code();
				$data = $data->get_error_message( $type );
			}
		}

		if ( empty( $requestUri ) ) {
			$requestUri = empty( $_SERVER['REQUEST_URI'] ) ? 'Unknown' : esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) );
			// Never keep an authorization code.
			$requestUri = (string) preg_replace( '/code=([^&]+)/i', 'code=', $requestUri );
		}

		return new LogEntry(
			$type,
			empty( $time ) ? time() : $time,
			$userId ?? get_current_user_id(),
			$requestUri,
			$data,
			$processingTime,
		);
	}
}
