<?php
/**
 * Main plugin class.
 *
 * @package BrainlessITC\PdfInvoices
 */

namespace BrainlessITC\PdfInvoices;

use BrainlessITC\PdfInvoices\Documents\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Wires all services. Nothing runs when WooCommerce is not active.
 */
final class Plugin {

	/**
	 * Instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Numbering service.
	 *
	 * @var Numbering
	 */
	private $numbering;

	/**
	 * PDF engine.
	 *
	 * @var Pdf_Engine
	 */
	private $engine;

	/**
	 * Generator.
	 *
	 * @var Generator
	 */
	private $generator;

	/**
	 * Document types.
	 *
	 * @var Registry
	 */
	private $documents;

	/**
	 * Singleton.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->numbering = new Numbering();
		$this->engine    = new Pdf_Engine();
		$this->generator = new Generator();
		$this->documents = new Registry();
	}

	/**
	 * Boot on plugins_loaded.
	 */
	public static function boot() {
		if ( ! class_exists( 'WooCommerce' ) || ! defined( 'WC_VERSION' ) || version_compare( WC_VERSION, BITCPDF_MIN_WC, '<' ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'woocommerce_notice' ) );
			return;
		}
		self::instance()->init();
	}

	/**
	 * Admin notice when WooCommerce is missing or too old.
	 */
	public static function woocommerce_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>';
		echo esc_html(
			sprintf(
				/* translators: %s: required WooCommerce version. */
				__( 'BrainlessITC PDF Invoices & Packing Slips needs WooCommerce %s or newer to be installed and active. It does nothing until then.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				BITCPDF_MIN_WC
			)
		);
		echo '</p></div>';
	}

	/**
	 * Register hooks.
	 */
	private function init() {
		Installer::maybe_upgrade();

		( new Automation() )->register();
		( new Emails\Attachments() )->register();
		( new Frontend\Customer_Downloads() )->register();
		( new Privacy() )->register();

		if ( is_admin() ) {
			( new Admin\Settings_Page() )->register();
			( new Admin\Order_Actions() )->register();
		}
		// Download handler (admin-post.php runs with is_admin() true, but keep it explicit).
		( new Admin\Download_Handler() )->register();

		add_action( 'bitcpdf_cleanup_temp', array( Temp_Files::class, 'cleanup_old' ) );
		add_action( 'init', array( $this, 'schedule_cleanup' ) );

		/**
		 * Fires when the plugin is loaded. Add-ons hook in here.
		 *
		 * @param Plugin $plugin Plugin.
		 */
		do_action( 'bitcpdf_loaded', $this );
	}

	/**
	 * Hourly clean-up of temporary files.
	 */
	public function schedule_cleanup() {
		if ( ! wp_next_scheduled( 'bitcpdf_cleanup_temp' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'bitcpdf_cleanup_temp' );
		}
	}

	/**
	 * Numbering service.
	 *
	 * @return Numbering
	 */
	public function numbering() {
		return $this->numbering;
	}

	/**
	 * PDF engine.
	 *
	 * @return Pdf_Engine
	 */
	public function engine() {
		return $this->engine;
	}

	/**
	 * Generator.
	 *
	 * @return Generator
	 */
	public function generator() {
		return $this->generator;
	}

	/**
	 * Document types.
	 *
	 * @return Registry
	 */
	public function documents() {
		return $this->documents;
	}
}
