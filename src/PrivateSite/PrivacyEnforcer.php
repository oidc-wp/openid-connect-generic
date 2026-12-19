<?php
/**
 * Privacy mode enforcement.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\PrivateSite;

/**
 * Keeps a private site's pages and feeds from logged out visitors.
 *
 * @internal
 */
final class PrivacyEnforcer {

	/**
	 * Set up the enforcer.
	 *
	 * @param PrivateSiteSettings $settings Privacy mode's settings.
	 */
	public function __construct( private PrivateSiteSettings $settings ) {
	}

	/**
	 * Send a logged out visitor of a private site to the login page.
	 *
	 * Exits when it redirects.
	 */
	public function redirectIfPrivate(): void {
		if ( ! $this->isPrivateForVisitor() || $this->isAuthorizeAjaxRequest() ) {
			return;
		}

		auth_redirect();
	}

	/**
	 * Hide a private site's feed content from logged out visitors.
	 *
	 * @param mixed $content The feed content, passed on unchanged when the visitor may see it.
	 */
	public function feedContent( mixed $content ): mixed {
		if ( ! $this->isPrivateForVisitor() ) {
			return $content;
		}

		return __( 'Private site', 'daggerhart-openid-connect-generic' );
	}

	/**
	 * Whether the site is private and the visitor is logged out.
	 */
	private function isPrivateForVisitor(): bool {
		return $this->settings->isEnabled() && ! is_user_logged_in();
	}

	/**
	 * Whether this is the login callback's ajax request, which must stay reachable to complete a login.
	 */
	private function isAuthorizeAjaxRequest(): bool {
		// Compared raw, as released.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$action = $_GET['action'] ?? null;

		return defined( 'DOING_AJAX' )
			&& (bool) constant( 'DOING_AJAX' )
			&& $action === 'openid-connect-authorize';
	}
}
