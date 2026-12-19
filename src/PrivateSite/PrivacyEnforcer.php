<?php
/**
 * Privacy mode enforcement.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\PrivateSite;

/**
 * Keeps a private site's pages, feeds, REST API, comments, pingbacks and trackbacks from logged out visitors.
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
	 * Send a logged out visitor of a private site to the login page, unless a site has kept the request public.
	 *
	 * Exits when it redirects.
	 */
	public function redirectIfPrivate(): void {
		if ( ! $this->isPrivateForVisitor() ) {
			return;
		}

		/**
		 * Keep a request public while privacy mode is on, such as a page anyone may see.
		 *
		 * Runs on template_redirect, so conditional tags such as is_page() describe the request. Only true makes the request public, so a callback that returns anything else keeps the site private. It skips only the redirect to the login page: comments and pings stay closed, trackback requests still go to log in, feeds the callback allows keep their "Private site" text, and the REST API has its own filter.
		 *
		 * @param bool $public Whether logged out visitors may see the request. Default false.
		 */
		if ( apply_filters( 'openid-connect-generic-private-site-allowed-public', false ) === true ) {
			return;
		}

		auth_redirect();
	}

	/**
	 * Send a logged out visitor's trackback request on a private site to the login page, since wp-trackback.php otherwise redirects to the post's permalink.
	 *
	 * Exits when it redirects.
	 */
	public function redirectTrackbackIfPrivate(): void {
		if ( ! is_trackback() || ! $this->isPrivateForVisitor() ) {
			return;
		}

		auth_redirect();
	}

	/**
	 * Close a private site's comments to logged out visitors, so they can't post one.
	 *
	 * @param mixed $open Whether comments are open.
	 */
	public function commentsOpen( mixed $open ): mixed {
		return $this->isPrivateForVisitor() ? false : $open;
	}

	/**
	 * Close a private site's pingbacks and trackbacks to logged out visitors, which is everyone who sends one.
	 *
	 * @param mixed $open Whether pings are open.
	 */
	public function pingsOpen( mixed $open ): mixed {
		return $this->isPrivateForVisitor() ? false : $open;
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
	 * Every request dispatched while WordPress serves the REST API is checked, including embedded, batched and nested ones, so a request kept public doesn't open the routes it calls. PHP code that calls rest_do_request() outside the REST API, such as a cron job, isn't checked. Preflight OPTIONS requests describe routes, not content, and browsers send them without credentials, so they are answered as usual.
	 *
	 * @param mixed $result  A response from an earlier callback, which is kept, or an empty value.
	 * @param mixed $server  The REST server.
	 * @param mixed $request The request to dispatch; anything else is passed over.
	 */
	public function restPreDispatch( mixed $result, mixed $server = null, mixed $request = null ): mixed {
		if ( ! empty( $result ) || ! $request instanceof \WP_REST_Request || ! wp_is_serving_rest_request() || $request->get_method() === 'OPTIONS' || ! $this->isPrivateForVisitor() ) {
			return $result;
		}

		/**
		 * Keep a REST API request public while privacy mode is on.
		 *
		 * Only true makes the request public, so a callback that returns anything else keeps the site private.
		 *
		 * @param bool             $public  Whether logged out visitors may make the request. Default false.
		 * @param \WP_REST_Request $request The request, with its route, method and parameters.
		 */
		if ( apply_filters( 'openid-connect-generic-private-site-rest-allowed-public', false, $request ) === true ) {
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
}
