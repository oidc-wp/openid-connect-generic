<?php
/**
 * Privacy mode settings.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\PrivateSite;

use OpenIdConnectGeneric\Settings\SettingsReaderInterface;

/**
 * Privacy mode's settings, so callers never handle raw setting keys.
 *
 * @internal
 */
final class PrivateSiteSettings {

	/**
	 * Set up the settings.
	 *
	 * @param SettingsReaderInterface $settings The plugin's settings.
	 */
	public function __construct( private SettingsReaderInterface $settings ) {
	}

	/**
	 * Whether the site is private to logged out visitors.
	 */
	public function isEnabled(): bool {
		return (bool) $this->settings->get( 'enforce_privacy' );
	}
}
