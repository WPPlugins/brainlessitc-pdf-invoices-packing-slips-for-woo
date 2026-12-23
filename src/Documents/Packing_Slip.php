<?php
/**
 * Packing slip document.
 *
 * @package BrainlessITC\PdfInvoices
 */

namespace BrainlessITC\PdfInvoices\Documents;

use BrainlessITC\PdfInvoices\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Packing slip: shipping details and items, never prices or payment data.
 */
class Packing_Slip extends Document {

	const TYPE = 'packing-slip';

	/**
	 * Type key.
	 *
	 * @return string
	 */
	public function get_type() {
		return self::TYPE;
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function get_label() {
		return __( 'Packing Slip', 'brainlessitc-pdf-invoices-packing-slips-for-woo' );
	}

	/**
	 * Printed title.
	 *
	 * @param \WC_Abstract_Order $order Order.
	 * @return string
	 */
	public function get_title( $order ) {
		$title = (string) Settings::get( 'slip_title' );
		return '' !== $title ? $title : $this->get_label();
	}

	/**
	 * Template.
	 *
	 * @return string
	 */
	public function get_template() {
		return 'packing-slip/default.php';
	}

	/**
	 * CSS files.
	 *
	 * @return string[]
	 */
	public function get_css_files() {
		return array( BITCPDF_PATH . 'assets/pdf/base.css', BITCPDF_PATH . 'assets/pdf/packing-slip.css' );
	}

	/**
	 * Settings prefix for "show" flags.
	 *
	 * @return string
	 */
	public function get_settings_prefix() {
		return 'slip_';
	}

	/**
	 * Footer text.
	 *
	 * @return string
	 */
	public function get_footer_text() {
		return (string) Settings::get( 'slip_footer', '' );
	}

	/**
	 * Without a shipping address (e.g. virtual or local pickup orders) the
	 * billing address is used as the delivery address.
	 *
	 * @param \WC_Abstract_Order $order Order.
	 * @param array              $data  Data.
	 * @return array
	 */
	public function filter_data( $order, array $data ) {
		$data['delivery_address_html'] = $data['shipping_address_html'];
		if ( '' === $data['delivery_address_html'] && $order instanceof \WC_Order ) {
			$data['delivery_address_html'] = (string) $order->get_formatted_billing_address();
		}
		// A packing slip never shows prices, taxes or payment data.
		$data['totals']                  = array();
		$data['order']['payment_method'] = '';
		foreach ( $data['items'] as $i => $item ) {
			$data['items'][ $i ]['price_html'] = '';
			$data['items'][ $i ]['tax_html']   = '';
			$data['items'][ $i ]['total_html'] = '';
		}
		return $data;
	}

	/**
	 * Attach to these emails.
	 *
	 * @return string[]
	 */
	public function get_email_ids() {
		return (array) Settings::get( 'slip_emails', array() );
	}

	/**
	 * File name (no number: order number based).
	 *
	 * @param \WC_Abstract_Order $order Order.
	 * @return string
	 */
	public function get_filename( $order ) {
		$file = sanitize_file_name( sanitize_title( $this->get_label() ) . '-' . $order->get_order_number() . '.pdf' );
		/** This filter is documented in src/Documents/Document.php */
		return (string) apply_filters( 'bitcpdf_document_filename', $file, $order, $this );
	}
}
