<?php
/**
 * Missing SKU.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\Diagnostics\Rules;

use CatalogDoctor\Diagnostics\Abstract_Rule;
use CatalogDoctor\Diagnostics\Issue;
use CatalogDoctor\Diagnostics\Product_Snapshot;

defined( 'ABSPATH' ) || exit;

/**
 * Class Missing_Sku_Rule
 */
final class Missing_Sku_Rule extends Abstract_Rule {

	/**
	 * {@inheritdoc}
	 */
	public function id() {
		return 'missing_sku';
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
		return __( 'Missing SKU', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function description() {
		return __( 'SKUs help uniquely identify products in feeds, inventory, and Merchant Center.', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function field() {
		return 'sku';
	}

	/**
	 * {@inheritdoc}
	 */
	public function recommendation() {
		return __( 'Assign a unique SKU to each product (and variation, where you sell them separately).', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * Whether this product fails the check.
	 *
	 * @param Product_Snapshot $product Product.
	 * @return bool
	 */
	protected function fails( Product_Snapshot $product ) {
		if ( 'publish' !== $product->status || 'variable' === $product->type ) {
			return false;
		}

		return '' === trim( $product->sku );
	}
}
