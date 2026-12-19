<?php
/**
 * Logs page.
 *
 * Context:
 * - PageNav       $context['nav']             The navigation shared with the settings page.
 * - LogsListTable $context['table']           The log entries, prepared.
 * - bool          $context['logging_enabled'] Whether new entries are being written.
 * - array         $context['summary']         The log's state, each item with string 'label' and 'value'.
 * - string        $context['settings_url']    The settings page's Logs tab.
 * - string        $context['page_slug']       The page's slug, kept when filtering.
 * - string        $context['action_url']      Where the clear form posts.
 * - bool          $context['cleared']         Whether the log was just cleared.
 *
 * @package OpenID_Connect_Generic
 */

defined( 'ABSPATH' ) || exit;

/**
 * The template's values, as listed above.
 *
 * @var array{nav: \OpenIdConnectGeneric\Admin\PageNav, table: \OpenIdConnectGeneric\Admin\LogsListTable, logging_enabled: bool, summary: list<array{label: string, value: string}>, settings_url: string, page_slug: string, action_url: string, cleared: bool} $context
 */
?>
<div class="wrap openid-connect-generic--logs">
	<h1><?php esc_html_e( 'OpenID Connect Client - Logs', 'daggerhart-openid-connect-generic' ); ?></h1>
	<?php $context['nav']->display( 'logs' ); ?>

	<?php if ( $context['cleared'] ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Logs cleared.', 'daggerhart-openid-connect-generic' ); ?></p></div>
	<?php endif; ?>

	<?php if ( ! $context['logging_enabled'] ) : ?>
		<div class="notice notice-warning inline">
			<p>
				<?php esc_html_e( 'Logging is turned off, so no new entries are added.', 'daggerhart-openid-connect-generic' ); ?>
				<a href="<?php echo esc_url( $context['settings_url'] ); ?>"><?php esc_html_e( 'Change logging settings', 'daggerhart-openid-connect-generic' ); ?></a>
			</p>
		</div>
	<?php endif; ?>

	<dl class="openid-connect-generic--logs-summary">
		<?php foreach ( $context['summary'] as $openid_connect_generic_item ) : ?>
			<div>
				<dt><?php echo esc_html( $openid_connect_generic_item['label'] ); ?></dt>
				<dd><?php echo esc_html( $openid_connect_generic_item['value'] ); ?></dd>
			</div>
		<?php endforeach; ?>
		<div class="openid-connect-generic--logs-summary-link">
			<a href="<?php echo esc_url( $context['settings_url'] ); ?>"><?php esc_html_e( 'Logging settings', 'daggerhart-openid-connect-generic' ); ?></a>
		</div>
	</dl>

	<form method="get">
		<input type="hidden" name="page" value="<?php echo esc_attr( $context['page_slug'] ); ?>">
		<?php $context['table']->search_box( __( 'Search logs', 'daggerhart-openid-connect-generic' ), 'openid-connect-generic-logs' ); ?>
		<?php $context['table']->display(); ?>
	</form>

	<form method="post" action="<?php echo esc_url( $context['action_url'] ); ?>" class="openid-connect-generic--logs-clear" data-openid-connect-generic-confirm="<?php esc_attr_e( 'Delete every log entry? This can\'t be undone.', 'daggerhart-openid-connect-generic' ); ?>">
		<?php wp_nonce_field( \OpenIdConnectGeneric\Admin\LogsPage::CLEAR_ACTION ); ?>
		<input type="hidden" name="openid_connect_generic_action" value="clear-logs">
		<?php submit_button( __( 'Clear All Logs', 'daggerhart-openid-connect-generic' ), 'delete', 'clear_logs', false ); ?>
	</form>
</div>
