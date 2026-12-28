<?php
/**
 * Admin page navigation.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Admin;

use OpenIdConnectGeneric\PluginLocation;
use OpenIdConnectGeneric\View\Renderer;

/**
 * Links the plugin's admin pages to each other, since only the settings page has a menu item.
 *
 * @internal
 */
final class PageNav {

	/**
	 * The settings page's slug.
	 *
	 * @transitional The settings page is in includes/ until it moves to Admin/.
	 */
	public const SETTINGS_SLUG = 'openid-connect-generic-settings';

	/**
	 * The documentation site's home, so admins have one obvious way to the full docs.
	 */
	public const DOCS_URL = 'https://oidc-wp.github.io/';

	/**
	 * Set up the navigation.
	 *
	 * @param Renderer       $renderer Renders the navigation's template.
	 * @param PluginLocation $location Where the navigation's stylesheet is.
	 * @param string         $version  The plugin version, so browsers fetch the stylesheet again after an update.
	 */
	public function __construct( private Renderer $renderer, private PluginLocation $location, private string $version ) {
	}

	/**
	 * Load the navigation's stylesheet on a page that shows it.
	 */
	public function enqueueStyle(): void {
		$handle = 'daggerhart-openid-connect-generic-admin-nav';
		wp_register_style( $handle, $this->location->url( 'assets/css/admin-nav.css' ), [], $this->version );
		wp_enqueue_style( $handle );
	}

	/**
	 * The settings page's address.
	 */
	public static function settingsUrl(): string {
		return add_query_arg( 'page', self::SETTINGS_SLUG, admin_url( 'options-general.php' ) );
	}

	/**
	 * Print the navigation, marking the page being shown.
	 *
	 * @param string $current The page being shown: settings or logs.
	 */
	public function display( string $current ): void {
		$this->renderer->display(
			'Admin/page-nav',
			[
				'items' => [
					[
						'label'   => __( 'Settings', 'daggerhart-openid-connect-generic' ),
						'url'     => self::settingsUrl(),
						'current' => $current === 'settings',
					],
					[
						'label'   => __( 'Logs', 'daggerhart-openid-connect-generic' ),
						'url'     => LogsPage::url(),
						'current' => $current === 'logs',
					],
				],
				'docs_url' => self::DOCS_URL,
			]
		);
	}
}
