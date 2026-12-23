<?php
/**
 * PDF template registry and rendering.
 *
 * @package BrainlessITC\PdfInvoices
 */

namespace BrainlessITC\PdfInvoices;

defined( 'ABSPATH' ) || exit;

/**
 * Templates are plain PHP files that only print the prepared data (no order
 * queries, no business logic). Styles live in separate CSS files that are
 * handed to the PDF engine directly.
 *
 * Themes can override a template by copying it to
 * `yourtheme/brainlessitc-pdf-invoices-packing-slips-for-woo/<path>`, e.g.
 * `…/invoice/classic.php`.
 */
final class Templates {

	/**
	 * Invoice layouts.
	 *
	 * @return array<string,array{label:string,template:string,css:string[]}>
	 */
	public static function invoice_templates() {
		$templates = array(
			'classic' => array(
				'label'    => __( 'Classic', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'template' => 'invoice/classic.php',
				'css'      => array( BITCPDF_PATH . 'assets/pdf/base.css', BITCPDF_PATH . 'assets/pdf/classic.css' ),
			),
			'modern'  => array(
				'label'    => __( 'Modern', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'template' => 'invoice/modern.php',
				'css'      => array( BITCPDF_PATH . 'assets/pdf/base.css', BITCPDF_PATH . 'assets/pdf/modern.css' ),
			),
		);

		/**
		 * Filter the invoice layouts. Add-ons can register more layouts; give
		 * `template` as an absolute path to a PHP file of the add-on.
		 *
		 * @param array $templates Key => label, template, css.
		 */
		return apply_filters( 'bitcpdf_invoice_templates', $templates );
	}

	/**
	 * Layout choices for the settings select.
	 *
	 * @return array<string,string>
	 */
	public static function invoice_template_options() {
		$options = array();
		foreach ( self::invoice_templates() as $key => $template ) {
			$options[ $key ] = $template['label'];
		}
		return $options;
	}

	/**
	 * Resolve a template to a file: theme override, absolute path from an
	 * add-on, or the bundled file.
	 *
	 * @param string $template Relative path (e.g. invoice/classic.php) or absolute path.
	 * @return string Empty string when not found.
	 */
	public static function locate( $template ) {
		$template = wp_normalize_path( (string) $template );
		// Only .php files and no "../" path segments (no directory traversal).
		if ( '.php' !== substr( $template, -4 ) || preg_match( '#(^|/)\.\.(/|$)#', $template ) ) {
			return '';
		}

		// Absolute path ("/…" or "C:/…" after normalizing) given by an add-on.
		if ( preg_match( '#^([a-zA-Z]:)?/#', $template ) ) {
			$file = $template;
		} else {
			$file = locate_template( array( BITCPDF_SLUG . '/' . $template ) );
			if ( ! $file ) {
				$file = BITCPDF_PATH . 'templates/' . $template;
			}
		}

		/**
		 * Filter the resolved template file.
		 *
		 * @param string $file     Absolute path.
		 * @param string $template Requested template.
		 */
		$file = apply_filters( 'bitcpdf_template_file', $file, $template );

		return ( is_string( $file ) && is_readable( $file ) ) ? $file : '';
	}

	/**
	 * Render a template to an HTML fragment.
	 *
	 * @param string $template Template (see locate()).
	 * @param array  $data     Prepared document data (available as $data in the template).
	 * @return string|\WP_Error
	 */
	public static function render( $template, array $data ) {
		$file = self::locate( $template );
		if ( '' === $file ) {
			/* translators: %s: template path. */
			return new \WP_Error( 'bitcpdf_template', sprintf( __( 'The PDF template %s was not found.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ), $template ) );
		}

		ob_start();
		try {
			include $file;
		} catch ( \Throwable $e ) {
			ob_end_clean();
			Logger::log( 'Template error in ' . basename( $file ) . ': ' . $e->getMessage(), 'error' );
			return new \WP_Error( 'bitcpdf_template', __( 'The PDF template could not be rendered.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) );
		}
		return (string) ob_get_clean();
	}

	/**
	 * Build the stylesheet for a document from its CSS files plus the
	 * settings (accent color, font, logo size).
	 *
	 * @param string[] $files CSS files.
	 * @return string
	 */
	public static function css( array $files ) {
		$css = '';
		$fs  = Temp_Files::fs();
		foreach ( $files as $file ) {
			$file = wp_normalize_path( (string) $file );
			if ( '.css' === substr( $file, -4 ) && is_readable( $file ) ) {
				$css .= $fs->get_contents( $file ) . "\n";
			}
		}

		$accent = sanitize_hex_color( (string) Settings::get( 'accent_color' ) );
		$accent = $accent ? $accent : '#1f4e79';
		$font   = 'helvetica' === Settings::get( 'font' ) ? 'Helvetica, Arial, sans-serif' : '"DejaVu Sans", sans-serif';
		$logo_h = max( 20, min( 200, (int) Settings::get( 'logo_height', 60 ) ) );

		$css .= 'body{font-family:' . $font . ';}';
		$css .= '.accent,.doc-title{color:' . $accent . ';}';
		$css .= '.accent-bg,.items thead tr{background-color:' . $accent . ';}';
		$css .= '.accent-border{border-color:' . $accent . ';}';
		$css .= '.totals tr.order_total td,.totals tr.order_total th{border-top-color:' . $accent . ';}';
		$css .= '.logo img{max-height:' . $logo_h . 'px;}';

		/**
		 * Filter the final CSS handed to the PDF engine.
		 *
		 * @param string   $css   CSS.
		 * @param string[] $files Source files.
		 */
		return (string) apply_filters( 'bitcpdf_document_css', $css, $files );
	}
}
