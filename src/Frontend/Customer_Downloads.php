<?php
/**
 * "Download invoice" buttons for customers.
 *
 * @package BrainlessITC\PdfInvoices
 */

namespace BrainlessITC\PdfInvoices\Frontend;

use BrainlessITC\PdfInvoices\Admin\Download_Handler;
use BrainlessITC\PdfInvoices\Plugin;
use BrainlessITC\PdfInvoices\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Shows download buttons in My Account (orders list + order details), on the
 * order received page and in the order tracking result. WooCommerce only
 * renders the order details when the visitor is allowed to see the order, and
 * the link itself is checked again by {@see Download_Handler}.
 */
final class Customer_Downloads {

	/**
	 * Register hooks.
	 */
	public function register() {
		add_filter( 'woocommerce_my_account_my_orders_actions', array( $this, 'orders_list_actions' ), 10, 2 );
		add_action( 'woocommerce_order_details_after_order_table', array( $this, 'order_details_buttons' ), 20 );
	}

	/**
	 * Download link for the current visitor, or '' when none applies.
	 *
	 * @param string    $type  Document type.
	 * @param \WC_Order $order Order.
	 * @return string
	 */
	public static function link_for_visitor( $type, $order ) {
		$document = Plugin::instance()->documents()->get( $type );
		$owner    = $order ? Download_Handler::owner_order( $order ) : null;
		if ( ! $document || ! $owner || ! $document->supports( $order ) || ! $document->customer_can_download( $order ) ) {
			return '';
		}
		if ( is_user_logged_in() && Settings::enabled( 'customer_downloads' ) && current_user_can( 'view_order', $owner->get_id() ) ) {
			return Download_Handler::customer_url( $type, $order );
		}
		if ( Settings::enabled( 'guest_downloads' ) && ! is_user_logged_in() ) {
			return Download_Handler::guest_url( $type, $order );
		}
		return '';
	}

	/**
	 * My Account > Orders: add "Invoice" actions.
	 *
	 * @param array     $actions Actions.
	 * @param \WC_Order $order   Order.
	 * @return array
	 */
	public function orders_list_actions( $actions, $order ) {
		if ( ! is_array( $actions ) || ! $order instanceof \WC_Order || ! Settings::enabled( 'customer_downloads' ) ) {
			return $actions;
		}
		foreach ( Plugin::instance()->documents()->all() as $type => $document ) {
			$url = self::link_for_visitor( $type, $order );
			if ( '' !== $url ) {
				$actions[ 'bitcpdf-' . $type ] = array(
					'url'  => $url,
					'name' => $document->get_label(),
				);
			}
		}
		return $actions;
	}

	/**
	 * Buttons below the order details table.
	 *
	 * @param \WC_Order $order Order.
	 */
	public function order_details_buttons( $order ) {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$links = array();
		foreach ( Plugin::instance()->documents()->all() as $type => $document ) {
			$url = self::link_for_visitor( $type, $order );
			if ( '' !== $url ) {
				$links[] = array(
					'url'   => $url,
					'label' => sprintf(
						/* translators: %s: document label, e.g. Invoice. */
						__( 'Download %s (PDF)', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
						$document->get_label()
					),
				);
			}
		}
		if ( empty( $links ) ) {
			return;
		}

		echo '<p class="bitcpdf-downloads">';
		foreach ( $links as $link ) {
			printf(
				'<a class="button bitcpdf-download" href="%1$s" target="_blank" rel="noopener nofollow">%2$s</a> ',
				esc_url( $link['url'] ),
				esc_html( $link['label'] )
			);
		}
		echo '</p>';
	}
}
