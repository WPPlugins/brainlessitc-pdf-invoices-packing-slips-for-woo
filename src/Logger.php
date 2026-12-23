<?php
/**
 * Optional diagnostic logging through the WooCommerce logger.
 *
 * @package BrainlessITC\PdfInvoices
 */

namespace BrainlessITC\PdfInvoices;

defined( 'ABSPATH' ) || exit;

/**
 * Writes to WooCommerce > Status > Logs (source "brainlessitc-pdf-invoices").
 *
 * Only order IDs, document numbers and technical errors are logged, never
 * customer names, addresses or emails. Errors are always logged; info and
 * warnings only when "Debug log" is enabled.
 */
final class Logger {

	const SOURCE = 'brainlessitc-pdf-invoices';

	/**
	 * Log a message.
	 *
	 * @param string $message Message.
	 * @param string $level   info|warning|error.
	 */
	public static function log( $message, $level = 'info' ) {
		if ( 'error' !== $level && ! Settings::enabled( 'debug_log' ) ) {
			return;
		}
		if ( ! function_exists( 'wc_get_logger' ) ) {
			return;
		}
		wc_get_logger()->log( in_array( $level, array( 'info', 'warning', 'error' ), true ) ? $level : 'info', $message, array( 'source' => self::SOURCE ) );
	}
}
