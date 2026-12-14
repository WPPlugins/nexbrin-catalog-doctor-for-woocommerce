<?php
/**
 * Modular local diagnostic rule.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\Diagnostics;

defined( 'ABSPATH' ) || exit;

/**
 * Interface Diagnostic_Rule_Interface
 */
interface Diagnostic_Rule_Interface {

	/**
	 * Stable rule id.
	 *
	 * @return string
	 */
	public function id();

	/**
	 * Severity: critical|high|medium|low|info.
	 *
	 * @return string
	 */
	public function severity();

	/**
	 * Human title.
	 *
	 * @return string
	 */
	public function title();

	/**
	 * Human description.
	 *
	 * @return string
	 */
	public function description();

	/**
	 * Primary field.
	 *
	 * @return string
	 */
	public function field();

	/**
	 * Merchant recommendation.
	 *
	 * @return string
	 */
	public function recommendation();

	/**
	 * Evaluate the catalog snapshot list.
	 *
	 * @param array<int, Product_Snapshot> $products Products.
	 * @return Issue|null
	 */
	public function evaluate( array $products );
}
