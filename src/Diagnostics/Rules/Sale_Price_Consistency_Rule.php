<?php
/**
 * Sale price higher than regular price.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\Diagnostics\Rules;

use CatalogDoctor\Diagnostics\Abstract_Rule;
use CatalogDoctor\Diagnostics\Issue;
use CatalogDoctor\Diagnostics\Product_Snapshot;

defined( 'ABSPATH' ) || exit;

/**
 * Class Sale_Price_Consistency_Rule
 */
final class Sale_Price_Consistency_Rule extends Abstract_Rule {

	/**
	 * {@inheritdoc}
	 */
	public function id() {
		return 'sale_price_inconsistent';
	}

	/**
	 * {@inheritdoc}
	 */
	public function severity() {
		return Issue::SEVERITY_HIGH;
	}

	/**
	 * {@inheritdoc}
	 */
	public function title() {
		return __( 'Sale price is inconsistent', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function description() {
		return __( 'A sale price that is empty when expected, or greater than or equal to the regular price, will confuse shoppers and feeds.', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function field() {
		return 'sale_price';
	}

	/**
	 * {@inheritdoc}
	 */
	public function recommendation() {
		return __( 'Ensure sale prices are numeric and lower than the regular price, or clear the sale price.', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * Whether this product fails the check.
	 *
	 * @param Product_Snapshot $product Product.
	 * @return bool
	 */
	protected function fails( Product_Snapshot $product ) {
		if ( '' === $product->sale_price ) {
			return false;
		}

		if ( ! is_numeric( $product->sale_price ) ) {
			return true;
		}

		if ( '' === $product->regular_price || ! is_numeric( $product->regular_price ) ) {
			return true;
		}

		return (float) $product->sale_price >= (float) $product->regular_price;
	}
}
