<?php
/**
 * PSR-4 style autoloader.
 *
 * @package BrainlessITC\PdfInvoices
 */

namespace BrainlessITC\PdfInvoices;

defined( 'ABSPATH' ) || exit;

/**
 * Minimal PSR-4 autoloader for the plugin classes (Composer is only used for
 * the bundled PDF library). Add-ons can use it for their own namespace.
 */
final class Autoloader {

	/**
	 * Register a namespace prefix => base directory mapping.
	 *
	 * @param string $prefix   Namespace prefix, with trailing backslash.
	 * @param string $base_dir Base directory, with trailing slash.
	 */
	public static function register( $prefix, $base_dir ) {
		spl_autoload_register(
			static function ( $class_name ) use ( $prefix, $base_dir ) {
				$len = strlen( $prefix );
				if ( 0 !== strncmp( $prefix, $class_name, $len ) ) {
					return;
				}
				$file = $base_dir . str_replace( '\\', '/', substr( $class_name, $len ) ) . '.php';
				if ( is_readable( $file ) ) {
					require $file;
				}
			}
		);
	}
}
