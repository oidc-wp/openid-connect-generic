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

	/**
	 * Without a prefixed copy, the prefixed names stand for the project's own classes, and existing names are left alone.
	 *
	 * @group AutoloadTests
	 */
	public function test_alias_classes_fills_in_missing_names_only() {
		$alias_classes = new ReflectionMethod( OpenID_Connect_Generic::class, 'alias_classes' );
		$alias_classes->setAccessible( true );

		$alias_classes->invoke(
			null,
			array(
				WP_Error::class => 'OIDCG_Test_Prefixed_Error',
				WP_User::class  => self::class,
				'OIDCG_Test_Missing_Class' => 'OIDCG_Test_Prefixed_Missing',
			)
		);

		$this->assertTrue( class_exists( 'OIDCG_Test_Prefixed_Error' ) );
		$this->assertInstanceOf( WP_Error::class, new OIDCG_Test_Prefixed_Error() );
		$this->assertFalse( class_exists( 'OIDCG_Test_Prefixed_Missing', false ) );
	}

	/**
	 * php-jwt is loaded under the prefixed names the plugin uses.
	 *
	 * @group AutoloadTests
	 */
	public function test_php_jwt_loads_under_prefixed_names() {
		$this->assertTrue( class_exists( \OpenIDConnectGeneric\Vendor\Firebase\JWT\JWT::class ) );
		$this->assertTrue( class_exists( \OpenIDConnectGeneric\Vendor\Firebase\JWT\JWK::class ) );
		$this->assertTrue( class_exists( \OpenIDConnectGeneric\Vendor\Firebase\JWT\Key::class ) );
	}
}
