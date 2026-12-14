<?php
/**
 * Invalid product URL.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\Diagnostics\Rules;

use CatalogDoctor\Diagnostics\Abstract_Rule;
use CatalogDoctor\Diagnostics\Issue;
use CatalogDoctor\Diagnostics\Product_Snapshot;

defined( 'ABSPATH' ) || exit;

/**
 * Class Invalid_Url_Rule
 */
final class Invalid_Url_Rule extends Abstract_Rule {

	/**
	 * {@inheritdoc}
	 */
	public function id() {
		return 'invalid_product_url';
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
		return __( 'Invalid product URL', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function description() {
		return __( 'A product must have a valid HTTP(S) permalink for feed landing pages.', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function field() {
		return 'permalink';
	}

	/**
	 * {@inheritdoc}
	 */
	public function recommendation() {
		return __( 'Ensure the product is published with a valid permalink, and that the site URL uses HTTPS when possible.', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * Whether this product fails the check.
	 *
	 * @param Product_Snapshot $product Product.
	 * @return bool
	 */
	protected function fails( Product_Snapshot $product ) {
		if ( '' === $product->permalink ) {
			return true;
		}

		return false === filter_var( $product->permalink, FILTER_VALIDATE_URL );
	}
}
