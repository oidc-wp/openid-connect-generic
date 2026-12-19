<?php
/**
 * Settings reader contract.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Settings;

/**
 * Lets src/ code read the plugin's settings without knowing where they are stored, so the store can change in 4.0 without touching its callers.
 *
 * @internal
 */
interface SettingsReaderInterface {

	/**
	 * The current value of a setting.
	 *
	 * @param string $key The setting's key.
	 *
	 * @return mixed Null for a setting that has no value.
	 */
	public function get( string $key ): mixed;

	/**
	 * Whether the setting exists, so null values can be told apart from unknown keys.
	 *
	 * @param string $key The setting's key.
	 */
	public function has( string $key ): bool;
}
