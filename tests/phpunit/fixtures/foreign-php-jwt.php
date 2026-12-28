<?php
/**
 * Stands in for another plugin's copy of php-jwt, loaded before this plugin's.
 *
 * @package OpenID_Connect_Generic
 */

namespace Firebase\JWT;

/**
 * A php-jwt whose decoding always fails, so using it would break token validation.
 */
class JWT {

	/**
	 * Clock skew, as in php-jwt.
	 *
	 * @var int
	 */
	public static $leeway = 0;

	/**
	 * Always fail.
	 *
	 * @param string $jwt  The token.
	 * @param mixed  $keys The keys.
	 *
	 * @throws \UnexpectedValueException Always.
	 */
	public static function decode( $jwt, $keys ) {
		throw new \UnexpectedValueException( 'Foreign php-jwt was used.' );
	}
}
