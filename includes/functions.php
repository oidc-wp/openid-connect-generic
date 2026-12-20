<?php
/**
 * Global OIDCG functions.
 *
 * @package   OpenID_Connect_Generic
 * @author    Jonathan Daggerhart <jonathan@daggerhart.com>
 * @copyright 2015-2020 daggerhart
 * @license   http://www.gnu.org/licenses/gpl-2.0.txt GPL-2.0+
 */

defined( 'ABSPATH' ) || exit;

/**
 * Return a single use authentication URL, for sending the visitor to the IDP right away.
 *
 * Use it for programmatic redirects, such as wp_redirect( oidcg_get_authentication_url() ).
 * Don't print it on a page: each call creates a login state that expires, so a cached or
 * long-open page would carry a dead link.
 *
 * @return string
 */
function oidcg_get_authentication_url() {
	$plugin = \OpenID_Connect_Generic::instance();
	if ( ! $plugin ) {
		return '';
	}
	return $plugin->client_wrapper->get_authentication_url();
}

/**
 * Refresh a user claim and update the user metadata.
 *
 * @param WP_User $user             The user object.
 * @param array   $token_response   The token response.
 *
 * @return WP_Error|array
 */
function oidcg_refresh_user_claim( $user, $token_response ) {
	$plugin = \OpenID_Connect_Generic::instance();
	if ( ! $plugin ) {
		return new WP_Error( 'missing-dependencies', __( 'OpenID Connect Generic is not running because its dependencies are missing.', 'daggerhart-openid-connect-generic' ) );
	}
	return $plugin->client_wrapper->refresh_user_claim( $user, $token_response );
}
