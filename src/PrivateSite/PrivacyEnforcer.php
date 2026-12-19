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
	 * Refuse a private site's REST API to logged out visitors, unless a site has kept the request public.
	 *
	 * Only requests made while WordPress serves the REST API are checked, so PHP code that calls rest_do_request() at other times, such as a cron job, still works. Preflight OPTIONS requests describe routes, not content, and browsers send them without credentials, so they are answered as usual.
	 *
	 * @param mixed            $result  A response from an earlier callback, which is kept, or an empty value.
	 * @param \WP_REST_Server  $server  The REST server.
	 * @param \WP_REST_Request $request The request to dispatch.
	 */
	public function restPreDispatch( mixed $result, \WP_REST_Server $server, \WP_REST_Request $request ): mixed {
		if ( ! empty( $result ) || ! wp_is_serving_rest_request() || $request->get_method() === 'OPTIONS' || ! $this->isPrivateForVisitor() ) {
			return $result;
		}

		/**
		 * Keep a REST API request public while privacy mode is on.
		 *
		 * @param bool             $public  Whether logged out visitors may make the request. Default false.
		 * @param \WP_REST_Request $request The request, with its route, method and parameters.
		 */
		if ( (bool) apply_filters( 'openid-connect-generic-private-site-rest-is-public', false, $request ) ) {
			return $result;
		}

		// A response, not a WP_Error: in batch requests the result goes to rest_post_dispatch callbacks that accept only responses.
		return rest_convert_error_to_response(
			new \WP_Error(
				'rest_not_logged_in',
				__( 'You must be logged in to use the REST API on this site.', 'daggerhart-openid-connect-generic' ),
				[ 'status' => 401 ]
			)
		);
	}

	/**
	 * Remove the XML-RPC pingback methods from a private site, since they answer logged out visitors without credentials.
	 *
	 * Methods that take credentials stay, because they already require a login.
	 *
	 * @param mixed $methods The XML-RPC methods, by name.
	 */
	public function xmlrpcMethods( mixed $methods ): mixed {
		if ( ! is_array( $methods ) || ! $this->settings->isEnabled() ) {
			return $methods;
		}

		unset( $methods['pingback.ping'], $methods['pingback.extensions.getPingbacks'] );

		return $methods;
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
