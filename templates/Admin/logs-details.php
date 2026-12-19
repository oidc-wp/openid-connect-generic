<?php
/**
 * Details cell of a log entry: its response time, request and data, each on a labelled line.
 *
 * Context:
 * - string|null $context['response_time']    How long the request took, or null when not measured.
 * - string      $context['uri_path']         The request's path.
 * - array       $context['uri_query']        The request's query pairs, each with string 'key' and 'value'.
 * - string|null $context['data_inline']      The data, when short enough to show on its line.
 * - string|null $context['data_url']         The data's address up to its query, when the data is a URL with a query.
 * - array       $context['data_query']       That URL's query pairs, each with string 'key' and 'value'.
 * - string      $context['data_description'] What the data is, when it opens to show in full.
 * - string      $context['data_body']        The full data, when it opens.
 *
 * @package OpenID_Connect_Generic
 */

defined( 'ABSPATH' ) || exit;

/**
 * The template's values, as listed above.
 *
 * @var array{response_time: string|null, uri_path: string, uri_query: list<array{key: string, value: string}>, data_inline: string|null, data_url: string|null, data_query: list<array{key: string, value: string}>, data_description: string, data_body: string} $context
 */
?>
<?php if ( null !== $context['response_time'] ) : ?>
	<div class="openid-connect-generic--log-field">
		<span class="openid-connect-generic--log-label"><?php esc_html_e( 'Response time:', 'daggerhart-openid-connect-generic' ); ?></span> <?php echo esc_html( $context['response_time'] ); ?>
	</div>
<?php endif; ?>
<?php if ( $context['uri_query'] ) : ?>
	<details class="openid-connect-generic--log-field">
		<summary><span class="openid-connect-generic--log-label"><?php esc_html_e( 'URI:', 'daggerhart-openid-connect-generic' ); ?></span> <code><?php echo esc_html( $context['uri_path'] ); ?>?</code></summary>
		<dl class="openid-connect-generic--log-query">
			<?php foreach ( $context['uri_query'] as $openid_connect_generic_pair ) : ?>
				<dt><?php echo esc_html( $openid_connect_generic_pair['key'] ); ?></dt>
				<dd><?php echo esc_html( $openid_connect_generic_pair['value'] ); ?></dd>
			<?php endforeach; ?>
		</dl>
	</details>
<?php else : ?>
	<div class="openid-connect-generic--log-field">
		<span class="openid-connect-generic--log-label"><?php esc_html_e( 'URI:', 'daggerhart-openid-connect-generic' ); ?></span> <code><?php echo esc_html( $context['uri_path'] ); ?></code>
	</div>
<?php endif; ?>
<?php if ( null !== $context['data_inline'] ) : ?>
	<div class="openid-connect-generic--log-field">
		<span class="openid-connect-generic--log-label"><?php esc_html_e( 'Data:', 'daggerhart-openid-connect-generic' ); ?></span> <?php echo esc_html( $context['data_inline'] ); ?>
	</div>
<?php elseif ( null !== $context['data_url'] ) : ?>
	<details class="openid-connect-generic--log-field">
		<summary><span class="openid-connect-generic--log-label"><?php esc_html_e( 'Data:', 'daggerhart-openid-connect-generic' ); ?></span> <code><?php echo esc_html( $context['data_url'] ); ?>?</code></summary>
		<dl class="openid-connect-generic--log-query">
			<?php foreach ( $context['data_query'] as $openid_connect_generic_pair ) : ?>
				<dt><?php echo esc_html( $openid_connect_generic_pair['key'] ); ?></dt>
				<dd><?php echo esc_html( $openid_connect_generic_pair['value'] ); ?></dd>
			<?php endforeach; ?>
		</dl>
	</details>
<?php else : ?>
	<details class="openid-connect-generic--log-field">
		<summary><span class="openid-connect-generic--log-label"><?php esc_html_e( 'Data:', 'daggerhart-openid-connect-generic' ); ?></span> <span class="openid-connect-generic--log-description"><?php echo esc_html( $context['data_description'] ); ?></span></summary>
		<pre class="openid-connect-generic--log-data"><?php echo esc_html( $context['data_body'] ); ?></pre>
	</details>
<?php endif; ?>
