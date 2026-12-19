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
	 * Classes in the OpenIdConnectGeneric namespace load from the plugin's src directory.
	 *
	 * @group AutoloadTests
	 */
	public function test_namespace_loads_from_src() {
		$src = realpath( dirname( __DIR__, 3 ) . '/src' );
		$this->assertNotFalse( $src, 'The src directory exists.' );

		$mapped = array();
		foreach ( \Composer\Autoload\ClassLoader::getRegisteredLoaders() as $loader ) {
			$prefixes = $loader->getPrefixesPsr4();
			if ( isset( $prefixes['OpenIdConnectGeneric\\'] ) ) {
				$mapped = array_merge( $mapped, array_map( 'realpath', $prefixes['OpenIdConnectGeneric\\'] ) );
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
		$this->assertTrue( class_exists( \OpenIdConnectGeneric\Vendor\Firebase\JWT\JWT::class ) );
		$this->assertTrue( class_exists( \OpenIdConnectGeneric\Vendor\Firebase\JWT\JWK::class ) );
		$this->assertTrue( class_exists( \OpenIdConnectGeneric\Vendor\Firebase\JWT\Key::class ) );
	}

	/**
	 * Every bundled class the plugin imports has an alias for Composer installs, or it would be missing there.
	 *
	 * @group AutoloadTests
	 */
	public function test_every_imported_vendor_class_has_an_alias() {
		$root = dirname( __DIR__, 3 );
		$files = array_merge( array( $root . '/openid-connect-generic.php' ), glob( $root . '/includes/*.php' ) );
		$iterator = is_dir( $root . '/src' ) ? new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/src', FilesystemIterator::SKIP_DOTS ) ) : array();
		foreach ( $iterator as $file ) {
			if ( 'php' === $file->getExtension() ) {
				$files[] = $file->getPathname();
			}
		}

		$imported = array();
		foreach ( $files as $file ) {
			preg_match_all( '/^use\s+(OpenIdConnectGeneric\\\\Vendor\\\\[A-Za-z0-9_\\\\]+);/m', file_get_contents( $file ), $matches );
			$imported = array_merge( $imported, $matches[1] );
		}

		$this->assertNotEmpty( $imported, 'The plugin imports bundled classes.' );
		foreach ( array_unique( $imported ) as $class ) {
			$this->assertContains( $class, OpenID_Connect_Generic::VENDOR_CLASS_ALIASES, "{$class} has an alias." );
		}
	}
}
