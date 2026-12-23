<?php
/**
 * Activation, database schema and upgrades.
 *
 * @package BrainlessITC\PdfInvoices
 */

namespace BrainlessITC\PdfInvoices;

defined( 'ABSPATH' ) || exit;

/**
 * Creates the document register and the number sequences tables.
 *
 * - `{prefix}bitcpdf_documents`: one row per issued numbered document. The
 *   unique keys guarantee that a number is never used twice in a series and
 *   that an order never gets two documents of the same type.
 * - `{prefix}bitcpdf_sequences`: the next number of each series, locked with
 *   SELECT … FOR UPDATE while a number is being issued.
 */
final class Installer {

	/**
	 * Activation hook.
	 *
	 * @param bool $network_wide Network activation.
	 */
	public static function activate( $network_wide = false ) {
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			) as $site_id ) {
				switch_to_blog( $site_id );
				self::install();
				restore_current_blog();
			}
			return;
		}
		self::install();
	}

	/**
	 * Deactivation hook: stop scheduled jobs. Data is kept.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'bitcpdf_cleanup_temp' );
	}

	/**
	 * Install or upgrade the current site.
	 */
	public static function install() {
		self::create_tables();
		if ( false === get_option( 'bitcpdf_settings', false ) ) {
			add_option( 'bitcpdf_settings', Settings::defaults(), '', true );
		}
		if ( ! get_option( 'bitcpdf_installed_at' ) ) {
			update_option( 'bitcpdf_installed_at', time(), false );
		}
		update_option( 'bitcpdf_db_version', BITCPDF_DB_VERSION, false );
		Temp_Files::protect_dirs();
	}

	/**
	 * Upgrade the schema when the stored version is older (runs on admin_init / plugins_loaded).
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'bitcpdf_db_version' ) !== BITCPDF_DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * Create/upgrade the tables with dbDelta.
	 */
	private static function create_tables() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$docs    = $wpdb->prefix . 'bitcpdf_documents';
		$seq     = $wpdb->prefix . 'bitcpdf_sequences';

		// dbDelta format: two spaces after PRIMARY KEY, one key per line.
		dbDelta(
			"CREATE TABLE {$docs} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  doc_type varchar(40) NOT NULL,
  order_id bigint(20) unsigned NOT NULL,
  ref_id bigint(20) unsigned NOT NULL DEFAULT 0,
  series varchar(64) NOT NULL,
  number bigint(20) unsigned NOT NULL,
  number_formatted varchar(191) NOT NULL,
  doc_date datetime NOT NULL,
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY series_number (series,number),
  UNIQUE KEY order_document (doc_type,order_id,ref_id),
  KEY order_id (order_id),
  KEY number_formatted (number_formatted)
) ENGINE=InnoDB {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$seq} (
  series varchar(64) NOT NULL,
  next_number bigint(20) unsigned NOT NULL DEFAULT 1,
  updated_at datetime NULL DEFAULT NULL,
  PRIMARY KEY  (series)
) ENGINE=InnoDB {$charset};"
		);
	}

	/**
	 * Whether both tables exist and use a transactional engine.
	 *
	 * @return array{tables:bool,innodb:bool}
	 */
	public static function status() {
		global $wpdb;

		$rows   = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'SELECT TABLE_NAME AS t, ENGINE AS e FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (%s, %s)',
				$wpdb->prefix . 'bitcpdf_documents',
				$wpdb->prefix . 'bitcpdf_sequences'
			)
		);
		$innodb = ! empty( $rows );
		foreach ( (array) $rows as $row ) {
			if ( 'innodb' !== strtolower( (string) $row->e ) ) {
				$innodb = false;
			}
		}
		return array(
			'tables' => 2 === count( (array) $rows ),
			'innodb' => $innodb,
		);
	}
}
