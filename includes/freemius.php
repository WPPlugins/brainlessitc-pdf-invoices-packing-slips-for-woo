<?php
/**
 * Freemius SDK integration (opt-in usage insights + add-on listing).
 *
 * The free plugin carries no premium code. Freemius is only used to show the
 * opt-in screen and to list the separately sold add-on. Nothing is sent
 * without the site owner opting in (WordPress.org guideline 7).
 *
 * While the product ID is empty the SDK is not loaded at all, so the plugin
 * works fully without it.
 *
 * @package BrainlessITC\PdfInvoices
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'BITCPDF_FS_ID' ) ) {
	define( 'BITCPDF_FS_ID', '42162' );
}
if ( ! defined( 'BITCPDF_FS_PUBLIC_KEY' ) ) {
	define( 'BITCPDF_FS_PUBLIC_KEY', 'pk_a5c1f3551d3a056a5a1782f9ab864' );
}

if ( ! function_exists( 'bitcpdf_fs' ) ) {
	/**
	 * Freemius instance for the free plugin, or null when not configured.
	 *
	 * @return \Freemius|null
	 */
	function bitcpdf_fs() {
		global $bitcpdf_fs;

		if ( isset( $bitcpdf_fs ) ) {
			return $bitcpdf_fs;
		}

		$sdk = BITCPDF_PATH . 'vendor/freemius/wordpress-sdk/start.php';
		if ( '' === BITCPDF_FS_ID || '' === BITCPDF_FS_PUBLIC_KEY || ! is_readable( $sdk ) ) {
			$bitcpdf_fs = null;
			return $bitcpdf_fs;
		}

		require_once $sdk;

		$bitcpdf_fs = fs_dynamic_init(
			array(
				'id'             => BITCPDF_FS_ID,
				'slug'           => 'brainlessitc-pdf-invoices-packing-slips-for-woo',
				'type'           => 'plugin',
				'public_key'     => BITCPDF_FS_PUBLIC_KEY,
				'is_premium'     => false,
				'has_addons'     => true,
				'has_paid_plans' => false,
				'menu'           => array(
					'slug'       => 'bitcpdf-settings',
					'first-path' => 'admin.php?page=bitcpdf-settings',
					'account'    => true,
					'contact'    => false,
					'support'    => false,
					'parent'     => array(
						'slug' => 'woocommerce',
					),
				),
			)
		);

		return $bitcpdf_fs;
	}

	if ( bitcpdf_fs() ) {
		// Product icon on the SDK screens (local file, nothing is downloaded).
		bitcpdf_fs()->add_filter(
			'plugin_icon',
			static function () {
				return BITCPDF_PATH . 'assets/images/icon.png';
			}
		);

		// Data cleanup on uninstall (replaces uninstall.php, which the SDK does not allow).
		bitcpdf_fs()->add_action( 'after_uninstall', 'bitcpdf_uninstall_cleanup' );

		// Signal the SDK has been initiated (add-ons wait for this).
		do_action( 'bitcpdf_fs_loaded' );
	}
}
