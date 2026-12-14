<?php
/**
 * Variations missing prices.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\Diagnostics\Rules;

use CatalogDoctor\Diagnostics\Abstract_Rule;
use CatalogDoctor\Diagnostics\Issue;
use CatalogDoctor\Diagnostics\Product_Snapshot;

defined( 'ABSPATH' ) || exit;

/**
 * Class Variation_Price_Rule
 */
final class Variation_Price_Rule extends Abstract_Rule {

	/**
	 * {@inheritdoc}
	 */
	public function id() {
		return 'variation_missing_price';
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
		return __( 'Variations missing prices', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function description() {
		return __( 'A variable product cannot advertise variations that have no price.', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function field() {
		return 'variation_price';
	}

	/**
	 * {@inheritdoc}
	 */
	public function recommendation() {
		return __( 'Set a price on every variation you intend to sell.', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * Whether this product fails the check.
	 *
	 * @param Product_Snapshot $product Product.
	 * @return bool
	 */
	protected function fails( Product_Snapshot $product ) {
		if ( 'variable' !== $product->type ) {
			return false;
		}

		foreach ( $product->variations as $variation ) {
			if ( ! is_array( $variation ) || ( isset( $variation['enabled'] ) && empty( $variation['enabled'] ) ) ) {
				continue;
			}

			$price = isset( $variation['price'] ) ? (string) $variation['price'] : '';
			if ( '' === $price || ! is_numeric( $price ) ) {
				return true;
			}
		}

		return false;
	}
}
