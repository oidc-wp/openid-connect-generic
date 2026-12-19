<?php
/**
 * Navigation between the plugin's admin pages.
 *
 * Context:
 * - array $context['items'] Each page's link: string 'label', string 'url', bool 'current'.
 *
 * @package OpenID_Connect_Generic
 */

defined( 'ABSPATH' ) || exit;

/**
 * The template's values, as listed above.
 *
 * @var array{items: list<array{label: string, url: string, current: bool}>} $context
 */
?>
<nav class="openid-connect-generic--admin-nav" aria-label="<?php esc_attr_e( 'OpenID Connect Client pages', 'daggerhart-openid-connect-generic' ); ?>">
	<?php foreach ( $context['items'] as $openid_connect_generic_item ) : ?>
		<a href="<?php echo esc_url( $openid_connect_generic_item['url'] ); ?>"<?php if ( $openid_connect_generic_item['current'] ) : ?> class="current" aria-current="page"<?php endif; ?>><?php echo esc_html( $openid_connect_generic_item['label'] ); ?></a>
	<?php endforeach; ?>
</nav>
