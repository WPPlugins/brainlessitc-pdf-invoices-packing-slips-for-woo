<?php
/**
 * Order screen meta box, orders list buttons and bulk actions.
 *
 * @package BrainlessITC\PdfInvoices
 */

namespace BrainlessITC\PdfInvoices\Admin;

use BrainlessITC\PdfInvoices\Documents\Document;
use BrainlessITC\PdfInvoices\Generator;
use BrainlessITC\PdfInvoices\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Works on both order screens: HPOS (admin.php?page=wc-orders) and the
 * legacy posts screen (edit.php?post_type=shop_order).
 */
final class Order_Actions {

	/**
	 * Register hooks.
	 */
	public function register() {
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ), 30 );
		add_filter( 'woocommerce_admin_order_actions', array( $this, 'list_actions' ), 20, 2 );

		foreach ( array( 'edit-shop_order', 'woocommerce_page_wc-orders' ) as $screen ) {
			add_filter( 'bulk_actions-' . $screen, array( $this, 'bulk_actions' ), 20 );
			add_filter( 'handle_bulk_actions-' . $screen, array( $this, 'handle_bulk_action' ), 10, 3 );
		}
		add_action( 'admin_notices', array( $this, 'bulk_notice' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	/**
	 * Whether the current screen is an order list/edit screen.
	 *
	 * @return bool
	 */
	private function is_order_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return false;
		}
		return in_array( $screen->id, array( 'shop_order', 'edit-shop_order', $this->hpos_screen_id() ), true );
	}

	/**
	 * HPOS order screen ID.
	 *
	 * @return string
	 */
	private function hpos_screen_id() {
		return function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'woocommerce_page_wc-orders';
	}

	/**
	 * Admin CSS/JS on order screens.
	 */
	public function assets() {
		if ( ! $this->is_order_screen() ) {
			return;
		}
		wp_enqueue_style( 'bitcpdf-admin', BITCPDF_URL . 'assets/css/admin.css', array(), BITCPDF_VERSION );
		wp_enqueue_script( 'bitcpdf-admin-orders', BITCPDF_URL . 'assets/js/admin-orders.js', array(), BITCPDF_VERSION, true );
	}

	/**
	 * Document types shown in the admin.
	 *
	 * @return Document[]
	 */
	private function admin_documents() {
		return array_filter(
			Plugin::instance()->documents()->all(),
			static function ( $document ) {
				return $document->show_in_admin();
			}
		);
	}

	/**
	 * Register the meta box on both order screens.
	 */
	public function add_meta_box() {
		if ( ! current_user_can( Download_Handler::admin_capability() ) ) {
			return;
		}
		foreach ( array_unique( array( 'shop_order', $this->hpos_screen_id() ) ) as $screen ) {
			add_meta_box(
				'bitcpdf-documents',
				__( 'PDF Invoices & Packing Slips', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				array( $this, 'render_meta_box' ),
				$screen,
				'side',
				'high'
			);
		}
	}

	/**
	 * Meta box content.
	 *
	 * @param \WP_Post|\WC_Order $post_or_order Post (legacy) or order (HPOS).
	 */
	public function render_meta_box( $post_or_order ) {
		$order = $post_or_order instanceof \WP_Post ? wc_get_order( $post_or_order->ID ) : $post_or_order;
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		if ( in_array( $order->get_status(), array( 'auto-draft', 'checkout-draft' ), true ) || ! $order->get_date_created() ) {
			echo '<p>' . esc_html__( 'Save the order to create documents.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) . '</p>';
			return;
		}

		echo '<div class="bitcpdf-meta-box">';
		foreach ( $this->admin_documents() as $type => $document ) {
			if ( ! $document->supports( $order ) ) {
				continue;
			}
			echo '<div class="bitcpdf-doc bitcpdf-doc-' . esc_attr( $type ) . '">';

			$label = $document->get_label();
			$note  = '';
			if ( $document->is_numbered() ) {
				$record = $document->get_record( $order );
				if ( $record ) {
					$note = sprintf(
						/* translators: 1: document number, 2: date. */
						__( 'No. %1$s, issued %2$s', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
						$record->number_formatted,
						wc_format_datetime( $record->get_date(), Document::date_format() )
					);
				} else {
					$can = method_exists( $document, 'can_issue' ) ? $document->can_issue( $order ) : true;
					if ( is_wp_error( $can ) ) {
						$note  = __( 'Not available for the current order status.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' );
						$label = '';
					} else {
						$note = __( 'Not issued yet. Opening it issues the next number.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' );
						/* translators: %s: document label, e.g. Invoice. */
						$label = sprintf( __( 'Create %s', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ), $document->get_label() );
					}
				}
			}

			if ( '' !== $label ) {
				printf(
					'<a class="button bitcpdf-button" href="%1$s" target="_blank" rel="noopener">%2$s <span class="bitcpdf-pdf">PDF</span></a>',
					esc_url( Download_Handler::admin_url( $type, array( $order->get_id() ) ) ),
					esc_html( $label )
				);
			} else {
				echo '<strong>' . esc_html( $document->get_label() ) . '</strong>';
			}
			if ( '' !== $note ) {
				echo '<p class="description">' . esc_html( $note ) . '</p>';
			}
			echo '</div>';
		}

		/**
		 * Fires at the end of the documents meta box (add-ons add their documents here).
		 *
		 * @param \WC_Order $order Order.
		 */
		do_action( 'bitcpdf_order_meta_box_after', $order );

		echo '</div>';
	}

	/**
	 * Buttons in the orders list "Actions" column.
	 *
	 * @param array     $actions Actions.
	 * @param \WC_Order $order   Order.
	 * @return array
	 */
	public function list_actions( $actions, $order ) {
		if ( ! is_array( $actions ) || ! $order instanceof \WC_Order || ! current_user_can( Download_Handler::admin_capability() ) ) {
			return $actions;
		}
		foreach ( $this->admin_documents() as $type => $document ) {
			if ( ! $document->supports( $order ) ) {
				continue;
			}
			if ( $document->is_numbered() && ! $document->get_record( $order ) && method_exists( $document, 'can_issue' ) && is_wp_error( $document->can_issue( $order ) ) ) {
				continue;
			}
			$actions[ 'bitcpdf-' . $type ] = array(
				'url'    => Download_Handler::admin_url( $type, array( $order->get_id() ) ),
				/* translators: %s: document label, e.g. Invoice. */
				'name'   => sprintf( __( '%s (PDF)', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ), $document->get_label() ),
				'action' => 'bitcpdf-' . $type,
			);
		}
		return $actions;
	}

	/**
	 * Bulk actions.
	 *
	 * @param array $actions Actions.
	 * @return array
	 */
	public function bulk_actions( $actions ) {
		if ( ! current_user_can( Download_Handler::admin_capability() ) ) {
			return $actions;
		}
		foreach ( $this->admin_documents() as $type => $document ) {
			if ( $document->show_in_bulk() ) {
				/* translators: %s: document label, e.g. Invoice. */
				$actions[ 'bitcpdf_bulk_' . $type ] = sprintf( __( 'PDF: %s', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ), $document->get_label() );
			}
		}
		return $actions;
	}

	/**
	 * Bulk action handler. The list tables verify their own nonce before this
	 * filter runs; we check the capability and validate every ID.
	 *
	 * Numbers are issued here for the eligible orders. When every order is
	 * eligible the browser goes straight to the PDF; otherwise the list shows
	 * which orders were skipped and why, with a button for the rest.
	 *
	 * @param string $redirect_to Redirect URL.
	 * @param string $action      Action.
	 * @param array  $ids         Order IDs.
	 * @return string
	 */
	public function handle_bulk_action( $redirect_to, $action, $ids ) {
		if ( 0 !== strpos( (string) $action, 'bitcpdf_bulk_' ) ) {
			return $redirect_to;
		}
		// The orders list forms carry the list table nonce: "bulk-orders" (HPOS) or "bulk-posts" (legacy).
		$nonce = isset( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'bulk-orders' ) && ! wp_verify_nonce( $nonce, 'bulk-posts' ) ) {
			wp_die( esc_html__( 'This link has expired. Please go back, reload the page and try again.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ), 403 );
		}
		if ( ! current_user_can( Download_Handler::admin_capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to create documents.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ), 403 );
		}

		$type     = sanitize_key( substr( (string) $action, strlen( 'bitcpdf_bulk_' ) ) );
		$document = Plugin::instance()->documents()->get( $type );
		$ids      = array_values( array_unique( array_filter( array_map( 'absint', (array) $ids ) ) ) );
		if ( ! $document || empty( $ids ) ) {
			return $redirect_to;
		}

		$notice = array(
			'type'    => $type,
			'ok'      => array(),
			'skipped' => array(),
			'error'   => '',
		);

		if ( count( $ids ) > Generator::bulk_limit() ) {
			/* translators: %d: maximum number of orders. */
			$notice['error'] = sprintf( __( 'Please select at most %d orders at once.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ), Generator::bulk_limit() );
			set_transient( 'bitcpdf_bulk_' . get_current_user_id(), $notice, 10 * MINUTE_IN_SECONDS );
			return $redirect_to;
		}

		sort( $ids ); // Oldest orders get the lowest numbers.
		foreach ( $ids as $id ) {
			$order = wc_get_order( $id );
			if ( ! $order || ! $document->supports( $order ) ) {
				continue;
			}
			$ready = $document->prepare( $order, 'bulk' );
			if ( is_wp_error( $ready ) ) {
				$notice['skipped'][ (string) $order->get_order_number() ] = $ready->get_error_message();
			} else {
				$notice['ok'][] = (int) $order->get_id();
			}
		}

		if ( ! empty( $notice['ok'] ) && empty( $notice['skipped'] ) ) {
			// Redirect here: the legacy screen (edit.php) strips "action" from the returned URL.
			wp_safe_redirect( Download_Handler::admin_url( $type, $notice['ok'] ) );
			exit;
		}

		set_transient( 'bitcpdf_bulk_' . get_current_user_id(), $notice, 10 * MINUTE_IN_SECONDS );
		return $redirect_to;
	}

	/**
	 * Result notice of a bulk action with skipped orders.
	 */
	public function bulk_notice() {
		if ( ! $this->is_order_screen() ) {
			return;
		}
		$key    = 'bitcpdf_bulk_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( ! is_array( $notice ) ) {
			return;
		}
		delete_transient( $key );

		$document = Plugin::instance()->documents()->get( (string) $notice['type'] );
		if ( ! $document ) {
			return;
		}

		if ( '' !== $notice['error'] ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $notice['error'] ) . '</p></div>';
			return;
		}

		$class = empty( $notice['ok'] ) ? 'notice-error' : 'notice-warning';
		echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible bitcpdf-bulk-notice"><p><strong>';
		echo esc_html(
			sprintf(
				/* translators: 1: number of skipped orders, 2: document label. */
				_n( '%1$d order was skipped for the %2$s PDF:', '%1$d orders were skipped for the %2$s PDF:', count( $notice['skipped'] ), 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				count( $notice['skipped'] ),
				$document->get_label()
			)
		);
		echo '</strong></p><ul>';
		foreach ( $notice['skipped'] as $number => $message ) {
			/* translators: 1: order number, 2: reason. */
			echo '<li>' . esc_html( sprintf( __( 'Order #%1$s: %2$s', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ), $number, $message ) ) . '</li>';
		}
		echo '</ul>';
		if ( ! empty( $notice['ok'] ) ) {
			printf(
				'<p><a class="button button-primary" href="%1$s" target="_blank" rel="noopener">%2$s</a></p>',
				esc_url( Download_Handler::admin_url( (string) $notice['type'], array_map( 'absint', $notice['ok'] ) ) ),
				esc_html(
					sprintf(
						/* translators: %d: number of orders. */
						_n( 'Open the PDF for the other %d order', 'Open the PDF for the other %d orders', count( $notice['ok'] ), 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
						count( $notice['ok'] )
					)
				)
			);
		}
		echo '</div>';
	}
}
