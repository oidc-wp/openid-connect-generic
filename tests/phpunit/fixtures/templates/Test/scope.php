<?php
/**
 * Test template: prints the variables in its scope and whether it has $this.
 *
 * @package OpenID_Connect_Generic
 */

echo wp_json_encode(
	array(
		'variables' => array_keys( get_defined_vars() ),
		'this'      => isset( $this ),
	)
);
