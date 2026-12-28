<?php
/**
 * Where the plugin is installed.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric;

/**
 * Finds the plugin's files and their URLs from the main plugin file, so no class works out the plugin's location from its own folder depth.
 *
 * @internal
 */
final class PluginLocation {

	/**
	 * Set up the location.
	 *
	 * @param string $pluginFile Absolute path of the main plugin file.
	 */
	public function __construct( private string $pluginFile ) {
	}

	/**
	 * The main plugin file, for WordPress functions that identify a plugin by it.
	 */
	public function file(): string {
		return $this->pluginFile;
	}

	/**
	 * Absolute path of a file or folder in the plugin.
	 *
	 * @param string $relative Path from the plugin's folder, such as `templates`; empty for the folder itself.
	 */
	public function path( string $relative = '' ): string {
		$directory = dirname( $this->pluginFile );
		$relative = ltrim( $relative, '/' );

		return $relative === '' ? $directory : $directory . '/' . $relative;
	}

	/**
	 * URL of a file or folder in the plugin, built when asked for so `plugins_url` filters added after plugin load still apply.
	 *
	 * @param string $relative Path from the plugin's folder, such as `assets/css/login-button-icon.css`; empty for the folder itself.
	 */
	public function url( string $relative = '' ): string {
		return plugins_url( ltrim( $relative, '/' ), $this->pluginFile );
	}
}
