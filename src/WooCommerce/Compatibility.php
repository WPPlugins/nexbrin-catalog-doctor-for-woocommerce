<?php
/**
 * WooCommerce compatibility helpers.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\WooCommerce;

use Automattic\WooCommerce\Utilities\FeaturesUtil;

defined( 'ABSPATH' ) || exit;

/**
 * Class Compatibility
 */
final class Compatibility {

	/**
	 * Whether WooCommerce is available.
	 *
	 * @return bool
	 */
	public function is_woocommerce_active() {
		return class_exists( 'WooCommerce' );
	}

	/**
	 * Catalog scans use the product API, not orders. Compatible with HPOS.
	 *
	 * @return void
	 */
	public function declare_feature_compatibility() {
		if ( ! class_exists( FeaturesUtil::class ) ) {
			return;
		}

		FeaturesUtil::declare_compatibility( 'custom_order_tables', CATALOG_DOCTOR_FILE, true );
	}

	/**
	 * Admin notice when WooCommerce is missing.
	 *
	 * @return void
	 */
	public function render_missing_woocommerce_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		echo '<div class="notice notice-error"><p>';
		echo esc_html__( 'Catalog Doctor for WooCommerce requires WooCommerce to be installed and active. Local catalog diagnostics cannot run until WooCommerce is available.', 'nexbrin-catalog-doctor-for-woocommerce' );
		echo '</p></div>';
	}
}
