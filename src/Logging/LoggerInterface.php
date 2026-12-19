<?php
/**
 * Logger contract.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Logging;

/**
 * Records what the plugin did, for admins troubleshooting a login.
 *
 * @internal
 */
interface LoggerInterface {

	/**
	 * Record an event, when logging is enabled.
	 *
	 * @param mixed       $data           What to record; an array's 'type' key or an error's code becomes the type when none is given.
	 * @param string|null $type           What kind of event it is.
	 * @param float|null  $processingTime How long it took, in seconds.
	 * @param int|null    $time           When it happened, as a Unix timestamp; now when not given.
	 * @param int|null    $userId         The user it happened to; the current user when not given.
	 * @param string|null $requestUri     The request it happened in; the current request when not given.
	 *
	 * @return bool Whether it was recorded.
	 */
	public function log( mixed $data, ?string $type = null, ?float $processingTime = null, ?int $time = null, ?int $userId = null, ?string $requestUri = null ): bool;
}
