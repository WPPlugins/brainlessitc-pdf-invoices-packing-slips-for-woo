<?php
/**
 * Temporary PDF files (email attachments) and the font cache directory.
 *
 * @package BrainlessITC\PdfInvoices
 */

namespace BrainlessITC\PdfInvoices;

defined( 'ABSPATH' ) || exit;

/**
 * Generated PDFs are not stored. For email attachments a PDF is written to
 * `uploads/bitcpdf/tmp/<random 24 chars>/<file>.pdf`, which is protected from
 * web access (deny rules + no directory listing + unguessable folder) and
 * deleted right after the email was sent, at the end of the request at the
 * latest, and by an hourly clean-up job as a safety net.
 */
final class Temp_Files {

	/**
	 * Permissions of the files we write (explicit: the FS_CHMOD_* constants are
	 * not defined on the front end or in cron).
	 */
	const FILE_MODE = 0644;

	/**
	 * Files created in this request.
	 *
	 * @var string[]
	 */
	private static $files = array();

	/**
	 * Whether the shutdown clean-up is registered.
	 *
	 * @var bool
	 */
	private static $shutdown_registered = false;

	/**
	 * Base directory (uploads/bitcpdf).
	 *
	 * @return string
	 */
	public static function base_dir() {
		$uploads = wp_upload_dir( null, false );
		return trailingslashit( $uploads['basedir'] ) . 'bitcpdf';
	}

	/**
	 * Temporary files directory.
	 *
	 * @return string
	 */
	public static function tmp_dir() {
		return self::base_dir() . '/tmp';
	}

	/**
	 * Font cache directory used by the PDF library.
	 *
	 * @return string
	 */
	public static function font_cache_dir() {
		return self::base_dir() . '/fonts';
	}

	/**
	 * Filesystem (direct access; these are our own files in uploads).
	 *
	 * @return \WP_Filesystem_Direct
	 */
	public static function fs() {
		static $fs = null;
		if ( null === $fs ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
			$fs = new \WP_Filesystem_Direct( null );
		}
		return $fs;
	}

	/**
	 * Create the directories with access protection files.
	 *
	 * @return bool
	 */
	public static function protect_dirs() {
		$fs = self::fs();
		foreach ( array( self::base_dir(), self::tmp_dir(), self::font_cache_dir() ) as $dir ) {
			if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
				return false;
			}
			if ( ! $fs->exists( $dir . '/index.php' ) ) {
				$fs->put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n", self::FILE_MODE );
			}
			if ( ! $fs->exists( $dir . '/.htaccess' ) ) {
				$fs->put_contents( $dir . '/.htaccess', "Options -Indexes\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n", self::FILE_MODE );
			}
			if ( ! $fs->exists( $dir . '/web.config' ) ) {
				$fs->put_contents( $dir . '/web.config', "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n", self::FILE_MODE );
			}
		}
		return true;
	}

	/**
	 * Write a PDF to a new private temporary file.
	 *
	 * @param string $filename File name (sanitized here).
	 * @param string $contents PDF data.
	 * @return string|\WP_Error Absolute path.
	 */
	public static function write( $filename, $contents ) {
		if ( ! self::protect_dirs() ) {
			return new \WP_Error( 'bitcpdf_tmp', __( 'The temporary folder for PDF files could not be created. Check the permissions of the uploads folder.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) );
		}

		$dir = self::tmp_dir() . '/' . wp_generate_password( 24, false, false );
		if ( ! wp_mkdir_p( $dir ) ) {
			return new \WP_Error( 'bitcpdf_tmp', __( 'The temporary folder for PDF files could not be created.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) );
		}

		$filename = sanitize_file_name( $filename );
		if ( '' === $filename || '.pdf' !== strtolower( substr( $filename, -4 ) ) ) {
			$filename .= '.pdf';
		}
		$path = $dir . '/' . $filename;

		if ( ! self::fs()->put_contents( $path, $contents, self::FILE_MODE ) ) {
			return new \WP_Error( 'bitcpdf_tmp', __( 'The PDF file could not be written.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) );
		}

		self::$files[] = $path;
		if ( ! self::$shutdown_registered ) {
			self::$shutdown_registered = true;
			// A PHP shutdown function also runs after WooCommerce's deferred emails (sent on the "shutdown" action).
			register_shutdown_function( array( __CLASS__, 'delete_request_files' ) );
		}
		return $path;
	}

	/**
	 * Delete one temporary file (and its folder) if it is one of ours.
	 *
	 * @param string $path Absolute path.
	 */
	public static function delete( $path ) {
		$tmp  = wp_normalize_path( self::tmp_dir() ) . '/';
		$path = wp_normalize_path( (string) $path );
		// Only files inside our tmp folder, never anything else (no traversal).
		if ( 0 !== strpos( $path, $tmp ) || false !== strpos( $path, '..' ) ) {
			return;
		}
		$fs = self::fs();
		if ( $fs->exists( $path ) ) {
			$fs->delete( $path );
		}
		$dir = dirname( $path );
		if ( wp_normalize_path( $dir ) . '/' !== $tmp && is_dir( $dir ) ) {
			$fs->rmdir( $dir, true );
		}
		self::$files = array_values( array_diff( self::$files, array( $path ) ) );
	}

	/**
	 * Delete every file created in this request.
	 */
	public static function delete_request_files() {
		foreach ( self::$files as $path ) {
			self::delete( $path );
		}
	}

	/**
	 * Files created in this request.
	 *
	 * @return string[]
	 */
	public static function request_files() {
		return self::$files;
	}

	/**
	 * Hourly job: remove left-overs older than one hour.
	 */
	public static function cleanup_old() {
		$tmp = self::tmp_dir();
		if ( ! is_dir( $tmp ) ) {
			return;
		}
		$fs    = self::fs();
		$limit = time() - HOUR_IN_SECONDS;
		foreach ( (array) $fs->dirlist( $tmp, false ) as $name => $info ) {
			if ( 'd' !== $info['type'] || ! preg_match( '/^[A-Za-z0-9]{24}$/', $name ) ) {
				continue;
			}
			if ( (int) $info['lastmodunix'] < $limit ) {
				$fs->rmdir( $tmp . '/' . $name, true );
			}
		}
	}
}
