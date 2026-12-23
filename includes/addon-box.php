<?php
/**
 * Small information box on the plugin's own settings page about the
 * separately sold add-on. It is only shown on this page (WordPress.org
 * guideline 11) and the free plugin contains none of the add-on's code.
 *
 * @package BrainlessITC\PdfInvoices
 */

defined( 'ABSPATH' ) || exit;

// The SDK's Add-Ons screen when available, otherwise the add-on's documentation page.
$bitcpdf_addon_url = ( function_exists( 'bitcpdf_fs' ) && bitcpdf_fs() ) ? bitcpdf_fs()->get_addons_url() : 'https://brainlessitc.github.io/wpplugins/brainlessitc-pdf-invoices-packing-slips-for-woo/pro.htm';
?>
<div class="bitcpdf-card bitcpdf-addon">
	<h2><?php esc_html_e( 'Need more documents?', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ); ?></h2>
	<p><?php esc_html_e( 'The separate Pro add-on adds:', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ); ?></p>
	<ul>
		<li><?php esc_html_e( 'Credit notes for refunds', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ); ?></li>
		<li><?php esc_html_e( 'Proforma invoices and shipping labels', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ); ?></li>
		<li><?php esc_html_e( 'More invoice layouts', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ); ?></li>
		<li><?php esc_html_e( 'Yearly or monthly number resets', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ); ?></li>
		<li><?php esc_html_e( 'Custom fields and product images', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ); ?></li>
		<li><?php esc_html_e( 'PDF archive and ZIP export', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ); ?></li>
	</ul>
	<?php if ( '' !== $bitcpdf_addon_url ) : ?>
		<p><a href="<?php echo esc_url( $bitcpdf_addon_url ); ?>" class="button"><?php esc_html_e( 'Learn more', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ); ?></a></p>
	<?php endif; ?>
</div>
