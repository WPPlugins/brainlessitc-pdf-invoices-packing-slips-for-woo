<?php
/**
 * Registry of document types.
 *
 * @package BrainlessITC\PdfInvoices
 */

namespace BrainlessITC\PdfInvoices\Documents;

defined( 'ABSPATH' ) || exit;

/**
 * Holds one instance per document type.
 */
final class Registry {

	/**
	 * Types.
	 *
	 * @var Document[]|null
	 */
	private $types = null;

	/**
	 * All document types.
	 *
	 * @return array<string,Document>
	 */
	public function all() {
		if ( null === $this->types ) {
			$types = array(
				Invoice::TYPE      => new Invoice(),
				Packing_Slip::TYPE => new Packing_Slip(),
			);

			/**
			 * Register document types. Values must extend
			 * \BrainlessITC\PdfInvoices\Documents\Document.
			 *
			 * @param array<string,Document> $types Type key => instance.
			 */
			$types = apply_filters( 'bitcpdf_document_types', $types );

			$this->types = array();
			foreach ( (array) $types as $key => $type ) {
				if ( $type instanceof Document && $key === $type->get_type() ) {
					$this->types[ $key ] = $type;
				}
			}
		}
		return $this->types;
	}

	/**
	 * One type.
	 *
	 * @param string $type Type key.
	 * @return Document|null
	 */
	public function get( $type ) {
		$all = $this->all();
		return isset( $all[ $type ] ) ? $all[ $type ] : null;
	}
}
