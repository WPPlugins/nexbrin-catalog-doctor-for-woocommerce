<?php
/**
 * Shared per-product rule helper.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\Diagnostics;

defined( 'ABSPATH' ) || exit;

/**
 * Class Abstract_Rule
 */
abstract class Abstract_Rule implements Diagnostic_Rule_Interface {

	/**
	 * {@inheritdoc}
	 */
	abstract public function id();

	/**
	 * {@inheritdoc}
	 */
	abstract public function severity();

	/**
	 * {@inheritdoc}
	 */
	abstract public function title();

	/**
	 * {@inheritdoc}
	 */
	abstract public function description();

	/**
	 * {@inheritdoc}
	 */
	abstract public function field();

	/**
	 * {@inheritdoc}
	 */
	abstract public function recommendation();

	/**
	 * Whether this product fails the check.
	 *
	 * @param Product_Snapshot $product Product.
	 * @return bool
	 */
	abstract protected function fails( Product_Snapshot $product );

	/**
	 * Whether one product is in scope and fails this rule.
	 *
	 * Used to patch the last local scan after a single product save.
	 *
	 * @since 0.2.6
	 * @param Product_Snapshot $product Product.
	 * @return bool
	 */
	public function product_fails( Product_Snapshot $product ) {
		if ( ! $this->includes_product( $product ) ) {
			return false;
		}

		return $this->fails( $product );
	}

	/**
	 * Evaluate the catalog snapshot list.
	 *
	 * @param array<int, Product_Snapshot> $products Products.
	 * @return Issue|null
	 */
	public function evaluate( array $products ) {
		$ids       = array();
		$snapshots = array();

		foreach ( $products as $product ) {
			if ( ! $product instanceof Product_Snapshot ) {
				continue;
			}

			if ( ! $this->includes_product( $product ) ) {
				continue;
			}

			if ( $this->fails( $product ) ) {
				$ids[]       = (int) $product->id;
				$snapshots[] = $product;
			}
		}

		if ( empty( $ids ) ) {
			return null;
		}

		return Issue::from_rule( $this, $ids, $snapshots );
	}

	/**
	 * Feed rules run on published products. Unpublished_Product_Rule overrides this.
	 *
	 * @since 0.2.1
	 * @param Product_Snapshot $product Product.
	 * @return bool
	 */
	protected function includes_product( Product_Snapshot $product ) {
		return 'publish' === $product->status;
	}
}
