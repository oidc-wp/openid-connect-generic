<?php
/**
 * Details cell of a log entry: its request, response time and data, each on a labelled line.
 *
 * Context:
 * - string      $context['uri_path']         The request's path.
 * - array       $context['uri_query']        The request's query pairs, each with string 'key' and 'value'.
 * - string|null $context['response_time']    How long the request took, or null when not measured.
 * - string|null $context['data_inline']      The data, when short enough to show on its line.
 * - string      $context['data_description'] What the data is, when it opens to show in full.
 * - string      $context['data_body']        The full data, when it opens.
 *
 * @package OpenID_Connect_Generic
 */

defined( 'ABSPATH' ) || exit;

/**
 * The template's values, as listed above.
 *
 * @var array{uri_path: string, uri_query: list<array{key: string, value: string}>, response_time: string|null, data_inline: string|null, data_description: string, data_body: string} $context
 */
?>
<div class="openid-connect-generic--log-field">
	<?php if ( $context['uri_query'] ) : ?>
		<details>
			<summary><span class="openid-connect-generic--log-label"><?php esc_html_e( 'URI:', 'daggerhart-openid-connect-generic' ); ?></span> <code><?php echo esc_html( $context['uri_path'] ); ?>?</code></summary>
			<dl class="openid-connect-generic--log-query">
				<?php foreach ( $context['uri_query'] as $openid_connect_generic_pair ) : ?>
					<dt><?php echo esc_html( $openid_connect_generic_pair['key'] ); ?></dt>
					<dd><?php echo esc_html( $openid_connect_generic_pair['value'] ); ?></dd>
				<?php endforeach; ?>
			</dl>
		</details>
	<?php else : ?>
		<span class="openid-connect-generic--log-label"><?php esc_html_e( 'URI:', 'daggerhart-openid-connect-generic' ); ?></span> <code><?php echo esc_html( $context['uri_path'] ); ?></code>
	<?php endif; ?>
</div>
<?php if ( null !== $context['response_time'] ) : ?>
	<div class="openid-connect-generic--log-field">
		<span class="openid-connect-generic--log-label"><?php esc_html_e( 'Response time:', 'daggerhart-openid-connect-generic' ); ?></span> <?php echo esc_html( $context['response_time'] ); ?>
	</div>
<?php endif; ?>
<div class="openid-connect-generic--log-field">
	<?php if ( null !== $context['data_inline'] ) : ?>
		<span class="openid-connect-generic--log-label"><?php esc_html_e( 'Data:', 'daggerhart-openid-connect-generic' ); ?></span> <?php echo esc_html( $context['data_inline'] ); ?>
	<?php else : ?>
		<details>
			<summary><span class="openid-connect-generic--log-label"><?php esc_html_e( 'Data:', 'daggerhart-openid-connect-generic' ); ?></span> <span class="openid-connect-generic--log-description"><?php echo esc_html( $context['data_description'] ); ?></span></summary>
			<pre class="openid-connect-generic--log-data"><?php echo esc_html( $context['data_body'] ); ?></pre>
		</details>
	<?php endif; ?>
</div>
