<?php
/**
 * Invoice register (list of issued numbers).
 *
 * @package BrainlessITC\PdfInvoices
 */

namespace BrainlessITC\PdfInvoices\Admin;

use BrainlessITC\PdfInvoices\Documents\Document;
use BrainlessITC\PdfInvoices\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Read-only list of every issued number, including numbers of orders that
 * were deleted later (so gaps in the visible order list can be explained).
 */
final class Register_Page {

	const PER_PAGE = 30;

	/**
	 * Output the register.
	 */
	public static function render() {
		// Search and paging are only read with a valid nonce (the form and the page links carry it).
		$search = '';
		$paged  = 1;
		$nonce  = isset( $_GET['_bitcpdf_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_bitcpdf_nonce'] ) ) : '';
		if ( '' !== $nonce && wp_verify_nonce( $nonce, 'bitcpdf_register' ) ) {
			$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
			$paged  = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		}

		$result = Plugin::instance()->numbering()->query( mb_substr( $search, 0, 100 ), '', self::PER_PAGE, ( $paged - 1 ) * self::PER_PAGE );
		$pages  = max( 1, (int) ceil( $result['total'] / self::PER_PAGE ) );

		echo '<p>' . esc_html__( 'Every issued document number is listed here, also when its order was deleted later. Numbers are never changed or re-used.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) . '</p>';

		echo '<form method="get" class="bitcpdf-register-search">';
		echo '<input type="hidden" name="page" value="' . esc_attr( Settings_Page::PAGE ) . '" />';
		echo '<input type="hidden" name="tab" value="register" />';
		wp_nonce_field( 'bitcpdf_register', '_bitcpdf_nonce', false );
		echo '<label class="screen-reader-text" for="bitcpdf-register-s">' . esc_html__( 'Search by number or order ID', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) . '</label>';
		echo '<input type="search" id="bitcpdf-register-s" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Number or order ID', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) . '" /> ';
		submit_button( __( 'Search', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ), 'secondary', '', false );
		echo '</form>';

		echo '<table class="widefat striped bitcpdf-register"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Number', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Document', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Order', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Issued', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Issued by', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) . '</th>';
		echo '</tr></thead><tbody>';

		if ( empty( $result['rows'] ) ) {
			echo '<tr><td colspan="5">' . esc_html( '' !== $search ? __( 'No matching documents.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) : __( 'No invoice has been issued yet. Invoices appear here as soon as they get their number.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) ) . '</td></tr>';
		}

		$documents = Plugin::instance()->documents();
		foreach ( $result['rows'] as $record ) {
			$order    = wc_get_order( $record->order_id );
			$document = $documents->get( $record->doc_type );
			$user     = $record->created_by ? get_userdata( $record->created_by ) : false;

			echo '<tr>';
			echo '<td><strong>' . esc_html( $record->number_formatted ) . '</strong></td>';
			echo '<td>' . esc_html( $document ? $document->get_label() : $record->doc_type ) . '</td>';
			echo '<td>';
			if ( $order ) {
				$parent = $order instanceof \WC_Order_Refund ? wc_get_order( $order->get_parent_id() ) : $order;
				$url    = $parent ? $parent->get_edit_order_url() : '';
				echo '<a href="' . esc_url( $url ) . '">#' . esc_html( $parent ? $parent->get_order_number() : (string) $record->order_id ) . '</a>';
				if ( $document && $parent ) {
					echo ' &middot; <a href="' . esc_url( Download_Handler::admin_url( $record->doc_type, array( $record->ref_id ? $record->ref_id : $record->order_id ) ) ) . '" target="_blank" rel="noopener">PDF</a>';
				}
			} else {
				/* translators: %d: order ID. */
				echo '<em>' . esc_html( sprintf( __( 'Order %d was deleted', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ), $record->order_id ) ) . '</em>';
			}
			echo '</td>';
			echo '<td>' . esc_html( wc_format_datetime( $record->get_date(), Document::date_format() . ' ' . get_option( 'time_format' ) ) ) . '</td>';
			echo '<td>' . esc_html( $user ? $user->display_name : __( 'Automatic', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';

		if ( $pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">';
			echo wp_kses_post(
				paginate_links(
					array(
						'base'    => add_query_arg(
							array(
								's'              => rawurlencode( $search ),
								'_bitcpdf_nonce' => wp_create_nonce( 'bitcpdf_register' ),
								'paged'          => '%#%',
							),
							Settings_Page::url( 'register' )
						),
						'format'  => '',
						'current' => $paged,
						'total'   => $pages,
					)
				)
			);
			echo '</div></div>';
		}
	}
}
