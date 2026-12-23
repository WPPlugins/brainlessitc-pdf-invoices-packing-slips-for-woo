<?php
/**
 * Uninstall cleanup: removes data ONLY when "Delete all data on uninstall" is enabled.
 *
 * Issued invoice numbers are accounting records, so by default deleting the
 * plugin keeps the invoice register, the order invoice data and the settings.
 *
 * There is intentionally no uninstall.php: the Freemius SDK registers the
 * uninstall hook and fires `after_uninstall`, where this cleanup runs. When the
 * SDK is unavailable the cleanup is registered with register_uninstall_hook()
 * on activation instead.
 *
 * @package BrainlessITC\PdfInvoices
 */

defined( 'ABSPATH' ) || exit;

/**
 * Remove data for the current site.
 */
function bitcpdf_uninstall_site() {
	global $wpdb;

	$settings = get_option( 'bitcpdf_settings', array() );
	if ( ! is_array( $settings ) || empty( $settings['delete_data'] ) || 'yes' !== $settings['delete_data'] ) {
		return;
	}

	// Keep the data while an add-on that depends on it is still installed.
	foreach ( array( 'brainlessitc-pdf-invoices-packing-slips-for-woo-pro', 'brainlessitc-pdf-invoices-packing-slips-for-woo-pro-premium' ) as $addon_dir ) {
		if ( file_exists( WP_PLUGIN_DIR . '/' . $addon_dir . '/brainlessitc-pdf-invoices-packing-slips-for-woo-pro.php' ) ) {
			return;
		}
	}

	foreach ( array( 'bitcpdf_documents', 'bitcpdf_sequences' ) as $table ) {
		$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $wpdb->prefix . $table ) . '`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared
	}

	foreach ( array( 'bitcpdf_settings', 'bitcpdf_db_version', 'bitcpdf_installed_at' ) as $option ) {
		delete_option( $option );
	}

	// Invoice number/date copies stored on orders (HPOS table and legacy post meta).
	$like = $wpdb->esc_like( '_bitcpdf_' ) . '%';
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$orders_meta = $wpdb->prefix . 'wc_orders_meta';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $orders_meta ) ) === $orders_meta ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( 'DELETE FROM `' . esc_sql( $orders_meta ) . '` WHERE meta_key LIKE %s', $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared
	}

	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_bitcpdf\\_%' OR option_name LIKE '\\_transient\\_timeout\\_bitcpdf\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	// Temporary files and the font cache.
	$uploads = wp_upload_dir( null, false );
	$dir     = trailingslashit( $uploads['basedir'] ) . 'bitcpdf';
	if ( is_dir( $dir ) ) {
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
		$filesystem = new WP_Filesystem_Direct( null );
		$filesystem->rmdir( $dir, true );
	}

	wp_clear_scheduled_hook( 'bitcpdf_cleanup_temp' );
	wp_cache_flush();
}

/**
 * Uninstall callback (all sites on multisite).
 */
function bitcpdf_uninstall_cleanup() {
	if ( is_multisite() ) {
		foreach ( get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		) as $site_id ) {
			switch_to_blog( $site_id );
			bitcpdf_uninstall_site();
			restore_current_blog();
		}
		return;
	}
	bitcpdf_uninstall_site();
}
