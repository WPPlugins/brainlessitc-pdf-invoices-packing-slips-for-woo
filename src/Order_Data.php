<?php
/**
 * Prepares the data printed on a document.
 *
 * @package BrainlessITC\PdfInvoices
 */

namespace BrainlessITC\PdfInvoices;

use BrainlessITC\PdfInvoices\Documents\Document;

defined( 'ABSPATH' ) || exit;

/**
 * Turns an order into a plain array for the templates. All values are read
 * through the WooCommerce CRUD API (works with HPOS and legacy storage).
 *
 * Text values are plain text (escape with esc_html in templates). Keys ending
 * in `_html` contain WooCommerce price/address HTML (print with wp_kses_post()).
 */
final class Order_Data {

	/**
	 * Build the template data.
	 *
	 * @param \WC_Abstract_Order $order    Order.
	 * @param Document           $document Document.
	 * @return array
	 */
	public static function build( $order, Document $document ) {
		$prefix      = $document->get_settings_prefix();
		$show        = static function ( $key ) use ( $prefix ) {
			return Settings::enabled( $prefix . $key );
		};
		$date_format = Document::date_format();
		$record      = $document->get_record( $order );
		$currency    = $order->get_currency();
		$tax_display = 'incl' === Settings::get( 'tax_display' ) ? 'incl' : 'excl';

		$created = $order->get_date_created();

		$data = array(
			'document'              => array(
				'type'         => $document->get_type(),
				'title'        => $document->get_title( $order ),
				'number'       => $record ? $record->number_formatted : '',
				'date'         => $record ? wc_format_datetime( $record->get_date(), $date_format ) : '',
				'number_label' => sprintf(
					/* translators: %s: document label, e.g. Invoice. */
					__( '%s number', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
					$document->get_label()
				),
				'date_label'   => sprintf(
					/* translators: %s: document label, e.g. Invoice. */
					__( '%s date', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
					$document->get_label()
				),
			),
			'store'                 => self::store(),
			'order'                 => array(
				'id'              => (int) $order->get_id(),
				'number'          => self::number( $order ),
				'date'            => $created ? wc_format_datetime( $created, $date_format ) : '',
				'status'          => wc_get_order_status_name( $order->get_status() ),
				'currency'        => $currency,
				'payment_method'  => ( $order instanceof \WC_Order && $show( 'show_payment_method' ) ) ? wp_strip_all_tags( $order->get_payment_method_title() ) : '',
				'shipping_method' => ( $order instanceof \WC_Order && $show( 'show_shipping_method' ) ) ? wp_strip_all_tags( $order->get_shipping_method() ) : '',
				'customer_note'   => ( $order instanceof \WC_Order && $show( 'show_customer_note' ) ) ? wp_strip_all_tags( $order->get_customer_note() ) : '',
			),
			'billing_address_html'  => '',
			'shipping_address_html' => '',
			'email'                 => '',
			'phone'                 => '',
			'items'                 => array(),
			'totals'                => array(),
			'has_tax_column'        => false,
			'notes'                 => '',
			'footer'                => $document->get_footer_text(),
			'show'                  => array(
				'sku'              => $show( 'show_sku' ),
				'item_meta'        => $show( 'show_item_meta' ),
				'weight'           => $show( 'show_weight' ),
				// Invoices always show the billing address; packing slips always the shipping address.
				'billing_address'  => '' === $prefix ? true : $show( 'show_billing' ),
				'shipping_address' => '' === $prefix ? $show( 'show_shipping_address' ) : true,
			),
			'weight_unit'           => get_option( 'woocommerce_weight_unit', 'kg' ),
		);

		if ( $order instanceof \WC_Order ) {
			if ( $data['show']['billing_address'] ) {
				$data['billing_address_html'] = (string) $order->get_formatted_billing_address();
			}
			if ( $data['show']['shipping_address'] && $order->has_shipping_address() ) {
				$data['shipping_address_html'] = (string) $order->get_formatted_shipping_address();
			}
			$data['email'] = $show( 'show_email' ) ? sanitize_email( $order->get_billing_email() ) : '';
			$data['phone'] = $show( 'show_phone' ) ? wp_strip_all_tags( $order->get_billing_phone() ) : '';
		}

		// Items.
		$order_has_tax = wc_tax_enabled() && (float) $order->get_total_tax() > 0;
		foreach ( $order->get_items( 'line_item' ) as $item_id => $item ) {
			if ( ! $item instanceof \WC_Order_Item_Product ) {
				continue;
			}
			$product = $item->get_product();
			$qty     = (float) $item->get_quantity();

			$row = array(
				'id'           => (int) $item_id,
				'name'         => wp_strip_all_tags( $item->get_name() ),
				'sku'          => ( $product && $data['show']['sku'] ) ? wp_strip_all_tags( (string) $product->get_sku() ) : '',
				'meta'         => $data['show']['item_meta'] ? self::item_meta( $item ) : array(),
				'quantity'     => wc_stock_amount( $qty ),
				'refunded_qty' => 0,
				'weight'       => ( $product && $data['show']['weight'] && $product->has_weight() ) ? wc_format_localized_decimal( (float) $product->get_weight() * $qty ) : '',
				'price_html'   => '',
				'tax_html'     => '',
				'total_html'   => '',
			);

			if ( $order instanceof \WC_Order ) {
				$row['refunded_qty'] = abs( (float) $order->get_qty_refunded_for_item( $item_id ) );
				$row['price_html']   = wc_price( (float) $order->get_item_subtotal( $item, 'incl' === $tax_display, true ), array( 'currency' => $currency ) );
				$row['tax_html']     = wc_price( (float) $item->get_subtotal_tax(), array( 'currency' => $currency ) );
				$line                = (float) $item->get_subtotal() + ( 'incl' === $tax_display ? (float) $item->get_subtotal_tax() : 0 );
				$row['total_html']   = wc_price( $line, array( 'currency' => $currency ) );
			}

			/**
			 * Filter one item row of a document.
			 *
			 * @param array                  $row      Row.
			 * @param \WC_Order_Item_Product $item     Item.
			 * @param \WC_Abstract_Order     $order    Order.
			 * @param Document               $document Document.
			 */
			$data['items'][] = apply_filters( 'bitcpdf_document_item', $row, $item, $order, $document );
		}
		$data['has_tax_column'] = $order_has_tax && 'excl' === $tax_display;

		if ( $order instanceof \WC_Order ) {
			$data['totals'] = self::totals( $order, $tax_display );
		}

		$data = $document->filter_data( $order, $data );

		/**
		 * Filter all data handed to a document template.
		 *
		 * @param array              $data     Data.
		 * @param \WC_Abstract_Order $order    Order.
		 * @param Document           $document Document.
		 */
		return apply_filters( 'bitcpdf_template_data', $data, $order, $document );
	}

	/**
	 * Order number to print; for a refund, the number of its order.
	 *
	 * @param \WC_Abstract_Order $order Order or refund.
	 * @return string
	 */
	public static function number( $order ) {
		if ( method_exists( $order, 'get_order_number' ) ) {
			return (string) $order->get_order_number();
		}
		$parent = $order->get_parent_id() ? wc_get_order( $order->get_parent_id() ) : false;
		return $parent && method_exists( $parent, 'get_order_number' ) ? (string) $parent->get_order_number() : (string) $order->get_id();
	}

	/**
	 * Store details from the settings (falling back to WooCommerce/site data).
	 *
	 * @return array
	 */
	public static function store() {
		$name    = (string) Settings::get( 'store_name', '' );
		$address = (string) Settings::get( 'store_address', '' );

		if ( '' === trim( $address ) && function_exists( 'WC' ) && WC()->countries ) {
			$countries = WC()->countries;
			$formatted = $countries->get_formatted_address(
				array(
					'address_1' => $countries->get_base_address(),
					'address_2' => $countries->get_base_address_2(),
					'city'      => $countries->get_base_city(),
					'state'     => $countries->get_base_state(),
					'postcode'  => $countries->get_base_postcode(),
					'country'   => $countries->get_base_country(),
				)
			);
			$address   = implode( "\n", array_map( 'wp_strip_all_tags', preg_split( '#<br\s*/?>#i', (string) $formatted ) ) );
		}

		$lines = array_values( array_filter( array_map( 'trim', explode( "\n", $address ) ), 'strlen' ) );

		return array(
			'name'      => '' !== trim( $name ) ? $name : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'address'   => $lines,
			'email'     => (string) Settings::get( 'store_email', '' ),
			'phone'     => (string) Settings::get( 'store_phone', '' ),
			'website'   => (string) Settings::get( 'store_website', '' ),
			'tax_label' => (string) Settings::get( 'store_tax_label', '' ),
			'tax_id'    => (string) Settings::get( 'store_tax_id', '' ),
			'extra'     => array_values( array_filter( array_map( 'trim', explode( "\n", (string) Settings::get( 'store_extra', '' ) ) ), 'strlen' ) ),
			'logo'      => self::logo_path(),
		);
	}

	/**
	 * Local file path of the logo (a JPEG/PNG/GIF inside the uploads folder).
	 *
	 * @return string
	 */
	public static function logo_path() {
		$id = absint( Settings::get( 'logo_id', 0 ) );
		if ( ! $id || ! wp_attachment_is_image( $id ) ) {
			return '';
		}

		$file = get_attached_file( $id );
		// Prefer a resized copy for very large uploads (smaller PDFs).
		$meta = wp_get_attachment_metadata( $id );
		if ( is_array( $meta ) && ! empty( $meta['width'] ) && (int) $meta['width'] > 800 ) {
			$resized = image_get_intermediate_size( $id, 'medium_large' );
			if ( ! $resized ) {
				$resized = image_get_intermediate_size( $id, 'large' );
			}
			if ( $resized && ! empty( $resized['path'] ) ) {
				$uploads = wp_upload_dir( null, false );
				$file    = trailingslashit( $uploads['basedir'] ) . $resized['path'];
			}
		}

		if ( ! $file || ! is_readable( $file ) ) {
			return '';
		}
		$type = wp_check_filetype( $file );
		if ( ! in_array( $type['type'], array( 'image/jpeg', 'image/png', 'image/gif' ), true ) ) {
			return '';
		}
		// Must be inside the uploads folder (the PDF engine may only read there).
		$uploads = wp_upload_dir( null, false );
		$base    = wp_normalize_path( realpath( $uploads['basedir'] ) );
		$real    = wp_normalize_path( (string) realpath( $file ) );
		if ( '' === $base || 0 !== strpos( $real, $base . '/' ) ) {
			return '';
		}
		return $real;
	}

	/**
	 * Visible item meta (variation attributes, add-on fields) as plain text.
	 *
	 * @param \WC_Order_Item_Product $item Item.
	 * @return array<int,array{label:string,value:string}>
	 */
	public static function item_meta( $item ) {
		$meta = array();
		foreach ( $item->get_formatted_meta_data( '_', false ) as $entry ) {
			$label = trim( wp_strip_all_tags( (string) $entry->display_key ) );
			$value = trim( wp_strip_all_tags( (string) $entry->display_value ) );
			if ( '' === $label && '' === $value ) {
				continue;
			}
			$meta[] = array(
				'label' => $label,
				'value' => $value,
			);
		}
		return $meta;
	}

	/**
	 * Totals rows. The original order total is always shown unchanged;
	 * refunds are listed below it with the resulting net total.
	 *
	 * @param \WC_Order $order       Order.
	 * @param string    $tax_display incl|excl.
	 * @return array<string,array{label:string,value_html:string}>
	 */
	public static function totals( $order, $tax_display ) {
		$rows = array();
		foreach ( $order->get_order_item_totals( $tax_display ) as $key => $total ) {
			if ( 'payment_method' === $key ) {
				continue; // Printed in the order details.
			}
			if ( 0 === strpos( $key, 'refund_' ) && ! Settings::enabled( 'show_refunds' ) ) {
				continue;
			}
			$rows[ $key ] = array(
				'label'      => rtrim( wp_strip_all_tags( (string) $total['label'] ), ': ' ),
				'value_html' => (string) $total['value'],
			);
		}

		// Original total without the strike-through WooCommerce adds after refunds.
		if ( isset( $rows['order_total'] ) ) {
			$rows['order_total']['value_html'] = (string) $order->get_formatted_order_total( $tax_display, false );
		}

		$refunded = (float) $order->get_total_refunded();
		if ( $refunded > 0 && Settings::enabled( 'show_refunds' ) ) {
			$rows['bitcpdf_net_total'] = array(
				'label'      => __( 'Net total after refunds', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'value_html' => wc_price( (float) $order->get_total() - $refunded, array( 'currency' => $order->get_currency() ) ),
			);
		}

		/**
		 * Filter the totals rows of a document.
		 *
		 * @param array     $rows        Rows.
		 * @param \WC_Order $order       Order.
		 * @param string    $tax_display incl|excl.
		 */
		return apply_filters( 'bitcpdf_document_totals', $rows, $order, $tax_display );
	}
}
