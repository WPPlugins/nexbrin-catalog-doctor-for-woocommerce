<?php
/**
 * Missing or invalid price.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\Diagnostics\Rules;

use CatalogDoctor\Diagnostics\Abstract_Rule;
use CatalogDoctor\Diagnostics\Issue;
use CatalogDoctor\Diagnostics\Product_Snapshot;

defined( 'ABSPATH' ) || exit;

/**
 * Class Invalid_Price_Rule
 */
final class Invalid_Price_Rule extends Abstract_Rule {

	/**
	 * {@inheritdoc}
	 */
	public function id() {
		return 'invalid_price';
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
		return __( 'Missing or invalid price', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function description() {
		return __( 'Products without a price greater than zero cannot be sold or advertised correctly in shopping feeds.', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function field() {
		return 'price';
	}

	/**
	 * {@inheritdoc}
	 */
	public function recommendation() {
		return __( 'Set a valid regular price greater than zero. Variable products must have priced variations.', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * Whether this product fails the check.
	 *
	 * @param Product_Snapshot $product Product.
	 * @return bool
	 */
	protected function fails( Product_Snapshot $product ) {
		if ( 'publish' !== $product->status || in_array( $product->type, array( 'variable', 'grouped' ), true ) ) {
			return false;
		}

		$price = '' !== $product->price ? $product->price : $product->regular_price;

		if ( '' === $price || ! is_numeric( $price ) ) {
			return true;
		}

		// Shopping feeds reject free / zero prices; treat as invalid like a missing price.
		return (float) $price <= 0;
	}
}
