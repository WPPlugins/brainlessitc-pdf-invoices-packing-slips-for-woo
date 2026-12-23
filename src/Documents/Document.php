<?php
/**
 * Base class of a PDF document type.
 *
 * @package BrainlessITC\PdfInvoices
 */

namespace BrainlessITC\PdfInvoices\Documents;

use BrainlessITC\PdfInvoices\Document_Record;
use BrainlessITC\PdfInvoices\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * A document type (invoice, packing slip, …).
 *
 * Add-ons register more types with the `bitcpdf_document_types` filter by
 * extending this class. The admin order screen, the orders list, bulk actions,
 * email attachments and customer downloads all work from the registered types.
 */
abstract class Document {

	/**
	 * Unique type key (lowercase, dashes).
	 *
	 * @return string
	 */
	abstract public function get_type();

	/**
	 * Human label (e.g. "Invoice").
	 *
	 * @return string
	 */
	abstract public function get_label();

	/**
	 * Template path (relative to templates/ or absolute).
	 *
	 * @return string
	 */
	abstract public function get_template();

	/**
	 * CSS files for the template.
	 *
	 * @return string[]
	 */
	abstract public function get_css_files();

	/**
	 * Title printed on the document.
	 *
	 * @param \WC_Abstract_Order $order Order.
	 * @return string
	 */
	public function get_title( $order ) {
		return $this->get_label();
	}

	/**
	 * Paper: null for the paper size setting, or an array( width, height ) in
	 * points (1/72 inch) for special formats such as labels.
	 *
	 * @return array|null
	 */
	public function get_paper() {
		return null;
	}

	/**
	 * Print "Page X of Y" on documents with more than one page.
	 *
	 * @return bool
	 */
	public function show_page_numbers() {
		return true;
	}

	/**
	 * Whether the document has a sequential number.
	 *
	 * @return bool
	 */
	public function is_numbered() {
		return false;
	}

	/**
	 * Whether this document applies to the given order object at all.
	 *
	 * @param mixed $order Order object.
	 * @return bool
	 */
	public function supports( $order ) {
		return $order instanceof \WC_Order;
	}

	/**
	 * Make the document ready to be generated in a context: issue its number
	 * when needed and allowed, or explain why it cannot be generated.
	 *
	 * @param \WC_Abstract_Order $order   Order.
	 * @param string             $context admin|bulk|email|auto|customer.
	 * @return true|\WP_Error
	 */
	public function prepare( $order, $context ) {
		return true;
	}

	/**
	 * The issued record (numbered documents only).
	 *
	 * @param \WC_Abstract_Order $order Order.
	 * @return Document_Record|null
	 */
	public function get_record( $order ) {
		return null;
	}

	/**
	 * Show buttons for this document in the admin (order screen + orders list).
	 *
	 * @return bool
	 */
	public function show_in_admin() {
		return true;
	}

	/**
	 * Offer a bulk action on the orders list.
	 *
	 * @return bool
	 */
	public function show_in_bulk() {
		return true;
	}

	/**
	 * Whether customers may download this document for the order.
	 *
	 * @param \WC_Abstract_Order $order Order.
	 * @return bool
	 */
	public function customer_can_download( $order ) {
		return false;
	}

	/**
	 * Email IDs this document is attached to.
	 *
	 * @return string[]
	 */
	public function get_email_ids() {
		return array();
	}

	/**
	 * Settings key prefix used by the templates' "show" flags.
	 *
	 * @return string
	 */
	public function get_settings_prefix() {
		return '';
	}

	/**
	 * Footer text (plain).
	 *
	 * @return string
	 */
	public function get_footer_text() {
		return '';
	}

	/**
	 * Extra data for the template (on top of the common order data).
	 *
	 * @param \WC_Abstract_Order $order Order.
	 * @param array              $data  Common data.
	 * @return array
	 */
	public function filter_data( $order, array $data ) {
		return $data;
	}

	/**
	 * File name of the PDF.
	 *
	 * @param \WC_Abstract_Order $order Order.
	 * @return string
	 */
	public function get_filename( $order ) {
		$record = $this->get_record( $order );
		$name   = $record ? $record->number_formatted : \BrainlessITC\PdfInvoices\Order_Data::number( $order );
		$file   = sanitize_file_name( sanitize_title( $this->get_label() ) . '-' . $name . '.pdf' );

		/**
		 * Filter the PDF file name.
		 *
		 * @param string             $file     File name.
		 * @param \WC_Abstract_Order $order    Order.
		 * @param Document           $document Document.
		 */
		return (string) apply_filters( 'bitcpdf_document_filename', $file, $order, $this );
	}

	/**
	 * Date format for documents.
	 *
	 * @return string
	 */
	public static function date_format() {
		$format = (string) Settings::get( 'date_format', '' );
		return '' !== $format ? $format : (string) get_option( 'date_format', 'Y-m-d' );
	}
}
