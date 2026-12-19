<?php
/**
 * Settings reader over the 3.x settings object.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Settings;

/**
 * Reads the 3.x settings object live, because it can change during a request: the settings filter may replace it and the login preview changes it in place.
 *
 * The only src/ class that knows the 3.x settings object.
 *
 * @internal
 * @transitional Replaced when the settings store moves to src/ (4.0).
 */
final class LegacySettingsReader implements SettingsReaderInterface {

	/**
	 * Set up the reader.
	 *
	 * @param \Closure $settings Returns the current settings object; called on every read.
	 *
	 * @phpstan-param \Closure(): \OpenID_Connect_Generic_Option_Settings $settings
	 */
	public function __construct( private \Closure $settings ) {
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $key The setting's key.
	 */
	public function get( string $key ): mixed {
		return ( $this->settings )()->$key;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $key The setting's key.
	 */
	public function has( string $key ): bool {
		return array_key_exists( $key, ( $this->settings )()->get_values() );
	}
}
