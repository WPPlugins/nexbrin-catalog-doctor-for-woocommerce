<?php
/**
 * Out of stock products (opportunity, not a data defect).
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\Diagnostics\Rules;

use CatalogDoctor\Diagnostics\Abstract_Rule;
use CatalogDoctor\Diagnostics\Issue;
use CatalogDoctor\Diagnostics\Product_Snapshot;

defined( 'ABSPATH' ) || exit;

/**
 * Class Out_Of_Stock_Rule
 */
final class Out_Of_Stock_Rule extends Abstract_Rule {

	/**
	 * {@inheritdoc}
	 */
	public function id() {
		return 'out_of_stock';
	}

	/**
	 * {@inheritdoc}
	 */
	public function severity() {
		return Issue::SEVERITY_INFO;
	}

	/**
	 * {@inheritdoc}
	 */
	public function title() {
		return __( 'Out of stock products', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function description() {
		return __( 'Out-of-stock products may be excluded or disapproved in shopping feeds until inventory is restored.', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function field() {
		return 'stock_status';
	}

	/**
	 * {@inheritdoc}
	 */
	public function recommendation() {
		return __( 'Restock products you want advertised, or keep them excluded from the feed.', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * Whether this product fails the check.
	 *
	 * @param Product_Snapshot $product Product.
	 * @return bool
	 */
	protected function fails( Product_Snapshot $product ) {
		return 'outofstock' === $product->stock_status;
	}
}
