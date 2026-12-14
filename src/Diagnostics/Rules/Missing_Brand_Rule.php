<?php
/**
 * Missing brand.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\Diagnostics\Rules;

use CatalogDoctor\Diagnostics\Abstract_Rule;
use CatalogDoctor\Diagnostics\Issue;
use CatalogDoctor\Diagnostics\Product_Snapshot;

defined( 'ABSPATH' ) || exit;

/**
 * Class Missing_Brand_Rule
 */
final class Missing_Brand_Rule extends Abstract_Rule {

	/**
	 * {@inheritdoc}
	 */
	public function id() {
		return 'missing_brand';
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
		return __( 'Missing brand', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function description() {
		return __( 'Brand is a recommended shopping-feed attribute and helps match products in Merchant Center.', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function field() {
		return 'brand';
	}

	/**
	 * {@inheritdoc}
	 */
	public function recommendation() {
		return __( 'Set a brand using a product attribute, brand taxonomy, or common brand meta field.', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * Whether this product fails the check.
	 *
	 * @param Product_Snapshot $product Product.
	 * @return bool
	 */
	protected function fails( Product_Snapshot $product ) {
		return '' === trim( $product->brand );
	}
}
