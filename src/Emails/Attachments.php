<?php
/**
 * PDF attachments for WooCommerce emails.
 *
 * @package BrainlessITC\PdfInvoices
 */

namespace BrainlessITC\PdfInvoices\Emails;

use BrainlessITC\PdfInvoices\Logger;
use BrainlessITC\PdfInvoices\Plugin;
use BrainlessITC\PdfInvoices\Temp_Files;

defined( 'ABSPATH' ) || exit;

/**
 * Attaches documents to the selected WooCommerce emails.
 *
 * - Only for emails whose object is an order (never for refunds objects,
 *   products, users, …) and only for the email IDs chosen in the settings.
 * - The invoice is only attached when the order status allows an invoice; it
 *   is issued at that moment when needed (idempotent, never twice).
 * - Each document is generated once per request and email, and the same file
 *   is never attached twice.
 * - The temporary file is deleted right after the email was sent.
 */
final class Attachments {

	/**
	 * Files generated in this request: "type:order_id" => path.
	 *
	 * @var array<string,string>
	 */
	private $generated = array();

	/**
	 * Files attached to the email currently being sent.
	 *
	 * @var string[]
	 */
	private $pending = array();

	/**
	 * Register hooks.
	 */
	public function register() {
		add_filter( 'woocommerce_email_attachments', array( $this, 'attach' ), 10, 4 );
		add_action( 'woocommerce_email_sent', array( $this, 'after_send' ), 10, 0 );
	}

	/**
	 * Add our PDFs to the attachments.
	 *
	 * @param mixed  $attachments  Attachments.
	 * @param string $email_id     Email ID.
	 * @param mixed  $email_object Email object.
	 * @param mixed  $email        WC_Email instance (unused).
	 * @return array
	 */
	public function attach( $attachments, $email_id, $email_object = null, $email = null ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Hook signature.
		$attachments = is_array( $attachments ) ? $attachments : array();

		if ( ! $email_object instanceof \WC_Order || ! is_string( $email_id ) ) {
			return $attachments;
		}
		$email_id = self::normalize_email_id( $email_id );

		/**
		 * Short-circuit attachments for an email.
		 *
		 * @param bool      $skip     Skip.
		 * @param string    $email_id Email ID.
		 * @param \WC_Order $order    Order.
		 */
		if ( apply_filters( 'bitcpdf_skip_email_attachments', false, $email_id, $email_object ) ) {
			return $attachments;
		}

		foreach ( Plugin::instance()->documents()->all() as $type => $document ) {
			if ( ! in_array( $email_id, $document->get_email_ids(), true ) || ! $document->supports( $email_object ) ) {
				continue;
			}

			$key = $type . ':' . $email_object->get_id();
			if ( ! isset( $this->generated[ $key ] ) ) {
				$result = Plugin::instance()->generator()->generate( $document, array( $email_object ), 'email' );
				if ( is_wp_error( $result ) ) {
					// Not an error when the status simply does not allow an invoice.
					Logger::log( sprintf( 'No %s attached to email %s for order #%d: %s', $type, $email_id, $email_object->get_id(), $result->get_error_code() ), 'bitcpdf_status' === $result->get_error_code() ? 'info' : 'error' );
					$this->generated[ $key ] = '';
					continue;
				}
				$path = Temp_Files::write( $result['filename'], $result['pdf'] );
				if ( is_wp_error( $path ) ) {
					Logger::log( 'Email attachment not written: ' . $path->get_error_message(), 'error' );
					$this->generated[ $key ] = '';
					continue;
				}
				$this->generated[ $key ] = $path;
			}

			$path = $this->generated[ $key ];
			if ( '' !== $path && ! in_array( $path, $attachments, true ) ) {
				$attachments[]   = $path;
				$this->pending[] = $path;
			}
		}

		return $attachments;
	}

	/**
	 * WooCommerce sends the "Refunded order" email with the ID
	 * customer_partially_refunded_order for partial refunds; the settings list it
	 * once as customer_refunded_order.
	 *
	 * @param string $email_id Email ID.
	 * @return string
	 */
	public static function normalize_email_id( $email_id ) {
		return 'customer_partially_refunded_order' === $email_id ? 'customer_refunded_order' : $email_id;
	}

	/**
	 * Delete the files of the email that was just sent. A document attached to
	 * two emails of the same request is generated again for the second one.
	 */
	public function after_send() {
		if ( empty( $this->pending ) ) {
			return;
		}
		foreach ( $this->pending as $path ) {
			Temp_Files::delete( $path );
			$key = array_search( $path, $this->generated, true );
			if ( false !== $key ) {
				unset( $this->generated[ $key ] );
			}
		}
		$this->pending = array();
	}
}
