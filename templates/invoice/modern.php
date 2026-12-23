<?php
/**
 * Invoice – Modern layout.
 *
 * Override: copy to yourtheme/brainlessitc-pdf-invoices-packing-slips-for-woo/invoice/modern.php
 *
 * Available: $data (see BrainlessITC\PdfInvoices\Order_Data::build()). Text
 * values are plain text; keys ending in _html contain WooCommerce HTML.
 *
 * @package BrainlessITC\PdfInvoices
 * @version 1.0.0
 */

defined( 'ABSPATH' ) || exit;

$bitcpdf_doc   = $data['document'];
$bitcpdf_store = $data['store'];
$bitcpdf_order = $data['order'];
$bitcpdf_br    = array( 'br' => array() );
?>
<div class="document invoice modern">
	<?php if ( '' !== $data['footer'] ) : ?>
		<div class="page-footer"><?php echo nl2br( esc_html( $data['footer'] ) ); ?></div>
	<?php endif; ?>

	<table class="band accent-bg">
		<tr>
			<td class="band-title">
				<div class="band-doc"><?php echo esc_html( $bitcpdf_doc['title'] ); ?></div>
				<?php if ( '' !== $bitcpdf_doc['number'] ) : ?>
					<div class="band-number"><?php echo esc_html( $bitcpdf_doc['number'] ); ?></div>
				<?php endif; ?>
			</td>
			<td class="band-logo">
				<?php if ( '' !== $bitcpdf_store['logo'] ) : ?>
					<div class="logo logo-on-band"><img src="<?php echo esc_attr( $bitcpdf_store['logo'] ); ?>" alt="<?php echo esc_attr( $bitcpdf_store['name'] ); ?>" /></div>
				<?php else : ?>
					<div class="band-store"><?php echo esc_html( $bitcpdf_store['name'] ); ?></div>
				<?php endif; ?>
			</td>
		</tr>
	</table>

	<table class="cards">
		<tr>
			<td class="card">
				<h3 class="accent"><?php esc_html_e( 'From', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ); ?></h3>
				<div class="strong"><?php echo esc_html( $bitcpdf_store['name'] ); ?></div>
				<?php foreach ( $bitcpdf_store['address'] as $bitcpdf_line ) : ?>
					<div><?php echo esc_html( $bitcpdf_line ); ?></div>
				<?php endforeach; ?>
				<?php if ( '' !== $bitcpdf_store['phone'] ) : ?>
					<div><?php echo esc_html( $bitcpdf_store['phone'] ); ?></div>
				<?php endif; ?>
				<?php if ( '' !== $bitcpdf_store['email'] ) : ?>
					<div><?php echo esc_html( $bitcpdf_store['email'] ); ?></div>
				<?php endif; ?>
				<?php if ( '' !== $bitcpdf_store['website'] ) : ?>
					<div><?php echo esc_html( preg_replace( '#^https?://#', '', untrailingslashit( $bitcpdf_store['website'] ) ) ); ?></div>
				<?php endif; ?>
				<?php if ( '' !== $bitcpdf_store['tax_id'] ) : ?>
					<div><?php echo esc_html( trim( $bitcpdf_store['tax_label'] . ' ' . $bitcpdf_store['tax_id'] ) ); ?></div>
				<?php endif; ?>
				<?php foreach ( $bitcpdf_store['extra'] as $bitcpdf_line ) : ?>
					<div><?php echo esc_html( $bitcpdf_line ); ?></div>
				<?php endforeach; ?>
			</td>
			<td class="card">
				<h3 class="accent"><?php esc_html_e( 'Bill to', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ); ?></h3>
				<?php echo wp_kses( $data['billing_address_html'], $bitcpdf_br ); ?>
				<?php if ( '' !== $data['email'] ) : ?>
					<div class="contact"><?php echo esc_html( $data['email'] ); ?></div>
				<?php endif; ?>
				<?php if ( '' !== $data['phone'] ) : ?>
					<div class="contact"><?php echo esc_html( $data['phone'] ); ?></div>
				<?php endif; ?>
				<?php if ( '' !== $data['shipping_address_html'] ) : ?>
					<h3 class="accent spaced"><?php esc_html_e( 'Ship to', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ); ?></h3>
					<?php echo wp_kses( $data['shipping_address_html'], $bitcpdf_br ); ?>
				<?php endif; ?>
			</td>
			<td class="card card-details">
				<h3 class="accent"><?php esc_html_e( 'Details', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ); ?></h3>
				<table>
					<?php if ( '' !== $bitcpdf_doc['date'] ) : ?>
						<tr><th><?php echo esc_html( $bitcpdf_doc['date_label'] ); ?></th><td><?php echo esc_html( $bitcpdf_doc['date'] ); ?></td></tr>
					<?php endif; ?>
					<tr><th><?php esc_html_e( 'Order number', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ); ?></th><td><?php echo esc_html( $bitcpdf_order['number'] ); ?></td></tr>
					<tr><th><?php esc_html_e( 'Order date', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ); ?></th><td><?php echo esc_html( $bitcpdf_order['date'] ); ?></td></tr>
					<?php if ( '' !== $bitcpdf_order['payment_method'] ) : ?>
						<tr><th><?php esc_html_e( 'Payment', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ); ?></th><td><?php echo esc_html( $bitcpdf_order['payment_method'] ); ?></td></tr>
					<?php endif; ?>
					<?php if ( '' !== $bitcpdf_order['shipping_method'] ) : ?>
						<tr><th><?php esc_html_e( 'Shipping', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ); ?></th><td><?php echo esc_html( $bitcpdf_order['shipping_method'] ); ?></td></tr>
					<?php endif; ?>
				</table>
			</td>
		</tr>
	</table>

	<?php
	/** This action is documented in templates/invoice/classic.php */
	do_action( 'bitcpdf_template_before_items', $data );
	?>

	<table class="items">
		<thead>
			<tr>
				<th class="col-product"><?php esc_html_e( 'Description', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ); ?></th>
				<th class="col-qty"><?php esc_html_e( 'Qty', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ); ?></th>
				<th class="col-price"><?php esc_html_e( 'Unit price', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ); ?></th>
				<?php if ( $data['has_tax_column'] ) : ?>
					<th class="col-tax"><?php esc_html_e( 'Tax', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ); ?></th>
				<?php endif; ?>
				<th class="col-total"><?php esc_html_e( 'Amount', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $data['items'] as $bitcpdf_item ) : ?>
				<tr>
					<td class="col-product">
						<div class="item-name"><?php echo esc_html( $bitcpdf_item['name'] ); ?></div>
						<?php if ( '' !== $bitcpdf_item['sku'] ) : ?>
							<div class="item-sku"><?php esc_html_e( 'SKU:', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ); ?> <?php echo esc_html( $bitcpdf_item['sku'] ); ?></div>
						<?php endif; ?>
						<?php foreach ( $bitcpdf_item['meta'] as $bitcpdf_meta ) : ?>
							<div class="item-meta"><?php echo esc_html( $bitcpdf_meta['label'] ); ?>: <?php echo esc_html( $bitcpdf_meta['value'] ); ?></div>
						<?php endforeach; ?>
						<?php
						/** This action is documented in templates/invoice/classic.php */
						do_action( 'bitcpdf_template_item_after_meta', $bitcpdf_item, $data );
						?>
					</td>
					<td class="col-qty">
						<?php echo esc_html( $bitcpdf_item['quantity'] ); ?>
						<?php if ( $bitcpdf_item['refunded_qty'] > 0 ) : ?>
							<div class="item-refunded">
								<?php
								/* translators: %s: refunded quantity. */
								echo esc_html( sprintf( __( '%s refunded', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ), wc_stock_amount( $bitcpdf_item['refunded_qty'] ) ) );
								?>
							</div>
						<?php endif; ?>
					</td>
					<td class="col-price"><?php echo wp_kses_post( $bitcpdf_item['price_html'] ); ?></td>
					<?php if ( $data['has_tax_column'] ) : ?>
						<td class="col-tax"><?php echo wp_kses_post( $bitcpdf_item['tax_html'] ); ?></td>
					<?php endif; ?>
					<td class="col-total"><?php echo wp_kses_post( $bitcpdf_item['total_html'] ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>

	<table class="summary">
		<tr>
			<td class="summary-notes">
				<?php if ( '' !== $bitcpdf_order['customer_note'] ) : ?>
					<h3 class="accent"><?php esc_html_e( 'Customer note', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ); ?></h3>
					<p><?php echo nl2br( esc_html( $bitcpdf_order['customer_note'] ) ); ?></p>
				<?php endif; ?>
				<?php if ( '' !== $data['notes'] ) : ?>
					<h3 class="accent"><?php esc_html_e( 'Notes', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ); ?></h3>
					<p><?php echo nl2br( esc_html( $data['notes'] ) ); ?></p>
				<?php endif; ?>
			</td>
			<td class="summary-totals">
				<table class="totals">
					<?php foreach ( $data['totals'] as $bitcpdf_key => $bitcpdf_total ) : ?>
						<tr class="<?php echo esc_attr( sanitize_html_class( $bitcpdf_key ) ); ?>">
							<th><?php echo esc_html( $bitcpdf_total['label'] ); ?></th>
							<td><?php echo wp_kses_post( $bitcpdf_total['value_html'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</table>
			</td>
		</tr>
	</table>

	<?php
	/** This action is documented in templates/invoice/classic.php */
	do_action( 'bitcpdf_template_after_totals', $data );
	?>
</div>
