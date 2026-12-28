# OpenID Connect Generic Client #

[![OpenSSF Best Practices](https://www.bestpractices.dev/projects/18704/badge)](https://www.bestpractices.dev/projects/18704)

**Contributors:** [daggerhart](https://profiles.wordpress.org/daggerhart/), [michaelhull](https://profiles.wordpress.org/michaelhull/)  
**Tags:** openid connect, oidc, sso, oauth2, authentication  
**Requires at least:** 6.7  
**Tested up to:** 7.2  
**Stable tag:** 3.13.0  
**Requires PHP:** 8.2  
**License:** GPLv2 or later  
**License URI:** http://www.gnu.org/licenses/gpl-2.0.html  

Let users log in to WordPress with your OpenID Connect identity provider, automatically (SSO) or with a login button.

## Description ##

Connect WordPress to an OpenID Connect identity provider, such as Keycloak, Microsoft Entra ID, Amazon Cognito or your own server. Users log in with the account they already have there, using the Authorization Code Flow.

* Send users straight to your identity provider, or add a button to the login form, WooCommerce or any page.
* Import your provider's endpoints from its discovery document.
* Create new users at their first login, or link existing accounts.
* Limit or turn off password logins.
* Verify token signatures, use PKCE, and support back-channel logout.
* Set almost everything with constants, and change how it works with hooks.

**Documentation:** [oidc-wp.github.io](https://oidc-wp.github.io/)

**Bug reports and feature requests:** [GitHub issues](https://github.com/oidc-wp/openid-connect-generic/issues)

## Installation ##

1. In WordPress, go to Plugins > Add New, search for "OpenID Connect Generic", then install and activate it.
1. Go to Settings > OpenID Connect Client and configure it for your identity provider.

To install manually, download the zip from https://wordpress.org/plugins/daggerhart-openid-connect-generic/ and upload it under Plugins > Add New > Upload Plugin. Don't use GitHub's "Download ZIP": it doesn't include the plugin's dependencies.

### Installing with Composer ###

* WPackagist: `composer require wpackagist-plugin/daggerhart-openid-connect-generic` installs the WordPress.org package.
* Packagist: `composer require daggerhart/openid-connect-generic` installs the dependencies in your project's `vendor/` folder, so your site must load the project's `vendor/autoload.php` (Bedrock does). Supported from 3.12.0.

### Installing from source ###

Clone the repository and run `composer install --no-dev` in the plugin folder before activating it.

## Frequently Asked Questions ##

### Which identity providers work? ###

Any provider that supports OpenID Connect with the Authorization Code Flow. There are [setup guides for common ones](https://oidc-wp.github.io/identity-providers/).

### What is the Redirect URI? ###

The address your identity provider sends users back to after they log in. Copy it from Settings > OpenID Connect Client and add it to your provider's list of allowed redirect URIs. By default it looks like `https://example.com/wp-admin/admin-ajax.php?action=openid-connect-authorize`.

### My provider doesn't allow a query string in the Redirect URI. What can I do? ###

Turn on Alternate Redirect URI in the plugin's settings. The address becomes `https://example.com/openid-connect-authorize`.

This needs permalinks: under Settings > Permalinks, choose any structure except Plain. After turning the setting on, open that page and click Save Changes, or the new address returns a "not found" error. See [Alternate Redirect URI](https://oidc-wp.github.io/configure/settings/#alternate-redirect-uri).

### Login isn't working. Where do I start? ###

Turn on Enable Logging in the plugin's settings, try again, and look at the Logs page. Then see [Troubleshooting](https://oidc-wp.github.io/troubleshooting/).

### Can I map roles or change user data at login? ###

Yes, with the plugin's hooks. See the [code examples](https://oidc-wp.github.io/extend/code-examples/).

## Screenshots ##

1. The login button on the WordPress login page.
2. A login link on a page, added with a shortcode (unstyled).
3. Connection settings, with the client secret hidden.
4. Choose how users are matched, created and linked.
5. The addresses to register with your identity provider.
6. The Logs page, with filters and search.

## Upgrade Notice ##

### 3.13.0 ###

The login button shortcode is now hidden from logged-in users, Enforce Privacy covers the REST API, and Disable SSL Verify needs WP_ENVIRONMENT_TYPE set to local. Upgrade notes are in the GitHub release. Code changes and deprecations: https://github.com/oidc-wp/openid-connect-generic/discussions/765

### 3.12.1 ###

Bug-fix release, no new features: fixes seven bugs, some reported years ago, and keeps logins working when the JWKS endpoint fails or lists keys the plugin can't use. Tokens signed with RSA keys under 2048 bits are now rejected. On a non-standard IdP port, include the port in your Issuer.

### 3.12.0 ###

Requires PHP 8.2 and WordPress 6.7. Refresh tokens are used again: if your identity provider rejects them, users are logged out, so turn off Enable Refresh Token. With Alternate Redirect URI and WordPress in a subdirectory, the redirect URI changes; see the admin notice.

### 3.11.7 ###

SECURITY UPDATE: Hardens account linking.

### 3.11.6 ###

SECURITY UPDATE: Hardens account linking, and fixes logins failing with "Cannot handle token with iat prior to" when the identity provider's clock is slightly ahead.

### 3.11.5 ###

Fixes logins failing with "Invalid state" on Pantheon and some other managed hosts after updating to 3.11.4.

### 3.11.4 ###

SECURITY UPDATE: Hardens login and account linking. Requires PHP 8.0. If you use Link Existing Users, review the new Link Users Without Verified Email setting after updating.

### 3.11.3 ###

SECURITY UPDATE: 3.11.x branch - Fixes authentication vulnerabilities including JWT signature bypass and SSRF protection. Update immediately and configure JWKS endpoint in settings.

## Changelog ##

### 3.13.0 ###

* Feature: New Password Login setting requires OpenID Connect for users linked to the identity provider, or for every role not ticked under Roles Allowed to Use a Password. Application Passwords keep working (#263).
* Feature: Back-channel logout. With the new Back-Channel Logout setting, the identity provider can end a user's WordPress sessions. New action `openid-connect-generic-backchannel-logout` (#205).
* Feature: New WooCommerce Login setting shows the login button on the My Account page and at checkout, or sends logged-out visitors on My Account straight to the identity provider (#93).
* Feature: The settings page is organized into tabs, and its Help panel lists every `OIDC_*` constant and which are set (#717, #721).
* Feature: Almost every setting can now be set with a constant (#517). Disable SSL Verify and Allow Internal IDP can't, because they turn off security checks. `OIDC_HIDE_DISCOVERY_IMPORT` or the `openid-connect-generic-show-discovery-import` filter hides the discovery document import.
* Feature: Logs have their own page, with filters, search and a summary, and are kept in their own database table. New Verbose Logging setting, off by default, for routine events. The default Log Limit is now 10,000 entries (#754).
* Feature: With Enforce Privacy on, visitors who aren't logged in are refused by the REST API, and comments, pingbacks and trackbacks are closed to them (#504). New filters `openid-connect-generic-private-site-allowed-public` and `openid-connect-generic-private-site-rest-allowed-public` keep chosen requests public (#494).
* Feature: The `[openid_connect_generic_login_button]` shortcode shows its button only to logged-out visitors. Add `show_to="everyone"` to show it to everyone (#159).
* Feature: New `openid-connect-generic-auto-login-skip-actions` filter keeps chosen `wp-login.php` screens, such as password reset, out of Auto Login (#447).
* Improvement: The saved Client Secret is no longer in the settings page. The page shows whether one is set, and its last four characters if it's long enough (#574).
* Improvement: When the identity provider has ended a user's session, the login page says the session has expired instead of showing an error (#320).
* Improvement: The bundled php-jwt library is under the plugin's own namespace, so another plugin's copy can't replace it (#749).
* Improvement: Require `WP_ENVIRONMENT_TYPE` to be `local` before Disable SSL Verify takes effect, or before settings are imported from an `http://` discovery URL.
* Improvement: Login shortcodes ignore the `client_id` and `redirect_uri` attributes, which the token request can't use, and `endpoint_login` must be on the configured identity provider.
* Improvement: A JWKS key without an `alg` is only used with an algorithm of its own key type, and secp256k1 (`ES256K`) keys are supported.
* Improvement: The JWKS URI setting, its log message and the admin notice explain what an empty JWKS URI means. The notice no longer says that logins without one will stop working (#739).
* Improvement: The Identity Key setting is now called Username Key, which is what it sets (#714).
* Improvement: Plugins can extend more of the plugin's classes. Protected members aren't a stable API and can change in any release.
* Improvement: The settings and Logs pages link to the new documentation site, https://oidc-wp.github.io/ (#773).
* Fix: Login errors are shown when another plugin adds a query string to the login URL. With Auto Login, users were sent straight back to the identity provider.
* Fix: An identity provider error response in an unexpected format is shown as a login error instead of crashing the request.
* Fix: A new Client Secret is saved as entered, apart from spaces and line breaks at the ends. Characters such as `%` and `<` could be changed before.
* Fix: On servers without PHP's `mbstring` extension, logins crashed when the identity provider's keys couldn't be fetched.
* Fix: Importing a discovery document no longer changes settings that constants set.
* Removed: The "Redirect to the login screen when session is expired" setting and its `OIDC_REDIRECT_ON_LOGOUT` constant, which have had no effect since 3.10.1.
* Deprecated: The `openid-connect-login-button` and `openid-connect-login-button-icon` CSS classes, and the `OpenID_Connect_Generic_Option_Logger` class's `OPTION_NAME`, `get_option_name()`, `get_logs_table()` and use outside the plugin. They will be removed in 4.0.0: https://github.com/oidc-wp/openid-connect-generic/discussions/765

### 3.12.1 ###

* Fix: Logins keep working when the identity provider's JWKS endpoint fails, using the last keys fetched successfully. The plugin honors the endpoint's `Cache-Control: max-age` (between 5 minutes and a day), fetches the keys again when a token is signed with a key it hasn't cached, waits before retrying after a failure, and logs the details of failed fetches. While no keys are stored, it retries after a minute, and saving the plugin settings retries at once. The keys are now stored in an `openid_connect_generic_jwks_*` option instead of a transient (#738).
* Fix: Logins failed with "Unrecognised or unsupported EC curve" when the identity provider's JWKS included keys the plugin can't use, such as EC P-521 or encryption keys. Those keys are now skipped (#662).
* Fix: Logins failed when the ID token had no `kid` header, even when the JWKS held a single key (#656).
* Fix: RSA keys from some identity providers failed to parse on newer OpenSSL versions. php-jwt is updated to 7.3.1 (#743), which also rejects tokens signed with RSA keys shorter than 2048 bits.
* Fix: When a token refresh response had no new refresh token, the stored one was discarded, so users were logged out at the next refresh. This affected identity providers such as Google, Salesforce and AWS Cognito (#404).
* Fix: The token request now includes a non-default port in the Host header, like the userinfo request. Identity providers on a non-standard port, such as Authentik, issued ID tokens with the wrong issuer (#538).
* Fix: A list claim, such as Azure AD B2C's `emails`, used in Email Formatting or Display Name Formatting now gives its first value instead of the text "Array". An empty list, or one whose first value isn't text, counts as a missing claim (#161).

### 3.12.0 ###

* Requirements: Minimum PHP raised to 8.2 and minimum WordPress to 6.7. Tested up to WordPress 7.2.
* Fix: Microsoft Entra ID multitenant apps failed issuer validation. Set the Issuer to `https://login.microsoftonline.com/{tenantid}/v2.0`, and `{tenantid}` is replaced with each token's tenant ID (#682).
* Fix: Logins failed with "Incorrect user claim" when the IDP sent the userinfo `sub` as a number and the ID token `sub` as a string. A missing or empty `sub` is now rejected (#673).
* Fix: Refresh tokens weren't used since 3.10.4, because the refresh check was added to `init` too late to run. With Enable Refresh Token on (the default), access tokens are refreshed again when they expire, and a user is logged out if the identity provider rejects the refresh (#675).
* Fix: The token request no longer sends `scope`, which some identity providers, such as OpenIddict, reject. Providers that need it can add it back with the `openid-connect-generic-alter-request` filter (#497).
* Fix: Sites that install the plugin with Composer had a fatal error on load since 3.11.0, because the plugin required its own `vendor/autoload.php`. It now uses the project's autoloader when its own `vendor/` folder is missing, and shows an admin notice instead of a fatal error if its dependencies can't be found (#655).
* Fix: With Alternate Redirect URI enabled, sites with WordPress in a subdirectory (such as Bedrock) sent a callback URL under the WordPress directory, which returned a 404. The callback URL is now relative to the site's home URL (#666). Affected sites see an admin notice with the old and new redirect URIs after updating.
* Fix: Logins could fail with "headers already sent" on PHP 8.5 when Redirect Back to Origin Page was enabled and errors were displayed, because of a "Using null as an array offset" deprecation (#718).
* Improvement: Settings and the logger read their option name from `get_option_name()`, so a subclass can store them under a different option (#667).
* Feature: New `openid-connect-generic-redirect-uri` filter to change the redirect URI sent to the identity provider.
* Feature: New Shortcode Only login type, which leaves the login button off the login page while the `[openid_connect_generic_login_button]` shortcode still works (#621).
* Feature: New Login Button Icon setting, an optional icon shown before the button text and drawn in the button's text colour (#683).

### 3.11.7 ###

* Security: Hardened account linking and the lookup of linked users.

### 3.11.6 ###

* Security: Hardened account linking. An account already linked to an identity provider user is no longer linked to a different one.
* Fix: Logins failed with "Cannot handle token with iat prior to" when the identity provider's clock was slightly ahead of the server's. Token times now allow up to 60 seconds of clock difference (#644).
* Fix: Logins failed with "Invalid state" on WP Engine when Alternate Redirect URI was enabled. The login cookie is now named `wordpress_openid_connect_generic_browser`, which WP Engine and Pantheon pass to WordPress (#702).

### 3.11.5 ###

* Fix: Logins failed with "Invalid state" on hosts that only pass WordPress-style cookie names to PHP, such as Pantheon. The login cookie is now named `wp-openid_connect_generic_browser`, and the new `openid-connect-generic-browser-cookie-name` filter can change it.
* Improvement: When logging is enabled, a failed state check logs which part of the check failed.

### 3.11.4 ###

* Security: Login state is now tied to the browser that started the login and can only be used once.
* Security: Authorization requests now include a nonce that is checked against the ID token.
* Security: Added a "Use PKCE" setting. It is on for new installs and off for existing sites until enabled.
* Security: Link Existing Users now requires the identity provider to confirm the email address is verified. Added a "Link Users Without Verified Email" setting for identity providers that don't send this (such as Microsoft Entra ID) and for linking by user name. Sites already linking users have it turned on during the update and see an admin notice asking them to review it.
* Security: Updated firebase/php-jwt to 7.0.
* Fix: Avoid a fatal error when the redirect_to request value is not a string.
* Requirements: Corrected Requires PHP to 8.0. The plugin has required PHP 8.0 since 3.10.5.

### 3.11.3 ###

* Feature/improvement: Added configurable issuer setting for JWT validation.

### 3.11.2 ###

* Improvement: Support identity providers that omit algorithm parameter in JWKS (Microsoft Entra ID).

### 3.11.1 ###

* Fix bug created in 3.11.0 release when comparing issuer to derived expected value.

### 3.11.0 ###

**SECURITY RELEASE**

* Security: Added JWT signature verification using JWKS to prevent token forgery
* Security: Enhanced token claim validation (exp, aud, iss, iat)
* Security: Replaced weak state generation with cryptographically secure random_bytes()
* Security: Fixed open redirect vulnerability in authentication flow
* Security: Restricted SSL verification bypass to local development environments only
* Security: Added nonce protection to debug mode to prevent information disclosure
* Security: Added SSRF protection by default through use of wp_safe_remote_* functions
* Feature: Added JWKS endpoint configuration setting
* Feature: Added OpenID Connect discovery document support
* Feature: Added customizable login button text setting
* Improvement: Migrated to Composer-managed dependencies
* Fix: Corrected issuer validation to properly extract base URL from endpoints
* Fix: Identity token timestamp tracking

### 3.10.4 ###

* Fix issue with finding users on multisite after switch to user options in place of user meta.
* Improvement: Retry logins for some IDP errors to bypass issue with Safari ITP. Also improves display of error messages that come from the IDP.

### 3.10.3 ###

* Fix issue with log corruption causing fatal error.
* Fix: Fallback to a POST request for userinfo when GET fails.
* Fix: Improves multisite compatibility by switching to *_user_options() functions.
* Fix: Fix for WordPress user session length being very short when refresh tokens are enabled.

### 3.10.2 ###

* Fix: @socialmedialabs - Regression affecting SSO Auto Login with url handling improvement changes.

### 3.10.1 ###

* Chore: @daggerhart - Readme updates and clarifications.
* Chore: @daggerhart - Release workflow updates.
* Improved error handling for malformed urls.
* Fix: @JUVOJustin - Change request for userinfo to GET.
* Feature: @JUVOJustin - New filter for settings values `openid-connect-generic-settings`.
* Feature: @JUVOJustin - New filter for state values `openid-connect-generic-new-state-value`.

### 3.10.0 ###

* Chore: @timnolte - Dependency updates.
* Fix: @drzraf - Prevents running the auth url filter twice.
* Fix: @timnolte - Updates the log cleanup handling to properly retain the configured number of log entries.
* Fix: @timnolte - Updates the log display output to reflect the log retention policy.
* Chore: @timnolte - Adds Unit Testing & New Local Development Environment.
* Feature: @timnolte - Updates logging to allow for tracking processing time.
* Feature: @menno-ll - Adds a remember me feature via a new filter.
* Improvement: @menno-ll - Updates WP Cookie Expiration to Same as Session Length.

### 3.9.1 ###

* Improvement: @timnolte - Refactors Composer setup and GitHub Actions.
* Improvement: @timnolte - Bumps WordPress tested version compatibility.

### 3.9.0 ###

* Feature: @matchaxnb - Added support for additional configuration constants.
* Feature: @schanzen - Added support for agregated claims.
* Fix: @rkcreation - Fixed access token not updating user metadata after login.
* Fix: @danc1248 - Fixed user creation issue on Multisite Networks.
* Feature: @RobjS - Added plugin singleton to support for more developer customization.
* Feature: @jkouris - Added action hook to allow custom handling of session expiration.
* Fix: @tommcc - Fixed admin CSS loading only on the plugin settings screen.
* Feature: @rkcreation - Added method to refresh the user claim.
* Feature: @Glowsome - Added acr_values support & verification checks that it when defined in options is honored.
* Fix: @timnolte - Fixed regression which caused improper fallback on missing claims.
* Fix: @slykar - Fixed missing query string handling in redirect URL.
* Fix: @timnolte - Fixed issue with some user linking and user creation handling.
* Improvement: @timnolte - Fixed plugin settings typos and screen formatting.
* Security: @timnolte - Updated build tooling security vulnerabilities.
* Improvement: @timnolte - Changed build tooling scripts.

### 3.8.5 ###

* Fix: @timnolte - Fixed missing URL request validation before use & ensure proper current page URL is setup for Redirect Back.
* Fix: @timnolte - Fixed Redirect URL Logic to Handle Sub-directory Installs.
* Fix: @timnolte - Fixed issue with redirecting user back when the openid_connect_generic_auth_url shortcode is used.

### 3.8.4 ###

* Fix: @timnolte - Fixed invalid State object access for redirection handling.
* Improvement: @timnolte - Fixed local wp-env Docker development environment.
* Improvement: @timnolte - Fixed Composer scripts for linting and static analysis.

### 3.8.3 ###

* Fix: @timnolte - Fixed problems with proper redirect handling.
* Improvement: @timnolte - Changes redirect handling to use State instead of cookies.
* Improvement: @timnolte - Refactored additional code to meet coding standards.

### 3.8.2 ###

* Fix: @timnolte - Fixed reported XSS vulnerability on WordPress login screen.

### 3.8.1 ###

* Fix: @timnolte - Prevent SSO redirect on password protected posts.
* Fix: @timnolte - CI/CD build issues.
* Fix: @timnolte - Invalid redirect handling on logout for Auto Login setting.

### 3.8.0 ###

* Feature: @timnolte - Ability to use 6 new constants for setting client configuration instead of storing in the DB.
* Improvement: @timnolte - Plugin development & contribution updates.
* Improvement: @timnolte - Refactored to meet WordPress coding standards.
* Improvement: @timnolte - Refactored to provide localization.

--------

[See the previous changelogs here](https://github.com/oidc-wp/openid-connect-generic/blob/main/CHANGELOG.md#changelog)
