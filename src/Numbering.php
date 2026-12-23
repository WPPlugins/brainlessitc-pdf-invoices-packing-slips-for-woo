<?php
/**
 * Concurrency-safe document numbering.
 *
 * @package BrainlessITC\PdfInvoices
 */

namespace BrainlessITC\PdfInvoices;

defined( 'ABSPATH' ) || exit;

/**
 * Issues sequential document numbers.
 *
 * How it works:
 *
 * 1. The next number of every series is a row in `bitcpdf_sequences`.
 * 2. Issuing runs in a database transaction that first locks that row with
 *    `SELECT … FOR UPDATE`. Concurrent requests for the same series wait for
 *    each other, so two requests can never read the same next number.
 * 3. Inside the lock it checks whether the order already has this document
 *    (a second request for the same order returns the existing record, so the
 *    order never gets two numbers).
 * 4. The document row is inserted and the counter increased in the same
 *    transaction. If anything fails the transaction is rolled back: the number
 *    is not consumed and no gap is created.
 * 5. Unique keys (series + number, document type + order + reference) are the
 *    last line of defence: even without transactions (e.g. a MyISAM table) a
 *    duplicate insert is rejected and retried with the next free number.
 *
 * Issued numbers are never changed or re-used. Deleting an order keeps its row
 * in the register, so the number stays "used" and is listed in the register.
 */
final class Numbering {

	/**
	 * Documents table.
	 *
	 * @return string
	 */
	public static function documents_table() {
		global $wpdb;
		return $wpdb->prefix . 'bitcpdf_documents';
	}

	/**
	 * Sequences table.
	 *
	 * @return string
	 */
	public static function sequences_table() {
		global $wpdb;
		return $wpdb->prefix . 'bitcpdf_sequences';
	}

	/**
	 * Find the issued document of an order.
	 *
	 * @param string $doc_type Document type.
	 * @param int    $order_id Order ID.
	 * @param int    $ref_id   Reference (e.g. refund ID), 0 for order level documents.
	 * @return Document_Record|null
	 */
	public function find( $doc_type, $order_id, $ref_id = 0 ) {
		global $wpdb;

		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Must always read the current register.
			$wpdb->prepare(
				'SELECT * FROM %i WHERE doc_type = %s AND order_id = %d AND ref_id = %d',
				self::documents_table(),
				$doc_type,
				$order_id,
				$ref_id
			)
		);

		return $row ? new Document_Record( $row ) : null;
	}

	/**
	 * Find documents by (formatted) number, for the register search.
	 *
	 * @param string $search Search text.
	 * @param string $doc_type Optional type.
	 * @param int    $limit  Max rows.
	 * @param int    $offset Offset.
	 * @return array{rows:Document_Record[],total:int}
	 */
	public function query( $search = '', $doc_type = '', $limit = 20, $offset = 0 ) {
		global $wpdb;

		$table = self::documents_table();
		$like  = '%' . $wpdb->esc_like( $search ) . '%';
		// One static query: empty filters match everything.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin register, always current.
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE ( %s = '' OR doc_type = %s ) AND ( %s = '' OR number_formatted LIKE %s OR order_id = %d )",
				$table,
				$doc_type,
				$doc_type,
				$search,
				$like,
				absint( $search )
			)
		);
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE ( %s = '' OR doc_type = %s ) AND ( %s = '' OR number_formatted LIKE %s OR order_id = %d ) ORDER BY id DESC LIMIT %d OFFSET %d",
				$table,
				$doc_type,
				$doc_type,
				$search,
				$like,
				absint( $search ),
				(int) $limit,
				(int) $offset
			)
		);
		// phpcs:enable

		return array(
			'rows'  => array_map(
				static function ( $row ) {
					return new Document_Record( $row );
				},
				(array) $rows
			),
			'total' => $total,
		);
	}

	/**
	 * Issue a numbered document for an order (or return the existing one).
	 *
	 * @param string   $doc_type  Document type.
	 * @param int      $order_id  Order ID.
	 * @param string   $series    Number series key.
	 * @param callable $formatter Callback( int $number, int $timestamp ) returning the formatted number.
	 * @param int      $ref_id    Reference ID (0 for order level documents).
	 * @return Document_Record|\WP_Error
	 */
	public function issue( $doc_type, $order_id, $series, callable $formatter, $ref_id = 0 ) {
		global $wpdb;

		$order_id = absint( $order_id );
		$ref_id   = absint( $ref_id );
		$series   = substr( sanitize_key( $series ), 0, 64 );
		if ( ! $order_id || '' === $series ) {
			return new \WP_Error( 'bitcpdf_invalid', __( 'Invalid document request.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) );
		}

		$existing = $this->find( $doc_type, $order_id, $ref_id );
		if ( $existing ) {
			return $existing;
		}

		$docs = self::documents_table();
		$seq  = self::sequences_table();

		// Never echo database errors (they would corrupt a PDF download).
		$suppress = $wpdb->suppress_errors( true );

		$this->ensure_series( $series );

		$result = null;
		for ( $attempt = 1; $attempt <= 5 && null === $result; $attempt++ ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Locking reads/writes must hit the database.
			$wpdb->query( 'START TRANSACTION' );

			// 1. Lock the series row; concurrent issuers of this series wait here.
			$next = $wpdb->get_var( $wpdb->prepare( 'SELECT next_number FROM %i WHERE series = %s FOR UPDATE', $seq, $series ) );
			if ( null === $next ) {
				$wpdb->query( 'ROLLBACK' );
				$result = new \WP_Error( 'bitcpdf_sequence', __( 'The invoice number sequence could not be read.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) );
				break;
			}

			// 2. Inside the lock: did another request issue this document meanwhile?
			// (The first plain read of the transaction takes its snapshot now, after
			// the lock was granted, so it sees everything committed before.)
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE doc_type = %s AND order_id = %d AND ref_id = %d', $docs, $doc_type, $order_id, $ref_id ) );
			if ( $row ) {
				$wpdb->query( 'COMMIT' );
				$result = new Document_Record( $row );
				break;
			}

			// 3. Never go below a number that is already used (e.g. after a manual DB change).
			$max  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(number) FROM %i WHERE series = %s', $docs, $series ) );
			$next = max( (int) $next, $max + 1, 1 );

			$now_gmt   = current_time( 'mysql', true );
			$timestamp = time();
			$formatted = (string) call_user_func( $formatter, $next, $timestamp );

			// 4. Insert + increment in the same transaction.
			$inserted = $wpdb->insert(
				$docs,
				array(
					'doc_type'         => $doc_type,
					'order_id'         => $order_id,
					'ref_id'           => $ref_id,
					'series'           => $series,
					'number'           => $next,
					'number_formatted' => mb_substr( $formatted, 0, 191 ),
					'doc_date'         => $now_gmt,
					'created_by'       => get_current_user_id(),
				),
				array( '%s', '%d', '%d', '%s', '%d', '%s', '%s', '%d' )
			);

			if ( ! $inserted ) {
				$wpdb->query( 'ROLLBACK' );
				// The order got its document from a concurrent request (unique key) → use it.
				$existing = $this->find( $doc_type, $order_id, $ref_id );
				if ( $existing ) {
					$result = $existing;
					break;
				}
				Logger::log( sprintf( 'Number %d in series %s was rejected (attempt %d), retrying.', $next, $series, $attempt ), 'warning' );
				continue;
			}

			$id      = (int) $wpdb->insert_id;
			$updated = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET next_number = %d, updated_at = %s WHERE series = %s', $seq, $next + 1, $now_gmt, $series ) );
			if ( false === $updated ) {
				$wpdb->query( 'ROLLBACK' );
				continue;
			}
			$wpdb->query( 'COMMIT' );
			// phpcs:enable

			$row    = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $docs, $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$result = $row ? new Document_Record( $row ) : new \WP_Error( 'bitcpdf_issue', __( 'The document could not be saved.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) );
			if ( $row ) {
				Logger::log( sprintf( 'Issued %s %s (series %s, number %d) for order #%d.', $doc_type, $formatted, $series, $next, $order_id ) );
			}
		}

		$wpdb->suppress_errors( $suppress );

		if ( null === $result ) {
			Logger::log( sprintf( 'Could not issue %s for order #%d: %s', $doc_type, $order_id, $wpdb->last_error ), 'error' );
			$result = new \WP_Error( 'bitcpdf_issue', __( 'The document number could not be issued. Please try again.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) );
		}

		return $result;
	}

	/**
	 * The number the next issued document of a series will get.
	 *
	 * @param string $series Series key.
	 * @return int
	 */
	public function peek_next( $series ) {
		global $wpdb;

		$docs = self::documents_table();
		$seq  = self::sequences_table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$next = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT next_number FROM %i WHERE series = %s', $seq, $series ) );
		$max  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(number) FROM %i WHERE series = %s', $docs, $series ) );
		// phpcs:enable
		return max( $next, $max + 1, 1 );
	}

	/**
	 * Highest number issued in a series (0 when none).
	 *
	 * @param string $series Series key.
	 * @return int
	 */
	public function max_issued( $series ) {
		global $wpdb;
		$docs = self::documents_table();
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(number) FROM %i WHERE series = %s', $docs, $series ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Change the next number of a series. It must be higher than every issued
	 * number of the series, so an issued number can never be issued again.
	 *
	 * @param string $series Series key.
	 * @param int    $next   New next number.
	 * @return true|\WP_Error
	 */
	public function set_next( $series, $next ) {
		global $wpdb;

		$series = substr( sanitize_key( $series ), 0, 64 );
		$next   = (int) $next;
		if ( $next < 1 || $next > 999999999999 ) {
			return new \WP_Error( 'bitcpdf_next_number', __( 'The next invoice number must be between 1 and 999999999999.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) );
		}

		$docs     = self::documents_table();
		$seq      = self::sequences_table();
		$suppress = $wpdb->suppress_errors( true );
		$this->ensure_series( $series );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$wpdb->query( 'START TRANSACTION' );
		$wpdb->get_var( $wpdb->prepare( 'SELECT next_number FROM %i WHERE series = %s FOR UPDATE', $seq, $series ) );
		$max = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(number) FROM %i WHERE series = %s', $docs, $series ) );
		if ( $next <= $max ) {
			$wpdb->query( 'ROLLBACK' );
			$wpdb->suppress_errors( $suppress );
			return new \WP_Error(
				'bitcpdf_next_number',
				/* translators: %d: highest issued number. */
				sprintf( __( 'The next invoice number must be higher than %d, the highest number already issued. Issued numbers are never re-used.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ), $max )
			);
		}
		$ok = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET next_number = %d, updated_at = %s WHERE series = %s', $seq, $next, current_time( 'mysql', true ), $series ) );
		if ( false === $ok ) {
			$wpdb->query( 'ROLLBACK' );
		} else {
			$wpdb->query( 'COMMIT' );
		}
		// phpcs:enable
		$wpdb->suppress_errors( $suppress );

		if ( false === $ok ) {
			return new \WP_Error( 'bitcpdf_next_number', __( 'The next invoice number could not be saved.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) );
		}
		Logger::log( sprintf( 'Next number of series %s set to %d by user #%d.', $series, $next, get_current_user_id() ) );
		return true;
	}

	/**
	 * Create the sequence row of a series if missing (outside of a transaction).
	 *
	 * @param string $series Series key.
	 */
	private function ensure_series( $series ) {
		global $wpdb;
		$seq = self::sequences_table();
		$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (series, next_number, updated_at) VALUES (%s, 1, %s)', $seq, $series, current_time( 'mysql', true ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
}
