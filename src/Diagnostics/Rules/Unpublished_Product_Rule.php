<?php
/**
 * Unpublished products.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\Diagnostics\Rules;

use CatalogDoctor\Diagnostics\Abstract_Rule;
use CatalogDoctor\Diagnostics\Issue;
use CatalogDoctor\Diagnostics\Product_Snapshot;

defined( 'ABSPATH' ) || exit;

/**
 * Class Unpublished_Product_Rule
 */
final class Unpublished_Product_Rule extends Abstract_Rule {

	/**
	 * {@inheritdoc}
	 */
	public function id() {
		return 'unpublished_product';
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
		return __( 'Product is not published', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function description() {
		return __( 'Draft, pending, or private products will not appear correctly in most shopping feeds.', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function field() {
		return 'status';
	}

	/**
	 * {@inheritdoc}
	 */
	public function recommendation() {
		return __( 'Publish products that should be advertised, or exclude them from your feed.', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * Drafts, pending, and private stay in scope for this informational rule.
	 *
	 * @since 0.2.1
	 * @param Product_Snapshot $product Product.
	 * @return bool
	 */
	protected function includes_product( Product_Snapshot $product ) {
		unset( $product );
		return true;
	}

	/**
	 * Whether this product fails the check.
	 *
	 * @param Product_Snapshot $product Product.
	 * @return bool
	 */
	protected function fails( Product_Snapshot $product ) {
		return 'publish' !== $product->status;
	}
}
