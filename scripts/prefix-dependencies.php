<?php
/**
 * Copy bundled dependencies under the plugin's own namespace with Strauss.
 *
 * Runs after composer install and update. Strauss is a pinned release whose
 * SHA-256 hash is checked right before it runs, so the build never runs a
 * file it didn't expect. Composer's autoloader is rebuilt afterwards in the
 * same dev or no-dev mode as the install, so the copied packages leave it.
 *
 * @package OpenID_Connect_Generic
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput.OutputNotEscaped -- A command-line build script, not plugin code.

$strauss_version = '0.32.0';
$strauss_sha256  = '9315eda6276c0dc1bf4f485109762346e240c52ca874fde600876d132a061a93';
$strauss_url     = "https://github.com/BrianHenryIE/strauss/releases/download/{$strauss_version}/strauss.phar";

$root = dirname( __DIR__ );
if ( ! chdir( $root ) ) {
	fwrite( STDERR, "Can't change to the plugin folder {$root}.\n" );
	exit( 1 );
}

// Strauss deletes the originals from vendor/, so after a run there is nothing left to copy. Keep the existing copy.
if ( ! is_dir( 'vendor/firebase/php-jwt' ) ) {
	fwrite( STDOUT, "php-jwt isn't in vendor/, so the copy in vendor-prefixed/ is kept. Run composer install to rebuild it.\n" );
	exit( 0 );
}

$phar = 'bin/strauss.phar';

if ( ! is_file( $phar ) || hash_file( 'sha256', $phar ) !== $strauss_sha256 ) {
	if ( ! is_dir( 'bin' ) && ! mkdir( 'bin', 0755 ) ) {
		fwrite( STDERR, "Can't create the bin/ folder for Strauss.\n" );
		exit( 1 );
	}

	fwrite( STDOUT, "Downloading Strauss {$strauss_version}\n" );
	$download = file_get_contents( $strauss_url );
	if ( false === $download || hash( 'sha256', $download ) !== $strauss_sha256 ) {
		fwrite( STDERR, "Strauss {$strauss_version} could not be downloaded, or its SHA-256 hash doesn't match. Nothing was changed.\n" );
		exit( 1 );
	}

	// Write beside the target and move it into place, so a failed write never leaves a partial file.
	$temp = $phar . '.download';
	if ( strlen( $download ) !== file_put_contents( $temp, $download ) || ! rename( $temp, $phar ) ) {
		if ( is_file( $temp ) ) {
			unlink( $temp );
		}
		fwrite( STDERR, "Can't write {$phar}. Nothing was changed.\n" );
		exit( 1 );
	}
}

// Check the file that is about to run, whatever happened above.
if ( hash_file( 'sha256', $phar ) !== $strauss_sha256 ) {
	fwrite( STDERR, "{$phar} doesn't match the SHA-256 hash of Strauss {$strauss_version}, so it was not run. Delete it and run composer install again.\n" );
	exit( 1 );
}

// Start from a clean copy, so files a newer php-jwt no longer has don't linger.
if ( is_dir( 'vendor-prefixed/firebase' ) ) {
	$files = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( 'vendor-prefixed/firebase', FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::CHILD_FIRST
	);
	foreach ( $files as $file ) {
		$file->isDir() ? rmdir( $file->getPathname() ) : unlink( $file->getPathname() );
	}
	rmdir( 'vendor-prefixed/firebase' );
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
