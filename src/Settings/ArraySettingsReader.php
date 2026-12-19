<?php
/**
 * Settings reader over fixed values.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Settings;

/**
 * Reads settings from values given up front, for includes/ shims whose constructors take setting values rather than a settings object.
 *
 * @internal
 * @transitional Used by includes/ shims that take setting values; removed with them in 4.0.
 */
final class ArraySettingsReader implements SettingsReaderInterface {

	/**
	 * Set up the reader.
	 *
	 * @param array<string, mixed> $values The settings, by key.
	 */
	public function __construct( private array $values ) {
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $key The setting's key.
	 */
	public function get( string $key ): mixed {
		return $this->values[ $key ] ?? null;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $key The setting's key.
	 */
	public function has( string $key ): bool {
		return array_key_exists( $key, $this->values );
	}
}
