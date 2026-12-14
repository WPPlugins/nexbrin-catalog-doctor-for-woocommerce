<?php
/**
 * Variable product missing variations.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\Diagnostics\Rules;

use CatalogDoctor\Diagnostics\Abstract_Rule;
use CatalogDoctor\Diagnostics\Issue;
use CatalogDoctor\Diagnostics\Product_Snapshot;

defined( 'ABSPATH' ) || exit;

/**
 * Class Incomplete_Variable_Product_Rule
 */
final class Incomplete_Variable_Product_Rule extends Abstract_Rule {

	/**
	 * {@inheritdoc}
	 */
	public function id() {
		return 'incomplete_variable_product';
	}

	/**
	 * {@inheritdoc}
	 */
	public function severity() {
		return Issue::SEVERITY_CRITICAL;
	}

	/**
	 * {@inheritdoc}
	 */
	public function title() {
		return __( 'Variable product has no variations', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function description() {
		return __( 'Variable products must have at least one variation to be sold or advertised.', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function field() {
		return 'variations';
	}

	/**
	 * {@inheritdoc}
	 */
	public function recommendation() {
		return __( 'Create variations with prices and attributes, or change the product type.', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * Whether this product fails the check.
	 *
	 * @param Product_Snapshot $product Product.
	 * @return bool
	 */
	protected function fails( Product_Snapshot $product ) {
		return 'variable' === $product->type && empty( $product->variations );
	}
}
