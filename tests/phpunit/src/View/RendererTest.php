<?php
/**
 * Tests for the template renderer.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\Tests\View;

use OpenIdConnectGeneric\View\Renderer;
use WP_UnitTestCase;

/**
 * Template renderer test case.
 */
class RendererTest extends WP_UnitTestCase {

	/**
	 * A renderer over the test templates.
	 */
	private function renderer(): Renderer {
		return new Renderer( dirname( __DIR__, 2 ) . '/fixtures/templates' );
	}

	/**
	 * render() returns the template's output and prints nothing.
	 */
	public function test_render_returns_output(): void {
		ob_start();
		$output = $this->renderer()->render( 'Test/greeting', [ 'name' => 'Ada' ] );
		$printed = ob_get_clean();

		$this->assertSame( 'Hello Ada', $output );
		$this->assertSame( '', $printed );
	}

	/**
	 * display() prints the template's output.
	 */
	public function test_display_prints_output(): void {
		ob_start();
		$this->renderer()->display( 'Test/greeting', [ 'name' => 'Ada' ] );

		$this->assertSame( 'Hello Ada', ob_get_clean() );
	}

	/**
	 * The template escapes the raw values it is given.
	 */
	public function test_template_escapes_context(): void {
		$this->assertSame( 'Hello &lt;b&gt;Ada&lt;/b&gt;', $this->renderer()->render( 'Test/greeting', [ 'name' => '<b>Ada</b>' ] ) );
	}

	/**
	 * The template sees $context and its own path, and no $this.
	 */
	public function test_template_sees_only_context(): void {
		$scope = json_decode( $this->renderer()->render( 'Test/scope', [ 'name' => 'Ada' ] ), true );

		$this->assertSame( [ '__file', 'context' ], $scope['variables'] );
		$this->assertFalse( $scope['this'] );
	}

	/**
	 * An unknown template throws, naming it.
	 */
	public function test_unknown_template_throws(): void {
		$this->expectException( \InvalidArgumentException::class );
		$this->expectExceptionMessage( 'Test/missing' );

		$this->renderer()->render( 'Test/missing', [] );
	}

	/**
	 * Names that could reach outside the template folder, or name a file directly, are refused before any file is checked.
	 *
	 * @dataProvider invalid_names
	 *
	 * @param string $name The template name.
	 */
	public function test_invalid_template_name_throws( string $name ): void {
		$this->expectException( \InvalidArgumentException::class );
		$this->expectExceptionMessage( 'Invalid template name' );

		$this->renderer()->render( $name, [] );
	}

	/**
	 * Template names the renderer refuses.
	 *
	 * @return array<string, array{string}>
	 */
	public function invalid_names(): array {
		return [
			'parent folder'  => [ '../templates/Test/greeting' ],
			'absolute path'  => [ '/etc/passwd' ],
			'file extension' => [ 'Test/greeting.php' ],
			'empty'          => [ '' ],
			'trailing slash' => [ 'Test/' ],
			'trailing newline' => [ "Test/greeting\n" ],
		];
	}

	/**
	 * A template that fails leaves no partial output and no open buffer, even one it opened itself.
	 */
	public function test_render_discards_output_when_template_throws(): void {
		ob_start();
		$level = ob_get_level();

		try {
			$this->renderer()->render( 'Test/throws', [] );
			$this->fail( 'The template should have thrown.' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'Template failed.', $e->getMessage() );
		}

		$this->assertSame( $level, ob_get_level() );
		$this->assertSame( '', ob_get_clean() );
	}
}
