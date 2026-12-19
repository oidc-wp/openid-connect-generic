<?php
/**
 * Type and user filters above the logs table.
 *
 * Context:
 * - string      $context['type_arg']      The request argument for the type.
 * - string[]    $context['types']         The stored types.
 * - string|null $context['selected_type'] The type being filtered by.
 * - string      $context['user_arg']      The request argument for the user.
 * - array|null  $context['user_options']  The user list's choices, each with string 'value', string 'label' and bool 'selected'; null when there are too many users for a list.
 * - string      $context['user_text']     What the user filter holds, for the text field.
 *
 * @package OpenID_Connect_Generic
 */

defined( 'ABSPATH' ) || exit;

/**
 * The template's values, as listed above.
 *
 * @var array{type_arg: string, types: string[], selected_type: string|null, user_arg: string, user_options: list<array{value: string, label: string, selected: bool}>|null, user_text: string} $context
 */
?>
<div class="alignleft actions">
	<label class="screen-reader-text" for="openid-connect-generic-log-type"><?php esc_html_e( 'Filter by type', 'daggerhart-openid-connect-generic' ); ?></label>
	<select name="<?php echo esc_attr( $context['type_arg'] ); ?>" id="openid-connect-generic-log-type">
		<option value=""><?php esc_html_e( 'All types', 'daggerhart-openid-connect-generic' ); ?></option>
		<?php foreach ( $context['types'] as $openid_connect_generic_type ) : ?>
			<option value="<?php echo esc_attr( $openid_connect_generic_type ); ?>" <?php selected( $context['selected_type'], $openid_connect_generic_type ); ?>><?php echo esc_html( $openid_connect_generic_type ); ?></option>
		<?php endforeach; ?>
	</select>
	<label class="screen-reader-text" for="openid-connect-generic-log-user"><?php esc_html_e( 'Filter by user', 'daggerhart-openid-connect-generic' ); ?></label>
	<?php if ( null === $context['user_options'] ) : ?>
		<input type="search" name="<?php echo esc_attr( $context['user_arg'] ); ?>" id="openid-connect-generic-log-user" value="<?php echo esc_attr( $context['user_text'] ); ?>" placeholder="<?php esc_attr_e( 'Login, email or ID', 'daggerhart-openid-connect-generic' ); ?>">
	<?php else : ?>
		<select name="<?php echo esc_attr( $context['user_arg'] ); ?>" id="openid-connect-generic-log-user">
			<option value=""><?php esc_html_e( 'All users', 'daggerhart-openid-connect-generic' ); ?></option>
			<?php foreach ( $context['user_options'] as $openid_connect_generic_option ) : ?>
				<option value="<?php echo esc_attr( $openid_connect_generic_option['value'] ); ?>" <?php selected( $openid_connect_generic_option['selected'] ); ?>><?php echo esc_html( $openid_connect_generic_option['label'] ); ?></option>
			<?php endforeach; ?>
		</select>
	<?php endif; ?>
	<?php submit_button( __( 'Filter', 'daggerhart-openid-connect-generic' ), '', 'filter_action', false ); ?>
</div>
