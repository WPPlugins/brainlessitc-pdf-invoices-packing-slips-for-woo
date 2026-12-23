<?php
/**
 * Packing slip.
 *
 * Override: copy to yourtheme/brainlessitc-pdf-invoices-packing-slips-for-woo/packing-slip/default.php
 *
 * Available: $data (see BrainlessITC\PdfInvoices\Order_Data::build()). A
 * packing slip never shows prices, taxes or payment information.
 *
 * @package BrainlessITC\PdfInvoices
 * @version 1.0.0
 */

defined( 'ABSPATH' ) || exit;

$bitcpdf_store = $data['store'];
$bitcpdf_order = $data['order'];
$bitcpdf_br    = array( 'br' => array() );
?>
<div class="document packing-slip">
	<?php if ( '' !== $data['footer'] ) : ?>
		<div class="page-footer"><?php echo nl2br( esc_html( $data['footer'] ) ); ?></div>
	<?php endif; ?>

	<table class="header">
		<tr>
			<td class="logo">
				<?php if ( '' !== $bitcpdf_store['logo'] ) : ?>
					<img src="<?php echo esc_attr( $bitcpdf_store['logo'] ); ?>" alt="<?php echo esc_attr( $bitcpdf_store['name'] ); ?>" />
				<?php else : ?>
					<div class="store-name-large accent"><?php echo esc_html( $bitcpdf_store['name'] ); ?></div>
				<?php endif; ?>
			</td>
			<td class="store">
				<?php if ( '' !== $bitcpdf_store['logo'] ) : ?>
					<div class="store-name"><?php echo esc_html( $bitcpdf_store['name'] ); ?></div>
				<?php endif; ?>
				<?php foreach ( $bitcpdf_store['address'] as $bitcpdf_line ) : ?>
					<div><?php echo esc_html( $bitcpdf_line ); ?></div>
				<?php endforeach; ?>
				<?php if ( '' !== $bitcpdf_store['phone'] ) : ?>
					<div><?php echo esc_html( $bitcpdf_store['phone'] ); ?></div>
				<?php endif; ?>
				<?php if ( '' !== $bitcpdf_store['email'] ) : ?>
					<div><?php echo esc_html( $bitcpdf_store['email'] ); ?></div>
				<?php endif; ?>
			</td>
		</tr>
	</table>

	<h1 class="doc-title"><?php echo esc_html( $data['document']['title'] ); ?></h1>

	<table class="addresses">
		<tr>
			<td class="address shipping-address">
				<h3><?php esc_html_e( 'Ship to', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ); ?></h3>
				<div class="ship-to"><?php echo wp_kses( $data['delivery_address_html'], $bitcpdf_br ); ?></div>
				<?php if ( '' !== $data['phone'] ) : ?>
					<div class="contact"><?php echo esc_html( $data['phone'] ); ?></div>
				<?php endif; ?>
				<?php if ( '' !== $data['email'] ) : ?>
					<div class="contact"><?php echo esc_html( $data['email'] ); ?></div>
				<?php endif; ?>
			</td>
			<td class="address billing-address">
				<?php if ( '' !== $data['billing_address_html'] ) : ?>
					<h3><?php esc_html_e( 'Billing address', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ); ?></h3>
					<?php echo wp_kses( $data['billing_address_html'], $bitcpdf_br ); ?>
				<?php endif; ?>
			</td>
			<td class="order-data">
				<table>
					<tr><th><?php esc_html_e( 'Order number', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ); ?></th><td><?php echo esc_html( $bitcpdf_order['number'] ); ?></td></tr>
					<tr><th><?php esc_html_e( 'Order date', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ); ?></th><td><?php echo esc_html( $bitcpdf_order['date'] ); ?></td></tr>
					<?php if ( '' !== $bitcpdf_order['shipping_method'] ) : ?>
						<tr><th><?php esc_html_e( 'Shipping method', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ); ?></th><td><?php echo esc_html( $bitcpdf_order['shipping_method'] ); ?></td></tr>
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
				<th class="col-product"><?php esc_html_e( 'Product', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ); ?></th>
				<?php if ( $data['show']['weight'] ) : ?>
					<th class="col-weight"><?php esc_html_e( 'Weight', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ); ?></th>
				<?php endif; ?>
				<th class="col-qty"><?php esc_html_e( 'Qty', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ); ?></th>
				<th class="col-check"><?php esc_html_e( 'Packed', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ); ?></th>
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
					<?php if ( $data['show']['weight'] ) : ?>
						<td class="col-weight"><?php echo esc_html( '' !== $bitcpdf_item['weight'] ? $bitcpdf_item['weight'] . ' ' . $data['weight_unit'] : '' ); ?></td>
					<?php endif; ?>
					<td class="col-qty">
						<?php
						// Quantity still to ship: ordered minus refunded.
						echo esc_html( wc_stock_amount( max( 0, (float) $bitcpdf_item['quantity'] - (float) $bitcpdf_item['refunded_qty'] ) ) );
						?>
					</td>
					<td class="col-check"><span class="checkbox">&nbsp;</span></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>

	<?php if ( '' !== $bitcpdf_order['customer_note'] ) : ?>
		<div class="customer-note">
			<h3><?php esc_html_e( 'Customer note', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ); ?></h3>
			<p><?php echo nl2br( esc_html( $bitcpdf_order['customer_note'] ) ); ?></p>
		</div>
	<?php endif; ?>

	<?php
	/** This action is documented in templates/invoice/classic.php */
	do_action( 'bitcpdf_template_after_totals', $data );
	?>
</div>
