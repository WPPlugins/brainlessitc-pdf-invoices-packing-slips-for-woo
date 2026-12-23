<?php
/**
 * Serves PDF documents to admins and customers.
 *
 * @package BrainlessITC\PdfInvoices
 */

namespace BrainlessITC\PdfInvoices\Admin;

use BrainlessITC\PdfInvoices\Generator;
use BrainlessITC\PdfInvoices\Logger;
use BrainlessITC\PdfInvoices\Plugin;
use BrainlessITC\PdfInvoices\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Two entry points, both read-only for the order data:
 *
 * 1. Admin: `wp-admin/admin-post.php?action=bitcpdf_document` — nonce
 *    "bitcpdf_document" + the `edit_shop_orders` capability. May issue the
 *    invoice number when the order status allows it.
 * 2. Customers: `/?bitcpdf_document=<type>&order_id=<id>` with either
 *    - a nonce + `view_order` capability (logged-in owner of the order), or
 *    - a signed, expiring token (HMAC of type, order, expiry and the secret
 *      order key) for guests.
 *    Customers can only download documents that already exist; they never
 *    trigger an invoice number. An order ID alone never gives access.
 */
final class Download_Handler {

	/**
	 * Register hooks.
	 */
	public function register() {
		add_action( 'admin_post_bitcpdf_document', array( $this, 'admin_download' ) );
		add_action( 'template_redirect', array( $this, 'customer_download' ), 5 );
	}

	/**
	 * Capability needed for admin documents.
	 *
	 * @return string
	 */
	public static function admin_capability() {
		/**
		 * Filter the capability needed to create and download documents in the admin.
		 *
		 * @param string $capability Capability.
		 */
		return (string) apply_filters( 'bitcpdf_admin_capability', 'edit_shop_orders' );
	}

	/**
	 * Admin document URL.
	 *
	 * @param string $type      Document type.
	 * @param int[]  $order_ids Order IDs.
	 * @return string
	 */
	public static function admin_url( $type, array $order_ids ) {
		// Raw URL (not HTML-escaped like wp_nonce_url()), so it can also be used for redirects.
		return add_query_arg(
			array(
				'action'    => 'bitcpdf_document',
				'document'  => $type,
				'order_ids' => implode( ',', array_map( 'absint', $order_ids ) ),
				'_wpnonce'  => wp_create_nonce( 'bitcpdf_document' ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Customer URL for a logged-in owner (nonce protected).
	 *
	 * @param string    $type  Document type.
	 * @param \WC_Abstract_Order $order Order (or refund, see owner_order()).
	 * @return string
	 */
	public static function customer_url( $type, $order ) {
		return add_query_arg(
			array(
				'bitcpdf_document' => $type,
				'order_id'         => $order->get_id(),
				'_wpnonce'         => wp_create_nonce( 'bitcpdf_customer_download' ),
			),
			home_url( '/' )
		);
	}

	/**
	 * Signed guest URL.
	 *
	 * @param string    $type  Document type.
	 * @param \WC_Order $order Order.
	 * @return string
	 */
	public static function guest_url( $type, $order ) {
		$hours   = max( 1, min( 720, (int) Settings::get( 'guest_link_hours', 72 ) ) );
		$expires = time() + $hours * HOUR_IN_SECONDS;
		return add_query_arg(
			array(
				'bitcpdf_document' => $type,
				'order_id'         => $order->get_id(),
				'expires'          => $expires,
				'token'            => self::guest_token( $type, $order, $expires ),
			),
			home_url( '/' )
		);
	}

	/**
	 * Guest token.
	 *
	 * @param string    $type    Document type.
	 * @param \WC_Order $order   Order.
	 * @param int       $expires Expiry timestamp.
	 * @return string
	 */
	public static function guest_token( $type, $order, $expires ) {
		$owner = self::owner_order( $order );
		$key   = $owner ? $owner->get_order_key() : '';
		return hash_hmac( 'sha256', $type . '|' . $order->get_id() . '|' . (int) $expires . '|' . $key, wp_salt( 'auth' ) . 'bitcpdf' );
	}

	/**
	 * The customer order a document object belongs to: the order itself, or
	 * the parent order of a refund (documents of add-ons may belong to refunds).
	 *
	 * @param \WC_Abstract_Order $order Order or refund.
	 * @return \WC_Order|null
	 */
	public static function owner_order( $order ) {
		if ( $order instanceof \WC_Order ) {
			return $order;
		}
		if ( $order instanceof \WC_Order_Refund ) {
			$parent = wc_get_order( $order->get_parent_id() );
			return $parent instanceof \WC_Order ? $parent : null;
		}
		return null;
	}

	/**
	 * Admin download.
	 */
	public function admin_download() {
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'bitcpdf_document' ) ) {
			$this->fail( __( 'This link has expired. Please go back, reload the page and try again.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ), 403 );
		}
		if ( ! current_user_can( self::admin_capability() ) ) {
			$this->fail( __( 'You are not allowed to access this document.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ), 403 );
		}

		$type     = isset( $_GET['document'] ) ? sanitize_key( wp_unslash( $_GET['document'] ) ) : '';
		$document = Plugin::instance()->documents()->get( $type );
		if ( ! $document ) {
			$this->fail( __( 'Unknown document type.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ), 400 );
		}

		$raw_ids = isset( $_GET['order_ids'] ) ? sanitize_text_field( wp_unslash( $_GET['order_ids'] ) ) : '';
		$ids     = self::parse_ids( $raw_ids );
		if ( empty( $ids ) ) {
			$this->fail( __( 'No valid orders were selected.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ), 400 );
		}
		if ( count( $ids ) > Generator::bulk_limit() ) {
			/* translators: %d: maximum number of orders. */
			$this->fail( sprintf( __( 'Please select at most %d orders at once.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ), Generator::bulk_limit() ), 400 );
		}

		$orders = array();
		foreach ( $ids as $id ) {
			$order = wc_get_order( $id );
			if ( $order && $document->supports( $order ) ) {
				$orders[] = $order;
			}
		}
		if ( empty( $orders ) ) {
			$this->fail( __( 'The selected orders were not found.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ), 404 );
		}

		$result = Plugin::instance()->generator()->generate( $document, $orders, count( $orders ) > 1 ? 'bulk' : 'admin' );
		if ( is_wp_error( $result ) ) {
			$this->fail( $result->get_error_message(), 'bitcpdf_status' === $result->get_error_code() || 'bitcpdf_nothing' === $result->get_error_code() ? 409 : 500 );
		}

		Generator::send( $result['pdf'], $result['filename'] );
	}

	/**
	 * Customer download (front end).
	 */
	public function customer_download() {
		// Only detects our endpoint; every parameter is read after the request was verified below.
		if ( ! isset( $_GET['bitcpdf_document'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		$denied = __( 'You are not allowed to download this document. If you are the customer, please log in or open the link from your order confirmation again.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' );
		$nonce  = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		$token  = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Signed HMAC token, verified below.

		// 1. Verify the request: a nonce for logged-in customers, or a signed, expiring token for guests.
		if ( is_user_logged_in() && '' !== $nonce ) {
			if ( ! wp_verify_nonce( $nonce, 'bitcpdf_customer_download' ) || ! Settings::enabled( 'customer_downloads' ) ) {
				$this->fail( $denied, 403 );
			}
			$mode = 'account';
		} elseif ( '' !== $token && Settings::enabled( 'guest_downloads' ) ) {
			$mode = 'guest';
		} else {
			$this->fail( $denied, 403 );
		}

		// 2. Read the request.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Verified above (nonce) or by the HMAC token below.
		$type     = isset( $_GET['bitcpdf_document'] ) ? sanitize_key( wp_unslash( $_GET['bitcpdf_document'] ) ) : '';
		$order_id = isset( $_GET['order_id'] ) ? absint( wp_unslash( $_GET['order_id'] ) ) : 0;
		$expires  = isset( $_GET['expires'] ) ? absint( wp_unslash( $_GET['expires'] ) ) : 0;
		// phpcs:enable

		$document = Plugin::instance()->documents()->get( $type );
		$order    = $order_id ? wc_get_order( $order_id ) : false;
		$owner    = $order ? self::owner_order( $order ) : null;
		if ( ! $document || ! $owner || ! $document->supports( $order ) ) {
			$this->fail( $denied, 403 );
		}

		// 3. Authorize this order: the logged-in owner, or a token signed for exactly this document and order.
		$authorized = false;
		if ( 'account' === $mode ) {
			$authorized = current_user_can( 'view_order', $owner->get_id() );
		} elseif ( $expires < time() ) {
			$denied = __( 'This download link has expired. Please log in to your account or contact us for a new copy.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' );
		} else {
			$authorized = hash_equals( self::guest_token( $type, $order, $expires ), $token );
		}

		if ( ! $authorized ) {
			Logger::log( sprintf( 'Denied customer download of %s for order #%d.', $type, $order_id ), 'warning' );
			$this->fail( $denied, 403 );
		}

		if ( ! $document->customer_can_download( $order ) ) {
			$this->fail( __( 'This document is not available for this order yet.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ), 404 );
		}

		$result = Plugin::instance()->generator()->generate( $document, array( $order ), 'customer' );
		if ( is_wp_error( $result ) ) {
			$this->fail( $result->get_error_message(), 500 );
		}

		Generator::send( $result['pdf'], $result['filename'] );
	}

	/**
	 * Parse a comma separated ID list (positive integers, unique).
	 *
	 * @param string $raw Raw list.
	 * @return int[]
	 */
	public static function parse_ids( $raw ) {
		$ids = array_map( 'absint', explode( ',', (string) $raw ) );
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/**
	 * Stop with a message.
	 *
	 * @param string $message Message.
	 * @param int    $status  HTTP status.
	 */
	private function fail( $message, $status ) {
		wp_die(
			esc_html( $message ),
			esc_html__( 'Document not available', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
			array(
				'response'  => (int) $status,
				'back_link' => true,
			)
		);
	}
}
