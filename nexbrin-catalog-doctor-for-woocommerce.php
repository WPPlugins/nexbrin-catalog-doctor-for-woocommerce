<?php
/**
 * Plugin Name: Nexbrin Catalog Doctor for WooCommerce
 * Description: Product feed health and diagnostics for WooCommerce. Connect to the Catalog Doctor cloud service for advanced AI-powered analysis and monitoring.
 * Version: 0.2.8
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 8.0
 * WC tested up to: 11.0
 * Author: Nexbrin
 * Author URI: https://nexbrin.com
 * Text Domain: nexbrin-catalog-doctor-for-woocommerce
 * Domain Path: /languages
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package CatalogDoctor
 */

defined( 'ABSPATH' ) || exit;

define( 'CATALOG_DOCTOR_VERSION', '0.2.8' );
define( 'CATALOG_DOCTOR_FILE', __FILE__ );
define( 'CATALOG_DOCTOR_PATH', plugin_dir_path( __FILE__ ) );
define( 'CATALOG_DOCTOR_URL', plugin_dir_url( __FILE__ ) );

$catalog_doctor_autoload = CATALOG_DOCTOR_PATH . 'vendor/autoload.php';
if ( is_readable( $catalog_doctor_autoload ) ) {
	require_once $catalog_doctor_autoload;
} else {
	require_once CATALOG_DOCTOR_PATH . 'src/Autoloader.php';
	CatalogDoctor\Autoloader::register();
}

CatalogDoctor\Plugin::instance()->boot();
