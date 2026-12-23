<?php
/**
 * Invoice document.
 *
 * @package BrainlessITC\PdfInvoices
 */

namespace BrainlessITC\PdfInvoices\Documents;

use BrainlessITC\PdfInvoices\Logger;
use BrainlessITC\PdfInvoices\Plugin;
use BrainlessITC\PdfInvoices\Settings;
use BrainlessITC\PdfInvoices\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * Numbered invoice.
 *
 * The invoice number and date are fixed when the invoice is issued and never
 * change afterwards (also not when the prefix/format settings change). The
 * PDF itself is generated from the order on demand, so the same number is
 * used when a generation fails and is retried.
 */
class Invoice extends Document {

	const TYPE = 'invoice';

	/**
	 * Request cache of records.
	 *
	 * @var array<int,\BrainlessITC\PdfInvoices\Document_Record|false>
	 */
	private $records = array();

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
		return __( 'Invoice', 'brainlessitc-pdf-invoices-packing-slips-for-woo' );
	}

	/**
	 * Printed title.
	 *
	 * @param \WC_Abstract_Order $order Order.
	 * @return string
	 */
	public function get_title( $order ) {
		$title = (string) Settings::get( 'invoice_title' );
		return '' !== $title ? $title : $this->get_label();
	}

	/**
	 * Numbered.
	 *
	 * @return bool
	 */
	public function is_numbered() {
		return true;
	}

	/**
	 * Template of the selected layout.
	 *
	 * @return string
	 */
	public function get_template() {
		$layout = $this->get_layout();
		return $layout['template'];
	}

	/**
	 * CSS files of the selected layout.
	 *
	 * @return string[]
	 */
	public function get_css_files() {
		$layout = $this->get_layout();
		return (array) $layout['css'];
	}

	/**
	 * Selected layout (falls back to Classic).
	 *
	 * @return array
	 */
	private function get_layout() {
		$templates = Templates::invoice_templates();
		$key       = (string) Settings::get( 'invoice_template', 'classic' );
		return isset( $templates[ $key ] ) ? $templates[ $key ] : $templates['classic'];
	}

	/**
	 * Settings prefix for "show" flags.
	 *
	 * @return string
	 */
	public function get_settings_prefix() {
		return '';
	}

	/**
	 * Footer text.
	 *
	 * @return string
	 */
	public function get_footer_text() {
		return (string) Settings::get( 'invoice_footer', '' );
	}

	/**
	 * Invoice notes / terms.
	 *
	 * @param \WC_Abstract_Order $order Order.
	 * @param array              $data  Data.
	 * @return array
	 */
	public function filter_data( $order, array $data ) {
		$data['notes'] = (string) Settings::get( 'invoice_notes', '' );
		return $data;
	}

	/**
	 * Attach to these emails.
	 *
	 * @return string[]
	 */
	public function get_email_ids() {
		return (array) Settings::get( 'invoice_emails', array() );
	}

	/**
	 * Customers can download issued invoices of their orders.
	 *
	 * @param \WC_Abstract_Order $order Order.
	 * @return bool
	 */
	public function customer_can_download( $order ) {
		return $order instanceof \WC_Order && null !== $this->get_record( $order );
	}

	/**
	 * The current number series. Add-ons can return e.g. "invoice-2026" for
	 * yearly numbering; every series has its own counter.
	 *
	 * @param \WC_Abstract_Order|null $order Order (null for the settings screen).
	 * @return string
	 */
	public static function current_series( $order = null ) {
		/**
		 * Filter the number series of a document type.
		 *
		 * @param string                  $series   Series key.
		 * @param string                  $doc_type Document type.
		 * @param \WC_Abstract_Order|null $order    Order.
		 */
		return (string) apply_filters( 'bitcpdf_number_series', self::TYPE, self::TYPE, $order );
	}

	/**
	 * Format a number with prefix, suffix and padding.
	 *
	 * @param int                     $number    Sequential number.
	 * @param int                     $timestamp Issue time.
	 * @param \WC_Abstract_Order|null $order Order.
	 * @return string
	 */
	public static function format_number( $number, $timestamp, $order = null ) {
		$prefix  = (string) Settings::get( 'number_prefix', '' );
		$suffix  = (string) Settings::get( 'number_suffix', '' );
		$padding = max( 0, min( 12, (int) Settings::get( 'number_padding', 0 ) ) );

		$formatted = self::replace_placeholders( $prefix, $timestamp ) . str_pad( (string) (int) $number, $padding, '0', STR_PAD_LEFT ) . self::replace_placeholders( $suffix, $timestamp );

		/**
		 * Filter a formatted document number when it is issued.
		 *
		 * @param string                  $formatted Formatted number.
		 * @param int                     $number    Sequential number.
		 * @param string                  $doc_type  Document type.
		 * @param \WC_Abstract_Order|null $order     Order.
		 */
		return (string) apply_filters( 'bitcpdf_formatted_number', $formatted, (int) $number, self::TYPE, $order );
	}

	/**
	 * Replace {Y} {y} {m} {d} with the (site timezone) date.
	 *
	 * @param string $text      Text.
	 * @param int    $timestamp Time.
	 * @return string
	 */
	public static function replace_placeholders( $text, $timestamp ) {
		if ( false === strpos( $text, '{' ) ) {
			return $text;
		}
		$tz = wp_timezone();
		return strtr(
			$text,
			array(
				'{Y}' => wp_date( 'Y', $timestamp, $tz ),
				'{y}' => wp_date( 'y', $timestamp, $tz ),
				'{m}' => wp_date( 'm', $timestamp, $tz ),
				'{d}' => wp_date( 'd', $timestamp, $tz ),
			)
		);
	}

	/**
	 * Issued record.
	 *
	 * @param \WC_Abstract_Order $order Order.
	 * @return \BrainlessITC\PdfInvoices\Document_Record|null
	 */
	public function get_record( $order ) {
		$id = (int) $order->get_id();
		if ( ! isset( $this->records[ $id ] ) ) {
			$record               = Plugin::instance()->numbering()->find( self::TYPE, $id );
			$this->records[ $id ] = $record ? $record : false;
		}
		return $this->records[ $id ] ? $this->records[ $id ] : null;
	}

	/**
	 * Whether a new invoice number may be issued for the order.
	 *
	 * @param \WC_Order $order Order.
	 * @return true|\WP_Error
	 */
	public function can_issue( $order ) {
		if ( ! $this->supports( $order ) ) {
			return new \WP_Error( 'bitcpdf_unsupported', __( 'Invoices can only be created for orders.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) );
		}
		$allowed = (array) Settings::get( 'allowed_statuses', array() );
		$status  = $order->get_status();
		$result  = in_array( $status, $allowed, true )
			? true
			: new \WP_Error(
				'bitcpdf_status',
				sprintf(
					/* translators: 1: order number, 2: order status. */
					__( 'No invoice was created for order #%1$s: invoices are not allowed for orders with the status "%2$s". You can change this in WooCommerce > PDF Invoices > Email.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
					$order->get_order_number(),
					wc_get_order_status_name( $status )
				)
			);

		/**
		 * Filter whether an invoice may be issued for an order.
		 *
		 * @param true|\WP_Error $result Result.
		 * @param \WC_Order      $order  Order.
		 */
		return apply_filters( 'bitcpdf_can_issue_invoice', $result, $order );
	}

	/**
	 * Issue the invoice (idempotent: returns the existing record).
	 *
	 * @param \WC_Order $order Order.
	 * @return \BrainlessITC\PdfInvoices\Document_Record|\WP_Error
	 */
	public function issue( $order ) {
		$record = $this->get_record( $order );
		if ( $record ) {
			return $record;
		}

		$can = $this->can_issue( $order );
		if ( is_wp_error( $can ) ) {
			return $can;
		}

		$record = Plugin::instance()->numbering()->issue(
			self::TYPE,
			$order->get_id(),
			self::current_series( $order ),
			static function ( $number, $timestamp ) use ( $order ) {
				return self::format_number( $number, $timestamp, $order );
			}
		);

		if ( is_wp_error( $record ) ) {
			return $record;
		}

		$this->records[ (int) $order->get_id() ] = $record;

		// Copy on the order for display/search by other tools. The register stays the source of truth.
		if ( $order->get_meta( '_bitcpdf_invoice_number' ) !== $record->number_formatted ) {
			$order->update_meta_data( '_bitcpdf_invoice_number', $record->number_formatted );
			$order->update_meta_data( '_bitcpdf_invoice_date', $record->get_date()->getTimestamp() );
			$order->save_meta_data();
		}

		/**
		 * Fires after a document was issued (only once per document).
		 *
		 * @param \BrainlessITC\PdfInvoices\Document_Record $record   Record.
		 * @param \WC_Abstract_Order                        $order    Order.
		 * @param Document                                  $document Document.
		 */
		do_action( 'bitcpdf_document_issued', $record, $order, $this );

		return $record;
	}

	/**
	 * Prepare for generation.
	 *
	 * Customers can only download an invoice that already exists; every other
	 * context issues it when the order status allows it.
	 *
	 * @param \WC_Abstract_Order $order   Order.
	 * @param string             $context Context.
	 * @return true|\WP_Error
	 */
	public function prepare( $order, $context ) {
		if ( $this->get_record( $order ) ) {
			return true;
		}
		if ( 'customer' === $context ) {
			return new \WP_Error( 'bitcpdf_not_issued', __( 'No invoice is available for this order yet.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) );
		}
		$record = $this->issue( $order );
		if ( is_wp_error( $record ) ) {
			Logger::log( sprintf( 'Invoice not issued for order #%d (%s): %s', $order->get_id(), $context, $record->get_error_code() ) );
			return $record;
		}
		return true;
	}

	/**
	 * Forget cached records (tests / after external changes).
	 */
	public function reset_cache() {
		$this->records = array();
	}
}
