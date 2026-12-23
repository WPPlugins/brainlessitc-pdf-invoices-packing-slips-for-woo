<?php
/**
 * Automatic invoice issuing.
 *
 * @package BrainlessITC\PdfInvoices
 */

namespace BrainlessITC\PdfInvoices;

use BrainlessITC\PdfInvoices\Documents\Invoice;

defined( 'ABSPATH' ) || exit;

/**
 * Issues the invoice number when an order reaches one of the configured
 * statuses. Issuing is idempotent (the register enforces one invoice per
 * order), so repeated status changes or email hooks never create a second
 * invoice. Only the number is issued here; PDFs are generated on demand.
 */
final class Automation {

	/**
	 * Register hooks.
	 */
	public function register() {
		add_action( 'woocommerce_order_status_changed', array( $this, 'on_status_changed' ), 5, 4 );
	}

	/**
	 * Status changed.
	 *
	 * @param int       $order_id Order ID.
	 * @param string    $from     Old status.
	 * @param string    $to       New status.
	 * @param \WC_Order $order    Order.
	 */
	public function on_status_changed( $order_id, $from, $to, $order = null ) {
		if ( ! Settings::enabled( 'auto_issue' ) ) {
			return;
		}
		if ( ! in_array( $to, (array) Settings::get( 'auto_statuses', array() ), true ) ) {
			return;
		}
		if ( ! $order instanceof \WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		$invoice = Plugin::instance()->documents()->get( Invoice::TYPE );
		if ( $invoice instanceof Invoice ) {
			$invoice->prepare( $order, 'auto' );
		}
	}
}
