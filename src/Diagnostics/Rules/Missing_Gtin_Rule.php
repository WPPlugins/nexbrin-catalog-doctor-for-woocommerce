<?php
/**
 * Missing GTIN/UPC/EAN.
 *
 * Variable products are judged by enabled variations, not the parent GTIN.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\Diagnostics\Rules;

use CatalogDoctor\Diagnostics\Abstract_Rule;
use CatalogDoctor\Diagnostics\Issue;
use CatalogDoctor\Diagnostics\Product_Snapshot;

defined( 'ABSPATH' ) || exit;

/**
 * Class Missing_Gtin_Rule
 */
final class Missing_Gtin_Rule extends Abstract_Rule {

	/**
	 * {@inheritdoc}
	 */
	public function id() {
		return 'missing_gtin';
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
		return __( 'Missing GTIN', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function description() {
		return __( 'Many shopping channels require a GTIN (UPC/EAN/ISBN) or an explicit identifier-exists exception.', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function field() {
		return 'gtin';
	}

	/**
	 * {@inheritdoc}
	 */
	public function recommendation() {
		return __( 'Add a GTIN in WooCommerce’s global unique ID field, or in common GTIN/UPC/EAN meta used by your store.', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * Whether this product fails the check.
	 *
	 * @param Product_Snapshot $product Product.
	 * @return bool
	 */
	protected function fails( Product_Snapshot $product ) {
		if ( 'variable' === $product->type ) {
			$checked = 0;

			foreach ( $product->variations as $variation ) {
				if ( ! is_array( $variation ) || ( isset( $variation['enabled'] ) && empty( $variation['enabled'] ) ) ) {
					continue;
				}

				++$checked;
				$gtin = isset( $variation['gtin'] ) ? trim( (string) $variation['gtin'] ) : '';
				if ( '' === $gtin ) {
					return true;
				}
			}

			return 0 === $checked;
		}

		return '' === trim( $product->gtin );
	}
}
