<?php
/**
 * Class OpenID_Connect_Generic_Autoload_Test
 *
 * @package   OpenID_Connect_Generic
 */

/**
 * Autoload test case.
 */
class OpenID_Connect_Generic_Autoload_Test extends WP_UnitTestCase {

	/**
	 * Classes in the OpenIDConnectGeneric namespace load from the plugin's src directory.
	 *
	 * @group AutoloadTests
	 */
	public function test_namespace_loads_from_src() {
		$src = realpath( dirname( __DIR__, 3 ) . '/src' );
		$this->assertNotFalse( $src, 'The src directory exists.' );

		$mapped = array();
		foreach ( \Composer\Autoload\ClassLoader::getRegisteredLoaders() as $loader ) {
			$prefixes = $loader->getPrefixesPsr4();
			if ( isset( $prefixes['OpenIDConnectGeneric\\'] ) ) {
				$mapped = array_merge( $mapped, array_map( 'realpath', $prefixes['OpenIDConnectGeneric\\'] ) );
			}
		}

		$this->assertContains( $src, $mapped );
	}
}
