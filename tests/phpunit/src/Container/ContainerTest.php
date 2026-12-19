<?php
/**
 * Tests for the service container.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Tests\Container;

use OpenIdConnectGeneric\Container\Container;
use OpenIdConnectGeneric\Container\NotFoundException;
use WP_UnitTestCase;

/**
 * Service container test case.
 */
class ContainerTest extends WP_UnitTestCase {

	/**
	 * A shared service is built once and the same instance is returned after that.
	 */
	public function test_shared_service_is_built_once(): void {
		$container = new Container();
		$builds = 0;
		$container->set(
			'service',
			function () use ( &$builds ) {
				$builds++;
				return new \stdClass();
			}
		);

		$first = $container->get( 'service' );

		$this->assertSame( $first, $container->get( 'service' ) );
		$this->assertSame( 1, $builds );
	}

	/**
	 * A factory service is built anew on every get.
	 */
	public function test_factory_service_is_built_every_time(): void {
		$container = new Container();
		$container->factory( 'service', fn () => new \stdClass() );

		$this->assertNotSame( $container->get( 'service' ), $container->get( 'service' ) );
	}

	/**
	 * Registering a service doesn't build it.
	 */
	public function test_services_are_built_lazily(): void {
		$container = new Container();
		$built = false;
		$container->set(
			'shared',
			function () use ( &$built ) {
				$built = true;
				return new \stdClass();
			}
		);
		$container->factory(
			'factory',
			function () use ( &$built ) {
				$built = true;
				return new \stdClass();
			}
		);
		$container->freeze();

		$this->assertFalse( $built );
	}

	/**
	 * A definition receives the container, so it can get its dependencies.
	 */
	public function test_definition_gets_dependencies_from_the_container(): void {
		$container = new Container();
		$container->set( 'dependency', fn () => new \stdClass() );
		$container->set(
			'service',
			function ( Container $c ) {
				$service = new \stdClass();
				$service->dependency = $c->get( 'dependency' );
				return $service;
			}
		);

		$this->assertSame( $container->get( 'dependency' ), $container->get( 'service' )->dependency );
	}

	/**
	 * A shared service may be a falsy value and is still built only once.
	 */
	public function test_shared_null_service_is_built_once(): void {
		$container = new Container();
		$builds = 0;
		$container->set(
			'service',
			function () use ( &$builds ) {
				$builds++;
				return null;
			}
		);

		$container->get( 'service' );
		$this->assertNull( $container->get( 'service' ) );
		$this->assertSame( 1, $builds );
	}

	/**
	 * Registering an id again replaces the earlier definition, shared or factory.
	 */
	public function test_registering_again_replaces_the_definition(): void {
		$container = new Container();
		$container->set( 'service', fn () => 'first' );
		$container->get( 'service' );
		$container->factory( 'service', fn () => 'second' );

		$this->assertSame( 'second', $container->get( 'service' ) );

		$container->set( 'service', fn () => 'third' );

		$this->assertSame( 'third', $container->get( 'service' ) );
	}

	/**
	 * Registering a shared id again drops the instance already built from the old definition.
	 */
	public function test_set_again_drops_the_built_instance(): void {
		$container = new Container();
		$container->set( 'service', fn () => 'first' );
		$container->get( 'service' );
		$container->set( 'service', fn () => 'second' );

		$this->assertSame( 'second', $container->get( 'service' ) );
	}

	/**
	 * A service that needs itself through another service throws, naming the chain, instead of recursing until PHP crashes.
	 */
	public function test_circular_dependency_throws(): void {
		$container = new Container();
		$container->set( 'a', fn ( Container $c ) => $c->get( 'b' ) );
		$container->factory( 'b', fn ( Container $c ) => $c->get( 'a' ) );

		$this->expectException( \LogicException::class );
		$this->expectExceptionMessage( 'a needs b needs a' );

		$container->get( 'a' );
	}

	/**
	 * A service that needs itself directly throws.
	 */
	public function test_self_dependency_throws(): void {
		$container = new Container();
		$container->factory( 'a', fn ( Container $c ) => $c->get( 'a' ) );

		$this->expectException( \LogicException::class );
		$this->expectExceptionMessage( 'a needs a' );

		$container->get( 'a' );
	}

	/**
	 * A definition that fails doesn't leave its id marked as being built, so a later get isn't reported as circular.
	 */
	public function test_failed_definition_can_run_again(): void {
		$container = new Container();
		$fail = true;
		$container->set(
			'service',
			function () use ( &$fail ) {
				if ( $fail ) {
					throw new \RuntimeException( 'failed' );
				}
				return 'built';
			}
		);

		try {
			$container->get( 'service' );
			$this->fail( 'The definition should have thrown.' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'failed', $e->getMessage() );
		}
		$fail = false;

		$this->assertSame( 'built', $container->get( 'service' ) );
	}

	/**
	 * A definition can't replace its own service while running; the new definition would be lost under the cached result.
	 */
	public function test_registering_while_building_throws(): void {
		$container = new Container();
		$container->set(
			'service',
			function ( Container $c ) {
				$c->set( 'service', fn () => 'inner' );
				return 'outer';
			}
		);

		$this->expectException( \LogicException::class );
		$this->expectExceptionMessage( 'service' );

		$container->get( 'service' );
	}

	/**
	 * An unknown id throws, naming the id.
	 */
	public function test_unknown_id_throws_not_found(): void {
		$container = new Container();

		$this->expectException( NotFoundException::class );
		$this->expectExceptionMessage( 'missing' );

		$container->get( 'missing' );
	}

	/**
	 * Only registered ids are reported as present.
	 */
	public function test_has_reports_registered_ids(): void {
		$container = new Container();
		$container->set( 'shared', fn () => null );
		$container->factory( 'factory', fn () => null );

		$this->assertTrue( $container->has( 'shared' ) );
		$this->assertTrue( $container->has( 'factory' ) );
		$this->assertFalse( $container->has( 'missing' ) );
	}

	/**
	 * A frozen container refuses shared definitions.
	 */
	public function test_frozen_container_refuses_set(): void {
		$container = new Container();
		$container->set( 'service', fn () => 'original' );
		$container->freeze();

		$this->assertTrue( $container->isFrozen() );
		try {
			$container->set( 'service', fn () => 'replacement' );
			$this->fail( 'A frozen container should refuse set().' );
		} catch ( \LogicException $e ) {
			$this->assertStringContainsString( 'service', $e->getMessage() );
		}

		$this->assertSame( 'original', $container->get( 'service' ) );
	}

	/**
	 * A frozen container refuses factory definitions.
	 */
	public function test_frozen_container_refuses_factory(): void {
		$container = new Container();
		$container->set( 'service', fn () => 'original' );
		$container->freeze();

		try {
			$container->factory( 'service', fn () => 'replacement' );
			$this->fail( 'A frozen container should refuse factory().' );
		} catch ( \LogicException $e ) {
			$this->assertStringContainsString( 'service', $e->getMessage() );
		}

		$this->assertSame( 'original', $container->get( 'service' ) );
	}

	/**
	 * A frozen container still builds and returns its services.
	 */
	public function test_frozen_container_still_gets_services(): void {
		$container = new Container();
		$container->set( 'shared', fn () => new \stdClass() );
		$container->factory( 'factory', fn () => new \stdClass() );
		$container->freeze();

		$this->assertInstanceOf( \stdClass::class, $container->get( 'shared' ) );
		$this->assertInstanceOf( \stdClass::class, $container->get( 'factory' ) );
	}
}
