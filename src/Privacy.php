<?php
/**
 * Privacy policy text suggestion.
 *
 * @package BrainlessITC\PdfInvoices
 */

namespace BrainlessITC\PdfInvoices;

defined( 'ABSPATH' ) || exit;

/**
 * Adds a suggested paragraph to Settings > Privacy > Policy guide.
 */
final class Privacy {

	/**
	 * Register hooks.
	 */
	public function register() {
		add_action( 'admin_init', array( $this, 'add_policy_text' ) );
	}

	/**
	 * Suggested privacy policy content.
	 */
	public function add_policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text = '<p>' . esc_html__( 'When you place an order we create an invoice for it. The invoice contains the order details you gave us (name, billing and shipping address, email address, phone number and the products ordered) and is kept for as long as we are legally required to keep accounting records. Invoices are created on our own server; no data is sent to third parties to create them.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) . '</p>';
		wp_add_privacy_policy_content( 'BrainlessITC PDF Invoices & Packing Slips for Woo', wp_kses_post( $text ) );
	}
}
