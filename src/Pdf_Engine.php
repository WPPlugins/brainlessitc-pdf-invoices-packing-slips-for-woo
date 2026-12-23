<?php
/**
 * PDF engine (bundled Dompdf).
 *
 * @package BrainlessITC\PdfInvoices
 */

namespace BrainlessITC\PdfInvoices;

defined( 'ABSPATH' ) || exit;

/**
 * Converts the rendered HTML into a PDF with Dompdf.
 *
 * Security settings: remote resources disabled (only local files and data
 * URIs), inline PHP and JavaScript disabled, file access limited ("chroot")
 * to this plugin and the uploads folder. Fonts are bundled (DejaVu Sans), so
 * nothing is loaded from the internet.
 */
final class Pdf_Engine {

	/**
	 * Whether the PDF library can be loaded.
	 *
	 * @return bool
	 */
	public static function is_available() {
		// Already loaded (by us or by another plugin bundling a compatible Dompdf).
		if ( class_exists( '\Dompdf\Dompdf', false ) ) {
			return true;
		}
		$autoload = BITCPDF_PATH . 'vendor/autoload.php';
		if ( ! is_readable( $autoload ) || ! is_readable( BITCPDF_PATH . 'vendor/dompdf/dompdf/src/Dompdf.php' ) ) {
			return false;
		}
		require_once $autoload;
		return class_exists( '\Dompdf\Dompdf' );
	}

	/**
	 * Library version (for the status box).
	 *
	 * @return string
	 */
	public static function library_version() {
		if ( ! self::is_available() ) {
			return '';
		}
		$file = BITCPDF_PATH . 'vendor/dompdf/dompdf/VERSION';
		return is_readable( $file ) ? trim( (string) Temp_Files::fs()->get_contents( $file ) ) : '';
	}

	/**
	 * Render HTML fragments (one per document) into a single PDF.
	 *
	 * @param string[] $fragments   HTML body fragments; each starts on a new page.
	 * @param string   $css         Stylesheet.
	 * @param array    $args        paper (a4|letter or array( width, height ) in points), page_numbers (bool), title (string).
	 * @return string|\WP_Error PDF data.
	 */
	public function render( array $fragments, $css, array $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'paper'        => Settings::get( 'paper_size', 'a4' ),
				'page_numbers' => true,
				'title'        => '',
			)
		);

		if ( ! self::is_available() ) {
			return new \WP_Error( 'bitcpdf_library', __( 'The PDF library is missing. Please reinstall the plugin.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) );
		}
		if ( ! Temp_Files::protect_dirs() ) {
			return new \WP_Error( 'bitcpdf_tmp', __( 'The folder uploads/bitcpdf could not be created. Check the permissions of the uploads folder.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) );
		}

		$pages = array();
		foreach ( array_values( $fragments ) as $i => $fragment ) {
			$pages[] = '<div class="bitcpdf-page' . ( $i > 0 ? ' bitcpdf-page-break' : '' ) . '">' . $fragment . '</div>';
		}

		$html  = '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>';
		$html .= '<title>' . esc_html( $args['title'] ) . '</title></head><body>' . implode( '', $pages ) . '</body></html>';

		$uploads = wp_upload_dir( null, false );

		// PDF rendering needs ~25 MB per document plus ~1 MB per extra order in a bulk PDF:
		// use the higher admin memory limit (WP_MAX_MEMORY_LIMIT) and more time when allowed.
		wp_raise_memory_limit( 'bitcpdf' );
		if ( function_exists( 'wc_set_time_limit' ) ) {
			wc_set_time_limit( 120 );
		}

		// Anything the PDF library prints (e.g. PHP notices) is captured and discarded so it cannot corrupt the PDF.
		ob_start();
		try {
			$options = new \Dompdf\Options();
			$options->setIsRemoteEnabled( false );
			$options->setIsPhpEnabled( false );
			$options->setIsJavascriptEnabled( false );
			$options->setIsHtml5ParserEnabled( true );
			$options->setIsFontSubsettingEnabled( true );
			$options->setAllowedProtocols( array( 'file://', 'data://' ) );
			$options->setChroot( array( realpath( BITCPDF_PATH ), realpath( $uploads['basedir'] ) ) );
			$options->setFontDir( BITCPDF_PATH . 'vendor/dompdf/dompdf/lib/fonts' );
			$options->setFontCache( Temp_Files::font_cache_dir() );
			$options->setTempDir( Temp_Files::tmp_dir() );
			$options->setDefaultFont( 'helvetica' === Settings::get( 'font' ) ? 'Helvetica' : 'DejaVu Sans' );
			$options->setDpi( 96 );

			/**
			 * Filter the Dompdf options (advanced).
			 *
			 * @param \Dompdf\Options $options Options.
			 */
			$options = apply_filters( 'bitcpdf_dompdf_options', $options );

			$dompdf = new \Dompdf\Dompdf( $options );
			$dompdf->loadHtml( $html, 'UTF-8' );
			$dompdf->getCss()->load_css( $css );
			if ( is_array( $args['paper'] ) && 2 === count( $args['paper'] ) ) {
				$dompdf->setPaper( array( 0, 0, (float) $args['paper'][0], (float) $args['paper'][1] ) );
			} else {
				$dompdf->setPaper( 'letter' === $args['paper'] ? 'letter' : 'a4', 'portrait' );
			}
			$dompdf->render();

			if ( $args['page_numbers'] ) {
				$this->add_page_numbers( $dompdf );
			}

			$pdf = $dompdf->output( array( 'compress' => 1 ) );
		} catch ( \Throwable $e ) {
			ob_end_clean();
			Logger::log( 'PDF rendering failed: ' . $e->getMessage(), 'error' );
			return new \WP_Error( 'bitcpdf_render', __( 'The PDF could not be generated. Details were written to WooCommerce > Status > Logs.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) );
		}
		ob_end_clean();

		if ( ! is_string( $pdf ) || 0 !== strpos( $pdf, '%PDF' ) ) {
			Logger::log( 'PDF rendering returned no PDF data.', 'error' );
			return new \WP_Error( 'bitcpdf_render', __( 'The PDF could not be generated.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) );
		}

		return $pdf;
	}

	/**
	 * "Page X of Y" at the bottom right, only when there is more than one page.
	 *
	 * @param \Dompdf\Dompdf $dompdf Rendered document.
	 */
	private function add_page_numbers( $dompdf ) {
		$canvas = $dompdf->getCanvas();
		if ( $canvas->get_page_count() < 2 ) {
			return;
		}
		$font = $dompdf->getFontMetrics()->getFont( 'helvetica' === Settings::get( 'font' ) ? 'Helvetica' : 'DejaVu Sans' );
		/* translators: Do not translate {PAGE_NUM} and {PAGE_COUNT}. */
		$text = __( 'Page {PAGE_NUM} of {PAGE_COUNT}', 'brainlessitc-pdf-invoices-packing-slips-for-woo' );
		$canvas->page_text( $canvas->get_width() - 110, $canvas->get_height() - 28, $text, $font, 7.5, array( 0.45, 0.45, 0.45 ) );
	}
}
