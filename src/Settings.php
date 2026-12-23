<?php
/**
 * Settings schema, defaults, access and sanitizing.
 *
 * @package BrainlessITC\PdfInvoices
 */

namespace BrainlessITC\PdfInvoices;

defined( 'ABSPATH' ) || exit;

/**
 * All settings live in one option (`bitcpdf_settings`). Every field is
 * declared in {@see Settings::fields()} with its tab, type and default, and is
 * sanitized and validated by type when saved.
 */
final class Settings {

	const OPTION = 'bitcpdf_settings';

	/**
	 * Request cache of the merged settings.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Settings tabs.
	 *
	 * @return array<string,string>
	 */
	public static function tabs() {
		$tabs = array(
			'general'  => __( 'General', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
			'store'    => __( 'Store Details', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
			'invoice'  => __( 'Invoice', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
			'slip'     => __( 'Packing Slip', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
			'email'    => __( 'Email', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
			'advanced' => __( 'Advanced', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
		);

		/**
		 * Filter the settings tabs (add-ons can add their own tab).
		 *
		 * @param array<string,string> $tabs Tab key => label.
		 */
		return apply_filters( 'bitcpdf_settings_tabs', $tabs );
	}

	/**
	 * Field definitions.
	 *
	 * @return array<string,array>
	 */
	public static function fields() {
		$fields = array(
			// General.
			'paper_size'                => array(
				'tab'     => 'general',
				'type'    => 'select',
				'label'   => __( 'Paper size', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => 'a4',
				'options' => array(
					'a4'     => __( 'A4', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
					'letter' => __( 'US Letter', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				),
			),
			'output_mode'               => array(
				'tab'     => 'general',
				'type'    => 'select',
				'label'   => __( 'Open PDFs', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => 'inline',
				'options' => array(
					'inline'   => __( 'In the browser (easy printing)', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
					'download' => __( 'As a file download', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				),
			),
			'font'                      => array(
				'tab'     => 'general',
				'type'    => 'select',
				'label'   => __( 'Font', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => 'dejavu',
				'options' => array(
					'dejavu'    => __( 'DejaVu Sans – supports most languages (recommended)', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
					'helvetica' => __( 'Helvetica – smaller files, Western European characters only', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				),
			),
			'accent_color'              => array(
				'tab'     => 'general',
				'type'    => 'color',
				'label'   => __( 'Accent color', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => '#1f4e79',
			),
			'customer_downloads'        => array(
				'tab'     => 'general',
				'type'    => 'checkbox',
				'label'   => __( 'Customer downloads', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'cb_text' => __( 'Show a "Download invoice" button in My Account once an invoice has been issued', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => 'yes',
			),
			'guest_downloads'           => array(
				'tab'     => 'general',
				'type'    => 'checkbox',
				'label'   => __( 'Guest downloads', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'cb_text' => __( 'Show the invoice link on the order received page and the order tracking result', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'desc'    => __( 'Guests get a signed link that only works for that order and expires. Order IDs alone never give access.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => 'yes',
			),
			'guest_link_hours'          => array(
				'tab'     => 'general',
				'type'    => 'number',
				'label'   => __( 'Guest link lifetime (hours)', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => 72,
				'min'     => 1,
				'max'     => 720,
			),

			// Store details.
			'logo_id'                   => array(
				'tab'     => 'store',
				'type'    => 'media',
				'label'   => __( 'Logo', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'desc'    => __( 'PNG or JPEG from the Media Library. Shown on invoices and packing slips.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => 0,
			),
			'logo_height'               => array(
				'tab'     => 'store',
				'type'    => 'number',
				'label'   => __( 'Logo height (px)', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => 60,
				'min'     => 20,
				'max'     => 200,
			),
			'store_name'                => array(
				'tab'     => 'store',
				'type'    => 'text',
				'label'   => __( 'Store name', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => '',
				'desc'    => __( 'Leave empty to use the site title.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
			),
			'store_address'             => array(
				'tab'     => 'store',
				'type'    => 'textarea',
				'label'   => __( 'Address', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => '',
				'desc'    => __( 'Leave empty to use the store address from WooCommerce > Settings > General.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
			),
			'store_email'               => array(
				'tab'     => 'store',
				'type'    => 'email',
				'label'   => __( 'Email', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => '',
			),
			'store_phone'               => array(
				'tab'     => 'store',
				'type'    => 'text',
				'label'   => __( 'Phone', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => '',
			),
			'store_website'             => array(
				'tab'     => 'store',
				'type'    => 'url',
				'label'   => __( 'Website', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => '',
			),
			'store_tax_label'           => array(
				'tab'     => 'store',
				'type'    => 'text',
				'label'   => __( 'Tax ID label', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => __( 'VAT ID', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
			),
			'store_tax_id'              => array(
				'tab'     => 'store',
				'type'    => 'text',
				'label'   => __( 'Tax / VAT ID', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => '',
			),
			'store_extra'               => array(
				'tab'     => 'store',
				'type'    => 'textarea',
				'label'   => __( 'Extra details', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'desc'    => __( 'For example a company registration number or bank details.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => '',
			),

			// Invoice.
			'invoice_template'          => array(
				'tab'     => 'invoice',
				'type'    => 'select',
				'label'   => __( 'Template', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => 'classic',
				'options' => array(), // Filled from Templates::invoice_templates().
			),
			'invoice_title'             => array(
				'tab'     => 'invoice',
				'type'    => 'text',
				'label'   => __( 'Document title', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => __( 'Invoice', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
			),
			'number_prefix'             => array(
				'tab'     => 'invoice',
				'type'    => 'number_part',
				'label'   => __( 'Number prefix', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'desc'    => __( 'Placeholders: {Y} year, {y} two-digit year, {m} month, {d} day of the invoice date.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => 'INV-',
			),
			'number_suffix'             => array(
				'tab'     => 'invoice',
				'type'    => 'number_part',
				'label'   => __( 'Number suffix', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => '',
			),
			'number_padding'            => array(
				'tab'     => 'invoice',
				'type'    => 'number',
				'label'   => __( 'Minimum digits', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'desc'    => __( 'Pads the number with zeros, for example 4 gives 0001.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => 4,
				'min'     => 0,
				'max'     => 12,
			),
			'next_number'               => array(
				'tab'     => 'invoice',
				'type'    => 'next_number',
				'label'   => __( 'Next invoice number', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => '',
			),
			'date_format'               => array(
				'tab'     => 'invoice',
				'type'    => 'date_format',
				'label'   => __( 'Date format', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'desc'    => __( 'Leave empty to use the WordPress date format. Uses PHP date characters, for example d/m/Y.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => '',
			),
			'tax_display'               => array(
				'tab'     => 'invoice',
				'type'    => 'select',
				'label'   => __( 'Item prices', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'desc'    => __( 'Excluding tax adds a tax column; taxes are always listed in the totals.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => 'excl',
				'options' => array(
					'excl' => __( 'Excluding tax', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
					'incl' => __( 'Including tax', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				),
			),
			'show_shipping_address'     => array(
				'tab'     => 'invoice',
				'type'    => 'checkbox',
				'label'   => __( 'Show on the invoice', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'cb_text' => __( 'Shipping address (when the order has one)', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => 'yes',
			),
			'show_email'                => array(
				'tab'     => 'invoice',
				'type'    => 'checkbox',
				'label'   => '',
				'cb_text' => __( 'Customer email address', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => 'yes',
			),
			'show_phone'                => array(
				'tab'     => 'invoice',
				'type'    => 'checkbox',
				'label'   => '',
				'cb_text' => __( 'Customer phone number', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => 'yes',
			),
			'show_sku'                  => array(
				'tab'     => 'invoice',
				'type'    => 'checkbox',
				'label'   => '',
				'cb_text' => __( 'Product SKU', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => 'yes',
			),
			'show_item_meta'            => array(
				'tab'     => 'invoice',
				'type'    => 'checkbox',
				'label'   => '',
				'cb_text' => __( 'Variation details and item meta', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => 'yes',
			),
			'show_payment_method'       => array(
				'tab'     => 'invoice',
				'type'    => 'checkbox',
				'label'   => '',
				'cb_text' => __( 'Payment method', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => 'yes',
			),
			'show_shipping_method'      => array(
				'tab'     => 'invoice',
				'type'    => 'checkbox',
				'label'   => '',
				'cb_text' => __( 'Shipping method', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => 'yes',
			),
			'show_customer_note'        => array(
				'tab'     => 'invoice',
				'type'    => 'checkbox',
				'label'   => '',
				'cb_text' => __( 'Customer note', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => 'yes',
			),
			'show_refunds'              => array(
				'tab'     => 'invoice',
				'type'    => 'checkbox',
				'label'   => '',
				'cb_text' => __( 'Refunds (listed below the original total, which stays unchanged)', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => 'yes',
			),
			'invoice_notes'             => array(
				'tab'     => 'invoice',
				'type'    => 'textarea',
				'label'   => __( 'Notes / terms', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'desc'    => __( 'Printed below the totals, for example payment terms. Plain text.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => '',
			),
			'invoice_footer'            => array(
				'tab'     => 'invoice',
				'type'    => 'textarea',
				'label'   => __( 'Footer', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'desc'    => __( 'Printed at the bottom of every page. Plain text.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => '',
			),

			// Packing slip.
			'slip_title'                => array(
				'tab'     => 'slip',
				'type'    => 'text',
				'label'   => __( 'Document title', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => __( 'Packing Slip', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
			),
			'slip_show_billing'         => array(
				'tab'     => 'slip',
				'type'    => 'checkbox',
				'label'   => __( 'Show on the packing slip', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'cb_text' => __( 'Billing address', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => 'no',
			),
			'slip_show_email'           => array(
				'tab'     => 'slip',
				'type'    => 'checkbox',
				'label'   => '',
				'cb_text' => __( 'Customer email address', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => 'no',
			),
			'slip_show_phone'           => array(
				'tab'     => 'slip',
				'type'    => 'checkbox',
				'label'   => '',
				'cb_text' => __( 'Customer phone number', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => 'yes',
			),
			'slip_show_sku'             => array(
				'tab'     => 'slip',
				'type'    => 'checkbox',
				'label'   => '',
				'cb_text' => __( 'Product SKU', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => 'yes',
			),
			'slip_show_item_meta'       => array(
				'tab'     => 'slip',
				'type'    => 'checkbox',
				'label'   => '',
				'cb_text' => __( 'Variation details and item meta', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => 'yes',
			),
			'slip_show_weight'          => array(
				'tab'     => 'slip',
				'type'    => 'checkbox',
				'label'   => '',
				'cb_text' => __( 'Product weight', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => 'no',
			),
			'slip_show_shipping_method' => array(
				'tab'     => 'slip',
				'type'    => 'checkbox',
				'label'   => '',
				'cb_text' => __( 'Shipping method', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => 'yes',
			),
			'slip_show_customer_note'   => array(
				'tab'     => 'slip',
				'type'    => 'checkbox',
				'label'   => '',
				'cb_text' => __( 'Customer note', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => 'yes',
			),
			'slip_footer'               => array(
				'tab'     => 'slip',
				'type'    => 'textarea',
				'label'   => __( 'Footer', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'desc'    => __( 'Printed at the bottom of every page. Plain text.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => '',
			),

			// Email & automation.
			'auto_issue'                => array(
				'tab'     => 'email',
				'type'    => 'checkbox',
				'label'   => __( 'Automatic invoices', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'cb_text' => __( 'Issue the invoice automatically when an order reaches one of the statuses below', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => 'yes',
			),
			'auto_statuses'             => array(
				'tab'     => 'email',
				'type'    => 'statuses',
				'label'   => __( 'Issue automatically on', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => array( 'processing', 'completed' ),
			),
			'allowed_statuses'          => array(
				'tab'     => 'email',
				'type'    => 'statuses',
				'label'   => __( 'Invoices allowed for', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'desc'    => __( 'An invoice number is only ever issued for orders with one of these statuses (automatically, by email or by an admin). Failed and cancelled orders are excluded unless you add them here.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => array( 'processing', 'completed', 'on-hold', 'refunded' ),
			),
			'invoice_emails'            => array(
				'tab'     => 'email',
				'type'    => 'emails',
				'label'   => __( 'Attach the invoice to', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'desc'    => __( 'The invoice is only attached when the order status allows an invoice. If the order has no invoice yet, it is issued when the email is sent (once; later emails reuse the same number).', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => array( 'customer_processing_order', 'customer_completed_order', 'customer_invoice' ),
			),
			'slip_emails'               => array(
				'tab'     => 'email',
				'type'    => 'emails',
				'label'   => __( 'Attach the packing slip to', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => array(),
			),

			// Advanced.
			'debug_log'                 => array(
				'tab'     => 'advanced',
				'type'    => 'checkbox',
				'label'   => __( 'Debug log', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'cb_text' => __( 'Log document generation to WooCommerce > Status > Logs (no customer data is logged)', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => 'no',
			),
			'delete_data'               => array(
				'tab'     => 'advanced',
				'type'    => 'checkbox',
				'label'   => __( 'Delete all data on uninstall', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'cb_text' => __( 'Delete settings, the invoice register and invoice numbers stored on orders when the plugin is deleted', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'desc'    => __( 'Keep this off unless you are sure: invoice numbers are accounting records and cannot be restored.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'default' => 'no',
			),
		);

		/**
		 * Filter the settings fields (add-ons can add fields to their own tab).
		 *
		 * @param array<string,array> $fields Fields.
		 */
		return apply_filters( 'bitcpdf_settings_fields', $fields );
	}

	/**
	 * Default values.
	 *
	 * @return array
	 */
	public static function defaults() {
		$defaults = array();
		foreach ( self::fields() as $key => $field ) {
			if ( 'next_number' === $field['type'] ) {
				continue;
			}
			$defaults[ $key ] = $field['default'];
		}
		return $defaults;
	}

	/**
	 * All settings (stored values merged over the defaults).
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			self::$cache = array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
		}

		/**
		 * Filter the effective settings.
		 *
		 * @param array $settings Settings.
		 */
		return apply_filters( 'bitcpdf_settings', self::$cache );
	}

	/**
	 * One setting.
	 *
	 * @param string $key     Key.
	 * @param mixed  $fallback Fallback.
	 * @return mixed
	 */
	public static function get( $key, $fallback = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	/**
	 * Whether a checkbox setting is on.
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public static function enabled( $key ) {
		return 'yes' === self::get( $key );
	}

	/**
	 * Clear the request cache (after saving).
	 */
	public static function flush() {
		self::$cache = null;
	}

	/**
	 * Order status choices (keys without the wc- prefix).
	 *
	 * @return array<string,string>
	 */
	public static function status_options() {
		$options = array();
		foreach ( wc_get_order_statuses() as $key => $label ) {
			$status             = ( 'wc-' === substr( $key, 0, 3 ) ) ? substr( $key, 3 ) : $key;
			$options[ $status ] = $label;
		}
		unset( $options['checkout-draft'] );
		return $options;
	}

	/**
	 * Email choices: WooCommerce emails that are sent for an order.
	 *
	 * @return array<string,string>
	 */
	public static function email_options() {
		$options = array();
		if ( ! function_exists( 'WC' ) || ! WC()->mailer() ) {
			return $options;
		}
		$skip = array( 'customer_reset_password', 'customer_new_account', 'customer_new_account_activation', 'customer_stock_notification', 'customer_stock_notification_verify', 'customer_stock_notification_verified' );
		foreach ( WC()->mailer()->get_emails() as $email ) {
			if ( ! $email instanceof \WC_Email || in_array( $email->id, $skip, true ) ) {
				continue;
			}
			$who                   = $email->is_customer_email() ? __( 'customer', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) : __( 'admin', 'brainlessitc-pdf-invoices-packing-slips-for-woo' );
			$options[ $email->id ] = sprintf( '%s (%s)', $email->get_title(), $who );
		}

		/**
		 * Filter the emails offered for attachments.
		 *
		 * @param array<string,string> $options Email id => label.
		 */
		return apply_filters( 'bitcpdf_email_options', $options );
	}

	/**
	 * Sanitize the posted settings of one tab and merge them into the stored settings.
	 *
	 * Registered as the sanitize callback of the option (Settings API), so the
	 * input never comes from $_POST in our code. Unknown keys are dropped.
	 *
	 * @param mixed $input Raw option value submitted through options.php.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$current = get_option( self::OPTION, array() );
		$current = array_merge( self::defaults(), is_array( $current ) ? $current : array() );

		// Called without our form (e.g. update_option() by code): only keep known keys.
		if ( ! is_array( $input ) ) {
			return $current;
		}
		if ( ! isset( $input['_tab'] ) ) {
			$clean = $current;
			foreach ( self::fields() as $key => $field ) {
				if ( array_key_exists( $key, $input ) && 'next_number' !== $field['type'] ) {
					$clean[ $key ] = self::sanitize_field( $field, $input[ $key ], $key );
				}
			}
			return $clean;
		}

		$tab   = sanitize_key( $input['_tab'] );
		$clean = $current;
		foreach ( self::fields() as $key => $field ) {
			if ( $field['tab'] !== $tab ) {
				continue;
			}
			$value = array_key_exists( $key, $input ) ? $input[ $key ] : null;
			if ( 'next_number' === $field['type'] ) {
				self::save_next_number( $value );
				continue;
			}
			$clean[ $key ] = self::sanitize_field( $field, $value, $key );
		}

		self::flush();
		return $clean;
	}

	/**
	 * Sanitize and validate one field value.
	 *
	 * @param array  $field Field definition.
	 * @param mixed  $value Raw value (null when the field was not posted).
	 * @param string $key   Field key.
	 * @return mixed
	 */
	public static function sanitize_field( $field, $value, $key ) {
		switch ( $field['type'] ) {
			case 'checkbox':
				return ( 'yes' === $value || '1' === $value || true === $value ) ? 'yes' : 'no';

			case 'select':
				$value   = is_scalar( $value ) ? sanitize_key( (string) $value ) : '';
				$options = 'invoice_template' === $key ? Templates::invoice_template_options() : $field['options'];
				return array_key_exists( $value, $options ) ? $value : $field['default'];

			case 'number':
				$value = is_numeric( $value ) ? (int) $value : (int) $field['default'];
				return max( (int) $field['min'], min( (int) $field['max'], $value ) );

			case 'media':
				$value = absint( is_scalar( $value ) ? $value : 0 );
				return ( $value && wp_attachment_is_image( $value ) ) ? $value : 0;

			case 'color':
				$value = is_scalar( $value ) ? sanitize_hex_color( (string) $value ) : '';
				return $value ? $value : $field['default'];

			case 'email':
				return is_scalar( $value ) ? sanitize_email( (string) $value ) : '';

			case 'url':
				return is_scalar( $value ) ? esc_url_raw( trim( (string) $value ), array( 'http', 'https' ) ) : '';

			case 'textarea':
				return is_scalar( $value ) ? mb_substr( sanitize_textarea_field( (string) $value ), 0, 2000 ) : '';

			case 'number_part':
				// Letters, digits, spaces, - _ / . # and the date placeholders.
				$value = is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
				$value = preg_replace( '/[^\p{L}\p{N} \-_\/\.#{}]/u', '', $value );
				return mb_substr( (string) $value, 0, 40 );

			case 'date_format':
				$value = is_scalar( $value ) ? trim( sanitize_text_field( (string) $value ) ) : '';
				// Only PHP date characters and common separators.
				$value = preg_replace( '/[^dDjlNSwzWFmMntLoYyaABgGhHisuveITPOZcrU \-\/\.,:]/', '', $value );
				return mb_substr( (string) $value, 0, 30 );

			case 'statuses':
				$value = is_array( $value ) ? array_map( 'sanitize_key', $value ) : array();
				return array_values( array_intersect( $value, array_keys( self::status_options() ) ) );

			case 'emails':
				$value = is_array( $value ) ? array_map( 'sanitize_key', $value ) : array();
				$valid = array_keys( self::email_options() );
				return empty( $valid ) ? $value : array_values( array_intersect( $value, $valid ) );

			case 'text':
			default:
				$value = is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
				return mb_substr( $value, 0, 200 );
		}
	}

	/**
	 * Apply a new "next invoice number" (validated against the issued numbers).
	 *
	 * @param mixed $value Posted value.
	 */
	private static function save_next_number( $value ) {
		if ( null === $value || '' === $value || ! is_scalar( $value ) ) {
			return;
		}
		$value = trim( (string) $value );
		if ( ! ctype_digit( $value ) || (int) $value < 1 ) {
			add_settings_error( self::OPTION, 'bitcpdf_next_number', __( 'The next invoice number must be a whole number of 1 or more.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) );
			return;
		}

		$numbering = Plugin::instance()->numbering();
		$series    = Documents\Invoice::current_series();
		$next      = (int) $value;
		if ( $next === $numbering->peek_next( $series ) ) {
			return;
		}

		$result = $numbering->set_next( $series, $next );
		if ( is_wp_error( $result ) ) {
			add_settings_error( self::OPTION, 'bitcpdf_next_number', $result->get_error_message() );
		}
	}
}
