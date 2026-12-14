<?php
/**
 * Keep the last local scan in sync when merchants edit products in WooCommerce.
 *
 * @package CatalogDoctor
 * @since   0.2.6
 */

namespace CatalogDoctor\WooCommerce;

use CatalogDoctor\Diagnostics\Local_Scan_Product_Patcher;
use WC_Product;

defined( 'ABSPATH' ) || exit;

/**
 * Class Product_Scan_Watcher
 *
 * @since 0.2.6
 */
final class Product_Scan_Watcher {

	/**
	 * Previous SKUs keyed by product ID (captured before save).
	 *
	 * @var array<int, string>
	 */
	private $previous_skus = array();

	/**
	 * Patcher.
	 *
	 * @var Local_Scan_Product_Patcher
	 */
	private $patcher;

	/**
	 * Constructor.
	 *
	 * @param Local_Scan_Product_Patcher|null $patcher Patcher.
	 */
	public function __construct( $patcher = null ) {
		$this->patcher = $patcher instanceof Local_Scan_Product_Patcher
			? $patcher
			: new Local_Scan_Product_Patcher();
	}

	/**
	 * Register WooCommerce hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'woocommerce_before_product_object_save', array( $this, 'capture_before_save' ), 10, 1 );
		add_action( 'woocommerce_update_product', array( $this, 'on_product_saved' ), 20, 1 );
		add_action( 'woocommerce_new_product', array( $this, 'on_product_saved' ), 20, 1 );
		add_action( 'woocommerce_update_product_variation', array( $this, 'on_product_saved' ), 20, 1 );
		add_action( 'woocommerce_new_product_variation', array( $this, 'on_product_saved' ), 20, 1 );
		add_action( 'woocommerce_trash_product', array( $this, 'on_product_removed' ), 10, 1 );
		add_action( 'woocommerce_before_delete_product', array( $this, 'on_product_removed' ), 10, 1 );
		add_action( 'woocommerce_trash_product_variation', array( $this, 'on_product_removed' ), 10, 1 );
		add_action( 'woocommerce_before_delete_product_variation', array( $this, 'on_product_removed' ), 10, 1 );
	}

	/**
	 * Remember SKU before save for duplicate_sku group cleanup.
	 *
	 * @param WC_Product $product Product being saved.
	 * @return void
	 */
	public function capture_before_save( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return;
		}

		$id = (int) $product->get_id();
		if ( $id <= 0 ) {
			return;
		}

		$existing                   = wc_get_product( $id );
		$this->previous_skus[ $id ] = $existing instanceof WC_Product
			? (string) $existing->get_sku()
			: (string) $product->get_sku( 'edit' );
	}

	/**
	 * Patch the last local scan for this product.
	 *
	 * @param int $product_id Product ID.
	 * @return void
	 */
	public function on_product_saved( $product_id ) {
		$product_id = (int) $product_id;
		if ( $product_id <= 0 ) {
			return;
		}

		/**
		 * Whether Catalog Doctor should patch the last local scan after a product save.
		 *
		 * @since 0.2.6
		 * @param bool $enabled    Default true.
		 * @param int  $product_id Product ID.
		 */
		if ( ! apply_filters( 'catalog_doctor_patch_local_scan_on_product_save', true, $product_id ) ) {
			return;
		}

		$previous_sku = isset( $this->previous_skus[ $product_id ] )
			? $this->previous_skus[ $product_id ]
			: null;
		unset( $this->previous_skus[ $product_id ] );

		$this->patcher->refresh_product( $product_id, $previous_sku );
	}

	/**
	 * Drop a trashed/deleted product from the last local scan.
	 *
	 * @param int $product_id Product ID.
	 * @return void
	 */
	public function on_product_removed( $product_id ) {
		$product_id = (int) $product_id;
		if ( $product_id <= 0 ) {
			return;
		}

		$this->patcher->remove_product( $product_id );
	}
}
