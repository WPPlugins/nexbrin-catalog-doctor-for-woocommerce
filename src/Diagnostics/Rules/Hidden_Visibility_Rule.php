<?php
/**
 * Hidden from catalog/search.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\Diagnostics\Rules;

use CatalogDoctor\Diagnostics\Abstract_Rule;
use CatalogDoctor\Diagnostics\Issue;
use CatalogDoctor\Diagnostics\Product_Snapshot;

defined( 'ABSPATH' ) || exit;

/**
 * Class Hidden_Visibility_Rule
 */
final class Hidden_Visibility_Rule extends Abstract_Rule {

	/**
	 * {@inheritdoc}
	 */
	public function id() {
		return 'hidden_visibility';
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
		return __( 'Product is hidden from the catalog', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function description() {
		return __( 'Hidden visibility can block storefront discovery and some feed integrations.', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function field() {
		return 'catalog_visibility';
	}

	/**
	 * {@inheritdoc}
	 */
	public function recommendation() {
		return __( 'Set catalog visibility to “visible” for products you intend to advertise.', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * Whether this product fails the check.
	 *
	 * @param Product_Snapshot $product Product.
	 * @return bool
	 */
	protected function fails( Product_Snapshot $product ) {
		return in_array( $product->catalog_visibility, array( 'hidden', 'search' ), true );
	}
}
