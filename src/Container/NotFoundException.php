<?php
/**
 * Exception for an unknown service id.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Container;

/**
 * Signals a request for a service no provider registered, which is a wiring mistake in the plugin.
 *
 * @internal
 */
final class NotFoundException extends \RuntimeException {
}
