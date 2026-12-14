<?php
/**
 * Main plugin bootstrap.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor;

use CatalogDoctor\Admin\Assets;
use CatalogDoctor\Admin\Menu;
use CatalogDoctor\API\Client_Factory;
use CatalogDoctor\API\Cloud_Job_Service;
use CatalogDoctor\Auth\Pairing_Auth;
use CatalogDoctor\Diagnostics\Local_Scan_Job;
use CatalogDoctor\WooCommerce\Product_Scan_Watcher;
use CatalogDoctor\REST\Account_Controller;
use CatalogDoctor\REST\Cloud_Job_Controller;
use CatalogDoctor\REST\Connection_Controller;
use CatalogDoctor\REST\Fixes_Controller;
use CatalogDoctor\REST\Scan_Controller;
use CatalogDoctor\REST\Settings_Controller;
use CatalogDoctor\Security\Capabilities;
use CatalogDoctor\Settings\Settings_Repository;
use CatalogDoctor\WooCommerce\Compatibility;

defined( 'ABSPATH' ) || exit;

/**
 * Class Plugin
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get the singleton.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function boot() {
		add_action( 'before_woocommerce_init', array( $this, 'declare_woocommerce_feature_compatibility' ) );
		add_action( 'plugins_loaded', array( $this, 'on_plugins_loaded' ) );
		register_activation_hook( CATALOG_DOCTOR_FILE, array( $this, 'activate' ) );
		register_deactivation_hook( CATALOG_DOCTOR_FILE, array( $this, 'deactivate' ) );
	}

	/**
	 * Declare WooCommerce feature compatibility (HPOS).
	 *
	 * @return void
	 */
	public function declare_woocommerce_feature_compatibility() {
		( new Compatibility() )->declare_feature_compatibility();
	}

	/**
	 * Activation: no outbound requests.
	 *
	 * @return void
	 */
	public function activate() {
		Settings_Repository::maybe_upgrade();
	}

	/**
	 * Issue a fresh REST nonce for this plugin screen.
	 *
	 * @since 0.2.1
	 * @return void
	 */
	public function refresh_rest_nonce() {
		if ( ! Capabilities::current_user_can_manage() ) {
			wp_send_json_error(
				array(
					'code' => 'forbidden',
				),
				403
			);
		}

		wp_send_json_success(
			array(
				'nonce' => wp_create_nonce( 'wp_rest' ),
			)
		);
	}

	/**
	 * Drop queued catalog work. Does not delete connection data.
	 *
	 * @since 0.2.1
	 * @return void
	 */
	public function deactivate() {
		$hooks = array(
			Cloud_Job_Service::HOOK,
			Local_Scan_Job::HOOK,
		);

		foreach ( $hooks as $hook ) {
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				as_unschedule_all_actions( $hook, array(), 'catalog-doctor' );
			}

			if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
				wp_clear_scheduled_hook( $hook );
			}
		}

		( new Local_Scan_Job() )->reset();
	}

	/**
	 * Boot the rest of the plugin after dependencies exist.
	 *
	 * WordPress.org loads translations for the text domain automatically when
	 * Domain Path is set; do not call load_plugin_textdomain() here.
	 *
	 * @return void
	 */
	public function on_plugins_loaded() {
		Settings_Repository::maybe_upgrade();
		// Admin SPA refreshes the wp_rest nonce after a 403 without a full page reload.
		add_action( 'wp_ajax_catalog_doctor_rest_nonce', array( $this, 'refresh_rest_nonce' ) );

		$compatibility = new Compatibility();
		if ( ! $compatibility->is_woocommerce_active() ) {
			add_action( 'admin_notices', array( $compatibility, 'render_missing_woocommerce_notice' ) );
			return;
		}

		$settings = new Settings_Repository();
		$client   = Client_Factory::make( $settings );
		$auth     = new Pairing_Auth( $client, $settings );

		/**
		 * Replace the authentication strategy (pairing is the V1 default).
		 *
		 * @param Auth\Auth_Interface     $auth     Auth.
		 * @param API\Client_Interface    $client   Client.
		 * @param Settings_Repository     $settings Settings.
		 */
		$auth = apply_filters( 'catalog_doctor_auth', $auth, $client, $settings );

		$jobs = new Cloud_Job_Service( $auth, $client );
		$jobs->register();
		( new Local_Scan_Job() )->register();
		( new Product_Scan_Watcher() )->register();

		( new Menu() )->register();
		( new Assets( $settings ) )->register();
		( new Scan_Controller() )->register();
		( new Connection_Controller( $auth, $settings ) )->register();
		( new Settings_Controller( $settings ) )->register();
		( new Account_Controller( $auth, $client, $settings, $jobs ) )->register();
		( new Cloud_Job_Controller( $jobs ) )->register();
		( new Fixes_Controller( $auth ) )->register();
	}
}
