<?php
/**
 * Log entry.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Logging;

/**
 * One logged event, as stored and as shown.
 *
 * @internal
 */
final class LogEntry {

	/**
	 * Set up the entry.
	 *
	 * @param string     $type           What kind of event it was.
	 * @param int        $time           When it happened, as a Unix timestamp.
	 * @param int        $userId         The user it happened to, or 0 for a visitor.
	 * @param string     $uri            The request it happened in.
	 * @param mixed      $data           What was logged.
	 * @param float|null $processingTime How long the event took, in seconds, when measured.
	 * @param int|null   $id             The stored entry's id, or null before it is stored.
	 */
	public function __construct(
		public readonly string $type,
		public readonly int $time,
		public readonly int $userId,
		public readonly string $uri,
		public readonly mixed $data,
		public readonly ?float $processingTime = null,
		public readonly ?int $id = null,
	) {
	}

	/**
	 * The entry in the array shape the 3.x logger returned, for code that reads logs through it.
	 *
	 * @transitional Removed with the includes/ logger in 4.0.
	 *
	 * @return array{type: string, time: int, user_ID: int, uri: string, data: mixed, processing_time: float|null}
	 */
	public function toLegacyArray(): array {
		return [
			'type'            => $this->type,
			'time'            => $this->time,
			'user_ID'         => $this->userId,
			'uri'             => $this->uri,
			'data'            => $this->data,
			'processing_time' => $this->processingTime,
		];
	}
}
