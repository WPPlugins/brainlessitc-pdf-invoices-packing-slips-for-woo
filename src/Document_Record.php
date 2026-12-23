<?php
/**
 * An issued (numbered) document.
 *
 * @package BrainlessITC\PdfInvoices
 */

namespace BrainlessITC\PdfInvoices;

defined( 'ABSPATH' ) || exit;

/**
 * Read-only value object for a row of the document register.
 */
final class Document_Record {

	/**
	 * Row ID.
	 *
	 * @var int
	 */
	public $id;

	/**
	 * Document type.
	 *
	 * @var string
	 */
	public $doc_type;

	/**
	 * Order ID.
	 *
	 * @var int
	 */
	public $order_id;

	/**
	 * Reference ID (e.g. refund ID).
	 *
	 * @var int
	 */
	public $ref_id;

	/**
	 * Series key.
	 *
	 * @var string
	 */
	public $series;

	/**
	 * Sequential number.
	 *
	 * @var int
	 */
	public $number;

	/**
	 * Formatted number as printed.
	 *
	 * @var string
	 */
	public $number_formatted;

	/**
	 * Issue date (GMT, Y-m-d H:i:s).
	 *
	 * @var string
	 */
	public $doc_date;

	/**
	 * User who issued it (0 = automatic / customer action).
	 *
	 * @var int
	 */
	public $created_by;

	/**
	 * Constructor.
	 *
	 * @param object $row Database row.
	 */
	public function __construct( $row ) {
		$this->id               = (int) $row->id;
		$this->doc_type         = (string) $row->doc_type;
		$this->order_id         = (int) $row->order_id;
		$this->ref_id           = (int) $row->ref_id;
		$this->series           = (string) $row->series;
		$this->number           = (int) $row->number;
		$this->number_formatted = (string) $row->number_formatted;
		$this->doc_date         = (string) $row->doc_date;
		$this->created_by       = (int) $row->created_by;
	}

	/**
	 * Issue date as a WC_DateTime in the site timezone.
	 *
	 * @return \WC_DateTime
	 */
	public function get_date() {
		$date = new \WC_DateTime( $this->doc_date, new \DateTimeZone( 'UTC' ) );
		$date->setTimezone( new \DateTimeZone( wc_timezone_string() ) );
		return $date;
	}
}
