<?php
/**
 * Login button.
 *
 * Context:
 * - string $context['url']       The authentication URL.
 * - string $context['text']      The button text.
 * - bool   $context['show_icon'] Whether to show the icon set on the settings page.
 *
 * @package OpenID_Connect_Generic
 */

defined( 'ABSPATH' ) || exit;

/**
 * The template's values, as listed above.
 *
 * @var array{url: string, text: string, show_icon: bool} $context
 */
?>
<div class="openid-connect-generic--login-button openid-connect-login-button" style="margin: 1em 0; text-align: center;">
	<a class="button button-large" rel="nofollow" href="<?php echo esc_url( $context['url'] ); ?>"><?php if ( $context['show_icon'] ) : ?><span class="openid-connect-generic--login-button-icon openid-connect-login-button-icon" aria-hidden="true"></span><?php endif; ?><?php echo esc_html( $context['text'] ); ?></a>
</div><?php
