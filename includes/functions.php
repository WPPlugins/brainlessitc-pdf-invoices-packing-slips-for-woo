<?php
/**
 * Public helper functions for themes and add-ons.
 *
 * @package BrainlessITC\PdfInvoices
 */

defined( 'ABSPATH' ) || exit;

/**
 * Issued invoice number of an order ('' when no invoice was issued).
 *
 * @param int|WC_Order $order Order or ID.
 * @return string
 */
function bitcpdf_get_invoice_number( $order ) {
	if ( ! class_exists( '\BrainlessITC\PdfInvoices\Plugin' ) || ! did_action( 'bitcpdf_loaded' ) ) {
		return '';
	}
	$order_id = $order instanceof WC_Abstract_Order ? $order->get_id() : absint( $order );
	$record   = \BrainlessITC\PdfInvoices\Plugin::instance()->numbering()->find( 'invoice', $order_id );
	return $record ? $record->number_formatted : '';
}

/**
 * Admin URL that opens a document PDF (nonce protected; requires the
 * "edit_shop_orders" capability when opened).
 *
 * @param string $type      Document type, e.g. invoice or packing-slip.
 * @param int[]  $order_ids Order IDs.
 * @return string
 */
function bitcpdf_get_admin_document_url( $type, array $order_ids ) {
	return \BrainlessITC\PdfInvoices\Admin\Download_Handler::admin_url( sanitize_key( $type ), $order_ids );
}
