<?php
/**
 * Logs page.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Admin;

use OpenIdConnectGeneric\Logging\LoggingSettings;
use OpenIdConnectGeneric\Logging\LogQuery;
use OpenIdConnectGeneric\Logging\LogRepository;
use OpenIdConnectGeneric\PluginLocation;
use OpenIdConnectGeneric\View\Renderer;

/**
 * Gives administrators the log on its own page, reached from the settings page rather than its own menu item.
 *
 * @internal
 */
final class LogsPage {

	/**
	 * The page's slug.
	 */
	public const SLUG = 'openid-connect-generic-logs';

	/**
	 * The user option holding how many entries a page shows.
	 */
	public const PER_PAGE_OPTION = 'openid_connect_generic_logs_per_page';

	/**
	 * The nonce action for clearing the log.
	 */
	public const CLEAR_ACTION = 'openid-connect-generic-clear-logs';

	/**
	 * The query argument that shows the notice after clearing the log.
	 */
	public const CLEARED_ARG = 'openid_connect_generic_logs_cleared';

	/**
	 * Who may see and clear the log.
	 */
	private const CAPABILITY = 'manage_options';

	/**
	 * How many entries a page shows until the user picks another number.
	 */
	private const DEFAULT_PER_PAGE = 50;

	/**
	 * Set up the page.
	 *
	 * @param LogRepository   $repository Where the entries are stored.
	 * @param LoggingSettings $settings   Whether logging is on.
	 * @param Renderer        $renderer   Renders the page's template.
	 * @param PageNav         $nav        The navigation shared with the settings page.
	 * @param PluginLocation  $location   Where the page's stylesheet is.
	 * @param string          $version    The plugin version, so browsers fetch the stylesheet again after an update.
	 */
	public function __construct(
		private LogRepository $repository,
		private LoggingSettings $settings,
		private Renderer $renderer,
		private PageNav $nav,
		private PluginLocation $location,
		private string $version,
	) {
	}

	/**
	 * The page's address.
	 *
	 * @param array<string, string> $args Extra query arguments.
	 */
	public static function url( array $args = [] ): string {
		return add_query_arg( array_merge( [ 'page' => self::SLUG ], $args ), admin_url( 'options-general.php' ) );
	}

	/**
	 * Register the page under Settings without a menu item of its own; the settings page links to it.
	 */
	public function adminMenu(): void {
		$hook = add_submenu_page(
			'options-general.php',
			__( 'OpenID Connect Client - Logs', 'daggerhart-openid-connect-generic' ),
			__( 'OpenID Connect Client - Logs', 'daggerhart-openid-connect-generic' ),
			self::CAPABILITY,
			self::SLUG,
			[ $this, 'display' ]
		);
		remove_submenu_page( 'options-general.php', self::SLUG );

		if ( $hook ) {
			add_action( 'load-' . $hook, [ $this, 'load' ] );
		}
	}

	/**
	 * Keep Settings open in the menu on this page, which has no menu item of its own.
	 *
	 * @param string|null $parentFile The menu item WordPress picked.
	 */
	public function parentFile( ?string $parentFile ): ?string {
		return $this->isCurrentPage() ? 'options-general.php' : $parentFile;
	}

	/**
	 * Highlight the settings page's menu item on this page.
	 *
	 * @param string|null $submenuFile The submenu item WordPress picked.
	 */
	public function submenuFile( ?string $submenuFile ): ?string {
		return $this->isCurrentPage() ? 'openid-connect-generic-settings' : $submenuFile;
	}

	/**
	 * Prepare the page before any output: clear the log when asked, then set up the screen.
	 */
	public function load(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- handleClear() checks the nonce of a clear request.
		$redirect = $this->handleClear( wp_unslash( $_POST ) );
		if ( $redirect !== null ) {
			wp_safe_redirect( $redirect );
			exit;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only tidies the address.
		$tidy = $this->tidyAddress( wp_unslash( $_GET ), isset( $_SERVER['REQUEST_URI'] ) ? sanitize_url( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '' );
		if ( $tidy !== null ) {
			wp_safe_redirect( $tidy );
			exit;
		}

		// A page without a menu item has no title for the browser tab until one is set.
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Core reads the page title from this global.
		$GLOBALS['title'] = __( 'OpenID Connect Client - Logs', 'daggerhart-openid-connect-generic' );

		add_screen_option(
			'per_page',
			[
				'label'   => __( 'Log entries per page', 'daggerhart-openid-connect-generic' ),
				'default' => self::DEFAULT_PER_PAGE,
				'option'  => self::PER_PAGE_OPTION,
			]
		);

		$this->nav->enqueueStyle();
		$handle = 'daggerhart-openid-connect-generic-admin-logs';
		wp_register_style( $handle, $this->location->url( 'assets/css/admin-logs.css' ), [], $this->version );
		wp_enqueue_style( $handle );
		wp_register_script( $handle, $this->location->url( 'assets/js/admin-logs.js' ), [], $this->version, [ 'in_footer' => true ] );
		wp_enqueue_script( $handle );
	}

	/**
	 * Clear the log for a clear request from someone allowed to, checking its nonce.
	 *
	 * @param array<string, mixed> $request The posted values, unslashed.
	 *
	 * @return string|null Where to send the browser after clearing, or null when the request isn't a clear request.
	 */
	public function handleClear( array $request ): ?string {
		if ( ( $request['openid_connect_generic_action'] ?? '' ) !== 'clear-logs' ) {
			return null;
		}

		if ( ! current_user_can( self::CAPABILITY ) ) {
			return null;
		}

		$nonce = $request['_wpnonce'] ?? '';
		if ( ! is_string( $nonce ) || ! wp_verify_nonce( $nonce, self::CLEAR_ACTION ) ) {
			// Ends the request with WordPress's "link has expired" page.
			wp_nonce_ays( self::CLEAR_ACTION );
		}

		$this->repository->clear();

		return self::url( [ self::CLEARED_ARG => '1' ] );
	}

	/**
	 * The table's nonce fields come along with every filter and search; the address without them, as core's list screens do.
	 *
	 * @param array<string, mixed> $request    The query arguments, unslashed.
	 * @param string               $requestUri The requested address.
	 *
	 * @return string|null The address to go to instead, or null when it's already tidy.
	 */
	public function tidyAddress( array $request, string $requestUri ): ?string {
		if ( empty( $request['_wp_http_referer'] ) ) {
			return null;
		}

		return remove_query_arg( [ '_wp_http_referer', '_wpnonce' ], $requestUri );
	}

	/**
	 * Save the per page screen option, which WordPress saves only for options a filter accepts.
	 *
	 * @param mixed  $status The value to save, or false not to save.
	 * @param string $option The option's name.
	 * @param mixed  $value  The submitted value.
	 *
	 * @return mixed
	 */
	public function saveScreenOption( mixed $status, string $option, mixed $value ): mixed {
		if ( $option !== self::PER_PAGE_OPTION ) {
			return $status;
		}

		return min( 999, max( 1, absint( $value ) ) );
	}

	/**
	 * Drop the cleared notice's argument from the address bar and the table's links, as core does for its own notices.
	 *
	 * @param string[] $args Query arguments WordPress removes.
	 *
	 * @return string[]
	 */
	public function removableQueryArgs( array $args ): array {
		$args[] = self::CLEARED_ARG;

		return $args;
	}

	/**
	 * Print the page.
	 */
	public function display(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$table = new LogsListTable( $this->repository, $this->renderer, $this->perPage(), 'settings_page_' . self::SLUG );
		$table->prepare_items();

		$this->renderer->display(
			'Admin/logs-page',
			[
				'nav'             => $this->nav,
				'table'           => $table,
				'logging_enabled' => $this->settings->isEnabled(),
				'summary'         => $this->summary(),
				'settings_url'    => PageNav::settingsUrl() . '#logs',
				'page_slug'       => self::SLUG,
				'action_url'      => self::url(),
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses a notice to show.
				'cleared'         => isset( $_GET[ self::CLEARED_ARG ] ),
			]
		);
	}

	/**
	 * What the log holds and what it keeps, so administrators can see at a glance whether entries are still being added and how full it is.
	 *
	 * @return list<array{label: string, value: string}>
	 */
	public function summary(): array {
		$limit = max( 0, $this->settings->limit() );
		$total = $this->repository->count( new LogQuery() );
		$oldest = $this->repository->find( new LogQuery( perPage: 1, newestFirst: false ) );
		$newest = $this->repository->find( new LogQuery( perPage: 1 ) );

		$stored = $limit > 0
			/* translators: 1: number of stored log entries, 2: the log limit, 3: percentage of the limit in use. */
			? sprintf( __( '%1$s of %2$s (%3$s%%)', 'daggerhart-openid-connect-generic' ), number_format_i18n( $total ), number_format_i18n( $limit ), number_format_i18n( min( 100, $total / $limit * 100 ) ) )
			: number_format_i18n( $total );

		return [
			[
				'label' => __( 'Logging', 'daggerhart-openid-connect-generic' ),
				'value' => $this->settings->isEnabled() ? __( 'On', 'daggerhart-openid-connect-generic' ) : __( 'Off', 'daggerhart-openid-connect-generic' ),
			],
			[
				'label' => __( 'Verbose Logging', 'daggerhart-openid-connect-generic' ),
				'value' => $this->settings->isVerbose() ? __( 'On', 'daggerhart-openid-connect-generic' ) : __( 'Off', 'daggerhart-openid-connect-generic' ),
			],
			[
				'label' => __( 'Log Limit', 'daggerhart-openid-connect-generic' ),
				'value' => number_format_i18n( $limit ),
			],
			[
				'label' => __( 'Entries Stored', 'daggerhart-openid-connect-generic' ),
				'value' => $stored,
			],
			[
				'label' => __( 'Oldest Entry', 'daggerhart-openid-connect-generic' ),
				'value' => $oldest ? $this->formatTime( $oldest[0]->time ) : '—',
			],
			[
				'label' => __( 'Newest Entry', 'daggerhart-openid-connect-generic' ),
				'value' => $newest ? $this->formatTime( $newest[0]->time ) : '—',
			],
		];
	}

	/**
	 * A summary time, in the same short format as the table.
	 *
	 * @param int $time A Unix timestamp.
	 */
	private function formatTime( int $time ): string {
		/* translators: Short date and time format for log entries, see https://www.php.net/manual/datetime.format.php */
		$formatted = wp_date( __( 'Y-m-d H:i', 'daggerhart-openid-connect-generic' ), $time );

		return is_string( $formatted ) ? $formatted : '';
	}

	/**
	 * How many entries a page shows, as the current user chose in Screen Options.
	 */
	private function perPage(): int {
		$perPage = (int) get_user_option( self::PER_PAGE_OPTION );

		return $perPage > 0 ? $perPage : self::DEFAULT_PER_PAGE;
	}

	/**
	 * Whether the current admin request is for this page.
	 */
	private function isCurrentPage(): bool {
		return ( $GLOBALS['plugin_page'] ?? null ) === self::SLUG;
	}
}
