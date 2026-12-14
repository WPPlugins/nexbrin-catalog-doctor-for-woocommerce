<?php
/**
 * In-stock products with managed stock but missing quantity.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\Diagnostics\Rules;

use CatalogDoctor\Diagnostics\Abstract_Rule;
use CatalogDoctor\Diagnostics\Issue;
use CatalogDoctor\Diagnostics\Product_Snapshot;

defined( 'ABSPATH' ) || exit;

/**
 * Class Missing_Inventory_Rule
 */
final class Missing_Inventory_Rule extends Abstract_Rule {

	/**
	 * {@inheritdoc}
	 */
	public function id() {
		return 'missing_inventory';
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
		return __( 'Incomplete inventory data', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function description() {
		return __( 'Products marked in stock with stock management enabled should have a quantity.', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function field() {
		return 'stock_quantity';
	}

	/**
	 * {@inheritdoc}
	 */
	public function recommendation() {
		return __( 'Enter a stock quantity, or disable stock management if you do not track inventory.', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * Whether this product fails the check.
	 *
	 * @param Product_Snapshot $product Product.
	 * @return bool
	 */
	protected function fails( Product_Snapshot $product ) {
		if ( 'variable' === $product->type ) {
			return false;
		}

		if ( ! $product->manage_stock ) {
			return false;
		}

		if ( 'instock' !== $product->stock_status ) {
			return false;
		}

		return null === $product->stock_quantity;
	}
}
