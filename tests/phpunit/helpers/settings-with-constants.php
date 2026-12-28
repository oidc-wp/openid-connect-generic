<?php
/**
 * Plugin settings as if some OIDC_* constants were defined.
 *
 * @package OpenID_Connect_Generic
 */

/**
 * Plugin settings as if the given constants were defined, without defining them.
 *
 * A real constant can't be undefined, so tests that define one must run in a separate process.
 * This lets them run in the shared one.
 */
class OpenID_Connect_Generic_Test_Settings_With_Constants extends OpenID_Connect_Generic_Option_Settings {

	/**
	 * The constants to treat as defined.
	 *
	 * @var array
	 */
	private $constants;

	/**
	 * Treat the given constants as defined.
	 *
	 * @param array $constants Constant name => value.
	 * @param array $defaults  The default settings values.
	 */
	public function __construct( $constants, $defaults = array() ) {
		$this->constants = $constants;
		parent::__construct( $defaults );
	}

	/**
	 * Whether a constant is treated as defined.
	 *
	 * @param string $constant The constant's name.
	 *
	 * @return bool
	 */
	protected function is_constant_defined( $constant ) {
		return array_key_exists( $constant, $this->constants );
	}

	/**
	 * A treated-as-defined constant's value.
	 *
	 * @param string $constant The constant's name.
	 *
	 * @return mixed
	 */
	protected function get_constant_value( $constant ) {
		return $this->constants[ $constant ];
	}
}
