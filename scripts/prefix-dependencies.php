<?php
/**
 * Copy bundled dependencies under the plugin's own namespace with Strauss.
 *
 * Runs after composer install and update. Strauss is a pinned release,
 * checked against its SHA-256 hash, so the build never runs a file it
 * didn't expect. Composer's autoloader is rebuilt afterwards in the same
 * dev or no-dev mode as the install, so the copied packages leave it.
 *
 * @package OpenID_Connect_Generic
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput.OutputNotEscaped -- A command-line build script, not plugin code.

$strauss_version = '0.32.0';
$strauss_sha256  = '9315eda6276c0dc1bf4f485109762346e240c52ca874fde600876d132a061a93';
$strauss_url     = "https://github.com/BrianHenryIE/strauss/releases/download/{$strauss_version}/strauss.phar";

$root = dirname( __DIR__ );
$phar = $root . '/bin/strauss.phar';

if ( ! is_file( $phar ) || hash_file( 'sha256', $phar ) !== $strauss_sha256 ) {
	if ( ! is_dir( dirname( $phar ) ) ) {
		mkdir( dirname( $phar ), 0755, true );
	}

	fwrite( STDOUT, "Downloading Strauss {$strauss_version}\n" );
	$download = file_get_contents( $strauss_url );
	if ( false === $download || hash( 'sha256', $download ) !== $strauss_sha256 ) {
		fwrite( STDERR, "Strauss {$strauss_version} could not be downloaded, or its SHA-256 hash doesn't match. Nothing was changed.\n" );
		exit( 1 );
	}

	file_put_contents( $phar, $download );
}

$php = escapeshellarg( PHP_BINARY );
passthru( $php . ' ' . escapeshellarg( $phar ), $status );
if ( 0 !== $status ) {
	exit( $status );
}

// Composer sets these for scripts it runs.
$composer = getenv( 'COMPOSER_BINARY' );
$no_dev   = '0' === getenv( 'COMPOSER_DEV_MODE' ) ? ' --no-dev' : '';
$command  = false !== $composer && '' !== $composer ? $php . ' ' . escapeshellarg( $composer ) : 'composer';

passthru( $command . ' dump-autoload --optimize' . $no_dev, $status );
exit( $status );
