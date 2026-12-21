<?php
/**
 * Navigation between the plugin's admin pages, with a link to the documentation site.
 *
 * Context:
 * - array  $context['items']    Each page's link: string 'label', string 'url', bool 'current'.
 * - string $context['docs_url'] The documentation site's home.
 *
 * @package OpenID_Connect_Generic
 */

defined( 'ABSPATH' ) || exit;

/**
 * The template's values, as listed above.
 *
 * @var array{items: list<array{label: string, url: string, current: bool}>, docs_url: string} $context
 */
?>
<nav class="openid-connect-generic--admin-nav" aria-label="<?php esc_attr_e( 'OpenID Connect Client pages', 'daggerhart-openid-connect-generic' ); ?>">
	<div class="openid-connect-generic--admin-nav-pages">
		<?php foreach ( $context['items'] as $openid_connect_generic_item ) : ?>
			<a href="<?php echo esc_url( $openid_connect_generic_item['url'] ); ?>"<?php if ( $openid_connect_generic_item['current'] ) : ?> class="current" aria-current="page"<?php endif; ?>><?php echo esc_html( $openid_connect_generic_item['label'] ); ?></a>
		<?php endforeach; ?>
	</div>
	<a class="openid-connect-generic--admin-nav-docs" href="<?php echo esc_url( $context['docs_url'] ); ?>" target="_blank" rel="noopener noreferrer">
		<span class="openid-connect-generic--admin-nav-docs-text"><?php esc_html_e( 'Documentation', 'daggerhart-openid-connect-generic' ); ?></span>
		<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'daggerhart-openid-connect-generic' ); ?></span>
		<span class="dashicons dashicons-external" aria-hidden="true"></span>
	</a>
</nav>
