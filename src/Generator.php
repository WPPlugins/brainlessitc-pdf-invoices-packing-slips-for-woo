<?php
/**
 * Generates documents for one or more orders.
 *
 * @package BrainlessITC\PdfInvoices
 */

namespace BrainlessITC\PdfInvoices;

use BrainlessITC\PdfInvoices\Documents\Document;

defined( 'ABSPATH' ) || exit;

/**
 * Glue between documents, templates and the PDF engine. Authorization is the
 * caller's job (admin handlers, customer downloads, email hooks).
 */
final class Generator {

	/**
	 * Maximum number of orders in one bulk PDF.
	 *
	 * @return int
	 */
	public static function bulk_limit() {
		/**
		 * Filter the maximum number of orders per bulk PDF.
		 *
		 * @param int $limit Limit.
		 */
		return max( 1, (int) apply_filters( 'bitcpdf_bulk_limit', 50 ) );
	}

	/**
	 * Generate a PDF.
	 *
	 * @param Document             $document Document type.
	 * @param \WC_Abstract_Order[] $orders   Orders (already authorized).
	 * @param string               $context  admin|bulk|email|auto|customer.
	 * @return array{pdf:string,filename:string,skipped:array<string,string>,orders:int[]}|\WP_Error
	 */
	public function generate( Document $document, array $orders, $context ) {
		$fragments = array();
		$skipped   = array();
		$done      = array();

		foreach ( $orders as $order ) {
			if ( ! $document->supports( $order ) ) {
				$skipped[ Order_Data::number( $order ) ] = __( 'This document is not available for this order.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' );
				continue;
			}

			$ready = $document->prepare( $order, $context );
			if ( is_wp_error( $ready ) ) {
				$skipped[ Order_Data::number( $order ) ] = $ready->get_error_message();
				continue;
			}

			$html = Templates::render( $document->get_template(), Order_Data::build( $order, $document ) );
			if ( is_wp_error( $html ) ) {
				return $html;
			}
			$fragments[] = $html;
			$done[]      = $order;
		}

		if ( empty( $fragments ) ) {
			$message = empty( $skipped ) ? __( 'No orders were selected.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) : reset( $skipped );
			return new \WP_Error( 'bitcpdf_nothing', $message );
		}

		$single = 1 === count( $done );
		$pdf    = Plugin::instance()->engine()->render(
			$fragments,
			Templates::css( $document->get_css_files() ),
			array(
				'page_numbers' => $single && $document->show_page_numbers(),
				'title'        => $single ? $document->get_title( $done[0] ) : $document->get_label(),
				'paper'        => $document->get_paper() ? $document->get_paper() : Settings::get( 'paper_size', 'a4' ),
			)
		);
		if ( is_wp_error( $pdf ) ) {
			return $pdf;
		}

		$filename = $single
			? $document->get_filename( $done[0] )
			: sanitize_file_name( sanitize_title( $document->get_label() ) . '-' . count( $done ) . '-' . gmdate( 'Y-m-d' ) . '.pdf' );

		$order_ids = array_map(
			static function ( $order ) {
				return (int) $order->get_id();
			},
			$done
		);

		Logger::log( sprintf( 'Generated %s PDF (%s) for order(s) %s.', $document->get_type(), $context, implode( ', ', $order_ids ) ) );

		/**
		 * Fires after a PDF was generated.
		 *
		 * @param string   $pdf       PDF data.
		 * @param Document $document  Document.
		 * @param int[]    $order_ids Order IDs.
		 * @param string   $context   Context.
		 */
		do_action( 'bitcpdf_pdf_generated', $pdf, $document, $order_ids, $context );

		return array(
			'pdf'      => $pdf,
			'filename' => $filename,
			'skipped'  => $skipped,
			'orders'   => $order_ids,
		);
	}

	/**
	 * Preview a document for one order without issuing a number.
	 *
	 * @param Document           $document Document type.
	 * @param \WC_Abstract_Order $order    Order (already authorized).
	 * @return array{pdf:string,filename:string}|\WP_Error
	 */
	public function preview( Document $document, $order ) {
		$data = Order_Data::build( $order, $document );
		if ( $document->is_numbered() && '' === $data['document']['number'] ) {
			$data['document']['number'] = __( 'PREVIEW', 'brainlessitc-pdf-invoices-packing-slips-for-woo' );
			$data['document']['date']   = wp_date( Document::date_format() );
		}

		$html = Templates::render( $document->get_template(), $data );
		if ( is_wp_error( $html ) ) {
			return $html;
		}
		$pdf = Plugin::instance()->engine()->render(
			array( $html ),
			Templates::css( $document->get_css_files() ),
			array(
				'title'        => $document->get_title( $order ),
				'paper'        => $document->get_paper() ? $document->get_paper() : Settings::get( 'paper_size', 'a4' ),
				'page_numbers' => $document->show_page_numbers(),
			)
		);
		if ( is_wp_error( $pdf ) ) {
			return $pdf;
		}
		return array(
			'pdf'      => $pdf,
			'filename' => sanitize_file_name( 'preview-' . sanitize_title( $document->get_label() ) . '-' . Order_Data::number( $order ) . '.pdf' ),
		);
	}

	/**
	 * Stream a PDF to the browser and end the request.
	 *
	 * @param string $pdf      PDF data.
	 * @param string $filename File name.
	 */
	public static function send( $pdf, $filename ) {
		// Drop anything printed so far (notices, whitespace): it would corrupt the file.
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}

		$filename    = sanitize_file_name( $filename );
		$disposition = 'download' === Settings::get( 'output_mode' ) ? 'attachment' : 'inline';

		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: ' . $disposition . '; filename="' . $filename . '"' );
		header( 'Content-Length: ' . strlen( $pdf ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );

		echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary PDF data, not HTML.
		exit;
	}
}
