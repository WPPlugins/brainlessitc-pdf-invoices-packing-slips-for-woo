<?php
/**
 * Plugin Name:          PDF Invoices, Packing Slips & Delivery Notes for WooCommerce – BrainlessITC
 * Plugin URI:           https://brainlessitc.github.io/wpplugins/brainlessitc-pdf-invoices-packing-slips-for-woo/
 * Description:          Create PDF invoices and packing slips for WooCommerce orders: safe sequential invoice numbers, email attachments, bulk printing and secure customer downloads.
 * Version:              1.0.0
 * Author:               BrainlessITC
 * Author URI:           https://brainlessitc.github.io/
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          brainlessitc-pdf-invoices-packing-slips-for-woo
 * Domain Path:          /languages
 * Requires at least:    6.4
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 8.0
 * WC tested up to:      11.1
 *
 * @package BrainlessITC\PdfInvoices
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'BITCPDF_VERSION' ) ) {
	return;
}

define( 'BITCPDF_VERSION', '1.0.0' );
define( 'BITCPDF_DB_VERSION', '1.0.0' );
define( 'BITCPDF_FILE', __FILE__ );
define( 'BITCPDF_PATH', plugin_dir_path( __FILE__ ) );
define( 'BITCPDF_URL', plugin_dir_url( __FILE__ ) );
define( 'BITCPDF_BASENAME', plugin_basename( __FILE__ ) );
define( 'BITCPDF_SLUG', 'brainlessitc-pdf-invoices-packing-slips-for-woo' );
define( 'BITCPDF_MIN_PHP', '7.4' );
define( 'BITCPDF_MIN_WC', '8.0' );

if ( version_compare( PHP_VERSION, BITCPDF_MIN_PHP, '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>';
			/* translators: 1: required PHP version, 2: current PHP version. */
			echo esc_html( sprintf( __( 'BrainlessITC PDF Invoices & Packing Slips requires PHP %1$s or newer. You are running PHP %2$s.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ), BITCPDF_MIN_PHP, PHP_VERSION ) );
			echo '</p></div>';
		}
	);
	return;
}

require_once BITCPDF_PATH . 'src/Autoloader.php';
\BrainlessITC\PdfInvoices\Autoloader::register( 'BrainlessITC\\PdfInvoices\\', BITCPDF_PATH . 'src/' );

require_once BITCPDF_PATH . 'includes/functions.php';
require_once BITCPDF_PATH . 'includes/cleanup.php';
require_once BITCPDF_PATH . 'includes/freemius.php';

register_activation_hook( __FILE__, array( '\BrainlessITC\PdfInvoices\Installer', 'activate' ) );
register_activation_hook( __FILE__, 'bitcpdf_register_uninstall_fallback' );
register_deactivation_hook( __FILE__, array( '\BrainlessITC\PdfInvoices\Installer', 'deactivate' ) );

/**
 * Without the Freemius SDK (which registers its own uninstall hook and then
 * runs our cleanup), register the cleanup with WordPress directly.
 */
function bitcpdf_register_uninstall_fallback() {
	if ( ! bitcpdf_fs() ) {
		register_uninstall_hook( __FILE__, 'bitcpdf_uninstall_cleanup' );
	}
}

// The plugin only uses the WooCommerce CRUD API for orders, so it works with
// High-Performance Order Storage and with the legacy posts storage.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

add_action( 'plugins_loaded', array( '\BrainlessITC\PdfInvoices\Plugin', 'boot' ), 20 );
