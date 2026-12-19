<?php
/**
 * Builds the distributable plugin zip.
 *
 * Usage: php bin/build-zip.php
 *
 * Reads .distignore for exclusions and writes
 * dist/woo-ai-copilot-<version>.zip with a top-level woo-ai-copilot/
 * directory, as expected by the WordPress plugin installer.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$root = dirname( __DIR__ );

/**
 * Fail with a readable message.
 */
function wac_zip_fail( string $message ): never {
	fwrite( STDERR, 'Build failed: ' . $message . PHP_EOL );
	exit( 1 );
}

/**
 * Read the plugin version from the main plugin file header.
 */
function wac_plugin_version( string $plugin_file ): string {
	$contents = (string) file_get_contents( $plugin_file );
	if ( ! preg_match( '/^\s*\*?\s*Version:\s*([0-9][0-9A-Za-z.\-]*)\s*$/m', $contents, $matches ) ) {
		wac_zip_fail( 'Could not read the Version header from ' . $plugin_file );
	}
	return $matches[1];
}

/**
 * Parse .distignore into pattern descriptors.
 *
 * @return array<int, array{pattern:string, dir_only:bool, has_slash:bool}>
 */
function wac_parse_distignore( string $file ): array {
	if ( ! is_file( $file ) ) {
		wac_zip_fail( '.distignore is missing.' );
	}
	$patterns = array();
	foreach ( file( $file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) ?: array() as $line ) {
		$line = trim( $line );
		if ( '' === $line || str_starts_with( $line, '#' ) ) {
			continue;
		}
		$dir_only = str_ends_with( $line, '/' );
		$pattern  = rtrim( $line, '/' );
		if ( '' === $pattern ) {
			continue;
		}
		$patterns[] = array(
			'pattern'   => $pattern,
			'dir_only'  => $dir_only,
			'has_slash' => str_contains( $pattern, '/' ),
		);
	}
	return $patterns;
}

/**
 * Whether a relative path is excluded by the parsed patterns.
 *
 * @param array<int, array{pattern:string, dir_only:bool, has_slash:bool}> $patterns Patterns.
 */
function wac_is_ignored( string $relative, bool $is_dir, array $patterns ): bool {
	$relative = trim( str_replace( '\\', '/', $relative ), '/' );
	if ( '' === $relative ) {
		return false;
	}
	$segments = explode( '/', $relative );
	foreach ( $patterns as $entry ) {
		if ( $entry['dir_only'] && ! $is_dir ) {
			continue;
		}
		$pattern = $entry['pattern'];
		if ( $entry['has_slash'] ) {
			if ( $relative === $pattern || str_starts_with( $relative, $pattern . '/' ) || fnmatch( $pattern, $relative, FNM_PATHNAME ) ) {
				return true;
			}
			continue;
		}
		foreach ( $segments as $segment ) {
			if ( fnmatch( $pattern, $segment ) ) {
				return true;
			}
		}
	}
	return false;
}

$version   = wac_plugin_version( $root . '/woo-ai-copilot.php' );
$dist_dir  = $root . '/dist';
$zip_path  = $dist_dir . '/woo-ai-copilot-' . $version . '.zip';
$build_dir = 'woo-ai-copilot';

$required = array(
	'woo-ai-copilot.php',
	'uninstall.php',
	'readme.txt',
	'LICENSE',
	'languages/woo-ai-copilot.pot',
	'assets/admin/build/index.js',
	'assets/admin/build/index.css',
	'assets/admin/build/index.asset.php',
);
foreach ( $required as $file ) {
	if ( ! is_file( $root . '/' . $file ) ) {
		wac_zip_fail( 'Missing required file: ' . $file . '. Run pnpm build and php bin/make-pot.php first.' );
	}
}
if ( filesize( $root . '/languages/woo-ai-copilot.pot' ) < 10000 ) {
	wac_zip_fail( 'languages/woo-ai-copilot.pot looks like a stub. Run php bin/make-pot.php.' );
}

if ( ! class_exists( 'ZipArchive' ) ) {
	wac_zip_fail( 'The PHP zip extension is not enabled.' );
}
if ( ! is_dir( $dist_dir ) && ! mkdir( $dist_dir, 0755, true ) ) {
	wac_zip_fail( 'Could not create dist/.' );
}
if ( is_file( $zip_path ) && ! unlink( $zip_path ) ) {
	wac_zip_fail( 'Could not replace ' . $zip_path );
}

$zip = new ZipArchive();
if ( true !== $zip->open( $zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
	wac_zip_fail( 'Could not create ' . $zip_path );
}

$patterns = wac_parse_distignore( $root . '/.distignore' );
$files    = array();
$iterator = new RecursiveIteratorIterator(
	new RecursiveCallbackFilterIterator(
		new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ),
		static function ( SplFileInfo $file ) use ( $root, $patterns ): bool {
			$relative = ltrim( str_replace( '\\', '/', substr( $file->getPathname(), strlen( $root ) ) ), '/' );
			return ! wac_is_ignored( $relative, $file->isDir(), $patterns );
		}
	)
);

foreach ( $iterator as $file ) {
	if ( ! $file->isFile() ) {
		continue;
	}
	$path     = $file->getPathname();
	$relative = ltrim( str_replace( '\\', '/', substr( $path, strlen( $root ) ) ), '/' );
	if ( wac_is_ignored( $relative, false, $patterns ) ) {
		continue;
	}
	$local = $build_dir . '/' . $relative;
	if ( ! $zip->addFile( $path, $local ) ) {
		wac_zip_fail( 'Could not add ' . $relative . ' to the zip.' );
	}
	$files[] = $local;
}

if ( ! $zip->close() ) {
	wac_zip_fail( 'Could not finalize the zip archive.' );
}

$size = filesize( $zip_path );
printf(
	"Built %s\n%d files, %.1f KB\n",
	$zip_path,
	count( $files ),
	( $size ?: 0 ) / 1024
);
