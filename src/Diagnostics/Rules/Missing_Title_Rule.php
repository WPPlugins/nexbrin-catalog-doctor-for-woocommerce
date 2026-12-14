<?php
/**
 * Product is missing a title.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\Diagnostics\Rules;

use CatalogDoctor\Diagnostics\Abstract_Rule;
use CatalogDoctor\Diagnostics\Issue;
use CatalogDoctor\Diagnostics\Product_Snapshot;

defined( 'ABSPATH' ) || exit;

/**
 * Class Missing_Title_Rule
 */
final class Missing_Title_Rule extends Abstract_Rule {

	/**
	 * {@inheritdoc}
	 */
	public function id() {
		return 'missing_title';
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
		return __( 'Missing product title', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function description() {
		return __( 'Products without a title cannot be listed correctly in catalogs or shopping feeds.', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function field() {
		return 'name';
	}

	/**
	 * {@inheritdoc}
	 */
	public function recommendation() {
		return __( 'Add a clear, unique product title to each affected product.', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * Whether this product fails the check.
	 *
	 * @param Product_Snapshot $product Product.
	 * @return bool
	 */
	protected function fails( Product_Snapshot $product ) {
		return '' === trim( wp_strip_all_tags( $product->name ) );
	}
}
