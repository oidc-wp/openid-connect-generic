<?php
/**
 * Logging settings.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Logging;

use OpenIdConnectGeneric\Settings\SettingsReaderInterface;

/**
 * Logging's settings, with their defaults, so callers never handle raw setting keys.
 *
 * @internal
 */
final class LoggingSettings {

	/**
	 * The number of entries kept when no limit is set.
	 */
	private const DEFAULT_LIMIT = 10000;

	/**
	 * Set up the settings.
	 *
	 * @param SettingsReaderInterface $settings The plugin's settings.
	 */
	public function __construct( private SettingsReaderInterface $settings ) {
	}

	/**
	 * Whether entries are written at all.
	 */
	public function isEnabled(): bool {
		return (bool) $this->settings->get( 'enable_logging' );
	}

	/**
	 * Whether routine events, which add many entries on a busy site, are written too.
	 */
	public function isVerbose(): bool {
		return (bool) $this->settings->get( 'verbose_logging' );
	}

	/**
	 * How many of the newest entries are kept; zero or less keeps none.
	 */
	public function limit(): int {
		$limit = $this->settings->get( 'log_limit' );

		return $limit === null ? self::DEFAULT_LIMIT : (int) $limit;
	}
}
