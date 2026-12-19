<?php
/**
 * Template renderer.
 *
 * @package OpenID_Connect_Generic
 */

declare( strict_types=1 );

namespace OpenIdConnectGeneric\View;

/**
 * Keeps HTML in templates, where escaping happens at output and reviewers can see it.
 *
 * A template sees only `$context` (and its own path); callers never echo what it returns, so no escaping exceptions are needed.
 *
 * @internal
 */
final class Renderer {

	/**
	 * Set up the renderer.
	 *
	 * @param string $templateDirectory Absolute path of the folder holding the templates.
	 */
	public function __construct( private string $templateDirectory ) {
	}

	/**
	 * Render a template to a string, for shortcodes and filters.
	 *
	 * @param string               $template Template name relative to the template folder, without `.php`: `Login/login-button`.
	 * @param array<string, mixed> $context  Raw values; the template escapes them.
	 *
	 * @throws \Throwable Whatever the template throws, after discarding its partial output.
	 */
	public function render( string $template, array $context ): string {
		$file = $this->locate( $template );

		$level = ob_get_level();
		ob_start();
		try {
			$this->includeTemplate( $file, $context );
		} catch ( \Throwable $e ) {
			// Discard every buffer from this render, including any the template opened itself.
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
			throw $e;
		}

		return (string) ob_get_clean();
	}

	/**
	 * Print a template, for pages that print.
	 *
	 * @param string               $template Template name relative to the template folder, without `.php`: `Admin/settings-page`.
	 * @param array<string, mixed> $context  Raw values; the template escapes them.
	 */
	public function display( string $template, array $context ): void {
		$this->includeTemplate( $this->locate( $template ), $context );
	}

	/**
	 * Find a template's file, refusing names that could reach outside the template folder.
	 *
	 * @param string $template Template name.
	 *
	 * @throws \InvalidArgumentException When the name is invalid or no such template exists.
	 */
	private function locate( string $template ): string {
		if ( ! preg_match( '#^[A-Za-z0-9_-]+(/[A-Za-z0-9_-]+)*\z#', $template ) ) {
			throw new \InvalidArgumentException( sprintf( 'Invalid template name "%s".', esc_html( $template ) ) );
		}

		$file = $this->templateDirectory . '/' . $template . '.php';
		if ( ! is_file( $file ) ) {
			throw new \InvalidArgumentException( sprintf( 'Unknown template "%s".', esc_html( $template ) ) );
		}

		return $file;
	}

	/**
	 * Include a template with no $this and no variables but `$context` and the template's own path.
	 *
	 * @param string               $file    The template file.
	 * @param array<string, mixed> $context The template's values.
	 */
	private function includeTemplate( string $file, array $context ): void {
		( static function ( string $__file, array $context ): void {
			include $__file;
		} )( $file, $context );
	}
}
