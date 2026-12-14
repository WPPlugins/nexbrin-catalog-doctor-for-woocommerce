<?php
/**
 * Missing product category.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\Diagnostics\Rules;

use CatalogDoctor\Diagnostics\Abstract_Rule;
use CatalogDoctor\Diagnostics\Issue;
use CatalogDoctor\Diagnostics\Product_Snapshot;

defined( 'ABSPATH' ) || exit;

/**
 * Class Missing_Category_Rule
 */
final class Missing_Category_Rule extends Abstract_Rule {

	/**
	 * {@inheritdoc}
	 */
	public function id() {
		return 'missing_category';
	}

	/**
	 * {@inheritdoc}
	 */
	public function severity() {
		return Issue::SEVERITY_MEDIUM;
	}

	/**
	 * {@inheritdoc}
	 */
	public function title() {
		return __( 'Missing product category', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function description() {
		return __( 'Products without a category are harder to organize and often map poorly to shopping taxonomies.', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function field() {
		return 'categories';
	}

	/**
	 * {@inheritdoc}
	 */
	public function recommendation() {
		return __( 'Assign at least one product category.', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * Whether this product fails the check.
	 *
	 * @param Product_Snapshot $product Product.
	 * @return bool
	 */
	protected function fails( Product_Snapshot $product ) {
		return empty( $product->categories );
	}
}
